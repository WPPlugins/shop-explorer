<?php
/**
 * Database Manager Class
 *
 * @package ShopExplorer\Database
 * @since 1.0.0
 */

namespace SHOPEXPLORER\Database;

use SHOPEXPLORER\Exceptions\ShopExplorerException;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Database Manager class
 *
 * Handles database operations with WooCommerce integration and HPOS compatibility
 *
 * @since 1.0.0
 */
class DatabaseManager {

	/**
	 * WordPress database instance
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Cache for query results
	 *
	 * @var array
	 */
	private $cache = [];

	/**
	 * Cache expiration time (in seconds)
	 *
	 * @var int
	 */
	private $cache_expiration = 300; // 5 minutes

	/**
	 * Constructor
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb = $wpdb;
	}

	/**
	 * Check if HPOS (High-Performance Order Storage) is enabled
	 *
	 * @return bool
	 */
	public function is_hpos_enabled() {
		return class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) && 
			   \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Get orders with HPOS compatibility
	 *
	 * @param array $args Query arguments
	 * @return array
	 */
	public function get_orders( $args = [] ) {
		$defaults = [
			'limit' => 20,
			'offset' => 0,
			'status' => 'any',
			'orderby' => 'date',
			'order' => 'DESC',
			'meta_query' => [],
			'date_query' => [],
			'search' => '',
		];

		$args = wp_parse_args( $args, $defaults );

		// Use WooCommerce's order query for better compatibility
		if ( function_exists( 'wc_get_orders' ) ) {
			return $this->get_orders_via_wc( $args );
		}

		// Fallback to direct database query
		return $this->get_orders_via_db( $args );
	}

	/**
	 * Get orders using WooCommerce functions
	 *
	 * @param array $args Query arguments
	 * @return array
	 */
	private function get_orders_via_wc( $args ) {
		$wc_args = [
			'limit' => $args['limit'],
			'offset' => $args['offset'],
			'orderby' => $args['orderby'],
			'order' => $args['order'],
			'return' => 'objects',
		];

		// Handle status
		if ( $args['status'] !== 'any' ) {
			$wc_args['status'] = $args['status'];
		}

		// Handle search
		if ( ! empty( $args['search'] ) ) {
			$wc_args['search'] = $args['search'];
		}

		// Handle date query
		if ( ! empty( $args['date_query'] ) ) {
			$wc_args['date_query'] = $args['date_query'];
		}

		// Handle meta query
		if ( ! empty( $args['meta_query'] ) ) {
			$wc_args['meta_query'] = $args['meta_query'];
		}

		$orders = wc_get_orders( $wc_args );
		$formatted_orders = [];

		foreach ( $orders as $order ) {
			$formatted_orders[] = $this->format_order_data( $order );
		}

		return $formatted_orders;
	}

	/**
	 * Get orders via direct database query
	 *
	 * @param array $args Query arguments
	 * @return array
	 */
	private function get_orders_via_db( $args ) {
		if ( $this->is_hpos_enabled() ) {
			return $this->get_orders_hpos( $args );
		} else {
			return $this->get_orders_legacy( $args );
		}
	}

	/**
	 * Get orders from HPOS tables
	 *
	 * @param array $args Query arguments
	 * @return array
	 */
	private function get_orders_hpos( $args ) {
		$cache_key = 'orders_hpos_' . md5( serialize( $args ) );
		$cached = $this->get_cache( $cache_key );
		if ( $cached !== false ) {
			return $cached;
		}

		$orders_table = $this->wpdb->prefix . 'wc_orders';
		$meta_table = $this->wpdb->prefix . 'wc_orders_meta';

		$sql = "SELECT o.*, 
				GROUP_CONCAT(CONCAT(om.meta_key, ':', om.meta_value) SEPARATOR '||') as order_meta
				FROM {$orders_table} o
				LEFT JOIN {$meta_table} om ON o.id = om.order_id";

		$where_conditions = [ "o.type = 'shop_order'" ];
		$sql_params = [];

		// Add status condition
		if ( $args['status'] !== 'any' ) {
			$where_conditions[] = "o.status = %s";
			$sql_params[] = 'wc-' . $args['status'];
		}

		// Add search condition
		if ( ! empty( $args['search'] ) ) {
			$where_conditions[] = "(o.id LIKE %s OR om.meta_value LIKE %s)";
			$sql_params[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$sql_params[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
		}

		// Add date conditions
		if ( ! empty( $args['date_query'] ) ) {
			$date_conditions = $this->build_date_query( $args['date_query'], 'o.date_created_gmt' );
			if ( $date_conditions ) {
				$where_conditions[] = $date_conditions;
			}
		}

		if ( ! empty( $where_conditions ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where_conditions );
		}

		$sql .= ' GROUP BY o.id';
		$sql .= ' ORDER BY o.' . $args['orderby'] . ' ' . $args['order'];
		$sql .= ' LIMIT %d OFFSET %d';

		$sql_params[] = $args['limit'];
		$sql_params[] = $args['offset'];

		$prepared_sql = $this->wpdb->prepare( $sql, $sql_params );
		$results = $this->wpdb->get_results( $prepared_sql, ARRAY_A );

		$orders = [];
		foreach ( $results as $row ) {
			$orders[] = $this->format_hpos_order( $row );
		}

		$this->set_cache( $cache_key, $orders );
		return $orders;
	}

	/**
	 * Get orders from legacy post tables
	 *
	 * @param array $args Query arguments
	 * @return array
	 */
	private function get_orders_legacy( $args ) {
		$cache_key = 'orders_legacy_' . md5( serialize( $args ) );
		$cached = $this->get_cache( $cache_key );
		if ( $cached !== false ) {
			return $cached;
		}

		$posts_table = $this->wpdb->posts;
		$meta_table = $this->wpdb->postmeta;

		$sql = "SELECT p.*, 
				GROUP_CONCAT(CONCAT(pm.meta_key, ':', pm.meta_value) SEPARATOR '||') as post_meta
				FROM {$posts_table} p
				LEFT JOIN {$meta_table} pm ON p.ID = pm.post_id";

		$where_conditions = [ "p.post_type = 'shop_order'" ];
		$sql_params = [];

		// Add status condition
		if ( $args['status'] !== 'any' ) {
			$where_conditions[] = "p.post_status = %s";
			$sql_params[] = 'wc-' . $args['status'];
		}

		// Add search condition
		if ( ! empty( $args['search'] ) ) {
			$where_conditions[] = "(p.ID LIKE %s OR p.post_title LIKE %s OR pm.meta_value LIKE %s)";
			$sql_params[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$sql_params[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$sql_params[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
		}

		// Add date conditions
		if ( ! empty( $args['date_query'] ) ) {
			$date_conditions = $this->build_date_query( $args['date_query'], 'p.post_date' );
			if ( $date_conditions ) {
				$where_conditions[] = $date_conditions;
			}
		}

		if ( ! empty( $where_conditions ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where_conditions );
		}

		$sql .= ' GROUP BY p.ID';
		$sql .= ' ORDER BY p.post_' . $args['orderby'] . ' ' . $args['order'];
		$sql .= ' LIMIT %d OFFSET %d';

		$sql_params[] = $args['limit'];
		$sql_params[] = $args['offset'];

		$prepared_sql = $this->wpdb->prepare( $sql, $sql_params );
		$results = $this->wpdb->get_results( $prepared_sql, ARRAY_A );

		$orders = [];
		foreach ( $results as $row ) {
			$orders[] = $this->format_legacy_order( $row );
		}

		$this->set_cache( $cache_key, $orders );
		return $orders;
	}

	/**
	 * Get products with proper indexing
	 *
	 * @param array $args Query arguments
	 * @return array
	 */
	public function get_products( $args = [] ) {
		$defaults = [
			'limit' => 20,
			'offset' => 0,
			'status' => 'publish',
			'orderby' => 'date',
			'order' => 'DESC',
			'meta_query' => [],
			'search' => '',
			'include_variations' => false,
		];

		$args = wp_parse_args( $args, $defaults );

		// Use WooCommerce's product query for better compatibility
		if ( function_exists( 'wc_get_products' ) ) {
			return $this->get_products_via_wc( $args );
		}

		// Fallback to direct database query
		return $this->get_products_via_db( $args );
	}

	/**
	 * Get products using WooCommerce functions
	 *
	 * @param array $args Query arguments
	 * @return array
	 */
	private function get_products_via_wc( $args ) {
		$wc_args = [
			'limit' => $args['limit'],
			'offset' => $args['offset'],
			'orderby' => $args['orderby'],
			'order' => $args['order'],
			'status' => $args['status'],
			'return' => 'objects',
		];

		// Handle search
		if ( ! empty( $args['search'] ) ) {
			$wc_args['search'] = $args['search'];
		}

		// Handle variations
		if ( ! $args['include_variations'] ) {
			$wc_args['type'] = [ 'simple', 'grouped', 'external', 'variable' ];
		}

		// Handle meta query
		if ( ! empty( $args['meta_query'] ) ) {
			$wc_args['meta_query'] = $args['meta_query'];
		}

		$products = wc_get_products( $wc_args );
		$formatted_products = [];

		foreach ( $products as $product ) {
			$formatted_products[] = $this->format_product_data( $product );
		}

		return $formatted_products;
	}

	/**
	 * Get products via direct database query
	 *
	 * @param array $args Query arguments
	 * @return array
	 */
	private function get_products_via_db( $args ) {
		$cache_key = 'products_' . md5( serialize( $args ) );
		$cached = $this->get_cache( $cache_key );
		if ( $cached !== false ) {
			return $cached;
		}

		$posts_table = $this->wpdb->posts;
		$meta_table = $this->wpdb->postmeta;

		$sql = "SELECT p.*, 
				GROUP_CONCAT(CONCAT(pm.meta_key, ':', pm.meta_value) SEPARATOR '||') as post_meta
				FROM {$posts_table} p
				LEFT JOIN {$meta_table} pm ON p.ID = pm.post_id";

		$where_conditions = [ "p.post_type IN ('product', 'product_variation')" ];
		$sql_params = [];

		// Add status condition
		if ( $args['status'] !== 'any' ) {
			$where_conditions[] = "p.post_status = %s";
			$sql_params[] = $args['status'];
		}

		// Handle variations
		if ( ! $args['include_variations'] ) {
			$where_conditions[] = "p.post_type = 'product'";
		}

		// Add search condition
		if ( ! empty( $args['search'] ) ) {
			$where_conditions[] = "(p.post_title LIKE %s OR p.post_content LIKE %s OR pm.meta_value LIKE %s)";
			$sql_params[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$sql_params[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$sql_params[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
		}

		if ( ! empty( $where_conditions ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where_conditions );
		}

		$sql .= ' GROUP BY p.ID';
		$sql .= ' ORDER BY p.post_' . $args['orderby'] . ' ' . $args['order'];
		$sql .= ' LIMIT %d OFFSET %d';

		$sql_params[] = $args['limit'];
		$sql_params[] = $args['offset'];

		$prepared_sql = $this->wpdb->prepare( $sql, $sql_params );
		$results = $this->wpdb->get_results( $prepared_sql, ARRAY_A );

		$products = [];
		foreach ( $results as $row ) {
			$products[] = $this->format_product_row( $row );
		}

		$this->set_cache( $cache_key, $products );
		return $products;
	}

	/**
	 * Get order count
	 *
	 * @param array $args Query arguments
	 * @return int
	 */
	public function get_order_count( $args = [] ) {
		if ( $this->is_hpos_enabled() ) {
			return $this->get_order_count_hpos( $args );
		} else {
			return $this->get_order_count_legacy( $args );
		}
	}

	/**
	 * Get product count
	 *
	 * @param array $args Query arguments
	 * @return int
	 */
	public function get_product_count( $args = [] ) {
		$cache_key = 'product_count_' . md5( serialize( $args ) );
		$cached = $this->get_cache( $cache_key );
		if ( $cached !== false ) {
			return $cached;
		}

		$where_conditions = [ "post_type = 'product'" ];
		$sql_params = [];

		if ( ! empty( $args['status'] ) && $args['status'] !== 'any' ) {
			$where_conditions[] = "post_status = %s";
			$sql_params[] = $args['status'];
		}

		if ( ! empty( $where_conditions ) ) {
			$where_clause = implode( ' AND ', $where_conditions );
			$sql = $this->wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->wpdb->posts} WHERE {$where_clause}",
				$sql_params
			);
		} else {
			$sql = "SELECT COUNT(*) FROM {$this->wpdb->posts}";
		}

		$count = (int) $this->wpdb->get_var( $sql );
		$this->set_cache( $cache_key, $count );
		
		return $count;
	}

	/**
	 * Update order status
	 *
	 * @param int    $order_id Order ID
	 * @param string $status New status
	 * @return bool
	 */
	public function update_order_status( $order_id, $status ) {
		if ( $this->is_hpos_enabled() ) {
			return $this->update_order_status_hpos( $order_id, $status );
		} else {
			return $this->update_order_status_legacy( $order_id, $status );
		}
	}

	/**
	 * Update product stock
	 *
	 * @param int $product_id Product ID
	 * @param int $stock_quantity Stock quantity
	 * @return bool
	 */
	public function update_product_stock( $product_id, $stock_quantity ) {
		$result = update_post_meta( $product_id, '_stock', $stock_quantity );
		
		// Clear cache
		$this->clear_cache_by_pattern( 'products_' );
		
		return $result !== false;
	}

	/**
	 * Format order data from WooCommerce object
	 *
	 * @param \WC_Order $order Order object
	 * @return array
	 */
	private function format_order_data( $order ) {
		return [
			'id' => $order->get_id(),
			'status' => $order->get_status(),
			'date_created' => $order->get_date_created()->date( 'Y-m-d H:i:s' ),
			'total' => $order->get_total(),
			'currency' => $order->get_currency(),
			'customer_id' => $order->get_customer_id(),
			'billing_email' => $order->get_billing_email(),
			'billing_first_name' => $order->get_billing_first_name(),
			'billing_last_name' => $order->get_billing_last_name(),
			'items' => $this->get_order_items( $order ),
			'meta_data' => $this->get_order_meta( $order ),
		];
	}

	/**
	 * Format product data from WooCommerce object
	 *
	 * @param \WC_Product $product Product object
	 * @return array
	 */
	private function format_product_data( $product ) {
		return [
			'id' => $product->get_id(),
			'name' => $product->get_name(),
			'sku' => $product->get_sku(),
			'price' => $product->get_price(),
			'regular_price' => $product->get_regular_price(),
			'sale_price' => $product->get_sale_price(),
			'stock_quantity' => $product->get_stock_quantity(),
			'stock_status' => $product->get_stock_status(),
			'manage_stock' => $product->get_manage_stock(),
			'type' => $product->get_type(),
			'status' => $product->get_status(),
			'date_created' => $product->get_date_created()->date( 'Y-m-d H:i:s' ),
			'meta_data' => $this->get_product_meta( $product ),
		];
	}

	/**
	 * Get order items
	 *
	 * @param \WC_Order $order Order object
	 * @return array
	 */
	private function get_order_items( $order ) {
		$items = [];
		foreach ( $order->get_items() as $item ) {
			$items[] = [
				'id' => $item->get_id(),
				'name' => $item->get_name(),
				'product_id' => $item->get_product_id(),
				'variation_id' => $item->get_variation_id(),
				'quantity' => $item->get_quantity(),
				'total' => $item->get_total(),
			];
		}
		return $items;
	}

	/**
	 * Get order meta data
	 *
	 * @param \WC_Order $order Order object
	 * @return array
	 */
	private function get_order_meta( $order ) {
		$meta = [];
		foreach ( $order->get_meta_data() as $meta_data ) {
			$data = $meta_data->get_data();
			$meta[ $data['key'] ] = $data['value'];
		}
		return $meta;
	}

	/**
	 * Get product meta data
	 *
	 * @param \WC_Product $product Product object
	 * @return array
	 */
	private function get_product_meta( $product ) {
		$meta = [];
		foreach ( $product->get_meta_data() as $meta_data ) {
			$data = $meta_data->get_data();
			$meta[ $data['key'] ] = $data['value'];
		}
		return $meta;
	}

	/**
	 * Build date query conditions
	 *
	 * @param array  $date_query Date query parameters
	 * @param string $column Column name
	 * @return string
	 */
	private function build_date_query( $date_query, $column ) {
		$conditions = [];

		if ( isset( $date_query['after'] ) ) {
			$conditions[] = $this->wpdb->prepare( "$column >= %s", $date_query['after'] );
		}

		if ( isset( $date_query['before'] ) ) {
			$conditions[] = $this->wpdb->prepare( "$column <= %s", $date_query['before'] );
		}

		return implode( ' AND ', $conditions );
	}

	/**
	 * Format HPOS order data
	 *
	 * @param array $row Database row
	 * @return array
	 */
	private function format_hpos_order( $row ) {
		$meta = $this->parse_meta_string( $row['order_meta'] ?? '' );
		
		return [
			'id' => $row['id'],
			'status' => str_replace( 'wc-', '', $row['status'] ),
			'date_created' => $row['date_created_gmt'],
			'total' => $row['total_amount'] ?? 0,
			'currency' => $row['currency'] ?? 'USD',
			'customer_id' => $row['customer_id'] ?? 0,
			'billing_email' => $meta['_billing_email'] ?? '',
			'billing_first_name' => $meta['_billing_first_name'] ?? '',
			'billing_last_name' => $meta['_billing_last_name'] ?? '',
			'meta_data' => $meta,
		];
	}

	/**
	 * Format legacy order data
	 *
	 * @param array $row Database row
	 * @return array
	 */
	private function format_legacy_order( $row ) {
		$meta = $this->parse_meta_string( $row['post_meta'] ?? '' );
		
		return [
			'id' => $row['ID'],
			'status' => str_replace( 'wc-', '', $row['post_status'] ),
			'date_created' => $row['post_date'],
			'total' => $meta['_order_total'] ?? 0,
			'currency' => $meta['_order_currency'] ?? 'USD',
			'customer_id' => $meta['_customer_user'] ?? 0,
			'billing_email' => $meta['_billing_email'] ?? '',
			'billing_first_name' => $meta['_billing_first_name'] ?? '',
			'billing_last_name' => $meta['_billing_last_name'] ?? '',
			'meta_data' => $meta,
		];
	}

	/**
	 * Format product row data
	 *
	 * @param array $row Database row
	 * @return array
	 */
	private function format_product_row( $row ) {
		$meta = $this->parse_meta_string( $row['post_meta'] ?? '' );
		
		return [
			'id' => $row['ID'],
			'name' => $row['post_title'],
			'sku' => $meta['_sku'] ?? '',
			'price' => $meta['_price'] ?? 0,
			'regular_price' => $meta['_regular_price'] ?? 0,
			'sale_price' => $meta['_sale_price'] ?? '',
			'stock_quantity' => $meta['_stock'] ?? null,
			'stock_status' => $meta['_stock_status'] ?? 'instock',
			'manage_stock' => $meta['_manage_stock'] ?? 'no',
			'type' => $meta['_product_type'] ?? 'simple',
			'status' => $row['post_status'],
			'date_created' => $row['post_date'],
			'meta_data' => $meta,
		];
	}

	/**
	 * Parse meta string into array
	 *
	 * @param string $meta_string Meta string
	 * @return array
	 */
	private function parse_meta_string( $meta_string ) {
		$meta = [];
		if ( empty( $meta_string ) ) {
			return $meta;
		}

		$pairs = explode( '||', $meta_string );
		foreach ( $pairs as $pair ) {
			if ( strpos( $pair, ':' ) !== false ) {
				list( $key, $value ) = explode( ':', $pair, 2 );
				$meta[ $key ] = $value;
			}
		}

		return $meta;
	}

	/**
	 * Get order count for HPOS
	 *
	 * @param array $args Query arguments
	 * @return int
	 */
	private function get_order_count_hpos( $args ) {
		$cache_key = 'order_count_hpos_' . md5( serialize( $args ) );
		$cached = $this->get_cache( $cache_key );
		if ( $cached !== false ) {
			return $cached;
		}

		$where_conditions = [ "type = 'shop_order'" ];
		$sql_params = [];

		if ( ! empty( $args['status'] ) && $args['status'] !== 'any' ) {
			$where_conditions[] = "status = %s";
			$sql_params[] = 'wc-' . $args['status'];
		}

		if ( ! empty( $where_conditions ) ) {
			$where_clause = implode( ' AND ', $where_conditions );
			$sql = $this->wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->wpdb->prefix}wc_orders WHERE {$where_clause}",
				$sql_params
			);
		} else {
			$sql = "SELECT COUNT(*) FROM {$this->wpdb->prefix}wc_orders";
		}

		$count = (int) $this->wpdb->get_var( $sql );
		$this->set_cache( $cache_key, $count );
		
		return $count;
	}

	/**
	 * Get order count for legacy
	 *
	 * @param array $args Query arguments
	 * @return int
	 */
	private function get_order_count_legacy( $args ) {
		$cache_key = 'order_count_legacy_' . md5( serialize( $args ) );
		$cached = $this->get_cache( $cache_key );
		if ( $cached !== false ) {
			return $cached;
		}

		$where_conditions = [ "post_type = 'shop_order'" ];
		$sql_params = [];

		if ( ! empty( $args['status'] ) && $args['status'] !== 'any' ) {
			$where_conditions[] = "post_status = %s";
			$sql_params[] = 'wc-' . $args['status'];
		}

		$sql = "SELECT COUNT(*) FROM {$this->wpdb->posts} WHERE " . implode( ' AND ', $where_conditions );
		
		if ( ! empty( $sql_params ) ) {
			$sql = $this->wpdb->prepare( $sql, $sql_params );
		}

		$count = (int) $this->wpdb->get_var( $sql );
		$this->set_cache( $cache_key, $count );
		
		return $count;
	}

	/**
	 * Update order status for HPOS
	 *
	 * @param int    $order_id Order ID
	 * @param string $status New status
	 * @return bool
	 */
	private function update_order_status_hpos( $order_id, $status ) {
		$result = $this->wpdb->update(
			$this->wpdb->prefix . 'wc_orders',
			[ 'status' => 'wc-' . $status ],
			[ 'id' => $order_id ],
			[ '%s' ],
			[ '%d' ]
		);

		// Clear cache
		$this->clear_cache_by_pattern( 'orders_' );
		
		return $result !== false;
	}

	/**
	 * Update order status for legacy
	 *
	 * @param int    $order_id Order ID
	 * @param string $status New status
	 * @return bool
	 */
	private function update_order_status_legacy( $order_id, $status ) {
		$result = $this->wpdb->update(
			$this->wpdb->posts,
			[ 'post_status' => 'wc-' . $status ],
			[ 'ID' => $order_id ],
			[ '%s' ],
			[ '%d' ]
		);

		// Clear cache
		$this->clear_cache_by_pattern( 'orders_' );
		
		return $result !== false;
	}

	/**
	 * Get cache value
	 *
	 * @param string $key Cache key
	 * @return mixed
	 */
	private function get_cache( $key ) {
		if ( isset( $this->cache[ $key ] ) ) {
			$data = $this->cache[ $key ];
			if ( $data['expires'] > time() ) {
				return $data['value'];
			} else {
				unset( $this->cache[ $key ] );
			}
		}
		return false;
	}

	/**
	 * Set cache value
	 *
	 * @param string $key Cache key
	 * @param mixed  $value Cache value
	 */
	private function set_cache( $key, $value ) {
		$this->cache[ $key ] = [
			'value' => $value,
			'expires' => time() + $this->cache_expiration,
		];
	}

	/**
	 * Clear cache by pattern
	 *
	 * @param string $pattern Cache key pattern
	 */
	private function clear_cache_by_pattern( $pattern ) {
		foreach ( array_keys( $this->cache ) as $key ) {
			if ( strpos( $key, $pattern ) === 0 ) {
				unset( $this->cache[ $key ] );
			}
		}
	}

	/**
	 * Clear all cache
	 */
	public function clear_cache() {
		$this->cache = [];
	}
}