<?php
/**
 * MCP tool: shopex/bulk-update-order-status.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\BulkEdit;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class BulkUpdateOrderStatus extends T {

	protected $meta = array (
  'name' => 'shopex/bulk-update-order-status',
  'label' => 'Bulk update order status',
  'cat' => 'bulk_edit',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Changes the status of up to 100 orders at once. WooCommerce status emails fire as configured. Dry run by default with a per-order preview.';
	}

	public function input_schema() {
		return T::obj(['order_ids'=>T::p('array','Order IDs.',['minItems'=>1,'maxItems'=>100,'items'=>['type'=>'integer']]),'status'=>T::p('string','New status.',['enum'=>['pending','processing','on-hold','completed','cancelled','refunded','failed']]),'dry_run'=>self::dry_run_schema(true)],['order_ids','status']);
	}

	protected function execute( array $input ) {
		$dry = ! isset( $input['dry_run'] ) || ! empty( $input['dry_run'] );
$new = sanitize_key( $input['status'] );
$rows = [];
foreach ( array_slice( array_map( 'absint', $input['order_ids'] ), 0, 100 ) as $id ) {
	$o = wc_get_order( $id );
	if ( ! $o instanceof \WC_Order ) { $rows[] = [ 'order_id' => $id, 'error' => 'not_found' ]; continue; }
	$row = [ 'order_id' => $id, 'from' => $o->get_status(), 'to' => $new ];
	if ( ! $dry && $o->get_status() !== $new ) { $o->update_status( $new, 'Bulk update via MCP.', true ); $row['applied'] = true; }
	$rows[] = $row;
}
return self::ok( [ 'orders' => $rows, 'count' => count( $rows ) ], [ 'dry_run' => $dry ] );
	}
}
