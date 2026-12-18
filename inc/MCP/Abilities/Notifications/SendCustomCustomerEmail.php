<?php
/**
 * MCP tool: shopex/send-custom-customer-email.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Notifications;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class SendCustomCustomerEmail extends T {

	protected $meta = array (
  'name' => 'shopex/send-custom-customer-email',
  'label' => 'Send custom email to customer',
  'cat' => 'notifications',
  'pol' => 'customer_email',
  'scope' => 'publish',
  'ro' => false,
  'destr' => false,
  'open' => true,
);

	public function description() {
		return 'Sends a custom email to the customer of an order, wrapped in the WooCommerce email template. Dry run by default (shows masked recipient and subject).';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'subject'=>T::p('string','Email subject.',['minLength'=>1,'maxLength'=>200]),'message'=>T::p('string','Message body (basic HTML allowed).',['minLength'=>1,'maxLength'=>5000]),'dry_run'=>self::dry_run_schema(true)],['order_id','subject','message']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $to=$o->get_billing_email(); if(!is_email($to)){return self::err("no_email","Order has no valid billing email.");} $prev=["to"=>\SHOPEXPLORER\MCP\Services\StoreFmt::person(["email"=>$to])["email"]??"","subject"=>$input["subject"]]; if(!isset($input["dry_run"])||!empty($input["dry_run"])){return self::ok($prev,["dry_run"=>true]);} $body=WC()->mailer()->wrap_message(sanitize_text_field($input["subject"]),wpautop(wp_kses_post($input["message"]))); $sent=wc_mail($to,sanitize_text_field($input["subject"]),$body); return self::ok($prev+["sent"=>(bool)$sent]);
	}
}
