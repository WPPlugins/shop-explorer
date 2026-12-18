<?php
/**
 * MCP tool: shopex/get-tracking.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\ShippingTracking;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetTracking extends T {

	protected $meta = array (
  'name' => 'shopex/get-tracking',
  'label' => 'Get tracking',
  'cat' => 'shipping_tracking',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Returns the shipments (carrier, tracking number, tracking URL, ship date) stored on an order.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1])],['order_id']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $s=array_map(function($x){$x["tracking_url_resolved"]=\SHOPEX\Shipping\SHOPEX_Shipment::resolve_tracking_url($x);$x["carrier_label"]=\SHOPEX\Shipping\SHOPEX_Shipment::carrier_label($x);return $x;},\SHOPEX\Shipping\SHOPEX_Shipment::get_all($o)); return self::ok(["order_id"=>$o->get_id(),"shipments"=>$s]);
	}
}
