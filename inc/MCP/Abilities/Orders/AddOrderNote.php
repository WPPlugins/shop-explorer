<?php
/**
 * MCP tool: shopex/add-order-note.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class AddOrderNote extends T {

	protected $meta = array (
  'name' => 'shopex/add-order-note',
  'label' => 'Add private order note',
  'cat' => 'orders',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Adds a private (admin-only) note to an order. The customer is NOT notified; use send-order-note-to-customer for that.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'note'=>T::p('string','Note text.',['minLength'=>1,'maxLength'=>2000])],['order_id','note']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $id=$o->add_order_note(sanitize_textarea_field($input["note"]),0,false); return self::ok(["order_id"=>$o->get_id(),"note_id"=>(int)$id]);
	}
}
