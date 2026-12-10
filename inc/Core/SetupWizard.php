<?php
/**
 * Setup Wizard & Get Started Controller (Phase 5: S5.1 - S5.3)
 *
 * Handles:
 * - Hidden full-screen admin page `admin.php?page=shop-explorer-setup`
 * - Activation redirect (`shopex_activation_redirect`) when `shopex_setup.status === 'pending'`
 * - Dismissible upgrade notice for existing sites
 * - REST endpoints for wizard steps (`POST /setup/step`) & real-state checklist (`GET /setup/status`, `POST /setup/fix`)
 *
 * @package SHOPEXPLORER\Core
 * @since 1.12.0
 */

namespace SHOPEXPLORER\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SHOPEX_SetupWizard
 */
class SHOPEX_SetupWizard {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'register_hidden_page' ] );
		add_action( 'admin_init', [ __CLASS__, 'maybe_redirect_on_activation' ], 5 );
		add_action( 'admin_init', [ __CLASS__, 'maybe_render_fullscreen_wizard' ], 20 );
		add_action( 'admin_notices', [ __CLASS__, 'maybe_show_personalise_notice' ] );
		add_action( 'wp_ajax_shopex_dismiss_personalise_notice', [ __CLASS__, 'ajax_dismiss_notice' ] );
	}

	/**
	 * Register hidden submenu page so WordPress permits `admin.php?page=shop-explorer-setup`.
	 *
	 * @return void
	 */
	public static function register_hidden_page() {
		add_submenu_page(
			null,
			__( 'Shop Explorer Setup', 'shop-explorer' ),
			__( 'Shop Explorer Setup', 'shop-explorer' ),
			'manage_options',
			'shop-explorer-setup',
			'__return_empty_string'
		);
	}

	/**
	 * Redirect to wizard once after fresh activation when setup is pending.
	 *
	 * @return void
	 */
	public static function maybe_redirect_on_activation() {
		if ( ! get_option( 'shopex_activation_redirect' ) ) {
			return;
		}
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_network_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) {
			delete_option( 'shopex_activation_redirect' );
			return;
		}

		delete_option( 'shopex_activation_redirect' );

		$setup = SHOPEX_SettingsRegistry::get_setup();
		if ( 'pending' !== ( $setup['status'] ?? 'pending' ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=shop-explorer-setup' ) );
		exit;
	}

	/**
	 * Render standalone full-screen wizard without WordPress admin chrome (S5.1).
	 *
	 * @return void
	 */
	public static function maybe_render_fullscreen_wizard() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'shop-explorer-setup' !== $page ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access the setup wizard.', 'shop-explorer' ) );
		}

		// Ensure media uploader is ready for step 3 (Branding).
		wp_enqueue_media();
		wp_enqueue_script( 'wp-element' );
		wp_enqueue_script( 'wp-util' );

		$setup_assets = \SHOPEXPLORER\Inc\SHOPEX_Enqueue::resolve_entry_assets( 'setup' );
		$app_assets   = \SHOPEXPLORER\Inc\SHOPEX_Enqueue::resolve_entry_assets( 'index' );

		$css_url = $setup_assets['css'] ?: $app_assets['css'];
		if ( $css_url ) {
			wp_enqueue_style( 'shop-explorer-setup-styles', $css_url, [], $setup_assets['version'] );
		}

		$js_url = $setup_assets['js'] ?: $app_assets['js'];
		if ( $js_url ) {
			$deps = array_unique( array_merge( [ 'wp-element', 'wp-util' ], $setup_assets['dependencies'] ) );
			wp_enqueue_script( 'shop-explorer-setup-app', $js_url, $deps, $setup_assets['version'], true );
			wp_localize_script(
				'shop-explorer-setup-app',
				'shopExplorerData',
				[
					'nonce'         => wp_create_nonce( 'wp_rest' ),
					'apiUrl'        => home_url( '/wp-json/shop-explorer/v1' ),
					'adminUrl'      => admin_url(),
					'pluginUrl'     => SHOPEX_URL,
					'buildUrl'      => SHOPEX_URL . 'build/',
					'assetsUrl'     => SHOPEX_URL . 'assets/',
					'frontendUrl'   => home_url( '/shop-explorer-dashboard/' ),
					'isPro'         => function_exists( 'shopex_is_pro_active' ) ? shopex_is_pro_active() : false,
					'general'       => SHOPEX_SettingsRegistry::get_general(),
					'appearance'    => SHOPEX_SettingsRegistry::get_resolved_appearance(),
					'modules'       => SHOPEX_ModuleRegistry::get_localized_modules(),
					'setup'         => SHOPEX_SettingsRegistry::get_setup(),
					'pages'         => self::get_available_pages(),
					'roles'         => self::get_invitable_roles(),
				]
			);
			wp_add_inline_script(
				'shop-explorer-setup-app',
				'window.shopLocalizer = window.shopExplorerData;',
				'before'
			);
		}

		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
			<title><?php esc_html_e( 'Shop Explorer Setup', 'shop-explorer' ); ?></title>
			<?php
			SHOPEX_ThemeHeadScript::print_inline_script();
			wp_print_styles();
			wp_print_head_scripts();
			?>
			<style>
				html, body { margin: 0; padding: 0; min-height: 100vh; }
			</style>
		</head>
		<body class="se-setup-body">
			<div id="shopexplorer_setup_wizard" class="se-root"></div>
			<?php
			// This standalone page exits before `admin_footer`, where core normally
			// prints the Backbone templates (#tmpl-media-modal, etc.) that wp.media() needs.
			if ( function_exists( 'wp_print_media_templates' ) ) {
				wp_print_media_templates();
			}
			wp_print_footer_scripts();
			?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Show dismissible personalise notice for existing upgraded installs.
	 *
	 * @return void
	 */
	public static function maybe_show_personalise_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_option( 'shopex_personalise_notice_dismissed' ) ) {
			return;
		}
		$setup = SHOPEX_SettingsRegistry::get_setup();
		if ( 'done' !== ( $setup['status'] ?? '' ) || ! empty( $setup['completed_at'] ) ) {
			// Only show on upgraded installs (where status was auto-marked done with empty completed_at).
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ! in_array( $screen->id, [ 'dashboard', 'plugins' ], true ) ) {
			return;
		}
		$wizard_url = admin_url( 'admin.php?page=shop-explorer-setup' );
		$nonce      = wp_create_nonce( 'shopex_dismiss_notice' );
		?>
		<div class="notice notice-info is-dismissible shopex-personalise-notice">
			<p>
				<strong><?php esc_html_e( 'Shop Explorer has new appearance, dark mode and module controls!', 'shop-explorer' ); ?></strong>
				<a href="<?php echo esc_url( $wizard_url ); ?>" class="button button-primary" style="margin-left:10px;">
					<?php esc_html_e( 'Personalise Shop Explorer', 'shop-explorer' ); ?>
				</a>
			</p>
		</div>
		<script>
		jQuery(document).on('click', '.shopex-personalise-notice .notice-dismiss', function() {
			jQuery.post(ajaxurl, { action: 'shopex_dismiss_personalise_notice', _wpnonce: '<?php echo esc_js( $nonce ); ?>' });
		});
		</script>
		<?php
	}

	/**
	 * AJAX handler to dismiss the upgrade notice.
	 *
	 * @return void
	 */
	public static function ajax_dismiss_notice() {
		check_ajax_referer( 'shopex_dismiss_notice' );
		if ( current_user_can( 'manage_options' ) ) {
			update_option( 'shopex_personalise_notice_dismissed', 1 );
		}
		wp_send_json_success();
	}

	/**
	 * Pages available to pick as the frontend dashboard page.
	 *
	 * @return array
	 */
	public static function get_available_pages(): array {
		$pages = get_pages( [ 'post_status' => [ 'publish', 'draft', 'private' ], 'number' => 50 ] );
		$out   = [];
		foreach ( $pages as $p ) {
			$out[] = [
				'id'    => (int) $p->ID,
				'title' => $p->post_title,
				'url'   => get_permalink( $p->ID ),
			];
		}
		return $out;
	}

	/**
	 * Invitable Shop Explorer staff roles.
	 *
	 * @return array
	 */
	public static function get_invitable_roles(): array {
		return [
			[ 'id' => 'se_fulfillment_staff', 'label' => __( 'SE: Fulfillment Staff', 'shop-explorer' ) ],
			[ 'id' => 'se_product_manager',   'label' => __( 'SE: Product Manager', 'shop-explorer' ) ],
			[ 'id' => 'se_accountant',        'label' => __( 'SE: Accountant', 'shop-explorer' ) ],
			[ 'id' => 'se_store_manager',     'label' => __( 'SE: Store Manager', 'shop-explorer' ) ],
		];
	}

	/**
	 * Handle POST /shop-explorer/v1/setup/step.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public static function handle_save_step( $request ) {
		$step = (int) $request->get_param( 'step' );
		$data = $request->get_param( 'data' );
		if ( ! is_array( $data ) ) {
			$data = [];
		}

		// Skip all shortcut.
		if ( ! empty( $data['skip_all'] ) ) {
			$setup = SHOPEX_SettingsRegistry::save_setup( [
				'status' => 'skipped',
				'step'   => max( 1, $step ),
			] );
			return new \WP_REST_Response( [ 'success' => true, 'setup' => $setup ], 200 );
		}

		$result = [ 'step' => $step ];

		switch ( $step ) {
			case 2: // Your dashboard (create or select page + per_page defaults).
				$page_id = isset( $data['dashboard_page_id'] ) ? absint( $data['dashboard_page_id'] ) : 0;
				if ( ! empty( $data['create_page'] ) || ! $page_id ) {
					$page_id = self::ensure_dashboard_page();
				}
				if ( $page_id ) {
					update_option( 'shop_explorer_dashboard_page_id', $page_id );
					$data['dashboard_page_id'] = $page_id;
				}
				$general            = SHOPEX_SettingsRegistry::save_general( $data );
				$result['general']  = $general;
				$result['page_url'] = $page_id ? get_permalink( $page_id ) : home_url( '/shop-explorer-dashboard/' );
				break;

			case 3: // Branding.
			case 4: // Appearance.
				$result['appearance'] = SHOPEX_SettingsRegistry::save_appearance( $data );
				break;

			case 5: // Modules.
				if ( isset( $data['modules'] ) && is_array( $data['modules'] ) ) {
					SHOPEX_ModuleRegistry::save_enabled_map( $data['modules'] );
				}
				$result['modules'] = SHOPEX_ModuleRegistry::get_localized_modules();
				break;

			case 6: // Team invites (optional, 1-3 staff).
				$invited = [];
				$errors  = [];
				$members = isset( $data['invites'] ) && is_array( $data['invites'] ) ? array_slice( $data['invites'], 0, 3 ) : [];
				foreach ( $members as $member ) {
					$email = isset( $member['email'] ) ? sanitize_email( $member['email'] ) : '';
					$name  = isset( $member['name'] ) ? sanitize_text_field( $member['name'] ) : '';
					$role  = isset( $member['role'] ) ? sanitize_key( $member['role'] ) : 'se_fulfillment_staff';
					if ( ! is_email( $email ) ) {
						continue;
					}
					if ( email_exists( $email ) ) {
						$errors[] = sprintf( __( '%s already has an account.', 'shop-explorer' ), $email );
						continue;
					}
					$username = sanitize_user( current( explode( '@', $email ) ), true );
					if ( username_exists( $username ) ) {
						$username .= '_' . wp_rand( 100, 999 );
					}
					$allowed_roles = array_column( self::get_invitable_roles(), 'id' );
					if ( ! in_array( $role, $allowed_roles, true ) ) {
						$role = 'se_fulfillment_staff';
					}
					$user_id = wp_insert_user( [
						'user_login'   => $username,
						'user_email'   => $email,
						'display_name' => $name ?: $username,
						'user_pass'    => wp_generate_password( 20, true, true ),
						'role'         => $role,
					] );
					if ( is_wp_error( $user_id ) ) {
						$errors[] = $user_id->get_error_message();
					} else {
						if ( function_exists( 'wp_new_user_notification' ) ) {
							wp_new_user_notification( $user_id, null, 'user' );
						}
						$invited[] = $email;
					}
				}
				$result['invited'] = $invited;
				$result['errors']  = $errors;
				break;

			case 7: // Complete!
				$result['setup'] = SHOPEX_SettingsRegistry::save_setup( [
					'status'       => 'done',
					'step'         => 7,
					'completed_at' => current_time( 'mysql' ),
				] );
				return new \WP_REST_Response( array_merge( [ 'success' => true ], $result ), 200 );
		}

		$result['setup'] = SHOPEX_SettingsRegistry::save_setup( [
			'step' => min( 7, max( 1, $step + 1 ) ),
		] );

		return new \WP_REST_Response( array_merge( [ 'success' => true ], $result ), 200 );
	}

	/**
	 * Ensure the frontend dashboard page exists and is published.
	 *
	 * @return int Page ID.
	 */
	public static function ensure_dashboard_page(): int {
		$existing_id = (int) get_option( 'shop_explorer_dashboard_page_id', 0 );
		if ( $existing_id && get_post( $existing_id ) ) {
			if ( 'publish' !== get_post_status( $existing_id ) ) {
				wp_update_post( [ 'ID' => $existing_id, 'post_status' => 'publish' ] );
			}
			update_post_meta( $existing_id, '_wp_page_template', 'templates/shop-explorer-dashboard.php' );
			return $existing_id;
		}

		$by_slug = get_page_by_path( 'shop-explorer-dashboard' );
		if ( $by_slug ) {
			if ( 'publish' !== $by_slug->post_status ) {
				wp_update_post( [ 'ID' => $by_slug->ID, 'post_status' => 'publish' ] );
			}
			update_post_meta( $by_slug->ID, '_wp_page_template', 'templates/shop-explorer-dashboard.php' );
			update_option( 'shop_explorer_dashboard_page_id', $by_slug->ID );
			return (int) $by_slug->ID;
		}

		$new_id = wp_insert_post( [
			'post_title'   => __( 'Shop Explorer Dashboard', 'shop-explorer' ),
			'post_name'    => 'shop-explorer-dashboard',
			'post_status'  => 'publish',
			'post_type'    => 'page',
			'post_content' => '',
			'meta_input'   => [
				'_wp_page_template' => 'templates/shop-explorer-dashboard.php',
			],
		] );

		if ( ! is_wp_error( $new_id ) && $new_id ) {
			update_option( 'shop_explorer_dashboard_page_id', (int) $new_id );
			return (int) $new_id;
		}

		return 0;
	}

	/**
	 * Build real-state checklist & next-best-actions for Get Started page (S5.3).
	 *
	 * @return array
	 */
	public static function get_started_status(): array {
		$general    = SHOPEX_SettingsRegistry::get_general();
		$appearance = SHOPEX_SettingsRegistry::get_resolved_appearance();
		$setup      = SHOPEX_SettingsRegistry::get_setup();

		$page_id        = (int) ( $general['dashboard_page_id'] ?: get_option( 'shop_explorer_dashboard_page_id', 0 ) );
		$page_obj       = $page_id ? get_post( $page_id ) : get_page_by_path( 'shop-explorer-dashboard' );
		$page_published = $page_obj && 'publish' === $page_obj->post_status;
		$frontend_url   = $page_obj ? get_permalink( $page_obj->ID ) : home_url( '/shop-explorer-dashboard/' );

		$permalinks_on = '' !== (string) get_option( 'permalink_structure', '' );
		$logo_set      = ! empty( $appearance['logo_light_id'] ) || ! empty( $appearance['logo_dark_id'] );

		$staff_users = get_users( [
			'role__in' => [ 'se_fulfillment_staff', 'se_product_manager', 'se_accountant', 'se_store_manager', 'se_store_owner' ],
			'number'   => 1,
			'fields'   => 'ID',
		] );
		$has_staff   = ! empty( $staff_users );

		$checklist = [
			[
				'id'     => 'woocommerce',
				'label'  => __( 'WooCommerce active', 'shop-explorer' ),
				'desc'   => __( 'Orders, products and customers come straight from WooCommerce.', 'shop-explorer' ),
				'done'   => class_exists( 'WooCommerce' ),
				'action' => null,
			],
			[
				'id'          => 'dashboard_page',
				'label'       => __( 'Frontend dashboard page published', 'shop-explorer' ),
				'desc'        => __( 'Your team signs in here from any computer, tablet or phone.', 'shop-explorer' ),
				'done'        => $page_published,
				'action'      => 'publish_dashboard_page',
				'actionLabel' => __( 'Publish page', 'shop-explorer' ),
			],
			[
				'id'          => 'permalinks',
				'label'       => __( 'Pretty permalinks enabled', 'shop-explorer' ),
				'desc'        => __( 'Every dashboard screen gets its own address you can bookmark.', 'shop-explorer' ),
				'done'        => $permalinks_on,
				'href'        => admin_url( 'options-permalink.php' ),
				'actionLabel' => __( 'Permalink settings', 'shop-explorer' ),
			],
			[
				'id'          => 'logo',
				'label'       => __( 'Store brand logo set', 'shop-explorer' ),
				'desc'        => __( 'Show your own logo in the sidebar, in light and dark mode.', 'shop-explorer' ),
				'done'        => $logo_set,
				'route'       => '/settings?tab=appearance',
				'actionLabel' => __( 'Set logo', 'shop-explorer' ),
			],
			[
				'id'          => 'staff',
				'label'       => __( 'At least one staff member added', 'shop-explorer' ),
				'desc'        => __( 'Give staff their own login that only shows what their role needs.', 'shop-explorer' ),
				'done'        => $has_staff,
				'route'       => '/settings?tab=roles',
				'actionLabel' => __( 'Invite staff', 'shop-explorer' ),
			],
		];

		if ( SHOPEX_ModuleRegistry::is_enabled( 'ai_assistant' ) ) {
			if ( ! class_exists( '\SHOPEXPLORER\Api\SHOPEX_AIController' ) ) {
				require_once SHOPEX_PATH . 'inc/Api/AIController.php';
			}
			$ai_key = \SHOPEXPLORER\Api\SHOPEX_AIController::has_any_key();
			$checklist[] = [
				'id'          => 'ai_key',
				'label'       => __( 'AI API key configured', 'shop-explorer' ),
				'desc'        => __( 'Ask questions about your sales and write product copy faster.', 'shop-explorer' ),
				'done'        => ! empty( $ai_key ),
				'route'       => '/settings?tab=ai',
				'actionLabel' => __( 'Add AI key', 'shop-explorer' ),
			];
		}

		if ( SHOPEX_ModuleRegistry::is_enabled( 'abandoned_carts' ) ) {
			$woo_settings = get_option( 'wpnts_schedules_interval_woocommerce_settings', [] );
			if ( is_string( $woo_settings ) ) {
				$woo_settings = json_decode( $woo_settings, true ) ?: [];
			}
			$tracking_on = ! empty( $woo_settings['cart_interactions_tracking'] ) || ! empty( $woo_settings['incomplete_orders_tracking'] );
			$checklist[] = [
				'id'          => 'cart_tracking',
				'label'       => __( 'Cart & abandonment tracking enabled', 'shop-explorer' ),
				'desc'        => __( 'See carts left at checkout and win those sales back.', 'shop-explorer' ),
				'done'        => $tracking_on,
				'route'       => '/settings?tab=woocommerce',
				'actionLabel' => __( 'Enable tracking', 'shop-explorer' ),
			];
		}

		// Live store snapshot from cached stats / AllTimeTotals (instant!).
		$stats       = SHOPEX_DashboardBootstrap::get_stats( 'today' );
		$today_ext   = SHOPEX_DashboardBootstrap::get_cached_only( 'today' );
		$processing  = (int) ( $stats['orders']['processing'] ?? 0 );
		$low_stock   = (int) ( $stats['products']['low_stock'] ?? 0 );

		$next_actions = [];
		if ( $processing > 0 ) {
			$next_actions[] = [
				'title' => sprintf( __( '%d orders in processing', 'shop-explorer' ), $processing ),
				'desc'  => __( 'Review and fulfill orders waiting for shipment.', 'shop-explorer' ),
				'route' => '/orders',
				'cta'   => __( 'Open orders', 'shop-explorer' ),
			];
		}
		if ( $low_stock > 0 ) {
			$next_actions[] = [
				'title' => sprintf( __( '%d low-stock products', 'shop-explorer' ), $low_stock ),
				'desc'  => __( 'Check stock levels before popular items sell out.', 'shop-explorer' ),
				'route' => '/products',
				'cta'   => __( 'View inventory', 'shop-explorer' ),
			];
		}
		$next_actions[] = [
			'title' => __( 'Customize theme & branding', 'shop-explorer' ),
			'desc'  => __( 'Switch between Light, 4 Dark themes, 10 colors and 5 layouts.', 'shop-explorer' ),
			'route' => '/settings?tab=appearance',
			'cta'   => __( 'Open appearance', 'shop-explorer' ),
		];

		$last_orders = function_exists( 'wc_get_orders' ) ? wc_get_orders( [
			'limit'   => 1,
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => 'shop_order',
			'return'  => 'objects',
		] ) : [];
		$last_order_date = ( ! empty( $last_orders ) && $last_orders[0]->get_date_created() )
			? $last_orders[0]->get_date_created()->date( 'c' )
			: null;

		/**
		 * YouTube video ID for the "Quick tour" on Get Started. Empty hides the video card.
		 *
		 * @param string $video_id YouTube video ID.
		 */
		$intro_video_id = (string) apply_filters( 'shopex_intro_video_id', '' );

		return [
			'success'      => true,
			'setup'        => $setup,
			'introVideoId' => sanitize_text_field( $intro_video_id ),
			'frontendUrl'  => $frontend_url,
			'checklist'    => $checklist,
			'nextActions'  => array_slice( $next_actions, 0, 3 ),
			'snapshot'     => [
				'orders_today' => (int) ( $today_ext['extended']['total_orders'] ?? 0 ),
				'revenue_today' => (float) ( $today_ext['extended']['total_revenue'] ?? 0 ),
				'pending'      => (int) ( $stats['orders']['pending'] ?? 0 ),
				'processing'   => $processing,
				'low_stock'    => $low_stock,
				'last_order'   => $last_order_date,
			],
			'version'      => SHOPEX_VERSION,
		];
	}
}
