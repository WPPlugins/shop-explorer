<?php
/**
 * MCP tool: shopex/get-order.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetOrder extends T {

	protected $meta = array (
  'name' => 'shopex/get-order',
  'label' => 'Get order',
  'cat' => 'orders',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Full order detail: line items, totals, refunds, shipments and masked billing/shipping addresses.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1])],['order_id']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} return self::ok( \SHOPEXPLORER\MCP\Services\StoreFmt::order_full( $o ) );
	}
}
