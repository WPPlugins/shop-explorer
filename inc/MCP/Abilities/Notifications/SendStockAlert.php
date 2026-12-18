<?php
/**
 * MCP tool: shopex/send-stock-alert.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Notifications;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class SendStockAlert extends T {

	protected $meta = array (
  'name' => 'shopex/send-stock-alert',
  'label' => 'Send stock alert now',
  'cat' => 'notifications',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => true,
);

	public function description() {
		return 'Emails the store admin (WooCommerce stock recipient or admin email) a digest of out-of-stock and low-stock products right now.';
	}

	public function input_schema() {
		return T::obj([]);
	}

	protected function execute( array $input ) {
		return self::ok(\SHOPEXPLORER\MCP\Automation\StockAutomation::send_admin_digest());
	}
}
