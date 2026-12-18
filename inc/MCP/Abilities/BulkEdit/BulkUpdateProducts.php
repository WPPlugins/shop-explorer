<?php
/**
 * MCP tool: shopex/bulk-update-products.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\BulkEdit;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class BulkUpdateProducts extends T {

	protected $meta = array (
  'name' => 'shopex/bulk-update-products',
  'label' => 'Bulk update products',
  'cat' => 'bulk_edit',
  'pol' => '',
  'scope' => 'publish',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Applies the same field changes to up to 100 products (price, sale price, status, categories, tags, stock status, visibility, ...). price_adjust changes prices by a percent or fixed amount instead of setting them. Dry run by default: returns a per-product before/after preview; repeat with dry_run=false to apply.';
	}

	public function input_schema() {
		return T::obj(array_merge(['product_ids'=>T::p('array','Product IDs.',['minItems'=>1,'maxItems'=>100,'items'=>['type'=>'integer']]),'price_adjust'=>T::obj(['type'=>T::p('string','',['enum'=>['percent','fixed']]),'amount'=>T::p('number','Positive to increase, negative to decrease.'),'target'=>T::p('string','',['enum'=>['regular','sale'],'default'=>'regular'])],['type','amount']),'dry_run'=>self::dry_run_schema(true)],array_diff_key(SP::field_schema(),["name"=>1,"sku"=>1,"meta"=>1])),['product_ids']);
	}

	protected function execute( array $input ) {
		$dry = ! isset( $input['dry_run'] ) || ! empty( $input['dry_run'] );
$f = array_diff_key( SP::pick( $input ), [ 'name' => 1, 'sku' => 1, 'meta' => 1 ] );
$adj = $input['price_adjust'] ?? null;
if ( ! $f && ! $adj ) { return self::err( 'nothing_to_update', 'Provide fields to change or price_adjust.' ); }
$rows = [];
foreach ( array_slice( array_map( 'absint', $input['product_ids'] ), 0, 100 ) as $id ) {
	$p = wc_get_product( $id );
	if ( ! $p ) { $rows[] = [ 'product_id' => $id, 'error' => 'not_found' ]; continue; }
	$ff = $f;
	if ( $adj ) {
		$key = ( $adj['target'] ?? 'regular' ) === 'sale' ? 'sale_price' : 'regular_price';
		$cur = (float) ( 'sale_price' === $key ? $p->get_sale_price() : $p->get_regular_price() );
		if ( $cur > 0 ) { $new = 'percent' === $adj['type'] ? $cur * ( 1 + (float) $adj['amount'] / 100 ) : $cur + (float) $adj['amount']; $ff[ $key ] = (string) wc_format_decimal( max( 0, $new ), wc_get_price_decimals() ); }
	}
	$before = SP::current( $p, array_keys( $ff ) );
	$ch = [];
	foreach ( $ff as $k => $v ) { $ch[ $k ] = [ 'from' => $before[ $k ] ?? null, 'to' => $v ]; }
	$row = [ 'product_id' => $id, 'name' => $p->get_name(), 'changes' => $ch ];
	if ( ! $dry && $ff ) {
		$e = SP::apply( $p, $ff );
		if ( is_wp_error( $e ) ) { $row['error'] = $e->get_error_message(); } else { $p->save(); $row['applied'] = true; }
	}
	$rows[] = $row;
}
return self::ok( [ 'products' => $rows, 'count' => count( $rows ) ], [ 'dry_run' => $dry ] );
	}
}
