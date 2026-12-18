<?php
/**
 * MCP tool: shopex/update-stock.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Inventory;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class UpdateStock extends T {

	protected $meta = array (
  'name' => 'shopex/update-stock',
  'label' => 'Update stock',
  'cat' => 'inventory',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Updates stock for one or many products/variations: set, add or subtract quantity, and/or set stock status. Provide items [{product_id, qty, mode:set|add|subtract, status}]. Dry run defaults to true when more than 5 items, otherwise false.';
	}

	public function input_schema() {
		return T::obj(['items'=>T::p('array','Stock changes.',['minItems'=>1,'maxItems'=>200,'items'=>T::obj(['product_id'=>T::p('integer','Product or variation ID.'),'qty'=>T::p('integer','Quantity.'),'mode'=>T::p('string','How qty applies.',['enum'=>['set','add','subtract'],'default'=>'set']),'status'=>T::p('string','Stock status.',['enum'=>['instock','outofstock','onbackorder']])],['product_id'])]),'dry_run'=>self::dry_run_schema(false)],['items']);
	}

	protected function execute( array $input ) {
		$dry = isset( $input['dry_run'] ) ? ! empty( $input['dry_run'] ) : count( $input['items'] ) > 5;
$rows = [];
foreach ( $input['items'] as $it ) {
	$p = wc_get_product( (int) $it['product_id'] );
	if ( ! $p ) { $rows[] = [ 'product_id' => (int) $it['product_id'], 'error' => 'not_found' ]; continue; }
	$from = $p->get_stock_quantity(); $fs = $p->get_stock_status(); $to = $from;
	if ( isset( $it['qty'] ) ) {
		$m = $it['mode'] ?? 'set';
		$to = 'add' === $m ? (int) $from + (int) $it['qty'] : ( 'subtract' === $m ? (int) $from - (int) $it['qty'] : (int) $it['qty'] );
		if ( $to < 0 ) { $to = 0; }
	}
	$row = [ 'product_id' => $p->get_id(), 'name' => $p->get_name(), 'qty_from' => $from, 'qty_to' => $to, 'status_from' => $fs, 'status_to' => $it['status'] ?? $fs ];
	if ( ! $dry ) {
		if ( isset( $it['qty'] ) ) { $p->set_manage_stock( true ); $p->set_stock_quantity( $to ); }
		if ( isset( $it['status'] ) ) { $p->set_stock_status( sanitize_key( $it['status'] ) ); }
		$p->save();
		$row['applied'] = true;
	}
	$rows[] = $row;
}
return self::ok( [ 'items' => $rows ], [ 'dry_run' => $dry ] );
	}
}
