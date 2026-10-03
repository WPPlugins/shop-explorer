<?php
/**
 * Shop Explorer Shipment Model.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Shipping;

use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_Shipment {

	/**
	 * Order meta key holding serialized shipment list.
	 */
	public const META_KEY = '_shopex_shipments';

	/**
	 * Order meta key holding space-separated tracking numbers for fast search.
	 */
	public const TRACKING_KEY = '_shopex_tracking_number';

	/**
	 * Order meta key holding carrier slugs for fast filtering.
	 */
	public const CARRIER_KEY = '_shopex_carrier';

	/**
	 * Default shipment structure.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return [
			'carrier'         => '',
			'carrier_name'    => '',
			'tracking_number' => '',
			'tracking_url'    => '',
			'ship_date'       => '',
			'items'           => [],
			'created_at'      => '',
			'created_by'      => 0,
		];
	}

	/**
	 * Get all shipments for an order.
	 *
	 * @param WC_Order|int $order
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_all( $order ): array {
		$wc_order = self::get_wc_order( $order );
		if ( ! $wc_order ) {
			return [];
		}

		$raw = $wc_order->get_meta( self::META_KEY, true );
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$shipments = [];
		foreach ( $raw as $item ) {
			if ( is_array( $item ) ) {
				$shipments[] = wp_parse_args( $item, self::defaults() );
			}
		}

		return $shipments;
	}

	/**
	 * Get the primary (first) shipment for an order.
	 *
	 * @param WC_Order|int $order
	 * @return array<string, mixed>
	 */
	public static function primary( $order ): array {
		$all = self::get_all( $order );
		return ! empty( $all[0] ) ? $all[0] : self::defaults();
	}

	/**
	 * Save or update a shipment on an order.
	 * Never changes order status.
	 *
	 * @param WC_Order|int $order
	 * @param array $data
	 * @param int $index
	 * @return bool
	 */
	public static function save( $order, array $data, int $index = 0 ): bool {
		$wc_order = self::get_wc_order( $order );
		if ( ! $wc_order ) {
			return false;
		}

		$clean = self::sanitize( $data );
		if ( empty( $clean['tracking_number'] ) ) {
			return false;
		}

		$shipments = self::get_all( $wc_order );

		if ( empty( $clean['created_at'] ) ) {
			$clean['created_at'] = current_time( 'mysql' );
		}
		if ( empty( $clean['created_by'] ) ) {
			$clean['created_by'] = get_current_user_id();
		}

		if ( isset( $shipments[ $index ] ) ) {
			$shipments[ $index ] = array_merge( $shipments[ $index ], $clean );
		} else {
			$shipments[] = $clean;
		}

		$wc_order->update_meta_data( self::META_KEY, $shipments );
		self::sync_indexes( $wc_order, $shipments );

		// HPOS / WC_Order save without status change
		$wc_order->save();

		/**
		 * Action after a shipment is saved.
		 *
		 * @param WC_Order $wc_order
		 * @param array $clean
		 */
		do_action( 'shopex_shipment_saved', $wc_order, $clean );

		return true;
	}

	/**
	 * Delete a shipment from an order.
	 * Never changes order status.
	 *
	 * @param WC_Order|int $order
	 * @param int $index
	 * @return bool
	 */
	public static function delete( $order, int $index = 0 ): bool {
		$wc_order = self::get_wc_order( $order );
		if ( ! $wc_order ) {
			return false;
		}

		$shipments = self::get_all( $wc_order );
		if ( ! isset( $shipments[ $index ] ) ) {
			return false;
		}

		unset( $shipments[ $index ] );
		$shipments = array_values( $shipments );

		if ( empty( $shipments ) ) {
			$wc_order->delete_meta_data( self::META_KEY );
			$wc_order->delete_meta_data( self::TRACKING_KEY );
			$wc_order->delete_meta_data( self::CARRIER_KEY );
		} else {
			$wc_order->update_meta_data( self::META_KEY, $shipments );
			self::sync_indexes( $wc_order, $shipments );
		}

		$wc_order->save();

		/**
		 * Action after a shipment is deleted.
		 *
		 * @param WC_Order $wc_order
		 */
		do_action( 'shopex_shipment_deleted', $wc_order );

		return true;
	}

	/**
	 * Resolve human-readable carrier label.
	 *
	 * @param array $shipment
	 * @return string
	 */
	public static function carrier_label( array $shipment ): string {
		$carrier_id = $shipment['carrier'] ?? '';
		if ( SHOPEX_CarrierRegistry::CUSTOM === $carrier_id || empty( $carrier_id ) ) {
			return ! empty( $shipment['carrier_name'] ) ? (string) $shipment['carrier_name'] : __( 'Custom Carrier', 'shop-explorer' );
		}

		$carrier = SHOPEX_CarrierRegistry::get( $carrier_id );
		if ( $carrier && ! empty( $carrier['name'] ) ) {
			return $carrier['name'];
		}

		return ! empty( $shipment['carrier_name'] ) ? (string) $shipment['carrier_name'] : $carrier_id;
	}

	/**
	 * Resolve full tracking link for a shipment.
	 *
	 * @param array $shipment
	 * @return string
	 */
	public static function resolve_tracking_url( array $shipment ): string {
		$carrier_id = $shipment['carrier'] ?? '';
		$number = $shipment['tracking_number'] ?? '';
		$custom_url = $shipment['tracking_url'] ?? '';

		return SHOPEX_CarrierRegistry::format_url( $carrier_id, $number, $custom_url );
	}

	/**
	 * Find order IDs matching a tracking number search query.
	 * HPOS and Legacy compatible.
	 *
	 * @param string $term
	 * @return int[]
	 */
	public static function find_order_ids_by_tracking( string $term ): array {
		global $wpdb;
		$term = trim( $term );
		if ( '' === $term ) {
			return [];
		}

		$like = '%' . $wpdb->esc_like( $term ) . '%';

		// Check HPOS table if available
		if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$meta_table = \Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore::get_meta_table_name();
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT order_id FROM {$meta_table} WHERE meta_key = %s AND meta_value LIKE %s LIMIT 100",
					self::TRACKING_KEY,
					$like
				)
			);
		} else {
			// Legacy postmeta
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s LIMIT 100",
					self::TRACKING_KEY,
					$like
				)
			);
		}

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Sanitize incoming shipment input.
	 *
	 * @param array $data
	 * @return array
	 */
	public static function sanitize( array $data ): array {
		$carrier = sanitize_text_field( (string) ( $data['carrier'] ?? '' ) );
		$carrier_name = sanitize_text_field( (string) ( $data['carrier_name'] ?? '' ) );
		$number = sanitize_text_field( (string) ( $data['tracking_number'] ?? '' ) );
		$url = esc_url_raw( (string) ( $data['tracking_url'] ?? '' ) );
		$date = sanitize_text_field( (string) ( $data['ship_date'] ?? '' ) );

		if ( empty( $date ) ) {
			$date = current_time( 'Y-m-d' );
		}

		return [
			'carrier'         => $carrier,
			'carrier_name'    => $carrier_name,
			'tracking_number' => $number,
			'tracking_url'    => $url,
			'ship_date'       => $date,
			'items'           => is_array( $data['items'] ?? null ) ? $data['items'] : [],
		];
	}

	/**
	 * Sync mirrored search indexes onto WC_Order.
	 *
	 * @param WC_Order $order
	 * @param array $shipments
	 */
	private static function sync_indexes( WC_Order $order, array $shipments ): void {
		$numbers = [];
		$carriers = [];

		foreach ( $shipments as $s ) {
			if ( ! empty( $s['tracking_number'] ) ) {
				$numbers[] = $s['tracking_number'];
			}
			if ( ! empty( $s['carrier'] ) ) {
				$carriers[] = $s['carrier'];
			}
		}

		$order->update_meta_data( self::TRACKING_KEY, implode( ' ', array_unique( $numbers ) ) );
		$order->update_meta_data( self::CARRIER_KEY, implode( ' ', array_unique( $carriers ) ) );
	}

	/**
	 * Safely resolve WC_Order instance.
	 *
	 * @param WC_Order|int $order
	 * @return WC_Order|null
	 */
	private static function get_wc_order( $order ): ?WC_Order {
		if ( $order instanceof WC_Order ) {
			return $order;
		}
		if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
			$wc_order = wc_get_order( (int) $order );
			return $wc_order instanceof WC_Order ? $wc_order : null;
		}
		return null;
	}
}
