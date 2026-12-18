<?php
/**
 * MCP tool: shopex/create-product.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class CreateProduct extends T {

	protected $meta = array (
  'name' => 'shopex/create-product',
  'label' => 'Create product',
  'cat' => 'products',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Creates a simple or variable product (always saved as draft; use set-product-status to publish). For variable products pass attributes [{name,options[],variation:true}] and variations [{attributes:{name:value},regular_price,sale_price,sku,stock_qty}]. Use list-categories/list-tags for term IDs. For global attributes use the pa_ taxonomy name.';
	}

	public function input_schema() {
		return T::obj(array_merge(['type'=>T::p('string','Product type.',['enum'=>['simple','variable'],'default'=>'simple']),'attributes'=>T::p('array','Attributes.',['maxItems'=>20,'items'=>T::obj(['name'=>T::p('string',''),'options'=>T::p('array','',['items'=>['type'=>'string']]),'variation'=>T::p('boolean',''),'visible'=>T::p('boolean','')],['name'])]),'variations'=>T::p('array','Variations (variable only).',['maxItems'=>100,'items'=>T::obj(['attributes'=>T::p('object','attribute name=>value'),'regular_price'=>T::p('string',''),'sale_price'=>T::p('string',''),'sku'=>T::p('string',''),'stock_qty'=>T::p('integer',''),'stock_status'=>T::p('string',''),'image_id'=>T::p('integer','')])])],SP::field_schema()),['name']);
	}

	protected function execute( array $input ) {
		$f = SP::pick( $input );
if ( ( $f['status'] ?? '' ) === 'publish' ) { return self::err( 'use_set_status', 'New products are saved as draft. Publish with shopex/set-product-status.' ); }
$f['status'] = $f['status'] ?? 'draft';
$p = ( $input['type'] ?? 'simple' ) === 'variable' ? new \WC_Product_Variable() : new \WC_Product_Simple();
$e = SP::apply( $p, $f );
if ( is_wp_error( $e ) ) { return $e; }
if ( ! empty( $input['attributes'] ) ) { $p->set_attributes( SP::attributes( $input['attributes'] ) ); }
$id = $p->save();
$v = [];
if ( $p instanceof \WC_Product_Variable && ! empty( $input['variations'] ) ) { $v = SP::variations( $id, $input['variations'] ); }
return self::ok( [ 'product' => \SHOPEXPLORER\MCP\Services\StoreFmt::product_full( wc_get_product( $id ) ), 'variations_created' => count( $v ) ] );
	}
}
