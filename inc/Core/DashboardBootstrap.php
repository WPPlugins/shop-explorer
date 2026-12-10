<?php
/**
 * Dashboard Bootstrap & Optimized Query Service
 *
 * Powers GET /shop-explorer/v1/dashboard/bootstrap, inline PHP prefetch
 * (zero queries on page render on cache hit), and the rewritten SQL queries
 * for top products, low stock, extended stats, funnel and revenue.
 *
 * @package SHOPEXPLORER\Core
 * @since 1.10.0
 */

namespace SHOPEXPLORER\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SHOPEX_DashboardBootstrap
 */
class SHOPEX_DashboardBootstrap {

	/**
	 * Option storing cached SHOW TABLES LIKE checks.
	 */
	const OPTION_TABLE_CHECKS = 'shopex_table_checks';

	/**
	 * Allowed period slugs.
	 */
	const VALID_PERIODS = [
		'today',
		'yesterday',
		'last_7_days',
		'last_15_days',
		'last_30_days',
		'this_month',
		'last_month',
		'this_year',
		'all',
		'custom',
	];

	/**
	 * Resolve user/site default dashboard period.
	 *
	 * @param int $user_id Optional user ID (defaults to current user).
	 * @return string
	 */
	public static function get_default_period( int $user_id = 0 ): string {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( $user_id > 0 ) {
			$user_period = get_user_meta( $user_id, 'shopex_dashboard_default_period', true );
			if ( is_string( $user_period ) && in_array( $user_period, self::VALID_PERIODS, true ) && 'custom' !== $user_period ) {
				return $user_period;
			}
		}

		$general = get_option( 'shopex_general', [] );
		if ( is_array( $general ) && ! empty( $general['dashboard_default_period'] ) ) {
			$site_period = sanitize_key( $general['dashboard_default_period'] );
			if ( in_array( $site_period, self::VALID_PERIODS, true ) && 'custom' !== $site_period ) {
				return $site_period;
			}
		}

		return 'last_30_days';
	}

	/**
	 * Save default dashboard period for admin (site setting) or staff (user meta).
	 *
	 * @param string $period  Period slug.
	 * @param string $scope   'auto'|'site'|'user'.
	 * @param int    $user_id User ID.
	 * @return array
	 */
	public static function save_default_period( string $period, string $scope = 'auto', int $user_id = 0 ): array {
		$period = sanitize_key( $period );
		if ( ! in_array( $period, self::VALID_PERIODS, true ) || 'custom' === $period ) {
			$period = 'last_30_days';
		}

		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		$is_admin = current_user_can( 'se_manage_settings' ) || current_user_can( 'manage_options' );
		if ( 'site' === $scope || ( 'auto' === $scope && $is_admin ) ) {
			$general = get_option( 'shopex_general', [] );
			if ( ! is_array( $general ) ) {
				$general = [];
			}
			$general['dashboard_default_period'] = $period;
			update_option( 'shopex_general', $general );
			if ( $user_id > 0 ) {
				delete_user_meta( $user_id, 'shopex_dashboard_default_period' );
			}
			return [
				'period' => $period,
				'scope'  => 'site',
			];
		}

		if ( $user_id > 0 ) {
			update_user_meta( $user_id, 'shopex_dashboard_default_period', $period );
		}

		return [
			'period' => $period,
			'scope'  => 'user',
		];
	}

	/**
	 * Resolve period + optional custom dates into concrete [period, from, to].
	 *
	 * @param string $period Period slug.
	 * @param string $from   Optional start Y-m-d.
	 * @param string $to     Optional end Y-m-d.
	 * @return array{period:string, from:string, to:string}
	 */
	public static function resolve_date_range( string $period = '', string $from = '', string $to = '' ): array {
		$period = sanitize_key( $period );
		if ( empty( $period ) || ! in_array( $period, self::VALID_PERIODS, true ) ) {
			$period = self::get_default_period();
		}

		$today_ts = current_time( 'timestamp' );
		$today    = gmdate( 'Y-m-d', $today_ts );

		switch ( $period ) {
			case 'today':
				return [ 'period' => 'today', 'from' => $today, 'to' => $today ];

			case 'yesterday':
				$y = gmdate( 'Y-m-d', strtotime( '-1 day', $today_ts ) );
				return [ 'period' => 'yesterday', 'from' => $y, 'to' => $y ];

			case 'last_7_days':
				return [
					'period' => 'last_7_days',
					'from'   => gmdate( 'Y-m-d', strtotime( '-6 days', $today_ts ) ),
					'to'     => $today,
				];

			case 'last_15_days':
				return [
					'period' => 'last_15_days',
					'from'   => gmdate( 'Y-m-d', strtotime( '-14 days', $today_ts ) ),
					'to'     => $today,
				];

			case 'this_month':
				return [
					'period' => 'this_month',
					'from'   => gmdate( 'Y-m-01', $today_ts ),
					'to'     => $today,
				];

			case 'last_month':
				$first_last = gmdate( 'Y-m-01', strtotime( 'first day of last month', $today_ts ) );
				$last_last  = gmdate( 'Y-m-t', strtotime( 'last day of last month', $today_ts ) );
				return [
					'period' => 'last_month',
					'from'   => $first_last,
					'to'     => $last_last,
				];

			case 'this_year':
				return [
					'period' => 'this_year',
					'from'   => gmdate( 'Y-01-01', $today_ts ),
					'to'     => $today,
				];

			case 'all':
				return [
					'period' => 'all',
					'from'   => '2000-01-01',
					'to'     => $today,
				];

			case 'custom':
				$safe_from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : gmdate( 'Y-m-d', strtotime( '-29 days', $today_ts ) );
				$safe_to   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : $today;
				return [
					'period' => 'custom',
					'from'   => $safe_from,
					'to'     => $safe_to,
				];

			case 'last_30_days':
			default:
				return [
					'period' => 'last_30_days',
					'from'   => gmdate( 'Y-m-d', strtotime( '-29 days', $today_ts ) ),
					'to'     => $today,
				];
		}
	}

	/**
	 * Cached table existence check (refreshed once per plugin version).
	 *
	 * @param string $full_table_name Prefixed table name.
	 * @return bool
	 */
	public static function table_exists( string $full_table_name ): bool {
		$checks = get_option( self::OPTION_TABLE_CHECKS, [] );
		if ( ! is_array( $checks ) || ( $checks['_ver'] ?? '' ) !== SHOPEX_VERSION ) {
			$checks = [ '_ver' => SHOPEX_VERSION ];
		}

		if ( isset( $checks[ $full_table_name ] ) ) {
			return (bool) $checks[ $full_table_name ];
		}

		global $wpdb;
		$found = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full_table_name ) ) === $full_table_name );
		$checks[ $full_table_name ] = $found;
		update_option( self::OPTION_TABLE_CHECKS, $checks, true );

		return $found;
	}

	/**
	 * Refresh table checks cache (called on activation / upgrade).
	 *
	 * @return void
	 */
	public static function refresh_table_checks() {
		global $wpdb;
		$tables = [
			$wpdb->prefix . 'wc_orders',
			$wpdb->prefix . 'wc_order_addresses',
			$wpdb->prefix . 'wc_order_stats',
			$wpdb->prefix . 'wc_order_product_lookup',
			$wpdb->prefix . 'wc_product_meta_lookup',
			$wpdb->prefix . 'wc_customer_lookup',
			$wpdb->prefix . 'shopex_expenses',
			$wpdb->prefix . 'wpnts_cart_sessions',
			$wpdb->prefix . 'wpnts_cart_interactions',
			$wpdb->prefix . 'wpnts_incomplete_orders',
		];
		$checks = [ '_ver' => SHOPEX_VERSION ];
		foreach ( $tables as $table ) {
			$checks[ $table ] = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
		}
		update_option( self::OPTION_TABLE_CHECKS, $checks, true );
	}

	/**
	 * Determine if HPOS orders table is enabled.
	 *
	 * @return bool
	 */
	private static function is_hpos(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Get full dashboard bootstrap payload (computing & caching each section).
	 *
	 * @param string $period Period slug.
	 * @param string $from   Optional start date.
	 * @param string $to     Optional end date.
	 * @return array
	 */
	public static function get_bootstrap( string $period = '', string $from = '', string $to = '' ): array {
		$range     = self::resolve_date_range( $period, $from, $to );
		$p         = $range['period'];
		$date_from = $range['from'];
		$date_to   = $range['to'];
		$range_key = $p . '_' . md5( $date_from . '_' . $date_to );

		$stats        = self::get_stats( $p );
		$extended     = self::get_extended_stats( $date_from, $date_to, $p );
		$revenue      = self::get_revenue_series( $date_from, $date_to, $range_key );
		$top_products = self::get_top_products( $date_from, $date_to, 10, $range_key );
		$low_stock    = self::get_low_stock_items();
		$recent       = self::get_recent_orders();
		$funnel_info  = self::get_funnel( $date_from, $date_to, $extended, $range_key );

		return [
			'success'                 => true,
			'version'                 => SHOPEX_DataVersion::get_composite_token(),
			'period'                  => $p,
			'default_period'          => self::get_default_period(),
			'from'                    => $date_from,
			'to'                      => $date_to,
			'stats'                   => $stats,
			'extended'                => $extended,
			'revenue'                 => $revenue,
			'topProducts'             => $top_products,
			'countries'               => $extended['top_countries'] ?? [],
			'rates'                   => $extended['order_rates'] ?? [],
			'lowStock'                => $low_stock,
			'recentOrders'            => $recent,
			'funnel'                  => $funnel_info['funnel'],
			'funnel_tracking_enabled' => $funnel_info['enabled'],
			'last_order_at'           => self::get_last_order_date(),
			'generated_at'            => time(),
		];
	}

	/**
	 * Date of the newest real order (any status except drafts/trash), ISO 8601 UTC, or null.
	 * Lets the dashboard explain an empty period ("last order 3 Oct") instead of showing bare zeros.
	 *
	 * @return string|null
	 */
	public static function get_last_order_date() {
		global $wpdb;
		if ( self::is_hpos() ) {
			$val = $wpdb->get_var(
				"SELECT MAX(date_created_gmt) FROM `" . esc_sql( $wpdb->prefix . 'wc_orders' ) . "`
				WHERE type = 'shop_order' AND status NOT IN ('trash','auto-draft','wc-checkout-draft')"
			);
		} else {
			$val = $wpdb->get_var(
				"SELECT MAX(post_date_gmt) FROM {$wpdb->posts}
				WHERE post_type = 'shop_order' AND post_status NOT IN ('trash','auto-draft','wc-checkout-draft')"
			);
		}
		return $val ? gmdate( 'c', strtotime( $val . ' UTC' ) ) : null;
	}

	/**
	 * Return bootstrap payload ONLY if core sections are already cached (zero heavy DB work on page render).
	 *
	 * @param string $period Optional period override.
	 * @return array|null
	 */
	public static function get_cached_only( string $period = '' ) {
		$range     = self::resolve_date_range( $period );
		$p         = $range['period'];
		$date_from = $range['from'];
		$date_to   = $range['to'];
		$range_key = $p . '_' . md5( $date_from . '_' . $date_to );

		$stats        = SHOPEX_Cache::get( 'dash_stats_' . $p, [ 'orders', 'products' ] );
		$extended     = SHOPEX_Cache::get( 'dash_ext_' . md5( $date_from . '_' . $date_to . '_' . $p ), [ 'orders', 'products' ] );
		$revenue      = SHOPEX_Cache::get( 'dash_rev_' . $range_key, [ 'orders' ] );
		$top_products = SHOPEX_Cache::get( 'dash_top_prod_' . $range_key . '_10', [ 'orders', 'products' ] );
		$low_stock    = SHOPEX_Cache::get( 'dash_low_stock', [ 'products' ] );
		$recent       = SHOPEX_Cache::get( 'dash_recent_orders', [ 'orders' ] );

		if ( ! $stats['hit'] || ! $extended['hit'] || ! $revenue['hit'] || ! $top_products['hit'] || ! $low_stock['hit'] || ! $recent['hit'] ) {
			return null;
		}

		$funnel_cache = SHOPEX_Cache::get( 'dash_funnel_' . $range_key, [ 'orders' ] );
		$funnel_info  = $funnel_cache['hit'] ? $funnel_cache['value'] : [ 'enabled' => false, 'funnel' => [] ];
		$ext_val      = $extended['value'];

		return [
			'success'                 => true,
			'version'                 => SHOPEX_DataVersion::get_composite_token(),
			'period'                  => $p,
			'default_period'          => self::get_default_period(),
			'from'                    => $date_from,
			'to'                      => $date_to,
			'stats'                   => $stats['value'],
			'extended'                => $ext_val,
			'revenue'                 => $revenue['value'],
			'topProducts'             => $top_products['value'],
			'countries'               => $ext_val['top_countries'] ?? [],
			'rates'                   => $ext_val['order_rates'] ?? [],
			'lowStock'                => $low_stock['value'],
			'recentOrders'            => $recent['value'],
			'funnel'                  => $funnel_info['funnel'] ?? [],
			'funnel_tracking_enabled' => ! empty( $funnel_info['enabled'] ),
			'last_order_at'           => self::get_last_order_date(),
			'generated_at'            => time(),
			'from_prefetch'           => true,
		];
	}

	/**
	 * Cached overview stats (orders, products, revenue growth).
	 *
	 * @param string $period Period slug.
	 * @return array
	 */
	public static function get_stats( string $period = 'last_30_days' ): array {
		return SHOPEX_Cache::remember(
			'dash_stats_' . $period,
			[ 'orders', 'products' ],
			SHOPEX_Cache::DEFAULT_TTL,
			static function () {
				global $wpdb;

				$all_time    = SHOPEX_AllTimeTotals::get_totals();
				$by_status   = $all_time['by_status'] ?? [];
				$order_stats = [
					'total'      => (int) ( $all_time['orders_total'] ?? 0 ),
					'pending'    => (int) ( $by_status['pending'] ?? 0 ),
					'processing' => (int) ( $by_status['processing'] ?? 0 ),
					'completed'  => (int) ( $by_status['completed'] ?? 0 ),
				];

				// Product stock counts via indexed wc_product_meta_lookup when available.
				$low_threshold = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
				$pml_table     = $wpdb->prefix . 'wc_product_meta_lookup';
				if ( self::table_exists( $pml_table ) ) {
					$prod_row = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT
								COUNT(*) AS total,
								SUM(CASE WHEN l.stock_status = 'instock' THEN 1 ELSE 0 END) AS in_stock,
								SUM(CASE WHEN l.stock_status = 'outofstock' THEN 1 ELSE 0 END) AS out_of_stock,
								SUM(CASE WHEN l.stock_quantity IS NOT NULL AND l.stock_quantity >= 0 AND l.stock_quantity <= %d THEN 1 ELSE 0 END) AS low_stock
							FROM `" . esc_sql( $pml_table ) . "` l
							INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
							WHERE p.post_type = 'product' AND p.post_status = 'publish'",
							$low_threshold
						),
						ARRAY_A
					);
				} else {
					$prod_row = $wpdb->get_row(
						"SELECT COUNT(*) AS total, 0 AS in_stock, 0 AS out_of_stock, 0 AS low_stock
						FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'",
						ARRAY_A
					);
				}

				$product_stats = [
					'total'        => (int) ( $prod_row['total'] ?? 0 ),
					'in_stock'     => (int) ( $prod_row['in_stock'] ?? 0 ),
					'out_of_stock' => (int) ( $prod_row['out_of_stock'] ?? 0 ),
					'low_stock'    => (int) ( $prod_row['low_stock'] ?? 0 ),
				];

				// Current vs last month revenue growth.
				$cur_start  = gmdate( 'Y-m-01 00:00:00' );
				$cur_end    = gmdate( 'Y-m-t 23:59:59' );
				$prev_start = gmdate( 'Y-m-01 00:00:00', strtotime( '-1 month' ) );
				$prev_end   = gmdate( 'Y-m-t 23:59:59', strtotime( '-1 month' ) );

				if ( self::is_hpos() ) {
					$orders_table = $wpdb->prefix . 'wc_orders';
					$cur_rev      = (float) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COALESCE(SUM(total_amount), 0) FROM `" . esc_sql( $orders_table ) . "`
							WHERE type = 'shop_order' AND status IN ('wc-completed','wc-processing')
							AND date_created_gmt >= %s AND date_created_gmt <= %s",
							$cur_start,
							$cur_end
						)
					);
					$prev_rev     = (float) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COALESCE(SUM(total_amount), 0) FROM `" . esc_sql( $orders_table ) . "`
							WHERE type = 'shop_order' AND status IN ('wc-completed','wc-processing')
							AND date_created_gmt >= %s AND date_created_gmt <= %s",
							$prev_start,
							$prev_end
						)
					);
				} else {
					$cur_rev  = (float) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COALESCE(SUM(CAST(pm.meta_value AS DECIMAL(12,2))), 0)
							FROM {$wpdb->posts} p
							INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
							WHERE p.post_type = 'shop_order' AND p.post_status IN ('wc-completed','wc-processing')
							AND p.post_date >= %s AND p.post_date <= %s",
							$cur_start,
							$cur_end
						)
					);
					$prev_rev = (float) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COALESCE(SUM(CAST(pm.meta_value AS DECIMAL(12,2))), 0)
							FROM {$wpdb->posts} p
							INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
							WHERE p.post_type = 'shop_order' AND p.post_status IN ('wc-completed','wc-processing')
							AND p.post_date >= %s AND p.post_date <= %s",
							$prev_start,
							$prev_end
						)
					);
				}

				$growth = $prev_rev > 0 ? round( ( ( $cur_rev - $prev_rev ) / $prev_rev ) * 100, 1 ) : ( $cur_rev > 0 ? 100.0 : 0.0 );

				return [
					'orders'   => array_merge(
						$order_stats,
						[
							'revenue' => round( $cur_rev, 2 ),
							'growth'  => $growth,
						]
					),
					'products' => $product_stats,
					'vendors'  => [],
				];
			}
		);
	}

	/**
	 * Cached extended KPIs, order rates, top countries, COGS, expenses & low-stock count.
	 *
	 * @param string $from   Start date Y-m-d.
	 * @param string $to     End date Y-m-d.
	 * @param string $period Period slug (when 'all', uses SHOPEX_AllTimeTotals).
	 * @return array
	 */
	public static function get_extended_stats( string $from, string $to, string $period = '' ): array {
		$cache_key = 'dash_ext_' . md5( $from . '_' . $to . '_' . $period );

		return SHOPEX_Cache::remember(
			$cache_key,
			[ 'orders', 'products' ],
			SHOPEX_Cache::DEFAULT_TTL,
			static function () use ( $from, $to, $period ) {
				global $wpdb;

				$start_date   = $from . ' 00:00:00';
				$end_date     = $to . ' 23:59:59';
				$hpos         = self::is_hpos();
				$orders_table = $wpdb->prefix . 'wc_orders';

				$total_revenue = 0.0;
				$total_orders  = 0; // Paid orders (processing + completed): matches revenue and the chart.
				$all_orders    = 0; // Every real order in the period, for the status breakdown.
				$rates         = [
					'successful' => 0,
					'failed'     => 0,
					'cancelled'  => 0,
					'refunded'   => 0,
					'total'      => 0,
				];
				$countries     = [];

				if ( 'all' === $period ) {
					$all_time      = SHOPEX_AllTimeTotals::get_totals();
					$by_status     = $all_time['by_status'] ?? [];
					$total_revenue = (float) ( $all_time['revenue'] ?? 0.0 );
					$all_orders    = (int) ( $all_time['orders_total'] ?? 0 );
					$rates         = [
						'successful' => (int) ( $by_status['processing'] ?? 0 ) + (int) ( $by_status['completed'] ?? 0 ),
						'failed'     => (int) ( $by_status['failed'] ?? 0 ),
						'cancelled'  => (int) ( $by_status['cancelled'] ?? 0 ),
						'refunded'   => (int) ( $by_status['refunded'] ?? 0 ),
						'total'      => $all_orders,
					];
				} elseif ( $hpos ) {
					$results = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT status, COUNT(*) AS count, COALESCE(SUM(total_amount), 0) AS revenue
							FROM `" . esc_sql( $orders_table ) . "`
							WHERE type = 'shop_order' AND date_created_gmt >= %s AND date_created_gmt <= %s
							GROUP BY status",
							$start_date,
							$end_date
						)
					);
					if ( $results ) {
						foreach ( $results as $row ) {
							$st  = str_replace( 'wc-', '', $row->status );
							$cnt = (int) $row->count;
							$rev = (float) $row->revenue;
							// Trash and unfinished checkouts are not orders.
							if ( in_array( $st, [ 'trash', 'auto-draft', 'checkout-draft' ], true ) ) {
								continue;
							}
							$all_orders += $cnt;
							if ( in_array( $st, [ 'processing', 'completed' ], true ) ) {
								$total_revenue       += $rev;
								$rates['successful'] += $cnt;
							} elseif ( isset( $rates[ $st ] ) ) {
								$rates[ $st ] += $cnt;
							}
						}
					}
					$rates['total'] = $all_orders;
				} else {
					$results = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT p.post_status AS status, COUNT(*) AS count,
							COALESCE(SUM(CAST(pm.meta_value AS DECIMAL(12,2))), 0) AS revenue
							FROM {$wpdb->posts} p
							INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
							WHERE p.post_type = 'shop_order' AND p.post_date >= %s AND p.post_date <= %s
							GROUP BY p.post_status",
							$start_date,
							$end_date
						)
					);
					if ( $results ) {
						foreach ( $results as $row ) {
							$st  = str_replace( 'wc-', '', $row->status );
							$cnt = (int) $row->count;
							$rev = (float) $row->revenue;
							// Trash and unfinished checkouts are not orders.
							if ( in_array( $st, [ 'trash', 'auto-draft', 'checkout-draft' ], true ) ) {
								continue;
							}
							$all_orders += $cnt;
							if ( in_array( $st, [ 'processing', 'completed' ], true ) ) {
								$total_revenue       += $rev;
								$rates['successful'] += $cnt;
							} elseif ( isset( $rates[ $st ] ) ) {
								$rates[ $st ] += $cnt;
							}
						}
					}
					$rates['total'] = $all_orders;
				}

				// Countries.
				$address_table = $wpdb->prefix . 'wc_order_addresses';
				if ( $hpos && self::table_exists( $address_table ) ) {
					$where_date = ( 'all' === $period ) ? '' : $wpdb->prepare( 'AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s', $start_date, $end_date );
					$country_rows = $wpdb->get_results(
						"SELECT a.country, COUNT(a.order_id) AS count
						FROM `" . esc_sql( $address_table ) . "` a
						INNER JOIN `" . esc_sql( $orders_table ) . "` o ON a.order_id = o.id
						WHERE o.type = 'shop_order' AND a.address_type = 'billing' AND a.country != '' {$where_date}
						GROUP BY a.country
						ORDER BY count DESC
						LIMIT 10"
					);
					if ( $country_rows ) {
						foreach ( $country_rows as $row ) {
							$countries[ $row->country ] = (int) $row->count;
						}
					}
				} else {
					$where_date = ( 'all' === $period ) ? '' : $wpdb->prepare( 'AND p.post_date >= %s AND p.post_date <= %s', $start_date, $end_date );
					$country_rows = $wpdb->get_results(
						"SELECT pm.meta_value AS country, COUNT(DISTINCT p.ID) AS count
						FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_billing_country'
						WHERE p.post_type = 'shop_order' AND pm.meta_value != '' {$where_date}
						GROUP BY pm.meta_value
						ORDER BY count DESC
						LIMIT 10"
					);
					if ( $country_rows ) {
						foreach ( $country_rows as $row ) {
							$countries[ $row->country ] = (int) $row->count;
						}
					}
				}

				$top_countries = [];
				$wc_countries  = ( function_exists( 'WC' ) && WC()->countries ) ? WC()->countries->get_countries() : [];
				foreach ( $countries as $code => $count ) {
					$top_countries[] = [
						'country_code' => $code,
						'country_name' => $wc_countries[ $code ] ?? $code,
						'order_count'  => $count,
					];
				}

				// COGS (single grouped query).
				$total_cogs = 0.0;
				$date_clause = ( 'all' === $period )
					? ''
					: ( $hpos
						? $wpdb->prepare( 'AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s', $start_date, $end_date )
						: $wpdb->prepare( 'AND p.post_date >= %s AND p.post_date <= %s', $start_date, $end_date ) );

				if ( $hpos ) {
					$total_cogs = (float) $wpdb->get_var(
						"SELECT COALESCE(SUM(
							CAST(COALESCE(NULLIF(pm_cogs.meta_value,''), pm_parent_cogs.meta_value, '0') AS DECIMAL(20,4)) *
							CAST(COALESCE(NULLIF(oim_qty.meta_value,''), '1') AS DECIMAL(20,4))
						), 0)
						FROM `" . esc_sql( $orders_table ) . "` o
						INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON o.id = oi.order_id AND oi.order_item_type = 'line_item'
						INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_prod ON oi.order_item_id = oim_prod.order_item_id AND oim_prod.meta_key = '_product_id'
						LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_var ON oi.order_item_id = oim_var.order_item_id AND oim_var.meta_key = '_variation_id'
						LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty ON oi.order_item_id = oim_qty.order_item_id AND oim_qty.meta_key = '_qty'
						LEFT JOIN {$wpdb->postmeta} pm_cogs ON pm_cogs.post_id = CASE WHEN CAST(COALESCE(oim_var.meta_value,'0') AS UNSIGNED) > 0 THEN CAST(oim_var.meta_value AS UNSIGNED) ELSE CAST(oim_prod.meta_value AS UNSIGNED) END AND pm_cogs.meta_key = '_shopex_cogs'
						LEFT JOIN {$wpdb->postmeta} pm_parent_cogs ON pm_parent_cogs.post_id = CAST(oim_prod.meta_value AS UNSIGNED) AND pm_parent_cogs.meta_key = '_shopex_cogs'
						WHERE o.type = 'shop_order' AND o.status IN ('wc-processing', 'wc-completed') {$date_clause}"
					);
				} else {
					$total_cogs = (float) $wpdb->get_var(
						"SELECT COALESCE(SUM(
							CAST(COALESCE(NULLIF(pm_cogs.meta_value,''), pm_parent_cogs.meta_value, '0') AS DECIMAL(20,4)) *
							CAST(COALESCE(NULLIF(oim_qty.meta_value,''), '1') AS DECIMAL(20,4))
						), 0)
						FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON p.ID = oi.order_id AND oi.order_item_type = 'line_item'
						INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_prod ON oi.order_item_id = oim_prod.order_item_id AND oim_prod.meta_key = '_product_id'
						LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_var ON oi.order_item_id = oim_var.order_item_id AND oim_var.meta_key = '_variation_id'
						LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty ON oi.order_item_id = oim_qty.order_item_id AND oim_qty.meta_key = '_qty'
						LEFT JOIN {$wpdb->postmeta} pm_cogs ON pm_cogs.post_id = CASE WHEN CAST(COALESCE(oim_var.meta_value,'0') AS UNSIGNED) > 0 THEN CAST(oim_var.meta_value AS UNSIGNED) ELSE CAST(oim_prod.meta_value AS UNSIGNED) END AND pm_cogs.meta_key = '_shopex_cogs'
						LEFT JOIN {$wpdb->postmeta} pm_parent_cogs ON pm_parent_cogs.post_id = CAST(oim_prod.meta_value AS UNSIGNED) AND pm_parent_cogs.meta_key = '_shopex_cogs'
						WHERE p.post_type = 'shop_order' AND p.post_status IN ('wc-processing', 'wc-completed') {$date_clause}"
					);
				}

				// Expenses (cached table check).
				$total_expenses = 0.0;
				$expenses_table = $wpdb->prefix . 'shopex_expenses';
				if ( self::table_exists( $expenses_table ) ) {
					if ( 'all' === $period ) {
						$total_expenses = (float) $wpdb->get_var( "SELECT COALESCE(SUM(amount), 0) FROM `" . esc_sql( $expenses_table ) . "`" );
					} else {
						$total_expenses = (float) $wpdb->get_var(
							$wpdb->prepare(
								"SELECT COALESCE(SUM(amount), 0) FROM `" . esc_sql( $expenses_table ) . "` WHERE expense_date >= %s AND expense_date <= %s",
								$start_date,
								$end_date
							)
						);
					}
				}

				// KPIs count paid orders, like revenue and the chart (avg order value = revenue / paid orders).
				$total_orders = (int) $rates['successful'];

				// Sessions / conversion rate.
				$conversion_rate    = 0.0;
				$sessions_available = false;
				$sessions_table     = $wpdb->prefix . 'wpnts_cart_sessions';
				$total_sessions     = 0;
				if ( self::table_exists( $sessions_table ) ) {
					$sessions_available = true;
					$total_sessions     = (int) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COUNT(DISTINCT session_key) FROM `" . esc_sql( $sessions_table ) . "` WHERE last_activity >= %s AND last_activity <= %s",
							$start_date,
							$end_date
						)
					);
					// Fewer tracked visits than orders means tracking started part-way
					// through the period: a ratio would be meaningless (e.g. 21400%).
					if ( $total_sessions > 0 && $total_sessions >= $total_orders ) {
						$conversion_rate = ( $total_orders / $total_sessions ) * 100;
					} elseif ( $total_orders > 0 ) {
						$conversion_rate = null;
					}
				}

				// Low stock count via indexed wc_product_meta_lookup.
				$low_stock_count = self::get_low_stock_count();
				$net_profit      = $total_revenue - $total_cogs - $total_expenses;
				$avg_order_value = $total_orders > 0 ? $total_revenue / $total_orders : 0.0;

				return [
					'total_revenue'      => round( $total_revenue, 2 ),
					'total_orders'       => $total_orders,
					'total_cogs'         => round( $total_cogs, 2 ),
					'total_expenses'     => round( $total_expenses, 2 ),
					'net_profit'         => round( $net_profit, 2 ),
					'conversion_rate'    => null === $conversion_rate ? null : round( $conversion_rate, 2 ),
					'sessions_available' => $sessions_available,
					'total_sessions'     => $total_sessions,
					'avg_order_value'    => round( $avg_order_value, 2 ),
					'low_stock_count'    => $low_stock_count,
					'order_rates'        => $rates,
					'top_countries'      => $top_countries,
					'period'             => [ 'from' => $from, 'to' => $to ],
				];
			}
		);
	}

	/**
	 * Per-country order insights (paid orders only), cached per period/country.
	 *
	 * @param string $from    Start date Y-m-d.
	 * @param string $to      End date Y-m-d.
	 * @param string $period  Period slug.
	 * @param string $country Optional ISO2 code for detail blocks.
	 * @return array
	 */
	public static function get_country_insights( string $from, string $to, string $period = '', string $country = '' ): array {
		$country   = strtoupper( preg_replace( '/[^A-Za-z]/', '', $country ) );
		$cache_key = 'dash_cinsights2_' . md5( $from . '_' . $to . '_' . $period . '_' . $country );

		return SHOPEX_Cache::remember(
			$cache_key,
			[ 'orders', 'products' ],
			600,
			static function () use ( $from, $to, $period, $country ) {
				global $wpdb;

				$start = $from . ' 00:00:00';
				$end   = $to . ' 23:59:59';
				$all   = ( 'all' === $period );

				// Base derived table: one row per paid order with a billing country.
				if ( self::is_hpos() && self::table_exists( $wpdb->prefix . 'wc_order_addresses' ) ) {
					$date = $all ? '' : $wpdb->prepare( 'AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s', $start, $end );
					$base = "SELECT o.id AS id, o.total_amount AS total, o.status AS status, o.date_created_gmt AS d,
						a.country AS country, a.city AS city, a.email AS email
						FROM `{$wpdb->prefix}wc_orders` o
						INNER JOIN `{$wpdb->prefix}wc_order_addresses` a ON a.order_id = o.id AND a.address_type = 'billing'
						WHERE o.type = 'shop_order' AND o.status IN ('wc-processing','wc-completed') AND a.country != '' {$date}";
				} else {
					$date = $all ? '' : $wpdb->prepare( 'AND p.post_date >= %s AND p.post_date <= %s', $start, $end );
					$base = "SELECT p.ID AS id, CAST(pt.meta_value AS DECIMAL(14,2)) AS total, p.post_status AS status, p.post_date_gmt AS d,
						pc.meta_value AS country, pci.meta_value AS city, pe.meta_value AS email
						FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->postmeta} pc ON pc.post_id = p.ID AND pc.meta_key = '_billing_country' AND pc.meta_value != ''
						LEFT JOIN {$wpdb->postmeta} pt ON pt.post_id = p.ID AND pt.meta_key = '_order_total'
						LEFT JOIN {$wpdb->postmeta} pci ON pci.post_id = p.ID AND pci.meta_key = '_billing_city'
						LEFT JOIN {$wpdb->postmeta} pe ON pe.post_id = p.ID AND pe.meta_key = '_billing_email'
						WHERE p.post_type = 'shop_order' AND p.post_status IN ('wc-processing','wc-completed') {$date}";
				}

				$rows = $wpdb->get_results(
					"SELECT t.country, COUNT(*) AS orders, COALESCE(SUM(t.total),0) AS revenue,
						COUNT(DISTINCT NULLIF(LOWER(t.email), '')) AS customers
					FROM ({$base}) t GROUP BY t.country ORDER BY revenue DESC"
				);

				$wc_countries  = ( function_exists( 'WC' ) && WC()->countries ) ? WC()->countries->get_countries() : [];
				$total_orders  = 0;
				$total_revenue = 0.0;
				foreach ( (array) $rows as $r ) {
					$total_orders  += (int) $r->orders;
					$total_revenue += (float) $r->revenue;
				}

				$list = [];
				foreach ( (array) $rows as $r ) {
					$rev    = (float) $r->revenue;
					$orders = (int) $r->orders;
					$list[] = [
						'code'            => $r->country,
						'name'            => html_entity_decode( (string) ( $wc_countries[ $r->country ] ?? $r->country ), ENT_QUOTES, 'UTF-8' ),
						'orders'          => $orders,
						'revenue'         => round( $rev, 2 ),
						'share_pct'       => $total_revenue > 0 ? round( $rev / $total_revenue * 100, 1 ) : 0.0,
						'avg_order_value' => $orders > 0 ? round( $rev / $orders, 2 ) : 0.0,
						'customers'       => (int) $r->customers,
					];
				}

				$out = [
					'countries' => $list,
					'totals'    => [
						'orders'    => $total_orders,
						'revenue'   => round( $total_revenue, 2 ),
						'countries' => count( $list ),
					],
				];

				$fetch_products = static function ( string $cc, int $limit ) use ( $wpdb, $base ) {
					$items = $wpdb->prefix . 'woocommerce_order_items';
					$meta  = $wpdb->prefix . 'woocommerce_order_itemmeta';

					$prod_rows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT CAST(pm.meta_value AS UNSIGNED) AS pid, MIN(oi.order_item_name) AS item_name,
								SUM(CAST(COALESCE(NULLIF(q.meta_value,''),'1') AS DECIMAL(20,4))) AS qty,
								SUM(CAST(COALESCE(NULLIF(lt.meta_value,''),'0') AS DECIMAL(20,4))) AS revenue
							FROM ({$base}) t
							INNER JOIN `{$items}` oi ON oi.order_id = t.id AND oi.order_item_type = 'line_item'
							INNER JOIN `{$meta}` pm ON pm.order_item_id = oi.order_item_id AND pm.meta_key = '_product_id'
							LEFT JOIN `{$meta}` q ON q.order_item_id = oi.order_item_id AND q.meta_key = '_qty'
							LEFT JOIN `{$meta}` lt ON lt.order_item_id = oi.order_item_id AND lt.meta_key = '_line_total'
							WHERE t.country = %s
							GROUP BY pid ORDER BY revenue DESC LIMIT %d",
							$cc,
							$limit
						)
					);
					$products = [];
					foreach ( (array) $prod_rows as $p ) {
						$pid   = (int) $p->pid;
						$name  = $pid ? get_the_title( $pid ) : '';
						$image = $pid ? get_the_post_thumbnail_url( $pid, 'thumbnail' ) : '';
						$products[] = [
							'id'      => $pid,
							'name'    => '' !== $name ? html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) : (string) $p->item_name,
							'qty'     => (int) round( (float) $p->qty ),
							'revenue' => round( (float) $p->revenue, 2 ),
							'image'   => $image ? $image : '',
						];
					}
					return $products;
				};

				if ( '' === $country ) {
					// Overview: the #1 product for each of the top 5 countries.
					$overview = [];
					foreach ( array_slice( $list, 0, 5 ) as $row ) {
						$top = $fetch_products( $row['code'], 1 );
						if ( $top ) {
							$overview[] = [ 'code' => $row['code'], 'name' => $row['name'], 'product' => $top[0] ];
						}
					}
					$out['top_product_by_country'] = $overview;
				}

				if ( '' !== $country ) {
					$top_products = $fetch_products( $country, 5 );

					$recent_rows = $wpdb->get_results(
						$wpdb->prepare( "SELECT t.id, t.total, t.status, t.d FROM ({$base}) t WHERE t.country = %s ORDER BY t.d DESC LIMIT 5", $country )
					);
					$recent = [];
					foreach ( (array) $recent_rows as $o ) {
						$order    = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $o->id ) : null;
						$recent[] = [
							'id'     => (int) $o->id,
							'number' => $order ? (string) $order->get_order_number() : (string) $o->id,
							'total'  => round( (float) $o->total, 2 ),
							'status' => str_replace( 'wc-', '', (string) $o->status ),
							'date'   => str_replace( ' ', 'T', (string) $o->d ) . 'Z',
						];
					}

					$city_rows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT TRIM(t.city) AS city, COUNT(*) AS orders, COALESCE(SUM(t.total),0) AS revenue
							FROM ({$base}) t WHERE t.country = %s AND TRIM(COALESCE(t.city,'')) != ''
							GROUP BY LOWER(TRIM(t.city)) ORDER BY revenue DESC LIMIT 5",
							$country
						)
					);
					$cities = [];
					foreach ( (array) $city_rows as $c ) {
						$cities[] = [ 'city' => (string) $c->city, 'orders' => (int) $c->orders, 'revenue' => round( (float) $c->revenue, 2 ) ];
					}

					$out['country']       = $country;
					$out['top_products']  = $top_products;
					$out['recent_orders'] = $recent;
					$out['top_cities']    = $cities;
				}

				return $out;
			}
		);
	}

	/**
	 * Indexed low-stock count using wc_product_meta_lookup.
	 *
	 * @return int
	 */
	public static function get_low_stock_count(): int {
		return (int) SHOPEX_Cache::remember(
			'dash_low_stock_cnt',
			[ 'products' ],
			SHOPEX_Cache::DEFAULT_TTL,
			static function () {
				global $wpdb;
				$pml_table = $wpdb->prefix . 'wc_product_meta_lookup';
				if ( self::table_exists( $pml_table ) ) {
					return (int) $wpdb->get_var(
						"SELECT COUNT(*)
						FROM `" . esc_sql( $pml_table ) . "` l
						INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
						WHERE p.post_type IN ('product', 'product_variation')
						AND p.post_status IN ('publish', 'inherit')
						AND l.stock_quantity IS NOT NULL
						AND l.stock_quantity >= 0
						AND l.stock_quantity <= 4"
					);
				}

				return 0;
			}
		);
	}

	/**
	 * Low stock items list using indexed wc_product_meta_lookup (no CAST on postmeta).
	 *
	 * @return array
	 */
	public static function get_low_stock_items(): array {
		return SHOPEX_Cache::remember(
			'dash_low_stock',
			[ 'products' ],
			SHOPEX_Cache::DEFAULT_TTL,
			static function () {
				global $wpdb;
				$pml_table = $wpdb->prefix . 'wc_product_meta_lookup';
				if ( ! self::table_exists( $pml_table ) ) {
					return [];
				}

				$results = $wpdb->get_results(
					"SELECT
						l.product_id,
						CASE
							WHEN p.post_type = 'product_variation' AND pp.post_title IS NOT NULL
							THEN CONCAT(pp.post_title, ' - ', p.post_title)
							ELSE p.post_title
						END AS name,
						l.stock_quantity,
						l.sku,
						p.post_type AS type
					FROM `" . esc_sql( $pml_table ) . "` l
					INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
					LEFT JOIN {$wpdb->posts} pp ON pp.ID = p.post_parent AND p.post_type = 'product_variation'
					WHERE p.post_type IN ('product', 'product_variation')
					AND p.post_status IN ('publish', 'inherit')
					AND l.stock_quantity IS NOT NULL
					AND l.stock_quantity >= 0
					AND l.stock_quantity <= 4
					ORDER BY l.stock_quantity ASC
					LIMIT 10"
				);

				$items = [];
				if ( $results ) {
					foreach ( $results as $row ) {
						$items[] = [
							'product_id'     => (int) $row->product_id,
							'name'           => $row->name,
							'stock_quantity' => (int) $row->stock_quantity,
							'sku'            => $row->sku ?: '',
							'type'           => str_replace( 'product_', '', $row->type ),
						];
					}
				}
				return $items;
			}
		);
	}

	/**
	 * Top selling products via indexed wc_order_product_lookup + wc_order_stats (with SQL fallback).
	 * Never calls wc_get_orders(['limit'=>-1]).
	 *
	 * @param string $from      Start date Y-m-d.
	 * @param string $to        End date Y-m-d.
	 * @param int    $limit     Max products.
	 * @param string $range_key Cache key suffix.
	 * @return array
	 */
	public static function get_top_products( string $from, string $to, int $limit = 10, string $range_key = '' ): array {
		$limit     = max( 1, min( 50, $limit ) );
		$cache_key = 'dash_top_prod_' . ( $range_key ?: md5( $from . '_' . $to ) ) . '_' . $limit;

		return SHOPEX_Cache::remember(
			$cache_key,
			[ 'orders', 'products' ],
			SHOPEX_Cache::DEFAULT_TTL,
			static function () use ( $from, $to, $limit ) {
				global $wpdb;

				$start_date = $from . ' 00:00:00';
				$end_date   = $to . ' 23:59:59';

				$opl_table = $wpdb->prefix . 'wc_order_product_lookup';
				$os_table  = $wpdb->prefix . 'wc_order_stats';
				$pml_table = $wpdb->prefix . 'wc_product_meta_lookup';

				if ( self::table_exists( $opl_table ) && self::table_exists( $os_table ) ) {
					$rows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT
								l.product_id AS id,
								COALESCE(p.post_title, CONCAT('#', l.product_id)) AS name,
								SUM(l.product_qty) AS sales,
								SUM(l.product_net_revenue) AS revenue,
								COALESCE(pml.stock_quantity, 0) AS stock
							FROM `" . esc_sql( $opl_table ) . "` l
							INNER JOIN `" . esc_sql( $os_table ) . "` s ON l.order_id = s.order_id
							LEFT JOIN {$wpdb->posts} p ON p.ID = l.product_id
							LEFT JOIN `" . esc_sql( $pml_table ) . "` pml ON pml.product_id = l.product_id
							WHERE s.status IN ('wc-completed', 'wc-processing')
							AND s.date_created >= %s AND s.date_created <= %s
							AND l.product_id > 0
							GROUP BY l.product_id
							ORDER BY sales DESC
							LIMIT %d",
							$start_date,
							$end_date,
							$limit
						)
					);

					if ( ! empty( $rows ) ) {
						return array_map(
							static function ( $r ) {
								return [
									'id'      => (int) $r->id,
									'name'    => $r->name,
									'sales'   => (int) $r->sales,
									'revenue' => round( (float) $r->revenue, 2 ),
									'stock'   => (int) $r->stock,
								];
							},
							$rows
						);
					}
				}

				// Fallback: direct grouped SQL over order items (supports both HPOS and posts without loading WC_Order objects).
				$hpos = self::is_hpos();
				if ( $hpos ) {
					$orders_table = $wpdb->prefix . 'wc_orders';
					$rows         = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT
								CAST(oim_prod.meta_value AS UNSIGNED) AS id,
								COALESCE(p.post_title, oi.order_item_name) AS name,
								SUM(CAST(COALESCE(NULLIF(oim_qty.meta_value,''), '1') AS DECIMAL(12,2))) AS sales,
								SUM(CAST(COALESCE(NULLIF(oim_total.meta_value,''), '0') AS DECIMAL(12,2))) AS revenue,
								COALESCE(pml.stock_quantity, 0) AS stock
							FROM `" . esc_sql( $orders_table ) . "` o
							INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON o.id = oi.order_id AND oi.order_item_type = 'line_item'
							INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_prod ON oi.order_item_id = oim_prod.order_item_id AND oim_prod.meta_key = '_product_id'
							LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty ON oi.order_item_id = oim_qty.order_item_id AND oim_qty.meta_key = '_qty'
							LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_total ON oi.order_item_id = oim_total.order_item_id AND oim_total.meta_key = '_line_total'
							LEFT JOIN {$wpdb->posts} p ON p.ID = CAST(oim_prod.meta_value AS UNSIGNED)
							LEFT JOIN `" . esc_sql( $pml_table ) . "` pml ON pml.product_id = CAST(oim_prod.meta_value AS UNSIGNED)
							WHERE o.type = 'shop_order'
							AND o.status IN ('wc-completed', 'wc-processing')
							AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s
							GROUP BY CAST(oim_prod.meta_value AS UNSIGNED)
							ORDER BY sales DESC
							LIMIT %d",
							$start_date,
							$end_date,
							$limit
						)
					);
				} else {
					$rows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT
								CAST(oim_prod.meta_value AS UNSIGNED) AS id,
								COALESCE(p.post_title, oi.order_item_name) AS name,
								SUM(CAST(COALESCE(NULLIF(oim_qty.meta_value,''), '1') AS DECIMAL(12,2))) AS sales,
								SUM(CAST(COALESCE(NULLIF(oim_total.meta_value,''), '0') AS DECIMAL(12,2))) AS revenue,
								COALESCE(pml.stock_quantity, 0) AS stock
							FROM {$wpdb->posts} o
							INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON o.ID = oi.order_id AND oi.order_item_type = 'line_item'
							INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_prod ON oi.order_item_id = oim_prod.order_item_id AND oim_prod.meta_key = '_product_id'
							LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty ON oi.order_item_id = oim_qty.order_item_id AND oim_qty.meta_key = '_qty'
							LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_total ON oi.order_item_id = oim_total.order_item_id AND oim_total.meta_key = '_line_total'
							LEFT JOIN {$wpdb->posts} p ON p.ID = CAST(oim_prod.meta_value AS UNSIGNED)
							LEFT JOIN `" . esc_sql( $pml_table ) . "` pml ON pml.product_id = CAST(oim_prod.meta_value AS UNSIGNED)
							WHERE o.post_type = 'shop_order'
							AND o.post_status IN ('wc-completed', 'wc-processing')
							AND o.post_date >= %s AND o.post_date <= %s
							GROUP BY CAST(oim_prod.meta_value AS UNSIGNED)
							ORDER BY sales DESC
							LIMIT %d",
							$start_date,
							$end_date,
							$limit
						)
					);
				}

				if ( ! $rows ) {
					return [];
				}

				return array_map(
					static function ( $r ) {
						return [
							'id'      => (int) $r->id,
							'name'    => $r->name,
							'sales'   => (int) $r->sales,
							'revenue' => round( (float) $r->revenue, 2 ),
							'stock'   => (int) $r->stock,
						];
					},
					$rows
				);
			}
		);
	}

	/**
	 * Revenue time series (cached per version & range).
	 *
	 * @param string $from      Start date Y-m-d.
	 * @param string $to        End date Y-m-d.
	 * @param string $range_key Cache key suffix.
	 * @return array
	 */
	public static function get_revenue_series( string $from, string $to, string $range_key = '' ): array {
		$cache_key = 'dash_rev_' . ( $range_key ?: md5( $from . '_' . $to ) );

		return SHOPEX_Cache::remember(
			$cache_key,
			[ 'orders' ],
			SHOPEX_Cache::DEFAULT_TTL,
			static function () use ( $from, $to ) {
				global $wpdb;

				$start_date = $from . ' 00:00:00';
				$end_date   = $to . ' 23:59:59';
				$daily_data = [];

				if ( self::is_hpos() ) {
					$orders_table = $wpdb->prefix . 'wc_orders';
					$results      = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT DATE(date_created_gmt) AS date,
								COALESCE(SUM(total_amount), 0) AS revenue,
								COUNT(id) AS orders
							FROM `" . esc_sql( $orders_table ) . "`
							WHERE type = 'shop_order'
							AND status IN ('wc-completed', 'wc-processing', 'completed', 'processing')
							AND date_created_gmt >= %s AND date_created_gmt <= %s
							GROUP BY DATE(date_created_gmt)
							ORDER BY date ASC",
							$start_date,
							$end_date
						)
					);
				} else {
					$results = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT DATE(p.post_date) AS date,
								COALESCE(SUM(CAST(pm.meta_value AS DECIMAL(12,2))), 0) AS revenue,
								COUNT(DISTINCT p.ID) AS orders
							FROM {$wpdb->posts} p
							INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
							WHERE p.post_type = 'shop_order'
							AND p.post_status IN ('wc-completed', 'wc-processing')
							AND p.post_date >= %s AND p.post_date <= %s
							GROUP BY DATE(p.post_date)
							ORDER BY date ASC",
							$start_date,
							$end_date
						)
					);
				}

				if ( $results ) {
					foreach ( $results as $row ) {
						$daily_data[ $row->date ] = [
							'revenue' => round( (float) $row->revenue, 2 ),
							'orders'  => (int) $row->orders,
						];
					}
				}

				// For "All time" (very long spans), avoid filling thousands of empty days; return observed days or last 365 days max.
				$start_ts = strtotime( $from );
				$end_ts   = strtotime( $to );
				$days     = (int) round( ( $end_ts - $start_ts ) / DAY_IN_SECONDS );
				if ( $days > 400 ) {
					$series = [];
					foreach ( $daily_data as $date_str => $vals ) {
						$series[] = [
							'date'    => $date_str,
							'revenue' => $vals['revenue'],
							'orders'  => $vals['orders'],
						];
					}
					return $series;
				}

				$revenue_data = [];
				$cur          = $start_ts;
				while ( $cur <= $end_ts ) {
					$date_str       = gmdate( 'Y-m-d', $cur );
					$revenue_data[] = [
						'date'    => $date_str,
						'revenue' => $daily_data[ $date_str ]['revenue'] ?? 0,
						'orders'  => $daily_data[ $date_str ]['orders'] ?? 0,
					];
					$cur            = strtotime( '+1 day', $cur );
				}

				return $revenue_data;
			}
		);
	}

	/**
	 * Recent 5 orders for the dashboard widget (skips total COUNT query).
	 *
	 * @return array
	 */
	public static function get_recent_orders(): array {
		return SHOPEX_Cache::remember(
			'dash_recent_orders',
			[ 'orders' ],
			SHOPEX_Cache::DEFAULT_TTL,
			static function () {
				if ( ! function_exists( 'wc_get_orders' ) ) {
					return [];
				}
				$orders = wc_get_orders(
					[
						'limit'   => 5,
						'orderby' => 'date',
						'order'   => 'DESC',
						'type'    => 'shop_order',
						'return'  => 'objects',
					]
				);

				$out = [];
				foreach ( $orders as $order ) {
					if ( ! $order instanceof \WC_Order ) {
						continue;
					}
					$out[] = [
						'id'           => $order->get_id(),
						'number'       => $order->get_order_number(),
						'status'       => $order->get_status(),
						'date_created' => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
						'total'        => $order->get_total(),
						'currency'     => $order->get_currency(),
						'customer'     => [
							'name'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
							'email' => $order->get_billing_email(),
						],
					];
				}
				return $out;
			}
		);
	}

	/**
	 * Real conversion funnel from wpnts_cart_sessions & wpnts_cart_interactions.
	 * Returns empty funnel + enabled=false when cart tracking is off (no fabricated multipliers).
	 *
	 * @param string $from      Start date Y-m-d.
	 * @param string $to        End date Y-m-d.
	 * @param array  $extended  Extended stats array.
	 * @param string $range_key Cache key suffix.
	 * @return array{enabled:bool, funnel:array}
	 */
	public static function get_funnel( string $from, string $to, array $extended = [], string $range_key = '' ): array {
		$cache_key = 'dash_funnel_' . ( $range_key ?: md5( $from . '_' . $to ) );

		return SHOPEX_Cache::remember(
			$cache_key,
			[ 'orders' ],
			SHOPEX_Cache::DEFAULT_TTL,
			static function () use ( $from, $to, $extended ) {
				global $wpdb;

				$woo_settings = get_option( 'wpnts_schedules_interval_woocommerce_settings', [] );
				if ( is_string( $woo_settings ) ) {
					$decoded      = json_decode( $woo_settings, true );
					$woo_settings = is_array( $decoded ) ? $decoded : [];
				}
				$tracking_on = ! empty( $woo_settings['wooanalytics'] )
					|| ! empty( $woo_settings['cart_interactions_tracking'] )
					|| ! empty( $woo_settings['incomplete_orders_tracking'] );

				$sessions_table     = $wpdb->prefix . 'wpnts_cart_sessions';
				$interactions_table = $wpdb->prefix . 'wpnts_cart_interactions';

				if ( ! $tracking_on || ! self::table_exists( $sessions_table ) || ! self::table_exists( $interactions_table ) ) {
					return [
						'enabled' => false,
						'funnel'  => [],
					];
				}

				$start_date = $from . ' 00:00:00';
				$end_date   = $to . ' 23:59:59';

				$sessions = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(DISTINCT session_key) FROM `" . esc_sql( $sessions_table ) . "`
						WHERE last_activity >= %s AND last_activity <= %s",
						$start_date,
						$end_date
					)
				);

				$carts = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(DISTINCT session_key) FROM `" . esc_sql( $interactions_table ) . "`
						WHERE interaction_type IN ('add_to_cart', 'cart_view', 'cart_update')
						AND created_at >= %s AND created_at <= %s",
						$start_date,
						$end_date
					)
				);

				$checkouts = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(DISTINCT session_key) FROM `" . esc_sql( $interactions_table ) . "`
						WHERE interaction_type IN ('checkout_start', 'checkout_process', 'checkout_view')
						AND created_at >= %s AND created_at <= %s",
						$start_date,
						$end_date
					)
				);

				$purchases = (int) ( $extended['order_rates']['successful'] ?? $extended['total_orders'] ?? 0 );
				$top       = max( $sessions, $carts, $checkouts, $purchases, 1 );

				$funnel = [
					[
						'stage'      => __( 'Sessions', 'shop-explorer' ),
						'count'      => $sessions,
						'percentage' => $sessions > 0 ? round( ( $sessions / $top ) * 100, 1 ) : 0,
					],
					[
						'stage'      => __( 'Carts', 'shop-explorer' ),
						'count'      => $carts,
						'percentage' => $top > 0 ? round( ( $carts / $top ) * 100, 1 ) : 0,
					],
					[
						'stage'      => __( 'Checkouts', 'shop-explorer' ),
						'count'      => $checkouts,
						'percentage' => $top > 0 ? round( ( $checkouts / $top ) * 100, 1 ) : 0,
					],
					[
						'stage'      => __( 'Purchases', 'shop-explorer' ),
						'count'      => $purchases,
						'percentage' => $top > 0 ? round( ( $purchases / $top ) * 100, 1 ) : 0,
					],
				];

				return [
					'enabled' => true,
					'funnel'  => $funnel,
				];
			}
		);
	}
}
