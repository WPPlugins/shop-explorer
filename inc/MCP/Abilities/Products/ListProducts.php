<?php
/**
 * MCP tool: shopex/list-products.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListProducts extends T {

	protected $meta = array (
  'name' => 'shopex/list-products',
  'label' => 'List products',
  'cat' => 'products',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists products with filters (search, status, type, category ID, stock status, SKU) and pagination.';
	}

	public function input_schema() {
		return T::obj(array_merge(T::pg(),['search'=>T::p('string','Search text.'),'status'=>T::p('string','Status.',['enum'=>['any','publish','draft','pending','private'],'default'=>'any']),'type'=>T::p('string','Product type.',['enum'=>['simple','variable','grouped','external']]),'category_id'=>T::p('integer','Category term ID.'),'stock_status'=>T::p('string','Stock status.',['enum'=>['instock','outofstock','onbackorder']]),'sku'=>T::p('string','Exact SKU.')]));
	}

	protected function execute( array $input ) {
		[ $pg, $pp ] = self::pp( $input );
$a = [ 'paginate' => true, 'limit' => $pp, 'page' => $pg, 'orderby' => 'date', 'order' => 'DESC', 'status' => ( $input['status'] ?? 'any' ) === 'any' ? [ 'publish', 'draft', 'pending', 'private' ] : [ sanitize_key( $input['status'] ) ] ];
if ( ! empty( $input['search'] ) ) { $a['s'] = sanitize_text_field( $input['search'] ); }
if ( ! empty( $input['type'] ) ) { $a['type'] = sanitize_key( $input['type'] ); }
if ( ! empty( $input['stock_status'] ) ) { $a['stock_status'] = sanitize_key( $input['stock_status'] ); }
if ( ! empty( $input['sku'] ) ) { $a['sku'] = sanitize_text_field( $input['sku'] ); }
if ( ! empty( $input['category_id'] ) ) { $t = get_term( (int) $input['category_id'], 'product_cat' ); if ( $t && ! is_wp_error( $t ) ) { $a['category'] = [ $t->slug ]; } }
$r = wc_get_products( $a );
return self::ok( [ 'products' => array_map( [ '\SHOPEXPLORER\MCP\Services\StoreFmt', 'product_brief' ], $r->products ), 'meta' => \SHOPEXPLORER\MCP\Services\StoreFmt::page_meta( (int) $r->total, $pg, $pp ) ] );
	}
}
