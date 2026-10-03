<?php
/**
 * Shop Explorer Document Renderer (Order Sheet & Packing Slip).
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Printing;

use WC_Order;
use SHOPEX\Shipping\SHOPEX_Shipment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_DocumentRenderer {

	/**
	 * Render single document content (Order Sheet or Packing Slip).
	 *
	 * @param string $doc_type 'order_sheet' or 'packing_slip'
	 * @param WC_Order|array $order WC_Order object or normalized array for preview
	 * @param array $settings Print settings
	 * @param bool $wrap_document Whether to wrap with complete HTML document shell
	 * @return string
	 */
	public static function render( string $doc_type, $order, array $settings = [], bool $wrap_document = true ): string {
		$d = self::normalize_data( $order, $settings );
		$body = '';

		if ( 'packing_slip' === $doc_type ) {
			$body = self::render_packing_slip( $d, $settings );
		} else {
			$body = self::render_order_sheet( $d, $settings );
		}

		if ( ! $wrap_document ) {
			return $body;
		}

		$paper_size = $settings['paper_size'] ?? 'A4';
		$title = 'packing_slip' === $doc_type ? __( 'Packing Slip', 'shop-explorer' ) : __( 'Order Sheet', 'shop-explorer' );

		return self::wrap_html_document( $title . ' #' . $d['order_number'], $body, $paper_size );
	}

	/**
	 * Render Order Sheet (internal picking document).
	 *
	 * @param array $d
	 * @param array $s
	 * @return string
	 */
	private static function render_order_sheet( array $d, array $s ): string {
		$sheet_logo_html = '';
		if ( ! empty( $d['logo_url'] ) ) {
			$sheet_logo_html = '<img src="' . esc_attr( $d['logo_url'] ) . '" style="max-width: 140px; max-height: 50px; display: block; margin-bottom: 6px;">';
		}

		// Header table
		$header = '
		<table style="width: 100%; border-collapse: collapse; margin-bottom: 22px; padding-bottom: 16px; border-bottom: 2px solid #0f172a;">
			<tr>
				<td style="vertical-align: middle; width: 60%;">
					' . $sheet_logo_html . '
					<div style="font-size: 22px; font-weight: 800; color: #0f172a; text-transform: uppercase; letter-spacing: 0.5px;">
						' . esc_html__( 'ORDER PICKING SHEET', 'shop-explorer' ) . '
					</div>
					<div style="font-size: 13px; color: #475569; margin-top: 4px;">
						<strong>' . esc_html( $d['company_name'] ) . '</strong>
						' . ( ! empty( $d['company_address'] ) ? ' · <span>' . esc_html( str_replace( "\n", ", ", $d['company_address'] ) ) . '</span>' : '' ) . '
					</div>
				</td>
				<td style="vertical-align: middle; width: 40%; text-align: right; font-size: 13px; color: #334155; line-height: 1.6;">
					<strong style="font-size: 15px; color: #0f172a;">#' . esc_html( $d['order_number'] ) . '</strong><br>
					<span>' . esc_html__( 'Date:', 'shop-explorer' ) . ' ' . esc_html( $d['order_date'] ) . '</span><br>
					<span>' . esc_html__( 'Status:', 'shop-explorer' ) . ' <strong>' . esc_html( $d['order_status'] ) . '</strong></span>
				</td>
			</tr>
		</table>';

		// Customer and fulfillment meta (Two 50% equal columns)
		$addresses = '
		<table style="width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 22px;">
			<tr>
				<td style="width: 50%; vertical-align: top; padding: 0 15px 0 0;">
					<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px;">
						<div style="font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px;">
							' . esc_html__( 'Customer & Shipping Address', 'shop-explorer' ) . '
						</div>
						<div style="font-size: 13px; line-height: 1.5; color: #1e293b;">
							' . ( $d['shipping_address']
								? self::format_address_html( $d['shipping_address'], $d['shipping_name'] ?: $d['billing_name'] )
								: self::format_address_html( $d['billing_address'], $d['billing_name'] )
							) . '
							' . ( $d['billing_phone'] ? '<br>' . esc_html__( 'Phone:', 'shop-explorer' ) . ' ' . esc_html( $d['billing_phone'] ) : '' ) . '
							' . ( $d['billing_email'] ? '<br>' . esc_html__( 'Email:', 'shop-explorer' ) . ' ' . esc_html( $d['billing_email'] ) : '' ) . '
						</div>
					</div>
				</td>
				<td style="width: 50%; vertical-align: top; padding: 0 0 0 15px;">
					<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px;">
						<div style="font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px;">
							' . esc_html__( 'Fulfillment Details', 'shop-explorer' ) . '
						</div>
						<div style="font-size: 13px; line-height: 1.6; color: #1e293b;">
							' . ( ! empty( $s['os_show_shipping_method'] ) ? '<strong>' . esc_html__( 'Shipping Method:', 'shop-explorer' ) . '</strong> ' . esc_html( $d['shipping_method'] ?: __( 'Standard', 'shop-explorer' ) ) . '<br>' : '' ) .
							( ! empty( $s['os_show_payment_method'] ) ? '<strong>' . esc_html__( 'Payment Method:', 'shop-explorer' ) . '</strong> ' . esc_html( $d['payment_method'] ) . '<br>' : '' ) .
							( ! empty( $s['os_show_tracking'] ) && ! empty( $d['tracking_number'] ) ? '<strong>' . esc_html__( 'Tracking:', 'shop-explorer' ) . '</strong> ' . esc_html( $d['carrier_name'] ) . ' &mdash; <span style="font-family:monospace;">' . esc_html( $d['tracking_number'] ) . '</span><br>' : '' ) . '
							<strong>' . esc_html__( 'Total Quantity:', 'shop-explorer' ) . '</strong> ' . esc_html( $d['total_qty'] ) . ' ' . esc_html__( 'item(s)', 'shop-explorer' ) . '
						</div>
					</div>
				</td>
			</tr>
		</table>';

		// Items Table
		$show_img = ! empty( $s['os_show_image'] );
		$show_sku = ! empty( $s['os_show_sku'] );
		$show_attrs = ! empty( $s['os_show_attributes'] );
		$show_prices = ! empty( $s['os_show_prices'] );

		$items_table = '
		<table style="width: 100%; border-collapse: collapse; margin-bottom: 22px;">
			<thead>
				<tr style="background: #0f172a; color: #ffffff; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">
					<th style="padding: 10px 8px; width: 40px; text-align: center;">' . esc_html__( 'Pick', 'shop-explorer' ) . '</th>
					' . ( $show_img ? '<th style="padding: 10px 8px; width: 50px; text-align: center;">' . esc_html__( 'Image', 'shop-explorer' ) . '</th>' : '' ) . '
					<th style="padding: 10px 10px; text-align: left;">' . esc_html__( 'Item / Description', 'shop-explorer' ) . '</th>
					' . ( $show_sku ? '<th style="padding: 10px 8px; width: 120px; text-align: left;">' . esc_html__( 'SKU', 'shop-explorer' ) . '</th>' : '' ) . '
					<th style="padding: 10px 8px; width: 60px; text-align: center;">' . esc_html__( 'Qty', 'shop-explorer' ) . '</th>
					' . ( $show_prices ? '<th style="padding: 10px 10px; width: 80px; text-align: right;">' . esc_html__( 'Total', 'shop-explorer' ) . '</th>' : '' ) . '
				</tr>
			</thead>
			<tbody>';

		foreach ( $d['items'] as $item ) {
			$img_html = '';
			if ( $show_img ) {
				if ( ! empty( $item['image'] ) ) {
					$img_html = '<img src="' . esc_attr( $item['image'] ) . '" style="width: 38px; height: 38px; object-fit: cover; border-radius: 4px; border: 1px solid #cbd5e1; display: inline-block;">';
				}
			}

			$items_table .= '
				<tr style="border-bottom: 1px solid #e2e8f0; font-size: 13px;">
					<td style="padding: 10px 8px; text-align: center; vertical-align: middle;">
						<span style="display: inline-block; width: 16px; height: 16px; border: 1.5px solid #64748b; border-radius: 3px;"></span>
					</td>
					' . ( $show_img ? '<td style="padding: 10px 8px; text-align: center; vertical-align: middle;">' . $img_html . '</td>' : '' ) . '
					<td style="padding: 10px 10px; vertical-align: middle;">
						<strong>' . esc_html( $item['name'] ) . '</strong>
						' . ( $show_attrs && ! empty( $item['attributes'] ) ? '<div style="font-size: 11px; color: #64748b; margin-top: 2px;">' . esc_html( $item['attributes'] ) . '</div>' : '' ) . '
					</td>
					' . ( $show_sku ? '<td style="padding: 10px 8px; vertical-align: middle; font-family: monospace; font-size: 12px; color: #334155;">' . esc_html( $item['sku'] ?: '-' ) . '</td>' : '' ) . '
					<td style="padding: 10px 8px; text-align: center; vertical-align: middle; font-size: 15px; font-weight: 700; color: #0f172a;">
						' . esc_html( $item['qty'] ) . '
					</td>
					' . ( $show_prices ? '<td style="padding: 10px 10px; text-align: right; vertical-align: middle; font-weight: 600;">' . self::safe_price_html( $item['total_formatted'] ) . '</td>' : '' ) . '
				</tr>';
		}

		$items_table .= '
			</tbody>
		</table>';

		// Customer note
		$note = '';
		if ( ! empty( $s['os_show_customer_note'] ) && ! empty( $d['customer_note'] ) ) {
			$note = '
			<div style="background: #fffbeb; border: 1px solid #fde68a; border-left: 4px solid #f59e0b; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px;">
				<strong style="color: #92400e; font-size: 12px; text-transform: uppercase;">' . esc_html__( 'Customer Note:', 'shop-explorer' ) . '</strong>
				<div style="color: #78350f; font-size: 13px; margin-top: 4px; line-height: 1.5;">' . nl2br( esc_html( $d['customer_note'] ) ) . '</div>
			</div>';
		}

		return '<div class="shopex-document-sheet shopex-order-sheet">' . $header . $addresses . $items_table . $note . '</div>';
	}

	/**
	 * Render Packing Slip (customer-facing shipment enclosure).
	 *
	 * @param array $d
	 * @param array $s
	 * @return string
	 */
	private static function render_packing_slip( array $d, array $s ): string {
		$logo_html = '';
		if ( ! empty( $d['logo_url'] ) ) {
			$logo_html = '<img src="' . esc_attr( $d['logo_url'] ) . '" style="max-width: 150px; max-height: 60px; display: block; margin-bottom: 8px;">';
		}

		// Header Table
		$header = '
		<table style="width: 100%; border-collapse: collapse; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid #cbd5e1;">
			<tr>
				<td style="vertical-align: top; width: 55%;">
					' . $logo_html . '
					<div style="font-size: 14px; font-weight: 700; color: #0f172a;">' . esc_html( $d['company_name'] ) . '</div>
					' . ( ! empty( $d['company_address'] ) ? '<div style="font-size: 12px; color: #64748b; line-height: 1.5; margin-top: 2px;">' . self::format_company_address_html( $d['company_address'] ) . '</div>' : '' ) . '
					' . ( ! empty( $d['company_email'] ) ? '<div style="font-size: 12px; color: #64748b;">' . esc_html( $d['company_email'] ) . '</div>' : '' ) . '
				</td>
				<td style="vertical-align: top; width: 45%; text-align: right;">
					<div style="font-size: 26px; font-weight: 700; color: #0f172a; letter-spacing: 1px; margin-bottom: 6px;">
						' . esc_html__( 'PACKING SLIP', 'shop-explorer' ) . '
					</div>
					<div style="font-size: 13px; color: #475569; line-height: 1.7;">
						<strong>' . esc_html__( 'Order #:', 'shop-explorer' ) . '</strong> ' . esc_html( $d['order_number'] ) . '<br>
						<strong>' . esc_html__( 'Date:', 'shop-explorer' ) . '</strong> ' . esc_html( $d['order_date'] ) . '<br>' .
						( ! empty( $s['ps_show_shipping_method'] ) && ! empty( $d['shipping_method'] ) ? '<strong>' . esc_html__( 'Shipping Method:', 'shop-explorer' ) . '</strong> ' . esc_html( $d['shipping_method'] ) . '<br>' : '' ) .
						( ! empty( $s['ps_show_tracking'] ) && ! empty( $d['tracking_number'] ) ? '<strong>' . esc_html__( 'Tracking #:', 'shop-explorer' ) . '</strong> ' . esc_html( $d['tracking_number'] ) . '<br>' : '' ) . '
					</div>
				</td>
			</tr>
		</table>';

		// Address Block: Ship To and Bill To in two equal 50% columns, strictly aligned
		$addresses = '
		<table style="width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 24px;">
			<tr>
				<td style="width: 50%; vertical-align: top; padding: 0 15px 0 0;">
					<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px; min-height: 110px;">
						<div style="font-size: 11px; font-weight: 700; color: #0284c7; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px;">
							' . esc_html__( 'Ship To:', 'shop-explorer' ) . '
						</div>
						<div style="font-size: 13px; line-height: 1.5; color: #1e293b;">
							' . ( $d['shipping_address']
								? self::format_address_html( $d['shipping_address'], $d['shipping_name'] ?: $d['billing_name'] )
								: self::format_address_html( $d['billing_address'], $d['billing_name'] )
							) . '
						</div>
					</div>
				</td>
				<td style="width: 50%; vertical-align: top; padding: 0 0 0 15px;">
					<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px; min-height: 110px;">
						<div style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px;">
							' . esc_html__( 'Bill To:', 'shop-explorer' ) . '
						</div>
						<div style="font-size: 13px; line-height: 1.5; color: #1e293b;">
							' . self::format_address_html( $d['billing_address'], $d['billing_name'] ) . '
						</div>
					</div>
				</td>
			</tr>
		</table>';

		// Items Table
		$show_img = ! empty( $s['ps_show_image'] );
		$show_sku = ! empty( $s['ps_show_sku'] );
		$show_attrs = ! empty( $s['ps_show_attributes'] );
		$show_prices = ! empty( $s['ps_show_prices'] ); // Hidden by default

		$items_table = '
		<table style="width: 100%; border-collapse: collapse; margin-bottom: 24px;">
			<thead>
				<tr style="background: #f1f5f9; color: #334155; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; border-top: 1px solid #cbd5e1; border-bottom: 2px solid #cbd5e1;">
					' . ( $show_img ? '<th style="padding: 10px 8px; width: 45px; text-align: center;">' . esc_html__( 'Image', 'shop-explorer' ) . '</th>' : '' ) . '
					<th style="padding: 10px 10px; text-align: left;">' . esc_html__( 'Product Description', 'shop-explorer' ) . '</th>
					' . ( $show_sku ? '<th style="padding: 10px 8px; width: 130px; text-align: left;">' . esc_html__( 'SKU', 'shop-explorer' ) . '</th>' : '' ) . '
					<th style="padding: 10px 8px; width: 60px; text-align: center;">' . esc_html__( 'Qty', 'shop-explorer' ) . '</th>
					' . ( $show_prices ? '<th style="padding: 10px 10px; width: 80px; text-align: right;">' . esc_html__( 'Price', 'shop-explorer' ) . '</th><th style="padding: 10px 10px; width: 80px; text-align: right;">' . esc_html__( 'Total', 'shop-explorer' ) . '</th>' : '' ) . '
				</tr>
			</thead>
			<tbody>';

		foreach ( $d['items'] as $item ) {
			$img_html = '';
			if ( $show_img && ! empty( $item['image'] ) ) {
				$img_html = '<img src="' . esc_attr( $item['image'] ) . '" style="width: 36px; height: 36px; object-fit: cover; border-radius: 4px; border: 1px solid #e2e8f0; display: inline-block;">';
			}

			$items_table .= '
				<tr style="border-bottom: 1px solid #e2e8f0; font-size: 13px;">
					' . ( $show_img ? '<td style="padding: 10px 8px; text-align: center; vertical-align: middle;">' . $img_html . '</td>' : '' ) . '
					<td style="padding: 10px 10px; vertical-align: middle;">
						<strong style="color: #0f172a;">' . esc_html( $item['name'] ) . '</strong>
						' . ( $show_attrs && ! empty( $item['attributes'] ) ? '<div style="font-size: 11px; color: #64748b; margin-top: 2px;">' . esc_html( $item['attributes'] ) . '</div>' : '' ) . '
					</td>
					' . ( $show_sku ? '<td style="padding: 10px 8px; vertical-align: middle; font-family: monospace; font-size: 12px; color: #475569;">' . esc_html( $item['sku'] ?: '-' ) . '</td>' : '' ) . '
					<td style="padding: 10px 8px; text-align: center; vertical-align: middle; font-size: 14px; font-weight: 600; color: #0f172a;">
						' . esc_html( $item['qty'] ) . '
					</td>
					' . ( $show_prices ? '<td style="padding: 10px 10px; text-align: right; vertical-align: middle;">' . self::safe_price_html( $item['price_formatted'] ) . '</td><td style="padding: 10px 10px; text-align: right; vertical-align: middle; font-weight: 600;">' . self::safe_price_html( $item['total_formatted'] ) . '</td>' : '' ) . '
				</tr>';
		}

		$items_table .= '
			</tbody>
		</table>';

		// Totals row if prices are enabled
		$totals_html = '';
		if ( $show_prices ) {
			$totals_html = '
			<table style="width: 100%; border-collapse: collapse; margin-bottom: 24px;">
				<tr>
					<td style="width: 60%;"></td>
					<td style="width: 40%; vertical-align: top;">
						<table style="width: 100%; border-collapse: collapse; font-size: 13px;">
							<tr>
								<td style="padding: 4px 8px; color: #64748b;">' . esc_html__( 'Subtotal:', 'shop-explorer' ) . '</td>
								<td style="padding: 4px 8px; text-align: right; font-weight: 600;">' . self::safe_price_html( $d['subtotal_formatted'] ) . '</td>
							</tr>
							<tr>
								<td style="padding: 4px 8px; color: #64748b;">' . esc_html__( 'Shipping:', 'shop-explorer' ) . '</td>
								<td style="padding: 4px 8px; text-align: right;">' . self::safe_price_html( $d['shipping_formatted'] ) . '</td>
							</tr>
							<tr style="border-top: 2px solid #0f172a; font-size: 15px; font-weight: 700;">
								<td style="padding: 8px 8px; color: #0f172a;">' . esc_html__( 'Total:', 'shop-explorer' ) . '</td>
								<td style="padding: 8px 8px; text-align: right; color: #0f172a;">' . self::safe_price_html( $d['total_formatted'] ) . '</td>
							</tr>
						</table>
					</td>
				</tr>
			</table>';
		}

		// Optional Customer Note
		$note = '';
		if ( ! empty( $s['ps_show_customer_note'] ) && ! empty( $d['customer_note'] ) ) {
			$note = '
			<div style="background: #f8fafc; border: 1px solid #e2e8f0; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; font-size: 13px;">
				<strong style="color: #475569; text-transform: uppercase; font-size: 11px;">' . esc_html__( 'Note from customer:', 'shop-explorer' ) . '</strong>
				<div style="color: #334155; margin-top: 4px;">' . nl2br( esc_html( $d['customer_note'] ) ) . '</div>
			</div>';
		}

		// Footer message
		$footer = '';
		if ( ! empty( $s['ps_show_footer_message'] ) ) {
			$footer_text = ! empty( $d['footer_text'] ) ? $d['footer_text'] : __( 'Thank you for your order! If you have any questions, please contact our support.', 'shop-explorer' );
			$footer = '
			<div style="text-align: center; border-top: 1px solid #e2e8f0; padding-top: 16px; margin-top: 24px; font-size: 12px; color: #64748b; line-height: 1.5;">
				' . nl2br( esc_html( $footer_text ) ) . '
			</div>';
		}

		return '<div class="shopex-document-sheet shopex-packing-slip">' . $header . $addresses . $items_table . $totals_html . $note . $footer . '</div>';
	}

	/**
	 * Wrap with full HTML document shell with print styles.
	 *
	 * @param string $title
	 * @param string $content
	 * @param string $paper_size 'A4' or 'Letter'
	 * @return string
	 */
	public static function wrap_html_document( string $title, string $content, string $paper_size = 'A4' ): string {
		$size = 'Letter' === $paper_size ? 'letter' : 'A4';

		return '<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>' . esc_html( $title ) . '</title>
	<style>
		@page {
			size: ' . esc_attr( $size ) . ';
			margin: 14mm 12mm;
		}
		* {
			box-sizing: border-box;
		}
		body {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
			color: #1e293b;
			background: #f1f5f9;
			margin: 0;
			padding: 20px;
			font-size: 13px;
			line-height: 1.45;
			-webkit-print-color-adjust: exact;
			print-color-adjust: exact;
		}
		.shopex-print-bar {
			background: #0f172a;
			color: #ffffff;
			padding: 12px 24px;
			position: sticky;
			top: 0;
			z-index: 1000;
			border-radius: 8px;
			max-width: 820px;
			margin: 0 auto 20px auto;
			display: flex;
			justify-content: space-between;
			align-items: center;
			box-shadow: 0 4px 12px rgba(0,0,0,0.15);
		}
		.shopex-print-bar button {
			background: #0284c7;
			color: #ffffff;
			border: none;
			padding: 8px 18px;
			border-radius: 6px;
			font-weight: 600;
			font-size: 13px;
			cursor: pointer;
		}
		.shopex-print-bar button:hover {
			background: #0369a1;
		}
		.shopex-document-sheet {
			max-width: 820px;
			margin: 0 auto 25px auto;
			background: #ffffff;
			padding: 40px 45px;
			border-radius: 8px;
			box-shadow: 0 2px 8px rgba(0,0,0,0.06);
			page-break-after: always;
		}
		.shopex-document-sheet:last-child {
			page-break-after: auto;
			margin-bottom: 0;
		}
		@media print {
			body {
				background: #ffffff;
				padding: 0;
			}
			.shopex-print-bar {
				display: none !important;
			}
			.shopex-document-sheet {
				max-width: 100%;
				margin: 0;
				padding: 0;
				border-radius: 0;
				box-shadow: none;
			}
		}
	</style>
</head>
<body>
	<div class="shopex-print-bar">
		<span style="font-weight:600;">' . esc_html( $title ) . ' &mdash; ' . esc_html( $paper_size ) . '</span>
		<button type="button" onclick="window.print();">' . esc_html__( 'Print Now', 'shop-explorer' ) . '</button>
	</div>
	' . $content . '
	<script>
		window.addEventListener("load", function() {
			setTimeout(function() {
				window.print();
			}, 300);
		});
	</script>
</body>
</html>';
	}

	/**
	 * Normalize order data into unified structure.
	 * Reuses store settings from Invoice settings (no duplicate inputs).
	 *
	 * @param WC_Order|array $order
	 * @param array $settings
	 * @return array
	 */
	public static function normalize_data( $order, array $settings ): array {
		$inv_settings = get_option( 'shop_explorer_invoice_settings', [] );

		$company_name = ! empty( $inv_settings['company_name'] ) ? $inv_settings['company_name'] : get_bloginfo( 'name' );

		$address_parts = [];
		if ( ! empty( $inv_settings['company_address'] ) ) {
			$address_parts[] = trim( $inv_settings['company_address'] );
		}
		if ( ! empty( $inv_settings['company_city_region'] ) ) {
			$address_parts[] = trim( $inv_settings['company_city_region'] );
		}
		if ( ! empty( $inv_settings['company_phone'] ) ) {
			$address_parts[] = 'Tel: ' . trim( $inv_settings['company_phone'] );
		}

		$company_address = implode( "\n", $address_parts );
		$company_email = ! empty( $inv_settings['company_email'] ) ? $inv_settings['company_email'] : get_bloginfo( 'admin_email' );
		$logo_url = ! empty( $inv_settings['company_logo'] ) ? $inv_settings['company_logo'] : '';
		$footer_text = ! empty( $inv_settings['footer_text'] ) ? $inv_settings['footer_text'] : '';

		if ( ! ( $order instanceof WC_Order ) ) {
			// Sample mock data for preview
			return [
				'order_number'        => '1001',
				'order_date'          => current_time( 'Y-m-d' ),
				'order_status'        => 'Processing',
				'company_name'        => $company_name,
				'company_address'     => $company_address ?: "123 Commerce St\nSuite 400\nCity, State 12345",
				'company_email'       => $company_email,
				'logo_url'            => $logo_url,
				'shipping_name'       => 'Jane Doe',
				'shipping_address'    => "456 Delivery Lane\nApt 2B\nSan Francisco, CA 94102",
				'billing_name'        => 'Jane Doe',
				'billing_address'     => "456 Delivery Lane\nApt 2B\nSan Francisco, CA 94102",
				'billing_phone'       => '+1 (555) 987-6543',
				'billing_email'       => 'jane.doe@example.com',
				'shipping_method'     => 'Express Courier Shipping',
				'payment_method'      => 'Credit Card',
				'customer_note'       => 'Please leave the parcel by the front porch if no one answers.',
				'carrier_name'        => 'DHL Express',
				'tracking_number'     => 'JD0123456789',
				'total_qty'           => 3,
				'subtotal_formatted'  => '$120.00',
				'shipping_formatted'  => '$15.00',
				'total_formatted'     => '$135.00',
				'footer_text'         => $footer_text,
				'items'               => [
					[
						'name'            => 'Premium Wireless Headphones',
						'sku'             => 'TECH-WHP-01',
						'attributes'      => 'Color: Matte Black',
						'qty'             => 1,
						'image'           => '',
						'price_formatted' => '$80.00',
						'total_formatted' => '$80.00',
					],
					[
						'name'            => 'Universal USB-C Charging Cable',
						'sku'             => 'CAB-USBC-2M',
						'attributes'      => 'Length: 2 Meter',
						'qty'             => 2,
						'image'           => '',
						'price_formatted' => '$20.00',
						'total_formatted' => '$40.00',
					],
				],
			];
		}

		$order_id = $order->get_id();
		$shipment = SHOPEX_Shipment::primary( $order );

		$items = [];
		$total_qty = 0;

		foreach ( $order->get_items() as $item ) {
			/** @var \WC_Order_Item_Product $item */
			$product = $item->get_product();
			$qty = (int) $item->get_quantity();
			$total_qty += $qty;

			$sku = $product ? $product->get_sku() : '';
			$img_url = '';
			if ( $product ) {
				$img_id = $product->get_image_id();
				if ( $img_id ) {
					$img_url = wp_get_attachment_image_url( $img_id, 'thumbnail' ) ?: '';
				}
			}

			// Formatted variation attributes
			$attr_parts = [];
			foreach ( $item->get_formatted_meta_data() as $meta ) {
				$attr_parts[] = $meta->display_key . ': ' . wp_strip_all_tags( $meta->display_value );
			}

			$items[] = [
				'name'            => $item->get_name(),
				'sku'             => $sku,
				'attributes'      => implode( ', ', $attr_parts ),
				'qty'             => $qty,
				'image'           => $img_url,
				'price_formatted' => wc_price( $order->get_item_total( $item, false, true ), [ 'currency' => $order->get_currency() ] ),
				'total_formatted' => wc_price( $order->get_item_total( $item, false, true ) * $qty, [ 'currency' => $order->get_currency() ] ),
			];
		}

		return [
			'order_number'        => $order->get_order_number(),
			'order_date'          => $order->get_date_created() ? $order->get_date_created()->date_i18n( get_option( 'date_format' ) ) : '',
			'order_status'        => wc_get_order_status_name( $order->get_status() ),
			'company_name'        => $company_name,
			'company_address'     => $company_address,
			'company_email'       => $company_email,
			'logo_url'            => $logo_url,
			'shipping_name'       => $order->get_formatted_shipping_full_name(),
			'shipping_address'    => $order->get_formatted_shipping_address(),
			'billing_name'        => $order->get_formatted_billing_full_name(),
			'billing_address'     => $order->get_formatted_billing_address(),
			'billing_phone'       => $order->get_billing_phone(),
			'billing_email'       => $order->get_billing_email(),
			'shipping_method'     => $order->get_shipping_method(),
			'payment_method'      => $order->get_payment_method_title(),
			'customer_note'       => $order->get_customer_note(),
			'carrier_name'        => SHOPEX_Shipment::carrier_label( $shipment ),
			'tracking_number'     => $shipment['tracking_number'] ?? '',
			'total_qty'           => $total_qty,
			'subtotal_formatted'  => wc_price( $order->get_subtotal(), [ 'currency' => $order->get_currency() ] ),
			'shipping_formatted'  => wc_price( $order->get_shipping_total(), [ 'currency' => $order->get_currency() ] ),
			'total_formatted'     => wc_price( $order->get_total(), [ 'currency' => $order->get_currency() ] ),
			'footer_text'         => $footer_text,
			'items'               => $items,
		];
	}

	/**
	 * Format address safely into clean HTML with <br> line breaks.
	 * Handles both raw newlines and WooCommerce <br/> strings without escaping tags.
	 *
	 * @param string $address
	 * @param string $recipient_name
	 * @return string
	 */
	public static function format_address_html( string $address, string $recipient_name = '' ): string {
		$recipient_name = trim( $recipient_name );

		if ( empty( $address ) ) {
			return $recipient_name ? '<strong>' . esc_html( $recipient_name ) . '</strong>' : '';
		}

		// Replace any variations of <br>, <br/>, <br /> (raw or escaped) with newlines
		$normalized = preg_replace( '#(?:&lt;|<)\s*br\s*/?\s*(?:&gt;|>)#i', "\n", $address );
		$clean = wp_strip_all_tags( $normalized );
		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $clean ) ) ) );

		if ( empty( $lines ) ) {
			return $recipient_name ? '<strong>' . esc_html( $recipient_name ) . '</strong>' : '';
		}

		// If recipient name is provided and not already the first line, prepend it
		if ( ! empty( $recipient_name ) && strcasecmp( $lines[0], $recipient_name ) !== 0 ) {
			array_unshift( $lines, $recipient_name );
		}

		// First line is recipient name: bold it
		$first_line = array_shift( $lines );
		$html = '<strong>' . esc_html( $first_line ) . '</strong>';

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
		if ( empty( $address ) ) {
			return '';
		}

		$normalized = preg_replace( '#(?:&lt;|<)\s*br\s*/?\s*(?:&gt;|>)#i', "\n", $address );
		$clean = wp_strip_all_tags( $normalized );
		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $clean ) ) ) );

		if ( empty( $lines ) ) {
			return '';
		}

		return implode( '<br>', array_map( 'esc_html', $lines ) );
	}

	/**
	 * Safe price HTML output for WooCommerce formatted prices.
	 * Allows standard WooCommerce price tags like span, bdi without escaping them.
	 *
	 * @param string $price_html
	 * @return string
	 */
	public static function safe_price_html( string $price_html ): string {
		if ( empty( $price_html ) ) {
			return '';
		}

		return wp_kses( $price_html, [
			'span'  => [
				'class'     => [],
				'translate' => [],
			],
			'bdi'   => [],
			'del'   => [],
			'ins'   => [],
			'small' => [],
		] );
	}
}
