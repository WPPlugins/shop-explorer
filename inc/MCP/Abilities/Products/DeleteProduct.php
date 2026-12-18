<?php
/**
 * MCP tool: shopex/delete-product.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class DeleteProduct extends T {

	protected $meta = array (
  'name' => 'shopex/delete-product',
  'label' => 'Delete product',
  'cat' => 'products',
  'pol' => 'delete',
  'scope' => 'delete',
  'ro' => false,
  'destr' => true,
  'open' => false,
);

	public function description() {
		return 'Trashes a product (permanently deletes with force=true). Dry run by default.';
	}

	public function input_schema() {
		return T::obj(['product_id'=>T::p('integer','Product or variation ID.',['minimum'=>1]),'force'=>T::p('boolean','Permanent.',['default'=>false]),'dry_run'=>self::dry_run_schema(true)],['product_id']);
	}

	protected function execute( array $input ) {
		$p=wc_get_product((int)($input["product_id"]??0)); if(!$p){return self::err("product_not_found","Product not found. Use shopex/list-products to find IDs.");} $prev=["product"=>\SHOPEXPLORER\MCP\Services\StoreFmt::product_brief($p),"permanent"=>!empty($input["force"])]; if(!isset($input["dry_run"])||!empty($input["dry_run"])){return self::ok($prev,["dry_run"=>true]);} $p->delete(!empty($input["force"])); return self::ok($prev+["deleted"=>true]);
	}
}
