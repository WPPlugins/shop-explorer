<?php
/**
 * MCP tool: shopex/notify-back-in-stock.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Notifications;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class NotifyBackInStock extends T {

	protected $meta = array (
  'name' => 'shopex/notify-back-in-stock',
  'label' => 'Notify back in stock',
  'cat' => 'notifications',
  'pol' => 'customer_email',
  'scope' => 'publish',
  'ro' => false,
  'destr' => false,
  'open' => true,
);

	public function description() {
		return 'Emails customers with on-hold/backordered orders containing the product that it is back in stock (once per order). Dry run by default: lists matching orders without sending.';
	}

	public function input_schema() {
		return T::obj(['product_id'=>T::p('integer','Product or variation ID.',['minimum'=>1]),'dry_run'=>self::dry_run_schema(true)],['product_id']);
	}

	protected function execute( array $input ) {
		$dry=!isset($input["dry_run"])||!empty($input["dry_run"]); $r=\SHOPEXPLORER\MCP\Automation\StockAutomation::notify_back_in_stock((int)$input["product_id"],$dry); return self::ok($r,["dry_run"=>$dry]);
	}
}
