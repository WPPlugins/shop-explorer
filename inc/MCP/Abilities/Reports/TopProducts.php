<?php
/**
 * MCP tool: shopex/top-products.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Reports;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class TopProducts extends T {

	protected $meta = array (
  'name' => 'shopex/top-products',
  'label' => 'Top products',
  'cat' => 'reports',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Best-selling products in a period by quantity and revenue.';
	}

	public function input_schema() {
		return T::obj(['period'=>T::p('string','Period.',['enum'=>['today','7d','30d','90d','custom'],'default'=>'30d']),'date_from'=>T::p('string','Y-m-d, with period=custom.'),'date_to'=>T::p('string','Y-m-d, with period=custom.'),'limit'=>T::p('integer','Rows.',['minimum'=>1,'maximum'=>50,'default'=>10])]);
	}

	protected function execute( array $input ) {
		[ $f, $t ] = \SHOPEXPLORER\MCP\Services\StoreReports::range( $input['period'] ?? '30d', $input['date_from'] ?? '', $input['date_to'] ?? '' );
$agg = [];
foreach ( \SHOPEXPLORER\MCP\Services\StoreReports::orders( $f, $t ) as $o ) {
	foreach ( $o->get_items() as $it ) {
		$id = $it->get_product_id();
		$agg[ $id ] = $agg[ $id ] ?? [ 'product_id' => $id, 'name' => $it->get_name(), 'qty' => 0, 'rev' => 0.0 ];
		$agg[ $id ]['qty'] += $it->get_quantity();
		$agg[ $id ]['rev'] += (float) $it->get_total();
	}
}
usort( $agg, static fn( $a, $b ) => $b['rev'] <=> $a['rev'] );
$rows = array_map( static fn( $r ) => [ 'product_id' => $r['product_id'], 'name' => $r['name'], 'quantity' => $r['qty'], 'revenue' => \SHOPEXPLORER\MCP\Services\StoreFmt::money( $r['rev'] ) ], array_slice( $agg, 0, min( 50, (int) ( $input['limit'] ?? 10 ) ) ) );
return self::ok( [ 'from' => $f, 'to' => $t, 'products' => $rows ] );
	}
}
