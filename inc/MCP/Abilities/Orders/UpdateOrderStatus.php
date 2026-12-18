<?php
/**
 * MCP tool: shopex/update-order-status.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class UpdateOrderStatus extends T {

	protected $meta = array (
  'name' => 'shopex/update-order-status',
  'label' => 'Update order status',
  'cat' => 'orders',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Changes an order\'s status and optionally adds a note. WooCommerce sends its normal status emails. \'Confirm order\' = move pending/on-hold to processing; \'complete\' = completed; \'cancel\' = cancelled.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'status'=>T::p('string','New status.',['enum'=>['pending','processing','on-hold','completed','cancelled','refunded','failed']]),'note'=>T::p('string','Optional private note.')],['order_id','status']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $new=sanitize_key($input["status"]); $old=$o->get_status(); if($old===$new){return self::ok(["order_id"=>$o->get_id(),"status"=>$new,"changed"=>false]);} $o->update_status($new, sanitize_textarea_field($input["note"]??"")."\n(MCP)", true); return self::ok(["order_id"=>$o->get_id(),"from"=>$old,"to"=>$o->get_status(),"changed"=>true]);
	}
}
