<?php
/**
 * Connection self-test for Shop Explorer → MCP.
 *
 * Proves the server works from the inside. It cannot prove that a cloud
 * client (Claude.ai, ChatGPT) can reach the site.
 *
 * @since 3.26.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Diagnostics;

use SHOPEXPLORER\MCP\Admin\ConnectPrompts;
use SHOPEXPLORER\MCP\MCP;
use SHOPEXPLORER\MCP\OAuth\Clients;
use SHOPEXPLORER\MCP\OAuth\Server as OAuthServer;
use SHOPEXPLORER\MCP\Safety\RequestContext;
use SHOPEXPLORER\MCP\Server\Endpoint;
use SHOPEXPLORER\MCP\Server\Protocol;
use SHOPEXPLORER\MCP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the staged checks.
 *
 * @since 3.26.0
 */
class SelfTest {

	/**
	 * Runs every stage.
	 *
	 * @return array {ok: bool, rows: [{id,label,status,detail,remedy}]}
	 */
	public static function run() {
		$rows = [];
		$url  = MCP::connector_url();

		// ST-01 Configuration.
		$enabled = Settings::is_enabled();
		$rows[]  = self::row( 'config', __( 'MCP is turned on', 'shop-explorer' ), $enabled ? 'pass' : 'fail', $enabled ? '' : __( 'MCP is off.', 'shop-explorer' ), __( 'Turn on "Enable MCP" above.', 'shop-explorer' ) );

		$oauth_ok = OAuthServer::is_available();
		$rows[]   = self::row( 'oauth', __( 'OAuth sign-in is available', 'shop-explorer' ), $oauth_ok ? 'pass' : 'fail', $oauth_ok ? '' : OAuthServer::unavailable_message(), __( 'Fix the point above. Until then AI clients cannot use one-link sign-in.', 'shop-explorer' ) );

		// ST-02 HTTPS.
		$secure = is_ssl() || 0 === strpos( $url, 'https://' );
		$local  = Endpoint::is_local_environment();
		$rows[] = self::row(
			'https',
			__( 'HTTPS', 'shop-explorer' ),
			$secure ? 'pass' : ( $local ? 'info' : 'fail' ),
			$secure ? '' : ( $local ? __( 'Local development site: plain HTTP is allowed here. On a live site this check needs HTTPS.', 'shop-explorer' ) : __( 'The site does not use HTTPS. AI clients require it.', 'shop-explorer' ) ),
			__( 'Install an SSL certificate. Behind a proxy, make sure WordPress sees HTTPS (X-Forwarded-Proto).', 'shop-explorer' )
		);

		$rows[] = self::client_ip_row();

		if ( $enabled ) {
			$rows[] = self::oauth_clients_row();
		}

		if ( ! $enabled ) {
			return self::finish( $rows );
		}

		// ST-07/08 In-process protocol checks (as the logged-in admin; no credential is created).
		RequestContext::set( 'client', 'Self-test' );
		$protocol = new Protocol();

		$init = $protocol->handle_message(
			[
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'initialize',
				'params'  => [
					'protocolVersion' => '2025-06-18',
					'capabilities'    => new \stdClass(),
					'clientInfo'      => [
						'name'    => 'shopex-self-test',
						'version' => MCP::VERSION,
					],
				],
			]
		);
		$init_ok = isset( $init['body']['result']['serverInfo']['name'] ) && 'shop-explorer' === $init['body']['result']['serverInfo']['name'];
		$rows[]  = self::row( 'initialize', __( 'MCP initialize (2025-06-18)', 'shop-explorer' ), $init_ok ? 'pass' : 'fail', $init_ok ? 'protocolVersion ' . $init['body']['result']['protocolVersion'] : wp_json_encode( $init['body'] ), '' );

		$discover = $protocol->handle_message(
			[
				'jsonrpc' => '2.0',
				'id'      => 2,
				'method'  => 'server/discover',
				'params'  => [
					'_meta' => [
						Protocol::META_VERSION      => '2026-07-28',
						Protocol::META_CAPABILITIES => new \stdClass(),
					],
				],
			]
		);
		$discover_ok = isset( $discover['body']['result']['supportedVersions'] );
		$rows[]      = self::row( 'discover', __( 'MCP server/discover (2026-07-28)', 'shop-explorer' ), $discover_ok ? 'pass' : 'fail', $discover_ok ? implode( ', ', $discover['body']['result']['supportedVersions'] ) : wp_json_encode( $discover['body'] ), '' );

		$list     = $protocol->handle_message(
			[
				'jsonrpc' => '2.0',
				'id'      => 3,
				'method'  => 'tools/list',
			]
		);
		$tools    = isset( $list['body']['result']['tools'] ) ? $list['body']['result']['tools'] : [];
		$expected = ConnectPrompts::expected_tools();
		$names    = wp_list_pluck( $tools, 'name' );
		sort( $names );
		$list_ok = $names === $expected && count( $names ) > 0;
		$rows[]  = self::row(
			'tools_list',
			__( 'Tool discovery (tools/list)', 'shop-explorer' ),
			$list_ok ? 'pass' : 'fail',
			/* translators: %d: number of tools. */
			sprintf( _n( '%d tool available for this site.', '%d tools available for this site.', count( $names ), 'shop-explorer' ), count( $names ) ),
			__( 'If no tools are listed, reload this page after enabling MCP.', 'shop-explorer' )
		);

		$before = self::checksum();
		$probe  = self::probe_tool( $tools );
		if ( '' === $probe ) {
			$rows[] = self::row( 'tool_call', __( 'Read-only tool call', 'shop-explorer' ), 'warn', __( 'Skipped: no read-only tool without arguments is enabled.', 'shop-explorer' ), '' );
		} else {
			$call    = $protocol->handle_message(
				[
					'jsonrpc' => '2.0',
					'id'      => 4,
					'method'  => 'tools/call',
					'params'  => [
						'name'      => $probe,
						'arguments' => new \stdClass(),
					],
				]
			);
			$call_ok = isset( $call['body']['result']['isError'] ) && false === $call['body']['result']['isError'];
			/* translators: %s: tool name. */
			$rows[]  = self::row( 'tool_call', sprintf( __( 'Read-only tool call (%s)', 'shop-explorer' ), $probe ), $call_ok ? 'pass' : 'fail', $call_ok ? '' : wp_json_encode( isset( $call['body'] ) ? $call['body'] : [] ), '' );
		}

		// OAuth discovery (loopback HTTP).
		if ( $oauth_ok ) {
			$rows = array_merge( $rows, self::discovery_rows( $url ) );
		}

		// Loopback HTTP checks.
		$loopback = self::post( $url, [] );
		if ( is_wp_error( $loopback ) ) {
			$rows[] = self::row( 'reachable', __( 'Endpoint reachable over HTTP', 'shop-explorer' ), 'warn', $loopback->get_error_message(), __( 'Your server cannot call itself (loopback). This does not always mean clients cannot connect; test with a client.', 'shop-explorer' ) );
		} else {
			$code       = (int) wp_remote_retrieve_response_code( $loopback );
			$body       = json_decode( wp_remote_retrieve_body( $loopback ), true );
			$error_code = is_array( $body ) && isset( $body['code'] ) ? $body['code'] : '';
			$json       = is_array( $body );

			$challenge = (string) self::header_value( $loopback, 'www-authenticate' );
			// With OAuth on, the 401 must also carry the discovery pointer (resource_metadata).
			$has_pointer = ! $oauth_ok || false !== strpos( $challenge, 'resource_metadata' );
			$reachable   = 401 === $code && $json && 'mcp_credential_missing' === $error_code && $has_pointer;

			$rows[] = self::row(
				'reachable',
				__( 'Endpoint reachable and rejects requests without a credential', 'shop-explorer' ),
				$reachable ? 'pass' : 'fail',
				/* translators: 1: HTTP status, 2: error code. */
				sprintf( __( 'HTTP %1$d %2$s', 'shop-explorer' ), $code, $error_code ) . ( 401 === $code && ! $has_pointer ? ' ' . __( '(the WWW-Authenticate header with resource_metadata is missing)', 'shop-explorer' ) : '' ),
				404 === $code ? __( 'The REST route is missing: check permalinks or a security plugin that blocks /wp-json.', 'shop-explorer' ) : __( 'A firewall, cache or security plugin may be changing the response.', 'shop-explorer' )
			);

			if ( ! $reachable ) {
				foreach ( [
					'auth_header' => __( 'Authorization header reaches WordPress', 'shop-explorer' ),
					'get_405'     => __( 'GET is refused (no SSE stream)', 'shop-explorer' ),
					'origin'      => __( 'Requests from foreign websites (Origin) are refused', 'shop-explorer' ),
				] as $id => $label ) {
					$rows[] = self::row( $id, $label, 'warn', __( 'Skipped: the endpoint is not reachable over HTTP.', 'shop-explorer' ), __( 'Fix the reachability check first.', 'shop-explorer' ) );
				}

				$after  = self::checksum();
				$rows[] = self::row( 'no_side_effects', __( 'The test changed no orders, products or posts', 'shop-explorer' ), $before === $after ? 'pass' : 'fail', '', '' );

				return self::finish( array_merge( $rows, [ self::public_row( $url ) ] ) );
			}

			$bogus      = self::post( $url, [ 'Authorization' => 'Bearer semcp_at_selftestnotreal' ] );
			$bogus_body = is_wp_error( $bogus ) ? [] : json_decode( wp_remote_retrieve_body( $bogus ), true );
			$bogus_code = is_array( $bogus_body ) && isset( $bogus_body['code'] ) ? $bogus_body['code'] : '';
			$bogus_http = is_wp_error( $bogus ) ? 0 : (int) wp_remote_retrieve_response_code( $bogus );
			$bogus_auth = is_wp_error( $bogus ) ? '' : (string) self::header_value( $bogus, 'www-authenticate' );
			// A fake Bearer token must be refused as invalid_token, with a matching
			// WWW-Authenticate header; "mcp_credential_missing" means the header never reached PHP.
			$passed = 401 === $bogus_http && 'invalid_token' === $bogus_code && ( ! $oauth_ok || false !== strpos( $bogus_auth, 'error="invalid_token"' ) );
			$rows[] = self::row(
				'auth_header',
				__( 'Authorization header reaches WordPress', 'shop-explorer' ),
				$passed ? 'pass' : 'fail',
				$passed
					/* translators: %s: error code. */
					? sprintf( __( 'A fake token was received and refused (%s).', 'shop-explorer' ), $bogus_code )
					/* translators: 1: HTTP status, 2: error code. */
					: sprintf( __( 'HTTP %1$d %2$s: the token was not refused as expected. If this says mcp_credential_missing, the header did not reach PHP.', 'shop-explorer' ), $bogus_http, $bogus_code ),
				__( 'Your server removes the Authorization header. Apache: add to .htaccess: SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1. Nginx: add fastcgi_param HTTP_AUTHORIZATION $http_authorization; to the PHP location.', 'shop-explorer' )
			);

			$get      = wp_remote_get(
				$url,
				[
					'timeout'     => 10,
					'redirection' => 0,
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				]
			);
			$get_code = is_wp_error( $get ) ? 0 : (int) wp_remote_retrieve_response_code( $get );
			$rows[]   = self::row( 'get_405', __( 'GET is refused (no SSE stream)', 'shop-explorer' ), 405 === $get_code || 401 === $get_code ? 'pass' : 'warn', 'HTTP ' . $get_code, '' );

			$origin      = self::post( $url, [ 'Origin' => 'https://evil.example' ] );
			$origin_code = is_wp_error( $origin ) ? 0 : (int) wp_remote_retrieve_response_code( $origin );
			$rows[]      = self::row( 'origin', __( 'Requests from foreign websites (Origin) are refused', 'shop-explorer' ), in_array( $origin_code, [ 401, 403 ], true ) ? 'pass' : 'fail', 'HTTP ' . $origin_code, '' );
		}

		// No side effects.
		$after  = self::checksum();
		$rows[] = self::row( 'no_side_effects', __( 'The test changed no orders, products or posts', 'shop-explorer' ), $before === $after ? 'pass' : 'fail', '', '' );

		$rows[] = self::public_row( $url );

		return self::finish( $rows );
	}

	/**
	 * OAuth discovery rows (PRM, AS metadata, root path-insertion URL).
	 *
	 * @param string $url Connector URL.
	 * @return array
	 */
	private static function discovery_rows( $url ) {
		$rows   = [];
		$issuer = OAuthServer::issuer();
		$remedy = __( 'A security plugin, cache or firewall may block /wp-json. Allow it for the shop-explorer/v1/oauth routes.', 'shop-explorer' );

		// Protected Resource Metadata.
		$prm      = self::get_json( rest_url( MCP::REST_NAMESPACE . '/mcp/oauth/protected-resource' ) );
		$prm_ok   = is_array( $prm['body'] ) && isset( $prm['body']['resource'] ) && $url === $prm['body']['resource'] && isset( $prm['body']['authorization_servers'][0] ) && $issuer === $prm['body']['authorization_servers'][0];
		$rows[]   = self::row(
			'oauth_prm',
			__( 'OAuth discovery: protected resource', 'shop-explorer' ),
			$prm_ok ? 'pass' : 'fail',
			$prm_ok ? '' : ( 0 === $prm['code'] ? $prm['error'] : sprintf( /* translators: %d: HTTP status. */ __( 'HTTP %d: the metadata does not match this connector URL.', 'shop-explorer' ), $prm['code'] ) ),
			$remedy
		);

		// Authorization Server metadata at the issuer path-append URL.
		$as      = self::get_json( $issuer . '/.well-known/oauth-authorization-server' );
		$as_ok   = is_array( $as['body'] ) && isset( $as['body']['issuer'] ) && $issuer === $as['body']['issuer'] && isset( $as['body']['code_challenge_methods_supported'] ) && in_array( 'S256', (array) $as['body']['code_challenge_methods_supported'], true );
		$rows[]  = self::row(
			'oauth_as',
			__( 'OAuth discovery: authorization server', 'shop-explorer' ),
			$as_ok ? 'pass' : 'fail',
			$as_ok ? '' : ( 0 === $as['code'] ? $as['error'] : sprintf( /* translators: %d: HTTP status. */ __( 'HTTP %d: the issuer or S256 support is missing.', 'shop-explorer' ), $as['code'] ) ),
			$remedy
		);

		// Root path-insertion URL (info only: some hosts block /.well-known).
		$path    = (string) wp_parse_url( $url, PHP_URL_PATH );
		$root    = home_url( '/.well-known/oauth-protected-resource' . $path );
		$root_r  = self::get_json( $root );
		$root_ok = is_array( $root_r['body'] ) && isset( $root_r['body']['resource'] ) && $url === $root_r['body']['resource'];
		$rows[]  = self::row(
			'oauth_root',
			__( 'OAuth discovery: root /.well-known address', 'shop-explorer' ),
			$root_ok ? 'pass' : 'info',
			$root_ok ? '' : __( 'Not reachable. Some hosts block /.well-known. Clients fall back to the address in the sign-in challenge, so this is usually fine.', 'shop-explorer' ),
			''
		);

		return $rows;
	}

	/**
	 * Client IP detection row (rate limits and lockouts are counted per IP).
	 * Shows only the IP of the current request.
	 *
	 * @return array
	 */
	private static function client_ip_row() {
		$detected   = OAuthServer::detect_client_ip();
		$configured = '' !== OAuthServer::trusted_proxy_header();
		$proxied    = false;

		foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_TRUE_CLIENT_IP' ] as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$proxied = true;
				break;
			}
		}

		/* translators: 1: source of the IP (REMOTE_ADDR or a header name), 2: IP of this request. */
		$detail = sprintf( __( 'Detected from %1$s. Your IP for this request: %2$s.', 'shop-explorer' ), $detected['source'], $detected['ip'] );
		$warn   = $proxied && ! $configured;

		if ( $warn ) {
			$detail .= ' ' . __( 'This site looks like it is behind a proxy or CDN, so all visitors may share one IP for rate limits and lockouts. Add the shopex_mcp_trusted_proxy_header filter (for example HTTP_CF_CONNECTING_IP on Cloudflare).', 'shop-explorer' );
		}

		return self::row(
			'client_ip',
			__( 'Client IP detection', 'shop-explorer' ),
			$warn ? 'warn' : 'info',
			$detail,
			__( 'Return the header your proxy sets from the shopex_mcp_trusted_proxy_header filter, and optionally list the proxy addresses with shopex_mcp_trusted_proxies.', 'shop-explorer' )
		);
	}

	/**
	 * Registered AI apps row (self-registered clients against the limit).
	 *
	 * @return array
	 */
	private static function oauth_clients_row() {
		$count = Clients::dcr_count();
		$limit = Clients::MAX_DCR_CLIENTS;
		$warn  = $count >= (int) ceil( $limit * 0.8 );

		return self::row(
			'oauth_clients',
			__( 'Registered AI apps', 'shop-explorer' ),
			$warn ? 'warn' : 'info',
			/* translators: 1: number of registered apps, 2: limit. */
			sprintf( __( '%1$d of %2$d app registrations used.', 'shop-explorer' ), $count, $limit ),
			__( 'Unused apps are removed automatically. You can also remove unused apps in Shop Explorer → MCP → Connected clients.', 'shop-explorer' )
		);
	}

	/**
	 * Loopback GET returning decoded JSON.
	 *
	 * @param string $url URL.
	 * @return array {code:int, body:mixed, error:string}
	 */
	private static function get_json( $url ) {
		$res = wp_remote_get(
			$url,
			[
				'timeout'     => 10,
				'redirection' => 0,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				'headers'     => [ 'Accept' => 'application/json' ],
			]
		);
		if ( is_wp_error( $res ) ) {
			return [
				'code'  => 0,
				'body'  => null,
				'error' => $res->get_error_message(),
			];
		}

		return [
			'code'  => (int) wp_remote_retrieve_response_code( $res ),
			'body'  => json_decode( wp_remote_retrieve_body( $res ), true ),
			'error' => '',
		];
	}

	/**
	 * Response header value (string), '' when absent.
	 *
	 * @param array|\WP_Error $res  Response.
	 * @param string          $name Header name.
	 * @return string
	 */
	private static function header_value( $res, $name ) {
		$v = wp_remote_retrieve_header( $res, $name );
		return is_array( $v ) ? implode( ', ', $v ) : (string) $v;
	}

	/**
	 * Public reachability heuristic row.
	 *
	 * @param string $url Connector URL.
	 * @return array
	 */
	private static function public_row( $url ) {
		$host   = (string) wp_parse_url( $url, PHP_URL_HOST );
		$public = ! Endpoint::is_local_host( $host );

		return self::row(
			'public',
			__( 'Reachable by cloud AI clients', 'shop-explorer' ),
			$public ? 'pass' : 'info',
			$public ? '' : __( 'Local or private address: Claude Desktop, Claude Code, Codex, Cursor and VS Code on this computer can connect. Claude.ai and ChatGPT connect from their cloud, so they need a public HTTPS address (a staging site or a tunnel).', 'shop-explorer' ),
			__( 'Use a public HTTPS URL (staging site or a tunnel) for cloud connectors.', 'shop-explorer' )
		);
	}

	/**
	 * Loopback POST with an initialize body.
	 *
	 * @param string $url     URL.
	 * @param array  $headers Extra headers.
	 * @return array|\WP_Error
	 */
	private static function post( $url, array $headers ) {
		return wp_remote_post(
			$url,
			[
				'timeout'     => 10,
				'redirection' => 0,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				'headers'     => array_merge(
					[
						'Content-Type' => 'application/json',
						'Accept'       => 'application/json, text/event-stream',
					],
					$headers
				),
				'body'        => wp_json_encode(
					[
						'jsonrpc' => '2.0',
						'id'      => 1,
						'method'  => 'tools/list',
					]
				),
			]
		);
	}

	/**
	 * A read-only tool that needs no arguments (get-status preferred), or ''.
	 *
	 * @param array $tools tools/list entries.
	 * @return string
	 */
	private static function probe_tool( array $tools ) {
		$found = '';
		foreach ( $tools as $tool ) {
			$readonly = ! empty( $tool['annotations']['readOnlyHint'] );
			$required = isset( $tool['inputSchema']['required'] ) ? (array) $tool['inputSchema']['required'] : [];
			if ( ! $readonly || ! empty( $required ) || '' !== ( isset( $tool['_meta']['shopex/sensitive_policy'] ) ? $tool['_meta']['shopex/sensitive_policy'] : '' ) ) {
				continue;
			}
			if ( 'shopex-get-status' === $tool['name'] ) {
				return $tool['name'];
			}
			if ( '' === $found ) {
				$found = $tool['name'];
			}
		}
		return $found;
	}

	/**
	 * Fingerprint of orders, products and pages/posts.
	 *
	 * @return string
	 */
	private static function checksum() {
		global $wpdb;
		$posts = $wpdb->get_var( "SELECT CONCAT(COUNT(*), ':', IFNULL(MAX(post_modified_gmt),'')) FROM {$wpdb->posts} WHERE post_type IN ('page','post','product','product_variation','shop_order','shop_coupon')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$hpos  = '';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'wc_orders' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$hpos = $wpdb->get_var( "SELECT CONCAT(COUNT(*), ':', IFNULL(MAX(date_updated_gmt),'')) FROM {$wpdb->prefix}wc_orders" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return md5( (string) $posts . '|' . (string) $hpos );
	}

	/**
	 * Result row.
	 *
	 * @param string $id     ID.
	 * @param string $label  Label.
	 * @param string $status pass|warn|fail.
	 * @param string $detail Detail.
	 * @param string $remedy Remedy.
	 * @return array
	 */
	private static function row( $id, $label, $status, $detail, $remedy ) {
		return [
			'id'     => $id,
			'label'  => $label,
			'status' => $status,
			'detail' => (string) $detail,
			'remedy' => in_array( $status, [ 'pass', 'info' ], true ) ? '' : (string) $remedy,
		];
	}

	/**
	 * Final result.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	private static function finish( array $rows ) {
		$ok = true;
		foreach ( $rows as $row ) {
			if ( 'fail' === $row['status'] ) {
				$ok = false;
			}
		}

		return [
			'ok'   => $ok,
			'rows' => $rows,
			'note' => __( 'The self-test proves the server works from the inside. It cannot prove that a cloud client like Claude.ai or ChatGPT can reach this site. After connecting a client, check "Connected clients" for its last-used time.', 'shop-explorer' ),
		];
	}
}
