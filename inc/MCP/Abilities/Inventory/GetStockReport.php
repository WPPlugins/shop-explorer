<?php
/**
 * MCP tool: shopex/get-stock-report.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Inventory;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetStockReport extends T {

	protected $meta = array (
  'name' => 'shopex/get-stock-report',
  'label' => 'Stock report',
  'cat' => 'inventory',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Reports out-of-stock, low-stock and backordered published products (capped at 100 per list).';
	}

	public function input_schema() {
		return T::obj(['type'=>T::p('string','Which list.',['enum'=>['all','out','low','backorder'],'default'=>'all'])]);
	}

	protected function execute( array $input ) {
		$b = \SHOPEXPLORER\MCP\Services\StoreStock::buckets( 100 );
$t = $input['type'] ?? 'all';
$r = [ 'counts' => $b['counts'] ];
foreach ( [ 'out', 'low', 'backorder' ] as $k ) { if ( 'all' === $t || $k === $t ) { $r[ $k ] = $b[ $k ]; } }
return self::ok( $r );
	}
}
