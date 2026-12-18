<?php
/**
 * MCP tool: shopex/list-coupons.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Coupons;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListCoupons extends T {

	protected $meta = array (
  'name' => 'shopex/list-coupons',
  'label' => 'List coupons',
  'cat' => 'coupons',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists coupons (code, type, amount, usage, expiry).';
	}

	public function input_schema() {
		return T::obj(array_merge(T::pg(),['search'=>T::p('string','Code search.')]));
	}

	protected function execute( array $input ) {
		[ $pg, $pp ] = self::pp( $input );
$q = new \WP_Query( [ 'post_type' => 'shop_coupon', 'post_status' => [ 'publish', 'draft', 'pending' ], 'posts_per_page' => $pp, 'paged' => $pg, 's' => sanitize_text_field( $input['search'] ?? '' ), 'fields' => 'ids' ] );
$rows = [];
foreach ( $q->posts as $id ) { $c = new \WC_Coupon( $id ); $rows[] = [ 'id' => $id, 'code' => $c->get_code(), 'type' => $c->get_discount_type(), 'amount' => $c->get_amount(), 'usage' => $c->get_usage_count(), 'limit' => $c->get_usage_limit(), 'expires' => $c->get_date_expires() ? $c->get_date_expires()->date( 'Y-m-d' ) : null, 'status' => $c->get_status() ]; }
return self::ok( [ 'coupons' => $rows, 'meta' => \SHOPEXPLORER\MCP\Services\StoreFmt::page_meta( (int) $q->found_posts, $pg, $pp ) ] );
	}
}
