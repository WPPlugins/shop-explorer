<?php
/**
 * OAuth clients: Client ID Metadata Documents (CIMD), Dynamic Client
 * Registration (RFC 7591), redirect URI rules and client authentication.
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\OAuth;

use SHOPEXPLORER\MCP\Auth\TokenStore;
use SHOPEXPLORER\MCP\Database\Migrations;
use SHOPEXPLORER\MCP\Safety\AuditLog;
use SHOPEXPLORER\MCP\Safety\RateLimiter;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Client storage and validation.
 *
 * @since 3.28.0
 */
class Clients {

	const KIND_CIMD = 'cimd';
	const KIND_DCR  = 'dcr';

	/**
	 * Maximum number of self-registered (DCR) clients.
	 */
	const MAX_DCR_CLIENTS = 100;

	/**
	 * Accepted token endpoint auth methods.
	 */
	const AUTH_METHODS = [ 'none', 'client_secret_post', 'client_secret_basic' ];

	/**
	 * Resolves a client_id to a client row (fetching CIMD documents as needed).
	 *
	 * @param mixed $client_id Client ID.
	 * @return array|null Client row with redirect_uris decoded, or null.
	 */
	public static function resolve( $client_id ) {
		if ( ! is_string( $client_id ) || '' === $client_id || strlen( $client_id ) > 191 ) {
			return null;
		}

		if ( self::is_cimd_id( $client_id ) ) {
			return self::resolve_cimd( $client_id );
		}

		$row = self::get_row( $client_id );
		return ( $row && self::KIND_DCR === $row['kind'] ) ? $row : null;
	}

	/**
	 * Client row by ID, without fetching (any kind).
	 *
	 * @param string $client_id Client ID.
	 * @return array|null
	 */
	public static function get_row( $client_id ) {
		global $wpdb;

		if ( ! is_string( $client_id ) || '' === $client_id || ! Migrations::is_installed() ) {
			return null;
		}

		$table = Migrations::clients_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_id = %s", $client_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( ! $row || ! hash_equals( (string) $row['client_id'], $client_id ) ) {
			return null;
		}

		$uris                 = json_decode( (string) $row['redirect_uris'], true );
		$row['redirect_uris'] = is_array( $uris ) ? array_values( array_filter( $uris, 'is_string' ) ) : [];

		return $row;
	}

	/**
	 * Whether a client_id is a CIMD URL: https with a non-root path.
	 *
	 * @param string $client_id Client ID.
	 * @return bool
	 */
	public static function is_cimd_id( $client_id ) {
		$parts = wp_parse_url( $client_id );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		return 'https' === strtolower( $parts['scheme'] ) && ! empty( $parts['path'] ) && '/' !== $parts['path'];
	}

	/**
	 * Display label for a client.
	 *
	 * @param array|null $client Client row.
	 * @return string
	 */
	public static function label( $client ) {
		if ( is_array( $client ) && '' !== (string) $client['client_name'] ) {
			return (string) $client['client_name'];
		}
		return __( 'Unnamed app', 'shop-explorer' );
	}

	/**
	 * Domain shown for a client: CIMD host (verified) or the first redirect host.
	 *
	 * @param array|null $client Client row.
	 * @return string
	 */
	public static function domain( $client ) {
		if ( ! is_array( $client ) ) {
			return '';
		}
		if ( self::KIND_CIMD === $client['kind'] ) {
			return strtolower( (string) wp_parse_url( $client['client_id'], PHP_URL_HOST ) );
		}
		$first = isset( $client['redirect_uris'][0] ) ? $client['redirect_uris'][0] : '';
		return strtolower( (string) wp_parse_url( $first, PHP_URL_HOST ) );
	}

	/**
	 * CIMD: cached row or a fresh fetch.
	 *
	 * @param string $client_id URL.
	 * @return array|null
	 */
	private static function resolve_cimd( $client_id ) {
		$row = self::get_row( $client_id );

		if ( $row && self::KIND_CIMD === $row['kind'] && get_transient( self::cimd_fresh_key( $client_id ) ) ) {
			return $row;
		}

		$doc = self::fetch_cimd( $client_id );
		if ( ! $doc ) {
			return null;
		}

		self::store_cimd( $client_id, $doc['doc'], $row );
		set_transient( self::cimd_fresh_key( $client_id ), 1, $doc['max_age'] );

		return self::get_row( $client_id );
	}

	/**
	 * Transient key marking a CIMD document as fresh.
	 *
	 * @param string $client_id URL.
	 * @return string
	 */
	private static function cimd_fresh_key( $client_id ) {
		return 'shopex_mcp_cimd_' . md5( $client_id );
	}

	/**
	 * Fetches and validates a Client ID Metadata Document.
	 *
	 * @param string $url Client ID URL.
	 * @return array|null { doc: array, max_age: int }
	 */
	private static function fetch_cimd( $url ) {
		if ( ! self::is_public_fetch_url( $url ) ) {
			return null;
		}

		$response = wp_safe_remote_get(
			$url,
			[
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 65536,
				'headers'             => [ 'Accept' => 'application/json' ],
			]
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$doc = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $doc ) ) {
			return null;
		}

		if ( ! isset( $doc['client_id'] ) || ! is_string( $doc['client_id'] ) || $doc['client_id'] !== $url ) {
			return null;
		}

		if ( empty( $doc['client_name'] ) || ! is_string( $doc['client_name'] ) ) {
			return null;
		}

		if ( empty( $doc['redirect_uris'] ) || ! is_array( $doc['redirect_uris'] ) || count( $doc['redirect_uris'] ) > 10 ) {
			return null;
		}

		foreach ( $doc['redirect_uris'] as $uri ) {
			if ( ! is_string( $uri ) || ! self::redirect_uri_is_valid( $uri, true ) ) {
				return null;
			}
		}

		// CIMD clients cannot hold a shared secret.
		if ( isset( $doc['token_endpoint_auth_method'] ) && 'none' !== $doc['token_endpoint_auth_method'] ) {
			return null;
		}

		$max_age = 3600;
		$cache   = (string) wp_remote_retrieve_header( $response, 'cache-control' );
		if ( preg_match( '/max-age\s*=\s*(\d+)/i', $cache, $m ) ) {
			$max_age = (int) $m[1];
		}
		$max_age = max( 300, min( DAY_IN_SECONDS, $max_age ) );

		return [
			'doc'     => $doc,
			'max_age' => $max_age,
		];
	}

	/**
	 * SSRF guard for client metadata URLs: https on the default port, a public
	 * host name, and no address in a private, loopback, link-local, CGNAT,
	 * reserved or IPv4-mapped range (literal or after DNS resolution).
	 *
	 * @since 3.28.0
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_public_fetch_url( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || 'https' !== strtolower( (string) ( isset( $parts['scheme'] ) ? $parts['scheme'] : '' ) ) ) {
			return false;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) ) {
			return false;
		}

		$host = strtolower( trim( (string) $parts['host'], '[]' ) );

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return self::is_public_ip( $host );
		}

		// Single-label and internal-only names (intranet, localhost, *.internal, *.local ...).
		if ( false === strpos( $host, '.' ) || preg_match( '/(^|\.)(localhost|local|internal|intranet|lan|home|corp|test|invalid|example|home\.arpa)$/', $host ) ) {
			return false;
		}

		$ips = gethostbynamel( $host );
		$ips = is_array( $ips ) ? $ips : [];
		if ( function_exists( 'dns_get_record' ) ) {
			$aaaa = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			foreach ( is_array( $aaaa ) ? $aaaa : [] as $record ) {
				if ( ! empty( $record['ipv6'] ) ) {
					$ips[] = $record['ipv6'];
				}
			}
		}

		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return false;
			}
		}

		// Unresolvable names fail later in the HTTP request itself.
		return true;
	}

	/**
	 * Whether an IP address is publicly routable.
	 *
	 * @since 3.28.0
	 * @param string $ip IP.
	 * @return bool
	 */
	public static function is_public_ip( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}

		return ! Server::ip_in_list(
			$ip,
			[ '0.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '192.0.0.0/24', '198.18.0.0/15', '::ffff:0:0/96', '64:ff9b::/96', 'fc00::/7', 'fe80::/10', '2001:db8::/32' ]
		);
	}

	/**
	 * Inserts or updates a CIMD client row.
	 *
	 * @param string     $client_id URL.
	 * @param array      $doc       Document.
	 * @param array|null $existing  Existing row.
	 * @return void
	 */
	private static function store_cimd( $client_id, array $doc, $existing ) {
		global $wpdb;

		$data = [
			'kind'                => self::KIND_CIMD,
			'client_name'         => self::clean_name( $doc['client_name'] ),
			'client_uri'          => isset( $doc['client_uri'] ) && is_string( $doc['client_uri'] ) ? substr( esc_url_raw( $doc['client_uri'], [ 'https' ] ), 0, 255 ) : '',
			'logo_uri'            => isset( $doc['logo_uri'] ) && is_string( $doc['logo_uri'] ) ? substr( esc_url_raw( $doc['logo_uri'], [ 'https' ] ), 0, 255 ) : '',
			'redirect_uris'       => wp_json_encode( array_values( $doc['redirect_uris'] ), JSON_UNESCAPED_SLASHES ),
			'application_type'    => 'native',
			'auth_method'         => 'none',
			'secret_hash'         => '',
			'metadata_fetched_at' => gmdate( 'Y-m-d H:i:s' ),
		];

		if ( $existing ) {
			$wpdb->update( Migrations::clients_table(), $data, [ 'id' => (int) $existing['id'] ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}

		$data['client_id']     = $client_id;
		$data['registered_ip'] = Server::client_ip();
		$data['created_at']    = gmdate( 'Y-m-d H:i:s' );

		$wpdb->insert( Migrations::clients_table(), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Sanitised client name (max 100 chars).
	 *
	 * @param mixed $name Name.
	 * @return string
	 */
	private static function clean_name( $name ) {
		$name = is_string( $name ) ? sanitize_text_field( $name ) : '';
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 100 ) : substr( $name, 0, 100 );
	}

	/**
	 * Whether a host is a loopback host.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	public static function is_loopback_host( $host ) {
		return in_array( strtolower( (string) $host ), [ '127.0.0.1', '[::1]', '::1', 'localhost' ], true );
	}

	/**
	 * Syntax rule for a redirect URI: HTTPS, or loopback HTTP; no fragment.
	 *
	 * @param string $uri            URI.
	 * @param bool   $allow_loopback Whether loopback HTTP is allowed.
	 * @return bool
	 */
	public static function redirect_uri_is_valid( $uri, $allow_loopback = true ) {
		if ( ! is_string( $uri ) || '' === $uri || strlen( $uri ) > 2000 || false !== strpos( $uri, '#' ) ) {
			return false;
		}
		if ( preg_match( '/[\s\x00-\x1f\x7f]/', $uri ) ) {
			return false;
		}

		$parts = wp_parse_url( $uri );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}

		$scheme = strtolower( $parts['scheme'] );
		if ( 'https' === $scheme ) {
			return true;
		}

		return $allow_loopback && 'http' === $scheme && self::is_loopback_host( $parts['host'] );
	}

	/**
	 * Whether a redirect URI is allowed for a client: exact match, or the
	 * same loopback scheme, host and path on any port.
	 *
	 * @param array $client Client row.
	 * @param mixed $uri    Requested URI.
	 * @return bool
	 */
	public static function redirect_allowed( array $client, $uri ) {
		if ( ! is_string( $uri ) || ! self::redirect_uri_is_valid( $uri, true ) ) {
			return false;
		}

		$asked = wp_parse_url( $uri );

		foreach ( (array) $client['redirect_uris'] as $registered ) {
			if ( ! is_string( $registered ) ) {
				continue;
			}
			if ( hash_equals( $registered, $uri ) ) {
				return true;
			}

			$reg = wp_parse_url( $registered );
			if ( ! is_array( $reg ) || empty( $reg['host'] ) || ! self::is_loopback_host( $reg['host'] ) ) {
				continue;
			}

			if ( strtolower( (string) $reg['scheme'] ) === strtolower( (string) $asked['scheme'] )
				&& strtolower( $reg['host'] ) === strtolower( $asked['host'] )
				&& ( isset( $reg['path'] ) ? $reg['path'] : '' ) === ( isset( $asked['path'] ) ? $asked['path'] : '' )
				&& ( isset( $reg['query'] ) ? $reg['query'] : '' ) === ( isset( $asked['query'] ) ? $asked['query'] : '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a redirect URI is a loopback one.
	 *
	 * @param string $uri URI.
	 * @return bool
	 */
	public static function is_loopback_uri( $uri ) {
		return self::is_loopback_host( (string) wp_parse_url( $uri, PHP_URL_HOST ) );
	}

	/**
	 * Marks a client as used.
	 *
	 * @param string $client_id Client ID.
	 * @return void
	 */
	public static function touch( $client_id ) {
		global $wpdb;
		$table = Migrations::clients_table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET last_used_at = %s WHERE client_id = %s", gmdate( 'Y-m-d H:i:s' ), (string) $client_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Authenticates the client on the token and revocation endpoints.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param array           $params  Body params.
	 * @return array|null Client row, or null (invalid_client).
	 */
	public static function authenticate( WP_REST_Request $request, array $params ) {
		$basic_id     = null;
		$basic_secret = null;

		$header = (string) $request->get_header( 'authorization' );
		if ( '' === $header && isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$header = (string) wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		if ( 0 === stripos( $header, 'Basic ' ) ) {
			$decoded = base64_decode( trim( substr( $header, 6 ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false === $decoded || false === strpos( $decoded, ':' ) ) {
				return null;
			}
			list( $id, $secret ) = explode( ':', $decoded, 2 );
			$basic_id            = rawurldecode( $id );
			$basic_secret        = rawurldecode( $secret );
		}

		$post_id     = Server::str( $params, 'client_id' );
		$post_secret = Server::str( $params, 'client_secret' );

		if ( null !== $basic_id && '' !== $post_id && $post_id !== $basic_id ) {
			return null;
		}

		$client_id = null !== $basic_id ? $basic_id : $post_id;
		if ( '' === $client_id ) {
			return null;
		}

		// Public endpoints never fetch a metadata document: a CIMD client must
		// already be stored (it is, once the user saw the consent screen).
		if ( self::is_cimd_id( $client_id ) ) {
			$client = self::get_row( $client_id );
			$client = ( $client && self::KIND_CIMD === $client['kind'] ) ? $client : null;
		} else {
			$client = self::resolve( $client_id );
		}
		if ( ! $client ) {
			return null;
		}

		if ( 'none' === $client['auth_method'] ) {
			return $client;
		}

		$secret = null !== $basic_secret ? $basic_secret : $post_secret;
		if ( '' === (string) $secret || '' === (string) $client['secret_hash'] ) {
			return null;
		}

		return hash_equals( (string) $client['secret_hash'], TokenStore::hash( $secret ) ) ? $client : null;
	}

	/**
	 * Number of self-registered (DCR) clients.
	 *
	 * @return int
	 */
	public static function dcr_count() {
		global $wpdb;

		if ( ! Migrations::is_installed() ) {
			return 0;
		}

		$table = Migrations::clients_table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE kind = %s", self::KIND_DCR ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Deletes self-registered (DCR) clients older than $max_age_seconds that
	 * have no grant (in any state), no token and no authorization code.
	 * CIMD rows are never touched.
	 *
	 * @param int $max_age_seconds Minimum age in seconds.
	 * @return int Rows deleted.
	 */
	public static function purge_unused( $max_age_seconds ) {
		global $wpdb;

		if ( ! Migrations::is_installed() ) {
			return 0;
		}

		$clients = Migrations::clients_table();
		$grants  = Migrations::grants_table();
		$tokens  = Migrations::tokens_table();
		$codes   = Migrations::codes_table();
		$before  = gmdate( 'Y-m-d H:i:s', time() - max( 0, (int) $max_age_seconds ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE c FROM {$clients} c
				LEFT JOIN {$grants} g ON g.client_id = c.client_id
				LEFT JOIN {$tokens} t ON t.client_id = c.client_id
				LEFT JOIN {$codes} o ON o.client_id = c.client_id
				WHERE c.kind = %s AND c.created_at < %s
				AND g.id IS NULL AND t.id IS NULL AND o.id IS NULL",
				self::KIND_DCR,
				$before
			)
		);
		// phpcs:enable

		return (int) $deleted;
	}

	/**
	 * One audit row when the registry is full, at most once a minute.
	 *
	 * @return void
	 */
	private static function log_limit_reached() {
		if ( get_transient( 'shopex_mcp_dcr_limit_logged' ) ) {
			return;
		}
		set_transient( 'shopex_mcp_dcr_limit_logged', 1, MINUTE_IN_SECONDS );

		AuditLog::record(
			[
				'tool'        => 'oauth_register',
				'result_code' => 'client_limit',
				'args'        => [ 'limit' => self::MAX_DCR_CLIENTS ],
			]
		);
	}

	/**
	 * POST /oauth/register (RFC 7591).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_register( WP_REST_Request $request ) {
		global $wpdb;

		$retry = RateLimiter::hit( 'oauth_register', 'ip:' . Server::client_ip() );
		if ( $retry > 0 ) {
			$response = Server::oauth_error( 'slow_down', __( 'Too many registrations from this address. Try again later.', 'shop-explorer' ), 429 );
			$response->header( 'Retry-After', (string) (int) $retry );
			return $response;
		}

		$meta = $request->get_json_params();
		if ( ! is_array( $meta ) ) {
			return Server::oauth_error( 'invalid_client_metadata', __( 'Send the client metadata as a JSON object.', 'shop-explorer' ) );
		}

		$table = Migrations::clients_table();
		if ( self::dcr_count() >= self::MAX_DCR_CLIENTS ) {
			// Make room by removing apps that never finished connecting.
			self::purge_unused( 10 * MINUTE_IN_SECONDS );

			if ( self::dcr_count() >= self::MAX_DCR_CLIENTS ) {
				self::log_limit_reached();
				$response = Server::oauth_error(
					'temporarily_unavailable',
					__( 'This site has reached its limit of registered AI apps. Please try again in a few minutes, or ask the site owner to remove unused apps in Shop Explorer → MCP.', 'shop-explorer' ),
					503
				);
				$response->header( 'Retry-After', '300' );
				return $response;
			}
		}

		$uris = isset( $meta['redirect_uris'] ) ? $meta['redirect_uris'] : null;
		if ( ! is_array( $uris ) || count( $uris ) < 1 || count( $uris ) > 10 ) {
			return Server::oauth_error( 'invalid_redirect_uri', __( 'redirect_uris must list 1 to 10 URIs.', 'shop-explorer' ) );
		}
		$uris = array_values( $uris );

		$type = 'native';
		if ( isset( $meta['application_type'] ) ) {
			if ( ! in_array( $meta['application_type'], [ 'web', 'native' ], true ) ) {
				return Server::oauth_error( 'invalid_client_metadata', __( 'application_type must be "web" or "native".', 'shop-explorer' ) );
			}
			$type = $meta['application_type'];
		} else {
			// Not sent (common for MCP clients): web unless a loopback URI is listed.
			$type = 'web';
			foreach ( $uris as $uri ) {
				if ( is_string( $uri ) && self::is_loopback_uri( $uri ) && 0 === stripos( $uri, 'http://' ) ) {
					$type = 'native';
				}
			}
		}

		foreach ( $uris as $uri ) {
			if ( ! is_string( $uri ) || ! self::redirect_uri_is_valid( $uri, 'native' === $type ) ) {
				return Server::oauth_error( 'invalid_redirect_uri', __( 'Each redirect URI must be HTTPS (or loopback HTTP for apps on your computer) and must not contain a fragment.', 'shop-explorer' ) );
			}
		}

		$method = isset( $meta['token_endpoint_auth_method'] ) ? $meta['token_endpoint_auth_method'] : 'none';
		if ( ! is_string( $method ) || ! in_array( $method, self::AUTH_METHODS, true ) ) {
			return Server::oauth_error( 'invalid_client_metadata', __( 'token_endpoint_auth_method must be none, client_secret_post or client_secret_basic.', 'shop-explorer' ) );
		}

		$grant_types = isset( $meta['grant_types'] ) ? $meta['grant_types'] : [ 'authorization_code', 'refresh_token' ];
		if ( ! is_array( $grant_types ) || empty( $grant_types ) || array_diff( $grant_types, [ 'authorization_code', 'refresh_token' ] ) ) {
			return Server::oauth_error( 'invalid_client_metadata', __( 'grant_types may only contain authorization_code and refresh_token.', 'shop-explorer' ) );
		}

		if ( isset( $meta['response_types'] ) && ( ! is_array( $meta['response_types'] ) || array_diff( $meta['response_types'], [ 'code' ] ) ) ) {
			return Server::oauth_error( 'invalid_client_metadata', __( 'response_types may only contain code.', 'shop-explorer' ) );
		}

		if ( isset( $meta['client_name'] ) && ! is_string( $meta['client_name'] ) ) {
			return Server::oauth_error( 'invalid_client_metadata', __( 'client_name must be a string.', 'shop-explorer' ) );
		}

		$name       = self::clean_name( isset( $meta['client_name'] ) ? $meta['client_name'] : '' );
		$client_uri = isset( $meta['client_uri'] ) && is_string( $meta['client_uri'] ) && 0 === stripos( $meta['client_uri'], 'https://' ) ? substr( esc_url_raw( $meta['client_uri'], [ 'https' ] ), 0, 255 ) : '';
		$client_id  = 'ftc_' . Server::random_b64url( 16 );
		$secret     = '';
		$now        = time();

		if ( 'none' !== $method ) {
			$secret = TokenStore::generate_plain( 'semcp_cs_' );
		}

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			[
				'client_id'        => $client_id,
				'kind'             => self::KIND_DCR,
				'client_name'      => $name,
				'client_uri'       => $client_uri,
				'logo_uri'         => '',
				'redirect_uris'    => wp_json_encode( $uris, JSON_UNESCAPED_SLASHES ),
				'application_type' => $type,
				'auth_method'      => $method,
				'secret_hash'      => '' !== $secret ? TokenStore::hash( $secret ) : '',
				'registered_ip'    => Server::client_ip(),
				'created_at'       => gmdate( 'Y-m-d H:i:s', $now ),
			]
		);

		if ( ! $inserted ) {
			return Server::oauth_error( 'server_error', __( 'The app could not be registered.', 'shop-explorer' ), 500 );
		}

		$body = [
			'client_id'                  => $client_id,
			'client_id_issued_at'        => $now,
			'client_name'                => $name,
			'redirect_uris'              => $uris,
			'grant_types'                => array_values( $grant_types ),
			'response_types'             => [ 'code' ],
			'token_endpoint_auth_method' => $method,
			'application_type'           => $type,
		];
		if ( '' !== $client_uri ) {
			$body['client_uri'] = $client_uri;
		}
		if ( '' !== $secret ) {
			$body['client_secret']            = $secret;
			$body['client_secret_expires_at'] = 0;
		}

		$response = new WP_REST_Response( $body, 201 );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}
}
