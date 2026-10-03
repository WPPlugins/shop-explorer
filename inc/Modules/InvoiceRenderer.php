<?php
/**
 * Invoice Renderer Module
 *
 * Unified HTML invoice renderer for all 6 templates:
 * minimal, modern, classic, corporate, premium, elegant.
 *
 * @package SHOPEXPLORER\Modules
 * @since 1.5.0
 */

namespace SHOPEXPLORER\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_InvoiceRenderer {

	/**
	 * Render invoice HTML for a given template and dataset
	 *
	 * @param string $template Template slug
	 * @param array  $data Invoice data
	 * @param bool   $is_print_view Whether this is rendering for browser print view
	 * @return string Complete HTML document
	 */
	public static function render( string $template, array $data, bool $is_print_view = false ): string {
		$template = str_replace( '-pro', '', strtolower( trim( $template ) ) );
		$valid_templates = [ 'minimal', 'modern', 'classic', 'corporate', 'premium', 'elegant' ];
		if ( ! in_array( $template, $valid_templates, true ) ) {
			$template = 'minimal';
		}

		$normalized = self::normalize_data( $data, $is_print_view );

		switch ( $template ) {
			case 'modern':
				return self::render_modern( $normalized, $is_print_view );
			case 'classic':
				return self::render_classic( $normalized, $is_print_view );
			case 'corporate':
				return self::render_corporate( $normalized, $is_print_view );
			case 'premium':
				return self::render_premium( $normalized, $is_print_view );
			case 'elegant':
				return self::render_elegant( $normalized, $is_print_view );
			case 'minimal':
			default:
				return self::render_minimal( $normalized, $is_print_view );
		}
	}

	/**
	 * Normalize data from WooCommerce order or mock preview data
	 *
	 * @param array $data Raw data
	 * @param bool  $is_print_view Whether rendering for browser print view
	 * @return array Normalized data
	 */
	public static function normalize_data( array $data, bool $is_print_view = false ): array {
		$order = $data['order'] ?? null;

		// Company Logo resolution
		$company_logo = $data['company_logo'] ?? '';
		$logo_src = ! empty( $company_logo ) ? $company_logo : '';

		$currency = '$';
		if ( $order instanceof \WC_Order ) {
			$currency = $order->get_currency();
		}

		// Items extraction
		$items = [];
		if ( $order instanceof \WC_Order ) {
			foreach ( $order->get_items() as $item_id => $item ) {
				$product = $item->get_product();
				$img_src = '';
				if ( $product && $product->get_image_id() ) {
					$img_id = $product->get_image_id();
					$thumb_url = wp_get_attachment_image_url( $img_id, 'thumbnail' );
					if ( $thumb_url ) {
						$img_src = $thumb_url;
					}
				}

				// Attributes / variations
				$attributes_html = '';
				$meta_data = $item->get_formatted_meta_data();
				if ( ! empty( $meta_data ) ) {
					$meta_lines = [];
					foreach ( $meta_data as $meta ) {
						$meta_lines[] = esc_html( $meta->display_key ) . ': ' . wp_strip_all_tags( $meta->display_value );
					}
					$attributes_html = implode( '<br>', $meta_lines );
				}

				$qty = (int) $item->get_quantity();
				if ( $qty <= 0 ) {
					$qty = 1;
				}

				$unit_price = $item->get_subtotal() / $qty;
				$line_tax   = (float) $item->get_total_tax();
				$line_discount = (float) ( $item->get_subtotal() - $item->get_total() );
				if ( $line_discount < 0 ) {
					$line_discount = 0;
				}

				$items[] = [
					'name'            => $item->get_name(),
					'sku'             => $product ? ( $product->get_sku() ?: '-' ) : '-',
					'image'           => $img_src,
					'attributes'      => $attributes_html,
					'quantity'        => $qty,
					'price_formatted' => wp_strip_all_tags( wc_price( $unit_price, [ 'currency' => $currency ] ) ),
					'tax_formatted'   => $line_tax > 0 ? wp_strip_all_tags( wc_price( $line_tax, [ 'currency' => $currency ] ) ) : '-',
					'discount_formatted' => $line_discount > 0 ? '-' . wp_strip_all_tags( wc_price( $line_discount, [ 'currency' => $currency ] ) ) : '-',
					'total_formatted' => wp_strip_all_tags( wc_price( $item->get_total(), [ 'currency' => $currency ] ) ),
				];
			}
		} elseif ( ! empty( $data['items'] ) && is_array( $data['items'] ) ) {
			// Mock data from settings preview
			foreach ( $data['items'] as $item ) {
				$img = $item['image'] ?? '';
				if ( empty( $img ) || strpos( $img, 'via.placeholder.com' ) !== false ) {
					// SVG placeholder that never breaks
					$img = 'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 40 40"><rect width="40" height="40" fill="%23e2e8f0"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" font-family="sans-serif" font-size="10" fill="%2364748b">40x40</text></svg>';
				}
				$items[] = [
					'name'            => $item['name'] ?? 'Product',
					'sku'             => $item['sku'] ?? '-',
					'image'           => $img,
					'attributes'      => $item['attributes'] ?? '',
					'quantity'        => $item['quantity'] ?? 1,
					'price_formatted' => is_numeric( $item['price'] ?? null ) ? '$' . number_format( (float) $item['price'], 2 ) : ( $item['price'] ?? '$0.00' ),
					'tax_formatted'   => ! empty( $item['tax'] ) ? '$' . number_format( (float) $item['tax'], 2 ) : '-',
					'discount_formatted' => ! empty( $item['discount'] ) ? '-$' . number_format( (float) $item['discount'], 2 ) : '-',
					'total_formatted' => is_numeric( $item['total'] ?? null ) ? '$' . number_format( (float) $item['total'], 2 ) : ( $item['total'] ?? '$0.00' ),
				];
			}
		}

		// Bill To address
		$customer_name    = 'Valued Customer';
		$billing_address  = '';
		$customer_phone   = '';
		$customer_email   = '';
		$customer_note    = '';

		if ( $order instanceof \WC_Order ) {
			$customer_name   = $order->get_formatted_billing_full_name() ?: ( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			$billing_address = wp_strip_all_tags( $order->get_formatted_billing_address() );
			$customer_phone  = $order->get_billing_phone();
			$customer_email  = $order->get_billing_email();
			$customer_note   = $order->get_customer_note();
		} elseif ( ! empty( $data['customer'] ) ) {
			$customer_name   = $data['customer']['name'] ?? 'John Doe';
			$billing_address = ( $data['customer']['address'] ?? '123 Customer Street' ) . "\n" . ( $data['customer']['city'] ?? 'City, State 12345' );
			$customer_phone  = $data['customer']['phone'] ?? '+1 (555) 123-4567';
			$customer_email  = $data['customer']['email'] ?? 'customer@example.com';
			$customer_note   = $data['customer_note'] ?? ( $data['customer']['note'] ?? '' );
		}

		// Totals calculation
		$subtotal_fmt = '$0.00';
		$shipping_fmt = '';
		$discount_fmt = '';
		$tax_fmt      = '';
		$total_fmt    = '$0.00';
		$payment_method = 'Online Payment';

		if ( $order instanceof \WC_Order ) {
			$subtotal_fmt = wp_strip_all_tags( wc_price( $order->get_subtotal(), [ 'currency' => $currency ] ) );
			if ( (float) $order->get_shipping_total() > 0 ) {
				$shipping_fmt = wp_strip_all_tags( wc_price( $order->get_shipping_total(), [ 'currency' => $currency ] ) );
			}
			if ( (float) $order->get_total_discount() > 0 ) {
				$discount_fmt = '-' . wp_strip_all_tags( wc_price( $order->get_total_discount(), [ 'currency' => $currency ] ) );
			}
			if ( (float) $order->get_total_tax() > 0 ) {
				$tax_fmt = wp_strip_all_tags( wc_price( $order->get_total_tax(), [ 'currency' => $currency ] ) );
			}
			$total_fmt = wp_strip_all_tags( wc_price( $order->get_total(), [ 'currency' => $currency ] ) );
			$payment_method = $order->get_payment_method_title() ?: 'Direct Payment';
		} else {
			$subtotal_fmt = isset( $data['subtotal'] ) ? '$' . number_format( (float) $data['subtotal'], 2 ) : '$189.94';
			if ( ! empty( $data['shipping'] ) ) {
				$shipping_fmt = '$' . number_format( (float) $data['shipping'], 2 );
			}
			if ( ! empty( $data['discount'] ) ) {
				$discount_fmt = '-$' . number_format( (float) $data['discount'], 2 );
			}
			if ( ! empty( $data['tax'] ) ) {
				$tax_fmt = '$' . number_format( (float) $data['tax'], 2 );
			}
			$total_fmt = isset( $data['total'] ) ? '$' . number_format( (float) $data['total'], 2 ) : '$204.14';
			$payment_method = $data['payment_method'] ?? 'Credit Card';
		}

		return [
			'invoice_number'      => $data['invoice_number'] ?? 'INV-2026-00123',
			'invoice_date'        => $data['invoice_date'] ?? gmdate( 'Y-m-d' ),
			'order_id'            => $data['order_id'] ?? ( $order ? $order->get_order_number() : '12345' ),
			'logo_src'            => $logo_src,
			'company_name'        => $data['company_name'] ?? get_bloginfo( 'name' ),
			'company_tagline'     => $data['company_tagline'] ?? '',
			'company_address'     => $data['company_address'] ?? '',
			'company_city_region' => $data['company_city_region'] ?? '',
			'company_phone'       => $data['company_phone'] ?? '',
			'company_email'       => $data['company_email'] ?? get_bloginfo( 'admin_email' ),
			'company_website'     => $data['company_website'] ?? home_url(),
			'company_tax_id'      => $data['company_tax_id'] ?? '',
			'customer_name'       => $customer_name,
			'billing_address'     => $billing_address,
			'customer_phone'      => $customer_phone,
			'customer_email'      => $customer_email,
			'customer_note'       => $customer_note,
			'items'               => $items,
			'subtotal_formatted'  => $subtotal_fmt,
			'shipping_formatted'  => $shipping_fmt,
			'discount_formatted'  => $discount_fmt,
			'tax_formatted'       => $tax_fmt,
			'total_formatted'     => $total_fmt,
			'payment_method'      => $payment_method,
			'color_primary'       => ! empty( $data['color_primary'] ) ? $data['color_primary'] : '#0E9594',
			'color_text'          => ! empty( $data['color_text'] ) ? $data['color_text'] : '#333333',
			'color_accent'        => ! empty( $data['color_accent'] ) ? $data['color_accent'] : '#F59E0B',
			'show_company_logo'   => ! empty( $data['show_company_logo'] ),
			'show_order_number'   => ! empty( $data['show_order_number'] ),
			'show_shipping_row'   => ! empty( $data['show_shipping_row'] ),
			'show_discount_row'   => ! empty( $data['show_discount_row'] ),
			'show_tax_breakdown'  => ! empty( $data['show_tax_breakdown'] ),
			'show_payment_method' => ! empty( $data['show_payment_method'] ),
			'show_customer_notes' => ! empty( $data['show_customer_notes'] ),
			'column_sku'          => ! empty( $data['column_sku'] ),
			'column_image'        => ! empty( $data['column_image'] ),
			'column_attributes'   => ! empty( $data['column_attributes'] ),
			'column_tax'          => ! empty( $data['column_tax'] ),
			'column_discount'     => ! empty( $data['column_discount'] ),
			'footer_text'         => $data['footer_text'] ?? '',
			'legal_text'          => $data['legal_text'] ?? '',
		];
	}

	/**
	 * Convert upload URL to local filesystem path
	 */
	public static function resolve_local_image_path( string $url ): string {
		$upload_dir = wp_upload_dir();
		$base_url   = $upload_dir['baseurl'];
		$base_dir   = $upload_dir['basedir'];

		if ( strpos( $url, $base_url ) === 0 ) {
			return str_replace( $base_url, $base_dir, $url );
		}

		// Check WP content URL
		$content_url = content_url();
		$content_dir = WP_CONTENT_DIR;
		if ( strpos( $url, $content_url ) === 0 ) {
			return str_replace( $content_url, $content_dir, $url );
		}

		return '';
	}

	/**
	 * Render Address Table - 50/50 equal columns, vertical-align top, identical heading & baseline
	 */
	private static function render_addresses_table( array $d, string $heading_style, string $box_style = '' ): string {
		$from_html = '<strong>' . esc_html( $d['company_name'] ) . '</strong><br>';
		if ( ! empty( $d['company_tagline'] ) ) {
			$from_html .= '<em>' . esc_html( $d['company_tagline'] ) . '</em><br>';
		}
		if ( ! empty( $d['company_address'] ) ) {
			$from_html .= nl2br( esc_html( $d['company_address'] ) ) . '<br>';
		}
		if ( ! empty( $d['company_city_region'] ) ) {
			$from_html .= esc_html( $d['company_city_region'] ) . '<br>';
		}
		if ( ! empty( $d['company_phone'] ) ) {
			$from_html .= 'Phone: ' . esc_html( $d['company_phone'] ) . '<br>';
		}
		if ( ! empty( $d['company_email'] ) ) {
			$from_html .= 'Email: ' . esc_html( $d['company_email'] ) . '<br>';
		}
		if ( ! empty( $d['company_website'] ) ) {
			$from_html .= 'Web: ' . esc_html( $d['company_website'] ) . '<br>';
		}
		if ( ! empty( $d['company_tax_id'] ) ) {
			$from_html .= 'Tax ID: ' . esc_html( $d['company_tax_id'] ) . '<br>';
		}

		$bill_html = '<strong>' . esc_html( $d['customer_name'] ) . '</strong><br>';
		if ( ! empty( $d['billing_address'] ) ) {
			$bill_html .= nl2br( esc_html( $d['billing_address'] ) ) . '<br>';
		}
		if ( ! empty( $d['customer_phone'] ) ) {
			$bill_html .= 'Phone: ' . esc_html( $d['customer_phone'] ) . '<br>';
		}
		if ( ! empty( $d['customer_email'] ) ) {
			$bill_html .= 'Email: ' . esc_html( $d['customer_email'] ) . '<br>';
		}

		$cell_left_inner  = '<h4 style="' . $heading_style . '">From:</h4><p style="margin: 0; font-size: 13px; line-height: 1.7;">' . $from_html . '</p>';
		$cell_right_inner = '<h4 style="' . $heading_style . '">Bill To:</h4><p style="margin: 0; font-size: 13px; line-height: 1.7;">' . $bill_html . '</p>';

		if ( $box_style ) {
			$cell_left_inner  = '<div style="' . $box_style . '">' . $cell_left_inner . '</div>';
			$cell_right_inner = '<div style="' . $box_style . '">' . $cell_right_inner . '</div>';
		}

		return '
		<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; table-layout: fixed;">
			<tr>
				<td style="width: 50%; vertical-align: top; padding: 0 15px 0 0;">' . $cell_left_inner . '</td>
				<td style="width: 50%; vertical-align: top; padding: 0 0 0 15px;">' . $cell_right_inner . '</td>
			</tr>
		</table>';
	}

	/**
	 * Render Product Items Table - strictly table-based with all column toggles
	 */
	private static function render_items_table( array $d, string $th_style, string $td_style, string $table_style = '' ): string {
		$headers = '';
		if ( $d['column_image'] ) {
			$headers .= '<th style="' . $th_style . ' width: 45px; text-align: center;">Image</th>';
		}
		$headers .= '<th style="' . $th_style . ' text-align: left;">Item</th>';
		if ( $d['column_sku'] ) {
			$headers .= '<th style="' . $th_style . ' width: 75px; text-align: left;">SKU</th>';
		}
		if ( $d['column_attributes'] ) {
			$headers .= '<th style="' . $th_style . ' width: 110px; text-align: left;">Attributes</th>';
		}
		$headers .= '<th style="' . $th_style . ' width: 45px; text-align: center;">Qty</th>';
		$headers .= '<th style="' . $th_style . ' width: 75px; text-align: right;">Price</th>';
		if ( $d['column_tax'] ) {
			$headers .= '<th style="' . $th_style . ' width: 65px; text-align: right;">Tax</th>';
		}
		if ( $d['column_discount'] ) {
			$headers .= '<th style="' . $th_style . ' width: 70px; text-align: right;">Discount</th>';
		}
		$headers .= '<th style="' . $th_style . ' width: 85px; text-align: right;">Total</th>';

		$rows = '';
		foreach ( $d['items'] as $item ) {
			$rows .= '<tr>';
			if ( $d['column_image'] ) {
				$img_html = '';
				if ( ! empty( $item['image'] ) ) {
					$img_html = '<img src="' . esc_attr( $item['image'] ) . '" style="width: 36px; height: 36px; object-fit: cover; border-radius: 3px; display: block; margin: 0 auto;">';
				}
				$rows .= '<td style="' . $td_style . ' text-align: center; vertical-align: middle;">' . $img_html . '</td>';
			}
			$rows .= '<td style="' . $td_style . ' vertical-align: middle;"><strong>' . esc_html( $item['name'] ) . '</strong></td>';
			if ( $d['column_sku'] ) {
				$rows .= '<td style="' . $td_style . ' vertical-align: middle; color: #555;">' . esc_html( $item['sku'] ) . '</td>';
			}
			if ( $d['column_attributes'] ) {
				$rows .= '<td style="' . $td_style . ' vertical-align: middle; font-size: 11px; color: #666;">' . ( ! empty( $item['attributes'] ) ? $item['attributes'] : '-' ) . '</td>';
			}
			$rows .= '<td style="' . $td_style . ' text-align: center; vertical-align: middle;">' . esc_html( $item['quantity'] ) . '</td>';
			$rows .= '<td style="' . $td_style . ' text-align: right; vertical-align: middle;">' . esc_html( $item['price_formatted'] ) . '</td>';
			if ( $d['column_tax'] ) {
				$rows .= '<td style="' . $td_style . ' text-align: right; vertical-align: middle;">' . esc_html( $item['tax_formatted'] ) . '</td>';
			}
			if ( $d['column_discount'] ) {
				$rows .= '<td style="' . $td_style . ' text-align: right; vertical-align: middle;">' . esc_html( $item['discount_formatted'] ) . '</td>';
			}
			$rows .= '<td style="' . $td_style . ' text-align: right; vertical-align: middle; font-weight: bold;">' . esc_html( $item['total_formatted'] ) . '</td>';
			$rows .= '</tr>';
		}

		$base_tbl_style = 'width: 100%; border-collapse: collapse; margin-bottom: 25px;';
		if ( $table_style ) {
			$base_tbl_style .= ' ' . $table_style;
		}

		return '
		<table style="' . $base_tbl_style . '">
			<thead><tr>' . $headers . '</tr></thead>
			<tbody>' . $rows . '</tbody>
		</table>';
	}

	/**
	 * Render Totals Section using nested table
	 */
	private static function render_totals_table( array $d, string $primary_color, string $container_style = '', string $total_row_style = '' ): string {
		$rows = '';
		$rows .= '<tr><td style="padding: 5px 0; text-align: left; font-size: 13px;">Subtotal:</td><td style="padding: 5px 0; text-align: right; font-size: 13px; font-weight: bold;">' . esc_html( $d['subtotal_formatted'] ) . '</td></tr>';

		if ( $d['show_shipping_row'] && ! empty( $d['shipping_formatted'] ) ) {
			$rows .= '<tr><td style="padding: 5px 0; text-align: left; font-size: 13px;">Shipping:</td><td style="padding: 5px 0; text-align: right; font-size: 13px;">' . esc_html( $d['shipping_formatted'] ) . '</td></tr>';
		}
		if ( $d['show_discount_row'] && ! empty( $d['discount_formatted'] ) ) {
			$rows .= '<tr><td style="padding: 5px 0; text-align: left; font-size: 13px;">Discount:</td><td style="padding: 5px 0; text-align: right; font-size: 13px; color: #dc2626;">' . esc_html( $d['discount_formatted'] ) . '</td></tr>';
		}
		if ( $d['show_tax_breakdown'] && ! empty( $d['tax_formatted'] ) ) {
			$rows .= '<tr><td style="padding: 5px 0; text-align: left; font-size: 13px;">Tax:</td><td style="padding: 5px 0; text-align: right; font-size: 13px;">' . esc_html( $d['tax_formatted'] ) . '</td></tr>';
		}

		$tot_style = $total_row_style ?: 'border-top: 2px solid ' . esc_attr( $primary_color ) . '; padding-top: 10px; font-size: 17px; font-weight: bold; color: ' . esc_attr( $primary_color ) . ';';
		$rows .= '<tr><td style="padding: 8px 0; text-align: left; ' . $tot_style . '">Total:</td><td style="padding: 8px 0; text-align: right; ' . $tot_style . '">' . esc_html( $d['total_formatted'] ) . '</td></tr>';

		if ( $d['show_payment_method'] && ! empty( $d['payment_method'] ) ) {
			$rows .= '<tr><td colspan="2" style="padding-top: 8px; text-align: right; font-size: 12px; color: #666;">Payment Method: ' . esc_html( $d['payment_method'] ) . '</td></tr>';
		}

		$wrap_style = 'width: 280px; margin-left: auto;';
		if ( $container_style ) {
			$wrap_style .= ' ' . $container_style;
		}

		return '
		<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px;">
			<tr>
				<td style="width: 55%; vertical-align: top;"></td>
				<td style="width: 45%; vertical-align: top;">
					<div style="' . $wrap_style . '">
						<table style="width: 100%; border-collapse: collapse;">
							' . $rows . '
						</table>
					</div>
				</td>
			</tr>
		</table>';
	}

	/**
	 * Render Notes and Footer
	 */
	private static function render_footer_notes( array $d, string $accent_color = '' ): string {
		$html = '';
		if ( $d['show_customer_notes'] && ! empty( $d['customer_note'] ) ) {
			$border_color = $accent_color ?: $d['color_primary'];
			$html .= '
			<div style="margin-top: 20px; padding: 12px 15px; background: #fafafa; border-left: 3px solid ' . esc_attr( $border_color ) . '; font-size: 12px; line-height: 1.6; margin-bottom: 20px;">
				<strong style="color: #444;">Customer Note:</strong><br>' . nl2br( esc_html( $d['customer_note'] ) ) . '
			</div>';
		}

		if ( ! empty( $d['footer_text'] ) || ! empty( $d['legal_text'] ) ) {
			$html .= '<div style="margin-top: 30px; padding-top: 15px; border-top: 1px solid #e5e5e5; font-size: 11px; color: #777; line-height: 1.6; text-align: center;">';
			if ( ! empty( $d['footer_text'] ) ) {
				$html .= nl2br( esc_html( $d['footer_text'] ) ) . '<br>';
			}
			if ( ! empty( $d['legal_text'] ) ) {
				$html .= nl2br( esc_html( $d['legal_text'] ) );
			}
			$html .= '</div>';
		}

		return $html;
	}

	/**
	 * 1. Minimal Template:
	 * Logo top left, meta top right, plain INVOICE title below, thin divider lines.
	 */
	public static function render_minimal( array $d, bool $is_print_view = false ): string {
		$logo_html = '';
		if ( $d['show_company_logo'] && ! empty( $d['logo_src'] ) ) {
			$logo_html = '<img src="' . esc_attr( $d['logo_src'] ) . '" style="max-width: 150px; max-height: 60px; display: block; margin-bottom: 10px;">';
		}

		$meta_html = '
			<strong>Invoice #:</strong> ' . esc_html( $d['invoice_number'] ) . '<br>
			<strong>Date:</strong> ' . esc_html( $d['invoice_date'] ) . '<br>' .
			( $d['show_order_number'] ? '<strong>Order #:</strong> ' . esc_html( $d['order_id'] ) . '<br>' : '' );

		$header = '
		<table style="width: 100%; border-collapse: collapse; margin-bottom: 15px;">
			<tr>
				<td style="width: 50%; vertical-align: top;">
					' . $logo_html . '
					<div style="font-size: 26px; font-weight: 300; letter-spacing: 2px; color: ' . esc_attr( $d['color_text'] ) . '; margin: 5px 0;">INVOICE</div>
				</td>
				<td style="width: 50%; vertical-align: top; text-align: right; font-size: 12px; color: #777; line-height: 1.8;">
					' . $meta_html . '
				</td>
			</tr>
		</table>
		<div style="border-bottom: 1px solid #e5e5e5; margin-bottom: 25px;"></div>';

		$heading_style = 'font-size: 11px; font-weight: 600; margin: 0 0 8px 0; color: #888; text-transform: uppercase; letter-spacing: 1px;';
		$addresses = self::render_addresses_table( $d, $heading_style );

		$th_style = 'background: #ffffff; color: #666666; padding: 10px 8px; font-size: 11px; font-weight: 600; border-bottom: 2px solid #e5e5e5; text-transform: uppercase; letter-spacing: 0.5px;';
		$td_style = 'padding: 12px 8px; border-bottom: 1px solid #f0f0f0; font-size: 12px; color: ' . esc_attr( $d['color_text'] ) . ';';
		$items = self::render_items_table( $d, $th_style, $td_style );

		$totals = self::render_totals_table( $d, $d['color_text'] );
		$footer = self::render_footer_notes( $d );

		return self::wrap_document( 'Minimal', $d['color_text'], $header . $addresses . $items . $totals . $footer, '', $is_print_view, $d['invoice_number'] ?? '' );
	}

	/**
	 * 2. Modern Template:
	 * Gradient/solid header band with logo and title on the left and meta on the right, rounded From and Bill To card.
	 */
	public static function render_modern( array $d, bool $is_print_view = false ): string {
		$logo_html = '';
		if ( $d['show_company_logo'] && ! empty( $d['logo_src'] ) ) {
			$logo_html = '<img src="' . esc_attr( $d['logo_src'] ) . '" style="max-width: 120px; max-height: 50px; background: #ffffff; padding: 5px; border-radius: 4px; display: inline-block; vertical-align: middle; margin-right: 12px;">';
		}

		$header = '
		<div style="background: ' . esc_attr( $d['color_primary'] ) . '; color: #ffffff; padding: 22px 25px; border-radius: 8px; margin-bottom: 25px;">
			<table style="width: 100%; border-collapse: collapse;">
				<tr>
					<td style="width: 55%; vertical-align: middle;">
						<table style="border-collapse: collapse;">
							<tr>
								' . ( $logo_html ? '<td style="vertical-align: middle; padding-right: 12px;">' . $logo_html . '</td>' : '' ) . '
								<td style="vertical-align: middle;">
									<div style="font-size: 26px; font-weight: bold; color: #ffffff; letter-spacing: 1px;">INVOICE</div>
								</td>
							</tr>
						</table>
					</td>
					<td style="width: 45%; vertical-align: middle; text-align: right; color: #ffffff; font-size: 12px; line-height: 1.7;">
						<strong>Invoice #:</strong> ' . esc_html( $d['invoice_number'] ) . '<br>
						<strong>Date:</strong> ' . esc_html( $d['invoice_date'] ) . '<br>' .
						( $d['show_order_number'] ? '<strong>Order #:</strong> ' . esc_html( $d['order_id'] ) : '' ) . '
					</td>
				</tr>
			</table>
		</div>';

		$heading_style = 'font-size: 11px; font-weight: bold; margin: 0 0 10px 0; color: ' . esc_attr( $d['color_primary'] ) . '; text-transform: uppercase; letter-spacing: 1px;';
		$box_style = 'background: #f8f9fa; border-left: 4px solid ' . esc_attr( $d['color_primary'] ) . '; border-radius: 6px; padding: 15px;';
		$addresses = self::render_addresses_table( $d, $heading_style, $box_style );

		$th_style = 'background: ' . esc_attr( $d['color_primary'] ) . '; color: #ffffff; padding: 11px 10px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;';
		$td_style = 'padding: 12px 10px; border-bottom: 1px solid #e9ecef; font-size: 12px; color: ' . esc_attr( $d['color_text'] ) . ';';
		$items = self::render_items_table( $d, $th_style, $td_style );

		$totals = self::render_totals_table( $d, $d['color_primary'], 'background: #f8f9fa; padding: 15px; border-radius: 6px;' );
		$footer = self::render_footer_notes( $d, $d['color_accent'] );

		return self::wrap_document( 'Modern', $d['color_text'], $header . $addresses . $items . $totals . $footer, '', $is_print_view, $d['invoice_number'] ?? '' );
	}

	/**
	 * 3. Classic Template:
	 * Centered logo, centered title and meta, bordered page, From and Bill To in two boxed columns.
	 */
	public static function render_classic( array $d, bool $is_print_view = false ): string {
		$logo_html = '';
		if ( $d['show_company_logo'] && ! empty( $d['logo_src'] ) ) {
			$logo_html = '<div style="text-align: center; margin-bottom: 12px;"><img src="' . esc_attr( $d['logo_src'] ) . '" style="max-width: 160px; max-height: 65px; display: inline-block;"></div>';
		}

		$header = '
		<div style="text-align: center; margin-bottom: 25px; padding-bottom: 20px; border-bottom: 3px double ' . esc_attr( $d['color_primary'] ) . ';">
			' . $logo_html . '
			<div style="font-size: 32px; font-weight: bold; color: ' . esc_attr( $d['color_primary'] ) . '; letter-spacing: 3px; font-family: Georgia, serif; margin: 8px 0;">INVOICE</div>
			<div style="font-size: 12px; color: #555555; line-height: 1.8;">
				<strong>Invoice Number:</strong> ' . esc_html( $d['invoice_number'] ) . ' &nbsp;|&nbsp; 
				<strong>Date:</strong> ' . esc_html( $d['invoice_date'] ) .
				( $d['show_order_number'] ? ' &nbsp;|&nbsp; <strong>Order Number:</strong> ' . esc_html( $d['order_id'] ) : '' ) . '
			</div>
		</div>';

		$heading_style = 'font-size: 12px; font-weight: bold; margin: 0 0 10px 0; color: ' . esc_attr( $d['color_primary'] ) . '; text-transform: uppercase; letter-spacing: 1px; border-bottom: 1px solid #ddd; padding-bottom: 5px;';
		$box_style = 'border: 1px solid #ddd; background: #fafafa; padding: 15px;';
		$addresses = self::render_addresses_table( $d, $heading_style, $box_style );

		$th_style = 'background: ' . esc_attr( $d['color_primary'] ) . '; color: #ffffff; padding: 11px 8px; font-size: 11px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; border: 1px solid ' . esc_attr( $d['color_primary'] ) . ';';
		$td_style = 'padding: 11px 8px; border: 1px solid #e2e8f0; font-size: 12px; color: ' . esc_attr( $d['color_text'] ) . ';';
		$items = self::render_items_table( $d, $th_style, $td_style, 'border: 2px solid ' . esc_attr( $d['color_primary'] ) . ';' );

		$totals = self::render_totals_table( $d, $d['color_primary'], 'border: 2px solid #ddd; padding: 15px; background: #fafafa;' );
		$footer = self::render_footer_notes( $d );

		$content = '<div style="border: 2px solid ' . esc_attr( $d['color_primary'] ) . '; padding: 25px;">' . $header . $addresses . $items . $totals . $footer . '</div>';
		return self::wrap_document( 'Classic', $d['color_text'], $content, 'font-family: Georgia, serif;', $is_print_view, $d['invoice_number'] ?? '' );
	}

	/**
	 * 4. Corporate Template:
	 * Solid color header band with logo and store name on the left, INVOICE title and meta on the right,
	 * underlined From and Bill To headings, totals in a side accent box.
	 */
	public static function render_corporate( array $d, bool $is_print_view = false ): string {
		$logo_html = '';
		if ( $d['show_company_logo'] && ! empty( $d['logo_src'] ) ) {
			$logo_html = '<img src="' . esc_attr( $d['logo_src'] ) . '" style="max-width: 110px; max-height: 50px; background: #ffffff; padding: 6px; border-radius: 4px; display: inline-block; vertical-align: middle; margin-right: 12px;">';
		}

		$header = '
		<div style="background: ' . esc_attr( $d['color_primary'] ) . '; color: #ffffff; padding: 25px 30px; margin-bottom: 25px;">
			<table style="width: 100%; border-collapse: collapse;">
				<tr>
					<td style="width: 55%; vertical-align: middle;">
						<table style="border-collapse: collapse;">
							<tr>
								' . ( $logo_html ? '<td style="vertical-align: middle; padding-right: 12px;">' . $logo_html . '</td>' : '' ) . '
								<td style="vertical-align: middle; color: #ffffff;">
									<div style="font-size: 18px; font-weight: bold; margin-bottom: 3px;">' . esc_html( $d['company_name'] ) . '</div>
									' . ( ! empty( $d['company_tagline'] ) ? '<div style="font-size: 11px; opacity: 0.9;">' . esc_html( $d['company_tagline'] ) . '</div>' : '' ) . '
								</td>
							</tr>
						</table>
					</td>
					<td style="width: 45%; vertical-align: middle; text-align: right; color: #ffffff; font-size: 12px; line-height: 1.7;">
						<div style="font-size: 26px; font-weight: bold; letter-spacing: 2px; margin-bottom: 6px;">INVOICE</div>
						<strong>Invoice #:</strong> ' . esc_html( $d['invoice_number'] ) . '<br>
						<strong>Date:</strong> ' . esc_html( $d['invoice_date'] ) . '<br>' .
						( $d['show_order_number'] ? '<strong>Order #:</strong> ' . esc_html( $d['order_id'] ) : '' ) . '
					</td>
				</tr>
			</table>
		</div>';

		$heading_style = 'font-size: 11px; font-weight: bold; margin: 0 0 10px 0; color: ' . esc_attr( $d['color_primary'] ) . '; text-transform: uppercase; letter-spacing: 1.2px; padding-bottom: 6px; border-bottom: 2px solid ' . esc_attr( $d['color_primary'] ) . ';';
		$addresses = self::render_addresses_table( $d, $heading_style );

		$th_style = 'background: ' . esc_attr( $d['color_primary'] ) . '; color: #ffffff; padding: 11px 10px; font-size: 11px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.7px;';
		$td_style = 'padding: 12px 10px; border-bottom: 1px solid #e0e0e0; font-size: 12px; color: ' . esc_attr( $d['color_text'] ) . ';';
		$items = self::render_items_table( $d, $th_style, $td_style );

		$totals = self::render_totals_table( $d, $d['color_primary'], 'background: #f5f5f5; padding: 15px; border-left: 4px solid ' . esc_attr( $d['color_primary'] ) . ';' );
		$footer = self::render_footer_notes( $d );

		return self::wrap_document( 'Corporate', $d['color_text'], $header . $addresses . $items . $totals . $footer, 'font-family: Arial, sans-serif;', $is_print_view, $d['invoice_number'] ?? '' );
	}

	/**
	 * 5. Premium Template:
	 * Gold accent, serif font, logo top left with store details beneath it,
	 * INVOICE title and meta top right, gold table header, subtle watermark that must NOT overlap the table content.
	 */
	public static function render_premium( array $d, bool $is_print_view = false ): string {
		$gold = '#d4af37';

		$logo_html = '';
		if ( $d['show_company_logo'] && ! empty( $d['logo_src'] ) ) {
			$logo_html = '<img src="' . esc_attr( $d['logo_src'] ) . '" style="max-width: 140px; max-height: 60px; display: block; margin-bottom: 10px;">';
		}

		$company_details = '
			<div style="font-size: 12px; line-height: 1.8; color: #666666;">
				<strong style="color: ' . esc_attr( $d['color_text'] ) . ';">' . esc_html( $d['company_name'] ) . '</strong><br>' .
				( ! empty( $d['company_tagline'] ) ? '<em>' . esc_html( $d['company_tagline'] ) . '</em><br>' : '' ) .
				( ! empty( $d['company_address'] ) ? nl2br( esc_html( $d['company_address'] ) ) . '<br>' : '' ) .
				( ! empty( $d['company_phone'] ) ? 'Phone: ' . esc_html( $d['company_phone'] ) . '<br>' : '' ) .
				( ! empty( $d['company_email'] ) ? 'Email: ' . esc_html( $d['company_email'] ) : '' ) . '
			</div>';

		$header = '
		<table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; padding-bottom: 20px; border-bottom: 1px solid ' . $gold . ';">
			<tr>
				<td style="width: 55%; vertical-align: top;">
					' . $logo_html . '
					' . $company_details . '
				</td>
				<td style="width: 45%; vertical-align: top; text-align: right;">
					<div style="font-size: 38px; font-weight: 300; color: ' . $gold . '; letter-spacing: 4px; margin-bottom: 10px; font-family: Georgia, serif;">INVOICE</div>
					<div style="font-size: 12px; line-height: 1.9; color: #666666;">
						<strong>Invoice #:</strong> ' . esc_html( $d['invoice_number'] ) . '<br>
						<strong>Date:</strong> ' . esc_html( $d['invoice_date'] ) . '<br>' .
						( $d['show_order_number'] ? '<strong>Order #:</strong> ' . esc_html( $d['order_id'] ) : '' ) . '
					</div>
				</td>
			</tr>
		</table>';

		$heading_style = 'font-size: 11px; font-weight: 600; margin: 0 0 10px 0; color: ' . $gold . '; text-transform: uppercase; letter-spacing: 2px; border-bottom: 1px solid ' . $gold . '; padding-bottom: 4px;';
		$addresses = self::render_addresses_table( $d, $heading_style );

		$th_style = 'background: #f9f7f0; color: #555555; padding: 12px 10px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; border-top: 1px solid ' . $gold . '; border-bottom: 1px solid ' . $gold . ';';
		$td_style = 'padding: 12px 10px; border-bottom: 1px solid #f0ede0; font-size: 12px; color: ' . esc_attr( $d['color_text'] ) . ';';
		$items = self::render_items_table( $d, $th_style, $td_style );

		$tot_style = 'font-size: 18px; font-weight: bold; color: ' . $gold . '; padding-top: 10px; border-top: 2px solid ' . $gold . '; border-bottom: 2px solid ' . $gold . ';';
		$totals = self::render_totals_table( $d, $gold, 'padding: 12px; background: #faf8f2; border: 1px solid ' . $gold . ';', $tot_style );
		$footer = self::render_footer_notes( $d, $gold );

		return self::wrap_document( 'Premium', $d['color_text'], $header . $addresses . $items . $totals . $footer, 'font-family: Georgia, serif;', $is_print_view, $d['invoice_number'] ?? '' );
	}

	/**
	 * 6. Elegant Template:
	 * Large letter spaced title on the left, logo and store name top right, light table headings.
	 */
	public static function render_elegant( array $d, bool $is_print_view = false ): string {
		$logo_html = '';
		if ( $d['show_company_logo'] && ! empty( $d['logo_src'] ) ) {
			$logo_html = '<img src="' . esc_attr( $d['logo_src'] ) . '" style="max-width: 120px; max-height: 50px; display: inline-block; margin-bottom: 8px;">';
		}

		$header = '
		<table style="width: 100%; border-collapse: collapse; margin-bottom: 30px; border-bottom: 1px solid #eeeeee; padding-bottom: 20px;">
			<tr>
				<td style="width: 60%; vertical-align: top;">
					<div style="font-size: 38px; font-weight: 200; color: ' . esc_attr( $d['color_primary'] ) . '; letter-spacing: 6px; margin-bottom: 10px;">INVOICE</div>
					<div style="font-size: 11px; line-height: 1.9; color: #888888;">
						<strong>No.</strong> ' . esc_html( $d['invoice_number'] ) . '<br>
						<strong>Date:</strong> ' . esc_html( $d['invoice_date'] ) . '<br>' .
						( $d['show_order_number'] ? '<strong>Order:</strong> ' . esc_html( $d['order_id'] ) : '' ) . '
					</div>
				</td>
				<td style="width: 40%; vertical-align: top; text-align: right;">
					' . $logo_html . '
					<div style="font-size: 11px; line-height: 1.7; color: #888888;">
						<strong style="color: ' . esc_attr( $d['color_text'] ) . ';">' . esc_html( $d['company_name'] ) . '</strong><br>' .
						( ! empty( $d['company_address'] ) ? nl2br( esc_html( $d['company_address'] ) ) . '<br>' : '' ) .
						( ! empty( $d['company_email'] ) ? esc_html( $d['company_email'] ) : '' ) . '
					</div>
				</td>
			</tr>
		</table>';

		$heading_style = 'font-size: 10px; font-weight: 600; margin: 0 0 10px 0; color: #999999; text-transform: uppercase; letter-spacing: 2px;';
		$addresses = self::render_addresses_table( $d, $heading_style );

		$th_style = 'background: #ffffff; color: #888888; padding: 10px 8px; font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: 1.5px; border-bottom: 1px solid #e0e0e0;';
		$td_style = 'padding: 14px 8px; border-bottom: 1px solid #f5f5f5; font-size: 12px; color: ' . esc_attr( $d['color_text'] ) . ';';
		$items = self::render_items_table( $d, $th_style, $td_style );

		$tot_style = 'font-size: 19px; font-weight: 300; color: ' . esc_attr( $d['color_primary'] ) . '; padding-top: 12px; border-top: 1px solid #e0e0e0; letter-spacing: 1px;';
		$totals = self::render_totals_table( $d, $d['color_primary'], '', $tot_style );
		$footer = self::render_footer_notes( $d );

		return self::wrap_document( 'Elegant', $d['color_text'], $header . $addresses . $items . $totals . $footer, 'font-family: Arial, Helvetica, sans-serif;', $is_print_view, $d['invoice_number'] ?? '' );
	}

	/**
	 * Wrap template body with HTML shell (supports print bar and auto-print trigger for print view)
	 */
	private static function wrap_document( string $title, string $text_color, string $content, string $extra_body_style = '', bool $is_print_view = false, string $invoice_number = '' ): string {
		$doc_title = $invoice_number ? esc_html__( 'Invoice', 'shop-explorer' ) . ' #' . esc_html( $invoice_number ) : esc_html( $title ) . ' ' . esc_html__( 'Invoice', 'shop-explorer' );

		if ( $is_print_view ) {
			return '<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>' . $doc_title . '</title>
	<style>
		@page {
			size: auto;
			margin: 12mm 10mm;
		}
		* {
			box-sizing: border-box;
		}
		body {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
			font-size: 13px;
			line-height: 1.5;
			color: ' . esc_attr( $text_color ) . ';
			background: #f1f5f9;
			margin: 0;
			padding: 20px;
			-webkit-print-color-adjust: exact;
			print-color-adjust: exact;
			' . $extra_body_style . '
		}
		.shopex-invoice-print-bar {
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
		.shopex-invoice-print-bar .shopex-bar-title {
			font-weight: 600;
			font-size: 14px;
		}
		.shopex-invoice-print-bar .shopex-bar-actions {
			display: flex;
			align-items: center;
			gap: 12px;
		}
		.shopex-invoice-print-bar button {
			background: #0284c7;
			color: #ffffff;
			border: none;
			padding: 8px 18px;
			border-radius: 6px;
			font-weight: 600;
			font-size: 13px;
			cursor: pointer;
			transition: background 0.2s ease;
		}
		.shopex-invoice-print-bar button:hover {
			background: #0369a1;
		}
		.shopex-invoice-card {
			max-width: 820px;
			margin: 0 auto 25px auto;
			background: #ffffff;
			padding: 36px 40px;
			border-radius: 8px;
			box-shadow: 0 2px 8px rgba(0,0,0,0.06);
		}
		table { width: 100%; border-collapse: collapse; }
		img { max-width: 100%; }
		p { margin: 0 0 10px 0; }
		@media print {
			body {
				background: #ffffff !important;
				padding: 0 !important;
			}
			.shopex-invoice-print-bar {
				display: none !important;
			}
			.shopex-invoice-card {
				max-width: 100% !important;
				margin: 0 !important;
				padding: 0 !important;
				border-radius: 0 !important;
				box-shadow: none !important;
			}
		}
	</style>
</head>
<body>
	<div class="shopex-invoice-print-bar">
		<span class="shopex-bar-title">' . $doc_title . '</span>
		<div class="shopex-bar-actions">
			<span style="font-size: 12px; opacity: 0.85;">' . esc_html__( 'Use "Save as PDF" to download', 'shop-explorer' ) . '</span>
			<button type="button" onclick="window.print();">' . esc_html__( 'Print / Save as PDF', 'shop-explorer' ) . '</button>
		</div>
	</div>
	<div class="shopex-invoice-card">
		' . $content . '
	</div>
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

		$body_style = 'font-size: 13px; line-height: 1.5; color: ' . esc_attr( $text_color ) . '; margin: 0; padding: 24px; box-sizing: border-box;';
		if ( $extra_body_style ) {
			$body_style .= ' ' . $extra_body_style;
		}

		return '<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>' . $doc_title . '</title>
	<style>
		body { ' . $body_style . ' }
		table { width: 100%; border-collapse: collapse; }
		img { max-width: 100%; }
		p { margin: 0 0 10px 0; }
	</style>
</head>
<body>
' . $content . '
</body>
</html>';
	}
}
