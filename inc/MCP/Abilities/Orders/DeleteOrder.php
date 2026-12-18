<?php
/**
 * MCP tool: shopex/delete-order.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class DeleteOrder extends T {

	protected $meta = array (
  'name' => 'shopex/delete-order',
  'label' => 'Delete order',
  'cat' => 'orders',
  'pol' => 'delete',
  'scope' => 'delete',
  'ro' => false,
  'destr' => true,
  'open' => false,
);

	public function description() {
		return 'Moves an order to trash (or permanently deletes with force=true). Dry run by default.';
	}

	public function input_schema() {
		return T::obj(['order_id'=>T::p('integer','WooCommerce order ID.',['minimum'=>1]),'force'=>T::p('boolean','Permanent deletion.',['default'=>false]),'dry_run'=>self::dry_run_schema(true)],['order_id']);
	}

	protected function execute( array $input ) {
		$o=wc_get_order((int)($input["order_id"]??0)); if(!$o||!($o instanceof \WC_Order)){return self::err("order_not_found","Order not found. Use shopex/list-orders to find IDs.");} $prev=["order"=>\SHOPEXPLORER\MCP\Services\StoreFmt::order_brief($o),"permanent"=>!empty($input["force"])]; if(!isset($input["dry_run"])||!empty($input["dry_run"])){return self::ok($prev,["dry_run"=>true]);} $o->delete(!empty($input["force"])); return self::ok($prev+["deleted"=>true]);
	}
}
