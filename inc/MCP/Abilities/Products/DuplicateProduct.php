<?php
/**
 * MCP tool: shopex/duplicate-product.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class DuplicateProduct extends T {

	protected $meta = array (
  'name' => 'shopex/duplicate-product',
  'label' => 'Duplicate product',
  'cat' => 'products',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Duplicates a product (including variations) as a draft copy.';
	}

	public function input_schema() {
		return T::obj(['product_id'=>T::p('integer','Product or variation ID.',['minimum'=>1])],['product_id']);
	}

	protected function execute( array $input ) {
		$p = wc_get_product( (int) $input['product_id'] );
if ( ! $p || $p->is_type( 'variation' ) ) { return self::err( 'product_not_found', 'Product not found.' ); }
if ( ! class_exists( 'WC_Admin_Duplicate_Product' ) ) { require_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php'; }
$d = ( new \WC_Admin_Duplicate_Product() )->product_duplicate( $p );
return self::ok( [ 'original' => $p->get_id(), 'copy' => \SHOPEXPLORER\MCP\Services\StoreFmt::product_brief( $d ) ] );
	}
}
