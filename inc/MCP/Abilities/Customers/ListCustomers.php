<?php
/**
 * MCP tool: shopex/list-customers.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Customers;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListCustomers extends T {

	protected $meta = array (
  'name' => 'shopex/list-customers',
  'label' => 'List customers',
  'cat' => 'customers',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists registered customers with order count and total spent. Names and emails are masked unless the pii policy is enabled.';
	}

	public function input_schema() {
		return T::obj(array_merge(T::pg(),['search'=>T::p('string','Search name/email.')]));
	}

	protected function execute( array $input ) {
		[ $pg, $pp ] = self::pp( $input );
$q = new \WP_User_Query( [ 'role' => 'customer', 'number' => $pp, 'paged' => $pg, 'search' => ! empty( $input['search'] ) ? '*' . esc_attr( $input['search'] ) . '*' : '', 'search_columns' => [ 'user_login', 'user_email', 'display_name' ], 'orderby' => 'registered', 'order' => 'DESC', 'count_total' => true ] );
$rows = [];
foreach ( $q->get_results() as $u ) {
	$c = new \WC_Customer( $u->ID );
	$rows[] = \SHOPEXPLORER\MCP\Services\StoreFmt::person( [ 'first_name' => $c->get_first_name(), 'last_name' => $c->get_last_name(), 'email' => $c->get_email() ], $u->ID ) + [ 'orders' => (int) $c->get_order_count(), 'total_spent' => \SHOPEXPLORER\MCP\Services\StoreFmt::money( $c->get_total_spent() ), 'registered' => $u->user_registered ];
}
return self::ok( [ 'customers' => $rows, 'meta' => \SHOPEXPLORER\MCP\Services\StoreFmt::page_meta( (int) $q->get_total(), $pg, $pp ) ] );
	}
}
