<?php
/**
 * MCP tool: shopex/update-customer.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Customers;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class UpdateCustomer extends T {

	protected $meta = array (
  'name' => 'shopex/update-customer',
  'label' => 'Update customer',
  'cat' => 'customers',
  'pol' => 'pii',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Updates a customer profile (name, email, billing/shipping address fields). Provide only fields to change.';
	}

	public function input_schema() {
		return T::obj(['customer_id'=>T::p('integer','WP user ID.',['minimum'=>1]),'first_name'=>T::p('string',''),'last_name'=>T::p('string',''),'email'=>T::p('string',''),'billing'=>T::p('object','Billing fields.'),'shipping'=>T::p('object','Shipping fields.')],['customer_id']);
	}

	protected function execute( array $input ) {
		$id = (int) $input['customer_id'];
if ( ! get_userdata( $id ) ) { return self::err( 'customer_not_found', 'Customer not found.' ); }
$c = new \WC_Customer( $id );
foreach ( [ 'first_name', 'last_name' ] as $k ) { if ( isset( $input[ $k ] ) ) { $c->{"set_$k"}( sanitize_text_field( $input[ $k ] ) ); } }
if ( isset( $input['email'] ) ) { if ( ! is_email( $input['email'] ) ) { return self::err( 'invalid_email', 'Invalid email.' ); } $c->set_email( sanitize_email( $input['email'] ) ); }
$keys = [ 'first_name', 'last_name', 'company', 'phone', 'email', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ];
foreach ( [ 'billing', 'shipping' ] as $g ) { foreach ( (array) ( $input[ $g ] ?? [] ) as $k => $v ) { $m = "set_{$g}_{$k}"; if ( in_array( $k, $keys, true ) && method_exists( $c, $m ) ) { $c->$m( sanitize_text_field( $v ) ); } } }
$c->save();
return self::ok( [ 'customer_id' => $id, 'updated' => true ] );
	}
}
