<?php
/**
 * MCP tool: shopex/list-orders.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Orders;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListOrders extends T {

	protected $meta = array (
  'name' => 'shopex/list-orders',
  'label' => 'List orders',
  'cat' => 'orders',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists orders with filters (status, date range, customer, search text) and pagination. Customer details are masked unless the pii policy is on. Use get-order for full detail.';
	}

	public function input_schema() {
		return T::obj(array_merge(T::pg(),['status'=>T::p('array','Order statuses without wc- prefix.',['items'=>['type'=>'string']]),'date_from'=>T::p('string','Y-m-d or Y-m-d H:i:s.'),'date_to'=>T::p('string','Y-m-d or Y-m-d H:i:s.'),'customer_id'=>T::p('integer','WP user ID.'),'search'=>T::p('string','Order number, name or email text.')]));
	}

	protected function execute( array $input ) {
		[ $pg, $pp ] = self::pp( $input );
$a = [ 'limit' => $pp, 'paged' => $pg, 'paginate' => true, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' ];
if ( ! empty( $input['status'] ) ) { $a['status'] = array_map( 'sanitize_key', (array) $input['status'] ); }
$f = $input['date_from'] ?? ''; $t = $input['date_to'] ?? '';
if ( $f && $t ) { $a['date_created'] = $f . '...' . $t; } elseif ( $f ) { $a['date_created'] = '>=' . $f; } elseif ( $t ) { $a['date_created'] = '<=' . $t; }
if ( ! empty( $input['customer_id'] ) ) { $a['customer_id'] = (int) $input['customer_id']; }
if ( ! empty( $input['search'] ) ) { $a['s'] = sanitize_text_field( $input['search'] ); }
$r = wc_get_orders( $a );
return self::ok( [ 'orders' => array_map( [ '\SHOPEXPLORER\MCP\Services\StoreFmt', 'order_brief' ], $r->orders ), 'meta' => \SHOPEXPLORER\MCP\Services\StoreFmt::page_meta( (int) $r->total, $pg, $pp ) ] );
	}
}
