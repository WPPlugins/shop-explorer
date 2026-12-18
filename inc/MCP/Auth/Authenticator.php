<?php
/**
 * Bearer token authentication for the MCP endpoint only (I1, I2, I6).
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Auth;

use SHOPEXPLORER\MCP\Admin\ConnectPrompts;
use SHOPEXPLORER\MCP\OAuth\Clients;
use SHOPEXPLORER\MCP\OAuth\Server;
use SHOPEXPLORER\MCP\Safety\AuditLog;
use SHOPEXPLORER\MCP\Safety\RateLimiter;
use SHOPEXPLORER\MCP\Server\Endpoint;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Validates Shop Explorer personal and access tokens. Called only from the MCP
 * endpoint's permission callback; there is no global authentication filter.
 *
 * @since 3.28.0
 */
class Authenticator {

	/**
	 * Reads the Authorization header value.
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return string
	 */
	public static function header( $request = null ) {
		$value = $request instanceof WP_REST_Request ? (string) $request->get_header( 'authorization' ) : '';

		if ( '' === $value && isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$value = (string) wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( '' === $value && isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$value = (string) wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		// Some servers expose Basic credentials only as PHP_AUTH_USER.
		if ( '' === $value && isset( $_SERVER['PHP_AUTH_USER'] ) ) {
			$value = 'Basic';
		}

		return trim( $value );
	}

	/**
	 * Authenticates the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error { user_id, scopes, token_id, grant_id, kind, client_label }
	 */
	public static function authenticate( WP_REST_Request $request ) {
		$header = self::header( $request );
		$ip     = Server::client_ip();

		$blocked = RateLimiter::is_blocked( 'auth_fail', 'ip:' . $ip );
		if ( $blocked > 0 ) {
			self::log_failure( 'throttled', $ip, '' );
			return new WP_Error(
				'rate_limited',
				__( 'Too many failed sign-in attempts. Try again shortly.', 'shop-explorer' ),
				[
					'status'      => 429,
					'retry_after' => $blocked,
				]
			);
		}

		if ( '' === $header ) {
			return new WP_Error(
				'mcp_credential_missing',
				__( 'Missing credential. Connect with the connector URL (your AI app signs in to WordPress), or send "Authorization: Bearer <token>" with a personal token from Shop Explorer → MCP.', 'shop-explorer' ),
				[ 'status' => 401 ]
			);
		}

		if ( 0 === stripos( $header, 'Basic ' ) || 0 === strcasecmp( $header, 'Basic' ) ) {
			self::log_failure( 'credential_retired', $ip, 'Basic' );
			return self::retired_error();
		}

		if ( 0 !== stripos( $header, 'Bearer ' ) ) {
			self::fail( 'invalid_token', $ip, substr( $header, 0, 14 ) );
			return self::invalid_error();
		}

		$plain = trim( substr( $header, 7 ) );

		if ( 0 === strpos( $plain, 'semcp_pat_' ) ) {
			$kind = TokenStore::KIND_PERSONAL;
		} elseif ( 0 === strpos( $plain, 'semcp_at_' ) ) {
			$kind = TokenStore::KIND_ACCESS;
		} else {
			// Refresh tokens, codes, client secrets and foreign tokens are refused.
			self::fail( 'invalid_token', $ip, $plain );
			return self::invalid_error();
		}

		$token = TokenStore::find_valid( $plain );

		if ( ! $token ) {
			$any = TokenStore::find_by_hash_any( $plain );
			self::fail( $any && null === $any['revoked_at'] ? 'expired' : 'invalid_token', $ip, $plain );
			return self::invalid_error();
		}

		if ( $kind !== $token['kind'] ) {
			self::fail( 'invalid_token', $ip, $plain );
			return self::invalid_error();
		}

		if ( ! Server::resource_matches( $token['resource'] ) ) {
			self::fail( 'wrong_resource', $ip, $plain );
			return self::invalid_error();
		}

		$grant        = null;
		$client_label = '';

		if ( TokenStore::KIND_ACCESS === $kind ) {
			$grant = Grants::get( $token['grant_id'] );

			if ( ! $grant || ! Grants::is_active( $grant ) || (int) $grant['user_id'] !== (int) $token['user_id'] || (string) $grant['client_id'] !== (string) $token['client_id'] ) {
				self::fail( $grant && empty( $grant['revoked_at'] ) ? 'expired' : 'invalid_token', $ip, $plain );
				return self::invalid_error();
			}

			if ( ! Server::resource_matches( $grant['resource'] ) ) {
				self::fail( 'wrong_resource', $ip, $plain );
				return self::invalid_error();
			}

			$client_label = Clients::label( Clients::get_row( (string) $token['client_id'] ) );
		} else {
			$clients      = ConnectPrompts::clients();
			$key          = (string) $token['client_key'];
			$client_label = '' !== (string) $token['label'] ? (string) $token['label'] : ( isset( $clients[ $key ] ) ? $clients[ $key ][0] : __( 'Personal token', 'shop-explorer' ) );
		}

		$user = get_userdata( (int) $token['user_id'] );
		if ( ! $user || ! user_can( $user, Endpoint::required_capability() ) ) {
			self::fail( 'invalid_token', $ip, $plain );
			return self::invalid_error();
		}

		wp_set_current_user( $user->ID );
		TokenStore::touch( $token['id'], $ip );
		if ( $grant ) {
			Grants::touch( $grant['id'], $ip );
		}

		$scopes = $token['scopes'];
		if ( $grant ) {
			// An access token never carries more than its grant.
			$scopes = array_values( array_intersect( $scopes, $grant['scopes'] ) );
		}

		return [
			'user_id'      => (int) $user->ID,
			'scopes'       => Scopes::parse( Scopes::to_string( $scopes ) ),
			'token_id'     => (int) $token['id'],
			'grant_id'     => $grant ? (int) $grant['id'] : 0,
			'kind'         => $kind,
			'client_label' => $client_label,
		];
	}

	/**
	 * credential_retired error.
	 *
	 * @return WP_Error
	 */
	public static function retired_error() {
		return new WP_Error(
			'credential_retired',
			__( 'Shop Explorer MCP no longer accepts Application Passwords. Connect with the connector URL (sign-in) or a Shop Explorer personal token from Shop Explorer → MCP.', 'shop-explorer' ),
			[ 'status' => 401 ]
		);
	}

	/**
	 * invalid_token error (one answer for every token failure).
	 *
	 * @return WP_Error
	 */
	private static function invalid_error() {
		return new WP_Error(
			'invalid_token',
			__( 'The token was refused: it is wrong, expired or revoked, or was issued for another site. Reconnect in your AI app, or create a new personal token in Shop Explorer → MCP.', 'shop-explorer' ),
			[ 'status' => 401 ]
		);
	}

	/**
	 * Logs a token failure and counts it against the IP.
	 *
	 * @param string $reason Reason.
	 * @param string $ip     IP.
	 * @param string $plain  Presented value (only a short prefix is logged).
	 * @return void
	 */
	private static function fail( $reason, $ip, $plain ) {
		self::log_failure( $reason, $ip, $plain );
		RateLimiter::hit( 'auth_fail', 'ip:' . $ip );
	}

	/**
	 * Audit row for an authentication failure (never the token itself).
	 *
	 * @param string $reason Reason.
	 * @param string $ip     IP.
	 * @param string $plain  Presented value.
	 * @return void
	 */
	private static function log_failure( $reason, $ip, $plain ) {
		AuditLog::record(
			[
				'tool'        => 'auth',
				'result_code' => $reason,
				// "prefix", not "token_prefix": the Redactor blanks keys containing "token".
				'args'        => [
					'ip'     => $ip,
					'prefix' => self::safe_prefix( $plain ),
				],
			]
		);
	}

	/**
	 * Up to 14 characters, and never more than the known public prefix plus 4.
	 *
	 * @param string $plain Value.
	 * @return string
	 */
	private static function safe_prefix( $plain ) {
		$plain = (string) $plain;
		if ( preg_match( '/^(semcp_(?:pat|at|rt|ac|cs)_)/', $plain, $m ) ) {
			return substr( $plain, 0, min( 14, strlen( $m[1] ) + 4 ) );
		}
		return sanitize_text_field( substr( $plain, 0, 6 ) );
	}
}
