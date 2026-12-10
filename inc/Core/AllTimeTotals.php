<?php
/**
 * Running All-Time Totals Aggregate
 *
 * Keeps all-time dashboard order counts, revenue and status breakdowns in a
 * single option (`shopex_all_time_totals`) updated incrementally on order
 * events and reconciled nightly via Action Scheduler / WP-Cron.
 *
 * @package SHOPEXPLORER\Core
 * @since 1.10.0
 */

namespace SHOPEXPLORER\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SHOPEX_AllTimeTotals
 */
class SHOPEX_AllTimeTotals {

	/**
	 * Option name for running totals.
	 */
	const OPTION_KEY = 'shopex_all_time_totals';

	/**
	 * Scheduled hook for nightly drift reconciliation.
	 */
	const REBUILD_HOOK = 'shopex_rebuild_all_time_totals';

	/**
	 * Guard against double hook registration.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Register incremental update & nightly rebuild hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		add_action( 'woocommerce_new_order', [ __CLASS__, 'on_new_order' ], 30, 2 );
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'on_status_changed' ], 30, 4 );
		add_action( 'woocommerce_delete_order', [ __CLASS__, 'on_delete_order' ], 30, 1 );
		add_action( 'woocommerce_trash_order', [ __CLASS__, 'on_delete_order' ], 30, 1 );
		add_action( 'woocommerce_order_refunded', [ __CLASS__, 'on_order_refunded' ], 30, 2 );

		add_action( self::REBUILD_HOOK, [ __CLASS__, 'rebuild' ] );
		add_action( 'init', [ __CLASS__, 'maybe_schedule_nightly_rebuild' ], 40 );
	}

	/**
	 * Ensure nightly reconciliation job is scheduled.
	 *
	 * @return void
	 */
	public static function maybe_schedule_nightly_rebuild() {
		if ( function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) ) {
			if ( ! as_has_scheduled_action( self::REBUILD_HOOK ) ) {
				as_schedule_recurring_action( time() + DAY_IN_SECONDS, DAY_IN_SECONDS, self::REBUILD_HOOK, [], 'shop-explorer' );
			}
			return;
		}

		if ( ! wp_next_scheduled( self::REBUILD_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::REBUILD_HOOK );
		}
	}

	/**
	 * Get all-time totals (initializing via rebuild on very first access).
	 *
	 * @return array
	 */
	public static function get_totals(): array {
		$totals = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $totals ) || ! isset( $totals['rebuilt_at'] ) ) {
			return self::rebuild();
		}

		return $totals;
	}

	/**
	 * Rebuild all-time totals cleanly from the database.
	 *
	 * @return array
	 */
	public static function rebuild(): array {
		global $wpdb;

		$hpos_enabled = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		$by_status = [
			'pending'    => 0,
			'processing' => 0,
			'on-hold'    => 0,
			'completed'  => 0,
			'cancelled'  => 0,
			'refunded'   => 0,
			'failed'     => 0,
		];
		$orders_total = 0;
		$revenue      = 0.0;

		if ( $hpos_enabled ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$rows         = $wpdb->get_results(
				"SELECT status, COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS rev
				FROM `" . esc_sql( $orders_table ) . "`
				WHERE type = 'shop_order'
				AND status IN ('wc-pending','wc-processing','wc-on-hold','wc-completed','wc-cancelled','wc-refunded','wc-failed')
				GROUP BY status",
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				"SELECT p.post_status AS status, COUNT(*) AS cnt,
				COALESCE(SUM(CAST(pm.meta_value AS DECIMAL(12,2))), 0) AS rev
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
				WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-pending','wc-processing','wc-on-hold','wc-completed','wc-cancelled','wc-refunded','wc-failed')
				GROUP BY p.post_status",
				ARRAY_A
			);
		}

		if ( $rows ) {
			foreach ( $rows as $row ) {
				$status        = str_replace( 'wc-', '', (string) $row['status'] );
				$count         = (int) $row['cnt'];
				$row_rev       = (float) $row['rev'];
				$orders_total += $count;

				if ( isset( $by_status[ $status ] ) ) {
					$by_status[ $status ] = $count;
				}
				if ( in_array( $status, [ 'processing', 'completed' ], true ) ) {
					$revenue += $row_rev;
				}
			}
		}

		// Item count from wc_order_stats or order_items if available.
		$items = 0;
		$order_stats_table = $wpdb->prefix . 'wc_order_stats';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $order_stats_table ) ) === $order_stats_table ) {
			$items = (int) $wpdb->get_var(
				"SELECT COALESCE(SUM(num_items_sold), 0) FROM `" . esc_sql( $order_stats_table ) . "` WHERE status IN ('wc-processing','wc-completed')"
			);
		}

		// Customer count.
		$user_counts = count_users();
		$customers   = isset( $user_counts['avail_roles']['customer'] ) ? (int) $user_counts['avail_roles']['customer'] : 0;

		$totals = [
			'orders_total' => $orders_total,
			'by_status'    => $by_status,
			'revenue'      => round( $revenue, 2 ),
			'items'        => $items,
			'customers'    => $customers,
			'rebuilt_at'   => time(),
		];

		update_option( self::OPTION_KEY, $totals, false );
		return $totals;
	}

	/**
	 * Increment totals on new order.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object.
	 * @return void
	 */
	public static function on_new_order( $order_id, $order = null ) {
		$totals = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $totals ) ) {
			return;
		}
		if ( ! $order instanceof \WC_Order && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return;
		}

		$status = str_replace( 'wc-', '', $order->get_status() );
		$totals['orders_total'] = (int) ( $totals['orders_total'] ?? 0 ) + 1;
		if ( ! isset( $totals['by_status'] ) ) {
			$totals['by_status'] = [];
		}
		$totals['by_status'][ $status ] = (int) ( $totals['by_status'][ $status ] ?? 0 ) + 1;

		if ( in_array( $status, [ 'processing', 'completed' ], true ) ) {
			$totals['revenue'] = round( (float) ( $totals['revenue'] ?? 0 ) + (float) $order->get_total(), 2 );
			$totals['items']   = (int) ( $totals['items'] ?? 0 ) + (int) $order->get_item_count();
		}

		update_option( self::OPTION_KEY, $totals, false );
	}

	/**
	 * Adjust totals on status change.
	 *
	 * @param int            $order_id   Order ID.
	 * @param string         $old_status Old status.
	 * @param string         $new_status New status.
	 * @param \WC_Order|null $order      Order object.
	 * @return void
	 */
	public static function on_status_changed( $order_id, $old_status, $new_status, $order = null ) {
		$totals = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $totals ) ) {
			return;
		}
		if ( ! $order instanceof \WC_Order && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return;
		}

		$old_key = str_replace( 'wc-', '', (string) $old_status );
		$new_key = str_replace( 'wc-', '', (string) $new_status );

		if ( isset( $totals['by_status'][ $old_key ] ) && $totals['by_status'][ $old_key ] > 0 ) {
			$totals['by_status'][ $old_key ]--;
		}
		$totals['by_status'][ $new_key ] = (int) ( $totals['by_status'][ $new_key ] ?? 0 ) + 1;

		$paid_statuses = [ 'processing', 'completed' ];
		$was_paid      = in_array( $old_key, $paid_statuses, true );
		$is_paid       = in_array( $new_key, $paid_statuses, true );
		$order_total   = (float) $order->get_total();
		$item_count    = (int) $order->get_item_count();

		if ( ! $was_paid && $is_paid ) {
			$totals['revenue'] = round( (float) ( $totals['revenue'] ?? 0 ) + $order_total, 2 );
			$totals['items']   = (int) ( $totals['items'] ?? 0 ) + $item_count;
		} elseif ( $was_paid && ! $is_paid ) {
			$totals['revenue'] = max( 0.0, round( (float) ( $totals['revenue'] ?? 0 ) - $order_total, 2 ) );
			$totals['items']   = max( 0, (int) ( $totals['items'] ?? 0 ) - $item_count );
		}

		update_option( self::OPTION_KEY, $totals, false );
	}

	/**
	 * Adjust totals on order deletion/trash.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function on_delete_order( $order_id ) {
		$totals = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $totals ) ) {
			return;
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return;
		}

		$status = str_replace( 'wc-', '', $order->get_status() );
		$totals['orders_total'] = max( 0, (int) ( $totals['orders_total'] ?? 0 ) - 1 );
		if ( isset( $totals['by_status'][ $status ] ) && $totals['by_status'][ $status ] > 0 ) {
			$totals['by_status'][ $status ]--;
		}
		if ( in_array( $status, [ 'processing', 'completed' ], true ) ) {
			$totals['revenue'] = max( 0.0, round( (float) ( $totals['revenue'] ?? 0 ) - (float) $order->get_total(), 2 ) );
			$totals['items']   = max( 0, (int) ( $totals['items'] ?? 0 ) - (int) $order->get_item_count() );
		}

		update_option( self::OPTION_KEY, $totals, false );
	}

	/**
	 * Subtract refund amount from all-time revenue.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 * @return void
	 */
	public static function on_order_refunded( $order_id, $refund_id = 0 ) {
		$totals = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $totals ) || ! $refund_id ) {
			return;
		}
		$refund = function_exists( 'wc_get_order' ) ? wc_get_order( $refund_id ) : null;
		if ( ! $refund ) {
			return;
		}
		$amount = abs( (float) $refund->get_amount() );
		$totals['revenue'] = max( 0.0, round( (float) ( $totals['revenue'] ?? 0 ) - $amount, 2 ) );
		update_option( self::OPTION_KEY, $totals, false );
	}
}
