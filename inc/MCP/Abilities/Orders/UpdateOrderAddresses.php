<?php
/**
 * MCP tool: shopex/update-order-addresses.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class UpdateOrderAddresses extends T {

	protected $meta = array (
  'name' => 'shopex/update-order-addresses',
  'label' => 'Update order addresses',
  'cat' => 'orders',
  'pol' => 'pii',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Updates the billing and/or shipping address of an order. Provide only the fields to change.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'billing'=>T::p('object','Billing fields.'),'shipping'=>T::p('object','Shipping fields.')],['order_id']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $keys=["first_name","last_name","company","email","phone","address_1","address_2","city","state","postcode","country"]; $ch=[]; foreach(["billing","shipping"] as $k){ if(!empty($input[$k])&&is_array($input[$k])){ $d=array_map("sanitize_text_field",array_intersect_key($input[$k],array_flip($keys))); $o->set_address(array_merge($o->get_address($k),$d),$k); $ch[]=$k; } } if(!$ch){return self::err("nothing_to_update","Provide billing and/or shipping.");} $o->save(); return self::ok(["order_id"=>$o->get_id(),"updated"=>$ch]);
	}
}
