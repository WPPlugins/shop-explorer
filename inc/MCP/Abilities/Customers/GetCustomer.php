<?php
/**
 * MCP tool: shopex/get-customer.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Customers;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetCustomer extends T {

	protected $meta = array (
  'name' => 'shopex/get-customer',
  'label' => 'Get customer',
  'cat' => 'customers',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Customer profile: masked contact/billing/shipping, order count, total spent, tags and recent orders. Personal fields are masked unless the pii policy is on.';
	}

	public function input_schema() {
		return T::obj(['customer_id'=>T::p('integer','WP user ID.',['minimum'=>1])],['customer_id']);
	}

	protected function execute( array $input ) {
		$id = (int) $input['customer_id'];
if ( ! get_userdata( $id ) ) { return self::err( 'customer_not_found', 'Customer not found.' ); }
$c = new \WC_Customer( $id );
$tags = class_exists( '\SHOPEXPLORER\Modules\SHOPEX_CustomerTagger' ) ? \SHOPEXPLORER\Modules\SHOPEX_CustomerTagger::get_display_tags( $id ) : [];
$orders = wc_get_orders( [ 'customer_id' => $id, 'limit' => 5, 'orderby' => 'date', 'order' => 'DESC' ] );
$F = '\SHOPEXPLORER\MCP\Services\StoreFmt';
return self::ok( [
	'profile' => $F::person( [ 'first_name' => $c->get_first_name(), 'last_name' => $c->get_last_name(), 'email' => $c->get_email() ], $id ),
	'billing' => $F::person( $c->get_billing() ), 'shipping' => $F::person( $c->get_shipping() ),
	'orders' => (int) $c->get_order_count(), 'total_spent' => $F::money( $c->get_total_spent() ), 'tags' => $tags,
	'recent_orders' => array_map( [ $F, 'order_brief' ], $orders ),
] );
	}
}
