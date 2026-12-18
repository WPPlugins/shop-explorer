<?php
/**
 * Output formatters for MCP tools.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Services;

use SHOPEXPLORER\MCP\Safety\Privacy;

defined( 'ABSPATH' ) || exit;

class StoreFmt {

	public static function money( $v, string $cur = '' ): string {
		return wc_format_decimal( (float) $v, wc_get_price_decimals() ) . ' ' . ( $cur ?: get_woocommerce_currency() );
	}

	public static function date( $d ): ?string {
		return $d ? $d->date( 'c' ) : null;
	}

	/** Masked address/customer block. */
	public static function person( array $a, int $id = 0 ): array {
		$keys = [ 'first_name', 'last_name', 'company', 'email', 'phone', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ];
		$out  = [];
		foreach ( $keys as $k ) {
			if ( isset( $a[ $k ] ) ) {
				$out[ $k ] = $a[ $k ];
			}
		}
		if ( $id ) {
			$out['id'] = $id;
		}
		return Privacy::customer( $out );
	}

	public static function order_brief( \WC_Order $o ): array {
		return [
			'id'             => $o->get_id(),
			'number'         => $o->get_order_number(),
			'status'         => $o->get_status(),
			'created'        => self::date( $o->get_date_created() ),
			'total'          => self::money( $o->get_total(), $o->get_currency() ),
			'items_count'    => $o->get_item_count(),
			'payment_method' => $o->get_payment_method_title(),
			'customer'       => self::person( [
				'first_name' => $o->get_billing_first_name(),
				'last_name'  => $o->get_billing_last_name(),
				'email'      => $o->get_billing_email(),
			], (int) $o->get_customer_id() ),
		];
	}

	public static function order_full( \WC_Order $o ): array {
		$items = [];
		foreach ( $o->get_items() as $it ) {
			$items[] = [
				'item_id'      => $it->get_id(),
				'product_id'   => $it->get_product_id(),
				'variation_id' => $it->get_variation_id(),
				'name'         => $it->get_name(),
				'quantity'     => $it->get_quantity(),
				'total'        => self::money( $it->get_total(), $o->get_currency() ),
			];
		}
		$ship = [];
		if ( class_exists( '\\SHOPEX\\Shipping\\SHOPEX_Shipment' ) ) {
			$ship = \SHOPEX\Shipping\SHOPEX_Shipment::get_all( $o );
		}
		return array_merge( self::order_brief( $o ), [
			'items'        => $items,
			'subtotal'     => self::money( $o->get_subtotal(), $o->get_currency() ),
			'shipping'     => self::money( $o->get_shipping_total(), $o->get_currency() ),
			'discount'     => self::money( $o->get_discount_total(), $o->get_currency() ),
			'tax'          => self::money( $o->get_total_tax(), $o->get_currency() ),
			'refunded'     => self::money( $o->get_total_refunded(), $o->get_currency() ),
			'billing'      => self::person( $o->get_address( 'billing' ) ),
			'shipping_to'  => self::person( $o->get_address( 'shipping' ) ),
			'customer_note' => $o->get_customer_note(),
			'coupons'      => array_values( $o->get_coupon_codes() ),
			'shipments'    => $ship,
		] );
	}

	public static function product_brief( \WC_Product $p ): array {
		return [
			'id'           => $p->get_id(),
			'parent_id'    => $p->get_parent_id(),
			'name'         => $p->get_name(),
			'type'         => $p->get_type(),
			'status'       => $p->get_status(),
			'sku'          => $p->get_sku(),
			'price'        => (string) $p->get_price(),
			'regular_price' => (string) $p->get_regular_price(),
			'sale_price'   => (string) $p->get_sale_price(),
			'stock_status' => $p->get_stock_status(),
			'manage_stock' => $p->get_manage_stock(),
			'stock_qty'    => $p->get_stock_quantity(),
			'currency'     => get_woocommerce_currency(),
		];
	}

	public static function product_full( \WC_Product $p ): array {
		$out = self::product_brief( $p );
		$out += [
			'description'       => $p->get_description(),
			'short_description' => $p->get_short_description(),
			'categories'        => array_map( static fn( $id ) => [ 'id' => $id, 'name' => ( get_term( $id ) )->name ?? '' ], $p->get_category_ids() ),
			'tags'              => array_map( static fn( $id ) => [ 'id' => $id, 'name' => ( get_term( $id ) )->name ?? '' ], $p->get_tag_ids() ),
			'image_id'          => $p->get_image_id(),
			'gallery_ids'       => $p->get_gallery_image_ids(),
			'permalink'         => get_permalink( $p->get_id() ),
		];
		$attrs = [];
		foreach ( $p->get_attributes() as $a ) {
			if ( $a instanceof \WC_Product_Attribute ) {
				$attrs[] = [ 'name' => $a->get_name(), 'options' => $a->is_taxonomy() ? wp_get_post_terms( $p->get_id(), $a->get_name(), [ 'fields' => 'slugs' ] ) : $a->get_options(), 'variation' => $a->get_variation(), 'visible' => $a->get_visible() ];
			}
		}
		$out['attributes'] = $attrs;
		$meta = [];
		foreach ( $p->get_meta_data() as $m ) {
			$d = $m->get_data();
			if ( 0 !== strpos( (string) $d['key'], '_' ) && is_scalar( $d['value'] ) ) {
				$meta[ $d['key'] ] = $d['value'];
			}
		}
		$out['custom_meta'] = (object) $meta;
		if ( $p instanceof \WC_Product_Variable ) {
			$vs = [];
			foreach ( $p->get_children() as $vid ) {
				$v = wc_get_product( $vid );
				if ( $v ) {
					$row               = self::product_brief( $v );
					$row['attributes'] = $v->get_attributes();
					$vs[]              = $row;
				}
			}
			$out['variations'] = $vs;
		}
		return $out;
	}

	public static function page_meta( int $total, int $page, int $per ): array {
		return [ 'total' => $total, 'page' => $page, 'per_page' => $per, 'total_pages' => (int) ceil( $total / max( 1, $per ) ) ];
	}

	public static function invoice_url( \WC_Order $o ): string {
		$sig = substr( hash_hmac( 'sha256', $o->get_id() . '|' . $o->get_order_key(), wp_salt( 'nonce' ) . 'shopex_invoice' ), 0, 32 );
		return add_query_arg( [ 'action' => 'shopex_print_invoice', 'order_id' => $o->get_id(), 'key' => $o->get_order_key(), 'sig' => $sig ], admin_url( 'admin-post.php' ) );
	}
}
