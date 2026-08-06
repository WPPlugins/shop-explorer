<?php
/**
 * Customer Auto-Tagging Module
 *
 * @package SHOPEXPLORER\Modules
 * @since 1.5.0
 */

namespace SHOPEXPLORER\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer Tagger class
 *
 * Automatically tags customers based on their purchase behavior.
 * Tags are stored in two separate meta keys:
 *   _se_customer_tags_auto   → system-generated (overwritten each run)
 *   _se_customer_tags_manual → user-added (NEVER overwritten by system)
 *
 * Strategy:
 *   - Order-triggered tags recalculate instantly via WC hooks
 *   - Time-based tags (at_risk, inactive) use a 24h transient per customer
 *   - Existing customers are lazy-backfilled on first API read (per page)
 *
 * @since 1.5.0
 */
class SHOPEX_CustomerTagger {

	/**
	 * Initialize hooks
	 */
	public static function init() {
		// Recalculate tags when an order status changes
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'on_order_status_change' ], 10, 3 );

		// Recalculate tags when a new order is placed
		add_action( 'woocommerce_checkout_order_created', [ __CLASS__, 'on_new_order' ] );

		// Tag new customer on registration
		add_action( 'user_register', [ __CLASS__, 'on_user_register' ] );
	}

	/**
	 * Hook callback: Order status changed
	 *
	 * @param int    $order_id Order ID
	 * @param string $old_status Old status
	 * @param string $new_status New status
	 */
	public static function on_order_status_change( $order_id, $old_status, $new_status ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$customer_id = (int) $order->get_customer_id();
		if ( $customer_id > 0 ) {
			self::recalculate( $customer_id );
		} else {
			// Guest order - find registered user by billing email
			$user = get_user_by( 'email', $order->get_billing_email() );
			if ( $user ) {
				self::recalculate( $user->ID );
			}
		}
	}

	/**
	 * Hook callback: New order created
	 *
	 * @param \WC_Order $order Order object
	 */
	public static function on_new_order( $order ) {
		$customer_id = (int) $order->get_customer_id();
		if ( $customer_id > 0 ) {
			self::recalculate( $customer_id );
		} else {
			// Guest order - find registered user by billing email
			$user = get_user_by( 'email', $order->get_billing_email() );
			if ( $user ) {
				self::recalculate( $user->ID );
			}
		}
	}

	/**
	 * Hook callback: User registered
	 *
	 * @param int $user_id User ID
	 */
	public static function on_user_register( $user_id ) {
		// New user has no orders yet - only 'new' tag could apply later
		// Leave it to be lazy-calculated on first API read
		delete_user_meta( $user_id, '_se_customer_tags_auto' );
	}

	/**
	 * Recalculate and persist auto-tags for one customer
	 *
	 * @param int $user_id User ID
	 * @return array Calculated tags
	 */
	public static function recalculate( int $user_id ): array {
		delete_transient( 'se_customer_time_tags_' . $user_id );
		$tags = self::calculate_tags( $user_id );
		update_user_meta( $user_id, '_se_customer_tags_auto', $tags );
		return $tags;
	}

	/**
	 * Lazy-read: return stored tags if available, otherwise calculate and store
	 *
	 * @param int $user_id User ID
	 * @return array Customer tags
	 */
	public static function get_or_calculate( int $user_id ): array {
		$stored = get_user_meta( $user_id, '_se_customer_tags_auto', true );
		if ( is_array( $stored ) ) {
			// Refresh time-based tags if transient has expired
			return self::maybe_refresh_time_tags( $user_id, $stored );
		}
		return self::recalculate( $user_id );
	}

	/**
	 * Re-evaluate at_risk / inactive without a full recalculate if transient still fresh
	 *
	 * @param int   $user_id User ID
	 * @param array $tags Current tags
	 * @return array Refreshed tags
	 */
	private static function maybe_refresh_time_tags( int $user_id, array $tags ): array {
		$cache_key = 'se_customer_time_tags_' . $user_id;
		if ( false !== get_transient( $cache_key ) ) {
			return $tags; // still fresh
		}

		$settings      = self::get_settings();
		$at_risk_days  = (int) ( $settings['at_risk_days'] ?? 90 );
		$inactive_days = (int) ( $settings['inactive_days'] ?? 180 );

		// Recalculate time-sensitive tags only
		$metrics   = self::get_metrics( $user_id );
		$time_tags = self::time_based_tags( $metrics, $at_risk_days, $inactive_days );

		// Merge: remove old time-based tags, add fresh ones
		$non_time = array_diff( $tags, [ 'at_risk', 'inactive' ] );
		$merged   = array_values( array_unique( array_merge( $non_time, $time_tags ) ) );

		update_user_meta( $user_id, '_se_customer_tags_auto', $merged );
		set_transient( $cache_key, 1, DAY_IN_SECONDS );
		return $merged;
	}

	/**
	 * Full tag calculation for a customer
	 *
	 * @param int $user_id User ID
	 * @return array Calculated tags
	 */
	public static function calculate_tags( int $user_id ): array {
		$metrics  = self::get_metrics( $user_id );
		$settings = self::get_settings();
		$tags     = [];

		// Get thresholds from settings
		$vip_spend       = (float) ( $settings['vip_spend_threshold'] ?? 500 );
		$vip_orders      = (int) ( $settings['vip_orders_threshold'] ?? 10 );
		$loyal_orders    = (int) ( $settings['loyal_orders_threshold'] ?? 5 );
		$loyal_window    = (int) ( $settings['loyal_days_window'] ?? 60 );
		$new_days        = (int) ( $settings['new_days_threshold'] ?? 30 );
		$big_spend       = (float) ( $settings['big_spender_threshold'] ?? 200 );
		$freq_count      = (int) ( $settings['frequent_orders_count'] ?? 3 );
		$freq_window     = (int) ( $settings['frequent_days_window'] ?? 90 );
		$at_risk_days    = (int) ( $settings['at_risk_days'] ?? 90 );
		$inactive_days   = (int) ( $settings['inactive_days'] ?? 180 );

		$total_orders    = $metrics['total_orders'];
		$total_spent     = $metrics['total_spent'];
		$last_order_days = $metrics['last_order_days']; // days since last order, -1 = never
		$registered_days = $metrics['registered_days'];
		$max_order_total = $metrics['max_order_total'];
		$recent_orders   = $metrics['recent_orders'];

		// VIP: high spend OR many orders
		if ( $total_spent >= $vip_spend || $total_orders >= $vip_orders ) {
			$tags[] = 'vip';
		}

		// Loyal: enough orders AND ordered recently
		if ( $total_orders >= $loyal_orders && $last_order_days >= 0 && $last_order_days < $loyal_window ) {
			$tags[] = 'loyal';
		}

		// New: registered within threshold AND at least 1 order
		if ( $registered_days < $new_days && $total_orders >= 1 ) {
			$tags[] = 'new';
		}

		// Big spender: any single order exceeds threshold
		if ( $max_order_total >= $big_spend ) {
			$tags[] = 'big_spender';
		}

		// Frequent: enough orders in recent window
		if ( $recent_orders >= $freq_count ) {
			$tags[] = 'frequent';
		}

		// Time-based (also cached separately)
		$tags = array_merge( $tags, self::time_based_tags( $metrics, $at_risk_days, $inactive_days ) );

		set_transient( 'se_customer_time_tags_' . $user_id, 1, DAY_IN_SECONDS );

		return array_values( array_unique( $tags ) );
	}

	/**
	 * Calculate time-sensitive tags (at_risk, inactive)
	 *
	 * @param array $metrics Customer metrics
	 * @param int   $at_risk_days At risk threshold days
	 * @param int   $inactive_days Inactive threshold days
	 * @return array Time-based tags
	 */
	private static function time_based_tags( array $metrics, int $at_risk_days = 90, int $inactive_days = 180 ): array {
		$tags            = [];
		$total_orders    = $metrics['total_orders'];
		$last_order_days = $metrics['last_order_days'];
		$registered_days = $metrics['registered_days'];

		// At risk: 2+ orders AND no order in last N days (but not yet inactive)
		if ( $total_orders >= 2 && $last_order_days >= 0 && $last_order_days > $at_risk_days && $last_order_days <= $inactive_days ) {
			$tags[] = 'at_risk';
		}

		// Inactive: has orders but last order was over inactive_days ago,
		// OR registered long ago with zero orders
		if ( ( $total_orders >= 1 && $last_order_days > $inactive_days ) ||
			( $registered_days > $inactive_days && $total_orders === 0 ) ) {
			$tags[] = 'inactive';
		}

		return $tags;
	}

	/**
	 * Gather all metrics needed for tagging
	 *
	 * @param int $user_id User ID
	 * @return array Customer metrics
	 */
	private static function get_metrics( int $user_id ): array {
		$settings = self::get_settings();
		$frequent_window = (int) ( $settings['frequent_days_window'] ?? 90 );

		$user  = get_userdata( $user_id );
		$email = $user ? $user->user_email : '';

		if ( ! $email ) {
			return [
				'total_orders'    => 0,
				'total_spent'     => 0.0,
				'max_order_total' => 0.0,
				'last_order_days' => -1,
				'registered_days' => 0,
				'recent_orders'   => 0,
			];
		}

		// Use 'customer' => email to include guest orders
		$customer_key = $email;

		// Total orders & spent
		$orders = wc_get_orders( [
			'customer' => $customer_key,
			'limit'    => -1,
			'status'   => [ 'completed', 'processing' ],
		] );

		$total_orders    = count( $orders );
		$total_spent     = 0.0;
		$max_order_total = 0.0;

		foreach ( $orders as $order ) {
			$total = (float) $order->get_total();
			$total_spent += $total;

			if ( $total > $max_order_total ) {
				$max_order_total = $total;
			}
		}

		// Registered days
		$registered_days = $user ? (int) floor( ( time() - strtotime( $user->user_registered ) ) / DAY_IN_SECONDS ) : 0;

		// Last order date
		$last_order_days = -1;
		$last_orders     = wc_get_orders( [
			'customer' => $customer_key,
			'limit'    => 1,
			'orderby'  => 'date',
			'order'    => 'DESC',
		] );

		if ( ! empty( $last_orders ) ) {
			$date = $last_orders[0]->get_date_created();
			if ( $date ) {
				$last_order_days = (int) floor( ( time() - $date->getTimestamp() ) / DAY_IN_SECONDS );
			}
		}

		// Orders in last N days
		$window_date   = gmdate( 'Y-m-d', strtotime( "-{$frequent_window} days" ) );
		$recent_orders = count( wc_get_orders( [
			'customer'     => $customer_key,
			'limit'        => -1,
			'date_created' => '>' . $window_date,
			'status'       => [ 'completed', 'processing' ],
			'return'       => 'ids',
		] ) );

		return [
			'total_orders'    => $total_orders,
			'total_spent'     => $total_spent,
			'max_order_total' => $max_order_total,
			'last_order_days' => $last_order_days,
			'registered_days' => $registered_days,
			'recent_orders'   => $recent_orders,
		];
	}

	/**
	 * Return merged auto + manual tags for display
	 *
	 * @param int $user_id User ID
	 * @return array All tags (auto + manual)
	 */
	public static function get_display_tags( int $user_id ): array {
		$auto   = get_user_meta( $user_id, '_se_customer_tags_auto', true );
		$manual = get_user_meta( $user_id, '_se_customer_tags_manual', true );
		$auto   = is_array( $auto ) ? $auto : [];
		$manual = is_array( $manual ) ? $manual : [];
		return array_values( array_unique( array_merge( $auto, $manual ) ) );
	}

	/**
	 * Add a manual tag to a customer
	 *
	 * @param int    $user_id User ID
	 * @param string $tag Tag name
	 * @return bool Success
	 */
	public static function add_manual_tag( int $user_id, string $tag ): bool {
		$manual = get_user_meta( $user_id, '_se_customer_tags_manual', true );
		$manual = is_array( $manual ) ? $manual : [];

		if ( ! in_array( $tag, $manual, true ) ) {
			$manual[] = $tag;
			update_user_meta( $user_id, '_se_customer_tags_manual', array_values( array_unique( $manual ) ) );
			return true;
		}

		return false;
	}

	/**
	 * Remove a manual tag from a customer
	 *
	 * @param int    $user_id User ID
	 * @param string $tag Tag name
	 * @return bool Success
	 */
	public static function remove_manual_tag( int $user_id, string $tag ): bool {
		$manual = get_user_meta( $user_id, '_se_customer_tags_manual', true );
		$manual = is_array( $manual ) ? $manual : [];

		$key = array_search( $tag, $manual, true );
		if ( false !== $key ) {
			unset( $manual[ $key ] );
			update_user_meta( $user_id, '_se_customer_tags_manual', array_values( $manual ) );
			return true;
		}

		return false;
	}

	/**
	 * Get customer tagging settings
	 *
	 * @return array Settings
	 */
	public static function get_settings(): array {
		$defaults = [
			'vip_spend_threshold'      => 500.0,
			'vip_orders_threshold'     => 10,
			'loyal_orders_threshold'   => 5,
			'loyal_days_window'        => 60,
			'new_days_threshold'       => 30,
			'big_spender_threshold'    => 200.0,
			'frequent_orders_count'    => 3,
			'frequent_days_window'     => 90,
			'at_risk_days'             => 90,
			'inactive_days'            => 180,
			'excluded_roles'           => [ 'administrator', 'editor', 'shop_manager' ],
		];

		$settings = get_option( 'shop_explorer_tagging_settings', [] );
		return array_merge( $defaults, $settings );
	}

	/**
	 * Update customer tagging settings
	 *
	 * @param array $settings Settings to update
	 * @return bool Success
	 */
	public static function update_settings( array $settings ): bool {
		$current = self::get_settings();
		$updated = array_merge( $current, $settings );
		return update_option( 'shop_explorer_tagging_settings', $updated );
	}

	/**
	 * Bulk recalculate tags for multiple customers
	 *
	 * @param array $user_ids User IDs to recalculate (empty = all customers)
	 * @return array Results with processed count and errors
	 */
	public static function bulk_recalculate( array $user_ids = [] ): array {
		if ( empty( $user_ids ) ) {
			// Get all customers (non-staff)
			$settings     = self::get_settings();
			$excluded_roles = $settings['excluded_roles'] ?? [];

			$user_ids = get_users( [
				'role__not_in' => $excluded_roles,
				'fields'       => 'ID',
				'number'       => -1,
			] );
		}

		$processed = 0;
		$errors    = [];

		foreach ( $user_ids as $user_id ) {
			try {
				self::recalculate( $user_id );
				$processed++;
			} catch ( \Exception $e ) {
				$errors[] = [
					'user_id' => $user_id,
					'error'   => $e->getMessage(),
				];
			}
		}

		return [
			'processed' => $processed,
			'errors'    => $errors,
		];
	}
}
