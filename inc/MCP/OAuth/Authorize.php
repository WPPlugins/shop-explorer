<?php
/**
 * Authorization endpoint: the consent page at
 * wp-admin/admin.php?page=shop-explorer-mcp-authorize.
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\OAuth;

use SHOPEXPLORER\MCP\Auth\Durations;
use SHOPEXPLORER\MCP\Auth\Scopes;
use SHOPEXPLORER\MCP\Safety\AuditLog;
use SHOPEXPLORER\MCP\Safety\RequestContext;
use SHOPEXPLORER\MCP\Server\Endpoint;
use SHOPEXPLORER\MCP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Validates authorization requests and renders the standalone consent page.
 *
 * @since 3.28.0
 */
class Authorize {

	/**
	 * Hidden admin page slug.
	 */
	const PAGE = 'shop-explorer-mcp-authorize';

	/**
	 * Nonce action.
	 */
	const NONCE = 'shopex_mcp_authorize';

	/**
	 * Request parameters carried from GET to POST.
	 */
	const PARAMS = [ 'client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'resource', 'scope', 'state' ];

	/**
	 * Registers the hidden admin page (no menu entry).
	 *
	 * @return void
	 */
	public static function register_page() {
		add_submenu_page(
			'',
			__( 'Connect an AI app', 'shop-explorer' ),
			__( 'Connect an AI app', 'shop-explorer' ),
			Endpoint::required_capability(),
			self::PAGE,
			'__return_null'
		);
	}

	/**
	 * Renders the consent page on admin_init (before any admin chrome) and exits.
	 *
	 * @return void
	 */
	public static function maybe_render() {
		global $pagenow;

		if ( wp_doing_ajax() || 'admin.php' !== $pagenow || ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		self::send_headers();

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'POST' === $method ) {
			$outcome = self::handle_post( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle_post().
		} else {
			$outcome = self::handle_get( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		self::emit( $outcome );
		exit;
	}

	/**
	 * Security headers for the consent page (I7).
	 *
	 * @return void
	 */
	private static function send_headers() {
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( 'Pragma: no-cache' );
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'; default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'" );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	/**
	 * Sends an outcome: a redirect to a validated URI or an HTML page.
	 *
	 * @param array $outcome { type: redirect|page|error, ... }.
	 * @return void
	 */
	private static function emit( array $outcome ) {
		if ( 'redirect' === $outcome['type'] ) {
			// Only reached with a redirect_uri validated against the client.
			wp_redirect( $outcome['url'], 302, 'Shop Explorer MCP' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			return;
		}

		status_header( 'error' === $outcome['type'] ? 400 : 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $outcome['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}

	/**
	 * GET: validate and show the consent form.
	 *
	 * @param array $input Unslashed query vars.
	 * @return array Outcome.
	 */
	public static function handle_get( array $input ) {
		$checked = self::validate( $input );

		if ( 'ok' !== $checked['type'] ) {
			return $checked;
		}

		return [
			'type' => 'page',
			'html' => self::consent_html( $checked['request'], $checked['client'] ),
		];
	}

	/**
	 * POST: verify the nonce, revalidate everything, then allow or deny.
	 *
	 * @param array $input Unslashed POST body.
	 * @return array Outcome.
	 */
	public static function handle_post( array $input ) {
		$nonce = isset( $input['_wpnonce'] ) && is_string( $input['_wpnonce'] ) ? $input['_wpnonce'] : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return self::error_page( __( 'This sign-in page has expired. Go back to your AI app and start the connection again.', 'shop-explorer' ) );
		}

		$checked = self::validate( $input );
		if ( 'ok' !== $checked['type'] ) {
			return $checked;
		}

		$req    = $checked['request'];
		$client = $checked['client'];

		RequestContext::set( 'client', Clients::label( $client ) );

		$decision = isset( $input['decision'] ) && is_string( $input['decision'] ) ? $input['decision'] : '';

		if ( 'allow' !== $decision ) {
			AuditLog::record(
				[
					'tool'        => 'oauth_consent',
					'result_code' => 'denied',
					'args'        => [ 'client' => self::short_client_id( $client['client_id'] ) ],
				]
			);

			return self::redirect_with(
				$req['redirect_uri'],
				[
					'error' => 'access_denied',
					'state' => $req['state'],
				]
			);
		}

		$chosen = isset( $input['scopes'] ) && is_array( $input['scopes'] ) ? array_filter( $input['scopes'], 'is_string' ) : [];
		$scopes = array_values( array_intersect( Scopes::grantable(), array_merge( [ Scopes::READ ], $chosen ) ) );

		$duration = Durations::sanitize( isset( $input['duration'] ) ? $input['duration'] : '' );

		$code = Codes::create(
			[
				'client_id'      => $client['client_id'],
				'user_id'        => get_current_user_id(),
				'redirect_uri'   => $req['redirect_uri'],
				'code_challenge' => $req['code_challenge'],
				'resource'       => Server::canonical_resource(),
				'scopes'         => $scopes,
				'duration'       => $duration,
			]
		);

		if ( '' === $code ) {
			return self::redirect_with(
				$req['redirect_uri'],
				[
					'error'             => 'server_error',
					'error_description' => 'The authorization code could not be created.',
					'state'             => $req['state'],
				]
			);
		}

		AuditLog::record(
			[
				'tool'        => 'oauth_consent',
				'result_code' => 'granted',
				'args'        => [
					'client'   => self::short_client_id( $client['client_id'] ),
					'scopes'   => Scopes::to_string( $scopes ),
					'duration' => $duration,
				],
			]
		);

		return self::redirect_with(
			$req['redirect_uri'],
			[
				'code'  => $code,
				'state' => $req['state'],
			]
		);
	}

	/**
	 * Client ID shortened for the audit log.
	 *
	 * @param string $client_id Client ID.
	 * @return string
	 */
	private static function short_client_id( $client_id ) {
		return substr( (string) $client_id, 0, 60 );
	}

	/**
	 * Redirect outcome with `iss` added.
	 *
	 * @param string $uri    Validated redirect URI.
	 * @param array  $params Params.
	 * @return array
	 */
	private static function redirect_with( $uri, array $params ) {
		$params['iss'] = Server::issuer();

		return [
			'type' => 'redirect',
			'url'  => Server::build_redirect( $uri, $params ),
		];
	}

	/**
	 * Validates an authorization request in the order of §4.5.
	 *
	 * @param array $input Raw params.
	 * @return array { type: ok, request, client } or an error/redirect outcome.
	 */
	public static function validate( array $input ) {
		if ( ! Server::is_available() ) {
			return self::error_page( Server::unavailable_message() );
		}

		if ( ! is_user_logged_in() || ! current_user_can( Endpoint::required_capability() ) ) {
			return self::error_page( __( 'Your WordPress account is not allowed to connect AI apps to Shop Explorer. Sign in as a site administrator.', 'shop-explorer' ) );
		}

		$req = [];
		foreach ( self::PARAMS as $key ) {
			$req[ $key ] = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? $input[ $key ] : '';
		}

		// 1. client_id resolves (error page, never a redirect).
		$client = Clients::resolve( $req['client_id'] );
		if ( ! $client ) {
			return self::error_page( __( 'This app is not recognised. Its client ID is missing, unknown, or its metadata could not be verified. Start the connection again from your AI app.', 'shop-explorer' ) );
		}

		// 2. redirect_uri is allowed (error page, never a redirect).
		if ( ! Clients::redirect_allowed( $client, $req['redirect_uri'] ) ) {
			return self::error_page( __( 'The return address sent by this app is not registered for it, so Shop Explorer will not send you there.', 'shop-explorer' ) );
		}

		if ( strlen( $req['state'] ) > 1024 ) {
			$req['state'] = '';
			$too_long     = true;
		}

		$fail = function ( $error, $description ) use ( $req ) {
			return self::redirect_with(
				$req['redirect_uri'],
				[
					'error'             => $error,
					'error_description' => $description,
					'state'             => $req['state'],
				]
			);
		};

		if ( ! empty( $too_long ) ) {
			return $fail( 'invalid_request', 'state is too long.' );
		}

		// 3. response_type.
		if ( 'code' !== $req['response_type'] ) {
			return $fail( 'unsupported_response_type', 'response_type must be code.' );
		}

		// 4. PKCE S256.
		if ( 'S256' !== $req['code_challenge_method'] || ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $req['code_challenge'] ) ) {
			return $fail( 'invalid_request', 'PKCE with code_challenge_method=S256 is required.' );
		}

		// 5. resource.
		if ( '' === $req['resource'] || ! Server::resource_matches( $req['resource'] ) ) {
			return $fail( 'invalid_target', 'resource must be this site\'s Shop Explorer MCP URL.' );
		}

		// 6. scope.
		if ( '' === trim( $req['scope'] ) ) {
			$requested = [ Scopes::READ, Scopes::WRITE ];
		} else {
			$requested = preg_split( '/\s+/', trim( $req['scope'] ), -1, PREG_SPLIT_NO_EMPTY );
			if ( array_diff( $requested, Scopes::all() ) ) {
				return $fail( 'invalid_scope', 'Unknown scope requested.' );
			}
		}

		$req['requested_scopes'] = Scopes::parse( Scopes::to_string( $requested ) );

		return [
			'type'    => 'ok',
			'request' => $req,
			'client'  => $client,
		];
	}

	/**
	 * Error outcome (HTML page, no redirect).
	 *
	 * @param string $message Message.
	 * @return array
	 */
	private static function error_page( $message ) {
		$body  = '<h1>' . esc_html__( 'Cannot connect this app', 'shop-explorer' ) . '</h1>';
		$body .= '<p class="ft-error" role="alert">' . esc_html( $message ) . '</p>';
		$body .= '<p class="ft-muted">' . esc_html__( 'You can close this window.', 'shop-explorer' ) . '</p>';

		return [
			'type' => 'error',
			'html' => self::document( __( 'Cannot connect', 'shop-explorer' ), $body ),
		];
	}

	/**
	 * Consent form HTML.
	 *
	 * @param array $req    Validated request.
	 * @param array $client Client row.
	 * @return string
	 */
	private static function consent_html( array $req, array $client ) {
		$site       = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$name       = Clients::label( $client );
		$verified   = Clients::KIND_CIMD === $client['kind'];
		$redir_host = (string) wp_parse_url( $req['redirect_uri'], PHP_URL_HOST );
		$loopback   = Clients::is_loopback_uri( $req['redirect_uri'] );
		$user       = wp_get_current_user();
		$labels     = Scopes::labels();
		$grantable  = Scopes::grantable();
		$requested  = $req['requested_scopes'];
		$default    = Durations::sanitize( Settings::get( 'default_duration' ) );

		$h  = '<p class="ft-site">' . esc_html( $site ) . '</p>';
		/* translators: %s: app name */
		$h .= '<h1>' . esc_html( sprintf( __( '%s wants to use Shop Explorer on this site', 'shop-explorer' ), $name ) ) . '</h1>';

		$h .= '<div class="ft-client">';
		if ( $verified ) {
			$h .= '<span class="ft-badge ft-badge-ok">' . esc_html(
				/* translators: %s: domain */
				sprintf( __( 'Verified domain: %s', 'shop-explorer' ), Clients::domain( $client ) )
			) . '</span>';
		} else {
			$h .= '<span class="ft-badge ft-badge-warn">' . esc_html__( 'Unverified app (self-registered)', 'shop-explorer' ) . '</span>';
		}
		$h .= '</div>';

		/* translators: %s: WordPress user display name */
		$h .= '<p>' . esc_html( sprintf( __( 'Signed in as %s. The app will act as you, limited to the access you choose below.', 'shop-explorer' ), $user->display_name ) ) . '</p>';

		/* translators: %s: host name */
		$h .= '<p class="ft-redirect">' . esc_html( sprintf( __( 'After you approve, you\'ll be sent to: %s', 'shop-explorer' ), $redir_host ) ) . '</p>';

		if ( $loopback ) {
			$h .= '<p class="ft-warning" role="note">' . esc_html__( 'This is an app on your computer. Only continue if you started this connection yourself.', 'shop-explorer' ) . '</p>';
		}

		$h .= '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">';
		$h .= wp_nonce_field( self::NONCE, '_wpnonce', false, false );

		foreach ( self::PARAMS as $key ) {
			$h .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $req[ $key ] ) . '">';
		}

		$h .= '<fieldset><legend>' . esc_html__( 'Allow access to', 'shop-explorer' ) . '</legend>';

		foreach ( Scopes::all() as $scope ) {
			if ( ! in_array( $scope, $grantable, true ) ) {
				continue;
			}

			$id      = 'ft-scope-' . sanitize_html_class( str_replace( ':', '-', $scope ) );
			$fixed   = Scopes::READ === $scope;
			$checked = $fixed || in_array( $scope, $requested, true );
			$label   = isset( $labels[ $scope ] ) ? $labels[ $scope ] : [ 'label' => $scope, 'description' => '' ];

			$h .= '<div class="ft-scope">';
			$h .= '<input type="checkbox" id="' . esc_attr( $id ) . '" name="scopes[]" value="' . esc_attr( $scope ) . '"' . ( $checked ? ' checked' : '' ) . ( $fixed ? ' disabled' : '' ) . '>';
			$h .= '<label for="' . esc_attr( $id ) . '"><strong>' . esc_html( $label['label'] ) . '</strong>';
			if ( $fixed ) {
				$h .= ' <span class="ft-muted">' . esc_html__( '(always included)', 'shop-explorer' ) . '</span>';
			}
			$h .= '<span class="ft-desc">' . esc_html( $label['description'] ) . '</span></label>';
			$h .= '</div>';
		}

		$h .= '</fieldset>';

		$h .= '<p class="ft-field"><label for="ft-duration">' . esc_html__( 'Allow access for', 'shop-explorer' ) . '</label> ';
		$h .= '<select id="ft-duration" name="duration">';
		foreach ( Durations::labels() as $key => $text ) {
			$h .= '<option value="' . esc_attr( $key ) . '"' . selected( $default, $key, false ) . '>' . esc_html( $text ) . '</option>';
		}
		$h .= '</select></p>';

		$h .= '<p class="ft-muted">' . esc_html__( 'You can revoke or extend this connection any time in Shop Explorer → MCP → Connected clients.', 'shop-explorer' ) . '</p>';

		$h .= '<div class="ft-actions">';
		$h .= '<button type="submit" name="decision" value="deny" class="ft-button">' . esc_html__( 'Deny', 'shop-explorer' ) . '</button>';
		$h .= '<button type="submit" name="decision" value="allow" class="ft-button ft-primary">' . esc_html__( 'Allow', 'shop-explorer' ) . '</button>';
		$h .= '</div>';
		$h .= '</form>';

		/* translators: %s: app name */
		return self::document( sprintf( __( 'Connect %s', 'shop-explorer' ), $name ), $h );
	}

	/**
	 * Full standalone HTML document.
	 *
	 * @param string $title Title (plain text).
	 * @param string $body  Escaped body HTML.
	 * @return string
	 */
	private static function document( $title, $body ) {
		$css = 'html{background:#f0f0f1}body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;font-size:14px;line-height:1.5;color:#1d2327}'
			. 'main{max-width:480px;margin:48px auto;padding:28px 32px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;box-shadow:0 1px 1px rgba(0,0,0,.04)}'
			. 'h1{font-size:20px;line-height:1.3;margin:4px 0 16px;font-weight:600}'
			. '.ft-site{margin:0;color:#50575e;font-size:13px}'
			. '.ft-badge{display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;border:1px solid}'
			. '.ft-badge-ok{background:#edfaef;border-color:#68de7c;color:#00450c}'
			. '.ft-badge-warn{background:#fcf9e8;border-color:#dba617;color:#614200}'
			. '.ft-client{margin:0 0 12px}'
			. '.ft-redirect{font-weight:600}'
			. '.ft-warning{padding:10px 12px;background:#fcf9e8;border:1px solid #dba617;border-radius:4px;color:#614200}'
			. '.ft-error{padding:10px 12px;background:#fcf0f1;border:1px solid #d63638;border-radius:4px;color:#8a2424}'
			. 'fieldset{border:1px solid #dcdcde;border-radius:4px;padding:8px 14px 12px;margin:16px 0}'
			. 'legend{font-weight:600;padding:0 4px}'
			. '.ft-scope{display:flex;gap:10px;align-items:flex-start;padding:8px 0}'
			. '.ft-scope input{margin-top:3px}'
			. '.ft-desc{display:block;color:#50575e;font-size:13px}'
			. '.ft-muted{color:#646970;font-size:13px}'
			. '.ft-field label{font-weight:600}'
			. 'select{min-height:30px;padding:0 24px 0 8px;border:1px solid #8c8f94;border-radius:4px;font-size:14px}'
			. '.ft-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:20px}'
			. '.ft-button{min-height:32px;padding:0 14px;font-size:14px;border-radius:3px;border:1px solid #2271b1;background:#f6f7f7;color:#2271b1;cursor:pointer}'
			. '.ft-primary{background:#2271b1;color:#fff}'
			. '.ft-button:focus,select:focus,input:focus{outline:2px solid #2271b1;outline-offset:2px}'
			. '.ft-primary:hover{background:#135e96;border-color:#135e96}';

		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8">'
			. '<meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<meta name="robots" content="noindex,nofollow">'
			. '<meta name="referrer" content="no-referrer">'
			. '<title>' . esc_html( $title ) . '</title><style>' . $css . '</style></head>'
			. '<body><main>' . $body . '</main></body></html>';
	}
}
