<?php
/**
 * Admin Dashboard Class
 *
 * Handles WordPress admin menu and dashboard pages
 *
 * @package SHOPEXPLORER\Inc
 * @since 1.0.0
 */

namespace SHOPEXPLORER\Inc;

use SHOPEXPLORER\Admin\SHOPEX_SettingsManager;
use SHOPEXPLORER\GoogleSheets\SHOPEX_SHOPEX_GoogleSheetsAuth;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Admin Dashboard class
 *
 * @since 1.0.0
 */
class SHOPEX_AdminDashboard {


	/**
	 * Settings manager instance
	 *
	 * @var SHOPEX_SettingsManager
	 */
	private $settings_manager;

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->settings_manager = new SHOPEX_SettingsManager();

		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
	}

	/**
	 * Add admin menu pages
	 *
	 * @since 1.0.0
	 */
	public function add_admin_menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( $this->get_menu_icon() );

		// Main menu page
		add_menu_page(
			__( 'Shop Explorer', 'shop-explorer' ),
			__( 'Shop Explorer', 'shop-explorer' ),
			'manage_woocommerce',
			'shop-explorer',
			[ $this, 'render_dashboard_page' ],
			$icon,
			56 // Position after WooCommerce
		);

		// Add submenu pages
		if ( current_user_can( 'manage_woocommerce' ) ) {
			global $submenu;

			$submenu['shop-explorer'][] = [
				__( '📊 Dashboard', 'shop-explorer' ),
				'manage_woocommerce',
				'admin.php?page=shop-explorer#/',
			];

			$submenu['shop-explorer'][] = [
				__( '📦 Orders', 'shop-explorer' ),
				'manage_woocommerce',
				'admin.php?page=shop-explorer#/orders',
			];

			$submenu['shop-explorer'][] = [
				__( '🛍️ Products', 'shop-explorer' ),
				'manage_woocommerce',
				'admin.php?page=shop-explorer#/products',
			];

			$submenu['shop-explorer'][] = [
				__( '👥 Customers', 'shop-explorer' ),
				'manage_woocommerce',
				'admin.php?page=shop-explorer#/customers',
			];

			$submenu['shop-explorer'][] = [
				__( '⚙️ Settings', 'shop-explorer' ),
				'manage_woocommerce',
				'admin.php?page=shop-explorer#/settings',
			];

		}
	}

	/**
	 * Render dashboard page
	 *
	 * @since 1.0.0
	 */
	public function render_dashboard_page() {
		// Check user permissions
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'shop-explorer' ) );
		}

		// Remove admin notices on our page
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );

		echo '<div id="shopexplore_dashboard"></div>';
	}

	/**
	 * Enqueue admin assets
	 */
	public function enqueue_admin_assets( $hook ) {
		// Only enqueue on Shop Explorer admin page
		if ( $hook !== 'toplevel_page_shop-explorer' ) {
			return;
		}

		// Get current settings for React
		$current_settings = [
			'databaseMode' => $this->settings_manager->get_setting( 'database_mode_enabled' ),
			'googleSheetsMode' => $this->settings_manager->get_setting( 'google_sheets_mode_enabled' ),
			'multivendorMode' => $this->settings_manager->get_setting( 'multivendor_enabled' ),
			'autoSync' => $this->settings_manager->get_setting( 'auto_sync_enabled' ),
			'syncInterval' => $this->settings_manager->get_setting( 'sync_interval' ),
			'sheetsConfig' => $this->settings_manager->get_setting( 'sheets_config' ),
			'orderFieldMappings' => $this->settings_manager->get_setting( 'order_field_mappings' ),
			'productFieldMappings' => $this->settings_manager->get_setting( 'product_field_mappings' ),
		];

		// Get Google Sheets status
		$sheets_auth = $this->get_sheets_auth();
		$google_sheets_status = [
			'available' => class_exists( 'Google_Client' ) && $sheets_auth !== null,
			'connected' => $sheets_auth ? $sheets_auth->is_authenticated() : false,
			'authUrl' => $sheets_auth ? $sheets_auth->get_auth_url() : null,
		];

		// Localize script for React
		wp_localize_script( 'shop-explorer-admin-app', 'shopExplorerData', [
			'apiUrl' => home_url( '/wp-json/shop-explorer/v1' ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'ajaxNonces' => [
				'uploadImage' => wp_create_nonce( 'shopex_upload_image' ),
				'createCategory' => wp_create_nonce( 'shopex_create_category' ),
				'createTag' => wp_create_nonce( 'shopex_create_tag' ),
				'createBrand' => wp_create_nonce( 'shopex_create_brand' ),
			],
			'adminUrl' => admin_url(),
			'currentUser' => wp_get_current_user(),
			'settings' => $current_settings,
			'googleSheets' => $google_sheets_status,
		] );
	}


	/**
	 * Get Google Sheets auth instance (lazy loading)
	 *
	 * @return SHOPEX_SHOPEX_GoogleSheetsAuth|null
	 */
	private function get_sheets_auth() {
		if ( class_exists( 'Google_Client' ) && class_exists( 'SHOPEXPLORER\\GoogleSheets\\SHOPEX_SHOPEX_GoogleSheetsAuth' ) ) {
			return new SHOPEX_SHOPEX_GoogleSheetsAuth();
		}
		return null;
	}

	/**
	 * Get menu icon SVG
	 *
	 * @return string
	 */
	private function get_menu_icon() {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="white">
			<path d="M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96 0 1.1.9 2 2 2h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49c.08-.14.12-.31.12-.48 0-.55-.45-1-1-1H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z"/>
		</svg>';
	}
}
