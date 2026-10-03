<?php
/**
 * Shop Explorer Customer Analytics REST Controller.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Analytics;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_AnalyticsController {

	public const NAMESPACE = 'shop-explorer/v1';

	/**
	 * Register REST routes.
	 */
	public function register_routes(): void {
		// Summary
		register_rest_route( self::NAMESPACE, '/analytics/summary', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_summary' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// LTV distribution & Pareto
		register_rest_route( self::NAMESPACE, '/analytics/ltv-distribution', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_ltv_distribution' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Customers metrics list
		register_rest_route( self::NAMESPACE, '/analytics/customers', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_customers' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// RFM Summary & Definitions
		register_rest_route( self::NAMESPACE, '/analytics/rfm-summary', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_rfm_summary' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// RFM Segment members
		register_rest_route( self::NAMESPACE, '/analytics/rfm-segment', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_rfm_segment_members' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( self::NAMESPACE, '/analytics/rfm-segment/(?P<segment>[^/]+)', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_rfm_segment_members' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Cohort Matrix
		register_rest_route( self::NAMESPACE, '/analytics/cohort', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_cohort_matrix' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Recompute
		register_rest_route( self::NAMESPACE, '/analytics/recompute', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'trigger_recompute' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Recompute status
		register_rest_route( self::NAMESPACE, '/analytics/recompute/status', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_recompute_status' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Exclusions
		register_rest_route( self::NAMESPACE, '/analytics/exclusions', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_exclusions' ],
				'permission_callback' => [ $this, 'check_permission' ],
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'save_exclusions' ],
				'permission_callback' => [ $this, 'check_permission' ],
			],
		] );

		// Insights
		register_rest_route( self::NAMESPACE, '/analytics/insights', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_insights' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// CSV Exports
		register_rest_route( self::NAMESPACE, '/analytics/export/customers', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'export_customers_csv' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( self::NAMESPACE, '/analytics/export/cohort', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'export_cohort_csv' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function check_permission(): bool {
		return current_user_can( 'se_view_customer_analytics' ) ||
			current_user_can( 'manage_woocommerce' ) ||
			current_user_can( 'manage_options' );
	}

	/**
	 * GET /analytics/summary
	 */
	public function get_summary(): WP_REST_Response {
		$summary = SHOPEX_CustomerMetricsTable::get_summary();
		if ( 0 === (int) ( $summary['total_customers'] ?? 0 ) ) {
			try {
				SHOPEX_MetricsEngine::run_full();
				$summary = SHOPEX_CustomerMetricsTable::get_summary();
			} catch ( \Throwable $e ) {
				// Keep current summary on error
			}
		}

		$status = SHOPEX_MetricsScheduler::get_status();
		$summary['status'] = $status;

		return rest_ensure_response( array_merge( [
			'success' => true,
			'summary' => $summary,
		], $summary ) );
	}

	/**
	 * GET /analytics/ltv-distribution
	 */
	public function get_ltv_distribution(): WP_REST_Response {
		$data = SHOPEX_MetricsEngine::compute_ltv_distribution();
		return rest_ensure_response( array_merge( [ 'success' => true ], $data ) );
	}

	/**
	 * GET /analytics/customers
	 */
	public function get_customers( WP_REST_Request $request ): WP_REST_Response {
		$page     = max( 1, absint( $request->get_param( 'page' ) ?: 1 ) );
		$per_page = min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?: 20 ) ) );
		$search   = sanitize_text_field( $request->get_param( 'search' ) ?: '' );
		$sort_by  = sanitize_text_field( $request->get_param( 'sort_by' ) ?: 'total_spend' );
		$sort_dir = sanitize_text_field( $request->get_param( 'sort_dir' ) ?: 'DESC' );
		$segment  = sanitize_text_field( $request->get_param( 'segment' ) ?: '' );

		$filters = [];
		if ( ! empty( $search ) ) {
			$filters['search'] = $search;
		}
		if ( ! empty( $segment ) && 'all' !== $segment ) {
			$filters['segment'] = $segment;
		}

		$total = SHOPEX_CustomerMetricsTable::get_count( $filters );
		$rows  = SHOPEX_CustomerMetricsTable::get_all( $filters, $page, $per_page, $sort_by, $sort_dir );

		$now_ts = current_time( 'timestamp' );
		foreach ( $rows as &$r ) {
			$r['is_overdue'] = false;
			if ( ! empty( $r['predicted_next_order_date'] ) ) {
				$pred_ts = strtotime( $r['predicted_next_order_date'] );
				if ( $pred_ts && $now_ts > $pred_ts ) {
					$r['is_overdue'] = true;
				}
			}
		}

		return rest_ensure_response( [
			'success'     => true,
			'customers'   => $rows,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => ceil( $total / $per_page ),
		] );
	}

	/**
	 * GET /analytics/rfm-summary
	 */
	public function get_rfm_summary(): WP_REST_Response {
		global $wpdb;
		$table_name = SHOPEX_CustomerMetricsTable::get_table_name();

		$raw = $wpdb->get_results(
			"SELECT 
				rfm_segment as segment, 
				COUNT(*) as count, 
				COALESCE(AVG(total_spend), 0) as avg_ltv, 
				COALESCE(AVG(order_count), 0) as avg_orders,
				COALESCE(AVG(days_since_last_order), 0) as avg_recency_days
			FROM {$table_name} 
			WHERE rfm_segment != '' 
			GROUP BY rfm_segment",
			ARRAY_A
		); // phpcs:ignore

		$definitions = SHOPEX_MetricsEngine::get_segment_definitions();
		$total_customers = SHOPEX_CustomerMetricsTable::get_count();

		$data_map = [];
		if ( ! empty( $raw ) ) {
			foreach ( $raw as $r ) {
				$data_map[ $r['segment'] ] = $r;
			}
		}

		$segments = [];
		foreach ( $definitions as $seg_name => $meta ) {
			$found = $data_map[ $seg_name ] ?? null;
			$count = $found ? (int) $found['count'] : 0;
			$pct   = ( $total_customers > 0 && $count > 0 ) ? round( ( $count / $total_customers ) * 100, 1 ) : 0;

			$segments[] = [
				'name'               => $seg_name,
				'segment'            => $seg_name,
				'count'              => $count,
				'pct'                => $pct,
				'share_percentage'   => $pct,
				'total_revenue'      => $found ? round( (float) $found['avg_ltv'] * $count, 2 ) : 0,
				'avg_ltv'            => $found ? round( (float) $found['avg_ltv'], 2 ) : 0,
				'avg_spend'          => $found ? round( (float) $found['avg_ltv'], 2 ) : 0,
				'avg_orders'         => $found ? round( (float) $found['avg_orders'], 1 ) : 0,
				'avg_recency_days'   => $found ? round( (float) $found['avg_recency_days'], 0 ) : 0,
				'avg_recency'        => $found ? round( (float) $found['avg_recency_days'], 0 ) : 0,
				'color'              => $meta['color'] ?? '#0d9488',
				'icon'               => $meta['icon'] ?? '🏷️',
				'description'        => $meta['description'] ?? '',
			];
		}

		return rest_ensure_response( [
			'success'         => true,
			'segments'        => $segments,
			'total_customers' => $total_customers,
		] );
	}

	/**
	 * GET /analytics/rfm-segment
	 */
	public function get_rfm_segment_members( WP_REST_Request $request ): WP_REST_Response {
		$raw_segment = $request->get_param( 'segment' ) ?: '';
		$segment     = sanitize_text_field( urldecode( $raw_segment ) );
		$page        = max( 1, absint( $request->get_param( 'page' ) ?: 1 ) );
		$per_page    = min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?: 20 ) ) );
		$search      = sanitize_text_field( $request->get_param( 'search' ) ?: '' );

		$filters = [ 'segment' => $segment ];
		if ( ! empty( $search ) ) {
			$filters['search'] = $search;
		}

		$total = SHOPEX_CustomerMetricsTable::get_count( $filters );
		$rows  = SHOPEX_CustomerMetricsTable::get_all( $filters, $page, $per_page, 'total_spend', 'DESC' );

		$formatted = array_map( function( $r ) {
			$pred = ! empty( $r['predicted_next_order_date'] ) ? substr( $r['predicted_next_order_date'], 0, 10 ) : 'N/A';
			$name = ! empty( $r['display_name'] ) ? $r['display_name'] : ( $r['email'] ?: 'Customer' );
			return [
				'id'                        => $r['id'] ?? null,
				'user_id'                   => $r['user_id'] ?? null,
				'email'                     => $r['email'] ?? '',
				'name'                      => $name,
				'display_name'              => $name,
				'orders_count'              => (int) ( $r['order_count'] ?? 0 ),
				'order_count'               => (int) ( $r['order_count'] ?? 0 ),
				'total_spend'               => (float) ( $r['total_spend'] ?? 0 ),
				'total_spent'               => (float) ( $r['total_spend'] ?? 0 ),
				'aov'                       => (float) ( $r['aov'] ?? 0 ),
				'last_order_date'           => $r['last_order_date'] ?? '',
				'predicted_next_order'      => $pred,
				'predicted_next_order_date' => $pred,
				'rfm_segment'               => $r['rfm_segment'] ?? '',
			];
		}, $rows );

		return rest_ensure_response( [
			'success'     => true,
			'segment'     => $segment,
			'customers'   => $formatted,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => ceil( $total / $per_page ),
		] );
	}

	/**
	 * GET /analytics/cohort
	 */
	public function get_cohort_matrix( WP_REST_Request $request ): WP_REST_Response {
		$window = absint( $request->get_param( 'window' ) ?: ( $request->get_param( 'months' ) ?: 12 ) );
		if ( ! in_array( $window, [ 6, 12, 24 ], true ) ) {
			$window = 12;
		}

		$raw_data = SHOPEX_MetricsEngine::compute_cohort_matrix( $window );
		$cohorts  = $raw_data['cohorts'] ?? ( $raw_data['matrix'] ?? [] );

		$matrix = [];
		foreach ( $cohorts as $c_row ) {
			$retention_rates = [];
			foreach ( (array) ( $c_row['retention'] ?? [] ) as $r_val ) {
				if ( is_array( $r_val ) ) {
					$retention_rates[] = isset( $r_val['pct'] ) ? (float) $r_val['pct'] : 0.0;
				} elseif ( is_numeric( $r_val ) ) {
					$retention_rates[] = (float) $r_val;
				} else {
					$retention_rates[] = null;
				}
			}
			$matrix[] = [
				'month'        => $c_row['cohort_month'] ?? ( $c_row['month'] ?? '' ),
				'cohort_month' => $c_row['cohort_month'] ?? ( $c_row['month'] ?? '' ),
				'size'         => (int) ( $c_row['size'] ?? 0 ),
				'retention'    => $retention_rates,
			];
		}

		return rest_ensure_response( [
			'success'                 => true,
			'matrix'                  => $matrix,
			'cohorts'                 => $matrix,
			'max_offset'              => $raw_data['max_offset'] ?? 0,
			'avg_retention_by_offset' => $raw_data['avg_retention_by_offset'] ?? [],
			'window'                  => $window,
		] );
	}

	/**
	 * POST /analytics/recompute
	 */
	public function trigger_recompute(): WP_REST_Response {
		try {
			$result = SHOPEX_MetricsScheduler::start_recompute();
			return rest_ensure_response( $result );
		} catch ( \Throwable $e ) {
			return rest_ensure_response( [
				'success' => false,
				'message' => $e->getMessage(),
			] );
		}
	}

	/**
	 * GET /analytics/recompute/status
	 */
	public function get_recompute_status(): WP_REST_Response {
		$status = SHOPEX_MetricsScheduler::get_status();
		return rest_ensure_response( [
			'success' => true,
			'status'  => $status,
		] );
	}

	/**
	 * GET /analytics/exclusions
	 */
	public function get_exclusions(): WP_REST_Response {
		$exclusions = SHOPEX_MetricsEngine::get_exclusions();

		// Enrich user list with display names
		$enriched_users = [];
		if ( ! empty( $exclusions['user_ids'] ) ) {
			foreach ( (array) $exclusions['user_ids'] as $uid ) {
				$u = get_userdata( (int) $uid );
				if ( $u ) {
					$enriched_users[] = [
						'id'    => $u->ID,
						'name'  => $u->display_name,
						'email' => $u->user_email,
					];
				}
			}
		}

		// Available roles with member counts
		global $wp_roles;
		$all_roles = [];
		if ( ! empty( $wp_roles->roles ) ) {
			$user_counts = count_users();
			foreach ( $wp_roles->roles as $slug => $info ) {
				$count = $user_counts['avail_roles'][ $slug ] ?? 0;
				$all_roles[] = [
					'slug'  => $slug,
					'name'  => $info['name'],
					'count' => $count,
				];
			}
		}

		return rest_ensure_response( [
			'success'          => true,
			'exclusions'       => $exclusions,
			'user_ids'         => $exclusions['user_ids'] ?? [],
			'excluded_users'   => $enriched_users,
			'available_roles'  => $all_roles,
		] );
	}

	/**
	 * POST /analytics/exclusions
	 */
	public function save_exclusions( WP_REST_Request $request ): WP_REST_Response {
		$param_user_ids = $request->get_param( 'user_ids' );
		if ( empty( $param_user_ids ) ) {
			$raw_exclusions = $request->get_param( 'exclusions' );
			if ( is_array( $raw_exclusions ) ) {
				$param_user_ids = $raw_exclusions['user_ids'] ?? $raw_exclusions;
			} elseif ( ! empty( $raw_exclusions ) ) {
				$param_user_ids = (array) $raw_exclusions;
			}
		}

		$user_ids = array_filter( array_map( 'absint', (array) $param_user_ids ) );
		$emails   = array_filter( array_map( 'sanitize_email', (array) $request->get_param( 'emails' ) ) );
		$roles    = array_filter( array_map( 'sanitize_key', (array) $request->get_param( 'roles' ) ) );

		if ( empty( $roles ) ) {
			$roles = [ 'administrator' ];
		}

		$new_exclusions = [
			'user_ids' => array_values( array_unique( $user_ids ) ),
			'emails'   => array_values( array_unique( $emails ) ),
			'roles'    => array_values( array_unique( $roles ) ),
		];

		update_option( 'shopex_analytics_exclusions', $new_exclusions );

		// Automatically trigger recompute so numbers reflect the exclusion update
		$recompute = SHOPEX_MetricsScheduler::start_recompute();

		return rest_ensure_response( [
			'success'    => true,
			'message'    => __( 'Exclusions saved and customer metrics recomputed.', 'shop-explorer' ),
			'exclusions' => $new_exclusions,
			'recompute'  => $recompute,
		] );
	}

	/**
	 * GET /analytics/insights
	 */
	public function get_insights(): WP_REST_Response {
		$insights = SHOPEX_MetricsEngine::generate_insights();
		return rest_ensure_response( [
			'success'  => true,
			'insights' => $insights,
		] );
	}

	/**
	 * GET /analytics/export/customers (CSV stream)
	 */
	public function export_customers_csv( WP_REST_Request $request ): void {
		$segment = sanitize_text_field( $request->get_param( 'segment' ) ?: '' );
		$search  = sanitize_text_field( $request->get_param( 'search' ) ?: '' );

		$filters = [];
		if ( ! empty( $segment ) && 'all' !== $segment ) {
			$filters['segment'] = $segment;
		}
		if ( ! empty( $search ) ) {
			$filters['search'] = $search;
		}

		$rows = SHOPEX_CustomerMetricsTable::get_all( $filters, 1, 10000, 'total_spend', 'DESC' );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=customer-metrics-' . gmdate( 'Y-m-d' ) . '.csv' );

		$fp = fopen( 'php://output', 'w' );
		fputcsv( $fp, [ 'Customer Key', 'Name', 'Email', 'Orders', 'Total Spend', 'AOV', 'Last Order Date', 'Recency (Days)', 'RFM Segment', 'R', 'F', 'M', 'Acquisition Month' ] );

		foreach ( $rows as $r ) {
			fputcsv( $fp, [
				$r['customer_key'],
				$r['display_name'],
				$r['email'],
				$r['order_count'],
				number_format( (float) $r['total_spend'], 2, '.', '' ),
				number_format( (float) $r['aov'], 2, '.', '' ),
				$r['last_order_date'],
				$r['days_since_last_order'],
				$r['rfm_segment'],
				$r['rfm_r'],
				$r['rfm_f'],
				$r['rfm_m'],
				$r['acquisition_month'],
			] );
		}

		fclose( $fp ); // phpcs:ignore
		exit;
	}

	/**
	 * GET /analytics/export/cohort (CSV stream)
	 */
	public function export_cohort_csv( WP_REST_Request $request ): void {
		$window = absint( $request->get_param( 'window' ) ?: 12 );
		$matrix = SHOPEX_MetricsEngine::compute_cohort_matrix( $window );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=cohort-retention-matrix-' . gmdate( 'Y-m-d' ) . '.csv' );

		$fp = fopen( 'php://output', 'w' );

		$header = [ 'Cohort Month', 'Cohort Size' ];
		for ( $i = 0; $i <= $matrix['max_offset']; $i++ ) {
			$header[] = 'M+' . $i . ' (%)';
		}
		fputcsv( $fp, $header );

		foreach ( $matrix['cohorts'] as $c ) {
			$line = [ $c['cohort_month'], $c['size'] ];
			foreach ( $c['retention'] as $ret ) {
				$line[] = null !== $ret ? ( $ret['pct'] . '%' ) : '';
			}
			fputcsv( $fp, $line );
		}

		fclose( $fp ); // phpcs:ignore
		exit;
	}
}
