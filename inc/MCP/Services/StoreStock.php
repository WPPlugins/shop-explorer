<?php
/**
 * Stock bucket helper.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Services;

defined( 'ABSPATH' ) || exit;

class StoreStock {

	/**
	 * Out of stock / low stock / backorder buckets (capped).
	 *
	 * @return array{out:array,low:array,backorder:array,counts:array}
	 */
	public static function buckets( int $cap = 300 ): array {
		$out = [];
		$low = [];
		$bo  = [];
		$default_low = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );

		foreach ( wc_get_products( [ 'status' => 'publish', 'limit' => $cap, 'stock_status' => 'outofstock', 'type' => [ 'simple', 'variable', 'variation' ] ] ) as $p ) {
			$out[] = StoreFmt::product_brief( $p );
		}
		foreach ( wc_get_products( [ 'status' => 'publish', 'limit' => $cap, 'stock_status' => 'onbackorder' ] ) as $p ) {
			$bo[] = StoreFmt::product_brief( $p );
		}
		foreach ( wc_get_products( [ 'status' => 'publish', 'limit' => $cap, 'manage_stock' => true, 'stock_status' => 'instock', 'type' => [ 'simple', 'variation' ] ] ) as $p ) {
			$thr = $p->get_low_stock_amount();
			$thr = '' === $thr || null === $thr ? $default_low : (int) $thr;
			if ( null !== $p->get_stock_quantity() && $p->get_stock_quantity() <= $thr ) {
				$row                = StoreFmt::product_brief( $p );
				$row['threshold']   = $thr;
				$low[]              = $row;
			}
		}
		return [ 'out' => $out, 'low' => $low, 'backorder' => $bo, 'counts' => [ 'out' => count( $out ), 'low' => count( $low ), 'backorder' => count( $bo ) ] ];
	}
}
