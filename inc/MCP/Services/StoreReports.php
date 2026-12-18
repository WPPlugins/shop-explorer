<?php
/**
 * Sales aggregation for MCP reports.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Services;

defined( 'ABSPATH' ) || exit;

class StoreReports {

	const STATUSES = [ 'completed', 'processing', 'on-hold' ];

	/** Resolve [from,to] (Y-m-d) for a period keyword. */
	public static function range( string $period, string $from = '', string $to = '' ): array {
		$today = current_time( 'Y-m-d' );
		switch ( $period ) {
			case 'today':
				return [ $today, $today ];
			case '7d':
				return [ gmdate( 'Y-m-d', strtotime( $today . ' -6 days' ) ), $today ];
			case '90d':
				return [ gmdate( 'Y-m-d', strtotime( $today . ' -89 days' ) ), $today ];
			case 'custom':
				return [ $from ?: $today, $to ?: $today ];
			case '30d':
			default:
				return [ gmdate( 'Y-m-d', strtotime( $today . ' -29 days' ) ), $today ];
		}
	}

	/** Orders in range (objects, capped). */
	public static function orders( string $from, string $to, int $cap = 3000 ): array {
		return wc_get_orders( [
			'limit'        => $cap,
			'status'       => self::STATUSES,
			'date_created' => $from . ' 00:00:00...' . $to . ' 23:59:59',
			'type'         => 'shop_order',
		] );
	}

	public static function totals( string $from, string $to ): array {
		$orders = self::orders( $from, $to );
		$rev    = 0.0;
		$items  = 0;
		foreach ( $orders as $o ) {
			$rev   += (float) $o->get_total() - (float) $o->get_total_refunded();
			$items += $o->get_item_count();
		}
		$n = count( $orders );
		return [
			'from'            => $from,
			'to'              => $to,
			'orders'          => $n,
			'items_sold'      => $items,
			'net_revenue'     => StoreFmt::money( $rev ),
			'avg_order_value' => StoreFmt::money( $n ? $rev / $n : 0 ),
			'_rev'            => $rev,
		];
	}
}
