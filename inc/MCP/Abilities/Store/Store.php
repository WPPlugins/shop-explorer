<?php
/**
 * MCP tool: shopex/get-store-overview.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Store;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class Store extends T {

	protected $meta = array (
  'name' => 'shopex/get-store-overview',
  'label' => 'Store overview',
  'cat' => 'store',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Snapshot of the store: order counts by status, revenue today/7d/30d, low/out-of-stock counts, pending orders and which Shop Explorer modules are enabled. Start here to understand the store.';
	}

	public function input_schema() {
		return T::obj([]);
	}

	protected function execute( array $input ) {
		$c = [];
foreach ( array_keys( wc_get_order_statuses() ) as $s ) { $s = str_replace( 'wc-', '', $s ); $c[ $s ] = (int) wc_orders_count( $s ); }
$rev = [];
foreach ( [ 'today' => 'today', '7d' => '7d', '30d' => '30d' ] as $k => $per ) { [ $f, $t ] = \SHOPEXPLORER\MCP\Services\StoreReports::range( $per ); $x = \SHOPEXPLORER\MCP\Services\StoreReports::totals( $f, $t ); unset( $x['_rev'] ); $rev[ $k ] = $x; }
$b = \SHOPEXPLORER\MCP\Services\StoreStock::buckets( 200 );
$mods = [];
if ( class_exists( '\SHOPEXPLORER\Core\SHOPEX_ModuleRegistry' ) ) { foreach ( \SHOPEXPLORER\Core\SHOPEX_ModuleRegistry::get_enabled_map() as $k => $v ) { $mods[ $k ] = (bool) $v; } }
return self::ok( [ 'store' => get_bloginfo( 'name' ), 'currency' => get_woocommerce_currency(), 'orders_by_status' => $c, 'pending_orders' => ( $c['pending'] ?? 0 ) + ( $c['on-hold'] ?? 0 ), 'sales' => $rev, 'stock' => $b['counts'], 'modules' => $mods, 'pro_active' => defined( 'SHOPEX_PRO_VERSION' ) || class_exists( '\SHOPEXPRO\Inc\Core\BalanceEngine' ) ] );
	}
}
