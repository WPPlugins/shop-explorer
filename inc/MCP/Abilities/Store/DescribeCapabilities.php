<?php
/**
 * MCP tool: shopex/describe-capabilities.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Store;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class DescribeCapabilities extends T {

	protected $meta = array (
  'name' => 'shopex/describe-capabilities',
  'label' => 'Describe capabilities',
  'cat' => 'store',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Explains what this MCP server can do, grouped by category, plus which sensitive policies (pii, customer_email, refund, delete, settings) are currently allowed. Call this first when unsure which tool to use.';
	}

	public function input_schema() {
		return T::obj([]);
	}

	protected function execute( array $input ) {
		$pol = [];
foreach ( [ 'pii', 'customer_email', 'refund', 'delete', 'settings' ] as $k ) { $pol[ $k ] = \SHOPEXPLORER\MCP\Safety\Privacy::allows( $k ); }
return self::ok( [
	'plugin'   => 'Shop Explorer',
	'policies' => $pol,
	'automation' => [ 'auto_admin_stock_alerts' => \SHOPEXPLORER\MCP\Automation\StockAutomation::setting( 'auto_admin_stock_alerts' ), 'auto_back_in_stock_customers' => \SHOPEXPLORER\MCP\Automation\StockAutomation::setting( 'auto_back_in_stock_customers' ) ],
	'categories' => [ 'store' => 'overview', 'orders' => 'list/create/status/notes/emails/refund/addresses/delete', 'products' => 'CRUD, variations, status, taxonomy', 'inventory' => 'stock report and updates', 'customers' => 'customers and tags', 'coupons' => 'coupon CRUD', 'reports' => 'sales, top products/customers, analytics', 'invoices_printing' => 'invoice and packing slip URLs, templates', 'shipping_tracking' => 'tracking numbers, carriers, mark shipped', 'expenses' => 'expense CRUD', 'notifications' => 'stock alerts, back-in-stock, custom emails', 'settings_appearance' => 'plugin settings and theme', 'ai' => 'AI status and content', 'bulk_edit' => 'bulk product/order updates', 'rewards' => 'Pro: gift cards, store credit, points' ],
	'tips'     => [ 'Mutating bulk/refund/delete tools default to dry_run=true: preview first, then repeat with dry_run=false.', 'Personal data is masked unless the pii policy is enabled.' ],
] );
	}
}
