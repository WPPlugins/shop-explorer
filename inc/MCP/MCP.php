<?php
/**
 * MCP (Model Context Protocol) module bootstrap.
 *
 * MCP is off by default. While it is off the module only registers the admin
 * REST routes used by the Shop Explorer → MCP tab, the MCP route (which answers
 * `mcp_disabled`) and the credential scope hook, so Shop Explorer behaves exactly
 * as before.
 *
 * @since 3.26.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the MCP module into WordPress.
 *
 * @since 3.26.0
 */
class MCP {

	/**
	 * Module version (also reported as the MCP server version).
	 */
	const VERSION = '1.0.0';

	/**
	 * Fixed Application Password app_id used to tag Shop Explorer MCP credentials.
	 */
	const APP_ID = 'a532f740-eef3-410b-a25c-46dcac43ce22';

	/**
	 * REST namespace shared by the MCP endpoint and the admin API.
	 */
	const REST_NAMESPACE = 'shop-explorer/v1';

	/**
	 * Ability category slug.
	 */
	const CATEGORY = 'shopex';

	/**
	 * Cleanup cron hook.
	 */
	const CLEANUP_HOOK = 'shopex_mcp_cleanup';

	/**
	 * Cleanup cron recurrence.
	 */
	const CLEANUP_RECURRENCE = 'hourly';

	/**
	 * Class constructor.
	 */
	public function __construct() {
		if ( ! defined( 'SHOPEX_MCP_APP_ID' ) ) {
			define( 'SHOPEX_MCP_APP_ID', self::APP_ID );
		}

		// Old Shop Explorer Application Passwords are refused everywhere, even while MCP is off.
		Auth\Credentials::init();

		// One-time retirement of the old Application Passwords.
		add_action( 'admin_init', [ Auth\Credentials::class, 'migrate_legacy' ] );
		add_action( 'rest_api_init', [ Auth\Credentials::class, 'migrate_legacy' ], 1 );

		Admin\ReconnectNotice::init();

		if ( class_exists( OAuth\Server::class ) ) {
			OAuth\Server::boot();
		}

		add_action( 'init', [ $this, 'maybe_migrate' ], 5 );

		// Stock e-mail automation (each action gated by its own MCP setting, default off).
		if ( class_exists( Automation\StockAutomation::class ) ) {
			Automation\StockAutomation::init();
		}
		add_action( self::CLEANUP_HOOK, [ Auth\TokenStore::class, 'cleanup' ] );

		// Deactivation (SHOPEX_Plugin_Bootstrap::deactivate) calls self::deactivate().

		add_action( 'rest_api_init', [ $this, 'register_routes' ] );

		if ( Settings::is_enabled() ) {
			add_action( 'wp_abilities_api_categories_init', [ Abilities\Registrar::class, 'register_category' ] );
			add_action( 'wp_abilities_api_init', [ Abilities\Registrar::class, 'register_abilities' ] );
		}
	}

	/**
	 * Creates or upgrades the MCP tables and schedules the hourly cleanup
	 * while MCP is enabled.
	 *
	 * @since 3.28.0
	 * @return void
	 */
	public function maybe_migrate() {
		if ( Settings::is_enabled() ) {
			Database\Migrations::maybe_run();

			self::schedule_cleanup();
		} elseif ( wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		}
	}

	/**
	 * Schedules the hourly cleanup; moves an older daily schedule to hourly.
	 *
	 * @since 3.28.0
	 * @return void
	 */
	public static function schedule_cleanup() {
		$next = wp_next_scheduled( self::CLEANUP_HOOK );

		if ( $next && self::CLEANUP_RECURRENCE !== wp_get_schedule( self::CLEANUP_HOOK ) ) {
			wp_clear_scheduled_hook( self::CLEANUP_HOOK );
			$next = false;
		}

		if ( ! $next ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, self::CLEANUP_RECURRENCE, self::CLEANUP_HOOK );
		}
	}

	/**
	 * Plugin deactivation: revoke every Shop Explorer MCP credential and token.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Auth\Credentials::revoke_everyone();
		Auth\TokenStore::revoke_everything( 'deactivated' );
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
	}

	/**
	 * Registers the MCP endpoint and the admin API.
	 *
	 * @return void
	 */
	public function register_routes() {
		Server\Endpoint::register();
		Admin\RestController::register();

		if ( class_exists( OAuth\Server::class ) ) {
			OAuth\Server::register_routes();
		}
	}

	/**
	 * Returns the public connector URL.
	 *
	 * @return string
	 */
	public static function connector_url() {
		return untrailingslashit( rest_url( self::REST_NAMESPACE . '/mcp' ) );
	}
}
