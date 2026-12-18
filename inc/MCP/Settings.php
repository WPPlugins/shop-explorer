<?php
/**
 * MCP settings storage (option `shopex_mcp_settings`).
 *
 * @since 1.11.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and stores the MCP settings.
 *
 * Shape:
 * {
 *   enabled: bool, default_duration: "1h|1d|7d|15d|30d|90d",
 *   categories: { store, orders, products, inventory, customers, coupons, reports,
 *                 invoices_printing, shipping_tracking, expenses, notifications,
 *                 settings_appearance, ai, bulk_edit, rewards : bool },
 *   policies: { pii, customer_email, refund, delete, settings : bool },
 *   auto_admin_stock_alerts: bool, auto_back_in_stock_customers: bool,
 *   low_stock_threshold_override: int|null
 * }
 *
 * @since 1.11.0
 */
class Settings {

	const OPTION = 'shopex_mcp_settings';

	/**
	 * Tool categories and their default state.
	 */
	const CATEGORIES = [
		'store'               => true,
		'orders'              => true,
		'products'            => true,
		'inventory'           => true,
		'customers'           => true,
		'coupons'             => true,
		'reports'             => true,
		'invoices_printing'   => true,
		'shipping_tracking'   => true,
		'expenses'            => true,
		'notifications'       => true,
		'settings_appearance' => false,
		'ai'                  => true,
		'bulk_edit'           => false,
		'rewards'             => true,
	];

	/**
	 * Sensitive policies; all off by default.
	 */
	const POLICIES = [
		'pii'            => false,
		'customer_email' => false,
		'refund'         => false,
		'delete'         => false,
		'settings'       => false,
	];

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return [
			'enabled'                      => false,
			'default_duration'             => Auth\Durations::DEFAULT_KEY,
			'categories'                   => self::CATEGORIES,
			'policies'                     => self::POLICIES,
			'auto_admin_stock_alerts'      => false,
			'auto_back_in_stock_customers' => false,
			'low_stock_threshold_override' => null,
		];
	}

	/**
	 * Returns all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, [] );
		$stored = is_array( $stored ) ? $stored : [];

		return self::sanitize( self::merge( self::defaults(), $stored ) );
	}

	/**
	 * Returns one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether MCP is switched on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) self::get( 'enabled' );
	}

	/**
	 * Whether a tool category is on. Unknown categories are on.
	 *
	 * @param string $category Category key.
	 * @return bool
	 */
	public static function category_enabled( $category ) {
		$categories = self::get( 'categories' );
		return isset( $categories[ $category ] ) ? (bool) $categories[ $category ] : true;
	}

	/**
	 * Whether a sensitive policy is on. Unknown policies are off.
	 *
	 * @param string $policy Policy key.
	 * @return bool
	 */
	public static function policy( $policy ) {
		$policies = self::get( 'policies' );
		return ! empty( $policies[ $policy ] );
	}

	/**
	 * Category labels.
	 *
	 * @return array<string,string>
	 */
	public static function category_labels() {
		return [
			'store'               => __( 'Store overview', 'shop-explorer' ),
			'orders'              => __( 'Orders', 'shop-explorer' ),
			'products'            => __( 'Products', 'shop-explorer' ),
			'inventory'           => __( 'Inventory and stock', 'shop-explorer' ),
			'customers'           => __( 'Customers', 'shop-explorer' ),
			'coupons'             => __( 'Coupons', 'shop-explorer' ),
			'reports'             => __( 'Reports and analytics', 'shop-explorer' ),
			'invoices_printing'   => __( 'Invoices and printing', 'shop-explorer' ),
			'shipping_tracking'   => __( 'Shipping and tracking', 'shop-explorer' ),
			'expenses'            => __( 'Expenses', 'shop-explorer' ),
			'notifications'       => __( 'Notifications and emails', 'shop-explorer' ),
			'settings_appearance' => __( 'Settings and appearance', 'shop-explorer' ),
			'ai'                  => __( 'AI', 'shop-explorer' ),
			'bulk_edit'           => __( 'Bulk edit', 'shop-explorer' ),
			'rewards'             => __( 'Rewards', 'shop-explorer' ),
		];
	}

	/**
	 * Policy labels.
	 *
	 * @return array<string,string>
	 */
	public static function policy_labels() {
		return [
			'pii'            => __( 'Allow reading customer personal data', 'shop-explorer' ),
			'customer_email' => __( 'Allow sending emails to customers', 'shop-explorer' ),
			'refund'         => __( 'Allow refunds', 'shop-explorer' ),
			'delete'         => __( 'Allow deleting', 'shop-explorer' ),
			'settings'       => __( 'Allow changing store settings', 'shop-explorer' ),
		];
	}

	/**
	 * One category label.
	 *
	 * @param string $category Category key.
	 * @return string
	 */
	public static function category_label( $category ) {
		$labels = self::category_labels();
		return isset( $labels[ $category ] ) ? $labels[ $category ] : (string) $category;
	}

	/**
	 * One policy label.
	 *
	 * @param string $policy Policy key.
	 * @return string
	 */
	public static function policy_label( $policy ) {
		$labels = self::policy_labels();
		return isset( $labels[ $policy ] ) ? $labels[ $policy ] : (string) $policy;
	}

	/**
	 * Updates settings with a partial patch (maps are merged key by key).
	 *
	 * @param array $patch Partial settings.
	 * @return array The stored settings.
	 */
	public static function update( array $patch ) {
		$current = self::all();
		$known   = array_intersect_key( $patch, self::defaults() );
		$next    = self::sanitize( self::merge( $current, $known ) );

		update_option( self::OPTION, $next, false );

		if ( $next['enabled'] && ! $current['enabled'] ) {
			Database\Migrations::maybe_run();
		}

		return $next;
	}

	/**
	 * Merges, one level deep for the maps.
	 *
	 * @param array $base  Base.
	 * @param array $patch Patch.
	 * @return array
	 */
	private static function merge( array $base, array $patch ) {
		foreach ( $patch as $key => $value ) {
			if ( in_array( $key, [ 'categories', 'policies' ], true ) && is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) ) {
				$base[ $key ] = array_merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Normalises raw values.
	 *
	 * @param array $raw Raw values.
	 * @return array
	 */
	private static function sanitize( array $raw ) {
		$categories = [];
		$raw_cats   = isset( $raw['categories'] ) && is_array( $raw['categories'] ) ? $raw['categories'] : [];
		foreach ( self::CATEGORIES as $key => $default ) {
			$categories[ $key ] = array_key_exists( $key, $raw_cats ) ? wp_validate_boolean( $raw_cats[ $key ] ) : $default;
		}

		$policies     = [];
		$raw_policies = isset( $raw['policies'] ) && is_array( $raw['policies'] ) ? $raw['policies'] : [];
		foreach ( self::POLICIES as $key => $default ) {
			$policies[ $key ] = array_key_exists( $key, $raw_policies ) ? wp_validate_boolean( $raw_policies[ $key ] ) : $default;
		}

		$threshold = isset( $raw['low_stock_threshold_override'] ) ? $raw['low_stock_threshold_override'] : null;
		$threshold = ( null === $threshold || '' === $threshold || ! is_numeric( $threshold ) ) ? null : max( 0, (int) $threshold );

		return [
			'enabled'                      => wp_validate_boolean( isset( $raw['enabled'] ) ? $raw['enabled'] : false ),
			'default_duration'             => Auth\Durations::sanitize( isset( $raw['default_duration'] ) ? $raw['default_duration'] : null ),
			'categories'                   => $categories,
			'policies'                     => $policies,
			'auto_admin_stock_alerts'      => wp_validate_boolean( isset( $raw['auto_admin_stock_alerts'] ) ? $raw['auto_admin_stock_alerts'] : false ),
			'auto_back_in_stock_customers' => wp_validate_boolean( isset( $raw['auto_back_in_stock_customers'] ) ? $raw['auto_back_in_stock_customers'] : false ),
			'low_stock_threshold_override' => $threshold,
		];
	}
}
