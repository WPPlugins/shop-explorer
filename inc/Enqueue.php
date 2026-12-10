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
		add_action( 'wp_enqueue_scripts', [ $this, 'isolate_frontend_styles' ], 9999 );
		add_action( 'wp_print_styles', [ $this, 'isolate_frontend_styles' ], 9999 );
	}

	/**
	 * Remove active theme, block-library, global-styles and third-party plugin CSS
	 * on the frontend dashboard page only so our scoped `.se-root` styling wins cleanly (R4.1).
	 */
	public function isolate_frontend_styles() {
		if ( ! $this->is_frontend_dashboard_page() ) {
			return;
		}

		// Strip global styles & classic theme inline styles.
		wp_dequeue_style( 'global-styles' );
		wp_deregister_style( 'global-styles' );
		wp_dequeue_style( 'classic-theme-styles' );
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'wp-block-library-theme' );
		wp_dequeue_style( 'wc-blocks-style' );

		$allowed_handles = apply_filters(
			'shopex_frontend_allowed_styles',
			[
				'shop-explorer-frontend-css',
				'shop-explorer-app-styles',
				'dashicons',
				'media-views',
				'buttons',
				'wp-components',
				'editor-buttons',
				'imgareaselect',
				'wp-mediaelement',
				'mediaelement',
			]
		);

		global $wp_styles;
		if ( ! $wp_styles || ! is_array( $wp_styles->queue ) ) {
			return;
		}

		$theme_dir_uri  = get_theme_root_uri();
		$plugins_uri    = plugins_url();
		$se_plugin_uri  = SHOPEX_URL;

		foreach ( $wp_styles->queue as $handle ) {
			if ( in_array( $handle, $allowed_handles, true ) ) {
				continue;
			}
			if ( 0 === strpos( $handle, 'shop-explorer' ) || 0 === strpos( $handle, 'shopex' ) ) {
				continue;
			}

			$obj = $wp_styles->registered[ $handle ] ?? null;
			$src = $obj && ! empty( $obj->src ) ? (string) $obj->src : '';

			$is_theme_style  = $src && ( false !== strpos( $src, $theme_dir_uri ) || false !== strpos( $src, '/wp-content/themes/' ) );
			$is_other_plugin = $src && false !== strpos( $src, $plugins_uri ) && false === strpos( $src, $se_plugin_uri );
			$is_block_style  = false !== strpos( $handle, 'wp-block-' ) || false !== strpos( $handle, 'woocommerce-' ) || false !== strpos( $handle, 'wc-blocks' );

			if ( $is_theme_style || $is_other_plugin || $is_block_style ) {
				wp_dequeue_style( $handle );
			}
		}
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

		// Skip React app enqueuing for Shop Explorer admin page - AdminDashboard.php handles it
		if ( 'toplevel_page_shop-explorer' === $hook_suffix ) {
			// AdminDashboard.php handles the React app enqueuing and localization
			return;
		}

		// Maybe enqueue WooCommerce tracking scripts on admin pages too
		$this->maybe_enqueue_woo_tracking_admin( $hook_suffix );

		// Enqueue Shipping & Tracking and Order Print assets on WC order screens
		$this->maybe_enqueue_order_admin_assets( $hook_suffix );
	}

	/**
	 * Maybe enqueue Shipping & Tracking and Order Print assets on WC order screens.
	 *
	 * @param string $hook_suffix
	 */
	private function maybe_enqueue_order_admin_assets( $hook_suffix ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$is_order_screen = false;
		if ( in_array( $screen->id, [ 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' ], true ) ) {
			$is_order_screen = true;
		} elseif ( function_exists( 'wc_get_page_screen_id' ) && wc_get_page_screen_id( 'shop_order' ) === $screen->id ) {
			$is_order_screen = true;
		}

		if ( ! $is_order_screen ) {
			return;
		}

		// CSS for tracking & modals
		wp_enqueue_style(
			'shopex-tracking-css',
			SHOPEX_URL . 'assets/css/shopex-tracking.css',
			[],
			SHOPEX_VERSION
		);

		// CSS for order printing buttons
		wp_enqueue_style(
			'shopex-print-css',
			SHOPEX_URL . 'assets/css/shopex-print.css',
			[],
			SHOPEX_VERSION
		);

		// Single order tracking card JS
		if ( current_user_can( 'se_shipping_tracking' ) ) {
			wp_enqueue_script(
				'shopex-tracking-js',
				SHOPEX_URL . 'assets/js/shopex-tracking.js',
				[],
				SHOPEX_VERSION,
				true
			);

			// Bulk tracking JS (only on orders list screen)
			if ( 'edit-shop_order' === $screen->id || 'woocommerce_page_wc-orders' === $screen->id ) {
				wp_enqueue_script(
					'shopex-bulk-tracking-js',
					SHOPEX_URL . 'assets/js/shopex-bulk-tracking.js',
					[],
					SHOPEX_VERSION,
					true
				);
			}
		}

		// Print JS (bulk print helper on orders list)
		if ( current_user_can( 'se_print_documents' ) ) {
			wp_enqueue_script(
				'shopex-print-js',
				SHOPEX_URL . 'assets/js/shopex-print.js',
				[],
				SHOPEX_VERSION,
				true
			);
		}
	}

	/**
	 * Maybe enqueue WooCommerce tracking scripts in admin
	 *
	 * @param string $hook_suffix Current admin page hook suffix
	 * @since 1.0.0
	 */
	private function maybe_enqueue_woo_tracking_admin( $hook_suffix ) {
		// Check if WooCommerce is active
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Get WooCommerce settings
		$woo_settings = get_option( 'wpnts_schedules_interval_woocommerce_settings', [] );
		if ( is_string( $woo_settings ) ) {
			$woo_settings = json_decode( $woo_settings, true );
		}

		// Check if analytics is enabled
		$analytics_enabled = isset( $woo_settings['wooanalytics'] ) && $woo_settings['wooanalytics'];
		$incomplete_orders_enabled = isset( $woo_settings['incomplete_orders_tracking'] ) && $woo_settings['incomplete_orders_tracking'];
		$cart_interactions_enabled = isset( $woo_settings['cart_interactions_tracking'] ) && $woo_settings['cart_interactions_tracking'];

		// Only load if tracking is enabled
		if ( ! $analytics_enabled && ! $incomplete_orders_enabled && ! $cart_interactions_enabled ) {
			return;
		}

		// Check if we're on a WooCommerce admin page
		if ( ! $this->is_woocommerce_admin_page( $hook_suffix ) ) {
			return;
		}

		// Enqueue jQuery if not already loaded
		wp_enqueue_script( 'jquery' );

		// Enqueue cart session tracker for admin
		if ( $analytics_enabled || $cart_interactions_enabled ) {
			wp_enqueue_script(
				'wpnts-cart-session-tracker-admin',
				SHOPEX_URL . 'assets/js/wpnts-cart-session-tracker.js',
				[ 'jquery' ],
				SHOPEX_VERSION,
				true
			);

			wp_localize_script( 'wpnts-cart-session-tracker-admin', 'wpnts_cart_session_ajax', [
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'wpnts_checkout_tracking' ),
			]);
		}
	}

	/**
	 * Check if current admin page is a WooCommerce page
	 *
	 * @param string $hook_suffix Current admin page hook suffix
	 * @return bool
	 */
	private function is_woocommerce_admin_page( $hook_suffix ) {
		// WooCommerce admin pages
		$woo_pages = [
			'woocommerce_page_wc-orders',
			'woocommerce_page_wc-settings',
			'edit.php?post_type=shop_order',
			'edit.php?post_type=product',
			'post.php',
			'post-new.php',
		];

		// Check if it's a WooCommerce page
		foreach ( $woo_pages as $page ) {
			if ( strpos( $hook_suffix, $page ) !== false ) {
				return true;
			}
		}

		// Check if editing WooCommerce post types
		global $post_type;
		if ( in_array( $post_type, [ 'shop_order', 'product', 'shop_coupon' ] ) ) {
			return true;
		}

		// Check by screen
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->post_type, [ 'shop_order', 'product', 'shop_coupon' ] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Resolve built JS, CSS and asset.php metadata for an entry (supports both [name].bundle.js and [name].[contenthash].js).
	 *
	 * @param string $entry Entry name (e.g. 'index', 'setup').
	 * @return array{js:string|null, css:string|null, dependencies:array, version:string}
	 */
	public static function resolve_entry_assets( string $entry = 'index' ): array {
		$build_dir = SHOPEX_PATH . 'build/';
		$result    = [
			'js'           => null,
			'css'          => null,
			'dependencies' => [],
			'version'      => SHOPEX_VERSION,
		];

		// Prefer deterministic `[name].bundle.js` so WordPress handles cache busting via asset.php version
		// and stale watcher files can never shadow a clean build.
		$js_file = null;
		if ( file_exists( $build_dir . $entry . '.bundle.js' ) ) {
			$js_file = $build_dir . $entry . '.bundle.js';
		} else {
			$js_candidates = glob( $build_dir . $entry . '.*.js' ) ?: [];
			$js_candidates = array_values(
				array_filter(
					$js_candidates,
					static function ( $cand ) {
						$base = basename( $cand );
						return '.js' === substr( $base, -3 ) && '.asset.php' !== substr( $base, -10 );
					}
				)
			);
			if ( count( $js_candidates ) > 1 ) {
				usort(
					$js_candidates,
					static function ( $a, $b ) {
						return (int) @filemtime( $b ) <=> (int) @filemtime( $a );
					}
				);
			}
			if ( empty( $js_candidates ) && file_exists( $build_dir . $entry . '.js' ) ) {
				$js_candidates = [ $build_dir . $entry . '.js' ];
			}
			$js_file = ! empty( $js_candidates ) ? $js_candidates[0] : null;
		}

		if ( $js_file && file_exists( $js_file ) ) {
			$result['js'] = SHOPEX_URL . 'build/' . basename( $js_file );
			$asset_path   = preg_replace( '/\.js$/', '.asset.php', $js_file );
			if ( ! file_exists( $asset_path ) ) {
				$asset_path = $build_dir . $entry . '.asset.php';
			}
			if ( file_exists( $asset_path ) ) {
				$asset_meta = include $asset_path;
				if ( is_array( $asset_meta ) ) {
					$result['dependencies'] = $asset_meta['dependencies'] ?? [];
					$result['version']      = $asset_meta['version'] ?? SHOPEX_VERSION;
				}
			}
		}

		// CSS lookup (contenthash or static).
		$css_candidates = array_merge(
			glob( $build_dir . $entry . '.*.css' ) ?: [],
			glob( $build_dir . 'style-' . $entry . '.*.css' ) ?: [],
			[
				$build_dir . $entry . '.bundle.css',
				$build_dir . $entry . '.css',
				$build_dir . 'style-' . $entry . '.css',
			]
		);
		foreach ( $css_candidates as $css_cand ) {
			if ( file_exists( $css_cand ) ) {
				$result['css'] = SHOPEX_URL . 'build/' . basename( $css_cand );
				break;
			}
		}

		return $result;
	}

	/**
	 * Enqueue React application (shared by admin & frontend).
	 *
	 * @since 1.0.0
	 */
	public function enqueue_react_app() {
		$assets = self::resolve_entry_assets( 'index' );

		if ( empty( $assets['js'] ) ) {
			add_action( 'admin_notices', function () {
				echo '<div class="notice notice-error"><p>';
				esc_html_e( 'Shop Explorer: React build files not found. Please run "npm run build" to compile the assets.', 'shop-explorer' );
				echo '</p></div>';
			});
			return;
		}

		// Enqueue React + WP utility dependencies.
		wp_enqueue_script( 'wp-element' );
		wp_enqueue_script( 'wp-util' );

		// Enqueue media & editor in footer without blocking the main React bundle execution.
		wp_enqueue_media();
		if ( function_exists( 'wp_enqueue_editor' ) ) {
			wp_enqueue_editor();
		}

		if ( ! empty( $assets['css'] ) ) {
			wp_enqueue_style(
				'shop-explorer-app-styles',
				$assets['css'],
				[],
				$assets['version']
			);
		}

		$deps = array_unique( array_merge( [ 'wp-element', 'wp-util' ], $assets['dependencies'] ) );

		// Enqueue main React app.
		wp_enqueue_script(
			'shop-explorer-app',
			$assets['js'],
			$deps,
			$assets['version'],
			true
		);

		$is_pro_active = function_exists( 'shopex_is_pro_active' ) ? shopex_is_pro_active() : false;
		if ( $is_pro_active && class_exists( '\SHOPEXPLORER\Database\DatabaseManager' ) ) {
			$db_inst       = new \SHOPEXPLORER\Database\DatabaseManager();
			$is_pro_active = $db_inst->is_pro_active();
		}

		// Get WooCommerce store country and resolve to lat/lng.
		$store_country_code = ( function_exists( 'WC' ) && WC()->countries ) ? WC()->countries->get_base_country() : '';
		$store_location     = self::get_country_coordinates( $store_country_code );

		// Inline prefetch from cache only (P1.6: zero heavy queries on page render).
		$prefetch = null;
		if ( class_exists( '\SHOPEXPLORER\Core\SHOPEX_DashboardBootstrap' ) ) {
			$prefetch = \SHOPEXPLORER\Core\SHOPEX_DashboardBootstrap::get_cached_only();
		}

		$default_period = class_exists( '\SHOPEXPLORER\Core\SHOPEX_DashboardBootstrap' )
			? \SHOPEXPLORER\Core\SHOPEX_DashboardBootstrap::get_default_period()
			: 'last_30_days';

		$data_version = class_exists( '\SHOPEXPLORER\Core\SHOPEX_DataVersion' )
			? \SHOPEXPLORER\Core\SHOPEX_DataVersion::get_composite_token()
			: '1.1.1';

		$setup_data = class_exists( '\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry' )
			? \SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::get_setup()
			: [ 'status' => 'done', 'step' => 7, 'checklist_dismissed' => false ];

		$appearance_data = class_exists( '\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry' )
			? \SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::get_resolved_appearance()
			: [];

		$general_data = class_exists( '\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry' )
			? \SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::get_general()
			: [];

		$modules_data = class_exists( '\SHOPEXPLORER\Core\SHOPEX_ModuleRegistry' )
			? \SHOPEXPLORER\Core\SHOPEX_ModuleRegistry::get_localized_modules()
			: [];

		// The frontend dashboard lives on whichever page the store chose (General → dashboard page).
		$se_dash_page_id = (int) ( ! empty( $general_data['dashboard_page_id'] ) ? $general_data['dashboard_page_id'] : get_option( 'shop_explorer_dashboard_page_id', 0 ) );
		$se_dash_url     = $se_dash_page_id ? get_permalink( $se_dash_page_id ) : '';

		// Small, rarely-changing data the Orders screen needs on first paint. Sending it with
		// the page saves two REST round-trips (each ~1s of WordPress boot on slow hosts).
		$boot_data = [];
		if ( function_exists( 'wc_get_order_statuses' ) && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'se_view_orders' ) ) ) {
			$se_statuses = [];
			foreach ( wc_get_order_statuses() as $se_status => $se_label ) {
				$se_clean      = str_replace( 'wc-', '', $se_status );
				$se_statuses[] = [ 'value' => $se_clean, 'status' => $se_clean, 'label' => $se_label ];
			}
			$boot_data['orderStatuses'] = $se_statuses;

			// Read the saved option directly: constructing SHOPEX_InvoiceGenerator registers its hooks again.
			$se_inv = get_option( 'shop_explorer_invoice_settings', [] );
			$se_inv = is_array( $se_inv ) ? $se_inv : [];
			// Only what the Orders list needs; full invoice settings stay behind their own permission.
			$boot_data['invoiceSettings'] = [
				'enabled'          => ! empty( $se_inv['enabled'] ),
				'trigger_statuses' => ! empty( $se_inv['trigger_statuses'] ) ? array_values( (array) $se_inv['trigger_statuses'] ) : [ 'completed' ],
			];
		}

		// Prepare single localization payload.
		$localization_data = [
			'nonce'            => wp_create_nonce( 'wp_rest' ),
			'apiUrl'           => home_url( '/wp-json/shop-explorer/v1' ),
			'proApiUrl'        => home_url( '/wp-json/shop-explorer-pro/v1' ),
			'adminUrl'         => admin_url(),
			'adminPostUrl'     => admin_url( 'admin-post.php' ),
			'pluginUrl'        => SHOPEX_URL,
			'buildUrl'         => SHOPEX_URL . 'build/',
			'assetsUrl'        => SHOPEX_URL . 'assets/',
			'bootData'         => $boot_data,
			'frontendUrl'      => $se_dash_url ? $se_dash_url : home_url( '/shop-explorer-dashboard/' ),
			'printNonce'       => wp_create_nonce( 'shopex_print_nonce_action' ),
			'trackingNonce'    => wp_create_nonce( 'shopex_tracking_nonce' ),
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'ajaxNonces'       => [
				'uploadImage'    => wp_create_nonce( 'shopex_upload_image' ),
				'createCategory' => wp_create_nonce( 'shopex_create_category' ),
				'createTag'      => wp_create_nonce( 'shopex_create_tag' ),
				'createBrand'    => wp_create_nonce( 'shopex_create_brand' ),
			],
			'logoutUrl'        => wp_logout_url( home_url( '/shop-explorer-dashboard' ) ),
			'currentUser'      => $this->get_current_user_data(),
			'settings'         => $this->get_plugin_settings(),
			'modules'          => $modules_data,
			'general'          => $general_data,
			'appearance'       => $appearance_data,
			'setup'            => $setup_data,
			'ran_setup_wizard' => in_array( $setup_data['status'] ?? 'pending', [ 'done', 'skipped' ], true ),
			'storeCreditSettings' => class_exists( '\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry' ) ? \SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::get_store_credit() : [],
			'analyticsSettings'   => class_exists( '\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry' ) ? \SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::get_analytics() : [],
			'pointsSettings'      => class_exists( '\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry' ) ? \SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::get_points() : [],
			'strings'          => $this->get_localized_strings(),
			'notice_settings'  => $this->get_notice_settings(),
			'wooActive'        => class_exists( 'WooCommerce' ),
			'isPro'            => $is_pro_active,
			'storeLocation'    => $store_location,
			'storeCountry'     => $store_country_code,
			'currency'         => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'currencySymbol'   => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '$',
			'currencyPosition' => get_option( 'woocommerce_currency_pos', 'left' ),
			'defaultPeriod'    => $default_period,
			'dataVersion'      => $data_version,
			'prefetch'         => $prefetch,
			'mediaLibrary'     => [
				'enabled'   => true,
				'uploadUrl' => admin_url( 'async-upload.php' ),
			],
			'nonces'           => [
				'wp_rest'         => wp_create_nonce( 'wp_rest' ),
				'upload_image'    => wp_create_nonce( 'shopex_upload_image' ),
				'media_nonce'     => wp_create_nonce( 'shopex_media_nonce' ),
				'create_category' => wp_create_nonce( 'shopex_create_category' ),
				'create_tag'      => wp_create_nonce( 'shopex_create_tag' ),
				'create_brand'    => wp_create_nonce( 'shopex_create_brand' ),
			],
		];

		// Localize ONCE as shopExplorerData, then alias shopLocalizer & shopex_admin_vars in JS (P1.8).
		wp_localize_script( 'shop-explorer-app', 'shopExplorerData', $localization_data );
		wp_add_inline_script(
			'shop-explorer-app',
			'window.shopLocalizer = window.shopExplorerData; window.shopex_admin_vars = window.shopExplorerData;',
			'before'
		);
	}

	/**
	 * Enqueue frontend assets
	 *
	 * @since 1.0.0
	 */
	public function frontend_enqueue() {
		// Only enqueue on frontend dashboard pages
		if ( ! $this->is_frontend_dashboard_page() ) {
			// Check if we should load WooCommerce tracking scripts on other pages
			$this->maybe_enqueue_woo_tracking();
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

		// Enqueue React app (which handles media, editor, and single shopExplorerData localization)
		$this->enqueue_react_app();
	}

	/**
	 * Maybe enqueue WooCommerce tracking scripts
	 *
	 * @since 1.0.0
	 */
	private function maybe_enqueue_woo_tracking() {
		// Check if WooCommerce is active
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Get WooCommerce settings
		$woo_settings = get_option( 'wpnts_schedules_interval_woocommerce_settings', [] );
		if ( is_string( $woo_settings ) ) {
			$woo_settings = json_decode( $woo_settings, true );
		}

		// Check if analytics is enabled
		$analytics_enabled = isset( $woo_settings['wooanalytics'] ) && $woo_settings['wooanalytics'];
		$incomplete_orders_enabled = isset( $woo_settings['incomplete_orders_tracking'] ) && $woo_settings['incomplete_orders_tracking'];
		$cart_interactions_enabled = isset( $woo_settings['cart_interactions_tracking'] ) && $woo_settings['cart_interactions_tracking'];

		// Only load on WooCommerce pages if tracking is enabled
		if ( ! $analytics_enabled && ! $incomplete_orders_enabled && ! $cart_interactions_enabled ) {
			return;
		}

		// Check if we're on a WooCommerce page
		if ( ! $this->is_woocommerce_page() ) {
			return;
		}

		// Enqueue jQuery if not already loaded
		wp_enqueue_script( 'jquery' );

		// Enqueue cart session tracker
		if ( $analytics_enabled || $cart_interactions_enabled ) {
			wp_enqueue_script(
				'wpnts-cart-session-tracker',
				SHOPEX_URL . 'assets/js/wpnts-cart-session-tracker.js',
				[ 'jquery' ],
				SHOPEX_VERSION,
				true
			);

			wp_localize_script( 'wpnts-cart-session-tracker', 'wpnts_cart_session_ajax', [
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'wpnts_checkout_tracking' ),
			]);
		}

		// Enqueue checkout tracking scripts
		if ( $incomplete_orders_enabled ) {
			// Basic checkout tracking
			wp_enqueue_script(
				'wpnts-checkout-tracking',
				SHOPEX_URL . 'assets/js/wpnts-checkout-tracking.js',
				[ 'jquery' ],
				SHOPEX_VERSION,
				true
			);

			// Enhanced checkout tracking
			wp_enqueue_script(
				'wpnts-enhanced-checkout-tracking',
				SHOPEX_URL . 'assets/js/wpnts-enhanced-checkout-tracking.js',
				[ 'jquery', 'wpnts-checkout-tracking' ],
				SHOPEX_VERSION,
				true
			);

			// Localize checkout tracking scripts
			wp_localize_script( 'wpnts-checkout-tracking', 'wpnts_checkout_ajax', [
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'wpnts_checkout_tracking' ),
			]);

			wp_localize_script( 'wpnts-enhanced-checkout-tracking', 'wpnts_checkout_ajax', [
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'wpnts_checkout_tracking' ),
			]);
		}
	}

	/**
	 * Check if current page is a WooCommerce page
	 *
	 * @return bool
	 */
	private function is_woocommerce_page() {
		// Check if it's a WooCommerce page
		if ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) {
			return true;
		}

		// Check specific WooCommerce pages
		if ( is_shop() || is_product_category() || is_product_tag() || is_product() ) {
			return true;
		}

		// Check cart and checkout pages
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return true;
		}

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}

		// Check account pages
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			return true;
		}

		// Check by body class
		global $post;
		if ( $post ) {
			$post_classes = get_post_class( '', $post->ID );
			$woo_classes = [ 'woocommerce', 'woocommerce-page', 'woocommerce-cart', 'woocommerce-checkout' ];
			
			if ( array_intersect( $woo_classes, $post_classes ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get current user data for React app, including all SE-specific capabilities.
	 *
	 * @return array
	 */
	private function get_current_user_data() {
		$current_user = wp_get_current_user();

		// All SE capabilities to expose to React.
		$se_caps = \SHOPEXPLORER\Modules\SHOPEX_RoleManager::all_se_capabilities();
		$capabilities = [
			'manage_woocommerce' => current_user_can( 'manage_woocommerce' ),
			'manage_options'     => current_user_can( 'manage_options' ),
			'edit_shop_orders'   => current_user_can( 'edit_shop_orders' ),
			'edit_products'      => current_user_can( 'edit_products' ),
		];
		foreach ( $se_caps as $cap ) {
			$capabilities[ $cap ] = current_user_can( $cap );
		}

		// Login redirect settings so the React UI can show the correct toggle state.
		$redirect_settings = \SHOPEXPLORER\Modules\SHOPEX_RoleManager::get_login_redirect_settings();

		return [
			'id'                    => $current_user->ID,
			'name'                  => $current_user->display_name,
			'email'                 => $current_user->user_email,
			'roles'                 => $current_user->roles,
			'capabilities'          => $capabilities,
			'loginRedirectSettings' => $redirect_settings,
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
			'customer_management' => isset( $settings['customer_management'] ) ? $settings['customer_management'] : [
				'enabled' => false,
			],
			'expenses_management' => isset( $settings['expenses_management'] ) ? $settings['expenses_management'] : [
				'enabled' => false,
			],
			'analytics_management' => isset( $settings['analytics_management'] ) ? $settings['analytics_management'] : [
				'enabled' => false,
			],
			'shipping_management' => isset( $settings['shipping_management'] ) ? $settings['shipping_management'] : [
				'enabled' => false,
			],
			'printing_management' => isset( $settings['printing_management'] ) ? $settings['printing_management'] : [
				'enabled' => false,
			],
		];
	}

	/**
	 * Resolve a country code to lat/lng coordinates
	 *
	 * @param string $country_code ISO 3166-1 alpha-2
	 * @return array { lat: float, lng: float }
	 */
	public static function get_country_coordinates( $country_code ) {
		$coords = [
			'AD' => [ 'lat' => 42.5462, 'lng' => 1.6016 ],
			'AE' => [ 'lat' => 23.4241, 'lng' => 53.8478 ],
			'AF' => [ 'lat' => 33.9391, 'lng' => 67.7100 ],
			'AG' => [ 'lat' => 17.0608, 'lng' => -61.7964 ],
			'AL' => [ 'lat' => 41.1533, 'lng' => 20.1683 ],
			'AM' => [ 'lat' => 40.0691, 'lng' => 45.0382 ],
			'AO' => [ 'lat' => -11.2027, 'lng' => 17.8739 ],
			'AR' => [ 'lat' => -38.4161, 'lng' => -63.6167 ],
			'AT' => [ 'lat' => 47.5162, 'lng' => 14.5501 ],
			'AU' => [ 'lat' => -25.2744, 'lng' => 133.7751 ],
			'AZ' => [ 'lat' => 40.1431, 'lng' => 47.5769 ],
			'BA' => [ 'lat' => 43.9159, 'lng' => 17.6791 ],
			'BB' => [ 'lat' => 13.1939, 'lng' => -59.5432 ],
			'BD' => [ 'lat' => 23.6850, 'lng' => 90.3563 ],
			'BE' => [ 'lat' => 50.5039, 'lng' => 4.4699 ],
			'BF' => [ 'lat' => 12.3641, 'lng' => -1.5275 ],
			'BG' => [ 'lat' => 42.7339, 'lng' => 25.4858 ],
			'BH' => [ 'lat' => 26.0275, 'lng' => 50.5500 ],
			'BI' => [ 'lat' => -3.3731, 'lng' => 29.9189 ],
			'BJ' => [ 'lat' => 9.3077, 'lng' => 2.3158 ],
			'BN' => [ 'lat' => 4.5353, 'lng' => 114.7277 ],
			'BO' => [ 'lat' => -16.2902, 'lng' => -63.5887 ],
			'BR' => [ 'lat' => -14.2350, 'lng' => -51.9253 ],
			'BS' => [ 'lat' => 25.0343, 'lng' => -77.3963 ],
			'BT' => [ 'lat' => 27.5142, 'lng' => 90.4336 ],
			'BW' => [ 'lat' => -22.3285, 'lng' => 24.6849 ],
			'BY' => [ 'lat' => 53.7098, 'lng' => 27.9534 ],
			'BZ' => [ 'lat' => 17.1899, 'lng' => -88.4976 ],
			'CA' => [ 'lat' => 56.1304, 'lng' => -106.3468 ],
			'CD' => [ 'lat' => -4.0383, 'lng' => 21.7587 ],
			'CF' => [ 'lat' => 6.6111, 'lng' => 20.9394 ],
			'CG' => [ 'lat' => -0.2280, 'lng' => 15.8277 ],
			'CH' => [ 'lat' => 46.8182, 'lng' => 8.2275 ],
			'CI' => [ 'lat' => 7.5400, 'lng' => -5.5471 ],
			'CL' => [ 'lat' => -35.6751, 'lng' => -71.5430 ],
			'CM' => [ 'lat' => 3.8480, 'lng' => 11.5021 ],
			'CN' => [ 'lat' => 35.8617, 'lng' => 104.1954 ],
			'CO' => [ 'lat' => 4.5709, 'lng' => -74.2973 ],
			'CR' => [ 'lat' => 9.7489, 'lng' => -83.7534 ],
			'CU' => [ 'lat' => 21.5218, 'lng' => -77.7812 ],
			'CV' => [ 'lat' => 16.5388, 'lng' => -23.0418 ],
			'CY' => [ 'lat' => 35.1264, 'lng' => 33.4299 ],
			'CZ' => [ 'lat' => 49.8175, 'lng' => 15.4730 ],
			'DE' => [ 'lat' => 51.1657, 'lng' => 10.4515 ],
			'DJ' => [ 'lat' => 11.8251, 'lng' => 42.5903 ],
			'DK' => [ 'lat' => 56.2639, 'lng' => 9.5018 ],
			'DM' => [ 'lat' => 15.4150, 'lng' => -61.3710 ],
			'DO' => [ 'lat' => 18.7357, 'lng' => -70.1627 ],
			'DZ' => [ 'lat' => 28.0339, 'lng' => 1.6596 ],
			'EC' => [ 'lat' => -1.8312, 'lng' => -78.1834 ],
			'EE' => [ 'lat' => 58.5953, 'lng' => 25.0136 ],
			'EG' => [ 'lat' => 26.8206, 'lng' => 30.8025 ],
			'ER' => [ 'lat' => 15.1794, 'lng' => 39.7823 ],
			'ES' => [ 'lat' => 40.4637, 'lng' => -3.7492 ],
			'ET' => [ 'lat' => 9.1450, 'lng' => 40.4897 ],
			'FI' => [ 'lat' => 61.9241, 'lng' => 25.7482 ],
			'FJ' => [ 'lat' => -16.5782, 'lng' => 179.4144 ],
			'FR' => [ 'lat' => 46.2276, 'lng' => 2.2137 ],
			'GA' => [ 'lat' => -0.8037, 'lng' => 11.6094 ],
			'GB' => [ 'lat' => 55.3781, 'lng' => -3.4360 ],
			'GD' => [ 'lat' => 12.1165, 'lng' => -61.6790 ],
			'GE' => [ 'lat' => 42.3154, 'lng' => 43.3569 ],
			'GH' => [ 'lat' => 7.9465, 'lng' => -1.0232 ],
			'GM' => [ 'lat' => 13.4432, 'lng' => -15.3101 ],
			'GN' => [ 'lat' => 9.9456, 'lng' => -11.2103 ],
			'GQ' => [ 'lat' => 1.6508, 'lng' => 10.2679 ],
			'GR' => [ 'lat' => 39.0742, 'lng' => 21.8243 ],
			'GT' => [ 'lat' => 15.7835, 'lng' => -90.2308 ],
			'GW' => [ 'lat' => 11.8037, 'lng' => -15.1804 ],
			'GY' => [ 'lat' => 4.8604, 'lng' => -58.9302 ],
			'HN' => [ 'lat' => 15.1999, 'lng' => -86.2419 ],
			'HR' => [ 'lat' => 45.1000, 'lng' => 15.2000 ],
			'HT' => [ 'lat' => 18.9712, 'lng' => -72.2852 ],
			'HU' => [ 'lat' => 47.1625, 'lng' => 19.5033 ],
			'ID' => [ 'lat' => -0.7893, 'lng' => 113.9213 ],
			'IE' => [ 'lat' => 53.4129, 'lng' => -8.2439 ],
			'IL' => [ 'lat' => 31.0461, 'lng' => 34.8516 ],
			'IN' => [ 'lat' => 20.5937, 'lng' => 78.9629 ],
			'IQ' => [ 'lat' => 33.2232, 'lng' => 43.6793 ],
			'IR' => [ 'lat' => 32.4279, 'lng' => 53.6880 ],
			'IS' => [ 'lat' => 64.9631, 'lng' => -19.0208 ],
			'IT' => [ 'lat' => 41.8719, 'lng' => 12.5674 ],
			'JM' => [ 'lat' => 18.1096, 'lng' => -77.2975 ],
			'JO' => [ 'lat' => 30.5852, 'lng' => 36.2384 ],
			'JP' => [ 'lat' => 36.2048, 'lng' => 138.2529 ],
			'KE' => [ 'lat' => -0.0236, 'lng' => 37.9062 ],
			'KG' => [ 'lat' => 41.2044, 'lng' => 74.7661 ],
			'KH' => [ 'lat' => 12.5657, 'lng' => 104.9910 ],
			'KI' => [ 'lat' => -3.3704, 'lng' => -168.7340 ],
			'KM' => [ 'lat' => -11.6455, 'lng' => 43.3333 ],
			'KN' => [ 'lat' => 17.3578, 'lng' => -62.7830 ],
			'KP' => [ 'lat' => 40.3399, 'lng' => 127.5101 ],
			'KR' => [ 'lat' => 35.9078, 'lng' => 127.7669 ],
			'KW' => [ 'lat' => 29.3117, 'lng' => 47.4818 ],
			'KZ' => [ 'lat' => 48.0196, 'lng' => 66.9237 ],
			'LA' => [ 'lat' => 19.8563, 'lng' => 102.4955 ],
			'LB' => [ 'lat' => 33.8547, 'lng' => 35.8623 ],
			'LC' => [ 'lat' => 13.9094, 'lng' => -60.9789 ],
			'LI' => [ 'lat' => 47.1660, 'lng' => 9.5554 ],
			'LK' => [ 'lat' => 7.8731, 'lng' => 80.7718 ],
			'LR' => [ 'lat' => 6.4281, 'lng' => -9.4295 ],
			'LS' => [ 'lat' => -29.6100, 'lng' => 28.2336 ],
			'LT' => [ 'lat' => 55.1694, 'lng' => 23.8813 ],
			'LU' => [ 'lat' => 49.8153, 'lng' => 6.1296 ],
			'LV' => [ 'lat' => 56.8796, 'lng' => 24.6032 ],
			'LY' => [ 'lat' => 26.3351, 'lng' => 17.2283 ],
			'MA' => [ 'lat' => 31.7917, 'lng' => -7.0926 ],
			'MC' => [ 'lat' => 43.7384, 'lng' => 7.4246 ],
			'MD' => [ 'lat' => 47.4116, 'lng' => 28.3699 ],
			'ME' => [ 'lat' => 42.7087, 'lng' => 19.3744 ],
			'MG' => [ 'lat' => -18.7669, 'lng' => 46.8691 ],
			'MH' => [ 'lat' => 7.1315, 'lng' => 171.1845 ],
			'MK' => [ 'lat' => 41.6086, 'lng' => 21.7453 ],
			'ML' => [ 'lat' => 17.5707, 'lng' => -3.9962 ],
			'MM' => [ 'lat' => 21.9162, 'lng' => 95.9560 ],
			'MN' => [ 'lat' => 46.8625, 'lng' => 103.8467 ],
			'MR' => [ 'lat' => 21.0079, 'lng' => -10.9408 ],
			'MT' => [ 'lat' => 35.9375, 'lng' => 14.3754 ],
			'MU' => [ 'lat' => -20.3484, 'lng' => 57.5522 ],
			'MV' => [ 'lat' => 3.2028, 'lng' => 73.2207 ],
			'MW' => [ 'lat' => -13.2543, 'lng' => 34.3015 ],
			'MX' => [ 'lat' => 23.6345, 'lng' => -102.5528 ],
			'MY' => [ 'lat' => 4.2105, 'lng' => 101.9758 ],
			'MZ' => [ 'lat' => -18.6657, 'lng' => 35.5296 ],
			'NA' => [ 'lat' => -22.9576, 'lng' => 18.4904 ],
			'NE' => [ 'lat' => 17.6078, 'lng' => 8.0817 ],
			'NG' => [ 'lat' => 9.0820, 'lng' => 8.6753 ],
			'NI' => [ 'lat' => 12.8654, 'lng' => -85.2072 ],
			'NL' => [ 'lat' => 52.1326, 'lng' => 5.2913 ],
			'NO' => [ 'lat' => 60.4720, 'lng' => 8.4689 ],
			'NP' => [ 'lat' => 28.3949, 'lng' => 84.1240 ],
			'NR' => [ 'lat' => -0.5228, 'lng' => 166.9315 ],
			'NZ' => [ 'lat' => -40.9006, 'lng' => 174.8860 ],
			'OM' => [ 'lat' => 21.4735, 'lng' => 55.9754 ],
			'PA' => [ 'lat' => 8.5380, 'lng' => -80.7821 ],
			'PE' => [ 'lat' => -9.1900, 'lng' => -75.0152 ],
			'PG' => [ 'lat' => -6.3149, 'lng' => 143.9555 ],
			'PH' => [ 'lat' => 12.8797, 'lng' => 121.7740 ],
			'PK' => [ 'lat' => 30.3753, 'lng' => 69.3451 ],
			'PL' => [ 'lat' => 51.9194, 'lng' => 19.1451 ],
			'PT' => [ 'lat' => 39.3999, 'lng' => -8.2245 ],
			'PW' => [ 'lat' => 7.5150, 'lng' => 134.5825 ],
			'PY' => [ 'lat' => -23.4425, 'lng' => -58.4438 ],
			'QA' => [ 'lat' => 25.3548, 'lng' => 51.1839 ],
			'RO' => [ 'lat' => 45.9432, 'lng' => 24.9668 ],
			'RS' => [ 'lat' => 44.0165, 'lng' => 21.0059 ],
			'RU' => [ 'lat' => 61.5240, 'lng' => 105.3188 ],
			'RW' => [ 'lat' => -1.9403, 'lng' => 29.8739 ],
			'SA' => [ 'lat' => 23.8859, 'lng' => 45.0792 ],
			'SB' => [ 'lat' => -9.6457, 'lng' => 160.1562 ],
			'SC' => [ 'lat' => -4.6796, 'lng' => 55.4920 ],
			'SD' => [ 'lat' => 12.8628, 'lng' => 30.2176 ],
			'SE' => [ 'lat' => 60.1282, 'lng' => 18.6435 ],
			'SG' => [ 'lat' => 1.3521, 'lng' => 103.8198 ],
			'SI' => [ 'lat' => 46.1512, 'lng' => 14.9955 ],
			'SK' => [ 'lat' => 48.6690, 'lng' => 19.6990 ],
			'SL' => [ 'lat' => 8.4606, 'lng' => -11.7799 ],
			'SM' => [ 'lat' => 43.9424, 'lng' => 12.4578 ],
			'SN' => [ 'lat' => 14.4974, 'lng' => -14.4524 ],
			'SO' => [ 'lat' => 5.1521, 'lng' => 46.1996 ],
			'SR' => [ 'lat' => 3.9193, 'lng' => -56.0278 ],
			'SS' => [ 'lat' => 4.8594, 'lng' => 31.5713 ],
			'ST' => [ 'lat' => 0.1864, 'lng' => 6.6131 ],
			'SV' => [ 'lat' => 13.7942, 'lng' => -88.8965 ],
			'SY' => [ 'lat' => 34.8021, 'lng' => 38.9968 ],
			'SZ' => [ 'lat' => -26.5225, 'lng' => 31.4659 ],
			'TD' => [ 'lat' => 15.4542, 'lng' => 18.7322 ],
			'TG' => [ 'lat' => 8.6195, 'lng' => 0.8248 ],
			'TH' => [ 'lat' => 15.8700, 'lng' => 100.9925 ],
			'TJ' => [ 'lat' => 38.8610, 'lng' => 71.2761 ],
			'TL' => [ 'lat' => -8.8742, 'lng' => 125.7275 ],
			'TM' => [ 'lat' => 38.9697, 'lng' => 59.5563 ],
			'TN' => [ 'lat' => 33.8869, 'lng' => 9.5375 ],
			'TO' => [ 'lat' => -21.1790, 'lng' => -175.1982 ],
			'TR' => [ 'lat' => 38.9637, 'lng' => 35.2433 ],
			'TT' => [ 'lat' => 10.6918, 'lng' => -61.2225 ],
			'TV' => [ 'lat' => -7.1095, 'lng' => 177.6493 ],
			'TZ' => [ 'lat' => -6.3690, 'lng' => 34.8888 ],
			'UA' => [ 'lat' => 48.3794, 'lng' => 31.1656 ],
			'UG' => [ 'lat' => 1.3733, 'lng' => 32.2903 ],
			'US' => [ 'lat' => 39.8283, 'lng' => -98.5795 ],
			'UY' => [ 'lat' => -32.5228, 'lng' => -55.7658 ],
			'UZ' => [ 'lat' => 41.3775, 'lng' => 64.5853 ],
			'VA' => [ 'lat' => 41.9029, 'lng' => 12.4534 ],
			'VC' => [ 'lat' => 12.9843, 'lng' => -61.2872 ],
			'VE' => [ 'lat' => 6.4238, 'lng' => -66.5897 ],
			'VN' => [ 'lat' => 14.0583, 'lng' => 108.2772 ],
			'VU' => [ 'lat' => -15.3767, 'lng' => 166.9592 ],
			'WS' => [ 'lat' => -13.7590, 'lng' => -172.1046 ],
			'YE' => [ 'lat' => 15.5527, 'lng' => 48.5164 ],
			'ZA' => [ 'lat' => -30.5595, 'lng' => 22.9375 ],
			'ZM' => [ 'lat' => -13.1339, 'lng' => 27.8493 ],
			'ZW' => [ 'lat' => -19.0154, 'lng' => 29.1549 ],
		];

		if ( ! empty( $country_code ) && isset( $coords[ strtoupper( $country_code ) ] ) ) {
			return $coords[ strtoupper( $country_code ) ];
		}

		// Default fallback: world centre
		return [ 'lat' => 20.0, 'lng' => 0.0 ];
	}
}
