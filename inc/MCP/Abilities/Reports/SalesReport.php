<?php
/**
 * MCP tool: shopex/sales-report.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Reports;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class SalesReport extends T {

	protected $meta = array (
  'name' => 'shopex/sales-report',
  'label' => 'Sales report',
  'cat' => 'reports',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Sales totals (orders, items, net revenue after refunds, average order value) for a period; compare=true adds the previous equal period and the % change. Counts completed, processing and on-hold orders.';
	}

	public function input_schema() {
		return T::obj(['period'=>T::p('string','Period.',['enum'=>['today','7d','30d','90d','custom'],'default'=>'30d']),'date_from'=>T::p('string','Y-m-d, with period=custom.'),'date_to'=>T::p('string','Y-m-d, with period=custom.'),'compare'=>T::p('boolean','Compare with previous period.',['default'=>false])]);
	}

	protected function execute( array $input ) {
		[$f,$t]=\SHOPEXPLORER\MCP\Services\StoreReports::range($input["period"]??"30d",$input["date_from"]??"",$input["date_to"]??""); $cur=\SHOPEXPLORER\MCP\Services\StoreReports::totals($f,$t); $r=["current"=>$cur]; if(!empty($input["compare"])){ $days=max(1,(int)((strtotime($t)-strtotime($f))/DAY_IN_SECONDS)+1); $pt=gmdate("Y-m-d",strtotime($f." -1 day")); $pf=gmdate("Y-m-d",strtotime($pt." -".($days-1)." days")); $prev=\SHOPEXPLORER\MCP\Services\StoreReports::totals($pf,$pt); $r["previous"]=$prev; $r["revenue_change_pct"]=$prev["_rev"]>0?round(($cur["_rev"]-$prev["_rev"])/$prev["_rev"]*100,1):null; unset($r["previous"]["_rev"]); } unset($r["current"]["_rev"]); return self::ok($r);
	}
}
