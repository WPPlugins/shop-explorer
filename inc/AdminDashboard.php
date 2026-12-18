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

		// Add submenu pages (module-gated via SHOPEX_ModuleRegistry)
		if ( current_user_can( 'manage_woocommerce' ) ) {
			global $submenu;
			$mod_on = static function ( string $id ): bool {
				return ! class_exists( '\SHOPEXPLORER\Core\SHOPEX_ModuleRegistry' )
					|| \SHOPEXPLORER\Core\SHOPEX_ModuleRegistry::is_enabled( $id );
			};

			$submenu['shop-explorer'][] = [
				__( 'Dashboard', 'shop-explorer' ),
				'manage_woocommerce',
				'admin.php?page=shop-explorer#/',
			];

			if ( $mod_on( 'orders' ) ) {
				$submenu['shop-explorer'][] = [
					__( 'Orders', 'shop-explorer' ),
					'manage_woocommerce',
					'admin.php?page=shop-explorer#/orders',
				];
			}

			if ( $mod_on( 'products' ) ) {
				$submenu['shop-explorer'][] = [
					__( 'Products', 'shop-explorer' ),
					'manage_woocommerce',
					'admin.php?page=shop-explorer#/products',
				];
			}

			if ( $mod_on( 'customers' ) ) {
				$submenu['shop-explorer'][] = [
					__( 'Customers', 'shop-explorer' ),
					'manage_woocommerce',
					'admin.php?page=shop-explorer#/customers',
				];
			}

			// Coupons, Gift Cards, Store Credit, Points, Analytics, Shipping & Tracking
			// and Order Printing are reached from the app's own sidebar.

			$submenu['shop-explorer'][] = [
				__( 'Settings', 'shop-explorer' ),
				'manage_woocommerce',
				'admin.php?page=shop-explorer#/settings',
			];

			$submenu['shop-explorer'][] = [
				__( 'MCP', 'shop-explorer' ),
				'manage_woocommerce',
				'admin.php?page=shop-explorer#/mcp',
			];

			$submenu['shop-explorer'][] = [
				__( 'Get Started', 'shop-explorer' ),
				'manage_woocommerce',
				'admin.php?page=shop-explorer#/get-started',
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

		echo '<div id="shopexplore_dashboard" class="se-root"></div>';
	}

	/**
	 * Enqueue admin assets
	 */
	public function enqueue_admin_assets( $hook ) {
		// Only enqueue on Shop Explorer admin page
		if ( $hook !== 'toplevel_page_shop-explorer' ) {
			return;
		}

		// Remove admin notices on our pages
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );

		// Delegate to shared SHOPEX_Enqueue::enqueue_react_app() (single localization + prefetch + asset.php).
		$enqueue = new SHOPEX_Enqueue();
		$enqueue->enqueue_react_app();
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
	 * Get notice settings for React app
	 *
	 * @return array
	 */
	private function get_notice_settings() {
		// Get WooCommerce settings
		$woo_settings = get_option( 'wpnts_schedules_interval_woocommerce_settings', [] );
		if ( is_string( $woo_settings ) ) {
			$woo_settings = json_decode( $woo_settings, true );
		}
		if ( ! is_array( $woo_settings ) ) {
			$woo_settings = [];
		}

		return [
			'wpnts_schedules_interval_woocommerce_settings' => $woo_settings
		];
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
