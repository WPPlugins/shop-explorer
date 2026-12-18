<?php
/**
 * MCP tool: shopex/create-order.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class CreateOrder extends T {

	protected $meta = array (
  'name' => 'shopex/create-order',
  'label' => 'Create order (manual)',
  'cat' => 'orders',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Creates a manual order from product IDs and quantities for an existing customer or guest. Totals are calculated by WooCommerce. Status defaults to pending.';
	}

	public function input_schema() {
		return T::obj(['items'=>T::p('array','Line items.',['minItems'=>1,'maxItems'=>50,'items'=>T::obj(['product_id'=>T::p('integer','Product or variation ID.'),'quantity'=>T::p('integer','Quantity.',['minimum'=>1,'default'=>1])],['product_id'])]),'customer_id'=>T::p('integer','Existing WP user ID (0 = guest).',['default'=>0]),'billing'=>T::p('object','Billing address fields (first_name,last_name,email,phone,address_1,city,postcode,country,...).'),'shipping'=>T::p('object','Shipping address fields.'),'status'=>T::p('string','Initial status.',['enum'=>['pending','processing','on-hold','completed','cancelled','refunded','failed'],'default'=>'pending']),'payment_method'=>T::p('string','Payment method title, e.g. Bank transfer.'),'note'=>T::p('string','Private order note.')],['items']);
	}

	protected function execute( array $input ) {
		$o = wc_create_order( [ 'customer_id' => absint( $input['customer_id'] ?? 0 ), 'created_via' => 'shopex-mcp' ] );
if ( is_wp_error( $o ) ) { return $o; }
foreach ( $input['items'] as $it ) {
	$p = wc_get_product( (int) $it['product_id'] );
	if ( ! $p ) { $o->delete( true ); return self::err( 'product_not_found', 'Product ' . (int) $it['product_id'] . ' not found.' ); }
	$o->add_product( $p, max( 1, (int) ( $it['quantity'] ?? 1 ) ) );
}
$keys = [ 'first_name', 'last_name', 'company', 'email', 'phone', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ];
foreach ( [ 'billing', 'shipping' ] as $k ) { if ( ! empty( $input[ $k ] ) && is_array( $input[ $k ] ) ) { $o->set_address( array_map( 'sanitize_text_field', array_intersect_key( $input[ $k ], array_flip( $keys ) ) ), $k ); } }
if ( ! empty( $input['payment_method'] ) ) { $o->set_payment_method_title( sanitize_text_field( $input['payment_method'] ) ); }
$o->calculate_totals();
if ( ! empty( $input['note'] ) ) { $o->add_order_note( sanitize_textarea_field( $input['note'] ) ); }
$o->set_status( sanitize_key( $input['status'] ?? 'pending' ), 'Created via MCP.' );
$o->save();
return self::ok( \SHOPEXPLORER\MCP\Services\StoreFmt::order_full( $o ) );
	}
}
