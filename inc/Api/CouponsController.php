<?php
/**
 * Shop Explorer Coupons REST Controller.
 *
 * Provides comprehensive coupon management for WooCommerce coupons.
 *
 * @package ShopExplorer\Api
 * @since 2.0.0
 */

namespace SHOPEXPLORER\Api;

use WC_Coupon;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_CouponsController {

	public const NAMESPACE = 'shop-explorer/v1';

	/**
	 * Register REST routes.
	 */
	public function register_routes(): void {
		// List coupons
		register_rest_route( self::NAMESPACE, '/coupons', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_coupons' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Create coupon
		register_rest_route( self::NAMESPACE, '/coupons', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'create_coupon' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Check code availability
		register_rest_route( self::NAMESPACE, '/coupons/check-code', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'check_code_availability' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Bulk actions
		register_rest_route( self::NAMESPACE, '/coupons/bulk', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'bulk_action' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Bulk generate
		register_rest_route( self::NAMESPACE, '/coupons/bulk-generate', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'bulk_generate' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Single coupon operations
		register_rest_route( self::NAMESPACE, '/coupons/(?P<id>\d+)', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_coupon' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( self::NAMESPACE, '/coupons/(?P<id>\d+)', [
			'methods'             => 'PUT',
			'callback'            => [ $this, 'update_coupon' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( self::NAMESPACE, '/coupons/(?P<id>\d+)', [
			'methods'             => 'DELETE',
			'callback'            => [ $this, 'delete_coupon' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Duplicate coupon
		register_rest_route( self::NAMESPACE, '/coupons/(?P<id>\d+)/duplicate', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'duplicate_coupon' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Coupon performance
		register_rest_route( self::NAMESPACE, '/coupons/(?P<id>\d+)/performance', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_coupon_performance' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );
	}

	/**
	 * Permission check.
	 */
	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'se_manage_coupons' );
	}

	/**
	 * Get paginated list of coupons.
	 */
	public function get_coupons( WP_REST_Request $request ): WP_REST_Response {
		$status      = $request->get_param( 'status' ) ?: 'all';
		$search      = sanitize_text_field( $request->get_param( 'search' ) ?: '' );
		$type        = sanitize_text_field( $request->get_param( 'discount_type' ) ?: '' );
		$orderby     = sanitize_text_field( $request->get_param( 'orderby' ) ?: 'date' );
		$order       = strtoupper( sanitize_text_field( $request->get_param( 'order' ) ?: 'DESC' ) );
		$page        = max( 1, (int) ( $request->get_param( 'page' ) ?: 1 ) );
		$per_page    = max( 1, min( 100, (int) ( $request->get_param( 'per_page' ) ?: 20 ) ) );

		$args = [
			'post_type'      => 'shop_coupon',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'post_status'    => [ 'publish', 'draft', 'pending', 'future' ],
			'meta_query'     => [
				[
					'key'     => '_shopex_balance_kind',
					'compare' => 'NOT EXISTS',
				],
			],
		];

		if ( 'ASC' !== $order ) {
			$order = 'DESC';
		}
		$args['order'] = $order;

		switch ( $orderby ) {
			case 'code':
			case 'title':
				$args['orderby'] = 'title';
				break;
			case 'usage_count':
				$args['orderby']  = 'meta_value_num';
				$args['meta_key'] = 'usage_count';
				break;
			case 'amount':
				$args['orderby']  = 'meta_value_num';
				$args['meta_key'] = 'coupon_amount';
				break;
			default:
				$args['orderby'] = 'date';
				break;
		}

		if ( ! empty( $search ) ) {
			$args['s'] = $search;
		}

		// Filter by discount type
		if ( ! empty( $type ) && 'all' !== $type ) {
			$args['meta_query'][] = [
				'key'     => 'discount_type',
				'value'   => $type,
				'compare' => '=',
			];
		}

		// Post status or custom status
		$today = current_time( 'Y-m-d' );
		if ( 'expired' === $status ) {
			$args['meta_query'][] = [
				'key'     => 'date_expires',
				'value'   => [ 1, strtotime( $today . ' 00:00:00' ) ],
				'type'    => 'NUMERIC',
				'compare' => 'BETWEEN',
			];
		} elseif ( 'draft' === $status ) {
			$args['post_status'] = 'draft';
		} elseif ( 'publish' === $status ) {
			$args['post_status'] = 'publish';
			// Exclude expired from publish tab
			$args['meta_query'][] = [
				'relation' => 'OR',
				[
					'key'     => 'date_expires',
					'value'   => '',
					'compare' => '=',
				],
				[
					'key'     => 'date_expires',
					'compare' => 'NOT EXISTS',
				],
				[
					'key'     => 'date_expires',
					'value'   => strtotime( $today . ' 00:00:00' ),
					'type'    => 'NUMERIC',
					'compare' => '>',
				],
			];
		}

		$query = new \WP_Query( $args );
		$coupons = [];

		foreach ( $query->posts as $post ) {
			try {
				$coupon = new WC_Coupon( $post->ID );
				$coupons[] = $this->format_coupon_summary( $coupon );
			} catch ( \Exception $e ) {
				continue;
			}
		}

		// Compute overall counts for status tabs
		$counts = $this->get_status_counts();

		return new WP_REST_Response( [
			'coupons'     => $coupons,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => $page,
			'per_page'    => $per_page,
			'counts'      => $counts,
		], 200 );
	}

	/**
	 * Get single coupon.
	 */
	public function get_coupon( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );
		try {
			$coupon = new WC_Coupon( $id );
			if ( ! $coupon->get_id() || '' !== (string) get_post_meta( $id, '_shopex_balance_kind', true ) ) {
				return new WP_REST_Response( [ 'error' => __( 'Coupon not found', 'shop-explorer' ) ], 404 );
			}

			return new WP_REST_Response( $this->format_coupon_full( $coupon ), 200 );
		} catch ( \Exception $e ) {
			return new WP_REST_Response( [ 'error' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Create a coupon.
	 */
	public function create_coupon( WP_REST_Request $request ): WP_REST_Response {
		$code = sanitize_text_field( $request->get_param( 'code' ) ?: '' );
		if ( empty( $code ) ) {
			return new WP_REST_Response( [ 'error' => __( 'Coupon code is required', 'shop-explorer' ) ], 400 );
		}

		// Normalize code
		$code = wc_format_coupon_code( $code );

		// Check if exists
		$existing_id = wc_get_coupon_id_by_code( $code );
		if ( $existing_id ) {
			return new WP_REST_Response( [ 'error' => __( 'Coupon code already exists', 'shop-explorer' ) ], 400 );
		}

		try {
			$coupon = new WC_Coupon();
			$coupon->set_code( $code );
			$this->apply_coupon_params( $coupon, $request );
			$coupon->save();

			// Save custom meta
			$this->save_custom_meta( $coupon->get_id(), $request );

			return new WP_REST_Response( $this->format_coupon_full( $coupon ), 201 );
		} catch ( \Exception $e ) {
			return new WP_REST_Response( [ 'error' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Update a coupon.
	 */
	public function update_coupon( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );
		try {
			$coupon = new WC_Coupon( $id );
			if ( ! $coupon->get_id() || '' !== (string) get_post_meta( $id, '_shopex_balance_kind', true ) ) {
				return new WP_REST_Response( [ 'error' => __( 'Coupon not found', 'shop-explorer' ) ], 404 );
			}

			$code = $request->get_param( 'code' );
			if ( ! empty( $code ) ) {
				$formatted_code = wc_format_coupon_code( sanitize_text_field( $code ) );
				if ( $formatted_code !== $coupon->get_code() ) {
					$existing_id = wc_get_coupon_id_by_code( $formatted_code );
					if ( $existing_id && $existing_id !== $coupon->get_id() ) {
						return new WP_REST_Response( [ 'error' => __( 'Coupon code already exists', 'shop-explorer' ) ], 400 );
					}
					$coupon->set_code( $formatted_code );
				}
			}

			$this->apply_coupon_params( $coupon, $request );
			$coupon->save();

			$this->save_custom_meta( $coupon->get_id(), $request );

			return new WP_REST_Response( $this->format_coupon_full( $coupon ), 200 );
		} catch ( \Exception $e ) {
			return new WP_REST_Response( [ 'error' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Delete coupon.
	 */
	public function delete_coupon( WP_REST_Request $request ): WP_REST_Response {
		$id    = (int) $request->get_param( 'id' );
		$force = (bool) $request->get_param( 'force' );

		try {
			$coupon = new WC_Coupon( $id );
			if ( ! $coupon->get_id() || '' !== (string) get_post_meta( $id, '_shopex_balance_kind', true ) ) {
				return new WP_REST_Response( [ 'error' => __( 'Coupon not found', 'shop-explorer' ) ], 404 );
			}

			$coupon->delete( $force );

			return new WP_REST_Response( [ 'success' => true, 'id' => $id ], 200 );
		} catch ( \Exception $e ) {
			return new WP_REST_Response( [ 'error' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Duplicate coupon.
	 */
	public function duplicate_coupon( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );
		try {
			$coupon = new WC_Coupon( $id );
			if ( ! $coupon->get_id() || '' !== (string) get_post_meta( $id, '_shopex_balance_kind', true ) ) {
				return new WP_REST_Response( [ 'error' => __( 'Source coupon not found', 'shop-explorer' ) ], 404 );
			}

			$orig_code = $coupon->get_code();
			$suffix    = '-' . wp_generate_password( 4, false, false );
			$new_code  = wc_format_coupon_code( $orig_code . $suffix );

			$new_coupon = new WC_Coupon();
			$new_coupon->set_code( $new_code );
			$new_coupon->set_amount( $coupon->get_amount() );
			$new_coupon->set_discount_type( $coupon->get_discount_type() );
			$new_coupon->set_description( $coupon->get_description() );
			$new_coupon->set_date_expires( $coupon->get_date_expires() );
			$new_coupon->set_usage_limit( $coupon->get_usage_limit() );
			$new_coupon->set_usage_limit_per_user( $coupon->get_usage_limit_per_user() );
			$new_coupon->set_limit_usage_to_x_items( $coupon->get_limit_usage_to_x_items() );
			$new_coupon->set_individual_use( $coupon->get_individual_use() );
			$new_coupon->set_free_shipping( $coupon->get_free_shipping() );
			$new_coupon->set_exclude_sale_items( $coupon->get_exclude_sale_items() );
			$new_coupon->set_minimum_amount( $coupon->get_minimum_amount() );
			$new_coupon->set_maximum_amount( $coupon->get_maximum_amount() );
			$new_coupon->set_product_ids( $coupon->get_product_ids() );
			$new_coupon->set_excluded_product_ids( $coupon->get_excluded_product_ids() );
			$new_coupon->set_product_categories( $coupon->get_product_categories() );
			$new_coupon->set_excluded_product_categories( $coupon->get_excluded_product_categories() );
			$new_coupon->set_email_restrictions( $coupon->get_email_restrictions() );

			$new_coupon->save();

			return new WP_REST_Response( $this->format_coupon_full( $new_coupon ), 201 );
		} catch ( \Exception $e ) {
			return new WP_REST_Response( [ 'error' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Check if a code is available.
	 */
	public function check_code_availability( WP_REST_Request $request ): WP_REST_Response {
		$code       = sanitize_text_field( $request->get_param( 'code' ) ?: '' );
		$exclude_id = (int) $request->get_param( 'exclude_id' );

		if ( empty( $code ) ) {
			return new WP_REST_Response( [ 'available' => false, 'message' => 'Empty code' ], 400 );
		}

		$formatted = wc_format_coupon_code( $code );
		$existing  = wc_get_coupon_id_by_code( $formatted );

		$available = ! $existing || ( $exclude_id && $existing === $exclude_id );

		return new WP_REST_Response( [
			'available' => $available,
			'code'      => $formatted,
		], 200 );
	}

	/**
	 * Bulk actions on coupons.
	 */
	public function bulk_action( WP_REST_Request $request ): WP_REST_Response {
		$action = sanitize_text_field( $request->get_param( 'action' ) ?: '' );
		$ids    = (array) ( $request->get_param( 'ids' ) ?: [] );

		if ( empty( $ids ) ) {
			return new WP_REST_Response( [ 'error' => __( 'No coupons selected', 'shop-explorer' ) ], 400 );
		}

		$processed = 0;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( ! $id ) {
				continue;
			}
			$coupon = new WC_Coupon( $id );
			if ( ! $coupon->get_id() || '' !== (string) get_post_meta( $id, '_shopex_balance_kind', true ) ) {
				continue;
			}

			switch ( $action ) {
				case 'delete':
					$coupon->delete( true );
					$processed++;
					break;
				case 'trash':
					$coupon->delete( false );
					$processed++;
					break;
				case 'publish':
					wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
					$processed++;
					break;
				case 'draft':
					wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] );
					$processed++;
					break;
				case 'extend_30_days':
					$current = $coupon->get_date_expires();
					$base    = $current ? $current->getTimestamp() : current_time( 'timestamp' );
					$coupon->set_date_expires( $base + ( 30 * DAY_IN_SECONDS ) );
					$coupon->save();
					$processed++;
					break;
			}
		}

		return new WP_REST_Response( [
			'success'   => true,
			'processed' => $processed,
			'action'    => $action,
		], 200 );
	}

	/**
	 * Bulk generate coupon codes.
	 */
	public function bulk_generate( WP_REST_Request $request ): WP_REST_Response {
		$prefix         = sanitize_text_field( $request->get_param( 'prefix' ) ?: 'PROMO' );
		$count          = max( 1, min( 100, (int) ( $request->get_param( 'count' ) ?: 5 ) ) );
		$discount_type  = sanitize_text_field( $request->get_param( 'discount_type' ) ?: 'percent' );
		$amount         = (float) ( $request->get_param( 'amount' ) ?: 10 );
		$expires_days   = (int) ( $request->get_param( 'expires_days' ) ?: 30 );
		$usage_limit    = (int) ( $request->get_param( 'usage_limit' ) ?: 1 );
		$target_segment = sanitize_text_field( $request->get_param( 'segment' ) ?: '' );

		$created_codes = [];
		$expires_stamp = $expires_days > 0 ? ( current_time( 'timestamp' ) + ( $expires_days * DAY_IN_SECONDS ) ) : null;

		for ( $i = 0; $i < $count; $i++ ) {
			$rand = strtoupper( wp_generate_password( 6, false, false ) );
			$code = wc_format_coupon_code( "{$prefix}-{$rand}" );

			// Ensure unique
			if ( wc_get_coupon_id_by_code( $code ) ) {
				$rand = strtoupper( wp_generate_password( 8, false, false ) );
				$code = wc_format_coupon_code( "{$prefix}-{$rand}" );
			}

			$coupon = new WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( $discount_type );
			$coupon->set_amount( $amount );
			$coupon->set_usage_limit( $usage_limit );
			$coupon->set_individual_use( true );
			if ( $expires_stamp ) {
				$coupon->set_date_expires( $expires_stamp );
			}
			if ( ! empty( $target_segment ) ) {
				$coupon->set_description( sprintf( __( 'Auto-generated for RFM segment: %s', 'shop-explorer' ), $target_segment ) );
			}
			$coupon->save();

			if ( ! empty( $target_segment ) ) {
				update_post_meta( $coupon->get_id(), '_shopex_target_segment', $target_segment );
			}

			$created_codes[] = [
				'id'   => $coupon->get_id(),
				'code' => $code,
			];
		}

		return new WP_REST_Response( [
			'success' => true,
			'count'   => count( $created_codes ),
			'coupons' => $created_codes,
		], 201 );
	}

	/**
	 * Detailed performance stats for single coupon.
	 */
	public function get_coupon_performance( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );
		try {
			$coupon = new WC_Coupon( $id );
			if ( ! $coupon->get_id() || '' !== (string) get_post_meta( $id, '_shopex_balance_kind', true ) ) {
				return new WP_REST_Response( [ 'error' => __( 'Coupon not found', 'shop-explorer' ) ], 404 );
			}

			$code = $coupon->get_code();
			$stats = $this->calculate_coupon_performance( $code );

			return new WP_REST_Response( $stats, 200 );
		} catch ( \Exception $e ) {
			return new WP_REST_Response( [ 'error' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Helper: Compute performance metrics for a coupon code.
	 */
	private function calculate_coupon_performance( string $code ): array {
		global $wpdb;

		// Find orders where coupon was used
		$order_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT order_id FROM {$wpdb->prefix}woocommerce_order_items 
			 WHERE order_item_type = 'coupon' AND order_item_name = %s LIMIT 300",
			$code
		) );

		if ( empty( $order_ids ) ) {
			return [
				'total_revenue'         => 0.0,
				'total_discount'        => 0.0,
				'orders_count'          => 0,
				'average_order_value'   => 0.0,
				'recent_orders'         => [],
				'daily_trend'           => [],
			];
		}

		$total_revenue  = 0.0;
		$total_discount = 0.0;
		$recent_orders  = [];
		$daily_map      = [];

		$count = 0;
		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order || in_array( $order->get_status(), [ 'trash', 'cancelled', 'failed' ], true ) ) {
				continue;
			}

			$order_total    = (float) $order->get_total();
			$order_discount = (float) $order->get_discount_total();
			$order_date     = $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : '';

			$total_revenue  += $order_total;
			$total_discount += $order_discount;
			$count++;

			if ( ! empty( $order_date ) ) {
				if ( ! isset( $daily_map[ $order_date ] ) ) {
					$daily_map[ $order_date ] = [ 'date' => $order_date, 'uses' => 0, 'revenue' => 0.0 ];
				}
				$daily_map[ $order_date ]['uses']++;
				$daily_map[ $order_date ]['revenue'] += $order_total;
			}

			if ( count( $recent_orders ) < 10 ) {
				$recent_orders[] = [
					'id'            => $order->get_id(),
					'order_number'  => $order->get_order_number(),
					'customer_name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ?: __( 'Guest', 'shop-explorer' ),
					'date'          => $order_date,
					'status'        => $order->get_status(),
					'total'         => $order_total,
					'discount'      => $order_discount,
				];
			}
		}

		ksort( $daily_map );
		$trend = array_values( $daily_map );

		return [
			'total_revenue'         => round( $total_revenue, 2 ),
			'total_discount'        => round( $total_discount, 2 ),
			'orders_count'          => $count,
			'average_order_value'   => $count > 0 ? round( $total_revenue / $count, 2 ) : 0.0,
			'recent_orders'         => $recent_orders,
			'daily_trend'           => array_slice( $trend, -30 ), // Last 30 active days
		];
	}

	/**
	 * Helper: Format summary of coupon for table view.
	 */
	private function format_coupon_summary( WC_Coupon $coupon ): array {
		$expires = $coupon->get_date_expires();
		$post    = get_post( $coupon->get_id() );
		$status  = $post ? $post->post_status : 'publish';

		$is_expired = false;
		if ( $expires && $expires->getTimestamp() < current_time( 'timestamp' ) ) {
			$is_expired = true;
		}

		$eff_status = $is_expired ? 'expired' : $status;

		return [
			'id'                   => $coupon->get_id(),
			'code'                 => $coupon->get_code(),
			'amount'               => (float) $coupon->get_amount(),
			'discount_type'        => $coupon->get_discount_type(),
			'description'          => $coupon->get_description(),
			'date_expires'         => $expires ? $expires->date( 'Y-m-d' ) : null,
			'usage_count'          => (int) $coupon->get_usage_count(),
			'usage_limit'          => $coupon->get_usage_limit() ?: null,
			'usage_limit_per_user' => $coupon->get_usage_limit_per_user() ?: null,
			'status'               => $eff_status,
			'post_status'          => $status,
			'is_expired'           => $is_expired,
			'free_shipping'        => (bool) $coupon->get_free_shipping(),
			'individual_use'       => (bool) $coupon->get_individual_use(),
			'minimum_amount'       => (float) $coupon->get_minimum_amount(),
			'maximum_amount'       => (float) $coupon->get_maximum_amount(),
			'date_created'         => $coupon->get_date_created() ? $coupon->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
			'target_segment'       => get_post_meta( $coupon->get_id(), '_shopex_target_segment', true ) ?: '',
		];
	}

	/**
	 * Helper: Format full coupon data for drawer.
	 */
	private function format_coupon_full( WC_Coupon $coupon ): array {
		$summary = $this->format_coupon_summary( $coupon );

		$summary['exclude_sale_items']            = (bool) $coupon->get_exclude_sale_items();
		$summary['product_ids']                   = (array) $coupon->get_product_ids();
		$summary['excluded_product_ids']          = (array) $coupon->get_excluded_product_ids();
		$summary['product_categories']            = (array) $coupon->get_product_categories();
		$summary['excluded_product_categories']   = (array) $coupon->get_excluded_product_categories();
		$summary['email_restrictions']            = (array) $coupon->get_email_restrictions();
		$summary['limit_usage_to_x_items']        = $coupon->get_limit_usage_to_x_items() ?: null;

		return $summary;
	}

	/**
	 * Helper: Apply request parameters to coupon object.
	 */
	private function apply_coupon_params( WC_Coupon $coupon, WP_REST_Request $request ): void {
		if ( null !== $request->get_param( 'amount' ) ) {
			$coupon->set_amount( (float) $request->get_param( 'amount' ) );
		}
		if ( null !== $request->get_param( 'discount_type' ) ) {
			$coupon->set_discount_type( sanitize_text_field( $request->get_param( 'discount_type' ) ) );
		}
		if ( null !== $request->get_param( 'description' ) ) {
			$coupon->set_description( sanitize_textarea_field( $request->get_param( 'description' ) ) );
		}
		if ( null !== $request->get_param( 'date_expires' ) ) {
			$exp = sanitize_text_field( $request->get_param( 'date_expires' ) );
			$coupon->set_date_expires( ! empty( $exp ) ? strtotime( $exp . ' 23:59:59' ) : null );
		}
		if ( null !== $request->get_param( 'individual_use' ) ) {
			$coupon->set_individual_use( (bool) $request->get_param( 'individual_use' ) );
		}
		if ( null !== $request->get_param( 'free_shipping' ) ) {
			$coupon->set_free_shipping( (bool) $request->get_param( 'free_shipping' ) );
		}
		if ( null !== $request->get_param( 'exclude_sale_items' ) ) {
			$coupon->set_exclude_sale_items( (bool) $request->get_param( 'exclude_sale_items' ) );
		}
		if ( null !== $request->get_param( 'minimum_amount' ) ) {
			$coupon->set_minimum_amount( (float) $request->get_param( 'minimum_amount' ) );
		}
		if ( null !== $request->get_param( 'maximum_amount' ) ) {
			$coupon->set_maximum_amount( (float) $request->get_param( 'maximum_amount' ) );
		}
		if ( null !== $request->get_param( 'usage_limit' ) ) {
			$coupon->set_usage_limit( (int) $request->get_param( 'usage_limit' ) );
		}
		if ( null !== $request->get_param( 'usage_limit_per_user' ) ) {
			$coupon->set_usage_limit_per_user( (int) $request->get_param( 'usage_limit_per_user' ) );
		}
		if ( null !== $request->get_param( 'limit_usage_to_x_items' ) ) {
			$coupon->set_limit_usage_to_x_items( (int) $request->get_param( 'limit_usage_to_x_items' ) );
		}
		if ( null !== $request->get_param( 'product_ids' ) ) {
			$coupon->set_product_ids( array_map( 'intval', (array) $request->get_param( 'product_ids' ) ) );
		}
		if ( null !== $request->get_param( 'excluded_product_ids' ) ) {
			$coupon->set_excluded_product_ids( array_map( 'intval', (array) $request->get_param( 'excluded_product_ids' ) ) );
		}
		if ( null !== $request->get_param( 'product_categories' ) ) {
			$coupon->set_product_categories( array_map( 'intval', (array) $request->get_param( 'product_categories' ) ) );
		}
		if ( null !== $request->get_param( 'excluded_product_categories' ) ) {
			$coupon->set_excluded_product_categories( array_map( 'intval', (array) $request->get_param( 'excluded_product_categories' ) ) );
		}
		if ( null !== $request->get_param( 'email_restrictions' ) ) {
			$emails = (array) $request->get_param( 'email_restrictions' );
			$clean  = array_filter( array_map( 'sanitize_email', $emails ) );
			$coupon->set_email_restrictions( $clean );
		}
		if ( null !== $request->get_param( 'status' ) ) {
			$post_status = sanitize_text_field( $request->get_param( 'status' ) );
			if ( in_array( $post_status, [ 'publish', 'draft' ], true ) ) {
				$coupon->set_status( $post_status );
			}
		}
	}

	/**
	 * Helper: Save custom meta for coupon.
	 */
	private function save_custom_meta( int $coupon_id, WP_REST_Request $request ): void {
		if ( null !== $request->get_param( 'target_segment' ) ) {
			update_post_meta( $coupon_id, '_shopex_target_segment', sanitize_text_field( $request->get_param( 'target_segment' ) ) );
		}
	}

	/**
	 * Status counts for tabs.
	 */
	private function get_status_counts(): array {
		global $wpdb;
		$counts = [
			'all'       => 0,
			'publish'   => 0,
			'draft'     => 0,
			'expired'   => 0,
		];

		$all_posts = $wpdb->get_results(
			"SELECT p.ID, p.post_status
			 FROM {$wpdb->posts} p
			 LEFT JOIN {$wpdb->postmeta} pm
			   ON p.ID = pm.post_id AND pm.meta_key = '_shopex_balance_kind'
			 WHERE p.post_type = 'shop_coupon'
			   AND p.post_status IN ('publish', 'draft')
			   AND pm.meta_id IS NULL"
		);

		$today_ts = strtotime( current_time( 'Y-m-d' ) . ' 00:00:00' );

		foreach ( $all_posts as $p ) {
			$counts['all']++;
			$exp = get_post_meta( $p->ID, 'date_expires', true );
			$is_expired = ! empty( $exp ) && (int) $exp < $today_ts;

			if ( $is_expired ) {
				$counts['expired']++;
			} elseif ( 'publish' === $p->post_status ) {
				$counts['publish']++;
			} elseif ( 'draft' === $p->post_status ) {
				$counts['draft']++;
			}
		}

		return $counts;
	}
}
