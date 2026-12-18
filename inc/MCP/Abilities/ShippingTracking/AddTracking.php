<?php
/**
 * MCP tool: shopex/add-tracking.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\ShippingTracking;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class AddTracking extends T {

	protected $meta = array (
  'name' => 'shopex/add-tracking',
  'label' => 'Add tracking',
  'cat' => 'shipping_tracking',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Adds a shipment with carrier and tracking number to an order. Use list-carriers for carrier ids. mark_shipped=true also sets the order to completed (WooCommerce then emails the customer).';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'carrier'=>T::p('string','Carrier id from list-carriers, or custom.'),'carrier_name'=>T::p('string','Display name for custom carriers.'),'tracking_number'=>T::p('string','Tracking number.',['minLength'=>1]),'tracking_url'=>T::p('string','Custom tracking URL.'),'ship_date'=>T::p('string','Y-m-d.'),'mark_shipped'=>T::p('boolean','Set order status to completed.',['default'=>false])],['order_id','tracking_number']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $ok=\SHOPEX\Shipping\SHOPEX_Shipment::save($o,["carrier"=>$input["carrier"]??"","carrier_name"=>$input["carrier_name"]??"","tracking_number"=>$input["tracking_number"],"tracking_url"=>$input["tracking_url"]??"","ship_date"=>$input["ship_date"]??""]); if(!$ok){return self::err("tracking_failed","Could not save tracking.");} if(!empty($input["mark_shipped"])){$o->update_status("completed","Marked shipped via MCP.",true);} return self::ok(["order_id"=>$o->get_id(),"shipments"=>\SHOPEX\Shipping\SHOPEX_Shipment::get_all($o),"status"=>$o->get_status()]);
	}
}
