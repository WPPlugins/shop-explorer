<?php
/**
 * Shop Explorer Customer Analytics Metrics Engine.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Analytics;

use WC_Order;
use DateTime;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_MetricsEngine {

	public const DEFAULT_PAID_STATUSES = [ 'processing', 'completed', 'on-hold' ];

	/**
	 * Get paid order statuses that count towards revenue.
	 *
	 * @return array
	 */
	public static function get_paid_statuses(): array {
		$statuses = get_option( 'shopex_analytics_paid_statuses', self::DEFAULT_PAID_STATUSES );
		return apply_filters( 'shopex_analytics_paid_statuses', (array) $statuses );
	}

	/**
	 * Run full metrics computation across all customers.
	 *
	 * @return array ['rows_processed' => int, 'duration' => float, 'errors' => array]
	 */
	public static function run_full(): array {
		$start_time = microtime( true );
		try {
			$exclusions = self::get_exclusions();
			$customer_data = self::gather_customer_order_data( $exclusions );

			if ( empty( $customer_data ) ) {
				SHOPEX_CustomerMetricsTable::truncate();
				$duration = round( microtime( true ) - $start_time, 3 );
				return [
					'rows_processed' => 0,
					'duration'       => $duration,
					'errors'         => [],
				];
			}

			// Perform RFM quintile scoring
			$scored_rows = self::compute_rfm_scores( $customer_data );

			// Auto-tagging if enabled
			$auto_tag = (bool) get_option( 'shopex_analytics_auto_tagging', false );

			$now = current_time( 'mysql' );
			$rows_to_save = [];

			foreach ( $scored_rows as $row ) {
				$row['computed_at'] = $now;
				$rows_to_save[]     = $row;

				if ( $auto_tag && ! empty( $row['user_id'] ) && ! empty( $row['rfm_segment'] ) ) {
					self::sync_customer_segment_tag( (int) $row['user_id'], $row['rfm_segment'] );
				}
			}

			// Truncate and rebuild
			SHOPEX_CustomerMetricsTable::truncate();
			$saved_count = SHOPEX_CustomerMetricsTable::bulk_upsert( $rows_to_save );

			$duration = round( microtime( true ) - $start_time, 3 );

			// Update status option
			update_option( 'shopex_analytics_status', [
				'state'       => 'idle',
				'computed_at' => $now,
				'rows'        => $saved_count,
				'duration'    => $duration,
			] );

			return [
				'rows_processed' => $saved_count,
				'duration'       => $duration,
				'errors'         => [],
			];
		} catch ( \Throwable $e ) {
			$duration = round( microtime( true ) - $start_time, 3 );
			return [
				'rows_processed' => 0,
				'duration'       => $duration,
				'errors'         => [ $e->getMessage() ],
			];
		}
	}

	/**
	 * Gather all customer order aggregates using HPOS / WC order data.
	 *
	 * @param array $exclusions
	 * @return array Keyed by customer_key
	 */
	private static function gather_customer_order_data( array $exclusions ): array {
		global $wpdb;

		$statuses = self::get_paid_statuses();
		$wc_statuses = array_map( function( $s ) {
			return 0 === strpos( $s, 'wc-' ) ? $s : 'wc-' . $s;
		}, $statuses );

		$status_placeholders = implode( ',', array_fill( 0, count( $wc_statuses ), '%s' ) );

		// Determine if HPOS is active
		$is_hpos = function_exists( 'wc_get_container' ) &&
			class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) &&
			\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		if ( $is_hpos ) {
			$orders_table    = $wpdb->prefix . 'wc_orders';
			$addresses_table = $wpdb->prefix . 'wc_order_addresses';
			$sql = "SELECT 
				o.customer_id, 
				o.billing_email, 
				CONCAT_WS(' ', NULLIF(addr.first_name, ''), NULLIF(addr.last_name, '')) as customer_name,
				o.date_created_gmt as order_date, 
				o.total_amount as order_total
			FROM {$orders_table} o
			LEFT JOIN {$addresses_table} addr ON (addr.order_id = o.id AND addr.address_type = 'billing')
			WHERE o.status IN ({$status_placeholders}) AND o.type = 'shop_order'
			ORDER BY o.date_created_gmt ASC";
			$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$wc_statuses ), ARRAY_A ); // phpcs:ignore
		} else {
			// Legacy posts table
			$posts_table = $wpdb->posts;
			$sql = "SELECT 
				p.ID as order_id, 
				p.post_date_gmt as order_date
			FROM {$posts_table} p
			WHERE p.post_type = 'shop_order' AND p.post_status IN ({$status_placeholders})
			ORDER BY p.post_date_gmt ASC";
			$order_posts = $wpdb->get_results( $wpdb->prepare( $sql, ...$wc_statuses ), ARRAY_A ); // phpcs:ignore

			$results = [];
			if ( ! empty( $order_posts ) ) {
				foreach ( $order_posts as $p ) {
					$order = wc_get_order( (int) $p['order_id'] );
					if ( ! $order ) {
						continue;
					}
					$results[] = [
						'customer_id'   => $order->get_customer_id(),
						'billing_email' => $order->get_billing_email(),
						'customer_name' => $order->get_formatted_billing_full_name(),
						'order_date'    => $p['order_date'],
						'order_total'   => $order->get_total() - $order->get_total_refunded(),
					];
				}
			}
		}

		if ( empty( $results ) ) {
			return [];
		}

		$now_ts = current_time( 'timestamp' );
		$customers = [];

		foreach ( $results as $row ) {
			$user_id = (int) ( $row['customer_id'] ?? 0 );
			$email   = strtolower( trim( $row['billing_email'] ?? '' ) );
			$name    = trim( $row['customer_name'] ?? '' );
			$spend   = floatval( $row['order_total'] ?? 0 );
			$date_str= $row['order_date'] ?? '';
			$date_ts = strtotime( $date_str );

			if ( ! $date_ts ) {
				continue;
			}

			// Exclusions check
			if ( self::is_excluded( $user_id, $email, $exclusions ) ) {
				continue;
			}

			$customer_key = $user_id > 0 ? (string) $user_id : 'guest:' . ( $email ?: 'unknown_' . md5( $name ) );

			if ( ! isset( $customers[ $customer_key ] ) ) {
				if ( empty( $name ) && $user_id > 0 ) {
					$u = get_userdata( $user_id );
					$name = $u ? $u->display_name : 'Customer #' . $user_id;
				}

				$customers[ $customer_key ] = [
					'customer_key'          => $customer_key,
					'user_id'               => $user_id,
					'email'                 => $email,
					'display_name'          => $name ?: ( $email ? explode( '@', $email )[0] : 'Guest' ),
					'first_order_date'      => $date_str,
					'last_order_date'       => $date_str,
					'order_count'           => 0,
					'total_spend'           => 0.0,
					'order_timestamps'      => [],
					'acquisition_month'     => gmdate( 'Y-m', $date_ts ),
				];
			}

			$c = &$customers[ $customer_key ];
			$c['order_count']++;
			$c['total_spend'] += max( 0, $spend );
			$c['order_timestamps'][] = $date_ts;

			if ( $date_ts > strtotime( $c['last_order_date'] ) ) {
				$c['last_order_date'] = $date_str;
			}
			if ( $date_ts < strtotime( $c['first_order_date'] ) ) {
				$c['first_order_date'] = $date_str;
				$c['acquisition_month'] = gmdate( 'Y-m', $date_ts );
			}
			if ( empty( $c['display_name'] ) && ! empty( $name ) ) {
				$c['display_name'] = $name;
			}
			if ( empty( $c['email'] ) && ! empty( $email ) ) {
				$c['email'] = $email;
			}
		}

		// Calculate AOV, days since last order, and predicted next order date
		foreach ( $customers as &$c ) {
			$c['aov'] = $c['order_count'] > 0 ? round( $c['total_spend'] / $c['order_count'], 4 ) : 0;
			$last_ts = strtotime( $c['last_order_date'] );
			$c['days_since_last_order'] = max( 0, (int) floor( ( $now_ts - $last_ts ) / 86400 ) );

			// Inter-order interval prediction
			$c['predicted_next_order_date'] = self::predict_next_order_date( $c['order_timestamps'], $last_ts );
			unset( $c['order_timestamps'] );
		}

		return $customers;
	}

	/**
	 * Compute RFM scores using quintiles across the dataset.
	 *
	 * @param array $customers
	 * @return array
	 */
	public static function compute_rfm_scores( array $customers ): array {
		$n = count( $customers );
		if ( 0 === $n ) {
			return [];
		}

		// 1. Recency: lower days_since_last_order = better (Score 5)
		$by_recency = array_values( $customers );
		usort( $by_recency, function( $a, $b ) {
			return $a['days_since_last_order'] <=> $b['days_since_last_order'];
		} );
		$r_scores = self::assign_quintiles( $by_recency, 'days_since_last_order', true );

		// 2. Frequency: higher order_count = better (Score 5)
		$by_frequency = array_values( $customers );
		usort( $by_frequency, function( $a, $b ) {
			return $b['order_count'] <=> $a['order_count'];
		} );
		$f_scores = self::assign_quintiles( $by_frequency, 'order_count', false );

		// 3. Monetary: higher total_spend = better (Score 5)
		$by_monetary = array_values( $customers );
		usort( $by_monetary, function( $a, $b ) {
			return $b['total_spend'] <=> $a['total_spend'];
		} );
		$m_scores = self::assign_quintiles( $by_monetary, 'total_spend', false );

		// Combine and determine segment
		foreach ( $customers as $k => &$c ) {
			$r = $r_scores[ $k ] ?? 3;
			$f = $f_scores[ $k ] ?? 3;
			$m = $m_scores[ $k ] ?? 3;

			$c['rfm_r']       = $r;
			$c['rfm_f']       = $f;
			$c['rfm_m']       = $m;
			$c['rfm_segment'] = self::determine_rfm_segment( $r, $f, $m );
		}

		return array_values( $customers );
	}

	/**
	 * Assign quintile scores (1 to 5).
	 *
	 * @param array  $sorted_items
	 * @param string $key
	 * @param bool   $lower_is_better If true, lowest value gets 5; if false, highest gets 5.
	 * @return array Keyed by customer_key => int (1..5)
	 */
	private static function assign_quintiles( array $sorted_items, string $key, bool $lower_is_better ): array {
		$n = count( $sorted_items );
		$scores = [];

		if ( $n < 5 ) {
			// Handle tiny datasets gracefully
			foreach ( $sorted_items as $idx => $item ) {
				$score = $lower_is_better ? ( 5 - $idx ) : ( 5 - $idx );
				$scores[ $item['customer_key'] ] = max( 1, min( 5, $score ) );
			}
			return $scores;
		}

		// Divide into 5 equal buckets
		$bucket_size = $n / 5;

		foreach ( $sorted_items as $idx => $item ) {
			$bucket = (int) floor( $idx / $bucket_size );
			$bucket = min( 4, $bucket );

			$score = $lower_is_better ? ( 5 - $bucket ) : ( 5 - $bucket );
			$scores[ $item['customer_key'] ] = max( 1, min( 5, $score ) );
		}

		// Adjust ties at boundaries: items with identical values get identical score
		$prev_val   = null;
		$prev_score = null;

		foreach ( $sorted_items as $item ) {
			$val = $item[ $key ];
			$k   = $item['customer_key'];

			if ( null !== $prev_val && $val == $prev_val ) { // phpcs:ignore WordPress.PHP.StrictComparisons.LooseComparison
				$scores[ $k ] = $prev_score;
			} else {
				$prev_val   = $val;
				$prev_score = $scores[ $k ];
			}
		}

		return $scores;
	}

	/**
	 * Map R, F, M quintiles to one of 10 standard e-commerce segments.
	 *
	 * @param int $r
	 * @param int $f
	 * @param int $m
	 * @return string
	 */
	public static function determine_rfm_segment( int $r, int $f, int $m ): string {
		$fm = ( $f + $m ) / 2;

		if ( $r >= 4 && $fm >= 4 ) {
			return 'Champions';
		}
		if ( $r >= 3 && $fm >= 3 ) {
			return 'Loyal Customers';
		}
		if ( $r >= 4 && $fm < 3 && $f > 1 ) {
			return 'Potential Loyalist';
		}
		if ( $r >= 4 && 1 === $f ) {
			return 'New Customers';
		}
		if ( $r <= 2 && $fm >= 4 ) {
			return "Can't Lose Them";
		}
		if ( $r <= 2 && $fm >= 2.5 ) {
			return 'At Risk';
		}
		if ( $r <= 2 && $fm < 2 && $fm >= 1.5 ) {
			return 'About to Sleep';
		}
		if ( $r >= 2 && $r <= 3 && $fm >= 2 && $fm <= 3 ) {
			return 'Need Attention';
		}
		if ( $r <= 2 && $fm <= 1.5 && $r > 1 ) {
			return 'Hibernating';
		}
		return 'Lost';
	}

	/**
	 * Segment metadata definitions and colors.
	 *
	 * @return array
	 */
	public static function get_segment_definitions(): array {
		return [
			'Champions'          => [
				'color'       => '#10b981', // emerald
				'description' => 'Bought recently, buy often and spend the most! Reward them with early access and VIP perks.',
			],
			'Loyal Customers'    => [
				'color'       => '#06b6d4', // cyan
				'description' => 'Spend good money and order regularly. Responsive to promotions and cross-selling.',
			],
			'Potential Loyalist' => [
				'color'       => '#3b82f6', // blue
				'description' => 'Recent customers with average frequency. Offer membership or loyalty rewards to boost engagement.',
			],
			'New Customers'      => [
				'color'       => '#8b5cf6', // purple
				'description' => 'Placed their first order recently. Provide great onboarding and a welcome coupon for a 2nd order.',
			],
			'Promising'          => [
				'color'       => '#ec4899', // pink
				'description' => 'Recent buyers but haven’t spent much. Create brand awareness and introduce best-sellers.',
			],
			'Need Attention'     => [
				'color'       => '#f59e0b', // amber
				'description' => 'Above average recency, frequency and monetary values. Might slip away if not nurtured.',
			],
			'About to Sleep'     => [
				'color'       => '#ea580c', // orange
				'description' => 'Below average recency and frequency. Will be lost if not reactivated soon with attractive deals.',
			],
			'At Risk'            => [
				'color'       => '#ef4444', // red
				'description' => 'Purchased often and spent big, but haven’t returned in a long time. Send personalized re-engagement campaigns.',
			],
			"Can't Lose Them"    => [
				'color'       => '#b91c1c', // dark red
				'description' => 'Used to be top spenders but have not ordered in months. Reach out with personal outreach or VIP incentives.',
			],
			'Hibernating'        => [
				'color'       => '#64748b', // slate
				'description' => 'Low spenders who haven’t purchased in a while. Offer relevant steep discounts or clearance promotions.',
			],
			'Lost'               => [
				'color'       => '#94a3b8', // light slate
				'description' => 'Lowest recency, frequency and monetary scores. Revive with aggressive win-back campaigns or ignore.',
			],
		];
	}

	/**
	 * Predict the next order date based on median inter-order gap.
	 *
	 * @param array $timestamps
	 * @param int   $last_ts
	 * @return string|null
	 */
	private static function predict_next_order_date( array $timestamps, int $last_ts ): ?string {
		if ( count( $timestamps ) < 2 ) {
			return null;
		}

		sort( $timestamps );
		$intervals = [];
		for ( $i = 1; $i < count( $timestamps ); $i++ ) {
			$intervals[] = $timestamps[ $i ] - $timestamps[ $i - 1 ];
		}

		sort( $intervals );
		$mid = (int) floor( count( $intervals ) / 2 );
		$median_interval = $intervals[ $mid ];

		// Minimum reasonable gap 2 days
		if ( $median_interval < 172800 ) {
			$median_interval = 172800;
		}

		$predicted_ts = $last_ts + $median_interval;
		return gmdate( 'Y-m-d H:i:s', $predicted_ts );
	}

	/**
	 * Compute Cohort retention heatmap matrix.
	 *
	 * @param int $window_months 6, 12, or 24
	 * @return array
	 */
	public static function compute_cohort_matrix( int $window_months = 12 ): array {
		global $wpdb;
		$table_name = SHOPEX_CustomerMetricsTable::get_table_name();

		$cutoff_month = gmdate( 'Y-m', strtotime( "-{$window_months} months" ) );

		// Fetch all metrics rows with acquisition month
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT customer_key, user_id, email, acquisition_month FROM {$table_name}
				WHERE acquisition_month >= %s AND acquisition_month != ''
				ORDER BY acquisition_month ASC", // phpcs:ignore
				$cutoff_month
			),
			ARRAY_A
		);

		// Fallback to all cohorts if cutoff filtered out all historical data
		if ( empty( $rows ) ) {
			$rows = $wpdb->get_results(
				"SELECT customer_key, user_id, email, acquisition_month FROM {$table_name}
				WHERE acquisition_month != ''
				ORDER BY acquisition_month ASC",
				ARRAY_A
			);
		}

		// Auto compute if metrics table is completely fresh
		if ( empty( $rows ) ) {
			try {
				self::run_full();
				$rows = $wpdb->get_results(
					"SELECT customer_key, user_id, email, acquisition_month FROM {$table_name}
					WHERE acquisition_month != ''
					ORDER BY acquisition_month ASC",
					ARRAY_A
				);
			} catch ( \Throwable $e ) {
				// Keep empty on error
			}
		}

		if ( empty( $rows ) ) {
			return [
				'cohorts'                 => [],
				'matrix'                  => [],
				'max_offset'              => 0,
				'avg_retention_by_offset' => [],
			];
		}

		// Group customers by cohort
		$cohort_members = [];
		$customer_map   = [];
		foreach ( $rows as $r ) {
			$month = $r['acquisition_month'];
			$cohort_members[ $month ][] = $r['customer_key'];
			$customer_map[ $r['customer_key'] ] = [
				'user_id' => (int) $r['user_id'],
				'email'   => $r['email'],
			];
		}

		// For each cohort, calculate retention per month offset M+0, M+1, ...
		$statuses = self::get_paid_statuses();
		$wc_statuses = array_map( function( $s ) {
			return 0 === strpos( $s, 'wc-' ) ? $s : 'wc-' . $s;
		}, $statuses );
		$status_placeholders = implode( ',', array_fill( 0, count( $wc_statuses ), '%s' ) );

		$orders_table = $wpdb->prefix . 'wc_orders';
		$is_hpos = function_exists( 'wc_get_container' ) &&
			class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) &&
			\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		// Fetch order dates per customer
		if ( $is_hpos ) {
			$addresses_table = $wpdb->prefix . 'wc_order_addresses';
			$order_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT o.customer_id, COALESCE(o.billing_email, addr.email) as billing_email, DATE_FORMAT(o.date_created_gmt, '%%Y-%%m') as order_month
					FROM {$orders_table} o
					LEFT JOIN {$addresses_table} addr ON (addr.order_id = o.id AND addr.address_type = 'billing')
					WHERE o.status IN ({$status_placeholders}) AND o.type = 'shop_order'
					ORDER BY o.date_created_gmt ASC", // phpcs:ignore
					...$wc_statuses
				),
				ARRAY_A
			);
		} else {
			$order_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT 
						p.ID,
						DATE_FORMAT(p.post_date_gmt, '%%Y-%%m') as order_month
					FROM {$wpdb->posts} p
					WHERE p.post_type = 'shop_order' AND p.post_status IN ({$status_placeholders})
					ORDER BY p.post_date_gmt ASC", // phpcs:ignore
					...$wc_statuses
				),
				ARRAY_A
			);
			foreach ( $order_rows as &$or ) {
				$o = wc_get_order( (int) $or['ID'] );
				$or['customer_id']   = $o ? $o->get_customer_id() : 0;
				$or['billing_email'] = $o ? $o->get_billing_email() : '';
			}
		}

		// Map active customer keys per month
		$active_by_month = [];
		foreach ( $order_rows as $or ) {
			$uid = (int) ( $or['customer_id'] ?? 0 );
			$em  = strtolower( trim( $or['billing_email'] ?? '' ) );
			$k   = $uid > 0 ? (string) $uid : 'guest:' . $em;
			$m   = $or['order_month'];
			$active_by_month[ $m ][ $k ] = true;
		}

		$cohorts_output = [];
		$offset_totals  = [];
		$offset_counts  = [];
		$current_month  = gmdate( 'Y-m' );
		$max_offset     = min( $window_months - 1, 11 );

		foreach ( $cohort_members as $cohort_month => $members ) {
			$size = count( $members );
			if ( 0 === $size ) {
				continue;
			}

			$retention_data = [];
			$c_date = DateTime::createFromFormat( 'Y-m-d', $cohort_month . '-01' );

			for ( $offset = 0; $offset <= $max_offset; $offset++ ) {
				$target_date = clone $c_date;
				if ( $offset > 0 ) {
					$target_date->modify( "+{$offset} months" );
				}
				$target_month = $target_date->format( 'Y-m' );

				if ( $target_month > $current_month ) {
					// Future month: render as null
					$retention_data[] = null;
					continue;
				}

				// Count members who placed an order in target_month
				$active_count = 0;
				if ( isset( $active_by_month[ $target_month ] ) ) {
					foreach ( $members as $m_key ) {
						if ( isset( $active_by_month[ $target_month ][ $m_key ] ) ) {
							$active_count++;
						}
					}
				}

				$pct = round( ( $active_count / $size ) * 100, 1 );
				$retention_data[] = [
					'offset' => $offset,
					'month'  => $target_month,
					'count'  => $active_count,
					'pct'    => $pct,
				];

				if ( ! isset( $offset_totals[ $offset ] ) ) {
					$offset_totals[ $offset ] = 0;
					$offset_counts[ $offset ] = 0;
				}
				$offset_totals[ $offset ] += $pct;
				$offset_counts[ $offset ]++;
			}

			$cohorts_output[] = [
				'month'        => $cohort_month,
				'cohort_month' => $cohort_month,
				'size'         => $size,
				'retention'    => $retention_data,
			];
		}

		// Calculate average retention by month offset
		$avg_by_offset = [];
		for ( $i = 0; $i <= $max_offset; $i++ ) {
			if ( ! empty( $offset_counts[ $i ] ) ) {
				$avg_by_offset[] = [
					'offset' => 'M+' . $i,
					'pct'    => round( $offset_totals[ $i ] / $offset_counts[ $i ], 1 ),
				];
			}
		}

		return [
			'matrix'                  => $cohorts_output,
			'cohorts'                 => $cohorts_output,
			'max_offset'              => $max_offset,
			'avg_retention_by_offset' => $avg_by_offset,
		];
	}

	/**
	 * Compute adaptive LTV distribution histogram and Pareto revenue concentration.
	 *
	 * @return array
	 */
	public static function compute_ltv_distribution(): array {
		global $wpdb;
		$table_name = SHOPEX_CustomerMetricsTable::get_table_name();

		$spends = $wpdb->get_col( "SELECT total_spend FROM {$table_name} WHERE total_spend > 0 ORDER BY total_spend ASC" ); // phpcs:ignore
		$n = count( $spends );

		if ( 0 === $n ) {
			return [
				'histogram'         => [],
				'brackets'          => [],
				'pareto'            => [],
				'pareto_percentage' => 80,
				'top_20_revenue'    => 0,
				'top_customers'     => [],
			];
		}

		// Convert to floats
		$spends = array_map( 'floatval', $spends );
		$min = $spends[0];
		$max = $spends[ $n - 1 ];

		// Quantile-based brackets (5 brackets)
		$num_brackets = min( 5, $n );
		$bracket_points = [];

		for ( $i = 1; $i < $num_brackets; $i++ ) {
			$idx = (int) floor( ( $n / $num_brackets ) * $i );
			$bracket_points[] = round( $spends[ $idx ], 0 );
		}
		$bracket_points = array_values( array_unique( $bracket_points ) );

		// Build histogram brackets
		$brackets = [];
		$prev_point = 0;

		foreach ( $bracket_points as $pt ) {
			$brackets[] = [
				'min'   => $prev_point,
				'max'   => $pt,
				'label' => sprintf( '%s – %s', number_format_i18n( $prev_point ), number_format_i18n( $pt ) ),
				'count' => 0,
			];
			$prev_point = $pt;
		}

		$brackets[] = [
			'min'   => $prev_point,
			'max'   => $max,
			'label' => sprintf( '%s+', number_format_i18n( $prev_point ) ),
			'count' => 0,
		];

		foreach ( $spends as $s ) {
			$assigned = false;
			foreach ( $brackets as &$b ) {
				if ( $s >= $b['min'] && ( $s < $b['max'] || $b['max'] === $max ) ) {
					$b['count']++;
					$assigned = true;
					break;
				}
			}
			if ( ! $assigned && ! empty( $brackets ) ) {
				$brackets[ count( $brackets ) - 1 ]['count']++;
			}
		}

		foreach ( $brackets as &$b ) {
			$b['pct'] = round( ( $b['count'] / $n ) * 100, 1 );
		}

		// Pareto analysis: sort DESC
		$desc_spends = array_reverse( $spends );
		$total_rev   = array_sum( $desc_spends );
		$pareto      = [];

		if ( $total_rev > 0 ) {
			$step = max( 1, (int) floor( $n / 10 ) );
			$cumulative_spend = 0;

			for ( $i = 0; $i < $n; $i++ ) {
				$cumulative_spend += $desc_spends[ $i ];
				if ( 0 === ( ( $i + 1 ) % $step ) || $i === $n - 1 ) {
					$cust_pct = round( ( ( $i + 1 ) / $n ) * 100, 1 );
					$rev_pct  = round( ( $cumulative_spend / $total_rev ) * 100, 1 );
					$pareto[] = [
						'customers_pct' => $cust_pct,
						'revenue_pct'   => $rev_pct,
					];
				}
			}
		}

		// Top 20% Pareto metrics
		$top_20_count = max( 1, (int) round( $n * 0.20 ) );
		$top_20_rev   = array_sum( array_slice( $desc_spends, 0, $top_20_count ) );
		$pareto_pct   = $total_rev > 0 ? round( ( $top_20_rev / $total_rev ) * 100, 1 ) : 80.0;

		$top_customers = SHOPEX_CustomerMetricsTable::get_all( [], 1, 10, 'total_spend', 'DESC' );
		foreach ( $top_customers as &$tc ) {
			$tc['name']                 = ! empty( $tc['display_name'] ) ? $tc['display_name'] : ( $tc['email'] ?: 'Customer' );
			$tc['orders_count']         = (int) ( $tc['order_count'] ?? 0 );
			$tc['total_spent']          = (float) ( $tc['total_spend'] ?? 0 );
			$tc['predicted_next_order'] = ! empty( $tc['predicted_next_order_date'] ) ? substr( $tc['predicted_next_order_date'], 0, 10 ) : 'N/A';
		}

		return [
			'histogram'         => $brackets,
			'brackets'          => $brackets,
			'pareto'            => $pareto,
			'pareto_percentage' => $pareto_pct,
			'top_20_revenue'    => round( $top_20_rev, 2 ),
			'top_customers'     => $top_customers,
		];
	}

	/**
	 * Generate plain language insights for the insight strip.
	 *
	 * @return array
	 */
	public static function generate_insights(): array {
		global $wpdb;
		$table_name = SHOPEX_CustomerMetricsTable::get_table_name();

		$summary = SHOPEX_CustomerMetricsTable::get_summary();
		if ( 0 === $summary['total_customers'] ) {
			return [];
		}

		$insights = [];

		// 1. Pareto Insight (Top 10% or Top 20% concentration)
		$top_10_count = max( 1, (int) ceil( $summary['total_customers'] * 0.1 ) );
		$top_rev = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(total_spend) FROM (SELECT total_spend FROM {$table_name} ORDER BY total_spend DESC LIMIT %d) as top_custs", // phpcs:ignore
				$top_10_count
			)
		);

		if ( $summary['total_ltv'] > 0 && $top_rev > 0 ) {
			$top_pct = round( ( $top_rev / $summary['total_ltv'] ) * 100, 0 );
			$insights[] = [
				'tab'  => 'ltv',
				'type' => 'pareto',
				'text' => sprintf( __( 'Your top 10%% of customers generate %d%% of lifetime revenue.', 'shop-explorer' ), $top_pct ),
			];
		}

		// 2. Largest RFM Segment Insight
		$largest_segment = $wpdb->get_row(
			"SELECT rfm_segment, COUNT(*) as cnt FROM {$table_name} GROUP BY rfm_segment ORDER BY cnt DESC LIMIT 1", // phpcs:ignore
			ARRAY_A
		);

		if ( $largest_segment && ! empty( $largest_segment['rfm_segment'] ) ) {
			$seg_name = $largest_segment['rfm_segment'];
			$seg_cnt  = (int) $largest_segment['cnt'];
			$seg_pct  = round( ( $seg_cnt / $summary['total_customers'] ) * 100, 1 );

			if ( in_array( $seg_name, [ 'Need Attention', 'At Risk', 'About to Sleep' ], true ) ) {
				$insights[] = [
					'tab'  => 'rfm',
					'type' => 'opportunity',
					'text' => sprintf( __( '"%s" is your largest segment at %s%% (%d customers) — a prime target for a win-back campaign.', 'shop-explorer' ), $seg_name, $seg_pct, $seg_cnt ),
				];
			} else {
				$insights[] = [
					'tab'  => 'rfm',
					'type' => 'status',
					'text' => sprintf( __( '"%s" represents %s%% (%d customers) of your customer base.', 'shop-explorer' ), $seg_name, $seg_pct, $seg_cnt ),
				];
			}
		}

		// 3. Cohort Retention Insight (Month 1 average)
		$cohort_data = self::compute_cohort_matrix( 12 );
		if ( ! empty( $cohort_data['avg_retention_by_offset'] ) && count( $cohort_data['avg_retention_by_offset'] ) > 1 ) {
			$m1_pct = $cohort_data['avg_retention_by_offset'][1]['pct'] ?? 0;
			$insights[] = [
				'tab'  => 'cohort',
				'type' => 'retention',
				'text' => sprintf( __( 'Average Month 1 retention across cohorts is %s%%.', 'shop-explorer' ), $m1_pct ),
			];
		}

		return $insights;
	}

	/**
	 * Get exclusion settings.
	 *
	 * @return array ['user_ids' => array, 'emails' => array, 'roles' => array]
	 */
	public static function get_exclusions(): array {
		$default = [
			'user_ids' => [],
			'emails'   => [],
			'roles'    => [ 'administrator' ],
		];
		$stored = get_option( 'shopex_analytics_exclusions', $default );
		return wp_parse_args( (array) $stored, $default );
	}

	/**
	 * Check if a customer matches exclusion criteria.
	 *
	 * @param int    $user_id
	 * @param string $email
	 * @param array  $exclusions
	 * @return bool
	 */
	public static function is_excluded( int $user_id, string $email, array $exclusions ): bool {
		// Check user ID
		if ( $user_id > 0 && ! empty( $exclusions['user_ids'] ) ) {
			if ( in_array( $user_id, array_map( 'absint', (array) $exclusions['user_ids'] ), true ) ) {
				return true;
			}
		}

		// Check email
		if ( ! empty( $email ) && ! empty( $exclusions['emails'] ) ) {
			$email_clean = strtolower( trim( $email ) );
			foreach ( (array) $exclusions['emails'] as $ex_email ) {
				if ( strtolower( trim( $ex_email ) ) === $email_clean ) {
					return true;
				}
			}
		}

		// Check roles if user_id > 0
		if ( $user_id > 0 && ! empty( $exclusions['roles'] ) ) {
			$user = get_userdata( $user_id );
			if ( $user && ! empty( $user->roles ) ) {
				foreach ( (array) $exclusions['roles'] as $ex_role ) {
					if ( in_array( $ex_role, $user->roles, true ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * Sync customer's RFM segment into Customer Tagger usermeta if available.
	 *
	 * @param int    $user_id
	 * @param string $segment_name
	 */
	public static function sync_customer_segment_tag( int $user_id, string $segment_name ): void {
		if ( ! $user_id || empty( $segment_name ) ) {
			return;
		}

		$tag_slug = 'rfm-' . sanitize_title( $segment_name );
		$existing_tags = get_user_meta( $user_id, '_se_customer_tags_auto', true );
		$tags_arr = is_array( $existing_tags ) ? $existing_tags : [];

		// Remove any existing RFM tags
		$clean_tags = array_filter( $tags_arr, function( $t ) {
			return 0 !== strpos( $t, 'rfm-' );
		} );

		$clean_tags[] = $tag_slug;
		update_user_meta( $user_id, '_se_customer_tags_auto', array_values( array_unique( $clean_tags ) ) );
	}
}
