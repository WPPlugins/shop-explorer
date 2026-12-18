<?php
/**
 * MCP tool: shopex/get-packing-slip-url.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\InvoicesPrinting;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetPackingSlipUrl extends T {

	protected $meta = array (
  'name' => 'shopex/get-packing-slip-url',
  'label' => 'Get Packing slip URL',
  'cat' => 'invoices_printing',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Returns a print URL for the Packing slip of an order. The link carries a nonce for the authenticated user, so it works when opened in a browser logged in as a store admin.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1])],['order_id']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} return self::ok(["order_id"=>$o->get_id(),"url"=>add_query_arg(["action"=>"shopex_print_document","doc_type"=>"packing_slip","order_ids"=>$o->get_id(),"nonce"=>wp_create_nonce("shopex_print_document")],admin_url("admin-post.php"))]);
	}
}
