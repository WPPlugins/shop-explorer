<?php
/**
 * Admin REST API used by Shop Explorer → MCP (shop-explorer/v1/admin/*).
 *
 * Cookie authentication with the wp_rest nonce and manage_woocommerce only.
 *
 * @since 3.26.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Admin;

use SHOPEXPLORER\MCP\Abilities\Registrar;
use SHOPEXPLORER\MCP\Auth\Durations;
use SHOPEXPLORER\MCP\Auth\Grants;
use SHOPEXPLORER\MCP\Auth\Scopes;
use SHOPEXPLORER\MCP\Auth\TokenStore;
use SHOPEXPLORER\MCP\Database\Migrations;
use SHOPEXPLORER\MCP\Environment\Edition;
use SHOPEXPLORER\MCP\MCP;
use SHOPEXPLORER\MCP\OAuth\Clients;
use SHOPEXPLORER\MCP\OAuth\Server as OAuthServer;
use SHOPEXPLORER\MCP\Safety\AuditLog;
use SHOPEXPLORER\MCP\Safety\RequestContext;
use SHOPEXPLORER\MCP\Server\Endpoint;
use SHOPEXPLORER\MCP\Server\ToolCatalog;
use SHOPEXPLORER\MCP\Settings;
use SHOPEXPLORER\MCP\Diagnostics\SelfTest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Admin routes.
 *
 * @since 3.26.0
 */
class RestController {

	const API_VERSION = 1;

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public static function register() {
		$routes = [
			'/mcp/admin/status'                  => [ 'GET', 'status' ],
			'/mcp/admin/settings'                => [ 'GET, POST', 'save_settings' ],
			'/mcp/admin/self-test'               => [ 'POST', 'self_test' ],
			'/mcp/admin/abilities'               => [ 'GET', 'abilities' ],
			'/mcp/admin/connect-prompts'         => [ 'GET', 'connect_prompts' ],
			'/mcp/admin/connect/token'           => [ 'POST', 'create_personal_token' ],
			'/mcp/admin/connections'             => [ 'GET', 'connections' ],
			'/mcp/admin/connections/revoke'      => [ 'POST', 'revoke' ],
			'/mcp/admin/connections/revoke-all'  => [ 'POST', 'revoke_all' ],
			'/mcp/admin/connections/extend'      => [ 'POST', 'extend' ],
			'/mcp/admin/notice/dismiss'          => [ 'POST', 'dismiss_notice' ],
			'/mcp/admin/activity'                => [ 'GET', 'activity' ],
			'/mcp/admin/activity/delete'         => [ 'POST', 'delete_activity' ],
			'/mcp/admin/activity/clear'          => [ 'POST', 'clear_activity' ],
		];

		foreach ( $routes as $route => $config ) {
			register_rest_route(
				MCP::REST_NAMESPACE,
				$route,
				[
					'methods'             => $config[0],
					'callback'            => [ __CLASS__, $config[1] ],
					'permission_callback' => [ __CLASS__, 'can_manage' ],
				]
			);
		}
	}

	/**
	 * Admins only, signed in with the browser (not an Application Password).
	 *
	 * @return bool|WP_Error
	 */
	public static function can_manage() {
		// Resolve the user first: core authenticates Application Passwords lazily.
		$logged_in = is_user_logged_in();

		if ( function_exists( 'rest_get_authenticated_app_password' ) && rest_get_authenticated_app_password() ) {
			return new WP_Error( 'rest_forbidden', __( 'Use the WordPress dashboard for these settings.', 'shop-explorer' ), [ 'status' => 403 ] );
		}
		return $logged_in && current_user_can( 'manage_woocommerce' );
	}

	/**
	 * GET status.
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		$settings  = Settings::all();
		$url       = MCP::connector_url();
		$host      = (string) wp_parse_url( $url, PHP_URL_HOST );
		$last_used = $settings['enabled'] ? self::last_used() : 0;
		$reason    = OAuthServer::unavailable_reason();

		if ( ! $settings['enabled'] ) {
			$state = 'off';
		} elseif ( '' !== $reason ) {
			$state = 'needs_attention';
		} elseif ( $last_used && time() - $last_used < DAY_IN_SECONDS ) {
			$state = 'connected';
		} else {
			$state = 'ready';
		}

		$grantable = Scopes::grantable();
		$scopes    = [];
		foreach ( Scopes::labels() as $scope => $label ) {
			$scopes[ $scope ] = [
				'label'       => $label['label'],
				'description' => $label['description'],
				'grantable'   => in_array( $scope, $grantable, true ),
			];
		}

		return self::respond(
			[
				'state'            => $state,
				'settings'         => $settings,
				'connector_url'    => $url,
				'edition'          => Edition::summary(),
				'mcp_version'      => MCP::VERSION,
				'https'            => is_ssl() || 0 === strpos( $url, 'https://' ),
				'local_site'       => Endpoint::is_local_host( $host ),
				'scheme_mismatch'  => wp_parse_url( home_url(), PHP_URL_SCHEME ) !== wp_parse_url( site_url(), PHP_URL_SCHEME ),
				'last_used'        => $last_used ? $last_used : null,
				'tools_count'      => $settings['enabled'] ? count( ConnectPrompts::expected_tools() ) : 0,
				'oauth'            => [
					'available' => '' === $reason,
					'reason'    => '' === $reason ? '' : OAuthServer::unavailable_message(),
					'reason_code' => $reason,
					'issuer'    => OAuthServer::issuer(),
					'prm_url'   => OAuthServer::prm_url(),
				],
				'default_duration' => Durations::sanitize( isset( $settings['default_duration'] ) ? $settings['default_duration'] : '' ),
				'duration_choices' => Durations::labels(),
				'scopes'           => $scopes,
				'oauth_clients'    => [
					'count' => Clients::dcr_count(),
					'limit' => Clients::MAX_DCR_CLIENTS,
				],
				'reconnect_notice' => ReconnectNotice::is_active(),
			]
		);
	}

	/**
	 * Most recent use of any grant or personal token (unix), or 0.
	 *
	 * @return int
	 */
	private static function last_used() {
		global $wpdb;

		if ( ! Migrations::is_installed() ) {
			return 0;
		}

		$tokens = Migrations::tokens_table();
		$grants = Migrations::grants_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$a = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(last_used_at) FROM {$tokens} WHERE kind = %s", TokenStore::KIND_PERSONAL ) );
		$b = $wpdb->get_var( "SELECT MAX(last_used_at) FROM {$grants}" );
		// phpcs:enable

		return max( (int) TokenStore::to_unix( $a ), (int) TokenStore::to_unix( $b ) );
	}

	/**
	 * POST settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save_settings( WP_REST_Request $request ) {
		if ( 'GET' === $request->get_method() ) {
			return self::respond(
				[
					'settings' => Settings::all(),
					'labels'   => self::settings_labels(),
				]
			);
		}

		$params = (array) $request->get_json_params();
		$saved  = Settings::update( $params );

		$revoked = 0;
		if ( empty( $saved['enabled'] ) && ! empty( $params['revoke_all'] ) ) {
			$revoked = TokenStore::revoke_everything( 'mcp_off' );
		}

		return self::respond(
			[
				'settings' => $saved,
				'revoked'  => $revoked,
				'labels'   => self::settings_labels(),
			]
		);
	}

	/**
	 * Translated labels of the categories and policies, for the UI.
	 *
	 * @return array{categories:array<string,string>,policies:array<string,string>}
	 */
	private static function settings_labels() {
		return [
			'categories' => Settings::category_labels(),
			'policies'   => Settings::policy_labels(),
		];
	}

	/**
	 * POST self-test.
	 *
	 * @return WP_REST_Response
	 */
	public static function self_test() {
		return self::respond( SelfTest::run() );
	}

	/**
	 * GET abilities.
	 *
	 * @return WP_REST_Response
	 */
	public static function abilities() {
		$items      = [];
		$total      = 0;
		$registered = [];

		if ( function_exists( 'wp_get_abilities' ) ) {
			$all   = wp_get_abilities();
			$total = count( $all );
			foreach ( $all as $ability ) {
				$registered[ $ability->get_name() ] = $ability;
			}
		}

		// Built from the handlers so the list is complete even while MCP is off.
		foreach ( Registrar::handlers() as $name => $handler ) {
			$availability = $handler->availability();
			$ability      = isset( $registered[ $name ] ) ? $registered[ $name ] : null;

			$items[] = [
				'name'             => $name,
				'tool'             => ToolCatalog::tool_name( $name ),
				'label'            => $handler->label(),
				'description'      => $handler->description(),
				'category'         => $handler->category(),
				'category_label'   => Settings::category_label( $handler->category() ),
				'scope'            => $handler->scope(),
				'sensitive_policy' => $handler->sensitive_policy(),
				'enabled'          => $handler->is_enabled(),
				'edition'          => $handler->edition(),
				'annotations'      => $handler->annotations(),
				'show_in_rest'     => $ability ? (bool) $ability->get_meta_item( 'show_in_rest', false ) : false,
				'available'        => true === $availability,
				'reason'           => true === $availability ? '' : $availability->get_error_code(),
				'can_run'          => $ability ? true === $ability->check_permissions( [] ) : current_user_can( Endpoint::required_capability() ),
				'input_schema'     => ToolCatalog::export_schema( $handler->schema() ),
			];
		}

		return self::respond(
			[
				'enabled'    => Settings::is_enabled(),
				'abilities'  => $items,
				'shopex'     => count( $items ),
				'total'      => $total,
				'labels'     => self::settings_labels(),
				'rest_index' => rest_url( 'wp-abilities/v1/abilities?category=' . MCP::CATEGORY ),
			]
		);
	}

	/**
	 * GET connect-prompts (no secrets, no username, no headers).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function connect_prompts( WP_REST_Request $request ) {
		$public_url = $request->get_param( 'public_url' );
		$public_url = is_string( $public_url ) ? esc_url_raw( $public_url, [ 'https' ] ) : '';
		$tabs       = [];

		foreach ( ConnectPrompts::clients() as $key => $info ) {
			$tabs[] = [
				'client'   => $key,
				'label'    => $info[0],
				'summary'  => $info[1],
				'template' => ConnectPrompts::build( $key, $public_url ),
			];
		}

		return self::respond(
			[
				'tabs'          => $tabs,
				'connector_url' => ConnectPrompts::url( $public_url ),
				'verified_on'   => ConnectPrompts::VERIFIED_ON,
			]
		);
	}

	/**
	 * POST connect/token: creates a personal token for the current user. The
	 * plain token is only in this response; nothing else here contains it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_personal_token( WP_REST_Request $request ) {
		if ( ! Settings::is_enabled() ) {
			return new WP_Error( 'mcp_disabled', __( 'Turn on MCP first.', 'shop-explorer' ), [ 'status' => 400 ] );
		}

		if ( ! Migrations::is_installed() ) {
			return new WP_Error( 'mcp_not_installed', __( 'The MCP tables are missing. Turn MCP off and on again.', 'shop-explorer' ), [ 'status' => 500 ] );
		}

		$params = (array) $request->get_json_params();

		if ( empty( $params['acknowledged'] ) ) {
			return new WP_Error( 'acknowledgement_required', __( 'Confirm that you understand the token acts as you.', 'shop-explorer' ), [ 'status' => 400 ] );
		}

		$clients = ConnectPrompts::clients();
		$client  = isset( $params['client'] ) && is_string( $params['client'] ) ? sanitize_key( $params['client'] ) : 'other';
		if ( ! isset( $clients[ $client ] ) ) {
			$client = 'other';
		}

		$duration = isset( $params['duration'] ) && is_string( $params['duration'] ) && isset( Durations::CHOICES[ $params['duration'] ] )
			? $params['duration']
			: Durations::sanitize( Settings::get( 'default_duration' ) );

		$asked  = isset( $params['scopes'] ) && is_array( $params['scopes'] ) ? array_filter( $params['scopes'], 'is_string' ) : [ Scopes::WRITE ];
		$scopes = array_values( array_intersect( Scopes::grantable(), array_merge( [ Scopes::READ ], $asked ) ) );
		$label  = $clients[ $client ][0];

		$issued = TokenStore::issue(
			[
				'kind'       => TokenStore::KIND_PERSONAL,
				'user_id'    => get_current_user_id(),
				'scopes'     => $scopes,
				'resource'   => OAuthServer::canonical_resource(),
				'ttl'        => Durations::seconds( $duration ),
				'label'      => $label,
				'client_key' => $client,
			]
		);

		if ( empty( $issued['id'] ) ) {
			return new WP_Error( 'token_failed', __( 'The token could not be created.', 'shop-explorer' ), [ 'status' => 500 ] );
		}

		RequestContext::set( 'client', $label );
		AuditLog::record(
			[
				'tool'        => 'personal_token',
				'result_code' => 'created',
				'args'        => [
					'client'   => $client,
					'scopes'   => Scopes::to_string( $scopes ),
					'duration' => $duration,
				],
				'target_type' => 'token',
				'target_id'   => (int) $issued['id'],
			]
		);

		$body = [
			'id'           => (int) $issued['id'],
			'token'        => $issued['token'],
			'expires_at'   => (int) $issued['expires_at'],
			'scopes'       => $scopes,
			'client_label' => $label,
			'client'       => $client,
			// How to use the token with this client. Contains no secret.
			'instructions' => ConnectPrompts::token_setup( $client ),
		];

		return self::respond( $body );
	}

	/**
	 * GET connections: every grant and personal token of all users.
	 *
	 * @return WP_REST_Response
	 */
	public static function connections() {
		return self::respond( [ 'connections' => self::connection_items() ] );
	}

	/**
	 * All connection items, newest first.
	 *
	 * @return array
	 */
	private static function connection_items() {
		if ( ! Migrations::is_installed() ) {
			return [];
		}

		$items = [];

		foreach ( Grants::list_all() as $grant ) {
			$items[] = self::grant_item( $grant );
		}

		foreach ( TokenStore::list_personal() as $token ) {
			$items[] = self::personal_item( $token );
		}

		usort(
			$items,
			function ( $a, $b ) {
				return (int) $b['created_at'] - (int) $a['created_at'];
			}
		);

		return $items;
	}

	/**
	 * Connection item for a grant.
	 *
	 * @param array $grant Grant (from Grants::get() or list_all()).
	 * @return array
	 */
	private static function grant_item( array $grant ) {
		$client = Clients::get_row( (string) $grant['client_id'] );

		if ( ! empty( $grant['revoked_at'] ) ) {
			$status = 'revoked';
		} elseif ( Grants::is_active( $grant ) ) {
			$status = 'active';
		} else {
			$status = 'expired';
		}

		return [
			'id'            => (int) $grant['id'],
			'type'          => 'oauth',
			'client_label'  => Clients::label( $client ),
			'client_domain' => Clients::domain( $client ),
			'verified'      => $client && Clients::KIND_CIMD === $client['kind'],
			'user'          => self::user_ref( (int) $grant['user_id'] ),
			'scopes'        => array_values( (array) $grant['scopes'] ),
			'created_at'    => $grant['created_at'],
			'expires_at'    => $grant['expires_at'],
			'last_used_at'  => $grant['last_used_at'],
			'last_ip'       => (string) $grant['last_ip'],
			'status'        => $status,
		];
	}

	/**
	 * Connection item for a personal token.
	 *
	 * @param array $token Token row.
	 * @return array
	 */
	private static function personal_item( array $token ) {
		$clients = ConnectPrompts::clients();
		$key     = (string) $token['client_key'];

		if ( null !== $token['revoked_at'] ) {
			$status = 'revoked';
		} elseif ( $token['expires_at'] > time() ) {
			$status = 'active';
		} else {
			$status = 'expired';
		}

		return [
			'id'            => (int) $token['id'],
			'type'          => 'personal',
			'client_label'  => '' !== (string) $token['label'] ? (string) $token['label'] : ( isset( $clients[ $key ] ) ? $clients[ $key ][0] : __( 'Personal token', 'shop-explorer' ) ),
			'client_domain' => '',
			'verified'      => false,
			'user'          => self::user_ref( (int) $token['user_id'] ),
			'scopes'        => array_values( (array) $token['scopes'] ),
			'created_at'    => $token['created_at'],
			'expires_at'    => $token['expires_at'],
			'last_used_at'  => $token['last_used_at'],
			'last_ip'       => (string) $token['last_ip'],
			'status'        => $status,
		];
	}

	/**
	 * { id, name } for a user.
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	private static function user_ref( $user_id ) {
		$user = get_userdata( $user_id );
		return [
			'id'   => $user_id,
			'name' => $user ? $user->display_name : __( '(deleted user)', 'shop-explorer' ),
		];
	}

	/**
	 * Reads { type, id } from a request.
	 *
	 * @param array $params Params.
	 * @return array|WP_Error [ type, id ]
	 */
	private static function target( array $params ) {
		$type = isset( $params['type'] ) && is_string( $params['type'] ) ? $params['type'] : '';
		$id   = isset( $params['id'] ) ? absint( $params['id'] ) : 0;

		if ( ! in_array( $type, [ 'oauth', 'personal' ], true ) || ! $id ) {
			return new WP_Error( 'invalid_connection', __( 'Unknown connection.', 'shop-explorer' ), [ 'status' => 400 ] );
		}

		if ( 'oauth' === $type && ! Grants::get( $id ) ) {
			return new WP_Error( 'not_found', __( 'Connection not found.', 'shop-explorer' ), [ 'status' => 404 ] );
		}

		if ( 'personal' === $type ) {
			$token = TokenStore::get( $id );
			if ( ! $token || TokenStore::KIND_PERSONAL !== $token['kind'] ) {
				return new WP_Error( 'not_found', __( 'Connection not found.', 'shop-explorer' ), [ 'status' => 404 ] );
			}
		}

		return [ $type, $id ];
	}

	/**
	 * POST connections/revoke { type, id }.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function revoke( WP_REST_Request $request ) {
		$target = self::target( (array) $request->get_json_params() );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		list( $type, $id ) = $target;

		if ( 'oauth' === $type ) {
			Grants::revoke( $id, 'admin' );
		} else {
			TokenStore::revoke( $id, 'admin' );
		}

		AuditLog::record(
			[
				'tool'        => 'connection',
				'result_code' => 'revoked',
				'target_type' => $type,
				'target_id'   => $id,
			]
		);

		return self::respond(
			[
				'revoked'     => true,
				'connections' => self::connection_items(),
			]
		);
	}

	/**
	 * POST connections/revoke-all (all users).
	 *
	 * @return WP_REST_Response
	 */
	public static function revoke_all() {
		$count = TokenStore::revoke_everything( 'admin_revoke_all' );

		AuditLog::record(
			[
				'tool'        => 'connection',
				'result_code' => 'revoked_all',
			]
		);

		return self::respond(
			[
				'revoked'     => $count,
				'connections' => self::connection_items(),
			]
		);
	}

	/**
	 * POST connections/extend { type, id, duration }: only active ones.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function extend( WP_REST_Request $request ) {
		$params = (array) $request->get_json_params();
		$target = self::target( $params );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		list( $type, $id ) = $target;

		if ( ! isset( $params['duration'] ) || ! is_string( $params['duration'] ) || ! isset( Durations::CHOICES[ $params['duration'] ] ) ) {
			return new WP_Error( 'invalid_duration', __( 'Choose one of the listed durations.', 'shop-explorer' ), [ 'status' => 400 ] );
		}

		$duration = $params['duration'];
		$updated  = 'oauth' === $type ? Grants::extend( $id, $duration ) : TokenStore::extend_personal( $id, $duration );

		if ( ! $updated ) {
			return new WP_Error( 'not_active', __( 'Only active connections can be extended. Reconnect instead.', 'shop-explorer' ), [ 'status' => 409 ] );
		}

		AuditLog::record(
			[
				'tool'        => 'connection',
				'result_code' => 'extended',
				'args'        => [ 'duration' => $duration ],
				'target_type' => $type,
				'target_id'   => $id,
			]
		);

		return self::respond( [ 'connection' => 'oauth' === $type ? self::grant_item( $updated ) : self::personal_item( $updated ) ] );
	}

	/**
	 * POST notice/dismiss.
	 *
	 * @return WP_REST_Response
	 */
	public static function dismiss_notice() {
		ReconnectNotice::dismiss();
		return self::respond( [ 'reconnect_notice' => false ] );
	}

	/**
	 * GET activity.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function activity( WP_REST_Request $request ) {
		$rows = AuditLog::recent( [ 'limit' => min( 100, max( 1, (int) $request->get_param( 'limit' ) ? (int) $request->get_param( 'limit' ) : 50 ) ) ] );

		$items = [];
		foreach ( $rows as $row ) {
			$user    = get_userdata( (int) $row['user_id'] );
			$items[] = [
				'id'       => (int) $row['id'],
				'time'     => $row['created_at'],
				'user'     => $user ? $user->display_name : '',
				'client'   => $row['client_name'],
				'tool'     => str_replace( '/', '-', $row['tool'] ),
				'result'   => $row['result_code'],
				'dry_run'  => (bool) $row['dry_run'],
				'duration' => (int) $row['duration_ms'],
			];
		}

		return self::respond( [ 'activity' => $items ] );
	}

	/**
	 * POST activity/delete { id }: removes one activity row.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_activity( WP_REST_Request $request ) {
		$params = (array) $request->get_json_params();
		$id     = isset( $params['id'] ) ? absint( $params['id'] ) : 0;

		if ( ! $id || ! AuditLog::delete( $id ) ) {
			return new WP_Error( 'not_found', __( 'This activity entry no longer exists.', 'shop-explorer' ), [ 'status' => 404 ] );
		}

		return self::respond( [ 'deleted' => $id ] );
	}

	/**
	 * POST activity/clear: removes every activity row, then records who cleared it.
	 *
	 * @return WP_REST_Response
	 */
	public static function clear_activity() {
		$count = AuditLog::clear();

		AuditLog::record(
			[
				'tool'        => 'activity',
				'result_code' => 'cleared',
				'args'        => [ 'rows' => $count ],
			]
		);

		return self::respond( [ 'cleared' => $count ] );
	}

	/**
	 * Response with the API version and no-store caching.
	 *
	 * @param array $data Data.
	 * @return WP_REST_Response
	 */
	private static function respond( array $data ) {
		$response = new WP_REST_Response( array_merge( [ 'api_version' => self::API_VERSION ], $data ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
