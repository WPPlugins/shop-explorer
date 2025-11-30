<?php
/**
 * Enqueue Class
 *
 * Handles asset enqueuing for the Shop Explorer plugin
 *
 * @package SHOPEXPLORER\Inc
 * @since 1.0.0
 */

namespace SHOPEXPLORER\Inc;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Enqueue class for handling assets
 *
 * @since 1.0.0
 */
class SHOPEX_Enqueue {

	/**
	 * Register hooks
	 *
	 * @since 1.0.0
	 */
	public function register() {
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'frontend_enqueue' ] );
	}

	/**
	 * Enqueue admin assets
	 *
	 * @param string $hook_suffix Current admin page hook suffix
	 * @since 1.0.0
	 */
	public function admin_enqueue( $hook_suffix ) {
		// Always enqueue admin CSS globally for menu icon
		wp_enqueue_style(
			'shop-explorer-admin-global',
			SHOPEX_URL . 'assets/css/admin.css',
			[],
			SHOPEX_VERSION
		);

		// Only load React app on our plugin pages
		if ( 'toplevel_page_shop-explorer' !== $hook_suffix ) {
			return;
		}

		// Remove admin notices on our pages
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );

		// Enqueue WordPress media scripts for media library functionality
		wp_enqueue_media();

		// Enqueue WordPress editor for rich text editing
		wp_enqueue_editor();

		// Enqueue React app
		$this->enqueue_react_app();
	}

	/**
	 * Enqueue React application
	 *
	 * @since 1.0.0
	 */
	private function enqueue_react_app() {
		// Check if build files exist
		$build_js_file = SHOPEX_PATH . 'build/index.bundle.js';

		if ( ! file_exists( $build_js_file ) ) {
			// Show admin notice if build file doesn't exist
			add_action( 'admin_notices', function () {
				echo '<div class="notice notice-error"><p>';
				esc_html_e( 'Shop Explorer: React build files not found. Please run "npm run build" to compile the assets.', 'shop-explorer' );
				echo '</p></div>';
			});
			return;
		}

		// Enqueue React dependencies
		wp_enqueue_script( 'wp-element' );
		wp_enqueue_script( 'wp-util' );

		// Enqueue WordPress Media Library
		wp_enqueue_media();

		// Try to find and enqueue CSS file (webpack may generate different names)
		$possible_css_files = [
			'build/index.bundle.css',
			'build/index.css',
			'build/style-index.css',
		];

		foreach ( $possible_css_files as $css_file ) {
			if ( file_exists( SHOPEX_PATH . $css_file ) ) {
				wp_enqueue_style(
					'shop-explorer-app-styles',
					SHOPEX_URL . $css_file,
					[],
					SHOPEX_VERSION
				);
				break;
			}
		}

		// Enqueue additional WordPress media dependencies
		wp_enqueue_script( 'media-models' );
		wp_enqueue_script( 'media-views' );
		wp_enqueue_script( 'media-editor' );

		// Enqueue main React app
		wp_enqueue_script(
			'shop-explorer-app',
			SHOPEX_URL . 'build/index.bundle.js',
			[ 'jquery', 'wp-element', 'wp-util', 'media-models', 'media-views', 'media-editor' ],
			SHOPEX_VERSION,
			true
		);

		// Localize script with data
		wp_localize_script( 'shop-explorer-app', 'shopExplorerData', [
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'apiUrl' => home_url( '/wp-json/shop-explorer/v1' ),
			'adminUrl' => admin_url(),
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'logoutUrl' => wp_logout_url( home_url( '/shop-explorer-dashboard' ) ),
			'currentUser' => $this->get_current_user_data(),
			'settings' => $this->get_plugin_settings(),
			'strings' => $this->get_localized_strings(),
			'mediaLibrary' => [
				'enabled' => true,
				'uploadUrl' => admin_url( 'async-upload.php' ),
			],
			'nonces' => [
				'upload_image' => wp_create_nonce( 'shopex_upload_image' ),
				'media_nonce' => wp_create_nonce( 'shopex_media_nonce' ),
				'create_category' => wp_create_nonce( 'shopex_create_category' ),
				'create_tag' => wp_create_nonce( 'shopex_create_tag' ),
				'create_brand' => wp_create_nonce( 'shopex_create_brand' ),
			],
		]);
	}

	/**
	 * Enqueue frontend assets
	 *
	 * @since 1.0.0
	 */
	public function frontend_enqueue() {
		// Only enqueue on frontend dashboard pages
		if ( ! $this->is_frontend_dashboard_page() ) {
			return;
		}

		// Always load frontend CSS for login page
		wp_enqueue_style(
			'shop-explorer-frontend-css',
			SHOPEX_URL . 'assets/css/frontend.css',
			[],
			SHOPEX_VERSION
		);

		// Check if user is logged in before loading React app
		if ( ! is_user_logged_in() ) {
			return;
		}

		// Note: We load the React app regardless of Quick Actions settings
		// The React app itself can handle showing/hiding features based on settings

		// Enqueue WordPress media scripts
		wp_enqueue_media();

		// Enqueue React app (same as admin)
		$this->enqueue_react_app();

		// Add inline script to verify loading
		wp_add_inline_script( 'shop-explorer-app', 'console.log("Shop Explorer frontend scripts loaded");', 'after' );
	}

	/**
	 * Get current user data for React app
	 *
	 * @return array
	 */
	private function get_current_user_data() {
		$current_user = wp_get_current_user();

		return [
			'id' => $current_user->ID,
			'name' => $current_user->display_name,
			'email' => $current_user->user_email,
			'roles' => $current_user->roles,
			'capabilities' => [
				'manage_woocommerce' => current_user_can( 'manage_woocommerce' ),
				'manage_options' => current_user_can( 'manage_options' ),
				'edit_shop_orders' => current_user_can( 'edit_shop_orders' ),
				'edit_products' => current_user_can( 'edit_products' ),
			],
		];
	}

	/**
	 * Get plugin settings for React app
	 *
	 * @return array
	 */
	private function get_plugin_settings() {
		// Get configuration manager instance
		$config_manager = null;
		if ( class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ShopExplorer' ) ) {
			$shop_explorer = \SHOPEXPLORER\Core\SHOPEX_ShopExplorer::get_instance();
			$config_manager = $shop_explorer->get_config_manager();
		}

		if ( ! $config_manager ) {
			return [];
		}

		return [
			'modes' => $config_manager->get_mode_settings(),
			'syncPreferences' => $config_manager->get_sync_preferences(),
			'isDualMode' => $config_manager->is_dual_mode_enabled(),
		];
	}

	/**
	 * Get localized strings for React app
	 *
	 * @return array
	 */
	private function get_localized_strings() {
		return [
			'dashboard' => __( 'Dashboard', 'shop-explorer' ),
			'orders' => __( 'Orders', 'shop-explorer' ),
			'products' => __( 'Products', 'shop-explorer' ),
			'vendors' => __( 'Vendors', 'shop-explorer' ),
			'settings' => __( 'Settings', 'shop-explorer' ),
			'loading' => __( 'Loading...', 'shop-explorer' ),
			'error' => __( 'Error', 'shop-explorer' ),
			'success' => __( 'Success', 'shop-explorer' ),
			'save' => __( 'Save', 'shop-explorer' ),
			'cancel' => __( 'Cancel', 'shop-explorer' ),
			'delete' => __( 'Delete', 'shop-explorer' ),
			'edit' => __( 'Edit', 'shop-explorer' ),
			'view' => __( 'View', 'shop-explorer' ),
		];
	}

	/**
	 * Check if current page is frontend dashboard
	 *
	 * @return bool
	 */
	private function is_frontend_dashboard_page() {
		global $post;

		// Check if we're on the shop-explorer-dashboard page
		if ( is_page( 'shop-explorer-dashboard' ) ) {
			return true;
		}

		// Check by page template
		if ( $post ) {
			$page_template = get_page_template_slug( $post->ID );
			if ( $page_template === 'shop-explorer-dashboard' ||
				 $page_template === 'shop-explorer-frontend-dashboard' ||
				 $page_template === 'templates/shop-explorer-dashboard.php' ) {
				return true;
			}
		}

		// Check by page ID stored in options
		$dashboard_page_id = get_option( 'shop_explorer_dashboard_page_id' );
		if ( $dashboard_page_id && is_page( $dashboard_page_id ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Get frontend settings for React app
	 *
	 * @return array
	 */
	private function get_frontend_settings() {
		$settings = get_option( 'shop_explorer_frontend_settings', [] );

		return [
			'orders_management' => isset( $settings['orders_management'] ) ? $settings['orders_management'] : [
				'enabled' => false,
				'default_statuses' => [],
				'custom_statuses' => [],
				'filter_settings' => [],
				'filter_sections' => [],
			],
			'products_management' => isset( $settings['products_management'] ) ? $settings['products_management'] : [
				'enabled' => false,
			],
		];
	}
}
