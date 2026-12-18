<?php
/**
 * MCP tool: shopex/get-analytics.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Reports;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetAnalytics extends T {

	protected $meta = array (
  'name' => 'shopex/get-analytics',
  'label' => 'Shop Explorer analytics',
  'cat' => 'reports',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Reads Shop Explorer analytics: summary, insights, rfm-summary (customer segments), ltv-distribution, dashboard-stats, dashboard-pulse. Optional params object is passed as query args (e.g. period).';
	}

	public function input_schema() {
		return T::obj(['report'=>T::p('string','Which report.',['enum'=>['summary','insights','rfm-summary','ltv-distribution','dashboard-stats','dashboard-pulse']]),'params'=>T::p('object','Optional query args, e.g. {"period":"30d"}.')],['report']);
	}

	protected function execute( array $input ) {
		$map = [ 'summary' => '/analytics/summary', 'insights' => '/analytics/insights', 'rfm-summary' => '/analytics/rfm-summary', 'ltv-distribution' => '/analytics/ltv-distribution', 'dashboard-stats' => '/dashboard/stats', 'dashboard-pulse' => '/dashboard/pulse' ];
$req = new \WP_REST_Request( 'GET', '/shop-explorer/v1' . $map[ $input['report'] ] );
foreach ( (array) ( $input['params'] ?? [] ) as $k => $v ) { if ( is_scalar( $v ) ) { $req->set_param( sanitize_key( $k ), $v ); } }
$res = rest_do_request( $req );
if ( $res->is_error() ) { return $res->as_error(); }
return self::ok( [ 'report' => $input['report'], 'data' => \SHOPEXPLORER\MCP\Safety\Privacy::scrub( $res->get_data() ) ] );
	}
}
