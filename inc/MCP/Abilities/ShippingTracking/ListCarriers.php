<?php
/**
 * MCP tool: shopex/list-carriers.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\ShippingTracking;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListCarriers extends T {

	protected $meta = array (
  'name' => 'shopex/list-carriers',
  'label' => 'List carriers',
  'cat' => 'shipping_tracking',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists supported shipping carriers (id, name, country) and which are enabled.';
	}

	public function input_schema() {
		return T::obj([]);
	}

	protected function execute( array $input ) {
		$en=\SHOPEX\Shipping\SHOPEX_CarrierRegistry::enabled_ids(); $r=[]; foreach(\SHOPEX\Shipping\SHOPEX_CarrierRegistry::list() as $c){$r[]=["id"=>$c["id"]??"","name"=>$c["name"]??"","country"=>$c["country"]??"","enabled"=>in_array($c["id"]??"",$en,true)];} return self::ok(["carriers"=>$r]);
	}
}
