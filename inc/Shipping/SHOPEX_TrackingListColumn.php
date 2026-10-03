<?php
/**
 * Shop Explorer Orders List Column & Search Integration.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Shipping;

use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_TrackingListColumn {

	/**
	 * Column key.
	 */
	public const COLUMN_KEY = 'shopex_tracking';

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		// Legacy orders list columns
		add_filter( 'manage_edit-shop_order_columns', [ self::class, 'add_column' ], 20 );
		add_action( 'manage_shop_order_posts_custom_column', [ self::class, 'render_column_legacy' ], 20, 2 );

		// HPOS orders list columns
		add_filter( 'manage_woocommerce_page_wc-orders_columns', [ self::class, 'add_column' ], 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', [ self::class, 'render_column_hpos' ], 20, 2 );

		// Search by tracking number
		add_filter( 'woocommerce_shop_order_search_fields', [ self::class, 'add_search_fields' ] );
		add_filter( 'woocommerce_order_table_search_query_meta_keys', [ self::class, 'add_search_fields' ] );
		add_filter( 'woocommerce_shop_order_search_results', [ self::class, 'hpos_search_by_tracking' ], 10, 3 );
	}

	/**
	 * Add tracking column to order table header.
	 *
	 * @param array $columns
	 * @return array
	 */
	public static function add_column( array $columns ): array {
		$new_columns = [];

		foreach ( $columns as $key => $title ) {
			$new_columns[ $key ] = $title;
			// Place tracking column right after order_status or order_total
			if ( 'order_status' === $key ) {
				$new_columns[ self::COLUMN_KEY ] = __( 'Tracking', 'shop-explorer' );
			}
		}

		if ( ! isset( $new_columns[ self::COLUMN_KEY ] ) ) {
			$new_columns[ self::COLUMN_KEY ] = __( 'Tracking', 'shop-explorer' );
		}

		return $new_columns;
	}

	/**
	 * Render column content for legacy post-based orders.
	 *
	 * @param string $column
	 * @param int $post_id
	 */
	public static function render_column_legacy( string $column, int $post_id ): void {
		if ( self::COLUMN_KEY !== $column ) {
			return;
		}

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $post_id ) : null;
		if ( $order ) {
			self::render_tracking_cell( $order );
		} else {
			echo '&mdash;';
		}
	}

	/**
	 * Render column content for HPOS orders.
	 *
	 * @param string $column
	 * @param WC_Order $order
	 */
	public static function render_column_hpos( string $column, $order ): void {
		if ( self::COLUMN_KEY !== $column ) {
			return;
		}

		if ( $order instanceof WC_Order ) {
			self::render_tracking_cell( $order );
		} else {
			echo '&mdash;';
		}
	}

	/**
	 * Output cell HTML for an order.
	 *
	 * @param WC_Order $order
	 */
	private static function render_tracking_cell( WC_Order $order ): void {
		$shipment = SHOPEX_Shipment::primary( $order );
		$number = $shipment['tracking_number'] ?? '';

		if ( empty( $number ) ) {
			echo '<span style="color:#94a3b8;">&mdash;</span>';
			return;
		}

		$carrier_label = SHOPEX_Shipment::carrier_label( $shipment );
		$tracking_url = SHOPEX_Shipment::resolve_tracking_url( $shipment );

		echo '<div style="font-size:12px;line-height:1.4;">';
		echo '<strong style="color:#1e293b;display:block;">' . esc_html( $carrier_label ) . '</strong>';

		if ( ! empty( $tracking_url ) ) {
			printf(
				'<a href="%s" target="_blank" rel="noopener noreferrer" style="font-family:monospace;color:#0284c7;text-decoration:none;font-weight:500;">%s &nearr;</a>',
				esc_url( $tracking_url ),
				esc_html( $number )
			);
		} else {
			echo '<span style="font-family:monospace;color:#475569;">' . esc_html( $number ) . '</span>';
		}

		echo '</div>';
	}

	/**
	 * Add tracking meta key to searchable fields.
	 *
	 * @param array $fields
	 * @return array
	 */
	public static function add_search_fields( $fields ): array {
		if ( ! is_array( $fields ) ) {
			$fields = [];
		}

		$fields[] = SHOPEX_Shipment::TRACKING_KEY;
		return array_unique( $fields );
	}

	/**
	 * Extend search results with tracking numbers under HPOS.
	 *
	 * @param array $order_ids
	 * @param string $term
	 * @param array $search_fields
	 * @return array
	 */
	public static function hpos_search_by_tracking( $order_ids, $term, $search_fields ): array {
		$term = trim( (string) $term );
		if ( '' === $term ) {
			return (array) $order_ids;
		}

		$matched_ids = SHOPEX_Shipment::find_order_ids_by_tracking( $term );
		if ( ! empty( $matched_ids ) ) {
			$order_ids = array_unique( array_merge( (array) $order_ids, $matched_ids ) );
		}

		return (array) $order_ids;
	}
}
