<?php
/**
 * MCP tool: shopex/send-order-note-to-customer.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class SendOrderNoteToCustomer extends T {

	protected $meta = array (
  'name' => 'shopex/send-order-note-to-customer',
  'label' => 'Send note to customer',
  'cat' => 'orders',
  'pol' => 'customer_email',
  'scope' => 'publish',
  'ro' => false,
  'destr' => false,
  'open' => true,
);

	public function description() {
		return 'Adds a customer-facing order note; WooCommerce emails it to the customer and shows it on their order page. Dry run by default: previews the recipient (masked) without sending.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'note'=>T::p('string','Message shown to the customer.',['minLength'=>1,'maxLength'=>2000]),'dry_run'=>self::dry_run_schema(true)],['order_id','note']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $to=\SHOPEXPLORER\MCP\Services\StoreFmt::person(["email"=>$o->get_billing_email()]); if(!empty($input["dry_run"])||!isset($input["dry_run"])){return self::ok(["would_email"=>$to,"note"=>$input["note"]],["dry_run"=>true]);} $id=$o->add_order_note(sanitize_textarea_field($input["note"]),1,false); return self::ok(["order_id"=>$o->get_id(),"note_id"=>(int)$id,"emailed"=>true]);
	}
}
