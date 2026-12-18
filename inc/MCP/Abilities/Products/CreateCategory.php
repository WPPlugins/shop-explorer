<?php
/**
 * MCP tool: shopex/create-category.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class CreateCategory extends T {

	protected $meta = array (
  'name' => 'shopex/create-category',
  'label' => 'Create product category',
  'cat' => 'products',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Create product category (returns the existing term if the name already exists).';
	}

	public function input_schema() {
		return T::obj(['name'=>T::p('string','Term name.',['minLength'=>1,'maxLength'=>200]),'parent'=>T::p('integer','Parent term ID (categories only).'),'description'=>T::p('string','Description.')],['name']);
	}

	protected function execute( array $input ) {
		$ex=term_exists($input["name"],"product_cat"); if($ex){return self::ok(["id"=>(int)(is_array($ex)?$ex["term_id"]:$ex),"existing"=>true]);} $r=wp_insert_term(sanitize_text_field($input["name"]),"product_cat",["parent"=>absint($input["parent"]??0),"description"=>sanitize_textarea_field($input["description"]??"")]); if(is_wp_error($r)){return $r;} return self::ok(["id"=>(int)$r["term_id"],"existing"=>false]);
	}
}
