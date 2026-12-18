<?php
/**
 * MCP tool: shopex/list-categories.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListCategories extends T {

	protected $meta = array (
  'name' => 'shopex/list-categories',
  'label' => 'List categories',
  'cat' => 'products',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists product categories (id, name, slug, parent, product count).';
	}

	public function input_schema() {
		return T::obj(['search'=>T::p('string','Name search.'),'limit'=>T::p('integer','Max results.',['minimum'=>1,'maximum'=>100,'default'=>50])]);
	}

	protected function execute( array $input ) {
		$ts=get_terms(["taxonomy"=>"product_cat","hide_empty"=>false,"number"=>min(100,(int)($input["limit"]??50)),"search"=>sanitize_text_field($input["search"]??"")]); if(is_wp_error($ts)){return $ts;} return self::ok(["items"=>array_map(function($t){return ["id"=>$t->term_id,"name"=>$t->name,"slug"=>$t->slug,"parent"=>$t->parent,"count"=>$t->count];},$ts)]);
	}
}
