<?php
/**
 * Retired MCP Application Passwords.
 *
 * Before Shop Explorer 3.28.0, MCP clients signed in with a generated WordPress
 * Application Password tagged with SHOPEX_MCP_APP_ID. MCP now accepts only
 * Shop Explorer Bearer tokens (see TokenStore). This class only removes the old
 * credentials and makes sure a leftover one is refused on every route.
 *
 * @since 3.26.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Auth;

use SHOPEXPLORER\MCP\MCP;
use WP_Application_Passwords;
use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Legacy Application Password cleanup.
 *
 * @since 3.26.0
 */
class Credentials {

	const META_KEY = 'shopex_mcp_credentials';

	const AUTH_VERSION        = 2;
	const AUTH_VERSION_OPTION = 'shopex_mcp_auth_version';

	/**
	 * Client identifiers accepted for personal tokens.
	 *
	 * @var array<string,string>
	 */
	const CLIENTS = [
		'claude-code'    => 'Claude Code',
		'claude-desktop' => 'Claude Desktop',
		'claude-ai'      => 'Claude.ai connector',
		'codex'          => 'Codex (ChatGPT)',
		'cursor'         => 'Cursor',
		'vscode'         => 'VS Code',
		'other'          => 'Other client',
	];

	/**
	 * Hooks into core Application Password authentication.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_authenticate_application_password_errors', [ __CLASS__, 'reject_retired' ], 10, 3 );
	}

	/**
	 * Rejects Shop Explorer Application Passwords on every route, MCP included.
	 *
	 * @param WP_Error $error Error collector.
	 * @param WP_User  $user  User being authenticated.
	 * @param array    $item  Application Password details.
	 * @return void
	 */
	public static function reject_retired( $error, $user, $item ) {
		if ( ! self::is_plugin_item( $item ) ) {
			return;
		}

		$error->add(
			'credential_retired',
			__( 'Shop Explorer MCP no longer accepts Application Passwords. Connect with the connector URL (sign-in) or a Shop Explorer personal token from Shop Explorer → MCP.', 'shop-explorer' ),
			[ 'status' => 401 ]
		);
	}

	/**
	 * Whether the given item is a Shop Explorer MCP Application Password.
	 *
	 * @param array|null $item Application Password details.
	 * @return bool
	 */
	public static function is_plugin_item( $item ) {
		return is_array( $item ) && isset( $item['app_id'] ) && MCP::APP_ID === $item['app_id'];
	}

	/**
	 * Label for a personal-token client key.
	 *
	 * @param string $key Client key.
	 * @return string
	 */
	public static function client_label( $key ) {
		return isset( self::CLIENTS[ $key ] ) ? self::CLIENTS[ $key ] : self::CLIENTS['other'];
	}

	/**
	 * One-time migration to token auth: revokes every Shop Explorer Application
	 * Password, deletes the old per-user metadata and, when something existed,
	 * sets the reconnect notice. Guarded by an option, so it runs once.
	 *
	 * @return void
	 */
	public static function migrate_legacy() {
		if ( (int) get_option( self::AUTH_VERSION_OPTION, 0 ) >= self::AUTH_VERSION ) {
			return;
		}

		$had_meta = self::users_with_meta( self::META_KEY );
		$revoked  = self::revoke_everyone();

		foreach ( $had_meta as $user_id ) {
			delete_user_meta( $user_id, self::META_KEY );
		}

		if ( $revoked > 0 || $had_meta ) {
			update_option( 'shopex_mcp_reconnect_notice', time(), false );
		}

		update_option( self::AUTH_VERSION_OPTION, self::AUTH_VERSION, false );
	}

	/**
	 * Revokes Shop Explorer Application Passwords of every user (deactivation,
	 * uninstall, migration).
	 *
	 * Looks at every user with Application Passwords on the whole network,
	 * not only users with a Shop Explorer record.
	 *
	 * @return int Number of Application Passwords revoked.
	 */
	public static function revoke_everyone() {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return 0;
		}

		$users = array_merge(
			self::users_with_meta( self::META_KEY ),
			self::users_with_meta( WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS )
		);

		$count = 0;
		foreach ( array_unique( $users ) as $user_id ) {
			$count += self::revoke_for_user( (int) $user_id );
			delete_user_meta( (int) $user_id, self::META_KEY );
		}

		return $count;
	}

	/**
	 * User IDs that have a given meta key, network-wide.
	 *
	 * @param string $meta_key Meta key.
	 * @return int[]
	 */
	private static function users_with_meta( $meta_key ) {
		$ids = get_users(
			[
				'blog_id'  => 0,
				'meta_key' => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'   => 'ID',
			]
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Revokes every Shop Explorer Application Password of one user.
	 *
	 * @param int $user_id User ID.
	 * @return int Number revoked.
	 */
	private static function revoke_for_user( $user_id ) {
		$count = 0;

		foreach ( WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			if ( self::is_plugin_item( $item ) && true === WP_Application_Passwords::delete_application_password( $user_id, $item['uuid'] ) ) {
				$count++;
			}
		}

		return $count;
	}
}
