<?php
/**
 * Token endpoint (authorization_code, refresh_token) and RFC 7009 revocation.
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\OAuth;

use SHOPEXPLORER\MCP\Auth\Grants;
use SHOPEXPLORER\MCP\Auth\Scopes;
use SHOPEXPLORER\MCP\Auth\TokenStore;
use SHOPEXPLORER\MCP\Database\Migrations;
use SHOPEXPLORER\MCP\Safety\AuditLog;
use SHOPEXPLORER\MCP\Safety\RateLimiter;
use SHOPEXPLORER\MCP\Safety\RequestContext;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Issues and revokes OAuth tokens.
 *
 * @since 3.28.0
 */
class Token {

	/**
	 * Longest access token lifetime in seconds.
	 */
	const ACCESS_TTL = 3600;

	/**
	 * POST /oauth/token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_token( WP_REST_Request $request ) {
		$retry = RateLimiter::hit( 'oauth_token', 'ip:' . Server::client_ip() );
		if ( $retry > 0 ) {
			$response = Server::oauth_error( 'slow_down', __( 'Too many token requests. Try again shortly.', 'shop-explorer' ), 429 );
			$response->header( 'Retry-After', (string) (int) $retry );
			return $response;
		}

		$params = Server::body_params( $request );
		$client = Clients::authenticate( $request, $params );

		if ( ! $client ) {
			return self::invalid_client( $request );
		}

		RequestContext::set( 'client', Clients::label( $client ) );

		$grant_type = Server::str( $params, 'grant_type' );

		if ( 'authorization_code' === $grant_type ) {
			return self::authorization_code( $client, $params );
		}

		if ( 'refresh_token' === $grant_type ) {
			return self::refresh_token( $client, $params );
		}

		return Server::oauth_error( 'unsupported_grant_type', __( 'grant_type must be authorization_code or refresh_token.', 'shop-explorer' ) );
	}

	/**
	 * 401 invalid_client.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	private static function invalid_client( WP_REST_Request $request ) {
		$response = Server::oauth_error( 'invalid_client', __( 'Client authentication failed.', 'shop-explorer' ), 401 );
		$header   = (string) $request->get_header( 'authorization' );
		if ( 0 === stripos( $header, 'Basic ' ) ) {
			$response->header( 'WWW-Authenticate', 'Basic realm="shop-explorer-oauth"' );
		}
		return $response;
	}

	/**
	 * grant_type=authorization_code.
	 *
	 * @param array $client Client row.
	 * @param array $params Params.
	 * @return WP_REST_Response
	 */
	private static function authorization_code( array $client, array $params ) {
		$invalid = __( 'The authorization code is invalid, expired or already used.', 'shop-explorer' );
		$code    = Codes::find( Server::str( $params, 'code' ) );

		if ( ! $code || ! hash_equals( (string) $code['client_id'], (string) $client['client_id'] ) ) {
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		if ( null !== $code['used_at'] ) {
			self::code_reused( $code );
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		if ( empty( $code['expires_at'] ) || $code['expires_at'] <= time() ) {
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		if ( ! hash_equals( (string) $code['redirect_uri'], Server::str( $params, 'redirect_uri' ) ) ) {
			return Server::oauth_error( 'invalid_grant', __( 'redirect_uri does not match the authorization request.', 'shop-explorer' ) );
		}

		if ( ! Codes::pkce_ok( isset( $params['code_verifier'] ) ? $params['code_verifier'] : null, $code['code_challenge'] ) ) {
			return Server::oauth_error( 'invalid_grant', __( 'PKCE verification failed.', 'shop-explorer' ) );
		}

		$resource = Server::str( $params, 'resource' );
		if ( isset( $params['resource'] ) && ! hash_equals( Server::normalize_resource( $code['resource'] ), Server::normalize_resource( $resource ) ) ) {
			return Server::oauth_error( 'invalid_target', __( 'resource does not match the authorization request.', 'shop-explorer' ) );
		}

		if ( ! Server::resource_matches( $code['resource'] ) ) {
			return Server::oauth_error( 'invalid_target', __( 'This code was issued for a different resource.', 'shop-explorer' ) );
		}

		if ( ! Codes::consume( $code['id'] ) ) {
			self::code_reused( $code );
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		$scopes = Scopes::parse( (string) $code['scopes'] );
		$grant  = Grants::create( $client['client_id'], $code['user_id'], $scopes, Server::canonical_resource(), $code['duration'] );

		if ( empty( $grant['id'] ) ) {
			return Server::oauth_error( 'server_error', __( 'The connection could not be created.', 'shop-explorer' ), 500 );
		}

		Codes::set_grant( $code['id'], $grant['id'] );
		Clients::touch( $client['client_id'] );

		$family = bin2hex( random_bytes( 8 ) );

		return self::issue_pair( $client['client_id'], $code['user_id'], (int) $grant['id'], (int) $grant['expires_at'], $scopes, $scopes, $family );
	}

	/**
	 * Code reuse: revoke the grant that was created from it.
	 *
	 * @param array $code Code row.
	 * @return void
	 */
	private static function code_reused( array $code ) {
		$grant_id = Codes::grant_of( $code['id'] );
		if ( $grant_id > 0 ) {
			Grants::revoke( $grant_id, 'code_reuse' );
		}

		AuditLog::record(
			[
				'tool'        => 'oauth_token',
				'result_code' => 'code_reuse',
				'args'        => [ 'ip' => Server::client_ip() ],
				'target_type' => 'grant',
				'target_id'   => $grant_id,
			]
		);
	}

	/**
	 * grant_type=refresh_token (rotation with reuse detection).
	 *
	 * @param array $client Client row.
	 * @param array $params Params.
	 * @return WP_REST_Response
	 */
	private static function refresh_token( array $client, array $params ) {
		global $wpdb;

		$invalid = __( 'The refresh token is invalid, expired or revoked.', 'shop-explorer' );
		$plain   = Server::str( $params, 'refresh_token' );

		if ( 0 !== strpos( $plain, 'semcp_rt_' ) ) {
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		$token = TokenStore::find_by_hash_any( $plain );

		if ( ! $token || TokenStore::KIND_REFRESH !== $token['kind'] || ! hash_equals( (string) $token['client_id'], (string) $client['client_id'] ) ) {
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		if ( null !== $token['revoked_at'] && 'rotated' === $token['revoked_reason'] ) {
			Grants::revoke( $token['grant_id'], 'refresh_reuse' );
			AuditLog::record(
				[
					'tool'        => 'oauth_token',
					'result_code' => 'refresh_reuse',
					'args'        => [ 'ip' => Server::client_ip() ],
					'target_type' => 'grant',
					'target_id'   => (int) $token['grant_id'],
				]
			);
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		if ( null !== $token['revoked_at'] || empty( $token['expires_at'] ) || $token['expires_at'] <= time() ) {
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		$grant = Grants::get( $token['grant_id'] );
		if ( ! $grant || ! Grants::is_active( $grant ) || (int) $grant['user_id'] !== (int) $token['user_id'] || ! Server::resource_matches( $grant['resource'] ) ) {
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		if ( isset( $params['resource'] ) && ! Server::resource_matches( Server::str( $params, 'resource' ) ) ) {
			return Server::oauth_error( 'invalid_target', __( 'resource does not match this connection.', 'shop-explorer' ) );
		}

		$token_scopes  = $token['scopes'];
		$access_scopes = $token_scopes;
		$asked         = Server::str( $params, 'scope' );

		if ( '' !== trim( $asked ) ) {
			$requested = preg_split( '/\s+/', trim( $asked ), -1, PREG_SPLIT_NO_EMPTY );
			if ( array_diff( $requested, $token_scopes ) ) {
				return Server::oauth_error( 'invalid_scope', __( 'A refresh can only narrow the granted scopes.', 'shop-explorer' ) );
			}
			$access_scopes = Scopes::parse( $asked );
		}

		// Rotate atomically: only one request can retire this refresh token.
		$table   = Migrations::tokens_table();
		$rotated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET revoked_at = %s, revoked_reason = %s WHERE id = %d AND revoked_at IS NULL", gmdate( 'Y-m-d H:i:s' ), 'rotated', (int) $token['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( 1 !== (int) $rotated ) {
			Grants::revoke( $token['grant_id'], 'refresh_reuse' );
			return Server::oauth_error( 'invalid_grant', $invalid );
		}

		Clients::touch( $client['client_id'] );

		return self::issue_pair( $client['client_id'], (int) $token['user_id'], (int) $grant['id'], (int) $grant['expires_at'], $access_scopes, $token_scopes, (string) $token['family_id'] );
	}

	/**
	 * Issues an access + refresh token pair and builds the response.
	 *
	 * @param string   $client_id      Client ID.
	 * @param int      $user_id        User ID.
	 * @param int      $grant_id       Grant ID.
	 * @param int      $grant_expires  Grant expiry (unix).
	 * @param string[] $access_scopes  Access token scopes.
	 * @param string[] $refresh_scopes Refresh token scopes.
	 * @param string   $family         Family ID.
	 * @return WP_REST_Response
	 */
	private static function issue_pair( $client_id, $user_id, $grant_id, $grant_expires, array $access_scopes, array $refresh_scopes, $family ) {
		$remaining = $grant_expires - time();
		if ( $remaining <= 0 ) {
			return Server::oauth_error( 'invalid_grant', __( 'This connection has ended.', 'shop-explorer' ) );
		}

		$resource = Server::canonical_resource();
		$common   = [
			'user_id'   => $user_id,
			'resource'  => $resource,
			'client_id' => $client_id,
			'grant_id'  => $grant_id,
			'family_id' => $family,
		];

		$access = TokenStore::issue(
			array_merge(
				$common,
				[
					'kind'   => TokenStore::KIND_ACCESS,
					'scopes' => $access_scopes,
					'ttl'    => min( self::ACCESS_TTL, $remaining ),
				]
			)
		);

		$refresh = TokenStore::issue(
			array_merge(
				$common,
				[
					'kind'   => TokenStore::KIND_REFRESH,
					'scopes' => $refresh_scopes,
					'ttl'    => $remaining,
				]
			)
		);

		$response = new WP_REST_Response(
			[
				'access_token'  => $access['token'],
				'token_type'    => 'Bearer',
				'expires_in'    => max( 1, (int) $access['expires_at'] - time() ),
				'refresh_token' => $refresh['token'],
				'scope'         => Scopes::to_string( Scopes::parse( Scopes::to_string( $access_scopes ) ) ),
			],
			200
		);
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}

	/**
	 * POST /oauth/revoke (RFC 7009). Always 200 once the client is authenticated.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_revoke( WP_REST_Request $request ) {
		$retry = RateLimiter::hit( 'oauth_token', 'ip:' . Server::client_ip() );
		if ( $retry > 0 ) {
			$response = Server::oauth_error( 'slow_down', __( 'Too many requests. Try again shortly.', 'shop-explorer' ), 429 );
			$response->header( 'Retry-After', (string) (int) $retry );
			return $response;
		}

		$params = Server::body_params( $request );
		$client = Clients::authenticate( $request, $params );

		if ( ! $client ) {
			return self::invalid_client( $request );
		}

		$plain = Server::str( $params, 'token' );
		$token = ( 0 === strpos( $plain, 'semcp_at_' ) || 0 === strpos( $plain, 'semcp_rt_' ) ) ? TokenStore::find_by_hash_any( $plain ) : null;

		if ( $token && '' !== (string) $token['client_id'] && hash_equals( (string) $token['client_id'], (string) $client['client_id'] ) ) {
			if ( TokenStore::KIND_REFRESH === $token['kind'] ) {
				Grants::revoke( $token['grant_id'], 'client_revoked' );
			} elseif ( TokenStore::KIND_ACCESS === $token['kind'] ) {
				TokenStore::revoke( $token['id'], 'client_revoked' );
			}
		}

		$response = new WP_REST_Response( null, 200 );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}
}
