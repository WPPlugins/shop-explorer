<?php
/**
 * Invoice Renderer Module
 *
 * One document shell shared by the settings preview and every real print /
 * download view. Each template is a CSS theme (body class "t-{id}") plus a
 * small markup variant for its header; the building blocks (meta, parties,
 * items table, totals, notes, footer) are shared.
 *
 * @package SHOPEXPLORER\Modules
 * @since 1.5.0
 */

namespace SHOPEXPLORER\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_InvoiceRenderer {

	const FONT_SANS  = 'Inter, "Segoe UI", system-ui, -apple-system, Roboto, "Helvetica Neue", Arial, sans-serif';
	const FONT_SERIF = '"Iowan Old Style", "Palatino Linotype", Palatino, Georgia, serif';
	const FONT_MONO  = '"SF Mono", Consolas, "Roboto Mono", Menlo, monospace';

	/**
	 * Template ids in display order.
	 */
	const TEMPLATES = [ 'minimal', 'modern', 'classic', 'corporate', 'premium', 'elegant', 'studio', 'aurora', 'swiss', 'noir' ];

	/**
	 * Free template ids.
	 */
	const FREE_TEMPLATES = [ 'minimal', 'modern' ];

	/* ------------------------------------------------------------------
	 * Registry
	 * ------------------------------------------------------------------ */

	/**
	 * Template registry used by the REST API and the settings UI.
	 *
	 * @return array[]
	 */
	public static function get_templates(): array {
		$list = [
			'minimal'   => [ __( 'Minimal', 'shop-explorer' ), __( 'Swiss-clean layout with generous whitespace and hairline rules.', 'shop-explorer' ), [ 'clean', 'light' ] ],
			'modern'    => [ __( 'Modern', 'shop-explorer' ), __( 'SaaS-style invoice with a bold amount card and soft rounded panels.', 'shop-explorer' ), [ 'modern', 'colorful' ] ],
			'classic'   => [ __( 'Classic', 'shop-explorer' ), __( 'Traditional business invoice with ruled boxes and serif headings.', 'shop-explorer' ), [ 'traditional', 'serif' ] ],
			'corporate' => [ __( 'Corporate', 'shop-explorer' ), __( 'Executive layout with a strong top bar and a structured info grid.', 'shop-explorer' ), [ 'business', 'structured' ] ],
			'premium'   => [ __( 'Premium', 'shop-explorer' ), __( 'Luxury ink and gold on textured paper with a fine border frame.', 'shop-explorer' ), [ 'luxury', 'serif' ] ],
			'elegant'   => [ __( 'Elegant', 'shop-explorer' ), __( 'Refined serif typography with a centered masthead and double rules.', 'shop-explorer' ), [ 'serif', 'refined' ] ],
			'studio'    => [ __( 'Studio', 'shop-explorer' ), __( 'Bold editorial design with giant display type and a colour side column.', 'shop-explorer' ), [ 'bold', 'editorial' ] ],
			'aurora'    => [ __( 'Aurora', 'shop-explorer' ), __( 'Soft gradient mesh header with a frosted summary card.', 'shop-explorer' ), [ 'gradient', 'friendly' ] ],
			'swiss'     => [ __( 'Swiss Ledger', 'shop-explorer' ), __( 'Brutalist grid ledger with heavy rules and monospaced numerals.', 'shop-explorer' ), [ 'grid', 'mono' ] ],
			'noir'      => [ __( 'Noir', 'shop-explorer' ), __( 'High-contrast dark header band with a dark totals card.', 'shop-explorer' ), [ 'dark', 'contrast' ] ],
		];

		$out = [];
		foreach ( self::TEMPLATES as $id ) {
			$out[] = [
				'id'          => $id,
				'name'        => $list[ $id ][0],
				'description' => $list[ $id ][1],
				'is_pro'      => ! in_array( $id, self::FREE_TEMPLATES, true ),
				'tags'        => $list[ $id ][2],
			];
		}
		return $out;
	}

	/**
	 * Normalise a template id (accepts the legacy "-pro" suffix).
	 *
	 * @param string $template Template id.
	 * @return string
	 */
	public static function sanitize_template( $template ): string {
		$template = strtolower( trim( (string) $template ) );
		$template = preg_replace( '/-pro$/', '', $template );
		return in_array( $template, self::TEMPLATES, true ) ? $template : 'minimal';
	}

	/* ------------------------------------------------------------------
	 * Entry point
	 * ------------------------------------------------------------------ */

	/**
	 * Render a full standalone invoice document.
	 *
	 * @param string $template      Template id.
	 * @param array  $data          Settings + either an `order` (\WC_Order) or mock data.
	 * @param bool   $is_print_view True for the real print view (toolbar + auto print).
	 * @return string
	 */
	public static function render( string $template, array $data, bool $is_print_view = false ): string {
		$template = self::sanitize_template( $template );
		$d        = self::normalize_data( $data, $is_print_view );
		$d['template'] = $template;

		$method = 'layout_' . $template;
		$inner  = self::$method( $d );

		return self::document( $d, $inner, $is_print_view );
	}

	/* ------------------------------------------------------------------
	 * Data normalisation
	 * ------------------------------------------------------------------ */

	/**
	 * Normalise data from a real \WC_Order or from preview mock data.
	 *
	 * @param array $data          Raw data (settings keys + order or mock keys).
	 * @param bool  $is_print_view Unused, kept for backward compatibility.
	 * @return array
	 */
	public static function normalize_data( array $data, bool $is_print_view = false ): array {
		$order    = $data['order'] ?? null;
		$is_order = $order instanceof \WC_Order;

		$date_format = ! empty( $data['date_format'] ) ? (string) $data['date_format'] : get_option( 'date_format', 'F j, Y' );
		$currency    = $is_order ? $order->get_currency() : ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD' );

		$d = [
			'currency'            => $currency,
			'page'                => ( isset( $data['invoice_page_size'] ) && 'letter' === strtolower( (string) $data['invoice_page_size'] ) ) ? 'Letter' : 'A4',

			// Company.
			'company_name'        => self::str( $data['company_name'] ?? '' ) ?: get_bloginfo( 'name' ),
			'company_tagline'     => self::str( $data['company_tagline'] ?? '' ),
			'company_address'     => self::str( $data['company_address'] ?? '' ),
			'company_city_region' => self::str( $data['company_city_region'] ?? '' ),
			'company_phone'       => self::str( $data['company_phone'] ?? '' ),
			'company_email'       => self::str( $data['company_email'] ?? '' ),
			'company_website'     => self::str( $data['company_website'] ?? '' ),
			'company_tax_id'      => self::str( $data['company_tax_id'] ?? '' ),
			'logo'                => self::resolve_logo( $data['company_logo'] ?? '' ),

			// Colours.
			'color_primary'       => self::hex( $data['color_primary'] ?? '', '#0e9594' ),
			'color_text'          => self::hex( $data['color_text'] ?? '', '#1f2937' ),
			'color_accent'        => self::hex( $data['color_accent'] ?? '', '#f59e0b' ),

			// Toggles.
			'show_company_logo'     => self::flag( $data, 'show_company_logo', true ),
			'show_order_number'     => self::flag( $data, 'show_order_number', true ),
			'show_shipping_row'     => self::flag( $data, 'show_shipping_row', true ),
			'show_discount_row'     => self::flag( $data, 'show_discount_row', true ),
			'show_tax_breakdown'    => self::flag( $data, 'show_tax_breakdown', true ),
			'show_payment_method'   => self::flag( $data, 'show_payment_method', true ),
			'show_customer_notes'   => self::flag( $data, 'show_customer_notes', false ),
			'show_shipping_address' => self::flag( $data, 'show_shipping_address', true ),
			'show_payment_status'   => self::flag( $data, 'show_payment_status', true ),
			'column_sku'            => self::flag( $data, 'column_sku', true ),
			'column_image'          => self::flag( $data, 'column_image', false ),
			'column_attributes'     => self::flag( $data, 'column_attributes', false ),
			'column_tax'            => self::flag( $data, 'column_tax', false ),
			'column_discount'       => self::flag( $data, 'column_discount', false ),

			'footer_text'         => self::str( $data['footer_text'] ?? '' ),
			'legal_text'          => self::str( $data['legal_text'] ?? '' ),
		];

		$src = $is_order ? self::extract_order( $order, $currency, $date_format ) : self::extract_mock( $data, $currency, $date_format );

		$d = array_merge( $d, $src );

		$d['invoice_number'] = self::str( $data['invoice_number'] ?? '' ) ?: ( $is_order ? (string) $order->get_order_number() : 'INV-0001' );
		$d['invoice_date']   = self::str( $data['invoice_date'] ?? '' ) ?: ( $d['order_date'] ?: date_i18n( $date_format ) );

		// Initials for the monogram.
		$d['initials'] = self::initials( $d['company_name'] );

		// Payment status.
		$labels = [
			'paid'      => __( 'Paid', 'shop-explorer' ),
			'due'       => __( 'Due', 'shop-explorer' ),
			'refunded'  => __( 'Refunded', 'shop-explorer' ),
			'cancelled' => __( 'Cancelled', 'shop-explorer' ),
		];
		$d['status_label'] = $labels[ $d['status'] ] ?? $labels['due'];
		if ( $d['show_payment_status'] ) {
			$d['amount_label'] = 'paid' === $d['status'] || 'refunded' === $d['status'] ? __( 'Amount paid', 'shop-explorer' ) : __( 'Amount due', 'shop-explorer' );
		} else {
			$d['amount_label'] = __( 'Total amount', 'shop-explorer' );
		}
		$d['amount'] = $d['net_total'] ?: $d['grand_total'];

		// Meta list (label => value), only non-empty values.
		$meta = [];
		$meta['invoice_number'] = [ __( 'Invoice no.', 'shop-explorer' ), $d['invoice_number'] ];
		$meta['invoice_date']   = [ __( 'Invoice date', 'shop-explorer' ), $d['invoice_date'] ];
		if ( $d['show_order_number'] && '' !== $d['order_number'] ) {
			$meta['order_number'] = [ __( 'Order no.', 'shop-explorer' ), '#' . ltrim( $d['order_number'], '#' ) ];
		}
		if ( '' !== $d['order_date'] && $d['order_date'] !== $d['invoice_date'] ) {
			$meta['order_date'] = [ __( 'Order date', 'shop-explorer' ), $d['order_date'] ];
		}
		if ( $d['show_payment_method'] && '' !== $d['payment_method'] ) {
			$meta['payment_method'] = [ __( 'Payment', 'shop-explorer' ), $d['payment_method'] ];
		}
		if ( '' !== $d['shipping_method'] ) {
			$meta['shipping_method'] = [ __( 'Shipping', 'shop-explorer' ), $d['shipping_method'] ];
		}
		$d['meta'] = $meta;

		// Ship-to visibility.
		if ( ! $d['show_shipping_address'] ) {
			$d['ship'] = null;
		}

		// Totals display rows (respecting toggles).
		$rows   = [];
		$rows[] = [ 'subtotal', __( 'Subtotal', 'shop-explorer' ), $d['subtotal'] ];
		if ( $d['show_discount_row'] && '' !== $d['discount'] ) {
			$rows[] = [ 'discount', $d['discount_label'] ?: __( 'Discount', 'shop-explorer' ), $d['discount'] ];
		}
		if ( $d['show_shipping_row'] && '' !== $d['shipping'] ) {
			$rows[] = [ 'shipping', __( 'Shipping', 'shop-explorer' ), $d['shipping'] ];
		}
		foreach ( $d['fees'] as $fee ) {
			$rows[] = [ 'fee', $fee[0], $fee[1] ];
		}
		if ( $d['show_tax_breakdown'] ) {
			foreach ( $d['taxes'] as $tax ) {
				$rows[] = [ 'tax', $tax[0], $tax[1] ];
			}
		}
		$d['total_rows'] = $rows;

		return $d;
	}

	/**
	 * Pull everything we need from a real order.
	 */
	private static function extract_order( \WC_Order $order, string $currency, string $date_format ): array {
		$money = function ( $amount ) use ( $currency ) {
			return self::money( $amount, $currency );
		};

		$items = [];
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			$image   = '';
			if ( $product ) {
				$image_id = $product->get_image_id();
				if ( ! $image_id && $product->get_parent_id() ) {
					$parent   = wc_get_product( $product->get_parent_id() );
					$image_id = $parent ? $parent->get_image_id() : 0;
				}
				if ( $image_id ) {
					$image = (string) wp_get_attachment_image_url( $image_id, 'thumbnail' );
				}
			}

			$attrs = [];
			foreach ( $item->get_formatted_meta_data() as $meta ) {
				$attrs[] = [
					self::plain( $meta->display_key ),
					self::plain( $meta->display_value ),
				];
			}

			$qty      = (float) $item->get_quantity();
			$qty_div  = $qty > 0 ? $qty : 1;
			$discount = max( 0, (float) $item->get_subtotal() - (float) $item->get_total() );
			$tax      = (float) $item->get_total_tax();

			$items[] = [
				'name'     => self::plain( $item->get_name() ),
				'sku'      => $product ? (string) $product->get_sku() : '',
				'image'    => $image,
				'attrs'    => $attrs,
				'qty'      => wc_stock_amount( $qty ),
				'price'    => $money( (float) $item->get_subtotal() / $qty_div ),
				'tax'      => $tax > 0 ? $money( $tax ) : '',
				'discount' => $discount > 0 ? $money( -$discount ) : '',
				'total'    => $money( $item->get_total() ),
			];
		}

		// Discount label with coupon codes.
		$discount_label = __( 'Discount', 'shop-explorer' );
		$codes          = method_exists( $order, 'get_coupon_codes' ) ? $order->get_coupon_codes() : [];
		if ( $codes ) {
			$discount_label .= ' (' . strtoupper( implode( ', ', $codes ) ) . ')';
		}

		$fees = [];
		foreach ( $order->get_fees() as $fee ) {
			$fees[] = [ self::plain( $fee->get_name() ), $money( $fee->get_total() ) ];
		}

		$taxes = [];
		foreach ( $order->get_tax_totals() as $tax ) {
			$taxes[] = [ self::plain( $tax->label ), $money( $tax->amount ) ];
		}
		if ( ! $taxes && (float) $order->get_total_tax() > 0 ) {
			$taxes[] = [ __( 'Tax', 'shop-explorer' ), $money( $order->get_total_tax() ) ];
		}

		$refunded  = (float) $order->get_total_refunded();
		$total     = (float) $order->get_total();
		$status    = $order->get_status();
		$pay_state = 'due';
		if ( 'refunded' === $status || ( $refunded > 0 && $refunded >= $total ) ) {
			$pay_state = 'refunded';
		} elseif ( in_array( $status, [ 'cancelled', 'failed' ], true ) ) {
			$pay_state = 'cancelled';
		} elseif ( $order->is_paid() ) {
			$pay_state = 'paid';
		}

		// Parties.
		$bill_fields = [
			'company'   => $order->get_billing_company(),
			'address_1' => $order->get_billing_address_1(),
			'address_2' => $order->get_billing_address_2(),
			'city'      => $order->get_billing_city(),
			'state'     => $order->get_billing_state(),
			'postcode'  => $order->get_billing_postcode(),
			'country'   => $order->get_billing_country(),
		];
		$ship_fields = [
			'company'   => $order->get_shipping_company(),
			'address_1' => $order->get_shipping_address_1(),
			'address_2' => $order->get_shipping_address_2(),
			'city'      => $order->get_shipping_city(),
			'state'     => $order->get_shipping_state(),
			'postcode'  => $order->get_shipping_postcode(),
			'country'   => $order->get_shipping_country(),
		];

		$bill_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$ship_name = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );

		$bill = [
			'name'  => $bill_name ?: ( $order->get_billing_company() ?: __( 'Guest customer', 'shop-explorer' ) ),
			'lines' => self::address_lines( $bill_fields, $bill_name ? '' : $order->get_billing_company() ),
			'phone' => (string) $order->get_billing_phone(),
			'email' => (string) $order->get_billing_email(),
		];

		$ship = null;
		$has_ship = '' !== trim( $ship_fields['address_1'] . $ship_fields['city'] . $ship_fields['postcode'] );
		if ( $has_ship ) {
			$norm = function ( $a, $n ) {
				return strtolower( preg_replace( '/\s+/', '', $n . '|' . implode( '|', $a ) ) );
			};
			if ( $norm( $ship_fields, $ship_name ) !== $norm( $bill_fields, $bill_name ) ) {
				$ship = [
					'name'  => $ship_name ?: $bill['name'],
					'lines' => self::address_lines( $ship_fields, '' ),
					'phone' => method_exists( $order, 'get_shipping_phone' ) ? (string) $order->get_shipping_phone() : '',
					'email' => '',
				];
			}
		}

		$created = $order->get_date_created();
		$paid    = $order->get_date_paid() ?: $order->get_date_completed();

		return [
			'items'           => $items,
			'bill'            => $bill,
			'ship'            => $ship,
			'customer_note'   => self::str( $order->get_customer_note() ),
			'order_number'    => (string) $order->get_order_number(),
			'order_date'      => $created ? wc_format_datetime( $created, $date_format ) : '',
			'paid_date'       => ( $paid && 'paid' === $pay_state ) ? wc_format_datetime( $paid, $date_format ) : '',
			'payment_method'  => self::plain( $order->get_payment_method_title() ),
			'shipping_method' => self::plain( $order->get_shipping_method() ),
			'status'          => $pay_state,
			'subtotal'        => $money( $order->get_subtotal() ),
			'discount'        => (float) $order->get_total_discount() > 0 ? $money( -1 * (float) $order->get_total_discount() ) : '',
			'discount_label'  => $discount_label,
			'shipping'        => (float) $order->get_shipping_total() > 0 ? $money( $order->get_shipping_total() ) : ( $order->get_shipping_method() ? __( 'Free', 'shop-explorer' ) : '' ),
			'fees'            => $fees,
			'taxes'           => $taxes,
			'grand_total'     => $money( $total ),
			'refunded'        => $refunded > 0 ? $money( -$refunded ) : '',
			'net_total'       => $refunded > 0 ? $money( $total - $refunded ) : '',
		];
	}

	/**
	 * Normalise preview / legacy mock data (numbers are formatted here).
	 */
	private static function extract_mock( array $data, string $currency, string $date_format ): array {
		$money = function ( $amount ) use ( $currency ) {
			return self::money( $amount, $currency );
		};
		$num = function ( $v ) {
			return is_numeric( $v ) ? (float) $v : null;
		};

		$items    = [];
		$subtotal = 0.0;
		foreach ( (array) ( $data['items'] ?? [] ) as $it ) {
			if ( ! is_array( $it ) ) {
				continue;
			}
			$qty   = max( 1, (float) ( $it['quantity'] ?? 1 ) );
			$price = $num( $it['price'] ?? null );
			$disc  = (float) ( $num( $it['discount'] ?? 0 ) ?? 0 );
			$tax   = (float) ( $num( $it['tax'] ?? 0 ) ?? 0 );
			$total = $num( $it['total'] ?? null );
			if ( null === $total && null !== $price ) {
				$total = $price * $qty - $disc;
			}
			$subtotal += ( null !== $price ) ? $price * $qty : (float) $total;

			$attrs = [];
			if ( ! empty( $it['attributes'] ) ) {
				if ( is_array( $it['attributes'] ) ) {
					foreach ( $it['attributes'] as $k => $v ) {
						$attrs[] = is_array( $v ) ? [ self::plain( $v[0] ?? '' ), self::plain( $v[1] ?? '' ) ] : [ self::plain( $k ), self::plain( $v ) ];
					}
				} else {
					foreach ( preg_split( '/<br\s*\/?>|\n/i', (string) $it['attributes'] ) as $line ) {
						$parts = array_map( 'trim', explode( ':', self::plain( $line ), 2 ) );
						if ( '' !== $parts[0] ) {
							$attrs[] = [ $parts[0], $parts[1] ?? '' ];
						}
					}
				}
			}

			$img = (string) ( $it['image'] ?? '' );
			if ( false !== strpos( $img, 'placeholder.com' ) ) {
				$img = '';
			}

			$items[] = [
				'name'     => self::plain( $it['name'] ?? __( 'Product', 'shop-explorer' ) ),
				'sku'      => self::plain( ( $it['sku'] ?? '' ) === '-' ? '' : ( $it['sku'] ?? '' ) ),
				'image'    => $img,
				'attrs'    => $attrs,
				'qty'      => $qty == (int) $qty ? (int) $qty : $qty,
				'price'    => null !== $price ? $money( $price ) : self::plain( $it['price'] ?? '' ),
				'tax'      => $tax > 0 ? $money( $tax ) : '',
				'discount' => $disc > 0 ? $money( -$disc ) : '',
				'total'    => null !== $total ? $money( $total ) : self::plain( $it['total'] ?? '' ),
			];
		}

		$c        = (array) ( $data['customer'] ?? [] );
		$lines    = [];
		$addr_src = $c['lines'] ?? null;
		if ( is_array( $addr_src ) ) {
			$lines = array_values( array_filter( array_map( [ __CLASS__, 'plain' ], $addr_src ) ) );
		} else {
			foreach ( [ 'company', 'address', 'city', 'country' ] as $k ) {
				if ( ! empty( $c[ $k ] ) ) {
					foreach ( preg_split( '/\n/', (string) $c[ $k ] ) as $l ) {
						if ( '' !== trim( $l ) ) {
							$lines[] = self::plain( $l );
						}
					}
				}
			}
		}
		$bill = [
			'name'  => self::plain( $c['name'] ?? __( 'Valued Customer', 'shop-explorer' ) ),
			'lines' => $lines,
			'phone' => self::plain( $c['phone'] ?? '' ),
			'email' => self::plain( $c['email'] ?? '' ),
		];

		$ship = null;
		if ( ! empty( $data['shipping_address'] ) && is_array( $data['shipping_address'] ) ) {
			$s    = $data['shipping_address'];
			$ship = [
				'name'  => self::plain( $s['name'] ?? $bill['name'] ),
				'lines' => array_values( array_filter( array_map( [ __CLASS__, 'plain' ], (array) ( $s['lines'] ?? [] ) ) ) ),
				'phone' => self::plain( $s['phone'] ?? '' ),
				'email' => '',
			];
		}

		$sub      = $num( $data['subtotal'] ?? null ) ?? $subtotal;
		$discount = (float) ( $num( $data['discount'] ?? 0 ) ?? 0 );
		$shipping = (float) ( $num( $data['shipping'] ?? 0 ) ?? 0 );
		$fees     = [];
		$fee_sum  = 0.0;
		foreach ( (array) ( $data['fees'] ?? [] ) as $fee ) {
			$fees[]   = [ self::plain( $fee[0] ?? __( 'Fee', 'shop-explorer' ) ), $money( (float) ( $fee[1] ?? 0 ) ) ];
			$fee_sum += (float) ( $fee[1] ?? 0 );
		}
		$taxes   = [];
		$tax_sum = 0.0;
		if ( ! empty( $data['taxes'] ) && is_array( $data['taxes'] ) ) {
			foreach ( $data['taxes'] as $t ) {
				$taxes[]  = [ self::plain( $t[0] ?? __( 'Tax', 'shop-explorer' ) ), $money( (float) ( $t[1] ?? 0 ) ) ];
				$tax_sum += (float) ( $t[1] ?? 0 );
			}
		} elseif ( ! empty( $data['tax'] ) && is_numeric( $data['tax'] ) ) {
			$taxes[] = [ __( 'Tax', 'shop-explorer' ), $money( (float) $data['tax'] ) ];
			$tax_sum = (float) $data['tax'];
		}
		$total    = $num( $data['total'] ?? null ) ?? ( $sub - $discount + $shipping + $fee_sum + $tax_sum );
		$refunded = (float) ( $num( $data['refunded'] ?? 0 ) ?? 0 );

		$status = in_array( $data['status'] ?? '', [ 'paid', 'due', 'refunded', 'cancelled' ], true ) ? $data['status'] : ( ! empty( $data['is_paid'] ) ? 'paid' : 'due' );

		return [
			'items'           => $items,
			'bill'            => $bill,
			'ship'            => $ship,
			'customer_note'   => self::str( $data['customer_note'] ?? ( $c['note'] ?? '' ) ),
			'order_number'    => self::plain( $data['order_number'] ?? ( $data['order_id'] ?? '' ) ),
			'order_date'      => self::plain( $data['order_date'] ?? '' ),
			'paid_date'       => 'paid' === $status ? self::plain( $data['paid_date'] ?? '' ) : '',
			'payment_method'  => self::plain( $data['payment_method'] ?? '' ),
			'shipping_method' => self::plain( $data['shipping_method'] ?? '' ),
			'status'          => $status,
			'subtotal'        => $money( $sub ),
			'discount'        => $discount > 0 ? $money( -$discount ) : '',
			'discount_label'  => self::plain( $data['discount_label'] ?? '' ),
			'shipping'        => $shipping > 0 ? $money( $shipping ) : '',
			'fees'            => $fees,
			'taxes'           => $taxes,
			'grand_total'     => $money( $total ),
			'refunded'        => $refunded > 0 ? $money( -$refunded ) : '',
			'net_total'       => $refunded > 0 ? $money( $total - $refunded ) : '',
		];
	}

	/**
	 * Realistic server-side preview data (only settings come from the client).
	 *
	 * @param int $count Optional number of items (stress test); 0 = default set.
	 * @return array Mock data keys understood by normalize_data().
	 */
	public static function mock_data( int $count = 0 ): array {
		$catalog = [
			[ 'Aurora Wireless Noise-Cancelling Headphones', 'AUR-HP-200', [ [ 'Color', 'Midnight Black' ], [ 'Warranty', '2 years' ] ], 1, 249.00, 0, '#1e293b', '#475569' ],
			[ 'Organic Cotton Crew T-Shirt', 'OCT-TS-M', [ [ 'Size', 'M' ], [ 'Color', 'Sage Green' ] ], 3, 29.00, 0, '#65a30d', '#bef264' ],
			[ 'Handcrafted Ceramic Pour-Over Coffee Set with Bamboo Stand and Reusable Stainless Filter', 'HCC-PO-01', [], 1, 89.50, 8.95, '#b45309', '#fcd34d' ],
			[ 'Full-Grain Leather Card Wallet', 'LCW-BR', [ [ 'Color', 'Cognac' ] ], 2, 45.00, 0, '', '' ],
			[ 'Recycled Glass Water Bottle 750 ml', 'RGB-750', [ [ 'Lid', 'Bamboo' ] ], 2, 19.90, 0, '#0e7490', '#67e8f9' ],
		];
		if ( $count <= 0 ) {
			$count = 4;
		}

		$items    = [];
		$subtotal = 0.0;
		$disc_sum = 0.0;
		for ( $i = 0; $i < $count; $i++ ) {
			$c     = $catalog[ $i % count( $catalog ) ];
			$name  = $i >= count( $catalog ) ? $c[0] . ' #' . ( $i + 1 ) : $c[0];
			$line  = $c[4] * $c[3];
			$items[] = [
				'name'       => $name,
				'sku'        => $c[1],
				'attributes' => $c[2],
				'quantity'   => $c[3],
				'price'      => $c[4],
				'discount'   => $c[5],
				'tax'        => round( ( $line - $c[5] ) * 0.05, 2 ),
				'image'      => $c[6] ? self::mock_thumb( $c[6], $c[7] ) : '',
			];
			$subtotal += $line;
			$disc_sum += $c[5];
		}
		$shipping = 12.00;
		$tax      = round( ( $subtotal - $disc_sum + $shipping ) * 0.05, 2 );

		return [
			'items'            => $items,
			'customer'         => [
				'name'  => 'Sarah Mitchell',
				'lines' => [ 'Northwind Studio', '1200 Market Street, Suite 400', 'San Francisco, CA 94103', 'United States' ],
				'phone' => '+1 (415) 555-0132',
				'email' => 'sarah@northwind.studio',
			],
			'shipping_address' => [
				'name'  => 'Sarah Mitchell',
				'lines' => [ '48 Riverside Lane, Apt 5B', 'Oakland, CA 94607', 'United States' ],
				'phone' => '+1 (415) 555-0198',
			],
			'customer_note'    => 'Please leave the parcel with the front desk if no one answers. Gift wrap the coffee set, thank you!',
			'order_number'     => '10482',
			'order_date'       => date_i18n( get_option( 'date_format', 'F j, Y' ), strtotime( '-1 day', current_time( 'timestamp' ) ) ),
			'paid_date'        => date_i18n( get_option( 'date_format', 'F j, Y' ), current_time( 'timestamp' ) ),
			'payment_method'   => 'Credit Card (Visa •••• 4242)',
			'shipping_method'  => 'Express Courier',
			'status'           => 'paid',
			'subtotal'         => $subtotal,
			'discount'         => $disc_sum,
			'discount_label'   => __( 'Discount', 'shop-explorer' ) . ' (WELCOME10)',
			'shipping'         => $shipping,
			'taxes'            => [ [ 'VAT 5%', $tax ] ],
		];
	}

	/**
	 * Inline SVG product thumbnail (no external requests).
	 */
	private static function mock_thumb( string $c1, string $c2 ): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $c2 . '"/><stop offset="1" stop-color="' . $c1 . '"/></linearGradient></defs><rect width="80" height="80" fill="url(#g)"/><circle cx="40" cy="44" r="16" fill="#fff" fill-opacity=".35"/><rect x="24" y="18" width="32" height="8" rx="4" fill="#fff" fill-opacity=".5"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/* ------------------------------------------------------------------
	 * Small helpers
	 * ------------------------------------------------------------------ */

	private static function str( $v ): string {
		return is_scalar( $v ) ? trim( (string) $v ) : '';
	}

	private static function plain( $v ): string {
		if ( ! is_scalar( $v ) ) {
			return '';
		}
		return trim( html_entity_decode( wp_strip_all_tags( (string) $v ), ENT_QUOTES, 'UTF-8' ) );
	}

	private static function flag( array $data, string $key, bool $default ): bool {
		if ( ! array_key_exists( $key, $data ) || null === $data[ $key ] || '' === $data[ $key ] ) {
			return $default;
		}
		if ( is_bool( $data[ $key ] ) ) {
			return $data[ $key ];
		}
		return filter_var( $data[ $key ], FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Format money in the store currency as plain text (entities decoded).
	 */
	public static function money( $amount, string $currency = '' ): string {
		$amount = (float) $amount;
		if ( function_exists( 'wc_price' ) ) {
			$args = $currency ? [ 'currency' => $currency ] : [];
			$html = wc_price( $amount, $args );
			$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
			return trim( $text );
		}
		return number_format_i18n( $amount, 2 );
	}

	private static function resolve_logo( $logo ): string {
		if ( is_numeric( $logo ) && (int) $logo > 0 ) {
			$url = wp_get_attachment_image_url( (int) $logo, 'medium' );
			return $url ? (string) $url : '';
		}
		$logo = trim( (string) $logo );
		if ( '' === $logo ) {
			return '';
		}
		if ( 0 === strpos( $logo, 'data:image/' ) ) {
			return $logo;
		}
		return esc_url_raw( $logo );
	}

	private static function initials( string $name ): string {
		$words = preg_split( '/[\s\-_.]+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $words ) {
			return 'S';
		}
		$first = function ( $w ) {
			return function_exists( 'mb_substr' ) ? mb_substr( $w, 0, 1 ) : substr( $w, 0, 1 );
		};
		$out = $first( $words[0] );
		if ( count( $words ) > 1 ) {
			$out .= $first( $words[1] );
		} elseif ( preg_match( '/^.(.*?)(\p{Lu})/u', $words[0], $m ) ) {
			// CamelCase single word (e.g. "WPPAzleen" -> "WA").
			$out .= $m[2];
		}
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $out ) : strtoupper( $out );
	}

	/**
	 * Address lines without the person name, using WooCommerce country formats.
	 */
	private static function address_lines( array $fields, string $skip_company ): array {
		if ( $skip_company ) {
			$fields['company'] = '';
		}
		$html = '';
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$html = WC()->countries->get_formatted_address( array_merge( [ 'first_name' => '', 'last_name' => '' ], $fields ), '<br/>' );
		} else {
			$html = implode( '<br/>', array_filter( $fields ) );
		}
		$lines = [];
		foreach ( preg_split( '/<br\s*\/?>/i', (string) $html ) as $l ) {
			$l = self::plain( $l );
			if ( '' !== $l ) {
				$lines[] = $l;
			}
		}
		return $lines;
	}

	/**
	 * Convert upload URL to local filesystem path (kept for backward compatibility).
	 */
	public static function resolve_local_image_path( string $url ): string {
		$upload_dir = wp_upload_dir();
		if ( 0 === strpos( $url, $upload_dir['baseurl'] ) ) {
			return str_replace( $upload_dir['baseurl'], $upload_dir['basedir'], $url );
		}
		if ( 0 === strpos( $url, content_url() ) ) {
			return str_replace( content_url(), WP_CONTENT_DIR, $url );
		}
		return '';
	}

	/* ---------------- colour maths ---------------- */

	private static function hex( $c, string $fallback ): string {
		$c = trim( (string) $c );
		if ( preg_match( '/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', $c, $m ) ) {
			$h = $m[1];
			if ( 3 === strlen( $h ) ) {
				$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
			}
			return '#' . strtolower( $h );
		}
		return $fallback;
	}

	private static function rgb( string $hex ): array {
		return [ hexdec( substr( $hex, 1, 2 ) ), hexdec( substr( $hex, 3, 2 ) ), hexdec( substr( $hex, 5, 2 ) ) ];
	}

	private static function mix( string $a, string $b, float $w ): string {
		$x = self::rgb( $a );
		$y = self::rgb( $b );
		$o = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$o .= str_pad( dechex( (int) round( $x[ $i ] * $w + $y[ $i ] * ( 1 - $w ) ) ), 2, '0', STR_PAD_LEFT );
		}
		return $o;
	}

	private static function lum( string $hex ): float {
		$l = 0;
		$k = [ 0.2126, 0.7152, 0.0722 ];
		foreach ( self::rgb( $hex ) as $i => $v ) {
			$v  = $v / 255;
			$v  = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
			$l += $k[ $i ] * $v;
		}
		return $l;
	}

	private static function contrast( string $a, string $b ): float {
		$x = self::lum( $a );
		$y = self::lum( $b );
		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	private static function toward( string $c, string $bg, float $ratio, string $target ): string {
		for ( $i = 0; $i < 30 && self::contrast( $c, $bg ) < $ratio; $i++ ) {
			$c = self::mix( $c, $target, 0.9 );
		}
		return $c;
	}

	private static function rgb_list( string $hex ): string {
		return implode( ',', self::rgb( $hex ) );
	}

	/* ------------------------------------------------------------------
	 * Building blocks
	 * ------------------------------------------------------------------ */

	private static function e( $s ): string {
		return esc_html( (string) $s );
	}

	private static function brand( array $d, bool $with_tagline = true ): string {
		$mark = '';
		if ( $d['show_company_logo'] ) {
			$mark = $d['logo']
				? '<div class="sxi-logo-wrap"><img class="sxi-logo" src="' . esc_attr( $d['logo'] ) . '" alt="' . esc_attr( $d['company_name'] ) . '"></div>'
				: '<div class="sxi-mono" aria-hidden="true">' . self::e( $d['initials'] ) . '</div>';
		}
		$h  = '<div class="sxi-brand">' . $mark . '<div class="sxi-brand-text">';
		$h .= '<div class="sxi-company">' . self::e( $d['company_name'] ) . '</div>';
		if ( $with_tagline && '' !== $d['company_tagline'] && $d['company_tagline'] !== $d['company_name'] ) {
			$h .= '<div class="sxi-tagline">' . self::e( $d['company_tagline'] ) . '</div>';
		}
		return $h . '</div></div>';
	}

	/**
	 * Company contact lines.
	 *
	 * @param array $which Subset of: address, phone, email, web, tax.
	 */
	private static function contact( array $d, array $which = [ 'address', 'phone', 'email', 'web', 'tax' ], string $class = 'sxi-contact' ): string {
		$lines = [];
		if ( in_array( 'address', $which, true ) ) {
			foreach ( preg_split( '/\r\n|\r|\n/', $d['company_address'] ) as $l ) {
				if ( '' !== trim( $l ) ) {
					$lines[] = '<div class="sxi-cl">' . self::e( trim( $l ) ) . '</div>';
				}
			}
			if ( '' !== $d['company_city_region'] ) {
				$lines[] = '<div class="sxi-cl">' . self::e( $d['company_city_region'] ) . '</div>';
			}
		}
		if ( in_array( 'phone', $which, true ) && '' !== $d['company_phone'] ) {
			$lines[] = '<div class="sxi-cl">' . self::e( $d['company_phone'] ) . '</div>';
		}
		if ( in_array( 'email', $which, true ) && '' !== $d['company_email'] ) {
			$lines[] = '<div class="sxi-cl">' . self::e( $d['company_email'] ) . '</div>';
		}
		if ( in_array( 'web', $which, true ) && '' !== $d['company_website'] ) {
			$lines[] = '<div class="sxi-cl">' . self::e( self::pretty_url( $d['company_website'] ) ) . '</div>';
		}
		if ( in_array( 'tax', $which, true ) && '' !== $d['company_tax_id'] ) {
			$lines[] = '<div class="sxi-cl sxi-taxid">' . self::e( __( 'Tax / VAT ID', 'shop-explorer' ) ) . ': ' . self::e( $d['company_tax_id'] ) . '</div>';
		}
		return $lines ? '<div class="' . esc_attr( $class ) . '">' . implode( '', $lines ) . '</div>' : '';
	}

	private static function pretty_url( string $url ): string {
		return rtrim( preg_replace( '#^https?://(www\.)?#i', '', $url ), '/' );
	}

	private static function pill( array $d, string $extra = '' ): string {
		if ( ! $d['show_payment_status'] ) {
			return '';
		}
		return '<span class="sxi-pill sxi-pill--' . esc_attr( $d['status'] ) . ( $extra ? ' ' . esc_attr( $extra ) : '' ) . '">' . self::e( $d['status_label'] ) . '</span>';
	}

	/**
	 * Meta definition list.
	 */
	private static function meta( array $d, array $exclude = [], string $class = 'sxi-meta', bool $with_status = false ): string {
		$h = '';
		foreach ( $d['meta'] as $key => $pair ) {
			if ( in_array( $key, $exclude, true ) ) {
				continue;
			}
			$h .= '<div class="sxi-mi sxi-mi--' . esc_attr( $key ) . '"><div class="sxi-ml">' . self::e( $pair[0] ) . '</div><div class="sxi-mv">' . self::e( $pair[1] ) . '</div></div>';
		}
		if ( $with_status && $d['show_payment_status'] ) {
			$h .= '<div class="sxi-mi sxi-mi--status"><div class="sxi-ml">' . self::e( __( 'Status', 'shop-explorer' ) ) . '</div><div class="sxi-mv">' . self::pill( $d ) . '</div></div>';
		}
		return '<div class="' . esc_attr( $class ) . '">' . $h . '</div>';
	}

	private static function party( string $label, ?array $p, string $class = '' ): string {
		if ( ! $p ) {
			return '';
		}
		$h  = '<div class="sxi-party ' . esc_attr( $class ) . '"><div class="sxi-label">' . self::e( $label ) . '</div>';
		$h .= '<div class="sxi-party-name">' . self::e( $p['name'] ) . '</div>';
		foreach ( $p['lines'] as $l ) {
			$h .= '<div class="sxi-pl">' . self::e( $l ) . '</div>';
		}
		if ( ! empty( $p['phone'] ) ) {
			$h .= '<div class="sxi-pl sxi-pc">' . self::e( $p['phone'] ) . '</div>';
		}
		if ( ! empty( $p['email'] ) ) {
			$h .= '<div class="sxi-pl sxi-pc">' . self::e( $p['email'] ) . '</div>';
		}
		return $h . '</div>';
	}

	private static function from_party( array $d, string $class = '' ): string {
		$h  = '<div class="sxi-party sxi-party--from ' . esc_attr( $class ) . '"><div class="sxi-label">' . self::e( __( 'From', 'shop-explorer' ) ) . '</div>';
		$h .= '<div class="sxi-party-name">' . self::e( $d['company_name'] ) . '</div>';
		$h .= str_replace( 'class="sxi-cl', 'class="sxi-pl', self::contact( $d, [ 'address', 'phone', 'email', 'tax' ], 'sxi-from-lines' ) );
		return $h . '</div>';
	}

	/**
	 * Parties row: optional From, Bill to, optional Ship to, optional extra cell.
	 */
	private static function parties( array $d, bool $with_from = false, string $extra = '', string $class = '' ): string {
		$cells = [];
		if ( $with_from ) {
			$cells[] = self::from_party( $d );
		}
		$cells[] = self::party( __( 'Bill to', 'shop-explorer' ), $d['bill'], 'sxi-party--bill' );
		if ( $d['ship'] ) {
			$cells[] = self::party( __( 'Ship to', 'shop-explorer' ), $d['ship'], 'sxi-party--ship' );
		}
		if ( $extra ) {
			$cells[] = $extra;
		}
		return '<div class="sxi-parties sxi-cols-' . count( $cells ) . ( $class ? ' ' . esc_attr( $class ) : '' ) . '">' . implode( '', $cells ) . '</div>';
	}

	private static function thumb( string $src, string $name ): string {
		if ( '' !== $src ) {
			return '<img class="sxi-thumb" src="' . esc_attr( $src ) . '" alt="" loading="eager">';
		}
		return '<span class="sxi-thumb sxi-thumb--empty" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg></span>';
	}

	/**
	 * Line items table (thead repeats on every printed page).
	 */
	private static function items_table( array $d ): string {
		$h  = '<table class="sxi-items"><thead><tr>';
		$h .= '<th class="sxi-c-idx">#</th>';
		$h .= '<th class="sxi-c-item">' . self::e( __( 'Item', 'shop-explorer' ) ) . '</th>';
		if ( $d['column_sku'] ) {
			$h .= '<th class="sxi-c-sku">' . self::e( __( 'SKU', 'shop-explorer' ) ) . '</th>';
		}
		$h .= '<th class="sxi-c-qty">' . self::e( __( 'Qty', 'shop-explorer' ) ) . '</th>';
		$h .= '<th class="sxi-c-num">' . self::e( __( 'Price', 'shop-explorer' ) ) . '</th>';
		if ( $d['column_discount'] ) {
			$h .= '<th class="sxi-c-num">' . self::e( __( 'Discount', 'shop-explorer' ) ) . '</th>';
		}
		if ( $d['column_tax'] ) {
			$h .= '<th class="sxi-c-num">' . self::e( __( 'Tax', 'shop-explorer' ) ) . '</th>';
		}
		$h .= '<th class="sxi-c-num sxi-c-total">' . self::e( __( 'Amount', 'shop-explorer' ) ) . '</th>';
		$h .= '</tr></thead><tbody>';

		if ( ! $d['items'] ) {
			$h .= '<tr><td class="sxi-c-idx"></td><td class="sxi-c-item sxi-empty" colspan="7">' . self::e( __( 'No items', 'shop-explorer' ) ) . '</td></tr>';
		}

		$n = 0;
		foreach ( $d['items'] as $it ) {
			$n++;
			$h .= '<tr>';
			$h .= '<td class="sxi-c-idx sxi-num">' . str_pad( (string) $n, 2, '0', STR_PAD_LEFT ) . '</td>';
			$h .= '<td class="sxi-c-item"><div class="sxi-item">';
			if ( $d['column_image'] ) {
				$h .= self::thumb( $it['image'], $it['name'] );
			}
			$h .= '<div class="sxi-item-body"><div class="sxi-item-name">' . self::e( $it['name'] ) . '</div>';
			if ( $d['column_attributes'] && $it['attrs'] ) {
				$h .= '<div class="sxi-attrs">';
				foreach ( $it['attrs'] as $a ) {
					$h .= '<span class="sxi-attr">' . ( '' !== $a[0] ? '<span class="sxi-attr-k">' . self::e( $a[0] ) . ':</span> ' : '' ) . self::e( $a[1] ) . '</span>';
				}
				$h .= '</div>';
			}
			$h .= '</div></div></td>';
			if ( $d['column_sku'] ) {
				$h .= '<td class="sxi-c-sku">' . ( '' !== $it['sku'] ? self::e( $it['sku'] ) : '<span class="sxi-dash">&ndash;</span>' ) . '</td>';
			}
			$h .= '<td class="sxi-c-qty sxi-num">' . self::e( $it['qty'] ) . '</td>';
			$h .= '<td class="sxi-c-num sxi-num">' . self::e( $it['price'] ) . '</td>';
			if ( $d['column_discount'] ) {
				$h .= '<td class="sxi-c-num sxi-num sxi-neg">' . ( '' !== $it['discount'] ? self::e( $it['discount'] ) : '<span class="sxi-dash">&ndash;</span>' ) . '</td>';
			}
			if ( $d['column_tax'] ) {
				$h .= '<td class="sxi-c-num sxi-num">' . ( '' !== $it['tax'] ? self::e( $it['tax'] ) : '<span class="sxi-dash">&ndash;</span>' ) . '</td>';
			}
			$h .= '<td class="sxi-c-num sxi-c-total sxi-num">' . self::e( $it['total'] ) . '</td>';
			$h .= '</tr>';
		}
		return $h . '</tbody></table>';
	}

	private static function totals( array $d ): string {
		$h = '<div class="sxi-totals">';
		foreach ( $d['total_rows'] as $r ) {
			$neg = ( 'discount' === $r[0] ) ? ' sxi-trow--neg' : '';
			$h  .= '<div class="sxi-trow sxi-trow--' . esc_attr( $r[0] ) . $neg . '"><span class="sxi-tl">' . self::e( $r[1] ) . '</span><span class="sxi-tv sxi-num">' . self::e( $r[2] ) . '</span></div>';
		}
		$h .= '<div class="sxi-trow sxi-trow--grand"><span class="sxi-tl">' . self::e( __( 'Total', 'shop-explorer' ) ) . '</span><span class="sxi-tv sxi-num">' . self::e( $d['grand_total'] ) . '</span></div>';
		if ( '' !== $d['refunded'] ) {
			$h .= '<div class="sxi-trow sxi-trow--refund sxi-trow--neg"><span class="sxi-tl">' . self::e( __( 'Refunded', 'shop-explorer' ) ) . '</span><span class="sxi-tv sxi-num">' . self::e( $d['refunded'] ) . '</span></div>';
			$h .= '<div class="sxi-trow sxi-trow--net"><span class="sxi-tl">' . self::e( __( 'Net total', 'shop-explorer' ) ) . '</span><span class="sxi-tv sxi-num">' . self::e( $d['net_total'] ) . '</span></div>';
		}
		return $h . '</div>';
	}

	/**
	 * Left side of the summary: payment details + customer note.
	 */
	private static function notes( array $d ): string {
		$h = '';
		$pay = [];
		if ( $d['show_payment_method'] && '' !== $d['payment_method'] ) {
			$pay[] = '<div class="sxi-kv"><span>' . self::e( __( 'Method', 'shop-explorer' ) ) . '</span><b>' . self::e( $d['payment_method'] ) . '</b></div>';
		}
		if ( $d['show_payment_status'] ) {
			$pay[] = '<div class="sxi-kv"><span>' . self::e( __( 'Status', 'shop-explorer' ) ) . '</span><b>' . self::pill( $d ) . '</b></div>';
			if ( '' !== $d['paid_date'] ) {
				$pay[] = '<div class="sxi-kv"><span>' . self::e( __( 'Paid on', 'shop-explorer' ) ) . '</span><b>' . self::e( $d['paid_date'] ) . '</b></div>';
			}
		}
		if ( $pay ) {
			$h .= '<div class="sxi-block sxi-payinfo"><div class="sxi-label">' . self::e( __( 'Payment details', 'shop-explorer' ) ) . '</div>' . implode( '', $pay ) . '</div>';
		}
		if ( $d['show_customer_notes'] && '' !== $d['customer_note'] ) {
			$h .= '<div class="sxi-block sxi-note"><div class="sxi-label">' . self::e( __( 'Customer note', 'shop-explorer' ) ) . '</div><p>' . nl2br( self::e( $d['customer_note'] ) ) . '</p></div>';
		}
		return $h;
	}

	private static function summary( array $d, string $totals_extra_before = '' ): string {
		$notes = self::notes( $d );
		return '<div class="sxi-summary"><div class="sxi-summary-side">' . $notes . '</div><div class="sxi-summary-totals">' . $totals_extra_before . self::totals( $d ) . '</div></div>';
	}

	/**
	 * Summary + footer kept together (never orphaned across pages); the footer
	 * sits at the bottom of the sheet on single-page invoices.
	 */
	private static function end( array $d, bool $chips = true ): string {
		return '<div class="sxi-end">' . self::summary( $d ) . self::footer( $d, $chips ) . '</div>';
	}

	private static function footer( array $d, bool $chips = true ): string {
		$main = '';
		if ( '' !== $d['footer_text'] ) {
			$main .= '<div class="sxi-thanks">' . nl2br( self::e( $d['footer_text'] ) ) . '</div>';
		}
		if ( '' !== $d['legal_text'] ) {
			$main .= '<div class="sxi-legal">' . nl2br( self::e( $d['legal_text'] ) ) . '</div>';
		}
		$c = '';
		if ( $chips ) {
			foreach ( [ 'company_email', 'company_phone', 'company_website' ] as $k ) {
				if ( '' !== $d[ $k ] ) {
					$v  = 'company_website' === $k ? self::pretty_url( $d[ $k ] ) : $d[ $k ];
					$c .= '<span class="sxi-chip sxi-chip--' . esc_attr( str_replace( 'company_', '', $k ) ) . '">' . self::e( $v ) . '</span>';
				}
			}
		}
		if ( '' === $main && '' === $c ) {
			return '';
		}
		return '<footer class="sxi-footer"><div class="sxi-foot-main">' . $main . '</div>' . ( $c ? '<div class="sxi-chips">' . $c . '</div>' : '' ) . '</footer>';
	}

	/* ------------------------------------------------------------------
	 * Template layouts
	 * ------------------------------------------------------------------ */

	private static function layout_minimal( array $d ): string {
		$h  = '<header class="sxi-head">' . self::brand( $d ) . '<div class="sxi-titlebox"><div class="sxi-title">' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '</div><div class="sxi-title-no sxi-num">' . self::e( $d['invoice_number'] ) . '</div>' . self::pill( $d ) . '</div></header>';
		$h .= self::meta( $d, [ 'invoice_number', 'payment_method' ] );
		$h .= self::parties( $d, true );
		$h .= self::items_table( $d );
		$h .= self::end( $d, true );
		return $h;
	}

	private static function layout_modern( array $d ): string {
		$h  = '<header class="sxi-topline">' . self::brand( $d ) . self::contact( $d, [ 'address', 'tax' ] ) . '</header>';
		$h .= '<section class="sxi-hero"><div class="sxi-hero-main"><h1 class="sxi-title">' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '</h1><div class="sxi-title-no sxi-num">' . self::e( $d['invoice_number'] ) . '</div></div>';
		$h .= '<div class="sxi-amount-card"><div class="sxi-amount-label">' . self::e( $d['amount_label'] ) . '</div><div class="sxi-amount-value sxi-num">' . self::e( $d['amount'] ) . '</div><div class="sxi-amount-foot"><span class="sxi-num">' . self::e( $d['invoice_date'] ) . '</span>' . self::pill( $d, 'sxi-pill--onfill' ) . '</div></div></section>';
		$details = '<div class="sxi-party sxi-party--details"><div class="sxi-label">' . self::e( __( 'Details', 'shop-explorer' ) ) . '</div>' . self::meta( $d, [ 'invoice_number', 'payment_method' ], 'sxi-meta sxi-meta--list' ) . '</div>';
		$h .= self::parties( $d, false, $details, 'sxi-cards' );
		$h .= self::items_table( $d );
		$h .= self::end( $d, true );
		return $h;
	}

	private static function layout_classic( array $d ): string {
		$h  = '<header class="sxi-head"><div class="sxi-head-left">' . self::brand( $d ) . self::contact( $d ) . '</div>';
		$h .= '<div class="sxi-head-right"><div class="sxi-title">' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '</div>' . self::meta( $d, [ 'payment_method' ], 'sxi-meta sxi-meta--table', true ) . '</div></header>';
		$h .= self::parties( $d, false, '', 'sxi-boxes' );
		$h .= self::items_table( $d );
		$h .= self::end( $d, false );
		return $h;
	}

	private static function layout_corporate( array $d ): string {
		$h  = '<div class="sxi-topband"></div>';
		$h .= '<header class="sxi-head">' . self::brand( $d ) . '<div class="sxi-titlebox"><div class="sxi-title">' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '</div><div class="sxi-title-no sxi-num">' . self::e( $d['invoice_number'] ) . '</div></div></header>';
		$h .= self::meta( $d, [ 'invoice_number', 'payment_method' ], 'sxi-meta sxi-infogrid', true );
		$h .= self::parties( $d, true );
		$h .= self::items_table( $d );
		$h .= self::end( $d, true );
		return $h;
	}

	private static function layout_premium( array $d ): string {
		$h  = '<div class="sxi-frame" aria-hidden="true"></div>';
		$h .= '<header class="sxi-head">' . self::brand( $d ) . '<div class="sxi-titlebox"><div class="sxi-title">' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '</div><div class="sxi-title-no sxi-num">' . self::e( __( 'No.', 'shop-explorer' ) ) . ' ' . self::e( $d['invoice_number'] ) . '</div></div></header>';
		$h .= '<div class="sxi-orn"><span></span><i></i><span></span></div>';
		$h .= self::meta( $d, [ 'invoice_number', 'payment_method' ], 'sxi-meta', true );
		$h .= self::parties( $d, true );
		$h .= self::items_table( $d );
		$h .= self::end( $d, true );
		return $h;
	}

	private static function layout_elegant( array $d ): string {
		$h  = '<header class="sxi-masthead">' . self::brand( $d ) . self::contact( $d, [ 'address', 'phone', 'email', 'web', 'tax' ], 'sxi-contact sxi-contact--inline' ) . '</header>';
		$h .= '<div class="sxi-double"></div>';
		$h .= '<section class="sxi-titleblock"><div class="sxi-title">' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '</div><div class="sxi-title-no sxi-num">' . self::e( $d['invoice_number'] ) . '</div>' . self::meta( $d, [ 'invoice_number', 'payment_method' ], 'sxi-meta sxi-meta--inline' ) . '</section>';
		$h .= self::parties( $d, false );
		$h .= self::items_table( $d );
		$h .= self::end( $d, false );
		return $h;
	}

	private static function layout_studio( array $d ): string {
		$aside  = '<aside class="sxi-aside">' . self::brand( $d );
		$sec    = function ( $label, $html ) {
			return $html ? '<div class="sxi-aside-sec"><div class="sxi-aside-label">' . self::e( $label ) . '</div>' . $html . '</div>' : '';
		};
		$aside .= $sec( __( 'Address', 'shop-explorer' ), self::contact( $d, [ 'address' ] ) );
		$aside .= $sec( __( 'Contact', 'shop-explorer' ), self::contact( $d, [ 'phone', 'email', 'web' ] ) );
		if ( '' !== $d['company_tax_id'] ) {
			$aside .= $sec( __( 'Tax / VAT ID', 'shop-explorer' ), '<div class="sxi-contact"><div class="sxi-cl">' . self::e( $d['company_tax_id'] ) . '</div></div>' );
		}
		$aside .= '</aside>';

		$main  = '<div class="sxi-main">';
		$main .= '<div class="sxi-display">' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '<span>.</span></div>';
		$main .= '<div class="sxi-studio-row"><div class="sxi-title-no"><span class="sxi-ml">' . self::e( __( 'Number', 'shop-explorer' ) ) . '</span><span class="sxi-num">' . self::e( $d['invoice_number'] ) . '</span></div>';
		$main .= '<div class="sxi-bignum"><span class="sxi-ml">' . self::e( $d['amount_label'] ) . ' ' . self::pill( $d ) . '</span><span class="sxi-num">' . self::e( $d['amount'] ) . '</span></div></div>';
		$main .= self::meta( $d, [ 'invoice_number', 'payment_method' ] );
		$main .= self::parties( $d, false );
		$main .= self::items_table( $d );
		$main .= self::end( $d, false );
		$main .= '</div>';

		return '<div class="sxi-studio">' . $aside . $main . '</div>';
	}

	private static function layout_aurora( array $d ): string {
		$h  = '<section class="sxi-band"><div class="sxi-band-top">' . self::brand( $d ) . self::contact( $d, [ 'address', 'phone', 'email', 'tax' ] ) . '</div>';
		$h .= '<div class="sxi-band-hero"><div><div class="sxi-title">' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '</div><div class="sxi-title-no sxi-num">' . self::e( $d['invoice_number'] ) . '</div></div>';
		$h .= '<div class="sxi-frost"><div class="sxi-amount-label">' . self::e( $d['amount_label'] ) . '</div><div class="sxi-amount-value sxi-num">' . self::e( $d['amount'] ) . '</div><div class="sxi-amount-foot"><span class="sxi-num">' . self::e( $d['invoice_date'] ) . '</span>' . self::pill( $d, 'sxi-pill--onfill' ) . '</div></div></div></section>';
		$details = '<div class="sxi-party sxi-party--details"><div class="sxi-label">' . self::e( __( 'Details', 'shop-explorer' ) ) . '</div>' . self::meta( $d, [ 'invoice_number', 'payment_method' ], 'sxi-meta sxi-meta--list' ) . '</div>';
		$h .= self::parties( $d, false, $details, 'sxi-cards' );
		$h .= self::items_table( $d );
		$h .= self::end( $d, true );
		return $h;
	}

	private static function layout_swiss( array $d ): string {
		$h  = '<header class="sxi-swiss-top"><div class="sxi-sw-brand">' . self::brand( $d ) . '</div>' . self::contact( $d, [ 'address', 'tax' ] ) . self::contact( $d, [ 'phone', 'email', 'web' ] ) . '</header>';
		$h .= '<section class="sxi-swiss-hero"><div class="sxi-ml"><i class="sxi-dot"></i>' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '</div><div class="sxi-huge sxi-num">' . self::e( $d['invoice_number'] ) . '</div></section>';
		$h .= self::meta( $d, [ 'invoice_number', 'payment_method' ], 'sxi-meta', true );
		$h .= self::parties( $d, false );
		$h .= self::items_table( $d );
		$h .= self::end( $d, true );
		return $h;
	}

	private static function layout_noir( array $d ): string {
		$h  = '<section class="sxi-band"><div class="sxi-band-top">' . self::brand( $d ) . self::contact( $d, [ 'address', 'phone', 'email', 'web', 'tax' ] ) . '</div>';
		$h .= '<div class="sxi-band-hero"><div><div class="sxi-eyebrow">' . self::e( __( 'Invoice', 'shop-explorer' ) ) . '</div><div class="sxi-title-no sxi-num">' . self::e( $d['invoice_number'] ) . '</div></div>';
		$h .= '<div class="sxi-band-amount"><div class="sxi-amount-label">' . self::e( $d['amount_label'] ) . ' ' . self::pill( $d, 'sxi-pill--dark' ) . '</div><div class="sxi-amount-value sxi-num">' . self::e( $d['amount'] ) . '</div></div></div></section>';
		$h .= self::meta( $d, [ 'invoice_number', 'payment_method' ] );
		$h .= self::parties( $d, false );
		$h .= self::items_table( $d );
		$h .= self::end( $d, false );
		return $h;
	}

	/* ------------------------------------------------------------------
	 * Document shell + CSS
	 * ------------------------------------------------------------------ */

	private static function css_vars( array $d ): string {
		$p     = $d['color_primary'];
		$a     = $d['color_accent'];
		$t     = self::toward( $d['color_text'], '#ffffff', 7, '#000000' );
		$white = '#ffffff';
		$ink   = '#0b0f17';
		$paper = '#fbf8f1';

		$p_ink   = self::toward( $p, $white, 4.5, '#000000' );
		$a_ink   = self::toward( $a, $white, 3, '#000000' );
		$a_light = self::toward( $a, $ink, 4.5, '#ffffff' );
		$p_light = self::toward( $p, $ink, 3, '#ffffff' );
		$on_p    = self::contrast( $white, $p ) >= 2.9 ? $white : $ink;
		$muted   = self::toward( self::mix( $t, $white, 0.62 ), $white, 4.6, '#000000' );
		$gold    = self::toward( $a, $paper, 2.4, '#000000' );
		$gold_tx = self::toward( $a, $paper, 3.6, '#000000' );

		$vars = [
			'--sxi-sans'        => self::FONT_SANS,
			'--sxi-serif'       => self::FONT_SERIF,
			'--sxi-mono'        => self::FONT_MONO,
			'--sxi-p'           => $p,
			'--sxi-p-rgb'       => self::rgb_list( $p ),
			'--sxi-p-ink'       => $p_ink,
			'--sxi-p-light'     => $p_light,
			'--sxi-p-soft'      => self::mix( $p, $white, 0.07 ),
			'--sxi-p-tint'      => self::mix( $p, $white, 0.14 ),
			'--sxi-p-deep'      => self::mix( $p, '#000000', 0.42 ),
			'--sxi-on-p'        => $on_p,
			'--sxi-a'           => $a,
			'--sxi-a-rgb'       => self::rgb_list( $a ),
			'--sxi-a-ink'       => $a_ink,
			'--sxi-a-light'     => $a_light,
			'--sxi-a-light-rgb' => self::rgb_list( $a_light ),
			'--sxi-t'           => $t,
			'--sxi-t-rgb'       => self::rgb_list( $t ),
			'--sxi-muted'       => $muted,
			'--sxi-faint'       => self::mix( $t, $white, 0.40 ),
			'--sxi-line'        => self::mix( $t, $white, 0.10 ),
			'--sxi-line-strong' => self::mix( $t, $white, 0.24 ),
			'--sxi-soft'        => self::mix( $t, $white, 0.035 ),
			'--sxi-ink'         => $ink,
			'--sxi-paper'       => $paper,
			'--sxi-gold'        => $gold,
			'--sxi-gold-rgb'    => self::rgb_list( $gold ),
			'--sxi-gold-tx'     => $gold_tx,
		];
		$out = '';
		foreach ( $vars as $k => $v ) {
			$out .= $k . ':' . $v . ';';
		}
		return ':root{' . $out . '}';
	}

	private static function css_base( string $page ): string {
		$size = 'Letter' === $page ? 'letter' : 'A4';
		$w_mm = 'Letter' === $page ? '8.5in' : '210mm';
		$h_mm = 'Letter' === $page ? '11in' : '297mm';
		return <<<CSS
@page{size:{$size};margin:0}
*,*::before,*::after{box-sizing:border-box}
html,body{margin:0;padding:0}
html{-webkit-text-size-adjust:100%}
body{font-family:var(--sxi-sans);color:var(--sxi-t);-webkit-print-color-adjust:exact;print-color-adjust:exact;-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility}
.sxi-sheet{--pad-y:56px;--pad-x:60px;position:relative;width:794px;min-height:1123px;margin:0 auto;padding:var(--pad-y) var(--pad-x);background:#fff;display:flex;flex-direction:column;font-size:12.5px;line-height:1.55;-webkit-box-decoration-break:clone;box-decoration-break:clone}
.sxi-sheet[data-page="Letter"]{width:816px;min-height:1056px}
.sxi-num{font-variant-numeric:tabular-nums lining-nums}
p{margin:0}
h1{margin:0;font-size:inherit;font-weight:inherit}
img{max-width:100%}
.sxi-brand{display:flex;align-items:center;gap:14px;min-width:0}
.sxi-logo-wrap{flex:none;display:flex;align-items:center}
.sxi-logo{display:block;max-height:52px;max-width:170px;width:auto;height:auto;object-fit:contain}
.sxi-mono{flex:none;width:46px;height:46px;border-radius:12px;background:var(--sxi-p);color:var(--sxi-on-p);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:16px;letter-spacing:.02em}
.sxi-brand-text{min-width:0}
.sxi-company{font-size:17px;font-weight:700;line-height:1.25;letter-spacing:-.01em;overflow-wrap:break-word}
.sxi-tagline{font-size:11.5px;color:var(--sxi-muted);margin-top:2px}
.sxi-contact{font-size:11.5px;line-height:1.6;color:var(--sxi-muted)}
.sxi-cl{overflow-wrap:anywhere}
.sxi-label{font-size:10px;line-height:1.3;letter-spacing:.1em;text-transform:uppercase;font-weight:600;color:var(--sxi-muted);margin-bottom:8px}
.sxi-ml{font-size:10px;line-height:1.3;letter-spacing:.08em;text-transform:uppercase;font-weight:600;color:var(--sxi-muted)}
.sxi-mv{font-size:12.5px;font-weight:600;margin-top:4px;overflow-wrap:anywhere}
.sxi-meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(100px,1fr));gap:14px 22px;margin-bottom:22px}
.sxi-meta--list{display:block;margin:0}
.sxi-meta--list .sxi-mi{display:flex;justify-content:space-between;gap:12px;padding:3px 0}
.sxi-meta--list .sxi-ml{font-size:11.5px;letter-spacing:0;text-transform:none;font-weight:400}
.sxi-meta--list .sxi-mv{margin:0;font-size:11.5px;text-align:right}
.sxi-parties{display:grid;gap:28px;margin-bottom:24px;break-inside:avoid}
.sxi-cols-1{grid-template-columns:1fr}
.sxi-cols-2{grid-template-columns:1fr 1fr}
.sxi-cols-3{grid-template-columns:1fr 1fr 1fr}
.sxi-cols-4{grid-template-columns:1.1fr 1fr 1fr 1fr}
.sxi-party{min-width:0}
.sxi-party-name{font-size:13.5px;font-weight:600;margin-bottom:3px;overflow-wrap:anywhere}
.sxi-pl{font-size:11.5px;line-height:1.55;color:var(--sxi-muted);overflow-wrap:anywhere}
.sxi-pc{color:var(--sxi-t)}
.sxi-items{width:100%;border-collapse:separate;border-spacing:0;margin-bottom:6px}
.sxi-items thead{display:table-header-group}
.sxi-items tr{break-inside:avoid;page-break-inside:avoid}
.sxi-items th{font-size:10px;letter-spacing:.08em;text-transform:uppercase;font-weight:600;color:var(--sxi-muted);text-align:left;padding:10px 10px;white-space:nowrap;vertical-align:bottom}
.sxi-items td{padding:10px 10px;vertical-align:top;border-bottom:1px solid var(--sxi-line)}
.sxi-items th:first-child,.sxi-items td:first-child{padding-left:0}
.sxi-items th:last-child,.sxi-items td:last-child{padding-right:0}
.sxi-c-idx{display:none;width:1%;white-space:nowrap;color:var(--sxi-faint)}
.sxi-items th.sxi-c-idx+th,.sxi-items td.sxi-c-idx+td{padding-left:0}
.sxi-c-item{width:auto}
.sxi-c-sku{width:1%;white-space:nowrap;color:var(--sxi-muted);font-size:11.5px}
.sxi-c-qty{width:1%;white-space:nowrap;text-align:center !important}
.sxi-c-num{width:1%;white-space:nowrap;text-align:right !important}
.sxi-c-total{font-weight:600}
.sxi-neg{color:var(--sxi-muted)}
.sxi-dash{color:var(--sxi-faint)}
.sxi-item{display:flex;gap:12px;align-items:flex-start}
.sxi-item-body{min-width:0;flex:1}
.sxi-item-name{font-weight:600;line-height:1.4;overflow-wrap:anywhere}
.sxi-thumb{flex:none;width:38px;height:38px;border-radius:8px;object-fit:cover;background:var(--sxi-soft);border:1px solid var(--sxi-line);display:block;margin-top:-2px}
.sxi-thumb--empty{display:flex;align-items:center;justify-content:center;color:var(--sxi-faint)}
.sxi-attrs{margin-top:3px;font-size:11px;line-height:1.5;color:var(--sxi-muted)}
.sxi-attr{display:inline-block;margin-right:12px}
.sxi-attr-k{color:var(--sxi-faint)}
.sxi-empty{color:var(--sxi-muted);text-align:center}
.sxi-summary{display:flex;gap:40px;align-items:flex-start;margin-top:16px;margin-bottom:16px;break-inside:avoid;page-break-inside:avoid}
.sxi-summary-side{flex:1;min-width:0;display:flex;flex-direction:column;gap:14px}
.sxi-summary-totals{flex:none;width:300px;margin-left:auto}
.sxi-trow{display:flex;justify-content:space-between;align-items:baseline;gap:16px;padding:3px 0}
.sxi-tl{color:var(--sxi-muted);overflow-wrap:anywhere}
.sxi-tv{text-align:right;white-space:nowrap;font-weight:500}
.sxi-trow--neg .sxi-tv{color:var(--sxi-muted)}
.sxi-trow--grand{margin-top:8px;padding-top:12px;border-top:1px solid var(--sxi-t);font-size:17px;font-weight:700}
.sxi-trow--grand .sxi-tl,.sxi-trow--net .sxi-tl{color:inherit}
.sxi-trow--grand .sxi-tv{font-weight:700}
.sxi-trow--net{font-weight:700}
.sxi-block .sxi-label{margin-bottom:6px}
.sxi-block p{font-size:11.5px;line-height:1.6;color:var(--sxi-t);overflow-wrap:anywhere}
.sxi-kv{display:flex;gap:12px;font-size:11.5px;padding:1px 0;align-items:center}
.sxi-kv span{color:var(--sxi-muted);min-width:64px}
.sxi-kv b{font-weight:600}
.sxi-note p{padding:8px 11px;background:var(--sxi-soft);border-radius:8px}
.sxi-pill{display:inline-flex;align-items:center;gap:6px;padding:3px 10px 3px 8px;border-radius:999px;font-size:9.5px;line-height:1.5;font-weight:700;letter-spacing:.1em;text-transform:uppercase;white-space:nowrap;vertical-align:middle}
.sxi-pill::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
.sxi-pill--paid{color:#047857;background:#d1fae5}
.sxi-pill--due{color:#b45309;background:#fef3c7}
.sxi-pill--refunded{color:#475569;background:#e2e8f0}
.sxi-pill--cancelled{color:#b91c1c;background:#fee2e2}
.sxi-footer{margin-top:auto;padding-top:16px;display:flex;justify-content:space-between;align-items:flex-end;gap:24px;break-inside:avoid;page-break-inside:avoid}
.sxi-foot-main{min-width:0;flex:1}
.sxi-thanks{font-size:13px;font-weight:600}
.sxi-legal{font-size:10.5px;line-height:1.6;color:var(--sxi-muted);margin-top:4px;overflow-wrap:anywhere}
.sxi-chips{display:flex;flex-wrap:wrap;gap:6px;justify-content:flex-end;max-width:60%}
.sxi-chip{font-size:10.5px;padding:4px 10px;border-radius:999px;background:var(--sxi-soft);color:var(--sxi-t);white-space:nowrap}
.sxi-end{flex:1 0 auto;display:flex;flex-direction:column;break-inside:avoid;page-break-inside:avoid}
.sxi-frame{display:none}
/* screen wrappers */
body.sxi-embed{background:transparent}
body.sxi-embed .sxi-sheet{margin:0}
body.sxi-print{background:#e7eaf0;min-height:100vh}
body.sxi-print .sxi-sheet{margin:28px auto 56px;box-shadow:0 1px 2px rgba(15,23,42,.06),0 18px 48px -12px rgba(15,23,42,.22)}
.sxi-toolbar{position:sticky;top:0;z-index:50;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:10px 20px;background:rgba(15,23,42,.94);color:#fff;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;box-shadow:0 6px 24px rgba(15,23,42,.18)}
.sxi-tb-title{display:flex;flex-direction:column;min-width:0}
.sxi-tb-title b{font-size:14px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sxi-tb-title span{font-size:11.5px;opacity:.65}
.sxi-tb-actions{display:flex;gap:8px;flex:none}
.sxi-btn{appearance:none;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);color:#fff;font:600 13px/1 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;padding:10px 16px;border-radius:8px;cursor:pointer;display:inline-flex;align-items:center;gap:8px;text-decoration:none}
.sxi-btn:hover{background:rgba(255,255,255,.14)}
.sxi-btn--primary{background:#fff;color:#0f172a;border-color:#fff}
.sxi-btn--primary:hover{background:#e2e8f0}
.sxi-btn svg{width:16px;height:16px}
@media print{
	html,body{background:#fff !important}
	.sxi-toolbar{display:none !important}
	body .sxi-sheet,body.sxi-print .sxi-sheet{margin:0 !important;box-shadow:none !important;width:{$w_mm} !important;min-height:calc({$h_mm} - 1px) !important;zoom:1 !important}
}
CSS;
	}

	/**
	 * Per-template theme CSS.
	 */
	private static function css_theme( string $t ): string {
		switch ( $t ) {
			case 'minimal':
				return <<<'CSS'
.t-minimal .sxi-sheet{--pad-y:60px;--pad-x:68px}
.t-minimal .sxi-mono{background:transparent;color:var(--sxi-t);border:1.5px solid var(--sxi-t);border-radius:50%;font-weight:600;font-size:14px;width:42px;height:42px}
.t-minimal .sxi-company{font-weight:600;font-size:15px}
.t-minimal .sxi-head{display:flex;justify-content:space-between;align-items:flex-start;gap:32px;margin-bottom:40px}
.t-minimal .sxi-titlebox{text-align:right}
.t-minimal .sxi-title{font-size:34px;font-weight:300;letter-spacing:-.03em;line-height:1}
.t-minimal .sxi-title::after{content:"";display:inline-block;width:7px;height:7px;background:var(--sxi-p);margin-left:4px}
.t-minimal .sxi-title-no{font-size:12px;color:var(--sxi-muted);margin:8px 0 10px}
.t-minimal .sxi-meta{border-top:1px solid var(--sxi-t);border-bottom:1px solid var(--sxi-line);padding:14px 0;margin-bottom:34px}
.t-minimal .sxi-mv{font-weight:500}
.t-minimal .sxi-parties{margin-bottom:36px}
.t-minimal .sxi-party-name{font-weight:500}
.t-minimal .sxi-items th{border-bottom:1px solid var(--sxi-t);color:var(--sxi-t);font-weight:500}
.t-minimal .sxi-c-total{font-weight:500}
.t-minimal .sxi-item-name{font-weight:500}
.t-minimal .sxi-trow--grand{font-weight:500;font-size:20px;letter-spacing:-.01em}
.t-minimal .sxi-trow--grand .sxi-tv{font-weight:600}
.t-minimal .sxi-note p{background:none;border-left:1px solid var(--sxi-p);border-radius:0;padding:2px 0 2px 12px}
.t-minimal .sxi-footer{border-top:1px solid var(--sxi-line);margin-top:auto;padding-top:20px}
.t-minimal .sxi-sheet > .sxi-end{flex:1 0 auto;display:flex;flex-direction:column;break-inside:avoid;page-break-inside:avoid}
.sxi-frame{display:none}
.t-minimal .sxi-thanks{font-weight:500}
.t-minimal .sxi-chip{background:none;padding:0 0 0 14px;color:var(--sxi-muted)}
CSS;

			case 'modern':
				return <<<'CSS'
.t-modern .sxi-sheet{--pad-y:48px;--pad-x:52px}
.t-modern .sxi-topline{display:flex;justify-content:space-between;align-items:center;gap:24px;padding-bottom:18px;border-bottom:1px solid var(--sxi-line)}
.t-modern .sxi-topline .sxi-contact{text-align:right}
.t-modern .sxi-mono{border-radius:14px;background:linear-gradient(135deg,var(--sxi-p),var(--sxi-p-deep));color:#fff;box-shadow:0 6px 14px -6px rgba(var(--sxi-p-rgb),.6)}
.t-modern .sxi-hero{display:grid;grid-template-columns:1fr 290px;gap:28px;align-items:stretch;margin:20px 0 16px}
.t-modern .sxi-hero-main{display:flex;flex-direction:column;justify-content:flex-end}
.t-modern .sxi-eyebrow{font-size:11px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:var(--sxi-p-ink);margin-bottom:6px}
.t-modern .sxi-title{font-size:42px;font-weight:800;letter-spacing:-.035em;line-height:1}
.t-modern .sxi-title-no{font-size:14px;color:var(--sxi-muted);margin-top:10px;font-weight:500}
.t-modern .sxi-amount-card{position:relative;overflow:hidden;border-radius:18px;padding:20px 22px;color:var(--sxi-on-p);background-color:var(--sxi-p);background-image:radial-gradient(circle at 105% -15%,rgba(255,255,255,.26) 0 30%,transparent 31%),radial-gradient(circle at 115% 125%,rgba(255,255,255,.14) 0 42%,transparent 43%),linear-gradient(135deg,rgba(255,255,255,0),rgba(0,0,0,.12))}
.t-modern .sxi-amount-label{font-size:11.5px;font-weight:600;opacity:.85;letter-spacing:.02em}
.t-modern .sxi-amount-value{font-size:30px;font-weight:800;letter-spacing:-.02em;margin:6px 0 14px;line-height:1.1;overflow-wrap:anywhere}
.t-modern .sxi-amount-foot{display:flex;justify-content:space-between;align-items:center;gap:10px;font-size:11.5px;font-weight:500;opacity:.95}
.sxi-pill--onfill{background:rgba(255,255,255,.95)}
.t-modern .sxi-cards .sxi-party{background:var(--sxi-soft);border:1px solid var(--sxi-line);border-radius:14px;padding:14px 16px}
.t-modern .sxi-parties{gap:14px;margin-bottom:24px}
.t-modern .sxi-items th{background:var(--sxi-p-soft);color:var(--sxi-p-ink);padding:11px 12px;border:0}
.t-modern .sxi-items th:first-child{border-radius:10px 0 0 10px;padding-left:14px}
.t-modern .sxi-items th:last-child{border-radius:0 10px 10px 0;padding-right:14px}
.t-modern .sxi-items td{padding:12px 12px}
.t-modern .sxi-items td:first-child{padding-left:14px}
.t-modern .sxi-items td:last-child{padding-right:14px}
.t-modern .sxi-items th.sxi-c-idx+th,.t-modern .sxi-items td.sxi-c-idx+td{padding-left:14px}
.t-modern .sxi-items th.sxi-c-idx+th{border-radius:10px 0 0 10px}
.t-modern .sxi-thumb{border-radius:10px}
.t-modern .sxi-summary-totals{width:310px}
.t-modern .sxi-totals{background:var(--sxi-soft);border:1px solid var(--sxi-line);border-radius:16px;padding:14px 18px}
.t-modern .sxi-trow--grand{border-top:1px dashed var(--sxi-line-strong);font-size:19px;margin-top:8px}
.t-modern .sxi-trow--grand .sxi-tv{color:var(--sxi-p-ink)}
.t-modern .sxi-footer{border-top:1px solid var(--sxi-line);padding-top:22px;margin-top:auto}
.t-modern .sxi-thanks{font-size:15px;font-weight:700;letter-spacing:-.01em}
.t-modern .sxi-chip{background:var(--sxi-p-soft);color:var(--sxi-p-ink);font-weight:500}
CSS;

			case 'classic':
				return <<<'CSS'
.t-classic .sxi-sheet{--pad-y:46px;--pad-x:56px;border-top:6px double var(--sxi-t)}
.t-classic .sxi-company,.t-classic .sxi-title,.t-classic .sxi-label,.t-classic .sxi-items th,.t-classic .sxi-thanks,.t-classic .sxi-trow--grand{font-family:var(--sxi-serif)}
.t-classic .sxi-mono{border-radius:4px;font-family:var(--sxi-serif);background:var(--sxi-t);color:#fff;font-weight:600}
.t-classic .sxi-company{font-size:21px;font-weight:700;letter-spacing:0}
.t-classic .sxi-head{display:flex;justify-content:space-between;gap:32px;margin-bottom:22px;padding-bottom:18px;border-bottom:1px solid var(--sxi-t)}
.t-classic .sxi-head-left .sxi-contact{margin-top:12px}
.t-classic .sxi-head-right{width:280px;flex:none}
.t-classic .sxi-title{font-size:30px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;text-align:right;margin-bottom:12px;line-height:1.1;color:var(--sxi-p-deep)}
.t-classic .sxi-meta--table{display:block;margin:0;border:1px solid var(--sxi-line-strong)}
.t-classic .sxi-meta--table .sxi-mi{display:flex;border-bottom:1px solid var(--sxi-line-strong)}
.t-classic .sxi-meta--table .sxi-mi:last-child{border-bottom:0}
.t-classic .sxi-meta--table .sxi-ml{width:46%;padding:4px 10px;background:var(--sxi-soft);border-right:1px solid var(--sxi-line-strong);font-size:9.5px;display:flex;align-items:center}
.t-classic .sxi-meta--table .sxi-mv{flex:1;margin:0;padding:4px 10px;text-align:right;font-size:12px}
.t-classic .sxi-boxes{gap:20px}
.t-classic .sxi-boxes .sxi-party{border:1px solid var(--sxi-line-strong)}
.t-classic .sxi-boxes .sxi-label{background:var(--sxi-soft);border-bottom:1px solid var(--sxi-line-strong);padding:7px 12px;margin:0;color:var(--sxi-t);font-size:12.5px;letter-spacing:.04em;text-transform:none;font-weight:700;font-style:italic}
.t-classic .sxi-boxes .sxi-party-name{padding:10px 12px 0}
.t-classic .sxi-boxes .sxi-pl{padding:0 12px}
.t-classic .sxi-boxes .sxi-party > :last-child{padding-bottom:12px}
.t-classic .sxi-items{border-collapse:collapse;border:1px solid var(--sxi-line-strong)}
.t-classic .sxi-c-idx{display:table-cell}
.t-classic .sxi-items th{background:var(--sxi-p-deep);color:#fff;font-size:12px;letter-spacing:.04em;text-transform:none;font-weight:700;padding:8px 10px;border:1px solid var(--sxi-p-deep)}
.t-classic .sxi-items td{border:1px solid var(--sxi-line-strong);padding:9px 10px}
.t-classic .sxi-items th:first-child,.t-classic .sxi-items td:first-child,.t-classic .sxi-items th.sxi-c-idx+th,.t-classic .sxi-items td.sxi-c-idx+td{padding-left:10px}
.t-classic .sxi-items th:last-child,.t-classic .sxi-items td:last-child{padding-right:10px}
.t-classic .sxi-items tbody tr:nth-child(even) td{background:var(--sxi-soft)}
.t-classic .sxi-c-idx{color:var(--sxi-muted);text-align:center}
.t-classic .sxi-totals{border:1px solid var(--sxi-line-strong)}
.t-classic .sxi-trow{padding:6px 12px;border-bottom:1px solid var(--sxi-line)}
.t-classic .sxi-trow--grand{margin:0;border:0;background:var(--sxi-p-deep);color:#fff;font-size:17px;padding:10px 12px}
.t-classic .sxi-trow--refund,.t-classic .sxi-trow--net{border-bottom:0;border-top:1px solid var(--sxi-line)}
.t-classic .sxi-note p{border-left:0;border:1px solid var(--sxi-line-strong);border-radius:0;background:none;font-style:italic;font-family:var(--sxi-serif);font-size:12.5px}
.t-classic .sxi-footer{display:block;text-align:center;border-top:3px double var(--sxi-line-strong);padding-top:18px;margin-top:auto}
.t-classic .sxi-thanks{font-style:italic;font-weight:400;font-size:15px}
CSS;

			case 'corporate':
				return <<<'CSS'
.t-corporate .sxi-sheet{--pad-y:44px;--pad-x:56px}
.t-corporate .sxi-topband{height:12px;margin:calc(-1 * var(--pad-y)) calc(-1 * var(--pad-x)) 0;background:linear-gradient(90deg,var(--sxi-p-deep) 0 22%,var(--sxi-p) 22% 82%,var(--sxi-a) 82%)}
.t-corporate .sxi-head{display:flex;justify-content:space-between;align-items:center;gap:24px;padding:30px 0 22px}
.t-corporate .sxi-mono{border-radius:6px;background:var(--sxi-p-deep);color:#fff}
.t-corporate .sxi-company{font-size:19px;font-weight:800;letter-spacing:-.01em}
.t-corporate .sxi-titlebox{text-align:right}
.t-corporate .sxi-title{font-size:30px;font-weight:800;letter-spacing:.2em;text-transform:uppercase;color:var(--sxi-p-ink);line-height:1}
.t-corporate .sxi-title-no{font-size:13px;font-weight:600;margin-top:8px;color:var(--sxi-muted)}
.t-corporate .sxi-infogrid{display:grid;gap:0;border:1px solid var(--sxi-line);background:var(--sxi-soft);border-radius:6px;overflow:hidden;margin-bottom:28px}
.t-corporate .sxi-infogrid .sxi-mi{padding:12px 14px;border-right:1px solid var(--sxi-line)}
.t-corporate .sxi-infogrid .sxi-mi:last-child{border-right:0}
.t-corporate .sxi-infogrid .sxi-ml{color:var(--sxi-p-ink)}
.t-corporate .sxi-parties .sxi-party{border-left:3px solid var(--sxi-p);padding-left:14px}
.t-corporate .sxi-parties .sxi-label{color:var(--sxi-p-ink)}
.t-corporate .sxi-items th{background:var(--sxi-p-deep);color:#fff;padding:11px 12px}
.t-corporate .sxi-items th:first-child,.t-corporate .sxi-items td:first-child,.t-corporate .sxi-items th.sxi-c-idx+th,.t-corporate .sxi-items td.sxi-c-idx+td{padding-left:12px}
.t-corporate .sxi-items th:last-child,.t-corporate .sxi-items td:last-child{padding-right:12px}
.t-corporate .sxi-c-idx{display:table-cell;color:var(--sxi-muted)}
.t-corporate .sxi-items th.sxi-c-idx{color:rgba(255,255,255,.7)}
.t-corporate .sxi-items td{padding:10px 12px}
.t-corporate .sxi-items tbody tr:nth-child(even) td{background:var(--sxi-soft)}
.t-corporate .sxi-trow{padding:6px 14px}
.t-corporate .sxi-trow--grand{background:var(--sxi-p-deep);color:#fff;border:0;margin-top:10px;padding:12px 14px;font-size:17px}
.t-corporate .sxi-footer{margin-top:auto;padding:16px 18px;background:var(--sxi-soft);border-top:3px solid var(--sxi-p);align-items:center}
.t-corporate .sxi-chip{background:#fff;border:1px solid var(--sxi-line)}
CSS;

			case 'premium':
				return <<<'CSS'
.t-premium .sxi-sheet{--pad-y:60px;--pad-x:70px;color:var(--sxi-t);background-color:var(--sxi-paper);background-image:radial-gradient(rgba(120,96,48,.035) .7px,transparent 1px),radial-gradient(rgba(120,96,48,.03) .7px,transparent 1px),linear-gradient(160deg,#fdfbf6 0%,#f8f3e8 55%,#f5efe1 100%);background-size:4px 4px,9px 9px,100% 100%;background-position:0 0,2px 3px,0 0;box-shadow:inset 0 0 0 24px var(--sxi-paper),inset 0 0 0 25px var(--sxi-gold),inset 0 0 0 29px var(--sxi-paper),inset 0 0 0 30px rgba(var(--sxi-gold-rgb),.45)}
.t-premium .sxi-company,.t-premium .sxi-title,.t-premium .sxi-party-name,.t-premium .sxi-trow--grand,.t-premium .sxi-thanks,.t-premium .sxi-items th{font-family:var(--sxi-serif)}
.t-premium .sxi-mono{background:transparent;border:1px solid var(--sxi-gold);color:var(--sxi-gold-tx);border-radius:50%;font-family:var(--sxi-serif);font-weight:400;font-size:17px;letter-spacing:.08em;box-shadow:inset 0 0 0 3px var(--sxi-paper),inset 0 0 0 4px rgba(var(--sxi-gold-rgb),.5);width:52px;height:52px}
.t-premium .sxi-company{font-size:15px;font-weight:600;letter-spacing:.22em;text-transform:uppercase}
.t-premium .sxi-tagline{font-family:var(--sxi-serif);font-style:italic;font-size:12px;letter-spacing:.02em}
.t-premium .sxi-head{display:flex;justify-content:space-between;align-items:center;gap:24px}
.t-premium .sxi-titlebox{text-align:right}
.t-premium .sxi-title{font-size:44px;font-style:italic;font-weight:400;line-height:1;letter-spacing:.01em}
.t-premium .sxi-title-no{font-size:11px;letter-spacing:.2em;text-transform:uppercase;color:var(--sxi-gold-tx);margin-top:8px;font-weight:600}
.t-premium .sxi-orn{display:flex;align-items:center;gap:12px;margin:22px 0 22px}
.t-premium .sxi-orn span{flex:1;height:1px;background:var(--sxi-gold)}
.t-premium .sxi-orn i{width:7px;height:7px;transform:rotate(45deg);border:1px solid var(--sxi-gold)}
.t-premium .sxi-ml,.t-premium .sxi-label{color:var(--sxi-gold-tx);letter-spacing:.16em}
.t-premium .sxi-meta{margin-bottom:28px}
.t-premium .sxi-mi{border-left:1px solid rgba(var(--sxi-gold-rgb),.5);padding-left:12px}
.t-premium .sxi-party-name{font-size:15px;font-weight:600}
.t-premium .sxi-items th{font-size:11.5px;text-transform:none;font-variant:small-caps;letter-spacing:.14em;color:var(--sxi-t);border-top:1px solid var(--sxi-gold);border-bottom:1px solid var(--sxi-gold);font-weight:600;padding:9px 10px}
.t-premium .sxi-items td{border-bottom:1px solid rgba(var(--sxi-gold-rgb),.28)}
.t-premium .sxi-thumb{border-radius:4px;border-color:rgba(var(--sxi-gold-rgb),.4)}
.t-premium .sxi-trow--grand{background:var(--sxi-t);color:var(--sxi-paper);border:0;padding:14px 18px;margin-top:12px;font-size:20px;font-weight:600;box-shadow:inset 0 0 0 3px var(--sxi-t),inset 0 0 0 4px rgba(var(--sxi-gold-rgb),.7)}
.t-premium .sxi-trow--grand .sxi-tl{font-style:italic;font-weight:400}
.t-premium .sxi-trow--grand .sxi-tv{color:var(--sxi-a-light)}
.t-premium .sxi-note p{background:rgba(255,255,255,.55);font-family:var(--sxi-serif);font-style:italic;font-size:12.5px}
.t-premium .sxi-footer{display:block;text-align:center;margin-top:auto;padding-top:18px;border-top:1px solid rgba(var(--sxi-gold-rgb),.5)}
.t-premium .sxi-thanks{font-style:italic;font-weight:400;font-size:17px}
.t-premium .sxi-chips{justify-content:center;max-width:none;margin-top:10px}
.t-premium .sxi-chip{background:none;color:var(--sxi-muted);letter-spacing:.06em}
@media print{
	html.sxi-h-premium,html.sxi-h-premium body{background:var(--sxi-paper) !important}
	.t-premium .sxi-sheet{box-shadow:none !important;background-color:transparent}
	.t-premium .sxi-frame{display:block;position:fixed;top:24px;right:24px;bottom:24px;left:24px;border:1px solid var(--sxi-gold);pointer-events:none}
	.t-premium .sxi-frame::after{content:"";position:absolute;top:4px;right:4px;bottom:4px;left:4px;border:1px solid rgba(var(--sxi-gold-rgb),.45)}
}
.t-premium .sxi-chip+.sxi-chip::before{content:"\25C6";font-size:6px;color:var(--sxi-gold);margin-right:12px;vertical-align:middle}
CSS;

			case 'elegant':
				return <<<'CSS'
.t-elegant .sxi-sheet{--pad-y:46px;--pad-x:76px;font-family:var(--sxi-serif);font-size:13px}
.t-elegant .sxi-masthead{text-align:center}
.t-elegant .sxi-brand{flex-direction:column;gap:10px}
.t-elegant .sxi-mono{width:44px;height:44px;border-radius:50%;background:none;color:var(--sxi-p-ink);border:1px solid var(--sxi-p-ink);font-weight:400;font-size:19px;letter-spacing:.12em;font-family:var(--sxi-serif)}
.t-elegant .sxi-company{font-size:24px;font-weight:400;letter-spacing:.06em}
.t-elegant .sxi-tagline{font-style:italic;font-size:13px}
.t-elegant .sxi-contact--inline{margin-top:8px;font-size:11.5px;letter-spacing:.02em}
.t-elegant .sxi-contact--inline .sxi-cl{display:inline}
.t-elegant .sxi-contact--inline .sxi-cl+.sxi-cl::before{content:"\00B7";margin:0 8px;color:var(--sxi-faint)}
.t-elegant .sxi-double{height:5px;border-top:1px solid var(--sxi-t);border-bottom:1px solid var(--sxi-t);margin:16px 0 16px;opacity:.75}
.t-elegant .sxi-titleblock{text-align:center;margin-bottom:18px}
.t-elegant .sxi-title{font-size:12px;letter-spacing:.5em;text-transform:uppercase;color:var(--sxi-muted);font-family:var(--sxi-sans);font-weight:500;padding-left:.5em}
.t-elegant .sxi-title-no{font-size:25px;margin-top:4px;letter-spacing:.02em;line-height:1.2}
.t-elegant .sxi-meta--inline{display:flex;justify-content:center;flex-wrap:wrap;gap:0;margin:10px 0 0}
.t-elegant .sxi-meta--inline .sxi-mi{padding:0 18px;border-left:1px solid var(--sxi-line-strong)}
.t-elegant .sxi-meta--inline .sxi-mi:first-child{border-left:0}
.t-elegant .sxi-ml,.t-elegant .sxi-label,.t-elegant .sxi-items th{font-family:var(--sxi-sans);font-size:9.5px;letter-spacing:.2em;font-weight:500}
.t-elegant .sxi-mv{font-weight:400;font-size:13px}
.t-elegant .sxi-parties{margin-bottom:18px;gap:40px}
.t-elegant .sxi-party{text-align:center}
.t-elegant .sxi-party-name{font-size:16px;font-weight:400;font-style:italic}
.t-elegant .sxi-pl{font-size:12px;line-height:1.5}
.t-elegant .sxi-items th{border-bottom:1px solid var(--sxi-t);padding-bottom:10px}
.t-elegant .sxi-items td{padding:10px 10px;border-bottom-color:var(--sxi-line)}
.t-elegant .sxi-item-name{font-weight:400;font-size:13.5px}
.t-elegant .sxi-c-total{font-weight:400}
.t-elegant .sxi-thumb{border-radius:50%}
.t-elegant .sxi-trow--grand{border-top:0;font-weight:400;font-size:20px;padding-top:12px;margin-top:10px;position:relative;box-shadow:0 -1px 0 var(--sxi-t),0 -4px 0 #fff,0 -5px 0 var(--sxi-t)}
.t-elegant .sxi-trow--grand .sxi-tv{font-weight:400;color:var(--sxi-p-ink)}
.t-elegant .sxi-note p{background:none;border:0;padding:0;font-style:italic;font-size:13px}
.t-elegant .sxi-kv b{font-weight:400}
.t-elegant .sxi-footer{display:block;text-align:center;margin-top:auto;padding-top:22px;border-top:1px solid var(--sxi-line-strong)}
.t-elegant .sxi-thanks{font-style:italic;font-weight:400;font-size:16px}
CSS;

			case 'studio':
				return <<<'CSS'
.t-studio .sxi-sheet{--pad-y:56px;--pad-x:0px;padding:50px 0 44px;background:linear-gradient(90deg,var(--sxi-p) 0 196px,#fff 196px)}
@media print{
	html.sxi-h-studio{background:linear-gradient(90deg,var(--sxi-p) 0 196px,#fff 196px) !important}
	html.sxi-h-studio body{background:transparent !important}
	.t-studio .sxi-sheet{background:transparent !important}
}
.t-studio .sxi-studio{display:grid;grid-template-columns:196px 1fr;flex:1}
.t-studio .sxi-aside{padding:0 22px 0 28px;color:var(--sxi-on-p)}
.t-studio .sxi-aside .sxi-brand{flex-direction:column;align-items:flex-start;gap:14px;margin-bottom:34px}
.t-studio .sxi-aside .sxi-logo-wrap{background:#fff;padding:8px;border-radius:10px}
.t-studio .sxi-aside .sxi-logo{max-width:130px;max-height:44px}
.t-studio .sxi-aside .sxi-mono{background:transparent;color:inherit;border:2px solid currentColor;border-radius:0;width:50px;height:50px;font-size:18px;font-weight:800}
.t-studio .sxi-aside .sxi-company{font-size:17px;font-weight:800}
.t-studio .sxi-aside .sxi-tagline{color:inherit;opacity:.78}
.t-studio .sxi-aside-sec{margin-bottom:22px}
.t-studio .sxi-aside-label{font-size:9.5px;letter-spacing:.16em;text-transform:uppercase;font-weight:700;opacity:.7;margin-bottom:6px}
.t-studio .sxi-aside .sxi-contact{color:inherit;font-size:11.5px}
.t-studio .sxi-main{padding:0 44px 0 38px;display:flex;flex-direction:column;min-width:0}
.t-studio .sxi-display{font-size:80px;font-weight:900;letter-spacing:-.055em;line-height:.82;text-transform:uppercase;margin-left:-5px}
.t-studio .sxi-display span{color:var(--sxi-p)}
.t-studio .sxi-studio-row{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;margin:18px 0 16px;padding-bottom:14px;border-bottom:3px solid var(--sxi-t)}
.t-studio .sxi-title-no,.t-studio .sxi-bignum{display:flex;flex-direction:column;gap:6px}
.t-studio .sxi-title-no .sxi-num{font-size:18px;font-weight:700}
.t-studio .sxi-bignum{text-align:right;align-items:flex-end}
.t-studio .sxi-bignum .sxi-ml{display:flex;gap:8px;align-items:center}
.t-studio .sxi-bignum .sxi-num{font-size:38px;font-weight:900;letter-spacing:-.035em;line-height:1}
.t-studio .sxi-meta{margin-bottom:20px;grid-template-columns:repeat(auto-fit,minmax(88px,1fr));gap:12px 16px}
.t-studio .sxi-items th{color:var(--sxi-t);font-weight:800;border-bottom:2px solid var(--sxi-t)}
.t-studio .sxi-item-name{font-weight:700;font-size:12px}
.t-studio .sxi-items td{padding:10px 8px}
.t-studio .sxi-items th{padding:9px 8px}
.t-studio .sxi-summary-totals{width:250px}
.t-studio .sxi-summary{gap:28px}
.t-studio .sxi-trow--grand{border-top:3px solid var(--sxi-t);font-size:24px;font-weight:900;letter-spacing:-.02em}
.t-studio .sxi-trow--grand .sxi-tv{font-weight:900;background:linear-gradient(transparent 60%,rgba(var(--sxi-p-rgb),.28) 60%,rgba(var(--sxi-p-rgb),.28) 92%,transparent 92%)}
.t-studio .sxi-footer{margin-top:auto;border-top:1px solid var(--sxi-line);padding-top:18px}
.t-studio .sxi-thanks{font-size:16px;font-weight:800;letter-spacing:-.01em}
CSS;

			case 'aurora':
				return <<<'CSS'
.t-aurora .sxi-sheet{--pad-y:44px;--pad-x:48px}
.t-aurora .sxi-band{margin:calc(-1 * var(--pad-y)) calc(-1 * var(--pad-x)) 22px;padding:30px var(--pad-x) 28px;color:#fff;border-radius:0 0 28px 28px;background-color:var(--sxi-p-deep);background-image:linear-gradient(180deg,rgba(0,0,0,.06),rgba(0,0,0,.14)),radial-gradient(58% 95% at 0% 0%,rgba(var(--sxi-p-rgb),1) 0,rgba(var(--sxi-p-rgb),0) 72%),radial-gradient(52% 90% at 100% 0%,rgba(var(--sxi-a-rgb),.62) 0,rgba(var(--sxi-a-rgb),0) 70%),radial-gradient(60% 110% at 78% 115%,rgba(var(--sxi-p-rgb),.9) 0,rgba(var(--sxi-p-rgb),0) 70%),radial-gradient(45% 80% at 30% 120%,rgba(var(--sxi-a-rgb),.42) 0,rgba(var(--sxi-a-rgb),0) 70%)}
.t-aurora .sxi-band-top{display:flex;justify-content:space-between;align-items:center;gap:24px}
.t-aurora .sxi-band .sxi-contact{color:rgba(255,255,255,.85);text-align:right;font-size:11px}
.t-aurora .sxi-band .sxi-tagline{color:rgba(255,255,255,.8)}
.t-aurora .sxi-band .sxi-logo-wrap{background:#fff;border-radius:12px;padding:7px 10px}
.t-aurora .sxi-band .sxi-logo{max-height:40px}
.t-aurora .sxi-mono{background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.45);color:#fff;border-radius:14px}
.t-aurora .sxi-band-hero{display:flex;justify-content:space-between;align-items:flex-end;gap:24px;margin-top:22px}
.t-aurora .sxi-title{font-size:40px;font-weight:800;letter-spacing:-.035em;line-height:1}
.t-aurora .sxi-title-no{font-size:14px;opacity:.85;margin-top:8px;font-weight:500}
.t-aurora .sxi-frost{width:270px;flex:none;padding:16px 20px;border-radius:18px;background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.38);box-shadow:inset 0 1px 0 rgba(255,255,255,.35)}
.t-aurora .sxi-amount-label{font-size:11.5px;font-weight:600;opacity:.88}
.t-aurora .sxi-amount-value{font-size:28px;font-weight:800;letter-spacing:-.02em;margin:4px 0 10px;line-height:1.1;overflow-wrap:anywhere}
.t-aurora .sxi-amount-foot{display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:11.5px}
.t-aurora .sxi-cards{gap:14px}
.t-aurora .sxi-cards .sxi-party{border-radius:18px;padding:14px 16px;background:linear-gradient(180deg,var(--sxi-p-soft),#fff);border:1px solid var(--sxi-p-tint)}
.t-aurora .sxi-label{color:var(--sxi-p-ink)}
.t-aurora .sxi-items th{color:var(--sxi-p-ink);border-bottom:2px solid var(--sxi-p-tint);padding-bottom:9px}
.t-aurora .sxi-items td{border-bottom:1px solid var(--sxi-line)}
.t-aurora .sxi-thumb{border-radius:12px}
.t-aurora .sxi-totals{border-radius:18px;padding:12px 18px;border:1px solid var(--sxi-p-tint);background:linear-gradient(180deg,#fff,var(--sxi-p-soft))}
.t-aurora .sxi-trow--grand{margin:10px -10px 0;border:0;padding:12px 14px;border-radius:12px;color:#fff;font-size:18px;background-color:var(--sxi-p-deep);background-image:linear-gradient(120deg,rgba(var(--sxi-p-rgb),1),rgba(var(--sxi-p-rgb),.75) 60%,rgba(var(--sxi-a-rgb),.65))}
.t-aurora .sxi-note p{border-left:0;border-radius:14px;background:var(--sxi-p-soft)}
.t-aurora .sxi-footer{margin-top:auto;padding-top:16px;border-top:2px solid;border-image:linear-gradient(90deg,var(--sxi-p),var(--sxi-a),transparent) 1}
.t-aurora .sxi-thanks{font-size:15px;font-weight:700}
.t-aurora .sxi-chip{background:var(--sxi-p-soft);color:var(--sxi-p-ink);border:1px solid var(--sxi-p-tint)}
CSS;

			case 'swiss':
				return <<<'CSS'
.t-swiss .sxi-sheet{--pad-y:48px;--pad-x:52px;font-family:"Helvetica Neue",Inter,Arial,sans-serif}
.t-swiss .sxi-num,.t-swiss td.sxi-c-sku{font-family:var(--sxi-mono);font-variant-numeric:tabular-nums;letter-spacing:-.02em}
.t-swiss .sxi-swiss-top{display:grid;grid-template-columns:5fr 4fr 3fr;gap:20px;border-top:8px solid var(--sxi-t);padding-top:12px;align-items:start}
.t-swiss .sxi-brand{flex-direction:column;align-items:flex-start;gap:10px}
.t-swiss .sxi-logo{max-height:40px;max-width:150px}
.t-swiss .sxi-mono{border-radius:0;background:var(--sxi-t);color:#fff;width:40px;height:40px;font-size:14px}
.t-swiss .sxi-company{font-size:15px;font-weight:800;letter-spacing:-.01em}
.t-swiss .sxi-contact{color:var(--sxi-t);font-size:11px}
.t-swiss .sxi-swiss-hero{margin:22px 0 16px}
.t-swiss .sxi-dot{display:inline-block;width:9px;height:9px;border-radius:50%;background:var(--sxi-p);margin-right:8px;vertical-align:0}
.t-swiss .sxi-ml{color:var(--sxi-t);font-weight:700;letter-spacing:.06em}
.t-swiss .sxi-huge{font-size:60px;font-weight:700;letter-spacing:-.06em;line-height:1;margin-top:8px;overflow-wrap:anywhere}
.t-swiss .sxi-meta{border-top:2px solid var(--sxi-t);padding-top:10px;margin-bottom:24px;gap:14px 20px}
.t-swiss .sxi-mi .sxi-ml::before{content:"";display:inline-block;width:6px;height:6px;border-radius:50%;background:var(--sxi-p);margin-right:6px;vertical-align:1px}
.t-swiss .sxi-mv{font-family:var(--sxi-mono);font-weight:500;font-size:12px;letter-spacing:-.02em}
.t-swiss .sxi-parties .sxi-party{border-top:1px solid var(--sxi-t);padding-top:8px}
.t-swiss .sxi-label{color:var(--sxi-t);font-weight:700}
.t-swiss .sxi-party-name{font-weight:700}
.t-swiss .sxi-pl{color:var(--sxi-t)}
.t-swiss .sxi-c-idx{display:table-cell;color:var(--sxi-t);padding-right:14px}
.t-swiss .sxi-items th{color:var(--sxi-t);font-weight:700;border-top:3px solid var(--sxi-t);border-bottom:1px solid var(--sxi-t);padding:9px 10px}
.t-swiss .sxi-items td{border-bottom:1px solid var(--sxi-line-strong);padding:10px 10px}
.t-swiss .sxi-items th.sxi-c-idx+th,.t-swiss .sxi-items td.sxi-c-idx+td{padding-left:4px}
.t-swiss .sxi-thumb{border-radius:0}
.t-swiss .sxi-c-total{font-weight:700}
.t-swiss .sxi-tl{color:var(--sxi-t);text-transform:uppercase;font-size:10.5px;letter-spacing:.06em;font-weight:600}
.t-swiss .sxi-trow{border-bottom:1px solid var(--sxi-line-strong);padding:5px 0}
.t-swiss .sxi-trow--grand{border-top:3px solid var(--sxi-t);border-bottom:8px solid var(--sxi-t);margin-top:0;padding:12px 0 14px;font-size:26px;align-items:flex-end}
.t-swiss .sxi-trow--grand .sxi-tl{font-size:11px}
.t-swiss .sxi-note p{background:none;border:0;border-left:3px solid var(--sxi-p);border-radius:0}
.t-swiss .sxi-pill{border-radius:0}
.t-swiss .sxi-footer{margin-top:auto;border-top:1px solid var(--sxi-t);padding-top:14px}
.t-swiss .sxi-thanks{font-weight:800}
.t-swiss .sxi-chip{border-radius:0;background:none;border:1px solid var(--sxi-t);font-family:var(--sxi-mono);font-size:10px}
CSS;

			case 'noir':
				return <<<'CSS'
.t-noir .sxi-sheet{--pad-y:44px;--pad-x:52px}
.t-noir .sxi-band{position:relative;margin:calc(-1 * var(--pad-y)) calc(-1 * var(--pad-x)) 26px;padding:32px var(--pad-x) 28px;color:#fff;background-color:var(--sxi-ink);background-image:radial-gradient(70% 140% at 100% 0%,rgba(var(--sxi-p-rgb),.38) 0,rgba(var(--sxi-p-rgb),0) 62%),radial-gradient(40% 90% at 0% 100%,rgba(var(--sxi-p-rgb),.14) 0,rgba(var(--sxi-p-rgb),0) 70%);border-bottom:4px solid var(--sxi-p);border-image:linear-gradient(90deg,var(--sxi-p),var(--sxi-a-light)) 1}
.t-noir .sxi-band-top{display:flex;justify-content:space-between;align-items:flex-start;gap:24px}
.t-noir .sxi-band .sxi-contact{color:rgba(255,255,255,.62);text-align:right;font-size:11px}
.t-noir .sxi-band .sxi-tagline{color:rgba(255,255,255,.6)}
.t-noir .sxi-band .sxi-logo-wrap{background:#fff;border-radius:8px;padding:6px 9px}
.t-noir .sxi-band .sxi-logo{max-height:40px}
.t-noir .sxi-mono{background:transparent;border:1px solid rgba(255,255,255,.35);color:#fff;border-radius:10px}
.t-noir .sxi-band-hero{display:flex;justify-content:space-between;align-items:flex-end;gap:24px;margin-top:22px}
.t-noir .sxi-eyebrow{font-size:11px;letter-spacing:.42em;text-transform:uppercase;color:var(--sxi-a-light);font-weight:600}
.t-noir .sxi-title-no{font-size:28px;font-weight:600;letter-spacing:-.02em;margin-top:6px;line-height:1.15}
.t-noir .sxi-band-amount{text-align:right}
.t-noir .sxi-amount-label{font-size:11px;color:rgba(255,255,255,.65);letter-spacing:.06em;text-transform:uppercase;font-weight:600;display:flex;gap:10px;align-items:center;justify-content:flex-end}
.t-noir .sxi-amount-value{font-size:32px;font-weight:700;letter-spacing:-.02em;margin-top:6px;line-height:1.1}
.sxi-pill--dark.sxi-pill--paid{background:rgba(16,185,129,.18);color:#6ee7b7}
.sxi-pill--dark.sxi-pill--due{background:rgba(245,158,11,.18);color:#fcd34d}
.sxi-pill--dark.sxi-pill--refunded{background:rgba(148,163,184,.2);color:#cbd5e1}
.sxi-pill--dark.sxi-pill--cancelled{background:rgba(239,68,68,.18);color:#fca5a5}
.t-noir .sxi-meta{padding-bottom:18px;border-bottom:1px solid var(--sxi-line);margin-bottom:22px}
.t-noir .sxi-ml,.t-noir .sxi-label{color:var(--sxi-muted)}
.t-noir .sxi-items th{color:var(--sxi-ink);font-weight:700;border-bottom:2px solid var(--sxi-ink)}
.t-noir .sxi-summary-totals{width:310px}
.t-noir .sxi-totals{background:var(--sxi-ink);color:#fff;border-radius:14px;padding:12px 20px;background-image:radial-gradient(80% 120% at 100% 0%,rgba(var(--sxi-p-rgb),.3),rgba(var(--sxi-p-rgb),0) 60%)}
.t-noir .sxi-totals .sxi-tl,.t-noir .sxi-totals .sxi-trow--neg .sxi-tv{color:rgba(255,255,255,.62)}
.t-noir .sxi-trow--grand{border-top:1px solid rgba(255,255,255,.16);font-size:20px}
.t-noir .sxi-trow--grand .sxi-tl{color:#fff !important}
.t-noir .sxi-trow--grand .sxi-tv{color:var(--sxi-a-light)}
.t-noir .sxi-trow--net .sxi-tl{color:#fff !important}
.t-noir .sxi-footer{margin-top:auto;border-top:1px solid var(--sxi-line);padding-top:18px}
CSS;
		}
		return '';
	}

	/**
	 * Wrap the template body into the shared standalone document.
	 */
	private static function document( array $d, string $inner, bool $is_print_view ): string {
		$t         = $d['template'];
		$title     = sprintf( /* translators: %s: invoice number */ __( 'Invoice %s', 'shop-explorer' ), $d['invoice_number'] );
		$doc_title = $title . ' - ' . $d['company_name'];
		$lang      = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'language' ) : 'en';

		$css  = self::css_vars( $d );
		$css .= self::css_base( $d['page'] );
		$css .= self::css_theme( $t );

		$body_class = 'sxi t-' . $t . ' ' . ( $is_print_view ? 'sxi-print' : 'sxi-embed' );

		$html  = '<!DOCTYPE html><html lang="' . esc_attr( $lang ) . '" class="sxi-h sxi-h-' . esc_attr( $t ) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">';
		$html .= '<title>' . esc_html( $doc_title ) . '</title><style>' . $css . '</style></head>';
		$html .= '<body class="' . esc_attr( $body_class ) . '">';

		if ( $is_print_view ) {
			$html .= '<div class="sxi-toolbar"><div class="sxi-tb-title"><b>' . esc_html( $title ) . '</b><span>' . esc_html( $d['company_name'] ) . ' &middot; ' . esc_html__( 'Choose "Save as PDF" in the print dialog to download', 'shop-explorer' ) . '</span></div>';
			$html .= '<div class="sxi-tb-actions"><button type="button" class="sxi-btn" onclick="if(window.history.length>1){window.history.back();}else{window.close();}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>' . esc_html__( 'Back', 'shop-explorer' ) . '</button>';
			$html .= '<button type="button" class="sxi-btn sxi-btn--primary" onclick="window.print()"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>' . esc_html__( 'Print / Save as PDF', 'shop-explorer' ) . '</button></div></div>';
		}

		$html .= '<div class="sxi-sheet" data-page="' . esc_attr( $d['page'] ) . '">' . $inner . '</div>';

		if ( $is_print_view ) {
			$html .= '<script>(function(){var s=document.querySelector(".sxi-sheet");function fit(){if(!s)return;s.style.zoom="";var z=Math.min(1,(window.innerWidth-16)/s.offsetWidth);if(z<1){s.style.zoom=z;}}'
				. 'window.addEventListener("resize",fit);window.addEventListener("beforeprint",function(){if(s)s.style.zoom="";});window.addEventListener("afterprint",fit);fit();'
				. 'if(!/[?&]noprint=1/.test(location.search)){window.addEventListener("load",function(){setTimeout(function(){window.print();},350);});}})();</script>';
		}

		return $html . '</body></html>';
	}
}
