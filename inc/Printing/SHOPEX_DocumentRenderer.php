<?php
/**
 * Shop Explorer Document Renderer (Order Sheet & Packing Slip).
 *
 * One document shell (embedded <style>, `sxd-` prefixed classes) shared by six
 * templates. The template is applied as a body class (`sxd-t-{id}`), so the
 * admin live preview, single-order print, bulk print and REST endpoints all
 * produce the exact same output.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Printing;

use SHOPEX\Shipping\SHOPEX_Shipment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_DocumentRenderer {

	/**
	 * Paper sizes: CSS @page size, screen px width/height and print margin.
	 */
	public const PAPERS = [
		'A4'     => [ 'css' => 'A4', 'w' => 794, 'h' => 1123, 'margin' => '12mm' ],
		'Letter' => [ 'css' => 'letter', 'w' => 816, 'h' => 1056, 'margin' => '0.5in' ],
		'Legal'  => [ 'css' => 'legal', 'w' => 816, 'h' => 1344, 'margin' => '0.5in' ],
		'A5'     => [ 'css' => 'A5', 'w' => 559, 'h' => 794, 'margin' => '8mm' ],
	];

	/**
	 * Default print settings (mirrors Activate.php so missing keys keep their intended default).
	 */
	public const DEFAULTS = [
		'print_template'          => 'standard',
		'print_accent_color'      => '',
		'print_show_signature'    => true,
		'paper_size'              => 'A4',
		'os_show_sku'             => true,
		'os_show_image'           => true,
		'os_show_attributes'      => true,
		'os_show_customer_note'   => true,
		'os_show_tracking'        => true,
		'os_show_payment_method'  => false,
		'os_show_shipping_method' => true,
		'os_show_prices'          => false,
		'ps_show_sku'             => true,
		'ps_show_image'           => false,
		'ps_show_attributes'      => true,
		'ps_show_customer_note'   => true,
		'ps_show_tracking'        => false,
		'ps_show_payment_method'  => false,
		'ps_show_shipping_method' => true,
		'ps_show_prices'          => false,
		'ps_show_footer_message'  => true,
		'ps_footer_message'       => '',
	];

	/**
	 * Available templates.
	 *
	 * @return array<string,array{id:string,name:string,description:string}>
	 */
	/** Templates usable without Pro (the rest can be previewed only). */
	const FREE_TEMPLATES = [ 'standard' ];

	public static function templates(): array {
		$list = [
			'standard' => [ __( 'Standard', 'shop-explorer' ), __( 'Refined classic layout: clean, dense and easy to scan.', 'shop-explorer' ) ],
			'modern'   => [ __( 'Modern', 'shop-explorer' ), __( 'Soft cards, rounded table and brand-colour chips for status and shipping.', 'shop-explorer' ) ],
			'bold'     => [ __( 'Warehouse Bold', 'shop-explorer' ), __( 'High-contrast pick & pack: huge order number, big quantity badges, barcode.', 'shop-explorer' ) ],
			'compact'  => [ __( 'Compact', 'shop-explorer' ), __( 'Space-saving small type that fits many more items per page.', 'shop-explorer' ) ],
			'elegant'  => [ __( 'Elegant', 'shop-explorer' ), __( 'Boutique serif style with centred logo and a thank-you note for parcels.', 'shop-explorer' ) ],
			'label'    => [ __( 'Shipping Label', 'shop-explorer' ), __( 'Sticker-friendly: big ship-to hero and scannable order barcode on top.', 'shop-explorer' ) ],
		];
		$out = [];
		foreach ( $list as $id => $meta ) {
			$out[ $id ] = [ 'id' => $id, 'name' => $meta[0], 'description' => $meta[1], 'is_pro' => ! in_array( $id, self::FREE_TEMPLATES, true ) ];
		}
		return $out;
	}

	/**
	 * Merge settings with defaults and sanitize template/paper/accent.
	 *
	 * @param array $settings
	 * @return array
	 */
	public static function prepare_settings( array $settings ): array {
		$s = array_merge( self::DEFAULTS, $settings );
		foreach ( self::DEFAULTS as $key => $default ) {
			if ( is_bool( $default ) ) {
				$val = $s[ $key ];
				$s[ $key ] = is_string( $val ) ? ! in_array( strtolower( $val ), [ '', '0', 'false', 'no', 'off' ], true ) : (bool) $val;
			}
		}
		if ( ! isset( self::templates()[ $s['print_template'] ] ) ) {
			$s['print_template'] = 'standard';
		}
		if ( ! isset( self::PAPERS[ $s['paper_size'] ] ) ) {
			$s['paper_size'] = 'A4';
		}
		$accent = is_string( $s['print_accent_color'] ) ? sanitize_hex_color( $s['print_accent_color'] ) : '';
		$s['print_accent_color'] = $accent ?: '';
		$s['ps_footer_message']  = is_string( $s['ps_footer_message'] ) ? $s['ps_footer_message'] : '';
		return $s;
	}

	/**
	 * Resolve the accent colour: explicit print override, else store brand colour, else neutral dark.
	 *
	 * @param array $s Prepared settings.
	 * @return string
	 */
	public static function accent_color( array $s ): string {
		if ( ! empty( $s['print_accent_color'] ) ) {
			return $s['print_accent_color'];
		}
		$inv   = get_option( 'shop_explorer_invoice_settings', [] );
		$brand = is_array( $inv ) && ! empty( $inv['color_primary'] ) ? sanitize_hex_color( $inv['color_primary'] ) : '';
		return $brand ?: '#0f172a';
	}

	/**
	 * Render a single document (Order Sheet or Packing Slip).
	 *
	 * @param string          $doc_type      'order_sheet' or 'packing_slip'.
	 * @param \WC_Order|array $order         Order, or anything else for mock preview data.
	 * @param array           $settings      Print settings.
	 * @param bool            $wrap_document Wrap with the full HTML shell.
	 * @param string          $mode          'print' (toolbar + auto print) or 'embed' (preview).
	 * @return string
	 */
	public static function render( string $doc_type, $order, array $settings = [], bool $wrap_document = true, string $mode = 'print' ): string {
		$s    = self::prepare_settings( $settings );
		$d    = self::normalize_data( $order, $s );
		$body = self::render_sheet( $doc_type, $d, $s );

		if ( ! $wrap_document ) {
			return $body;
		}

		$title = 'packing_slip' === $doc_type ? __( 'Packing Slip', 'shop-explorer' ) : __( 'Order Sheet', 'shop-explorer' );
		return self::wrap_html_document( $title . ' #' . $d['order_number'], $body, $s['paper_size'], $s, $mode );
	}

	/**
	 * Build the sheet markup for one order.
	 *
	 * @param string $doc_type
	 * @param array  $d Normalized data.
	 * @param array  $s Prepared settings.
	 * @return string
	 */
	public static function render_sheet( string $doc_type, array $d, array $s ): string {
		$is_slip = 'packing_slip' === $doc_type;
		$p       = $is_slip ? 'ps_' : 'os_';
		$tpl     = $s['print_template'];
		$opt     = [
			'img'      => ! empty( $s[ $p . 'show_image' ] ),
			'sku'      => ! empty( $s[ $p . 'show_sku' ] ),
			'attrs'    => ! empty( $s[ $p . 'show_attributes' ] ),
			'prices'   => ! empty( $s[ $p . 'show_prices' ] ),
			'note'     => ! empty( $s[ $p . 'show_customer_note' ] ),
			'tracking' => ! empty( $s[ $p . 'show_tracking' ] ),
			'payment'  => ! empty( $s[ $p . 'show_payment_method' ] ),
			'method'   => ! empty( $s[ $p . 'show_shipping_method' ] ),
		];
		$title   = $is_slip ? __( 'Packing Slip', 'shop-explorer' ) : __( 'Order Sheet', 'shop-explorer' );

		$html  = '<section class="sxd-sheet sxd-doc-' . ( $is_slip ? 'ps' : 'os' ) . '" data-page="' . esc_attr( $s['paper_size'] ) . '">';
		$parties = self::block_parties( $d, $opt, $is_slip );
		if ( 'label' === $tpl ) {
			// Ship-to is the hero of the label: first thing on the sheet.
			$html .= '<div class="sxd-hero">' . $parties['ship'] . '</div>';
			$html .= self::block_header( $d, $s, $opt, $title, $tpl );
			$html .= '<div class="sxd-parties">' . $parties['bill'] . $parties['extra'] . '</div>';
		} else {
			$html .= self::block_header( $d, $s, $opt, $title, $tpl );
			$html .= self::block_chips( $d, $opt );
			$html .= '<div class="sxd-parties' . ( $parties['extra'] ? ' sxd-parties-3' : '' ) . '">' . $parties['ship'] . $parties['bill'] . $parties['extra'] . '</div>';
		}
		$html .= self::block_items( $d, $opt );
		$html .= self::block_summary( $d, $opt );
		$html .= self::block_footer( $d, $s, $is_slip );
		$html .= '</section>';
		return $html;
	}

	/**
	 * Header: brand + document title/meta.
	 */
	private static function block_header( array $d, array $s, array $opt, string $title, string $tpl ): string {
		$logo = ! empty( $d['logo_url'] ) ? '<img class="sxd-logo" src="' . esc_url( $d['logo_url'] ) . '" alt="">' : '';

		$brand  = '<div class="sxd-brand">' . $logo;
		$brand .= '<div class="sxd-store">' . esc_html( $d['company_name'] ) . '</div>';
		$lines  = self::lines( $d['company_address'] );
		if ( $d['company_email'] ) {
			$lines[] = $d['company_email'];
		}
		if ( $lines ) {
			$brand .= '<div class="sxd-store-addr">' . implode( '<span class="sxd-sep"></span>', array_map( 'esc_html', $lines ) ) . '</div>';
		}
		$brand .= '</div>';

		$meta = [
			__( 'Order date', 'shop-explorer' ) => esc_html( $d['order_date'] ),
		];
		if ( $opt['method'] && $d['shipping_method'] ) {
			$meta[ __( 'Shipping', 'shop-explorer' ) ] = esc_html( $d['shipping_method'] );
		}
		if ( $opt['payment'] && $d['payment_method'] ) {
			$meta[ __( 'Payment', 'shop-explorer' ) ] = esc_html( $d['payment_method'] );
		}
		$meta[ __( 'Items', 'shop-explorer' ) ] = esc_html( (string) $d['total_qty'] );

		$doc  = '<div class="sxd-docmeta">';
		$doc .= '<div class="sxd-doctitle">' . esc_html( $title ) . '</div>';
		$doc .= '<div class="sxd-ordno"><span class="sxd-ordno-l">' . esc_html__( 'Order', 'shop-explorer' ) . '</span> #' . esc_html( $d['order_number'] ) . '</div>';
		$doc .= '<dl class="sxd-meta">';
		foreach ( $meta as $k => $v ) {
			$doc .= '<div><dt>' . esc_html( $k ) . '</dt><dd>' . $v . '</dd></div>';
		}
		$doc .= '</dl>';
		if ( in_array( $tpl, [ 'bold', 'label' ], true ) ) {
			$doc .= '<div class="sxd-barcode">' . self::barcode_svg( (string) $d['order_number'] ) . '<div class="sxd-barcode-txt">*' . esc_html( self::barcode_text( (string) $d['order_number'] ) ) . '*</div></div>';
		}
		$doc .= '</div>';

		return '<header class="sxd-head">' . $brand . $doc . '</header>';
	}

	/**
	 * Status / shipping chips (visible in templates that style them).
	 */
	private static function block_chips( array $d, array $opt ): string {
		$chips = [];
		if ( $d['order_status'] ) {
			$chips[] = '<span class="sxd-chip sxd-chip-status">' . esc_html( $d['order_status'] ) . '</span>';
		}
		if ( $opt['method'] && $d['shipping_method'] ) {
			$chips[] = '<span class="sxd-chip">' . self::icon( 'truck' ) . esc_html( $d['shipping_method'] ) . '</span>';
		}
		if ( $opt['payment'] && $d['payment_method'] ) {
			$chips[] = '<span class="sxd-chip">' . self::icon( 'card' ) . esc_html( $d['payment_method'] ) . '</span>';
		}
		/* translators: %d: total quantity */
		$chips[] = '<span class="sxd-chip">' . self::icon( 'box' ) . esc_html( sprintf( _n( '%d item', '%d items', (int) $d['total_qty'], 'shop-explorer' ), (int) $d['total_qty'] ) ) . '</span>';
		return '<div class="sxd-chips">' . implode( '', $chips ) . '</div>';
	}

	/**
	 * Ship-to / bill-to (and fulfilment details on the order sheet).
	 */
	private static function block_parties( array $d, array $opt, bool $is_slip ): array {
		$ship_addr = $d['shipping_address']
			? self::format_address_html( $d['shipping_address'], $d['shipping_name'] ?: $d['billing_name'] )
			: self::format_address_html( $d['billing_address'], $d['billing_name'] );

		$contact = [];
		$phone   = $d['shipping_phone'] ?: $d['billing_phone'];
		if ( $phone ) {
			$contact[] = self::icon( 'phone' ) . esc_html( $phone );
		}
		if ( $d['billing_email'] ) {
			$contact[] = self::icon( 'mail' ) . esc_html( $d['billing_email'] );
		}
		$contact_html = $contact ? '<div class="sxd-contact">' . implode( '<br>', $contact ) . '</div>' : '';

		$ship  = '<div class="sxd-party sxd-shipto"><h4>' . esc_html__( 'Ship to', 'shop-explorer' ) . '</h4><div class="sxd-addr">' . $ship_addr . '</div>' . $contact_html . '</div>';
		$bill  = '<div class="sxd-party sxd-billto"><h4>' . esc_html__( 'Bill to', 'shop-explorer' ) . '</h4><div class="sxd-addr">' . self::format_address_html( $d['billing_address'], $d['billing_name'] ) . '</div></div>';

		$extra = '';
		if ( ! $is_slip ) {
			$rows = [];
			if ( $opt['method'] ) {
				$rows[] = [ __( 'Shipping method', 'shop-explorer' ), $d['shipping_method'] ?: __( 'Standard', 'shop-explorer' ) ];
			}
			if ( $opt['payment'] && $d['payment_method'] ) {
				$rows[] = [ __( 'Payment', 'shop-explorer' ), $d['payment_method'] ];
			}
			$rows[] = [ __( 'Status', 'shop-explorer' ), $d['order_status'] ];
			/* translators: 1: total quantity, 2: number of lines */
			$rows[] = [ __( 'To pick', 'shop-explorer' ), sprintf( __( '%1$d units / %2$d lines', 'shop-explorer' ), (int) $d['total_qty'], count( $d['items'] ) ) ];
			$extra  = '<div class="sxd-party sxd-fulfil"><h4>' . esc_html__( 'Fulfilment', 'shop-explorer' ) . '</h4><dl class="sxd-kv">';
			foreach ( $rows as $r ) {
				$extra .= '<div><dt>' . esc_html( $r[0] ) . '</dt><dd>' . esc_html( $r[1] ) . '</dd></div>';
			}
			$extra .= '</dl></div>';
		}

		return [ 'ship' => $ship, 'bill' => $bill, 'extra' => $extra ];
	}

	/**
	 * Items table.
	 */
	private static function block_items( array $d, array $opt ): string {
		$h  = '<table class="sxd-items"><thead><tr>';
		$h .= '<th class="sxd-c-chk"><span class="sxd-chk-h">' . self::icon( 'check' ) . '</span></th>';
		if ( $opt['img'] ) {
			$h .= '<th class="sxd-c-img"></th>';
		}
		$h .= '<th class="sxd-c-name">' . esc_html__( 'Product', 'shop-explorer' ) . '</th>';
		if ( $opt['sku'] ) {
			$h .= '<th class="sxd-c-sku">' . esc_html__( 'SKU', 'shop-explorer' ) . '</th>';
		}
		$h .= '<th class="sxd-c-qty">' . esc_html__( 'Qty', 'shop-explorer' ) . '</th>';
		if ( $opt['prices'] ) {
			$h .= '<th class="sxd-c-num">' . esc_html__( 'Price', 'shop-explorer' ) . '</th><th class="sxd-c-num">' . esc_html__( 'Total', 'shop-explorer' ) . '</th>';
		}
		$h .= '</tr></thead><tbody>';

		foreach ( $d['items'] as $item ) {
			$qty = (int) $item['qty'];
			$h  .= '<tr' . ( $qty > 1 ? ' class="sxd-multi"' : '' ) . '>';
			$h  .= '<td class="sxd-c-chk"><span class="sxd-box"></span></td>';
			if ( $opt['img'] ) {
				$h .= '<td class="sxd-c-img">' . ( ! empty( $item['image'] )
					? '<img src="' . esc_url( $item['image'] ) . '" alt="">'
					: '<span class="sxd-noimg">' . self::icon( 'box' ) . '</span>' ) . '</td>';
			}
			$h .= '<td class="sxd-c-name"><div class="sxd-pname">' . esc_html( $item['name'] ) . '</div>';
			if ( $opt['attrs'] && ! empty( $item['attributes'] ) ) {
				$h .= '<div class="sxd-attrs">' . esc_html( $item['attributes'] ) . '</div>';
			}
			$h .= '</td>';
			if ( $opt['sku'] ) {
				$h .= '<td class="sxd-c-sku">' . esc_html( $item['sku'] ?: '—' ) . '</td>';
			}
			$h .= '<td class="sxd-c-qty"><span class="sxd-qty">' . esc_html( (string) $qty ) . '</span></td>';
			if ( $opt['prices'] ) {
				$h .= '<td class="sxd-c-num">' . self::safe_price_html( $item['price_formatted'] ) . '</td><td class="sxd-c-num sxd-strong">' . self::safe_price_html( $item['total_formatted'] ) . '</td>';
			}
			$h .= '</tr>';
		}
		if ( empty( $d['items'] ) ) {
			$h .= '<tr><td class="sxd-empty" colspan="8">' . esc_html__( 'No items in this order.', 'shop-explorer' ) . '</td></tr>';
		}
		$h .= '</tbody></table>';
		return $h;
	}

	/**
	 * Tracking + customer note (left) and totals (right).
	 */
	private static function block_summary( array $d, array $opt ): string {
		$left = '';
		if ( $opt['tracking'] && ! empty( $d['tracking_number'] ) ) {
			$left .= '<div class="sxd-track">' . self::icon( 'truck' ) . '<div><div class="sxd-label">' . esc_html__( 'Tracking', 'shop-explorer' ) . '</div><div class="sxd-track-v">'
				. ( $d['carrier_name'] ? '<span>' . esc_html( $d['carrier_name'] ) . '</span> ' : '' )
				. '<code>' . esc_html( $d['tracking_number'] ) . '</code></div></div></div>';
		}
		if ( $opt['note'] && ! empty( $d['customer_note'] ) ) {
			$left .= '<div class="sxd-note">' . self::icon( 'note' ) . '<div><div class="sxd-label">' . esc_html__( 'Customer note', 'shop-explorer' ) . '</div><div class="sxd-note-v">' . nl2br( esc_html( $d['customer_note'] ) ) . '</div></div></div>';
		}

		$right = '';
		if ( $opt['prices'] ) {
			$rows = [ [ __( 'Subtotal', 'shop-explorer' ), $d['subtotal_formatted'], '' ] ];
			if ( ! empty( $d['discount_formatted'] ) ) {
				$rows[] = [ __( 'Discount', 'shop-explorer' ), '−' . $d['discount_formatted'], '' ];
			}
			$rows[] = [ __( 'Shipping', 'shop-explorer' ), $d['shipping_formatted'], '' ];
			if ( ! empty( $d['tax_formatted'] ) ) {
				$rows[] = [ __( 'Tax', 'shop-explorer' ), $d['tax_formatted'], '' ];
			}
			$rows[] = [ __( 'Total', 'shop-explorer' ), $d['total_formatted'], ' class="sxd-grand"' ];
			$right  = '<table class="sxd-totals">';
			foreach ( $rows as $r ) {
				$right .= '<tr' . $r[2] . '><th>' . esc_html( $r[0] ) . '</th><td>' . self::safe_price_html( $r[1] ) . '</td></tr>';
			}
			$right .= '</table>';
		}

		if ( ! $left && ! $right ) {
			return '';
		}
		return '<div class="sxd-summary"><div class="sxd-sum-l">' . $left . '</div><div class="sxd-sum-r">' . $right . '</div></div>';
	}

	/**
	 * Footer: thank-you message, signatures, store line.
	 */
	private static function block_footer( array $d, array $s, bool $is_slip ): string {
		$h = '<footer class="sxd-foot">';
		if ( $is_slip && $s['ps_show_footer_message'] ) {
			$msg = trim( (string) $s['ps_footer_message'] );
			if ( '' === $msg ) {
				$msg = $d['footer_text'] ?: __( 'Thank you for your order! If you have any questions, please contact our support.', 'shop-explorer' );
			}
			$h .= '<div class="sxd-thanks"><div class="sxd-thanks-t">' . esc_html__( 'Thank you', 'shop-explorer' ) . '</div><div class="sxd-thanks-m">' . nl2br( esc_html( $msg ) ) . '</div></div>';
		}
		if ( $s['print_show_signature'] ) {
			$h .= '<div class="sxd-sign">'
				. '<div><span></span>' . esc_html__( 'Picked by', 'shop-explorer' ) . '</div>'
				. '<div><span></span>' . esc_html__( 'Packed by', 'shop-explorer' ) . '</div>'
				. '<div><span></span>' . esc_html__( 'Checked by', 'shop-explorer' ) . '</div>'
				. '</div>';
		}
		$line = array_filter( [ $d['company_name'], $d['company_email'], $d['site_url'] ] );
		$h   .= '<div class="sxd-footline">' . esc_html( implode( '  ·  ', $line ) ) . '</div>';
		$h   .= '</footer>';
		return $h;
	}

	/**
	 * Wrap one or more sheets in the full HTML document shell.
	 *
	 * @param string     $title
	 * @param string     $content    Sheet markup.
	 * @param string     $paper_size Paper key.
	 * @param array|null $settings   Print settings (defaults to the saved option).
	 * @param string     $mode       'print' or 'embed'.
	 * @return string
	 */
	public static function wrap_html_document( string $title, string $content, string $paper_size = 'A4', ?array $settings = null, string $mode = 'print' ): string {
		if ( null === $settings ) {
			$saved    = get_option( 'shopex_print_settings', [] );
			$settings = is_array( $saved ) ? $saved : [];
		}
		$s = self::prepare_settings( array_merge( $settings, [ 'paper_size' => $paper_size ] ) );

		$paper  = self::PAPERS[ $s['paper_size'] ];
		$embed  = 'embed' === $mode;
		$accent = self::accent_color( $s );
		$tpl    = $s['print_template'];
		$classes = 'sxd sxd-t-' . $tpl . ' sxd-paper-' . strtolower( $s['paper_size'] ) . ( $embed ? ' sxd-embed' : ' sxd-print' );

		$toolbar = '';
		$script  = '';
		if ( ! $embed ) {
			$toolbar = '<div class="sxd-toolbar"><div class="sxd-toolbar-t">' . esc_html( $title ) . ' <span>' . esc_html( $s['paper_size'] ) . ' · ' . esc_html( self::templates()[ $tpl ]['name'] ) . '</span></div>'
				. '<button type="button" onclick="window.print()">' . esc_html__( 'Print now', 'shop-explorer' ) . '</button></div>';
			$script  = '<script>window.addEventListener("load",function(){setTimeout(function(){window.print();},350);});</script>';
		}

		return '<!DOCTYPE html>
<html lang="' . esc_attr( get_bloginfo( 'language' ) ?: 'en' ) . '">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>' . esc_html( $title ) . '</title>
<style>' . self::styles( $paper, $accent ) . '</style>
</head>
<body class="' . esc_attr( $classes ) . '">
' . $toolbar . '
<main class="sxd-pages">' . $content . '</main>
' . $script . '
</body>
</html>';
	}

	/**
	 * Document stylesheet (base + six templates).
	 *
	 * @param array  $paper  Paper definition.
	 * @param string $accent Accent hex.
	 * @return string
	 */
	private static function styles( array $paper, string $accent ): string {
		$w      = (int) $paper['w'];
		$h      = (int) $paper['h'];
		$small  = $w < 700;
		$pad    = $small ? 32 : 46;
		$css    = '
@page{size:' . $paper['css'] . ';margin:' . $paper['margin'] . '}
:root{--a:' . $accent . ';--ink:#0f172a;--txt:#1e293b;--mute:#64748b;--line:#e2e8f0;--soft:#f8fafc;--a-soft:color-mix(in srgb,var(--a) 8%,#fff);--a-line:color-mix(in srgb,var(--a) 28%,#fff);--sans:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;--serif:"Iowan Old Style","Palatino Linotype",Palatino,Georgia,"Times New Roman",serif;--mono:ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace}
*{box-sizing:border-box}
html,body{margin:0;padding:0}
body{font-family:var(--sans);color:var(--txt);font-size:12.5px;line-height:1.45;background:#e9edf2;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body.sxd-embed{background:#fff}
.sxd-pages{padding:24px 0 40px}
.sxd-embed .sxd-pages{padding:0}
.sxd-toolbar{position:sticky;top:0;z-index:5;display:flex;align-items:center;justify-content:space-between;gap:16px;max-width:' . $w . 'px;margin:16px auto 0;padding:10px 12px 10px 18px;background:#0f172a;color:#fff;border-radius:12px;box-shadow:0 8px 24px rgba(15,23,42,.18)}
.sxd-toolbar-t{font-weight:600;font-size:13px}.sxd-toolbar-t span{opacity:.6;font-weight:500;margin-left:6px}
.sxd-toolbar button{background:#fff;color:#0f172a;border:0;border-radius:8px;padding:8px 18px;font:600 13px var(--sans);cursor:pointer}
.sxd-sheet{position:relative;width:' . $w . 'px;min-height:' . $h . 'px;margin:0 auto 24px;padding:' . $pad . 'px;background:#fff;box-shadow:0 1px 3px rgba(15,23,42,.08),0 8px 28px rgba(15,23,42,.08);display:flex;flex-direction:column}
.sxd-embed .sxd-sheet{margin:0;box-shadow:none}
.sxd-fullsize{background:#e9edf2}.sxd-fullsize .sxd-pages{padding:24px 0}.sxd-fullsize .sxd-sheet{margin:0 auto;box-shadow:0 1px 3px rgba(15,23,42,.08),0 8px 28px rgba(15,23,42,.08)}
.sxd-sheet>*{flex-shrink:0}
svg.sxd-i{width:1em;height:1em;vertical-align:-.14em;flex-shrink:0;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
/* header */
.sxd-head{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;padding-bottom:16px;margin-bottom:18px;border-bottom:2px solid var(--ink)}
.sxd-brand{min-width:0;max-width:58%}
.sxd-logo{display:block;max-width:150px;max-height:54px;object-fit:contain;margin-bottom:8px}
.sxd-store{font-size:15px;font-weight:700;color:var(--ink)}
.sxd-store-addr{font-size:11px;color:var(--mute);margin-top:3px;line-height:1.55}
.sxd-store-addr .sxd-sep:before{content:"·";margin:0 6px;opacity:.7}
.sxd-docmeta{text-align:right;min-width:0}
.sxd-doctitle{font-size:20px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--ink);line-height:1.1}
.sxd-ordno{font-size:15px;font-weight:700;color:var(--ink);margin-top:4px}.sxd-ordno-l{font-weight:500;color:var(--mute)}
.sxd-meta{margin:6px 0 0;font-size:11.5px}.sxd-meta div{display:flex;justify-content:flex-end;gap:8px}.sxd-meta dt{color:var(--mute)}.sxd-meta dd{margin:0;font-weight:600;color:var(--txt)}
.sxd-barcode{margin-top:8px;display:inline-block;text-align:center}.sxd-barcode svg{display:block;height:42px;width:auto;max-width:100%;margin:0 auto}.sxd-barcode-txt{font:600 10px var(--mono);letter-spacing:.2em;margin-top:2px;color:var(--ink)}
.sxd-chips{display:none;flex-wrap:wrap;gap:6px;margin:-4px 0 16px}
.sxd-chip{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;padding:4px 10px;border-radius:999px;background:var(--soft);color:var(--txt);border:1px solid var(--line)}
/* parties */
.sxd-parties{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:18px}
.sxd-parties-3{grid-template-columns:1.1fr 1fr 1fr}
.sxd-party{padding:12px 14px;background:var(--soft);border:1px solid var(--line);border-radius:6px;min-width:0;break-inside:avoid}
.sxd-party h4{margin:0 0 6px;font-size:10px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--mute)}
.sxd-addr{font-size:12.5px;line-height:1.5;color:var(--txt)}.sxd-addr strong{color:var(--ink);font-size:13px}
.sxd-contact{margin-top:6px;font-size:11.5px;color:var(--mute);line-height:1.6}.sxd-contact .sxd-i{margin-right:5px}
.sxd-kv{margin:0;font-size:11.5px}.sxd-kv div{display:flex;justify-content:space-between;gap:8px;padding:2px 0}.sxd-kv dt{color:var(--mute)}.sxd-kv dd{margin:0;font-weight:600;text-align:right;color:var(--txt)}
/* items */
.sxd-items{width:100%;border-collapse:collapse;margin-bottom:16px}
.sxd-items thead{display:table-header-group}
.sxd-items tr{break-inside:avoid;page-break-inside:avoid}
.sxd-items th{font-size:10px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;text-align:left;padding:8px;background:var(--ink);color:#fff}
.sxd-items td{padding:9px 8px;border-bottom:1px solid var(--line);vertical-align:middle}
.sxd-c-chk{width:34px;text-align:center!important}.sxd-c-img{width:50px;text-align:center}.sxd-c-sku{width:1%;white-space:nowrap;font:12px var(--mono);color:#334155}
th.sxd-c-sku{font-family:var(--sans)}
.sxd-c-qty{width:62px;text-align:center!important}.sxd-c-num{width:84px;text-align:right!important;white-space:nowrap;color:var(--txt)}
.sxd-items thead th{color:#fff}
.sxd-chk-h .sxd-i{font-size:12px}
.sxd-box{display:inline-block;width:16px;height:16px;border:1.6px solid #475569;border-radius:3px;vertical-align:middle}
.sxd-c-img img,.sxd-noimg{width:38px;height:38px;object-fit:cover;border-radius:5px;border:1px solid var(--line);display:inline-flex;align-items:center;justify-content:center;vertical-align:middle;background:var(--soft);color:#94a3b8;font-size:16px}
.sxd-pname{font-weight:600;color:var(--ink)}
.sxd-attrs{font-size:11px;color:var(--mute);margin-top:2px}
.sxd-qty{font-size:16px;font-weight:800;color:var(--ink)}
.sxd-strong{font-weight:700;color:var(--ink)}
.sxd-empty{text-align:center;color:var(--mute);padding:24px!important}
/* summary */
.sxd-summary{display:grid;grid-template-columns:1fr 280px;gap:22px;align-items:start;margin-bottom:16px;break-inside:avoid}
.sxd-sum-l>div{display:flex;gap:10px;padding:10px 12px;border-radius:6px;margin-bottom:8px;font-size:12px}
.sxd-sum-l>div>.sxd-i{font-size:16px;margin-top:1px}
.sxd-label{font-size:10px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;margin-bottom:2px}
.sxd-track{background:var(--soft);border:1px solid var(--line);color:var(--txt)}.sxd-track .sxd-label{color:var(--mute)}
.sxd-track code{font:700 12.5px var(--mono);color:var(--ink);letter-spacing:.04em}
.sxd-note{background:#fffbeb;border:1px solid #fde68a;border-left:4px solid #f59e0b;color:#78350f}.sxd-note .sxd-label{color:#92400e}
.sxd-t-modern .sxd-note,.sxd-t-compact .sxd-note,.sxd-t-label .sxd-note{border-left:1px solid #fde68a}
.sxd-totals{width:100%;border-collapse:collapse;font-size:12.5px}
.sxd-totals th{text-align:left;font-weight:500;color:var(--mute);padding:4px 0}.sxd-totals td{text-align:right;font-weight:600;padding:4px 0}
.sxd-totals .sxd-grand th,.sxd-totals .sxd-grand td{border-top:2px solid var(--ink);padding-top:8px;font-size:15px;font-weight:800;color:var(--ink)}
/* footer */
.sxd-foot{margin-top:auto;padding-top:14px;break-inside:avoid}
.sxd-thanks{text-align:center;padding:12px 0 14px;border-top:1px solid var(--line)}
.sxd-thanks-t{font-weight:700;color:var(--ink);font-size:13px;margin-bottom:2px}
.sxd-thanks-m{font-size:12px;color:var(--mute);line-height:1.5}
.sxd-sign{display:grid;grid-template-columns:repeat(3,1fr);gap:22px;margin:12px 0 10px}
.sxd-sign div{font-size:10px;letter-spacing:.07em;text-transform:uppercase;color:var(--mute)}
.sxd-sign span{display:block;height:26px;border-bottom:1px solid #94a3b8;margin-bottom:4px}
.sxd-footline{text-align:center;font-size:10px;color:#94a3b8;padding-top:8px;border-top:1px solid var(--line)}
.sxd-doc-os .sxd-thanks{display:none}

/* ===== MODERN ===== */
.sxd-t-modern .sxd-sheet{border-top:6px solid var(--a)}
.sxd-t-modern .sxd-head{border-bottom:0;padding-bottom:0;align-items:center}
.sxd-t-modern .sxd-doctitle{font-size:12px;letter-spacing:.16em;color:var(--a);font-weight:700}
.sxd-t-modern .sxd-ordno{font-size:24px;font-weight:800;letter-spacing:-.01em}.sxd-t-modern .sxd-ordno-l{display:none}
.sxd-t-modern .sxd-meta div:nth-child(n+2){display:none}
.sxd-t-modern .sxd-chips{display:flex}
.sxd-t-modern .sxd-chip{background:var(--a-soft);border-color:var(--a-line);color:var(--ink)}
.sxd-t-modern .sxd-chip-status{background:var(--a);border-color:var(--a);color:#fff}
.sxd-t-modern .sxd-party{background:var(--soft);border:0;border-radius:14px;padding:14px 16px}
.sxd-t-modern .sxd-shipto{background:var(--a-soft);box-shadow:inset 3px 0 0 var(--a)}
.sxd-t-modern .sxd-party h4{color:var(--a)}
.sxd-t-modern .sxd-items{border-collapse:separate;border-spacing:0;border:1px solid var(--line);border-radius:14px;overflow:hidden}
.sxd-t-modern .sxd-items th{background:var(--soft);color:var(--mute);border-bottom:1px solid var(--line);padding:10px}
.sxd-t-modern .sxd-items td{padding:11px 10px}
.sxd-t-modern .sxd-items tbody tr:last-child td{border-bottom:0}
.sxd-t-modern .sxd-qty{display:inline-block;min-width:30px;padding:3px 8px;border-radius:999px;background:var(--a-soft);color:var(--ink);border:1px solid var(--a-line);font-size:14px}
.sxd-t-modern .sxd-box{border-radius:6px;border-color:var(--a)}
.sxd-t-modern .sxd-c-img img,.sxd-t-modern .sxd-noimg{border-radius:10px;border:0}
.sxd-t-modern .sxd-track,.sxd-t-modern .sxd-note{border-radius:12px}
.sxd-t-modern .sxd-track{background:var(--a-soft);border-color:var(--a-line)}
.sxd-t-modern .sxd-sum-r{background:var(--soft);border-radius:14px;padding:12px 16px}
.sxd-t-modern .sxd-totals .sxd-grand th,.sxd-t-modern .sxd-totals .sxd-grand td{border-top:1px solid var(--line);color:var(--a)}
.sxd-t-modern .sxd-thanks{border:0;background:var(--a-soft);border-radius:14px;padding:14px}
.sxd-t-modern .sxd-footline{border:0}

/* ===== BOLD (warehouse) ===== */
.sxd-t-bold{--line:#0f172a}
.sxd-t-bold .sxd-head{border-bottom:5px solid #000;align-items:stretch;padding-bottom:12px;margin-bottom:14px}
.sxd-t-bold .sxd-meta{margin-top:4px}.sxd-t-bold .sxd-meta div{line-height:1.35}
.sxd-t-bold .sxd-doctitle{display:inline-block;background:#000;color:#fff;font-size:13px;letter-spacing:.18em;padding:5px 10px}
.sxd-t-bold .sxd-ordno{font-size:40px;font-weight:900;line-height:1;margin-top:6px;letter-spacing:-.02em;color:#000}
.sxd-t-bold .sxd-ordno-l{font-size:14px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#000;vertical-align:middle}
.sxd-t-bold .sxd-meta{font-size:12px}.sxd-t-bold .sxd-meta dt{color:#000;font-weight:500}.sxd-t-bold .sxd-meta dd{font-weight:800}
.sxd-t-bold .sxd-store{font-size:18px;font-weight:900;text-transform:uppercase;letter-spacing:.02em}
.sxd-t-bold .sxd-chips{display:flex;margin:0 0 12px}
.sxd-t-bold .sxd-chip{border-radius:0;border:2px solid #000;background:#fff;color:#000;font-weight:800;text-transform:uppercase;letter-spacing:.05em}
.sxd-t-bold .sxd-chip-status{background:#000;color:#fff}
.sxd-t-bold .sxd-party{background:#fff;border:3px solid #000;border-radius:0;padding:10px 12px}
.sxd-t-bold .sxd-party h4{color:#000;font-size:11px;font-weight:900;border-bottom:2px solid #000;padding-bottom:4px}
.sxd-t-bold .sxd-shipto .sxd-addr{font-size:14px;font-weight:600}.sxd-t-bold .sxd-addr strong{font-size:16px;font-weight:900}
.sxd-t-bold .sxd-items th{background:#000;font-size:11px;padding:10px 8px}
.sxd-t-bold .sxd-items td{border-bottom:2px solid #000;padding:7px 8px;font-size:13.5px}
.sxd-t-bold .sxd-pname{font-weight:800;color:#000}.sxd-t-bold .sxd-attrs{color:#000;font-weight:600;font-size:12px}
.sxd-t-bold td.sxd-c-sku{font-weight:700;color:#000;font-size:13px}
.sxd-t-bold .sxd-c-qty{width:76px}.sxd-t-bold .sxd-c-img img,.sxd-t-bold .sxd-noimg{width:34px;height:34px}
.sxd-t-bold .sxd-qty{display:inline-block;min-width:42px;padding:4px 8px;background:#000;color:#fff;font-size:22px;font-weight:900;border-radius:4px}
.sxd-t-bold .sxd-multi .sxd-qty{box-shadow:0 0 0 3px #fff,0 0 0 5px #000}
.sxd-t-bold .sxd-box{width:24px;height:24px;border:3px solid #000;border-radius:0}
.sxd-t-bold .sxd-c-chk{width:44px}
.sxd-t-bold .sxd-barcode{margin-top:6px}.sxd-t-bold .sxd-barcode svg{height:40px}
.sxd-t-bold .sxd-track{background:#fff;border:3px solid #000;border-radius:0;color:#000}.sxd-t-bold .sxd-track .sxd-label{color:#000}
.sxd-t-bold .sxd-track code{font-size:15px}
.sxd-t-bold .sxd-note{background:#fff;border:3px solid #000;border-left:12px solid #000;border-radius:0;color:#000;font-size:13px;font-weight:600}.sxd-t-bold .sxd-note .sxd-label{color:#000;font-weight:900}
.sxd-t-bold .sxd-totals .sxd-grand th,.sxd-t-bold .sxd-totals .sxd-grand td{border-top:4px solid #000;font-size:17px;font-weight:900}
.sxd-t-bold .sxd-thanks{border-top:3px solid #000;padding:8px 0 10px}
.sxd-t-bold .sxd-sign div{color:#000;font-weight:800}.sxd-t-bold .sxd-sign span{border-bottom:2px solid #000;height:24px}
.sxd-t-bold .sxd-footline{border-top:2px solid #000;color:#000}
/* Tighter frame so a typical order fits one page. */
.sxd-t-bold .sxd-sheet{padding:' . ( $pad - 18 ) . 'px}.sxd-t-label .sxd-sheet{padding:' . ( $pad - 14 ) . 'px}
.sxd-t-bold .sxd-items td,.sxd-t-label .sxd-items td{padding-top:5px;padding-bottom:5px}
.sxd-t-bold .sxd-sign span,.sxd-t-label .sxd-sign span{height:14px}.sxd-t-bold .sxd-thanks,.sxd-t-label .sxd-thanks{padding:4px 0 6px}

/* ===== COMPACT ===== */
.sxd-t-compact body,.sxd-t-compact{font-size:11px;line-height:1.35}
.sxd-t-compact .sxd-sheet{padding:' . ( $pad - 14 ) . 'px}
.sxd-t-compact .sxd-head{padding-bottom:8px;margin-bottom:10px;border-bottom:1.5px solid var(--ink);align-items:center}
.sxd-t-compact .sxd-logo{max-height:34px;max-width:110px;margin-bottom:4px}
.sxd-t-compact .sxd-store{font-size:13px}.sxd-t-compact .sxd-store-addr{font-size:10px}
.sxd-t-compact .sxd-doctitle{font-size:14px}.sxd-t-compact .sxd-ordno{font-size:13px;margin-top:2px}
.sxd-t-compact .sxd-meta{display:flex;justify-content:flex-end;gap:12px;font-size:10.5px;margin-top:3px}
.sxd-t-compact .sxd-parties,.sxd-t-compact .sxd-parties-3{gap:8px;margin-bottom:10px}
.sxd-t-compact .sxd-party{padding:7px 9px;border-radius:4px;background:#fff}
.sxd-t-compact .sxd-party h4{font-size:9px;margin-bottom:3px}
.sxd-t-compact .sxd-addr{font-size:11px;line-height:1.38}.sxd-t-compact .sxd-addr strong{font-size:11.5px}
.sxd-t-compact .sxd-contact{font-size:10.5px;margin-top:3px;line-height:1.4}
.sxd-t-compact .sxd-kv{font-size:10.5px}.sxd-t-compact .sxd-kv div{padding:1px 0}
.sxd-t-compact .sxd-items th{background:#fff;color:var(--ink);border-bottom:1.5px solid var(--ink);border-top:1.5px solid var(--ink);padding:5px 6px;font-size:9px}
.sxd-t-compact .sxd-items td{padding:4px 6px;font-size:11px}
.sxd-t-compact .sxd-items tbody tr:nth-child(even) td{background:#f6f8fa}
.sxd-t-compact .sxd-c-img{width:32px}.sxd-t-compact .sxd-c-img img,.sxd-t-compact .sxd-noimg{width:24px;height:24px;font-size:11px;border-radius:3px}
.sxd-t-compact .sxd-c-chk{width:24px}.sxd-t-compact .sxd-box{width:12px;height:12px;border-width:1.3px}
.sxd-t-compact .sxd-c-sku{font-size:10.5px}
.sxd-t-compact .sxd-c-qty{width:46px}.sxd-t-compact .sxd-qty{font-size:13px}
.sxd-t-compact .sxd-attrs{font-size:10px;margin-top:0;display:inline;margin-left:6px}
.sxd-t-compact .sxd-pname{display:inline}
.sxd-t-compact .sxd-summary{grid-template-columns:1fr 220px;gap:14px;margin-bottom:8px}
.sxd-t-compact .sxd-sum-l>div{padding:6px 9px;margin-bottom:5px;font-size:11px}
.sxd-t-compact .sxd-totals{font-size:11px}.sxd-t-compact .sxd-totals th,.sxd-t-compact .sxd-totals td{padding:2px 0}
.sxd-t-compact .sxd-totals .sxd-grand th,.sxd-t-compact .sxd-totals .sxd-grand td{font-size:12.5px;padding-top:5px;border-top-width:1.5px}
.sxd-t-compact .sxd-foot{padding-top:8px}
.sxd-t-compact .sxd-thanks{padding:6px 0 8px}.sxd-t-compact .sxd-thanks-t{display:inline;font-size:11px;margin-right:6px}.sxd-t-compact .sxd-thanks-m{display:inline;font-size:10.5px}
.sxd-t-compact .sxd-sign{margin:6px 0}.sxd-t-compact .sxd-sign span{height:18px}
.sxd-t-compact .sxd-footline{padding-top:5px}

/* ===== ELEGANT ===== */
.sxd-t-elegant .sxd-sheet{padding-top:' . ( $pad + 6 ) . 'px}
.sxd-t-elegant .sxd-head{flex-direction:column;align-items:center;text-align:center;border-bottom:0;padding-bottom:0;margin-bottom:22px;gap:14px}
.sxd-t-elegant .sxd-brand{max-width:none;text-align:center}
.sxd-t-elegant .sxd-logo{margin:0 auto 10px;max-height:64px}
.sxd-t-elegant .sxd-store{font-family:var(--serif);font-size:22px;font-weight:600;letter-spacing:.01em}
.sxd-t-elegant .sxd-store-addr{font-size:10.5px;letter-spacing:.04em}
.sxd-t-elegant .sxd-docmeta{text-align:center;width:100%;padding:14px 0 12px;border-top:1px solid var(--a-line);border-bottom:1px solid var(--a-line);position:relative}
.sxd-t-elegant .sxd-doctitle{font-family:var(--serif);font-weight:400;font-size:13px;letter-spacing:.42em;color:var(--a)}
.sxd-t-elegant .sxd-ordno{font-family:var(--serif);font-size:20px;font-weight:500;margin-top:6px}.sxd-t-elegant .sxd-ordno-l{font-style:italic}
.sxd-t-elegant .sxd-meta{display:flex;justify-content:center;gap:22px;font-size:11px;margin-top:6px}.sxd-t-elegant .sxd-meta div{justify-content:center}
.sxd-t-elegant .sxd-parties{gap:28px}
.sxd-t-elegant .sxd-party{background:none;border:0;border-radius:0;padding:0 0 0 14px;border-left:1px solid var(--a-line)}
.sxd-t-elegant .sxd-party h4{font-family:var(--serif);font-size:12px;font-weight:400;font-style:italic;text-transform:none;letter-spacing:.02em;color:var(--a)}
.sxd-t-elegant .sxd-addr strong{font-family:var(--serif);font-size:14px;font-weight:600}
.sxd-t-elegant .sxd-items th{background:none;color:var(--a);font-weight:600;letter-spacing:.14em;font-size:9.5px;border-bottom:1px solid var(--a);padding:8px 8px 7px}
.sxd-t-elegant .sxd-items td{border-bottom:1px solid #eef0f3;padding:12px 8px}
.sxd-t-elegant .sxd-pname{font-family:var(--serif);font-size:13.5px;font-weight:600}
.sxd-t-elegant .sxd-attrs{font-style:italic}
.sxd-t-elegant .sxd-qty{font-family:var(--serif);font-size:17px;font-weight:600}
.sxd-t-elegant .sxd-box{border-radius:50%;border:1px solid var(--a)}
.sxd-t-elegant .sxd-c-img img,.sxd-t-elegant .sxd-noimg{border-radius:50%;border-color:var(--a-line)}
.sxd-t-elegant .sxd-track{background:none;border:1px solid var(--a-line);border-radius:2px}
.sxd-t-elegant .sxd-note{background:none;border:1px solid var(--a-line);border-left:1px solid var(--a-line);border-radius:2px;color:var(--txt);font-family:var(--serif);font-style:italic;font-size:13px}.sxd-t-elegant .sxd-note .sxd-label{color:var(--a);font-family:var(--sans);font-style:normal}
.sxd-t-elegant .sxd-totals .sxd-grand th,.sxd-t-elegant .sxd-totals .sxd-grand td{border-top:1px solid var(--a);font-family:var(--serif);font-weight:600;font-size:16px}
.sxd-t-elegant .sxd-thanks{border:1px solid var(--a-line);outline:1px solid var(--a-line);outline-offset:4px;margin:6px 6px 14px;padding:12px 24px}
.sxd-t-elegant .sxd-thanks-t{font-family:var(--serif);font-style:italic;font-weight:400;font-size:24px;color:var(--a);margin-bottom:4px}
.sxd-t-elegant .sxd-thanks-m{font-family:var(--serif);font-size:13px;color:var(--txt)}
.sxd-t-elegant .sxd-sign span{border-bottom-color:var(--a-line)}
.sxd-t-elegant .sxd-footline{border-top:0;letter-spacing:.12em;text-transform:uppercase;font-size:9px}

/* ===== LABEL ===== */
.sxd-hero{display:none}
.sxd-t-label .sxd-hero{display:block}
.sxd-t-label .sxd-shipto{background:#fff;border:3px solid #000;border-bottom:0;border-radius:12px 12px 0 0;padding:14px 20px 12px}
.sxd-t-label .sxd-shipto h4{font-size:12px;font-weight:900;color:#fff;background:#000;display:inline-block;padding:4px 12px;border-radius:4px;letter-spacing:.16em;margin-bottom:6px}
.sxd-t-label .sxd-shipto .sxd-addr{font-size:16px;line-height:1.38;color:#000;font-weight:500}
.sxd-t-label .sxd-shipto .sxd-addr strong+br{display:none}
.sxd-t-label .sxd-shipto .sxd-addr strong{font-size:26px;font-weight:900;display:block;margin-bottom:2px;letter-spacing:-.01em}
.sxd-t-label .sxd-shipto .sxd-contact{font-size:12.5px;color:#000;margin-top:6px;line-height:1.5}
.sxd-t-label .sxd-head{display:flex;align-items:stretch;gap:0;border:3px solid #000;border-radius:0 0 12px 12px;padding:0;margin-bottom:14px}
.sxd-t-label .sxd-brand{flex:1;max-width:none;padding:12px 18px}
.sxd-t-label .sxd-brand:before{content:"FROM";display:block;font-size:9px;font-weight:800;letter-spacing:.16em;color:#000;margin-bottom:4px}
.sxd-t-label .sxd-logo{max-height:30px;max-width:110px;margin-bottom:4px}
.sxd-t-label .sxd-store{font-size:13px}.sxd-t-label .sxd-store-addr{font-size:10.5px;color:#334155}
.sxd-t-label .sxd-docmeta{padding:10px 18px;border-left:3px solid #000;text-align:center;display:flex;flex-direction:column;align-items:center;justify-content:center}
.sxd-t-label .sxd-doctitle{font-size:9px;letter-spacing:.16em;font-weight:800}
.sxd-t-label .sxd-ordno{font-size:20px;font-weight:900;color:#000;margin-top:2px}.sxd-t-label .sxd-ordno-l{display:none}
.sxd-t-label .sxd-meta{display:none}
.sxd-t-label .sxd-barcode{margin-top:6px}.sxd-t-label .sxd-barcode{margin-top:4px}.sxd-t-label .sxd-barcode svg{height:40px}
.sxd-t-label .sxd-parties{margin-bottom:14px}.sxd-t-label .sxd-party{padding:9px 12px}
.sxd-t-label .sxd-items td{padding:7px 8px}.sxd-t-label .sxd-c-img img,.sxd-t-label .sxd-noimg{width:32px;height:32px}
.sxd-t-label .sxd-thanks{padding:8px 0 10px}
.sxd-t-label .sxd-billto,.sxd-t-label .sxd-fulfil{background:#fff;border:1.5px dashed #94a3b8;border-radius:8px}
.sxd-t-label .sxd-items th{background:#fff;color:#000;border-bottom:2px solid #000;font-weight:800}
.sxd-t-label .sxd-items td{border-bottom:1px dashed #cbd5e1}
.sxd-t-label .sxd-qty{display:inline-block;min-width:34px;padding:2px 6px;border:2px solid #000;border-radius:6px;color:#000}
.sxd-t-label .sxd-box{border:2px solid #000}
.sxd-t-label .sxd-track{background:#fff;border:2px solid #000;color:#000}.sxd-t-label .sxd-track .sxd-label{color:#000}
.sxd-t-label .sxd-footline{border-top:1px dashed #cbd5e1}

/* ===== small paper ===== */
.sxd-paper-a5 .sxd-parties-3{grid-template-columns:1fr 1fr}.sxd-paper-a5 .sxd-fulfil{grid-column:1 / -1}
.sxd-paper-a5 .sxd-summary{grid-template-columns:1fr}
.sxd-paper-a5 .sxd-t-bold .sxd-ordno,.sxd-t-bold.sxd-paper-a5 .sxd-ordno{font-size:32px}

/* ===== print ===== */
@media print{
  body,body.sxd-embed{background:#fff}
  .sxd-toolbar{display:none!important}
  .sxd-pages{padding:0}
  .sxd-sheet,.sxd-embed .sxd-sheet{width:auto;min-height:0;margin:0;padding:0;box-shadow:none;display:block;break-after:page;page-break-after:always}
  .sxd-t-modern .sxd-sheet{padding-top:14px}
  .sxd-sheet:last-child{break-after:auto;page-break-after:auto}
  .sxd-foot{margin-top:18px}
}';
		return preg_replace( '/\s*\n\s*/', '', $css );
	}

	/**
	 * Minimal inline SVG icon set (stroke icons, inherit currentColor).
	 */
	private static function icon( string $name ): string {
		$paths = [
			'truck' => '<path d="M3 6h11v9H3z"/><path d="M14 9h4l3 3v3h-7"/><circle cx="7" cy="17" r="1.6"/><circle cx="17" cy="17" r="1.6"/>',
			'card'  => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/>',
			'box'   => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
			'phone' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
			'mail'  => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
			'check' => '<path d="M5 12l5 5L20 7"/>',
			'note'  => '<path d="M5 4h14v12l-4 4H5z"/><path d="M15 20v-4h4"/><path d="M9 9h6M9 13h4"/>',
		];
		return '<svg class="sxd-i" viewBox="0 0 24 24" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	/**
	 * Code-39 safe text from an order number.
	 */
	private static function barcode_text( string $value ): string {
		$v = strtoupper( $value );
		$v = preg_replace( '/[^0-9A-Z\-\. ]/', '', $v );
		return '' === $v ? '0' : substr( $v, 0, 24 );
	}

	/**
	 * Generate a Code-39 barcode as inline SVG.
	 *
	 * @param string $value Order number.
	 * @return string
	 */
	public static function barcode_svg( string $value ): string {
		static $map = [
			'0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn', '4' => 'nnnwwnnnw',
			'5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw', '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn',
			'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw', 'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn',
			'F' => 'nnwnwwnnn', 'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn',
			'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww', 'O' => 'wnnnwnnwn',
			'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn', 'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn',
			'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw', 'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn',
			'Z' => 'nwwnwnnnn', '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '*' => 'nwnnwnwnn',
		];
		$text  = '*' . self::barcode_text( $value ) . '*';
		$x     = 10; // quiet zone.
		$rects = '';
		$len   = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$pattern = $map[ $text[ $i ] ];
			for ( $j = 0; $j < 9; $j++ ) {
				$wd = 'w' === $pattern[ $j ] ? 3 : 1;
				if ( 0 === $j % 2 ) {
					$rects .= '<rect x="' . $x . '" y="0" width="' . $wd . '" height="40"/>';
				}
				$x += $wd;
			}
			$x += 1; // inter-character gap.
		}
		$x += 9;
		return '<svg xmlns="http://www.w3.org/2000/svg" width="' . (int) round( $x * 1.5 ) . '" height="48" viewBox="0 0 ' . $x . ' 40" preserveAspectRatio="none" shape-rendering="crispEdges" fill="#000" role="img" aria-label="' . esc_attr( $text ) . '">' . $rects . '</svg>';
	}

	/**
	 * Split multi-line text into clean lines.
	 */
	private static function lines( string $text ): array {
		$normalized = preg_replace( '#(?:&lt;|<)\s*br\s*/?\s*(?:&gt;|>)#i', "\n", $text );
		return array_values( array_filter( array_map( 'trim', explode( "\n", wp_strip_all_tags( (string) $normalized ) ) ) ) );
	}

	/**
	 * Format a money amount for mock data.
	 */
	private static function money( float $amount ): string {
		return function_exists( 'wc_price' ) ? wc_price( $amount ) : '$' . number_format( $amount, 2 );
	}

	/**
	 * Normalize order data into unified structure.
	 * Reuses store settings from Invoice settings (no duplicate inputs).
	 *
	 * @param \WC_Order|mixed $order
	 * @param array           $settings
	 * @return array
	 */
	public static function normalize_data( $order, array $settings ): array {
		$inv = get_option( 'shop_explorer_invoice_settings', [] );
		$inv = is_array( $inv ) ? $inv : [];

		$company_name  = ! empty( $inv['company_name'] ) ? $inv['company_name'] : get_bloginfo( 'name' );
		$address_parts = [];
		foreach ( [ 'company_address', 'company_city_region' ] as $k ) {
			if ( ! empty( $inv[ $k ] ) ) {
				$address_parts[] = trim( $inv[ $k ] );
			}
		}
		if ( ! empty( $inv['company_phone'] ) ) {
			$address_parts[] = 'Tel: ' . trim( $inv['company_phone'] );
		}

		$base = [
			'company_name'    => $company_name,
			'company_address' => implode( "\n", $address_parts ),
			'company_email'   => ! empty( $inv['company_email'] ) ? $inv['company_email'] : get_bloginfo( 'admin_email' ),
			'logo_url'        => ! empty( $inv['company_logo'] ) ? $inv['company_logo'] : '',
			'footer_text'     => ! empty( $inv['footer_text'] ) ? $inv['footer_text'] : '',
			'site_url'        => preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) ),
		];

		if ( ! ( $order instanceof \WC_Order ) ) {
			return array_merge( $base, self::mock_data() );
		}

		$shipment = class_exists( SHOPEX_Shipment::class ) ? SHOPEX_Shipment::primary( $order ) : [];
		$currency = [ 'currency' => $order->get_currency() ];
		$items    = [];
		$total_qty = 0;

		foreach ( $order->get_items() as $item ) {
			/** @var \WC_Order_Item_Product $item */
			$product    = is_callable( [ $item, 'get_product' ] ) ? $item->get_product() : null;
			$qty        = (int) $item->get_quantity();
			$total_qty += $qty;

			$img_url = '';
			if ( $product ) {
				$img_id = $product->get_image_id();
				if ( ! $img_id && $product->get_parent_id() ) {
					$parent = wc_get_product( $product->get_parent_id() );
					$img_id = $parent ? $parent->get_image_id() : 0;
				}
				if ( $img_id ) {
					$img_url = wp_get_attachment_image_url( $img_id, 'thumbnail' ) ?: '';
				}
			}

			$attr_parts = [];
			foreach ( $item->get_formatted_meta_data() as $meta ) {
				$attr_parts[] = wp_strip_all_tags( $meta->display_key ) . ': ' . trim( wp_strip_all_tags( $meta->display_value ) );
			}

			$items[] = [
				'name'            => $item->get_name(),
				'sku'             => $product ? $product->get_sku() : '',
				'attributes'      => implode( ', ', $attr_parts ),
				'qty'             => $qty,
				'image'           => $img_url,
				'price_formatted' => wc_price( $order->get_item_subtotal( $item, false, true ), $currency ),
				'total_formatted' => wc_price( $order->get_line_subtotal( $item, false, true ), $currency ),
			];
		}

		$discount = (float) $order->get_total_discount();
		$tax      = (float) $order->get_total_tax();

		return array_merge( $base, [
			'order_number'       => $order->get_order_number(),
			'order_date'         => $order->get_date_created() ? $order->get_date_created()->date_i18n( get_option( 'date_format' ) ) : '',
			'order_status'       => wc_get_order_status_name( $order->get_status() ),
			'shipping_name'      => $order->get_formatted_shipping_full_name(),
			'shipping_address'   => $order->has_shipping_address() ? $order->get_formatted_shipping_address() : '',
			'shipping_phone'     => is_callable( [ $order, 'get_shipping_phone' ] ) ? $order->get_shipping_phone() : '',
			'billing_name'       => $order->get_formatted_billing_full_name(),
			'billing_address'    => $order->get_formatted_billing_address(),
			'billing_phone'      => $order->get_billing_phone(),
			'billing_email'      => $order->get_billing_email(),
			'shipping_method'    => $order->get_shipping_method(),
			'payment_method'     => $order->get_payment_method_title(),
			'customer_note'      => $order->get_customer_note(),
			'carrier_name'       => ! empty( $shipment ) ? SHOPEX_Shipment::carrier_label( $shipment ) : '',
			'tracking_number'    => $shipment['tracking_number'] ?? '',
			'total_qty'          => $total_qty,
			'subtotal_formatted' => wc_price( $order->get_subtotal(), $currency ),
			'discount_formatted' => $discount > 0 ? wc_price( $discount, $currency ) : '',
			'shipping_formatted' => wc_price( (float) $order->get_shipping_total(), $currency ),
			'tax_formatted'      => $tax > 0 ? wc_price( $tax, $currency ) : '',
			'total_formatted'    => wc_price( $order->get_total(), $currency ),
			'items'              => $items,
		] );
	}

	/**
	 * Realistic sample order for previews.
	 */
	private static function mock_data(): array {
		$items = [
			[ 'Merino Wool Crewneck Sweater', 'KN-MER-CRW-NV-M', 'Color: Navy, Size: M', 2, 64.00 ],
			[ 'Organic Cotton Oxford Shirt', 'SH-OXF-WHT-L', 'Color: White, Size: L', 1, 48.00 ],
			[ 'Leather Card Holder', 'AC-LCH-TAN', 'Color: Tan', 1, 29.00 ],
			[ 'Everyday Canvas Tote Bag', 'BG-TOTE-NAT', 'Material: Heavy Canvas', 3, 18.00 ],
		];
		$rows = [];
		$sub  = 0.0;
		$qty  = 0;
		foreach ( $items as $it ) {
			$line  = $it[3] * $it[4];
			$sub  += $line;
			$qty  += $it[3];
			$rows[] = [
				'name'            => $it[0],
				'sku'             => $it[1],
				'attributes'      => $it[2],
				'qty'             => $it[3],
				'image'           => '',
				'price_formatted' => self::money( $it[4] ),
				'total_formatted' => self::money( $line ),
			];
		}
		$ship = 9.95;
		$disc = 20.00;
		$tax  = round( ( $sub - $disc ) * 0.08, 2 );
		return [
			'order_number'       => '10482',
			'order_date'         => date_i18n( get_option( 'date_format' ) ?: 'F j, Y' ),
			'order_status'       => __( 'Processing', 'shop-explorer' ),
			'shipping_name'      => 'Emily Carter',
			'shipping_address'   => "Emily Carter\nNorthwind Studio\n2150 Mission Street, Floor 3\nSan Francisco, CA 94110\nUnited States",
			'shipping_phone'     => '+1 (415) 555-0142',
			'billing_name'       => 'Daniel Carter',
			'billing_address'    => "Daniel Carter\n88 Elm Grove Road\nPortland, OR 97205\nUnited States",
			'billing_phone'      => '+1 (503) 555-0199',
			'billing_email'      => 'daniel.carter@example.com',
			'shipping_method'    => 'Express Shipping',
			'payment_method'     => 'Credit Card (Visa)',
			'customer_note'      => 'This is a birthday gift, please leave out the receipt. If nobody answers, leave the parcel with reception on the 3rd floor.',
			'carrier_name'       => 'UPS',
			'tracking_number'    => '1Z999AA10123456784',
			'total_qty'          => $qty,
			'subtotal_formatted' => self::money( $sub ),
			'discount_formatted' => self::money( $disc ),
			'shipping_formatted' => self::money( $ship ),
			'tax_formatted'      => self::money( $tax ),
			'total_formatted'    => self::money( $sub - $disc + $ship + $tax ),
			'items'              => $rows,
		];
	}

	/**
	 * Format address safely into clean HTML with <br> line breaks (first line bold).
	 *
	 * @param string $address
	 * @param string $recipient_name
	 * @return string
	 */
	public static function format_address_html( string $address, string $recipient_name = '' ): string {
		$recipient_name = trim( $recipient_name );
		$lines          = self::lines( $address );

		if ( empty( $lines ) ) {
			return $recipient_name ? '<strong>' . esc_html( $recipient_name ) . '</strong>' : '';
		}
		if ( '' !== $recipient_name && 0 !== strcasecmp( $lines[0], $recipient_name ) ) {
			array_unshift( $lines, $recipient_name );
		}
		$first = array_shift( $lines );
		$html  = '<strong>' . esc_html( $first ) . '</strong>';
		if ( ! empty( $lines ) ) {
			$html .= '<br>' . implode( '<br>', array_map( 'esc_html', $lines ) );
		}
		return $html;
	}

	/**
	 * Format company address safely into clean HTML with <br> line breaks.
	 *
	 * @param string $address
	 * @return string
	 */
	public static function format_company_address_html( string $address ): string {
		return implode( '<br>', array_map( 'esc_html', self::lines( $address ) ) );
	}

	/**
	 * Safe price HTML output for WooCommerce formatted prices.
	 *
	 * @param string $price_html
	 * @return string
	 */
	public static function safe_price_html( string $price_html ): string {
		if ( '' === $price_html ) {
			return '';
		}
		return wp_kses( $price_html, [
			'span'  => [ 'class' => [], 'translate' => [] ],
			'bdi'   => [],
			'del'   => [],
			'ins'   => [],
			'small' => [],
		] );
	}
}
