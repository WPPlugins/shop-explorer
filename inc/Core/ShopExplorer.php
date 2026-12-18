<?php
/**
 * Main Shop Explorer Plugin Class
 *
 * @package ShopExplorer\Core
 * @since 1.0.0
 */

namespace SHOPEXPLORER\Core;

use SHOPEXPLORER\Inc\SHOPEX_AdminDashboard;
use SHOPEXPLORER\Inc\SHOPEX_Enqueue;
use SHOPEXPLORER\Api\SHOPEX_RestApiController;
use SHOPEXPLORER\Core\SHOPEX_ConfigurationManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Main Shop Explorer class
 *
 * @since 1.0.0
 */
class SHOPEX_ShopExplorer {

	/**
	 * Plugin instance
	 *
	 * @var SHOPEX_ShopExplorer
	 */
	private static $instance = null;

	/**
	 * Configuration manager instance
	 *
	 * @var SHOPEX_ConfigurationManager
	 */
	private $config_manager;

	/**
	 * Logger instance
	 *
	 * @var SHOPEX_Logger
	 */
	private $logger;

	/**
	 * Loaded modules
	 *
	 * @var array
	 */
	private $modules = [];

	/**
	 * Get plugin instance
	 *
	 * @return SHOPEX_ShopExplorer
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		$this->init_hooks();
		$this->load_dependencies();
		$this->init_modules();
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function init_hooks() {
		add_action( 'admin_init', [ $this, 'check_requirements' ] );
		add_action( 'rest_api_init', [ $this, 'init_rest_api' ] );
	}

	/**
	 * Load plugin dependencies
	 */
	private function load_dependencies() {
		// Load configuration manager
		require_once SHOPEX_PATH . 'inc/Core/ConfigurationManager.php';
		$this->config_manager = new SHOPEX_ConfigurationManager();

		// Load other core classes as needed
		$this->load_core_classes();

		// Set up log cleanup hook
		add_action( 'shopex_log_cleanup', [ $this->logger, 'cleanup_old_logs' ] );
	}

	/**
	 * Load core classes
	 */
	private function load_core_classes() {
		$core_classes = [
			'inc/Core/DataVersion.php',
			'inc/Core/Cache.php',
			'inc/Core/AllTimeTotals.php',
			'inc/Core/DashboardBootstrap.php',
			'inc/Core/ModuleRegistry.php',
			'inc/Core/SettingsRegistry.php',
			'inc/Core/ThemeHeadScript.php',
			'inc/Core/SetupWizard.php',
			'inc/AdminDashboard.php',
			'inc/Enqueue.php',
			'inc/Exceptions/ShopExplorerException.php',
			'inc/Exceptions/ConfigurationException.php',
			'inc/Exceptions/SyncException.php',
			'inc/Api/RestApiController.php',
			'inc/Api/OrderNotifier.php',
			'inc/Admin/SettingsManager.php',
		];

		// Load module classes
		$module_classes = [
			'inc/Modules/OrderManager.php',
			'inc/Modules/ProductManager.php',
			'inc/Modules/OrderSyncManager.php',
			'inc/Modules/ProductSyncManager.php',
			'inc/Modules/ExpensesManager.php',
			'inc/Database/DatabaseManager.php',
			'inc/Models/OrderDataModel.php',
			'inc/Models/ProductDataModel.php',
			'inc/Models/SyncDataModel.php',
			'inc/Shipping/SHOPEX_CarrierRegistry.php',
			'inc/Shipping/SHOPEX_Shipment.php',
			'inc/Shipping/SHOPEX_TrackingOrderCard.php',
			'inc/Shipping/SHOPEX_TrackingBulkAction.php',
			'inc/Shipping/SHOPEX_CustomerTracking.php',
			'inc/Shipping/SHOPEX_TrackingListColumn.php',
			'inc/Printing/SHOPEX_DocumentRenderer.php',
			'inc/Printing/SHOPEX_PrintController.php',
			'inc/Printing/SHOPEX_PrintBulkAction.php',
			'inc/Analytics/SHOPEX_CustomerMetricsTable.php',
			'inc/Analytics/SHOPEX_MetricsEngine.php',
			'inc/Analytics/SHOPEX_MetricsScheduler.php',
			'inc/Analytics/SHOPEX_AnalyticsController.php',
			'inc/Api/CouponsController.php',
		];

		$core_classes = array_merge( $core_classes, $module_classes );

		foreach ( $core_classes as $class_file ) {
			$file_path = SHOPEX_PATH . $class_file;
			if ( file_exists( $file_path ) ) {
				require_once $file_path;
			}
		}
	}

	/**
	 * Initialize plugin modules
	 */
	private function init_modules() {
		// Initialize versioned cache & running all-time totals hooks.
		if ( class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_DataVersion' ) ) {
			SHOPEX_DataVersion::init();
		}
		if ( class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_AllTimeTotals' ) ) {
			SHOPEX_AllTimeTotals::init();
		}

		// Initialize no-flash theme head script on admin Shop Explorer pages (A3.4).
		if ( class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ThemeHeadScript' ) ) {
			SHOPEX_ThemeHeadScript::init();
		}

		// Initialize Setup Wizard (S5.1).
		if ( is_admin() && class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_SetupWizard' ) ) {
			SHOPEX_SetupWizard::init();
		}

		// Initialize admin dashboard
		if ( is_admin() ) {
			$this->modules['admin_dashboard'] = new SHOPEX_AdminDashboard();
		}

		// MCP server (off by default; only admin routes and the disabled endpoint load while off).
		if ( class_exists( '\\SHOPEXPLORER\\MCP\\MCP' ) ) {
			$this->modules['mcp'] = new \SHOPEXPLORER\MCP\MCP();
		}

		// Initialize asset enqueuing
		$enqueue = new SHOPEX_Enqueue();
		$enqueue->register();
		$this->modules['enqueue'] = $enqueue;

		// Initialize AJAX handlers
		if ( class_exists( 'SHOPEXPLORER\\Inc\\Ajax\\SHOPEX_Ajax' ) ) {
			require_once SHOPEX_PATH . 'inc/Ajax/Ajax.php';
			$this->modules['ajax'] = new \SHOPEXPLORER\Inc\Ajax\SHOPEX_Ajax();
		}

		// Initialize frontend dashboard
		if ( ! class_exists( 'ShopExplorer\\FrontendDashboard' ) ) {
			require_once SHOPEX_PATH . 'inc/FrontendDashboard.php';
		}
		$this->modules['frontend_dashboard'] = new \ShopExplorer\FrontendDashboard( SHOPEX_FILE );

		// Initialize custom fields display
		if ( ! class_exists( 'SHOPEXPLORER\\SHOPEX_CustomFieldsDisplay' ) ) {
			require_once SHOPEX_PATH . 'inc/CustomFieldsDisplay.php';
		}
		$this->modules['custom_fields'] = new \SHOPEXPLORER\SHOPEX_CustomFieldsDisplay();

		// Register product_brand taxonomy
		add_action( 'init', [ $this, 'register_product_brand_taxonomy' ], 0 );

		// Initialize Ajax handlers
		if ( ! class_exists( 'ShopExplorer\\Ajax\\SHOPEX_AjaxHandler' ) ) {
			require_once SHOPEX_PATH . 'inc/Ajax/AjaxHandler.php';
		}
		$this->modules['ajax_handler'] = new \ShopExplorer\Ajax\SHOPEX_AjaxHandler();

		// Initialize Cart Abandonment Tracker (module-gated)
		if ( ! class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ModuleRegistry' ) || SHOPEX_ModuleRegistry::is_enabled( 'abandoned_carts' ) ) {
			if ( ! class_exists( 'SHOPEXPLORER\\Ajax\\SHOPEX_CartAbandonmentTracker' ) ) {
				require_once SHOPEX_PATH . 'inc/Ajax/CartAbandonmentTracker.php';
			}
			$this->modules['cart_abandonment_tracker'] = new \SHOPEXPLORER\Ajax\SHOPEX_CartAbandonmentTracker();
		}

		// Load additional modules based on configuration
		$this->load_conditional_modules();

		// Initialize Shop Manager Role (always load RoleManager class for cap checks; init hooks if employees enabled)
		if ( ! class_exists( 'SHOPEXPLORER\\Modules\\SHOPEX_RoleManager' ) ) {
			require_once SHOPEX_PATH . 'inc/Modules/RoleManager.php';
		}
		$this->modules['role_manager'] = new \SHOPEXPLORER\Modules\SHOPEX_RoleManager();

		// Initialize Customer Tagger (module-gated)
		if ( ! class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ModuleRegistry' ) || SHOPEX_ModuleRegistry::is_enabled( 'customer_tagging' ) ) {
			if ( ! class_exists( 'SHOPEXPLORER\\Modules\\SHOPEX_CustomerTagger' ) ) {
				require_once SHOPEX_PATH . 'inc/Modules/CustomerTagger.php';
			}
			\SHOPEXPLORER\Modules\SHOPEX_CustomerTagger::init();
		}

		// Initialize Invoice Generator (module-gated)
		if ( ! class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ModuleRegistry' ) || SHOPEX_ModuleRegistry::is_enabled( 'invoices' ) ) {
			if ( ! class_exists( 'SHOPEXPLORER\\Modules\\SHOPEX_InvoiceGenerator' ) ) {
				require_once SHOPEX_PATH . 'inc/Modules/InvoiceGenerator.php';
			}
			$this->modules['invoice_generator'] = new \SHOPEXPLORER\Modules\SHOPEX_InvoiceGenerator();
		}

		// Initialize Shipping & Tracking (module-gated)
		if ( ( ! class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ModuleRegistry' ) || SHOPEX_ModuleRegistry::is_enabled( 'shipping' ) ) && class_exists( 'SHOPEX\\Shipping\\SHOPEX_TrackingOrderCard' ) ) {
			\SHOPEX\Shipping\SHOPEX_TrackingOrderCard::init();
			\SHOPEX\Shipping\SHOPEX_TrackingBulkAction::init();
			\SHOPEX\Shipping\SHOPEX_CustomerTracking::init();
			\SHOPEX\Shipping\SHOPEX_TrackingListColumn::init();
		}

		// Initialize Order Printing (module-gated)
		if ( ( ! class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ModuleRegistry' ) || SHOPEX_ModuleRegistry::is_enabled( 'order_printing' ) ) && class_exists( 'SHOPEX\\Printing\\SHOPEX_PrintController' ) ) {
			\SHOPEX\Printing\SHOPEX_PrintController::init();
			\SHOPEX\Printing\SHOPEX_PrintBulkAction::init();
		}

		// Initialize Customer Analytics Scheduler (module-gated)
		if ( ( ! class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ModuleRegistry' ) || SHOPEX_ModuleRegistry::is_enabled( 'analytics' ) ) && class_exists( 'SHOPEX\\Analytics\\SHOPEX_MetricsScheduler' ) ) {
			\SHOPEX\Analytics\SHOPEX_MetricsScheduler::init();
		}

		// Ensure all DB tables exist (handles upgrades for existing installs)
		$this->maybe_upgrade_database();
	}

	/**
	 * Create any missing database tables for existing installs
	 */
	private function maybe_upgrade_database() {
		// Auto-create customer metrics table if missing
		global $wpdb;
		$table_name = $wpdb->prefix . 'shopex_customer_metrics';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
			if ( class_exists( 'SHOPEX\\Analytics\\SHOPEX_CustomerMetricsTable' ) ) {
				\SHOPEX\Analytics\SHOPEX_CustomerMetricsTable::create();
			}
		}

		$installed_ver = get_option( 'shopex_db_version', '0' );
		if ( version_compare( $installed_ver, SHOPEX_VERSION, '<' ) ) {
			if ( ! class_exists( 'SHOPEXPLORER\\Database\\WooAnalyticsTables' ) ) {
				require_once SHOPEX_PATH . 'inc/Database/WooAnalyticsTables.php';
			}
			$tables = new \SHOPEXPLORER\Database\WooAnalyticsTables();
			$tables->create_tables();

			if ( class_exists( 'SHOPEX\\Analytics\\SHOPEX_CustomerMetricsTable' ) ) {
				\SHOPEX\Analytics\SHOPEX_CustomerMetricsTable::create();
			}

			if ( class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_DashboardBootstrap' ) ) {
				SHOPEX_DashboardBootstrap::refresh_table_checks();
			}

			// Upgrade migrations (F2.1, S5.1, A3.3, Phase 7).
			if ( class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ModuleRegistry' ) ) {
				SHOPEX_ModuleRegistry::migrate_from_frontend_settings();
			}
			if ( '0' !== $installed_ver && false === get_option( 'shopex_setup', false ) && class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_SettingsRegistry' ) ) {
				// Existing sites upgrading skip the first-run wizard.
				SHOPEX_SettingsRegistry::save_setup( [ 'status' => 'done', 'step' => 7 ] );
			}
			if ( false === get_option( 'shopex_appearance', false ) && class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_SettingsRegistry' ) ) {
				update_option( 'shopex_appearance', SHOPEX_SettingsRegistry::default_appearance(), true );
			}

			update_option( 'shopex_db_version', SHOPEX_VERSION );
		}
	}

	/**
	 * Load modules based on configuration
	 */
	private function load_conditional_modules() {
		// Load order management module if enabled
		if ( $this->is_database_mode_enabled() ) {
			$this->load_management_modules();
		}
	}

	/**
	 * Load management modules (orders, products)
	 */
	private function load_management_modules() {
		// This will be implemented in later tasks
		// For now, just set a flag that modules are ready to be loaded
		$this->modules['management_ready'] = true;
	}

	/**
	 * Load multivendor module
	 */
	private function load_multivendor_module() {
		// This will be implemented in later tasks
		$this->modules['multivendor_ready'] = true;
	}

	/**
	 * Initialize REST API
	 */
	public function init_rest_api() {
		$api_controller = new SHOPEX_RestApiController();
		$api_controller->register_routes();
		$this->modules['rest_api'] = $api_controller;

		if ( class_exists( '\ShopExplorer\Api\OrderNotifier' ) ) {
			$order_notifier = new \ShopExplorer\Api\OrderNotifier();
			$order_notifier->register_routes();
			$this->modules['order_notifier'] = $order_notifier;
		}

		if ( ( ! class_exists( 'SHOPEXPLORER\\Core\\SHOPEX_ModuleRegistry' ) || SHOPEX_ModuleRegistry::is_enabled( 'expenses' ) ) && class_exists( '\ShopExplorer\Modules\ExpensesManager' ) ) {
			$expenses_manager = new \ShopExplorer\Modules\ExpensesManager();
			$expenses_manager->register_routes();
			$this->modules['expenses_manager'] = $expenses_manager;
		}
	}

	/**
	 * Check plugin requirements
	 */
	public function check_requirements() {
		// Check WooCommerce version
		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, SHOPEX_MIN_WC_VERSION, '<' ) ) {
			add_action( 'admin_notices', function () {
				echo '<div class="notice notice-error"><p>';
				printf(
					/* translators: %s: is the product id */
					esc_html__( 'Shop Explorer requires WooCommerce version %1$s or higher. You are running version %2$s.', 'shop-explorer' ),
					esc_html( SHOPEX_MIN_WC_VERSION ),
					esc_html( WC_VERSION )
				);
				echo '</p></div>';
			});
		}
	}

	/**
	 * Register product_brand taxonomy
	 */
	public function register_product_brand_taxonomy() {
		register_taxonomy(
			'product_brand',
			'product',
			array(
				'label' => __( 'Brands', 'shop-explorer' ),
				'labels' => array(
					'name' => __( 'Brands', 'shop-explorer' ),
					'singular_name' => __( 'Brand', 'shop-explorer' ),
					'menu_name' => __( 'Brands', 'shop-explorer' ),
					'all_items' => __( 'All Brands', 'shop-explorer' ),
					'edit_item' => __( 'Edit Brand', 'shop-explorer' ),
					'view_item' => __( 'View Brand', 'shop-explorer' ),
					'update_item' => __( 'Update Brand', 'shop-explorer' ),
					'add_new_item' => __( 'Add New Brand', 'shop-explorer' ),
					'new_item_name' => __( 'New Brand Name', 'shop-explorer' ),
					'search_items' => __( 'Search Brands', 'shop-explorer' ),
					'popular_items' => __( 'Popular Brands', 'shop-explorer' ),
					'separate_items_with_commas' => __( 'Separate brands with commas', 'shop-explorer' ),
					'add_or_remove_items' => __( 'Add or remove brands', 'shop-explorer' ),
					'choose_from_most_used' => __( 'Choose from most used brands', 'shop-explorer' ),
					'not_found' => __( 'No brands found', 'shop-explorer' ),
				),
				'public' => true,
				'hierarchical' => false,
				'show_ui' => true,
				'show_in_menu' => false,
				'show_in_nav_menus' => true,
				'show_in_rest' => true,
				'show_tagcloud' => true,
				'show_in_quick_edit' => true,
				'show_admin_column' => true,
				'rewrite' => array(
					'slug' => 'brand',
					'with_front' => true,
					'hierarchical' => false,
				),
			)
		);
	}

	/**
	 * Check if database mode is enabled
	 *
	 * @return bool
	 */
	public function is_database_mode_enabled() {
		return $this->config_manager->is_database_mode_enabled();
	}



	/**
	 * Get configuration manager
	 *
	 * @return SHOPEX_ConfigurationManager
	 */
	public function get_config_manager() {
		return $this->config_manager;
	}

	/**
	 * Get loaded modules
	 *
	 * @return array
	 */
	public function get_modules() {
		return $this->modules;
	}


	/**
	 * Prevent cloning
	 */
	private function __clone() {}

	/**
	 * Prevent unserialization
	 */
	public function __wakeup() {
		return false;
	}
}
