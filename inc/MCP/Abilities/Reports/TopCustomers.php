<?php
/**
 * MCP tool: shopex/top-customers.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Reports;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class TopCustomers extends T {

	protected $meta = array (
  'name' => 'shopex/top-customers',
  'label' => 'Top customers',
  'cat' => 'reports',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Top customers by spend in a period. Names/emails are masked unless the pii policy is on.';
	}

	public function input_schema() {
		return T::obj(['period'=>T::p('string','Period.',['enum'=>['today','7d','30d','90d','custom'],'default'=>'30d']),'date_from'=>T::p('string','Y-m-d, with period=custom.'),'date_to'=>T::p('string','Y-m-d, with period=custom.'),'limit'=>T::p('integer','Rows.',['minimum'=>1,'maximum'=>50,'default'=>10])]);
	}

	protected function execute( array $input ) {
		[ $f, $t ] = \SHOPEXPLORER\MCP\Services\StoreReports::range( $input['period'] ?? '30d', $input['date_from'] ?? '', $input['date_to'] ?? '' );
$agg = [];
foreach ( \SHOPEXPLORER\MCP\Services\StoreReports::orders( $f, $t ) as $o ) {
	$k = $o->get_customer_id() ? 'u' . $o->get_customer_id() : 'e' . strtolower( $o->get_billing_email() );
	$agg[ $k ] = $agg[ $k ] ?? [ 'id' => (int) $o->get_customer_id(), 'first' => $o->get_billing_first_name(), 'last' => $o->get_billing_last_name(), 'email' => $o->get_billing_email(), 'orders' => 0, 'spent' => 0.0 ];
	$agg[ $k ]['orders']++;
	$agg[ $k ]['spent'] += (float) $o->get_total();
}
usort( $agg, static fn( $a, $b ) => $b['spent'] <=> $a['spent'] );
$rows = [];
foreach ( array_slice( $agg, 0, min( 50, (int) ( $input['limit'] ?? 10 ) ) ) as $r ) {
	$rows[] = \SHOPEXPLORER\MCP\Services\StoreFmt::person( [ 'first_name' => $r['first'], 'last_name' => $r['last'], 'email' => $r['email'] ], $r['id'] ) + [ 'orders' => $r['orders'], 'spent' => \SHOPEXPLORER\MCP\Services\StoreFmt::money( $r['spent'] ) ];
}
return self::ok( [ 'from' => $f, 'to' => $t, 'customers' => $rows ] );
	}
}
