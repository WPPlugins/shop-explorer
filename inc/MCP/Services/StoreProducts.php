<?php
/**
 * Product field application shared by create/update/bulk tools.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Services;

defined( 'ABSPATH' ) || exit;

class StoreProducts {

	const FIELDS = [ 'name', 'sku', 'regular_price', 'sale_price', 'description', 'short_description', 'status', 'categories', 'tags', 'image_id', 'gallery_ids', 'manage_stock', 'stock_qty', 'stock_status', 'backorders', 'weight', 'catalog_visibility', 'featured', 'meta' ];

	/** JSON schema properties for the editable fields. */
	public static function field_schema(): array {
		$p = [ 'StoreTool', 'p' ];
		$s = static fn( $t, $d, $e = [] ) => StoreTool::p( $t, $d, $e );
		return [
			'name'               => $s( 'string', 'Product title.' ),
			'sku'                => $s( 'string', 'SKU.' ),
			'regular_price'      => $s( 'string', 'Regular price, e.g. "19.99".' ),
			'sale_price'         => $s( 'string', 'Sale price; empty string clears it.' ),
			'description'        => $s( 'string', 'Long description (HTML allowed).' ),
			'short_description'  => $s( 'string', 'Short description.' ),
			'status'             => $s( 'string', 'draft, pending, private or publish (publish makes it live).', [ 'enum' => [ 'draft', 'pending', 'private', 'publish' ] ] ),
			'categories'         => $s( 'array', 'Category term IDs (replaces existing).', [ 'items' => [ 'type' => 'integer' ] ] ),
			'tags'               => $s( 'array', 'Tag term IDs (replaces existing).', [ 'items' => [ 'type' => 'integer' ] ] ),
			'image_id'           => $s( 'integer', 'Featured image media ID (0 removes).' ),
			'gallery_ids'        => $s( 'array', 'Gallery media IDs.', [ 'items' => [ 'type' => 'integer' ] ] ),
			'manage_stock'       => $s( 'boolean', 'Track stock quantity.' ),
			'stock_qty'          => $s( 'integer', 'Stock quantity (enables manage_stock).' ),
			'stock_status'       => $s( 'string', 'Stock status.', [ 'enum' => [ 'instock', 'outofstock', 'onbackorder' ] ] ),
			'backorders'         => $s( 'string', 'Backorders.', [ 'enum' => [ 'no', 'notify', 'yes' ] ] ),
			'weight'             => $s( 'string', 'Weight.' ),
			'catalog_visibility' => $s( 'string', 'Visibility.', [ 'enum' => [ 'visible', 'catalog', 'search', 'hidden' ] ] ),
			'featured'           => $s( 'boolean', 'Featured product.' ),
			'meta'               => $s( 'object', 'Custom meta key=>scalar value. Keys starting with "_" are refused.' ),
		];
	}

	/** Current values for the given fields (for previews). */
	public static function current( \WC_Product $p, array $keys ): array {
		$map = [
			'name' => $p->get_name(), 'sku' => $p->get_sku(), 'regular_price' => $p->get_regular_price(), 'sale_price' => $p->get_sale_price(),
			'description' => $p->get_description(), 'short_description' => $p->get_short_description(), 'status' => $p->get_status(),
			'categories' => $p->get_category_ids(), 'tags' => $p->get_tag_ids(), 'image_id' => $p->get_image_id(), 'gallery_ids' => $p->get_gallery_image_ids(),
			'manage_stock' => $p->get_manage_stock(), 'stock_qty' => $p->get_stock_quantity(), 'stock_status' => $p->get_stock_status(),
			'backorders' => $p->get_backorders(), 'weight' => $p->get_weight(), 'catalog_visibility' => $p->get_catalog_visibility(), 'featured' => $p->get_featured(),
		];
		$out = [];
		foreach ( $keys as $k ) {
			if ( array_key_exists( $k, $map ) ) {
				$out[ $k ] = $map[ $k ];
			}
		}
		return $out;
	}

	/** Which of the whitelisted fields were supplied. */
	public static function pick( array $in ): array {
		return array_intersect_key( $in, array_flip( self::FIELDS ) );
	}

	/** True if any price field is touched. */
	public static function touches_price( array $f ): bool {
		return isset( $f['regular_price'] ) || isset( $f['sale_price'] );
	}

	/**
	 * Apply fields to a product object (not saved). Returns error or null.
	 */
	public static function apply( \WC_Product $p, array $f ) {
		if ( isset( $f['name'] ) ) { $p->set_name( sanitize_text_field( $f['name'] ) ); }
		if ( isset( $f['sku'] ) ) {
			try { $p->set_sku( sanitize_text_field( $f['sku'] ) ); } catch ( \Exception $e ) { return new \WP_Error( 'invalid_sku', $e->getMessage() ); }
		}
		if ( isset( $f['regular_price'] ) ) { $p->set_regular_price( wc_format_decimal( $f['regular_price'] ) ); }
		if ( isset( $f['sale_price'] ) ) { $p->set_sale_price( '' === (string) $f['sale_price'] ? '' : wc_format_decimal( $f['sale_price'] ) ); }
		if ( isset( $f['description'] ) ) { $p->set_description( wp_kses_post( $f['description'] ) ); }
		if ( isset( $f['short_description'] ) ) { $p->set_short_description( wp_kses_post( $f['short_description'] ) ); }
		if ( isset( $f['status'] ) ) { $p->set_status( sanitize_key( $f['status'] ) ); }
		if ( isset( $f['categories'] ) ) { $p->set_category_ids( array_map( 'absint', (array) $f['categories'] ) ); }
		if ( isset( $f['tags'] ) ) { $p->set_tag_ids( array_map( 'absint', (array) $f['tags'] ) ); }
		if ( isset( $f['image_id'] ) ) { $p->set_image_id( absint( $f['image_id'] ) ); }
		if ( isset( $f['gallery_ids'] ) ) { $p->set_gallery_image_ids( array_map( 'absint', (array) $f['gallery_ids'] ) ); }
		if ( isset( $f['manage_stock'] ) ) { $p->set_manage_stock( (bool) $f['manage_stock'] ); }
		if ( isset( $f['stock_qty'] ) ) { $p->set_manage_stock( true ); $p->set_stock_quantity( (int) $f['stock_qty'] ); }
		if ( isset( $f['stock_status'] ) ) { $p->set_stock_status( sanitize_key( $f['stock_status'] ) ); }
		if ( isset( $f['backorders'] ) ) { $p->set_backorders( sanitize_key( $f['backorders'] ) ); }
		if ( isset( $f['weight'] ) ) { $p->set_weight( wc_format_decimal( $f['weight'] ) ); }
		if ( isset( $f['catalog_visibility'] ) ) { $p->set_catalog_visibility( sanitize_key( $f['catalog_visibility'] ) ); }
		if ( isset( $f['featured'] ) ) { $p->set_featured( (bool) $f['featured'] ); }
		if ( isset( $f['meta'] ) && is_array( $f['meta'] ) ) {
			foreach ( $f['meta'] as $k => $v ) {
				$k = sanitize_key( (string) $k );
				if ( '' === $k || 0 === strpos( $k, '_' ) || ! is_scalar( $v ) ) {
					return new \WP_Error( 'invalid_meta', 'Meta keys starting with "_" or non-scalar values are not allowed.' );
				}
				$p->update_meta_data( $k, is_string( $v ) ? sanitize_text_field( $v ) : $v );
			}
		}
		return null;
	}

	/** Build attributes from [{name, options[], visible, variation}]. */
	public static function attributes( array $rows ): array {
		$out = [];
		$pos = 0;
		foreach ( $rows as $r ) {
			$name = sanitize_text_field( $r['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$a = new \WC_Product_Attribute();
			$a->set_position( $pos++ );
			$a->set_visible( ! isset( $r['visible'] ) || $r['visible'] );
			$a->set_variation( ! empty( $r['variation'] ) );
			$opts = array_map( 'sanitize_text_field', (array) ( $r['options'] ?? [] ) );
			if ( 0 === strpos( $name, 'pa_' ) && taxonomy_exists( $name ) ) {
				$ids = [];
				foreach ( $opts as $o ) {
					$t = get_term_by( 'slug', sanitize_title( $o ), $name ) ?: get_term_by( 'name', $o, $name );
					if ( ! $t ) {
						$n = wp_insert_term( $o, $name );
						$t = is_wp_error( $n ) ? null : get_term( $n['term_id'], $name );
					}
					if ( $t ) { $ids[] = (int) $t->term_id; }
				}
				$a->set_id( wc_attribute_taxonomy_id_by_name( $name ) );
				$a->set_name( $name );
				$a->set_options( $ids );
			} else {
				$a->set_id( 0 );
				$a->set_name( $name );
				$a->set_options( $opts );
			}
			$out[] = $a;
		}
		return $out;
	}

	/** Create variation children for a variable product. */
	public static function variations( int $parent_id, array $rows ): array {
		$ids = [];
		foreach ( $rows as $r ) {
			$v = new \WC_Product_Variation();
			$v->set_parent_id( $parent_id );
			$attrs = [];
			foreach ( (array) ( $r['attributes'] ?? [] ) as $k => $val ) {
				$attrs[ sanitize_title( (string) $k ) ] = sanitize_text_field( (string) $val );
			}
			$v->set_attributes( $attrs );
			if ( isset( $r['sku'] ) ) { try { $v->set_sku( sanitize_text_field( $r['sku'] ) ); } catch ( \Exception $e ) { continue; } }
			if ( isset( $r['regular_price'] ) ) { $v->set_regular_price( wc_format_decimal( $r['regular_price'] ) ); }
			if ( isset( $r['sale_price'] ) && '' !== $r['sale_price'] ) { $v->set_sale_price( wc_format_decimal( $r['sale_price'] ) ); }
			if ( isset( $r['stock_qty'] ) ) { $v->set_manage_stock( true ); $v->set_stock_quantity( (int) $r['stock_qty'] ); }
			if ( isset( $r['stock_status'] ) ) { $v->set_stock_status( sanitize_key( $r['stock_status'] ) ); }
			if ( isset( $r['image_id'] ) ) { $v->set_image_id( absint( $r['image_id'] ) ); }
			$v->set_status( 'publish' );
			$ids[] = $v->save();
		}
		if ( $ids ) {
			\WC_Product_Variable::sync( $parent_id );
		}
		return $ids;
	}
}
