<?php
/**
 * MCP database tables (audit log, undo snapshots, tokens, OAuth clients,
 * grants, authorization codes and rate-limit counters).
 *
 * Tables are created the first time MCP is enabled, never on plugin
 * activation, so sites that never use MCP get no new tables.
 *
 * @since 3.26.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and versions the MCP tables.
 *
 * @since 3.26.0
 */
class Migrations {

	const DB_VERSION        = '2';
	const DB_VERSION_OPTION = 'shopex_mcp_db_version';

	/**
	 * Audit table name.
	 *
	 * @return string
	 */
	public static function audit_table() {
		global $wpdb;
		return $wpdb->prefix . 'shopex_mcp_audit';
	}

	/**
	 * Snapshot table name.
	 *
	 * @return string
	 */
	public static function snapshot_table() {
		global $wpdb;
		return $wpdb->prefix . 'shopex_mcp_snapshots';
	}

	/**
	 * Tokens table name.
	 *
	 * @since 3.28.0
	 * @return string
	 */
	public static function tokens_table() {
		global $wpdb;
		return $wpdb->prefix . 'shopex_mcp_tokens';
	}

	/**
	 * Clients table name.
	 *
	 * @since 3.28.0
	 * @return string
	 */
	public static function clients_table() {
		global $wpdb;
		return $wpdb->prefix . 'shopex_mcp_clients';
	}

	/**
	 * Grants table name.
	 *
	 * @since 3.28.0
	 * @return string
	 */
	public static function grants_table() {
		global $wpdb;
		return $wpdb->prefix . 'shopex_mcp_grants';
	}

	/**
	 * Codes table name.
	 *
	 * @since 3.28.0
	 * @return string
	 */
	public static function codes_table() {
		global $wpdb;
		return $wpdb->prefix . 'shopex_mcp_codes';
	}

	/**
	 * Counters table name.
	 *
	 * @since 3.28.0
	 * @return string
	 */
	public static function counters_table() {
		global $wpdb;
		return $wpdb->prefix . 'shopex_mcp_counters';
	}

	/**
	 * Every table name.
	 *
	 * @since 3.28.0
	 * @return string[]
	 */
	public static function all_tables() {
		return [
			self::audit_table(),
			self::snapshot_table(),
			self::tokens_table(),
			self::clients_table(),
			self::grants_table(),
			self::codes_table(),
			self::counters_table(),
		];
	}

	/**
	 * Whether the tables are installed at the current version.
	 *
	 * @return bool
	 */
	public static function is_installed() {
		return self::DB_VERSION === get_option( self::DB_VERSION_OPTION );
	}

	/**
	 * Creates or upgrades the tables when needed.
	 *
	 * @return void
	 */
	public static function maybe_run() {
		if ( self::is_installed() ) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$audit   = self::audit_table();
		$snaps   = self::snapshot_table();

		dbDelta(
			"CREATE TABLE {$audit} (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				created_at DATETIME NOT NULL,
				user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				credential_ref VARCHAR(64) NOT NULL DEFAULT '',
				client_name VARCHAR(191) NOT NULL DEFAULT '',
				tool VARCHAR(100) NOT NULL DEFAULT '',
				target_type VARCHAR(32) NOT NULL DEFAULT '',
				target_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				result_code VARCHAR(64) NOT NULL DEFAULT '',
				dry_run TINYINT(1) NOT NULL DEFAULT 0,
				args_summary TEXT NULL,
				duration_ms INT(10) UNSIGNED NOT NULL DEFAULT 0,
				protocol_version VARCHAR(20) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY user_created (user_id, created_at),
				KEY tool (tool)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$snaps} (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				audit_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				tool VARCHAR(100) NOT NULL DEFAULT '',
				object_type VARCHAR(32) NOT NULL DEFAULT '',
				object_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				before_state LONGTEXT NULL,
				after_hash CHAR(32) NOT NULL DEFAULT '',
				restored TINYINT(1) NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY object (object_type, object_id),
				KEY user_created (user_id, created_at)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE " . self::tokens_table() . " (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				token_hash CHAR(64) NOT NULL,
				kind VARCHAR(16) NOT NULL,
				user_id BIGINT(20) UNSIGNED NOT NULL,
				client_id VARCHAR(191) NOT NULL DEFAULT '',
				grant_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				family_id VARCHAR(32) NOT NULL DEFAULT '',
				scopes VARCHAR(191) NOT NULL DEFAULT '',
				resource VARCHAR(255) NOT NULL DEFAULT '',
				label VARCHAR(191) NOT NULL DEFAULT '',
				client_key VARCHAR(32) NOT NULL DEFAULT '',
				created_at DATETIME NOT NULL,
				expires_at DATETIME NOT NULL,
				last_used_at DATETIME NULL,
				last_ip VARCHAR(45) NOT NULL DEFAULT '',
				revoked_at DATETIME NULL,
				revoked_reason VARCHAR(32) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY token_hash (token_hash),
				KEY user_kind (user_id,kind),
				KEY grant_id (grant_id),
				KEY expires_at (expires_at)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE " . self::clients_table() . " (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				client_id VARCHAR(191) NOT NULL,
				kind VARCHAR(8) NOT NULL,
				client_name VARCHAR(191) NOT NULL DEFAULT '',
				client_uri VARCHAR(255) NOT NULL DEFAULT '',
				logo_uri VARCHAR(255) NOT NULL DEFAULT '',
				redirect_uris TEXT NOT NULL,
				application_type VARCHAR(8) NOT NULL DEFAULT 'web',
				auth_method VARCHAR(32) NOT NULL DEFAULT 'none',
				secret_hash CHAR(64) NOT NULL DEFAULT '',
				metadata_fetched_at DATETIME NULL,
				registered_ip VARCHAR(45) NOT NULL DEFAULT '',
				created_at DATETIME NOT NULL,
				last_used_at DATETIME NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY client_id (client_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE " . self::grants_table() . " (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				client_id VARCHAR(191) NOT NULL,
				user_id BIGINT(20) UNSIGNED NOT NULL,
				scopes VARCHAR(191) NOT NULL,
				resource VARCHAR(255) NOT NULL,
				duration VARCHAR(8) NOT NULL,
				created_at DATETIME NOT NULL,
				expires_at DATETIME NOT NULL,
				revoked_at DATETIME NULL,
				revoked_reason VARCHAR(32) NOT NULL DEFAULT '',
				last_used_at DATETIME NULL,
				last_ip VARCHAR(45) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY user_id (user_id),
				KEY client_id (client_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE " . self::codes_table() . " (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				code_hash CHAR(64) NOT NULL,
				client_id VARCHAR(191) NOT NULL,
				user_id BIGINT(20) UNSIGNED NOT NULL,
				redirect_uri TEXT NOT NULL,
				code_challenge VARCHAR(128) NOT NULL,
				resource VARCHAR(255) NOT NULL,
				scopes VARCHAR(191) NOT NULL,
				duration VARCHAR(8) NOT NULL,
				grant_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				expires_at DATETIME NOT NULL,
				used_at DATETIME NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY code_hash (code_hash)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE " . self::counters_table() . " (
				counter_key CHAR(32) NOT NULL,
				hits INT(10) UNSIGNED NOT NULL DEFAULT 0,
				reset_at INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (counter_key)
			) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Drops the tables and the version option (used by uninstall).
	 *
	 * @return void
	 */
	public static function drop() {
		global $wpdb;
		foreach ( self::all_tables() as $table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . $table ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		}
		delete_option( self::DB_VERSION_OPTION );
	}
}
