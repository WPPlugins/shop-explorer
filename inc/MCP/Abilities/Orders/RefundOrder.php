<?php
/**
 * MCP tool: shopex/refund-order.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class RefundOrder extends T {

	protected $meta = array (
  'name' => 'shopex/refund-order',
  'label' => 'Refund order',
  'cat' => 'orders',
  'pol' => 'refund',
  'scope' => 'publish',
  'ro' => false,
  'destr' => true,
  'open' => false,
);

	public function description() {
		return 'Records a refund on an order (manual refund record: it does not push money back through the payment gateway). Omit amount for a full refund of the remaining balance. Dry run by default: returns the preview; repeat with dry_run=false to apply.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'amount'=>T::p('number','Refund amount; omit for full remaining.',['minimum'=>0.01]),'reason'=>T::p('string','Refund reason.'),'restock_items'=>T::p('boolean','Return items to stock (full refunds only).',['default'=>false]),'dry_run'=>self::dry_run_schema(true)],['order_id']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $rem=(float)$o->get_total()-(float)$o->get_total_refunded(); $amt=isset($input["amount"])?round((float)$input["amount"],wc_get_price_decimals()):$rem; if($amt<=0||$amt>$rem+0.001){return self::err("invalid_amount","Refund must be between 0.01 and ".wc_format_decimal($rem).".");} $prev=["order_id"=>$o->get_id(),"refund"=>\SHOPEXPLORER\MCP\Services\StoreFmt::money($amt,$o->get_currency()),"remaining_after"=>\SHOPEXPLORER\MCP\Services\StoreFmt::money($rem-$amt,$o->get_currency())]; if(!isset($input["dry_run"])||!empty($input["dry_run"])){return self::ok($prev,["dry_run"=>true]);} $lines=[]; if(!empty($input["restock_items"])&&abs($amt-$rem)<0.001){foreach($o->get_items() as $id=>$it){$q=$it->get_quantity()-abs($o->get_qty_refunded_for_item($id)); if($q>0){$lines[$id]=["qty"=>$q,"refund_total"=>(float)$it->get_total()];}}} $r=wc_create_refund(["order_id"=>$o->get_id(),"amount"=>$amt,"reason"=>sanitize_text_field($input["reason"]??""),"refund_payment"=>false,"restock_items"=>!empty($lines),"line_items"=>$lines]); if(is_wp_error($r)){return $r;} return self::ok($prev+["refund_id"=>$r->get_id(),"applied"=>true]);
	}
}
