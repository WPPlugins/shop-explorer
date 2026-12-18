<?php
/**
 * Activity Guard – Real Time Notifier to Slack uninstall file
 *
 * This  is used to remove all the dependencies when the plugin is deactivated
 *
 * @package acb
 */
if ( ! defined('WP_UNINSTALL_PLUGIN') ) {
	die();
}

/*
 * MCP server cleanup: tables, options, transients and cron.
 */
global $wpdb;

foreach ( [ 'audit', 'snapshots', 'tokens', 'clients', 'grants', 'codes', 'counters' ] as $shopex_mcp_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'shopex_mcp_' . $shopex_mcp_table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
}

foreach ( [ 'shopex_mcp_settings', 'shopex_mcp_auth_version', 'shopex_mcp_db_version', 'shopex_mcp_reconnect_notice', 'shopex_mcp_audit_pruned', 'shopex_mcp_dcr_limit_logged' ] as $shopex_mcp_option ) {
	delete_option( $shopex_mcp_option );
}

// Transients and cached rate-limit/metadata options.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_shopex\\_mcp\\_%' OR option_name LIKE '\\_transient\\_timeout\\_shopex\\_mcp\\_%' OR option_name LIKE 'shopex\\_mcp\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'shopex\\_mcp\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

wp_clear_scheduled_hook( 'shopex_mcp_cleanup' );
