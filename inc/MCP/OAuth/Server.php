<?php
/**
 * OAuth 2.1 authorization server for the Shop Explorer MCP endpoint: discovery
 * metadata, routes, CORS and the shared helpers.
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\OAuth;

use SHOPEXPLORER\MCP\Admin\ReconnectNotice;
use SHOPEXPLORER\MCP\Auth\Scopes;
use SHOPEXPLORER\MCP\MCP;
use SHOPEXPLORER\MCP\Server\Endpoint;
use SHOPEXPLORER\MCP\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the OAuth routes, the consent page and the root well-known handler.
 *
 * @since 3.28.0
 */
class Server {

	/**
	 * Route prefix (inside MCP::REST_NAMESPACE).
	 */
	const ROUTE_PREFIX = '/mcp/oauth';

	/**
	 * Hooks that must exist on every request (consent page, root well-known).
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'admin_menu', [ Authorize::class, 'register_page' ] );
		add_action( 'admin_init', [ Authorize::class, 'maybe_render' ], 0 );
		add_action( 'init', [ __CLASS__, 'maybe_serve_root_well_known' ], 0 );
		add_action( 'parse_request', [ __CLASS__, 'maybe_serve_root_well_known' ], 0 );
	}

	/**
	 * Registers the OAuth REST routes (called from MCP::register_routes()).
	 *
	 * @return void
	 */
	public static function register_routes() {
		$routes = [
			'/protected-resource'                        => [ 'GET', [ __CLASS__, 'rest_protected_resource' ] ],
			'/.well-known/oauth-authorization-server'    => [ 'GET', [ __CLASS__, 'rest_authorization_server' ] ],
			'/.well-known/openid-configuration'          => [ 'GET', [ __CLASS__, 'rest_authorization_server' ] ],
			'/token'                                     => [ 'POST', [ Token::class, 'handle_token' ] ],
			'/register'                                  => [ 'POST', [ Clients::class, 'handle_register' ] ],
			'/revoke'                                    => [ 'POST', [ Token::class, 'handle_revoke' ] ],
		];

		foreach ( $routes as $route => $config ) {
			register_rest_route(
				MCP::REST_NAMESPACE,
				self::ROUTE_PREFIX . $route,
				[
					'methods'             => [ $config[0], 'OPTIONS' ],
					'callback'            => $config[1],
					'permission_callback' => '__return_true',
				]
			);
		}

		add_filter( 'rest_pre_dispatch', [ __CLASS__, 'pre_dispatch' ], 5, 3 );
		add_filter( 'rest_post_dispatch', [ __CLASS__, 'post_dispatch' ], 10, 3 );
		add_filter( 'rest_pre_serve_request', [ __CLASS__, 'pre_serve' ], 20, 4 );
	}

	/**
	 * Whether a REST route belongs to the OAuth routes.
	 *
	 * @param string $route Route.
	 * @return bool
	 */
	public static function is_oauth_route( $route ) {
		$prefix = '/' . MCP::REST_NAMESPACE . self::ROUTE_PREFIX . '/';
		return 0 === stripos( (string) $route, $prefix );
	}

	/**
	 * OPTIONS answers 204; unavailable server answers 404 before any handler runs.
	 *
	 * @param mixed           $result  Pre-dispatch result.
	 * @param mixed           $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function pre_dispatch( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof WP_REST_Request || ! self::is_oauth_route( $request->get_route() ) ) {
			return $result;
		}

		if ( 'OPTIONS' === $request->get_method() ) {
			return new WP_REST_Response( null, 204 );
		}

		if ( ! self::is_available() ) {
			return new WP_Error( 'oauth_unavailable', self::unavailable_message(), [ 'status' => 404, 'reason' => self::unavailable_reason() ] );
		}

		return $result;
	}

	/**
	 * no-store and CORS headers on every OAuth response.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   Server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function post_dispatch( $response, $server, $request ) {
		if ( ! $response instanceof WP_REST_Response || ! $request instanceof WP_REST_Request || ! self::is_oauth_route( $request->get_route() ) ) {
			return $response;
		}

		foreach ( self::cors_headers() as $name => $value ) {
			$response->header( $name, $value );
		}
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );

		return $response;
	}

	/**
	 * Core sends credentialed CORS headers for the request Origin after the
	 * response headers; replace them with the public, cookie-less set.
	 *
	 * @param bool             $served  Served.
	 * @param mixed            $result  Result.
	 * @param WP_REST_Request  $request Request.
	 * @param \WP_REST_Server  $server  Server.
	 * @return bool
	 */
	public static function pre_serve( $served, $result, $request, $server ) {
		if ( ! $request instanceof WP_REST_Request || ! self::is_oauth_route( $request->get_route() ) || ! $server instanceof \WP_REST_Server ) {
			return $served;
		}

		foreach ( self::cors_headers() as $name => $value ) {
			$server->send_header( $name, $value );
		}
		$server->remove_header( 'Access-Control-Allow-Credentials' );

		return $served;
	}

	/**
	 * Public CORS headers.
	 *
	 * @return array
	 */
	public static function cors_headers() {
		return [
			'Access-Control-Allow-Origin'  => '*',
			'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
			'Access-Control-Allow-Headers' => 'Authorization, Content-Type, MCP-Protocol-Version',
		];
	}

	/**
	 * Whether OAuth can run on this site.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return '' === self::unavailable_reason();
	}

	/**
	 * Machine reason when unavailable ('' when available).
	 *
	 * @return string mcp_disabled|permalinks|https|''
	 */
	public static function unavailable_reason() {
		if ( ! Settings::is_enabled() ) {
			return 'mcp_disabled';
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return 'permalinks';
		}
		if ( ! is_ssl() && ! Endpoint::is_local_environment() ) {
			return 'https';
		}
		return '';
	}

	/**
	 * Human message for the unavailable reason.
	 *
	 * @return string
	 */
	public static function unavailable_message() {
		switch ( self::unavailable_reason() ) {
			case 'mcp_disabled':
				return __( 'Shop Explorer MCP is turned off. Turn it on in Shop Explorer → MCP.', 'shop-explorer' );
			case 'permalinks':
				return __( 'One-link sign-in needs pretty permalinks. Choose any structure other than "Plain" in Settings → Permalinks.', 'shop-explorer' );
			case 'https':
				return __( 'One-link sign-in needs HTTPS. Serve this site over https:// first.', 'shop-explorer' );
			default:
				return '';
		}
	}

	/**
	 * Issuer identifier.
	 *
	 * @return string
	 */
	public static function issuer() {
		return untrailingslashit( rest_url( MCP::REST_NAMESPACE . self::ROUTE_PREFIX ) );
	}

	/**
	 * Protected Resource Metadata URL.
	 *
	 * @return string
	 */
	public static function prm_url() {
		return rest_url( MCP::REST_NAMESPACE . self::ROUTE_PREFIX . '/protected-resource' );
	}

	/**
	 * Consent page URL.
	 *
	 * @return string
	 */
	public static function authorization_endpoint() {
		return admin_url( 'admin.php?page=' . Authorize::PAGE );
	}

	/**
	 * URL of an OAuth endpoint below the issuer.
	 *
	 * @param string $path token|register|revoke.
	 * @return string
	 */
	public static function endpoint_url( $path ) {
		return self::issuer() . '/' . $path;
	}

	/**
	 * Shop Explorer → MCP tab.
	 *
	 * @return string
	 */
	public static function settings_url() {
		return class_exists( ReconnectNotice::class ) ? ReconnectNotice::settings_url() : admin_url( 'admin.php?page=shop-explorer#/mcp' );
	}

	/**
	 * RFC 9728 Protected Resource Metadata.
	 *
	 * @return array
	 */
	public static function protected_resource_metadata() {
		return [
			'resource'                 => MCP::connector_url(),
			'authorization_servers'    => [ self::issuer() ],
			'scopes_supported'         => Scopes::all(),
			'bearer_methods_supported' => [ 'header' ],
			/* translators: %s: site name */
			'resource_name'            => sprintf( __( 'Shop Explorer on %s', 'shop-explorer' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
		];
	}

	/**
	 * RFC 8414 Authorization Server Metadata.
	 *
	 * @return array
	 */
	public static function authorization_server_metadata() {
		$auth_methods = [ 'none', 'client_secret_post', 'client_secret_basic' ];

		return [
			'issuer'                                     => self::issuer(),
			'authorization_endpoint'                     => self::authorization_endpoint(),
			'token_endpoint'                             => self::endpoint_url( 'token' ),
			'registration_endpoint'                      => self::endpoint_url( 'register' ),
			'revocation_endpoint'                        => self::endpoint_url( 'revoke' ),
			'response_types_supported'                   => [ 'code' ],
			'grant_types_supported'                      => [ 'authorization_code', 'refresh_token' ],
			'code_challenge_methods_supported'           => [ 'S256' ],
			'token_endpoint_auth_methods_supported'      => $auth_methods,
			'revocation_endpoint_auth_methods_supported' => $auth_methods,
			'scopes_supported'                           => Scopes::all(),
			'client_id_metadata_document_supported'      => true,
			'authorization_response_iss_parameter_supported' => true,
			'service_documentation'                      => self::settings_url(),
		];
	}

	/**
	 * GET /oauth/protected-resource.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_protected_resource() {
		return new WP_REST_Response( self::protected_resource_metadata(), 200 );
	}

	/**
	 * GET /oauth/.well-known/oauth-authorization-server (and openid-configuration).
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_authorization_server() {
		return new WP_REST_Response( self::authorization_server_metadata(), 200 );
	}

	/**
	 * Path part of a URL, without a trailing slash.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function url_path( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return untrailingslashit( $path );
	}

	/**
	 * Root well-known paths (path-insertion form) => metadata builder.
	 *
	 * @return array
	 */
	public static function root_well_known_paths() {
		$issuer_path = self::url_path( self::issuer() );

		return [
			'/.well-known/oauth-protected-resource' . self::url_path( MCP::connector_url() ) => 'protected_resource_metadata',
			'/.well-known/oauth-authorization-server' . $issuer_path => 'authorization_server_metadata',
			'/.well-known/openid-configuration' . $issuer_path       => 'authorization_server_metadata',
		];
	}

	/**
	 * Serves the exact root well-known paths before WordPress routing.
	 * Never serves the bare /.well-known/oauth-* documents.
	 *
	 * @return void
	 */
	public static function maybe_serve_root_well_known() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}

		$uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( false === strpos( $uri, '/.well-known/' ) ) {
			return;
		}

		$path = untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$map  = self::root_well_known_paths();

		if ( ! isset( $map[ $path ] ) || ! self::is_available() ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( ! headers_sent() ) {
			foreach ( self::cors_headers() as $name => $value ) {
				header( $name . ': ' . $value );
			}
			header( 'Cache-Control: no-store' );
			header( 'Pragma: no-cache' );
			header( 'X-Content-Type-Options: nosniff' );
		}

		if ( 'OPTIONS' === $method ) {
			status_header( 204 );
			exit;
		}

		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			status_header( 405 );
			header( 'Allow: GET, OPTIONS' );
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		if ( 'GET' === $method ) {
			$builder = $map[ $path ];
			echo wp_json_encode( self::$builder(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		exit;
	}

	/**
	 * Resource normalisation (§3.5): lower-case scheme and host, no fragment,
	 * no trailing slash.
	 *
	 * @param mixed $url URL.
	 * @return string '' when not a URL.
	 */
	public static function normalize_resource( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		$hash = strpos( $url, '#' );
		if ( false !== $hash ) {
			$url = substr( $url, 0, $hash );
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$out = strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] );
		if ( isset( $parts['port'] ) ) {
			$out .= ':' . (int) $parts['port'];
		}
		$out .= isset( $parts['path'] ) ? $parts['path'] : '';
		if ( isset( $parts['query'] ) ) {
			$out .= '?' . $parts['query'];
		}

		return rtrim( $out, '/' );
	}

	/**
	 * Whether a resource matches the connector URL.
	 *
	 * @param mixed $resource Resource.
	 * @return bool
	 */
	public static function resource_matches( $resource ) {
		$given = self::normalize_resource( $resource );
		return '' !== $given && hash_equals( self::normalize_resource( MCP::connector_url() ), $given );
	}

	/**
	 * Canonical resource value stored on codes, grants and tokens.
	 *
	 * @return string
	 */
	public static function canonical_resource() {
		return self::normalize_resource( MCP::connector_url() );
	}

	/**
	 * Client IP used for rate limits, lockouts, last_ip and the audit log.
	 *
	 * REMOTE_ADDR by default. A proxy header is only used when the site owner
	 * names it with the `shopex_mcp_trusted_proxy_header` filter (for example
	 * HTTP_CF_CONNECTING_IP, HTTP_X_REAL_IP or HTTP_X_FORWARDED_FOR). When the
	 * `shopex_mcp_trusted_proxies` filter returns IPs/CIDRs, the header is
	 * honoured only for requests whose REMOTE_ADDR is one of them.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$detected = self::detect_client_ip();
		return $detected['ip'];
	}

	/**
	 * Detects the client IP and where it came from.
	 *
	 * @return array { ip: string, source: string } source is 'REMOTE_ADDR' or the header name.
	 */
	public static function detect_client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$remote = filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';
		$out    = [
			'ip'     => $remote,
			'source' => 'REMOTE_ADDR',
		];

		$header = self::trusted_proxy_header();
		if ( '' === $header || empty( $_SERVER[ $header ] ) || ! is_string( $_SERVER[ $header ] ) ) {
			return $out;
		}

		$proxies = self::trusted_proxies();
		if ( ! empty( $proxies ) && ! self::ip_in_list( $remote, $proxies ) ) {
			return $out;
		}

		$raw    = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$values = array_map( 'trim', explode( ',', substr( $raw, 0, 2000 ) ) );

		// Rightmost first: the last entry is what the nearest proxy saw.
		for ( $i = count( $values ) - 1; $i >= 0; $i-- ) {
			$candidate = self::strip_port( $values[ $i ] );
			if ( ! filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
				break;
			}
			if ( ! empty( $proxies ) && $i > 0 && self::ip_in_list( $candidate, $proxies ) ) {
				continue;
			}
			return [
				'ip'     => $candidate,
				'source' => $header,
			];
		}

		return $out;
	}

	/**
	 * $_SERVER key of the trusted proxy header ('' = none, the default).
	 *
	 * @return string
	 */
	public static function trusted_proxy_header() {
		$header = apply_filters( 'shopex_mcp_trusted_proxy_header', '' );
		if ( ! is_string( $header ) ) {
			return '';
		}
		$header = strtoupper( str_replace( '-', '_', trim( $header ) ) );
		if ( '' === $header || 'REMOTE_ADDR' === $header || ! preg_match( '/^[A-Z0-9_]{1,64}$/', $header ) ) {
			return '';
		}
		// Accept "X-Forwarded-For" as well as "HTTP_X_FORWARDED_FOR".
		return 0 === strpos( $header, 'HTTP_' ) ? $header : 'HTTP_' . $header;
	}

	/**
	 * Trusted proxy IPs/CIDRs (empty = any REMOTE_ADDR, when a header is named).
	 *
	 * @return string[]
	 */
	public static function trusted_proxies() {
		$list = apply_filters( 'shopex_mcp_trusted_proxies', [] );
		if ( is_string( $list ) ) {
			$list = explode( ',', $list );
		}
		if ( ! is_array( $list ) ) {
			return [];
		}
		$out = [];
		foreach ( $list as $entry ) {
			if ( is_string( $entry ) && '' !== trim( $entry ) ) {
				$out[] = trim( $entry );
			}
		}
		return $out;
	}

	/**
	 * Removes a port from "1.2.3.4:567" or "[::1]:567"; strips IPv6 brackets.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function strip_port( $value ) {
		$value = trim( (string) $value, " \t\"" );
		if ( preg_match( '/^\[([0-9a-fA-F:.]+)\](?::\d+)?$/', $value, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $value, $m ) ) {
			return $m[1];
		}
		return $value;
	}

	/**
	 * Whether an IP matches any entry (exact IP or CIDR, IPv4 or IPv6).
	 *
	 * @param string   $ip   IP.
	 * @param string[] $list Entries.
	 * @return bool
	 */
	public static function ip_in_list( $ip, array $list ) {
		foreach ( $list as $entry ) {
			if ( self::ip_matches( $ip, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an IP matches one IP or CIDR.
	 *
	 * @param string $ip    IP.
	 * @param string $entry IP or CIDR.
	 * @return bool
	 */
	public static function ip_matches( $ip, $entry ) {
		$entry = trim( (string) $entry );
		$bits  = null;
		if ( false !== strpos( $entry, '/' ) ) {
			list( $entry, $bits ) = explode( '/', $entry, 2 );
			if ( ! ctype_digit( $bits ) ) {
				return false;
			}
			$bits = (int) $bits;
		}

		$ip_bin    = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		$entry_bin = filter_var( $entry, FILTER_VALIDATE_IP ) ? inet_pton( $entry ) : false;
		if ( false === $ip_bin || false === $entry_bin || strlen( $ip_bin ) !== strlen( $entry_bin ) ) {
			return false;
		}

		$max = strlen( $ip_bin ) * 8;
		if ( null === $bits ) {
			$bits = $max;
		}
		if ( $bits < 0 || $bits > $max ) {
			return false;
		}

		$bytes = intdiv( $bits, 8 );
		if ( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $entry_bin, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $entry_bin[ $bytes ] ) & $mask );
	}

	/**
	 * Random base64url string.
	 *
	 * @param int $bytes Random bytes.
	 * @return string
	 */
	public static function random_b64url( $bytes ) {
		return rtrim( strtr( base64_encode( random_bytes( $bytes ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * RFC 6749 error response.
	 *
	 * @param string $error       Error code.
	 * @param string $description Description.
	 * @param int    $status      HTTP status.
	 * @return WP_REST_Response
	 */
	public static function oauth_error( $error, $description, $status = 400 ) {
		$response = new WP_REST_Response(
			[
				'error'             => $error,
				'error_description' => $description,
			],
			$status
		);
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Request parameters from a form or JSON body (never the query string).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public static function body_params( WP_REST_Request $request ) {
		$params = $request->get_body_params();
		if ( empty( $params ) ) {
			$json   = $request->get_json_params();
			$params = is_array( $json ) ? $json : [];
		}
		return is_array( $params ) ? $params : [];
	}

	/**
	 * String parameter, or '' when missing or not a string.
	 *
	 * @param array  $params Params.
	 * @param string $key    Key.
	 * @return string
	 */
	public static function str( array $params, $key ) {
		return isset( $params[ $key ] ) && is_string( $params[ $key ] ) ? $params[ $key ] : '';
	}

	/**
	 * Builds a redirect URL: the URI plus a correctly appended, encoded query.
	 *
	 * @param string $uri    Validated redirect URI (no fragment).
	 * @param array  $params Query parameters (empty values are skipped).
	 * @return string
	 */
	public static function build_redirect( $uri, array $params ) {
		$pairs = [];
		foreach ( $params as $key => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			$pairs[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
		}

		if ( empty( $pairs ) ) {
			return $uri;
		}

		$sep = false === strpos( $uri, '?' ) ? '?' : ( in_array( substr( $uri, -1 ), [ '?', '&' ], true ) ? '' : '&' );

		return $uri . $sep . implode( '&', $pairs );
	}
}
