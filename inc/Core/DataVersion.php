<?php
/**
 * Data Version & Change Event Ring Buffer
 *
 * Maintains lightweight version counters (`shopex_data_version`) and a 50-item
 * change-event ring buffer (`shopex_change_events`) for instant cache
 * invalidation and live dashboard pulse updates.
 *
 * @package SHOPEXPLORER\Core
 * @since 1.10.0
 */

namespace SHOPEXPLORER\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SHOPEX_DataVersion
 */
class SHOPEX_DataVersion {

	/**
	 * Option storing version counters.
	 */
	const OPTION_VERSION = 'shopex_data_version';

	/**
	 * Option storing recent change events (autoload disabled).
	 */
	const OPTION_EVENTS = 'shopex_change_events';

	/**
	 * Maximum events kept in the ring buffer.
	 */
	const MAX_EVENTS = 50;

	/**
	 * Whether hooks are already registered.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Per-request deduplication set to avoid redundant option writes during one order lifecycle.
	 *
	 * @var array
	 */
	private static $request_seen = [];

	/**
	 * Register WooCommerce data change hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		// Order lifecycle hooks.
		add_action( 'woocommerce_new_order', [ __CLASS__, 'on_new_order' ], 25, 2 );
		add_action( 'woocommerce_update_order', [ __CLASS__, 'on_update_order' ], 25, 2 );
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'on_order_status_changed' ], 25, 4 );
		add_action( 'woocommerce_delete_order', [ __CLASS__, 'on_delete_order' ], 25, 1 );
		add_action( 'woocommerce_trash_order', [ __CLASS__, 'on_delete_order' ], 25, 1 );
		add_action( 'woocommerce_order_refunded', [ __CLASS__, 'on_order_refunded' ], 25, 2 );

		// Product & stock hooks.
		add_action( 'woocommerce_new_product', [ __CLASS__, 'on_product_change' ], 25, 1 );
		add_action( 'woocommerce_update_product', [ __CLASS__, 'on_product_change' ], 25, 1 );
		add_action( 'woocommerce_delete_product', [ __CLASS__, 'on_product_change' ], 25, 1 );
		add_action( 'woocommerce_product_set_stock', [ __CLASS__, 'on_stock_change' ], 25, 1 );
		add_action( 'woocommerce_variation_set_stock', [ __CLASS__, 'on_stock_change' ], 25, 1 );

		// Customer hooks.
		add_action( 'woocommerce_new_customer', [ __CLASS__, 'on_customer_change' ], 25, 1 );
		add_action( 'profile_update', [ __CLASS__, 'on_customer_change' ], 25, 1 );
	}

	/**
	 * Get current version map.
	 *
	 * @return array{orders:int, products:int, customers:int, updated_at:int}
	 */
	public static function get_versions(): array {
		$raw = get_option( self::OPTION_VERSION, null );
		if ( ! is_array( $raw ) ) {
			$raw = [
				'orders'     => 1,
				'products'   => 1,
				'customers'  => 1,
				'updated_at' => time(),
			];
			add_option( self::OPTION_VERSION, $raw, '', true );
		}

		return [
			'orders'     => max( 1, (int) ( $raw['orders'] ?? 1 ) ),
			'products'   => max( 1, (int) ( $raw['products'] ?? 1 ) ),
			'customers'  => max( 1, (int) ( $raw['customers'] ?? 1 ) ),
			'updated_at' => (int) ( $raw['updated_at'] ?? time() ),
		];
	}

	/**
	 * Return a compact composite version token string for pulse polling.
	 *
	 * @return string
	 */
	public static function get_composite_token(): string {
		$v = self::get_versions();
		return $v['orders'] . '.' . $v['products'] . '.' . $v['customers'];
	}

	/**
	 * Bump one or more dependency counters.
	 *
	 * @param string|array $deps Dependency keys ('orders', 'products', 'customers').
	 * @return array Updated versions.
	 */
	public static function bump( $deps ): array {
		$deps     = (array) $deps;
		$versions = self::get_versions();

		foreach ( $deps as $dep ) {
			if ( isset( $versions[ $dep ] ) ) {
				$versions[ $dep ] = (int) $versions[ $dep ] + 1;
			}
		}
		$versions['updated_at'] = time();

		update_option( self::OPTION_VERSION, $versions, true );
		return $versions;
	}

	/**
	 * Record a change event into the ring buffer.
	 *
	 * @param string $type     Event type.
	 * @param int    $order_id Order ID (0 if not order-related).
	 * @param string $status   Current order status (without wc- prefix).
	 * @param array  $extra    Optional extra fields.
	 * @return void
	 */
	public static function record_event( string $type, int $order_id = 0, string $status = '', array $extra = [] ) {
		$events = get_option( self::OPTION_EVENTS, [] );
		if ( ! is_array( $events ) ) {
			$events = [];
		}

		$entry = array_merge(
			[
				'ts'       => time(),
				'type'     => sanitize_key( $type ),
				'order_id' => $order_id,
				'status'   => str_replace( 'wc-', '', sanitize_key( $status ) ),
			],
			$extra
		);

		$events[] = $entry;
		if ( count( $events ) > self::MAX_EVENTS ) {
			$events = array_slice( $events, -self::MAX_EVENTS );
		}

		update_option( self::OPTION_EVENTS, $events, false );
	}

	/**
	 * Get events newer than a given unix timestamp.
	 *
	 * @param int $since_ts Unix timestamp.
	 * @return array
	 */
	public static function get_events_since( int $since_ts ): array {
		$events = get_option( self::OPTION_EVENTS, [] );
		if ( ! is_array( $events ) || empty( $events ) ) {
			return [];
		}

		if ( $since_ts <= 0 ) {
			return $events;
		}

		return array_values(
			array_filter(
				$events,
				static function ( $event ) use ( $since_ts ) {
					return isset( $event['ts'] ) && (int) $event['ts'] >= $since_ts;
				}
			)
		);
	}

	/**
	 * Handle new order creation.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object if provided.
	 * @return void
	 */
	public static function on_new_order( $order_id, $order = null ) {
		$order_id = (int) $order_id;
		$dedupe   = 'new_order_' . $order_id;
		if ( isset( self::$request_seen[ $dedupe ] ) ) {
			return;
		}
		self::$request_seen[ $dedupe ] = true;

		if ( ! $order instanceof \WC_Order && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order && 'shop_order' !== $order->get_type() ) {
			return;
		}

		$status = $order ? $order->get_status() : 'pending';
		$total  = $order ? (float) $order->get_total() : 0.0;

		self::bump( 'orders' );
		self::record_event(
			'new_order',
			$order_id,
			$status,
			[ 'total' => $total ]
		);
	}

	/**
	 * Handle order updates.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object if provided.
	 * @return void
	 */
	public static function on_update_order( $order_id, $order = null ) {
		$order_id = (int) $order_id;
		$dedupe   = 'update_order_' . $order_id;
		if ( isset( self::$request_seen[ $dedupe ] ) ) {
			return;
		}
		self::$request_seen[ $dedupe ] = true;

		if ( ! $order instanceof \WC_Order && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order && 'shop_order' !== $order->get_type() ) {
			return;
		}

		$status = $order ? $order->get_status() : '';
		self::bump( 'orders' );
		self::record_event( 'order_updated', $order_id, $status );
	}

	/**
	 * Handle order status transitions.
	 *
	 * @param int            $order_id   Order ID.
	 * @param string         $old_status Previous status.
	 * @param string         $new_status New status.
	 * @param \WC_Order|null $order      Order object.
	 * @return void
	 */
	public static function on_order_status_changed( $order_id, $old_status, $new_status, $order = null ) {
		$order_id = (int) $order_id;
		$dedupe   = 'status_' . $order_id . '_' . $new_status;
		if ( isset( self::$request_seen[ $dedupe ] ) ) {
			return;
		}
		self::$request_seen[ $dedupe ] = true;

		if ( ! $order instanceof \WC_Order && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order && 'shop_order' !== $order->get_type() ) {
			return;
		}

		self::bump( 'orders' );
		self::record_event(
			'status_changed',
			$order_id,
			(string) $new_status,
			[
				'old_status' => str_replace( 'wc-', '', (string) $old_status ),
				'total'      => $order ? (float) $order->get_total() : 0.0,
			]
		);
	}

	/**
	 * Handle order deletion or trashing.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function on_delete_order( $order_id ) {
		$order_id = (int) $order_id;
		$dedupe   = 'delete_order_' . $order_id;
		if ( isset( self::$request_seen[ $dedupe ] ) ) {
			return;
		}
		self::$request_seen[ $dedupe ] = true;

		self::bump( 'orders' );
		self::record_event( 'order_deleted', $order_id, 'deleted' );
	}

	/**
	 * Handle order refunds.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 * @return void
	 */
	public static function on_order_refunded( $order_id, $refund_id = 0 ) {
		$order_id = (int) $order_id;
		$dedupe   = 'refund_' . $order_id . '_' . (int) $refund_id;
		if ( isset( self::$request_seen[ $dedupe ] ) ) {
			return;
		}
		self::$request_seen[ $dedupe ] = true;

		$order  = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		$status = $order ? $order->get_status() : 'refunded';

		self::bump( 'orders' );
		self::record_event( 'order_refunded', $order_id, $status );
	}

	/**
	 * Handle product create/update/delete.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public static function on_product_change( $product_id = 0 ) {
		$dedupe = 'product_' . (int) $product_id;
		if ( isset( self::$request_seen[ $dedupe ] ) ) {
			return;
		}
		self::$request_seen[ $dedupe ] = true;

		self::bump( 'products' );
	}

	/**
	 * Handle product/variation stock changes.
	 *
	 * @param \WC_Product|int $product Product instance or ID.
	 * @return void
	 */
	public static function on_stock_change( $product ) {
		$id     = is_object( $product ) && method_exists( $product, 'get_id' ) ? $product->get_id() : (int) $product;
		$dedupe = 'stock_' . $id;
		if ( isset( self::$request_seen[ $dedupe ] ) ) {
			return;
		}
		self::$request_seen[ $dedupe ] = true;

		self::bump( 'products' );
	}

	/**
	 * Handle customer creation or profile updates.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function on_customer_change( $user_id = 0 ) {
		$dedupe = 'customer_' . (int) $user_id;
		if ( isset( self::$request_seen[ $dedupe ] ) ) {
			return;
		}
		self::$request_seen[ $dedupe ] = true;

		self::bump( 'customers' );
	}
}
