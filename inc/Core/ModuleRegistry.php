<?php
/**
 * Module Registry
 *
 * Single source of truth for Shop Explorer modules (both Free & Pro),
 * enabled states (`shopex_modules_enabled`), capability/route metadata,
 * and migration from legacy `shop_explorer_frontend_settings`.
 *
 * @package SHOPEXPLORER\Core
 * @since 1.10.0
 */

namespace SHOPEXPLORER\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SHOPEX_ModuleRegistry
 */
class SHOPEX_ModuleRegistry {

	/**
	 * Option holding module enabled map (id => bool).
	 */
	const OPTION_ENABLED = 'shopex_modules_enabled';

	/**
	 * Static default enabled states (no translations, safe before `init`).
	 */
	const DEFAULT_STATES = [
		'orders'           => true,
		'order_printing'   => true,
		'invoices'         => true,
		'shipping'         => true,
		'abandoned_carts'  => true,
		'coupons'          => true,
		'gift_cards'       => true,
		'store_credit'     => true,
		'points'           => true,
		'products'         => true,
		'reviews'          => true,
		'customers'        => true,
		'customer_tagging' => true,
		'employees'        => true,
		'expenses'         => true,
		'analytics'        => true,
		'sales_analytics'  => true,
		'custom_reports'   => true,
		'notifications'    => true,
		'ai_assistant'     => true,
	];

	/**
	 * Return all registered modules (filterable via `shopex_modules`).
	 * Call at `init` or later so translated strings load cleanly.
	 *
	 * @return array<int, array>
	 */
	public static function get_definitions(): array {
		$modules = [
			[
				'id'              => 'orders',
				'label'           => __( 'Orders', 'shop-explorer' ),
				'description'     => __( 'Order list, status actions, quick editing and bulk order management.', 'shop-explorer' ),
				'icon'            => 'cart',
				'group'           => 'orders',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_view_orders' ],
				'routes'          => [ '/orders', '/orders/view/:id', '/orders/add', '/orders/edit/:id', '/orders/bulk-edit' ],
				'menu'            => [ 'label' => __( 'Orders', 'shop-explorer' ), 'path' => '/orders', 'icon' => 'cart' ],
				'configure_route' => '/settings?tab=orders',
			],
			[
				'id'              => 'order_printing',
				'label'           => __( 'Order Printing', 'shop-explorer' ),
				'description'     => __( 'Print order slips and packing sheets individually or in bulk.', 'shop-explorer' ),
				'icon'            => 'printer',
				'group'           => 'orders',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [ 'orders' ],
				'caps'            => [ 'se_print_documents' ],
				'routes'          => [ '/printing' ],
				'menu'            => [ 'label' => __( 'Printing', 'shop-explorer' ), 'path' => '/printing', 'icon' => 'printer' ],
				'configure_route' => '/printing',
			],
			[
				'id'              => 'invoices',
				'label'           => __( 'Invoices', 'shop-explorer' ),
				'description'     => __( 'Automatic PDF/HTML invoices with customizable templates (Pro templates available).', 'shop-explorer' ),
				'icon'            => 'receipt',
				'group'           => 'orders',
				'pro'             => false,
				'pro_parts'       => true,
				'default_on'      => true,
				'requires'        => [ 'orders' ],
				'caps'            => [ 'se_print_documents' ],
				'routes'          => [ '/invoices' ],
				'menu'            => [ 'label' => __( 'Invoices', 'shop-explorer' ), 'path' => '/invoices', 'icon' => 'receipt' ],
				'configure_route' => '/invoices',
			],
			[
				'id'              => 'shipping',
				'label'           => __( 'Shipping & Tracking', 'shop-explorer' ),
				'description'     => __( 'Carrier tracking numbers, bulk shipment updates and customer tracking page.', 'shop-explorer' ),
				'icon'            => 'truck',
				'group'           => 'orders',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [ 'orders' ],
				'caps'            => [ 'se_shipping_tracking' ],
				'routes'          => [ '/shipping', '/track' ],
				'menu'            => [ 'label' => __( 'Shipping', 'shop-explorer' ), 'path' => '/shipping', 'icon' => 'truck' ],
				'configure_route' => '/shipping',
			],
			[
				'id'              => 'abandoned_carts',
				'label'           => __( 'Abandoned Carts', 'shop-explorer' ),
				'description'     => __( 'Track live checkout sessions, cart interactions and incomplete orders.', 'shop-explorer' ),
				'icon'            => 'clock',
				'group'           => 'insights',
				'pro'             => true,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_view_analytics' ],
				'routes'          => [ '/woo-analytics' ],
				'menu'            => null,
				'configure_route' => '/settings?tab=woocommerce',
			],
			[
				'id'              => 'coupons',
				'label'           => __( 'Coupons', 'shop-explorer' ),
				'description'     => __( 'Create, bulk-generate and analyze WooCommerce discount coupons.', 'shop-explorer' ),
				'icon'            => 'tag',
				'group'           => 'marketing',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_manage_coupons' ],
				'routes'          => [ '/coupons' ],
				'menu'            => [ 'label' => __( 'Coupons', 'shop-explorer' ), 'path' => '/coupons', 'icon' => 'tag' ],
				'configure_route' => '/coupons',
			],
			[
				'id'              => 'gift_cards',
				'label'           => __( 'Gift Cards', 'shop-explorer' ),
				'description'     => __( 'Sell, issue and redeem digital gift cards with balance logs and scheduled delivery.', 'shop-explorer' ),
				'icon'            => 'gift',
				'group'           => 'marketing',
				'pro'             => true,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_gift_cards_access' ],
				'routes'          => [ '/gift-cards' ],
				'menu'            => [ 'label' => __( 'Gift Cards', 'shop-explorer' ), 'path' => '/gift-cards', 'icon' => 'gift' ],
				'configure_route' => '/settings?tab=gift-cards',
			],
			[
				'id'              => 'store_credit',
				'label'           => __( 'Store Credit', 'shop-explorer' ),
				'description'     => __( 'Customer store credit wallets, refund-to-credit and checkout credit redemption.', 'shop-explorer' ),
				'icon'            => 'wallet',
				'group'           => 'marketing',
				'pro'             => true,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_store_credit_access' ],
				'routes'          => [ '/store-credit' ],
				'menu'            => [ 'label' => __( 'Store Credit', 'shop-explorer' ), 'path' => '/store-credit', 'icon' => 'wallet' ],
				'configure_route' => '/settings?tab=store-credit',
			],
			[
				'id'              => 'points',
				'label'           => __( 'Points & Rewards', 'shop-explorer' ),
				'description'     => __( 'Reward customers with points on orders, reviews and birthdays convertible to credit.', 'shop-explorer' ),
				'icon'            => 'star',
				'group'           => 'marketing',
				'pro'             => true,
				'default_on'      => true,
				'requires'        => [ 'store_credit' ],
				'caps'            => [ 'se_store_credit_access' ],
				'routes'          => [ '/points' ],
				'menu'            => [ 'label' => __( 'Points', 'shop-explorer' ), 'path' => '/points', 'icon' => 'star' ],
				'configure_route' => '/points',
			],
			[
				'id'              => 'products',
				'label'           => __( 'Products', 'shop-explorer' ),
				'description'     => __( 'Manage products, variations, categories, attributes, brands and bulk stock.', 'shop-explorer' ),
				'icon'            => 'box',
				'group'           => 'catalogue',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_view_products' ],
				'routes'          => [ '/products', '/products/add', '/products/edit/:id', '/products/bulk-edit', '/attributes/:attributeId/terms' ],
				'menu'            => [ 'label' => __( 'Products', 'shop-explorer' ), 'path' => '/products', 'icon' => 'box' ],
				'configure_route' => '/products',
			],
			[
				'id'              => 'reviews',
				'label'           => __( 'Reviews', 'shop-explorer' ),
				'description'     => __( 'Moderate, reply to and manage WooCommerce product reviews.', 'shop-explorer' ),
				'icon'            => 'star',
				'group'           => 'catalogue',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [ 'products' ],
				'caps'            => [ 'se_view_products' ],
				'routes'          => [ '/products?tab=reviews' ],
				'menu'            => null,
				'configure_route' => '/products?tab=reviews',
			],
			[
				'id'              => 'customers',
				'label'           => __( 'Customers', 'shop-explorer' ),
				'description'     => __( 'Customer directory, order history, profiles and account management.', 'shop-explorer' ),
				'icon'            => 'users',
				'group'           => 'customers',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_view_customers' ],
				'routes'          => [ '/customers', '/customers/add', '/customers/edit/:id', '/customers/view/:id' ],
				'menu'            => [ 'label' => __( 'Customers', 'shop-explorer' ), 'path' => '/customers', 'icon' => 'users' ],
				'configure_route' => '/customers',
			],
			[
				'id'              => 'customer_tagging',
				'label'           => __( 'Customer Tagging', 'shop-explorer' ),
				'description'     => __( 'Organize customers into segments like VIP or At Risk with custom tags.', 'shop-explorer' ),
				'icon'            => 'tag',
				'group'           => 'customers',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [ 'customers' ],
				'caps'            => [ 'se_view_customers' ],
				'routes'          => [],
				'menu'            => null,
				'configure_route' => '/customers',
			],
			[
				'id'              => 'employees',
				'label'           => __( 'Employees & Roles', 'shop-explorer' ),
				'description'     => __( 'Granular staff roles, capability matrix and login redirects.', 'shop-explorer' ),
				'icon'            => 'shield',
				'group'           => 'team',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_manage_settings' ],
				'routes'          => [ '/settings?tab=roles' ],
				'menu'            => null,
				'configure_route' => '/settings?tab=roles',
			],
			[
				'id'              => 'expenses',
				'label'           => __( 'Expenses', 'shop-explorer' ),
				'description'     => __( 'Track store expenses and include them in net profit calculations.', 'shop-explorer' ),
				'icon'            => 'receipt',
				'group'           => 'insights',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_view_analytics' ],
				'routes'          => [ '/expenses', '/expenses/add', '/expenses/edit/:id' ],
				'menu'            => [ 'label' => __( 'Expenses', 'shop-explorer' ), 'path' => '/expenses', 'icon' => 'receipt' ],
				'configure_route' => '/expenses',
			],
			[
				'id'              => 'analytics',
				'label'           => __( 'Analytics', 'shop-explorer' ),
				'description'     => __( 'Analytics hub: overview, product performance, carts, customer RFM, cohorts and LTV.', 'shop-explorer' ),
				'icon'            => 'chart',
				'group'           => 'insights',
				'pro'             => false,
				'pro_parts'       => true,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_view_analytics', 'se_view_customer_analytics' ],
				'routes'          => [ '/woo-analytics', '/customer-analytics' ],
				'menu'            => [ 'label' => __( 'Analytics', 'shop-explorer' ), 'path' => '/woo-analytics', 'icon' => 'chart' ],
				'configure_route' => '/woo-analytics',
			],
			[
				'id'              => 'sales_analytics',
				'label'           => __( 'Sales Intelligence', 'shop-explorer' ),
				'description'     => __( 'Forecasts, stock health, trends, ranked insights and AI answers about your sales.', 'shop-explorer' ),
				'icon'            => 'trendingUp',
				'group'           => 'insights',
				'pro'             => true,
				'default_on'      => true,
				'requires'        => [ 'analytics' ],
				'caps'            => [ 'se_view_analytics' ],
				'routes'          => [ '/woo-analytics?tab=forecast', '/woo-analytics?tab=stock', '/woo-analytics?tab=trends', '/woo-analytics?tab=insights' ],
				'menu'            => null,
				'configure_route' => '/woo-analytics?tab=insights',
			],
			[
				'id'              => 'custom_reports',
				'label'           => __( 'Custom Reports', 'shop-explorer' ),
				'description'     => __( 'Build, save and export your own sales reports.', 'shop-explorer' ),
				'icon'            => 'clipboard',
				'group'           => 'insights',
				'pro'             => true,
				'default_on'      => true,
				'requires'        => [ 'analytics' ],
				'caps'            => [ 'se_view_analytics' ],
				'routes'          => [ '/woo-analytics?tab=reports' ],
				'menu'            => null,
				'configure_route' => '/woo-analytics?tab=reports',
			],
			[
				'id'              => 'notifications',
				'label'           => __( 'Notifications', 'shop-explorer' ),
				'description'     => __( 'Live order toast alerts, sound notifications and Telegram/Slack hooks.', 'shop-explorer' ),
				'icon'            => 'bell',
				'group'           => 'team',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_manage_settings' ],
				'routes'          => [ '/settings?tab=notifications' ],
				'menu'            => null,
				'configure_route' => '/settings?tab=notifications',
			],
			[
				'id'              => 'ai_assistant',
				'label'           => __( 'AI Assistant', 'shop-explorer' ),
				'description'     => __( 'AI-powered product descriptions, order summaries and store assistant.', 'shop-explorer' ),
				'icon'            => 'sparkles',
				'group'           => 'team',
				'pro'             => false,
				'default_on'      => true,
				'requires'        => [],
				'caps'            => [ 'se_manage_settings' ],
				'routes'          => [ '/settings?tab=ai' ],
				'menu'            => null,
				'configure_route' => '/settings?tab=ai',
			],
		];

		$filtered = apply_filters( 'shopex_modules', $modules );
		return is_array( $filtered ) ? $filtered : $modules;
	}

	/**
	 * Build default enabled map without triggering early textdomain loading.
	 *
	 * @return array<string, bool>
	 */
	public static function get_default_enabled_map(): array {
		$map = self::DEFAULT_STATES;
		if ( did_action( 'init' ) && has_filter( 'shopex_modules' ) ) {
			foreach ( self::get_definitions() as $mod ) {
				if ( ! empty( $mod['id'] ) ) {
					$map[ $mod['id'] ] = ! empty( $mod['default_on'] );
				}
			}
		}
		return $map;
	}

	/**
	 * Migrate initial `shopex_modules_enabled` from `shop_explorer_frontend_settings` if not yet stored.
	 *
	 * @return array<string, bool>
	 */
	public static function migrate_from_frontend_settings(): array {
		$defaults = self::get_default_enabled_map();
		$existing = get_option( self::OPTION_ENABLED, null );
		if ( is_array( $existing ) && ! empty( $existing ) ) {
			return array_merge( $defaults, array_map( 'boolval', $existing ) );
		}

		// Inspect legacy frontend settings: only disable modules if user actively configured frontend settings.
		$frontend = get_option( 'shop_explorer_frontend_settings', [] );
		if ( is_array( $frontend ) && ! empty( $frontend ) ) {
			$any_enabled = ! empty( $frontend['orders_management']['enabled'] )
				|| ! empty( $frontend['products_management']['enabled'] )
				|| ! empty( $frontend['customer_management']['enabled'] );

			if ( $any_enabled ) {
				$map = $defaults;
				if ( isset( $frontend['orders_management']['enabled'] ) ) {
					$map['orders'] = (bool) $frontend['orders_management']['enabled'];
				}
				if ( isset( $frontend['products_management']['enabled'] ) ) {
					$map['products'] = (bool) $frontend['products_management']['enabled'];
				}
				if ( isset( $frontend['customer_management']['enabled'] ) ) {
					$map['customers'] = (bool) $frontend['customer_management']['enabled'];
				}
				if ( isset( $frontend['shipping_management']['enabled'] ) ) {
					$map['shipping'] = (bool) $frontend['shipping_management']['enabled'];
				}
				if ( isset( $frontend['printing_management']['enabled'] ) ) {
					$map['order_printing'] = (bool) $frontend['printing_management']['enabled'];
				}
				if ( isset( $frontend['expenses_management']['enabled'] ) ) {
					$map['expenses'] = (bool) $frontend['expenses_management']['enabled'];
				}
				update_option( self::OPTION_ENABLED, $map, true );
				return $map;
			}
		}

		update_option( self::OPTION_ENABLED, $defaults, true );
		return $defaults;
	}

	/**
	 * Get current enabled map (id => bool).
	 *
	 * @return array<string, bool>
	 */
	public static function get_enabled_map(): array {
		$stored   = get_option( self::OPTION_ENABLED, null );
		$defaults = self::get_default_enabled_map();

		if ( ! is_array( $stored ) ) {
			return self::apply_pro_gate( self::migrate_from_frontend_settings() );
		}

		$merged = [];
		foreach ( $defaults as $id => $def ) {
			$merged[ $id ] = array_key_exists( $id, $stored ) ? (bool) $stored[ $id ] : $def;
		}
		// Keep any custom/Pro module keys added via filter.
		foreach ( $stored as $id => $val ) {
			if ( ! isset( $merged[ $id ] ) ) {
				$merged[ $id ] = (bool) $val;
			}
		}

		return self::apply_pro_gate( $merged );
	}

	/**
	 * Pro-only modules for free installs: always on, so their pages stay visible with the Pro lock and upgrade prompt.
	 */
	const PRO_MODULES = [ 'abandoned_carts', 'gift_cards', 'store_credit', 'points', 'sales_analytics', 'custom_reports' ];

	private static function apply_pro_gate( array $map ): array {
		if ( ! did_action( 'plugins_loaded' ) || SHOPEX_SettingsRegistry::pro_unlocked() ) {
			return $map;
		}
		foreach ( self::PRO_MODULES as $id ) {
			$map[ $id ] = true;
		}
		return $map;
	}

	/**
	 * Check if a specific module is enabled.
	 *
	 * @param string $module_id Module ID.
	 * @return bool
	 */
	public static function is_enabled( string $module_id ): bool {
		$map = self::get_enabled_map();
		return isset( $map[ $module_id ] ) ? (bool) $map[ $module_id ] : true;
	}

	/**
	 * Sanitize & save module enabled map.
	 *
	 * @param mixed $input Input array of module_id => bool.
	 * @return array<string, bool>
	 */
	public static function save_enabled_map( $input ): array {
		$current     = self::get_enabled_map();
		$definitions = self::get_definitions();
		$valid_ids   = array_column( $definitions, 'id' );

		if ( is_array( $input ) ) {
			foreach ( $input as $id => $val ) {
				$clean_id = sanitize_key( (string) $id );
				if ( in_array( $clean_id, $valid_ids, true ) ) {
					$current[ $clean_id ] = (bool) $val;
				}
			}
		}

		update_option( self::OPTION_ENABLED, $current, true );
		return $current;
	}

	/**
	 * Return full module descriptors merged with current enabled state for JS localization & REST.
	 *
	 * @return array<int, array>
	 */
	public static function get_localized_modules(): array {
		$enabled_map = self::get_enabled_map();
		$out         = [];

		foreach ( self::get_definitions() as $mod ) {
			$id            = $mod['id'];
			$mod['enabled'] = isset( $enabled_map[ $id ] ) ? (bool) $enabled_map[ $id ] : (bool) ( $mod['default_on'] ?? true );
			$out[]         = $mod;
		}

		return $out;
	}
}
