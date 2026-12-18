<?php
/**
 * MCP tool: shopex/update-product.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class UpdateProduct extends T {

	protected $meta = array (
  'name' => 'shopex/update-product',
  'label' => 'Update product',
  'cat' => 'products',
  'pol' => '',
  'scope' => 'publish',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Updates any product field (price, sale price, description, categories, tags, images by media ID, stock, custom meta, status). Works on live products so it needs publish scope. dry_run=true returns old vs new values without saving.';
	}

	public function input_schema() {
		return T::obj(array_merge(['product_id'=>T::p('integer','Product or variation ID.',['minimum'=>1]),'dry_run'=>self::dry_run_schema(false)],SP::field_schema()),['product_id']);
	}

	protected function execute( array $input ) {
		$p=wc_get_product((int)($input["product_id"]??0)); if(!$p){return self::err("product_not_found","Product not found. Use shopex/list-products to find IDs.");} $f=SP::pick($input); if(!$f){return self::err("nothing_to_update","Provide at least one field to change.");} $before=SP::current($p,array_keys($f)); if(!empty($input["dry_run"])){$ch=[]; foreach($f as $k=>$v){$ch[$k]=["from"=>$before[$k]??null,"to"=>$v];} return self::ok(["product_id"=>$p->get_id(),"changes"=>$ch],["dry_run"=>true]);} $e=SP::apply($p,$f); if(is_wp_error($e)){return $e;} $p->save(); return self::ok(["product"=>\SHOPEXPLORER\MCP\Services\StoreFmt::product_brief(wc_get_product($p->get_id())),"updated"=>array_keys($f)]);
	}
}
