<?php
/**
 * MCP tool: shopex/get-invoice-url.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\InvoicesPrinting;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetInvoiceUrl extends T {

	protected $meta = array (
  'name' => 'shopex/get-invoice-url',
  'label' => 'Get invoice URL',
  'cat' => 'invoices_printing',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Returns a signed, session-independent invoice (print/PDF view) URL for an order, usable in a browser or in customer emails.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1])],['order_id']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} return self::ok(["order_id"=>$o->get_id(),"invoice_url"=>\SHOPEXPLORER\MCP\Services\StoreFmt::invoice_url($o)]);
	}
}
