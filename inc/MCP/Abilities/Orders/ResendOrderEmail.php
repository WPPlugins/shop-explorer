<?php
/**
 * MCP tool: shopex/resend-order-email.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ResendOrderEmail extends T {

	protected $meta = array (
  'name' => 'shopex/resend-order-email',
  'label' => 'Resend order email',
  'cat' => 'orders',
  'pol' => 'customer_email',
  'scope' => 'publish',
  'ro' => false,
  'destr' => false,
  'open' => true,
);

	public function description() {
		return 'Triggers a WooCommerce email for an order again (e.g. customer_processing_order, customer_completed_order, customer_invoice, new_order). Dry run by default.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'email_type'=>T::p('string','WooCommerce email id.',['enum'=>['new_order','customer_processing_order','customer_completed_order','customer_on_hold_order','customer_invoice','customer_refunded_order','customer_note','failed_order']]),'dry_run'=>self::dry_run_schema(true)],['order_id','email_type']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $mail=null; foreach(WC()->mailer()->get_emails() as $e){ if($e->id===$input["email_type"]){$mail=$e;break;} } if(!$mail){return self::err("email_unavailable","That email type is not enabled in WooCommerce.");} if(!isset($input["dry_run"])||!empty($input["dry_run"])){return self::ok(["would_send"=>$input["email_type"],"order_id"=>$o->get_id()],["dry_run"=>true]);} if($input["email_type"]==="customer_note"){return self::err("use_note_tool","Use send-order-note-to-customer.");} $mail->trigger($o->get_id(),$o); return self::ok(["sent"=>$input["email_type"],"order_id"=>$o->get_id()]);
	}
}
