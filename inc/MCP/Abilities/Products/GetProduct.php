<?php
/**
 * MCP tool: shopex/get-product.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetProduct extends T {

	protected $meta = array (
  'name' => 'shopex/get-product',
  'label' => 'Get product',
  'cat' => 'products',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Full product detail including description, categories, tags, images, attributes, custom meta and variations (for variable products).';
	}

	public function input_schema() {
		return T::obj(['product_id'=>T::p('integer','Product or variation ID.',['minimum'=>1])],['product_id']);
	}

	protected function execute( array $input ) {
		$p=wc_get_product((int)($input["product_id"]??0)); if(!$p){return self::err("product_not_found","Product not found. Use shopex/list-products to find IDs.");} return self::ok(\SHOPEXPLORER\MCP\Services\StoreFmt::product_full($p));
	}
}
