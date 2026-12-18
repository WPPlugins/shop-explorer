<?php
/**
 * MCP tool: shopex/mark-order-shipped.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\ShippingTracking;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class MarkOrderShipped extends T {

	protected $meta = array (
  'name' => 'shopex/mark-order-shipped',
  'label' => 'Mark order shipped/complete',
  'cat' => 'shipping_tracking',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Marks an order as completed (shipped). WooCommerce sends the completed-order email as configured.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'note'=>T::p('string','Optional note.')],['order_id']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $o->update_status("completed",sanitize_textarea_field($input["note"]??"Marked shipped via MCP."),true); return self::ok(["order_id"=>$o->get_id(),"status"=>$o->get_status()]);
	}
}
