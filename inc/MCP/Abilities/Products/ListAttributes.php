<?php
/**
 * MCP tool: shopex/list-attributes.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Products;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListAttributes extends T {

	protected $meta = array (
  'name' => 'shopex/list-attributes',
  'label' => 'List attributes',
  'cat' => 'products',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists global product attributes (pa_ taxonomies) with their terms, for use in variable products.';
	}

	public function input_schema() {
		return T::obj([]);
	}

	protected function execute( array $input ) {
		$out = [];
foreach ( wc_get_attribute_taxonomies() as $a ) {
	$tn = wc_attribute_taxonomy_name( $a->attribute_name );
	$ts = get_terms( [ 'taxonomy' => $tn, 'hide_empty' => false, 'number' => 100 ] );
	$out[] = [ 'id' => (int) $a->attribute_id, 'name' => $a->attribute_label, 'taxonomy' => $tn, 'terms' => is_wp_error( $ts ) ? [] : wp_list_pluck( $ts, 'name', 'slug' ) ];
}
return self::ok( [ 'attributes' => $out ] );
	}
}
