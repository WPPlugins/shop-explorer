<?php
/**
 * MCP tool: shopex/set-product-status.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class SetProductStatus extends T {

	protected $meta = array (
  'name' => 'shopex/set-product-status',
  'label' => 'Set product status',
  'cat' => 'products',
  'pol' => '',
  'scope' => 'publish',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Publishes a product or moves it to draft/pending/private. Publishing makes it visible on the storefront.';
	}

	public function input_schema() {
		return T::obj(['product_id'=>T::p('integer','Product or variation ID.',['minimum'=>1]),'status'=>T::p('string','Target status.',['enum'=>['publish','draft','pending','private']])],['product_id','status']);
	}

	protected function execute( array $input ) {
		$p=wc_get_product((int)($input["product_id"]??0)); if(!$p){return self::err("product_not_found","Product not found. Use shopex/list-products to find IDs.");} $old=$p->get_status(); $p->set_status(sanitize_key($input["status"])); $p->save(); return self::ok(["product_id"=>$p->get_id(),"from"=>$old,"to"=>$p->get_status()]);
	}
}
