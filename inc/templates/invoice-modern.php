<?php
/**
 * Invoice Template: Modern
 * Gradient accents with rounded corners and modern typography
 *
 * @package SHOPEXPLORER
 * @since 1.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$order = $data['order'];
$items = $order->get_items();
?>
<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<style>
		body {
			font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
			color: <?php echo esc_attr( $data['color_text'] ); ?>;
			margin: 0;
			padding: 0;
		}
		.container {
			max-width: 800px;
			margin: 0 auto;
			padding: 20px;
		}
		.header {
			background: linear-gradient(135deg, <?php echo esc_attr( $data['color_primary'] ); ?> 0%, <?php echo esc_attr( $data['color_accent'] ); ?> 100%);
			color: white;
			padding: 30px;
			border-radius: 12px 12px 0 0;
			margin-bottom: 30px;
		}
		.company-logo {
			max-width: 180px;
			margin-bottom: 15px;
			filter: brightness(0) invert(1);
		}
		.invoice-title {
			font-size: 32px;
			font-weight: 700;
			margin: 15px 0 5px 0;
			letter-spacing: 1px;
		}
		.invoice-meta {
			font-size: 13px;
			opacity: 0.9;
			line-height: 1.8;
		}
		.addresses {
			display: grid;
			grid-template-columns: 1fr 1fr;
			gap: 30px;
			margin-bottom: 30px;
		}
		.address-box {
			background: #f9fafb;
			padding: 20px;
			border-radius: 10px;
			border-left: 4px solid <?php echo esc_attr( $data['color_primary'] ); ?>;
		}
		.address-box h4 {
			font-size: 12px;
			text-transform: uppercase;
			letter-spacing: 1.5px;
			color: <?php echo esc_attr( $data['color_primary'] ); ?>;
			margin: 0 0 12px 0;
			font-weight: 700;
		}
		.address-box p {
			margin: 0;
			font-size: 13px;
			line-height: 1.8;
		}
		.items-table {
			width: 100%;
			border-collapse: separate;
			border-spacing: 0;
			margin-bottom: 25px;
			border-radius: 10px;
			overflow: hidden;
			box-shadow: 0 2px 8px rgba(0,0,0,0.08);
		}
		.items-table thead {
			background: <?php echo esc_attr( $data['color_primary'] ); ?>;
			color: white;
		}
		.items-table th {
			padding: 15px 12px;
			text-align: left;
			font-size: 12px;
			font-weight: 600;
			text-transform: uppercase;
			letter-spacing: 0.5px;
		}
		.items-table td {
			padding: 15px 12px;
			font-size: 13px;
			background: white;
			border-bottom: 1px solid #f1f3f5;
		}
		.items-table tr:last-child td {
			border-bottom: none;
		}
		.items-table tbody tr:hover {
			background: #f9fafb;
		}
		.totals {
			text-align: right;
			margin-top: 25px;
			padding: 20px;
			background: #f9fafb;
			border-radius: 10px;
		}
		.totals-row {
			padding: 8px 0;
			font-size: 14px;
			display: flex;
			justify-content: flex-end;
			gap: 40px;
		}
		.totals-row.total-row {
			font-size: 20px;
			font-weight: 700;
			color: <?php echo esc_attr( $data['color_primary'] ); ?>;
			padding-top: 15px;
			margin-top: 10px;
			border-top: 3px solid <?php echo esc_attr( $data['color_primary'] ); ?>;
		}
		.footer {
			margin-top: 40px;
			padding-top: 25px;
			border-top: 2px solid #e5e7eb;
			font-size: 11px;
			color: #6b7280;
			line-height: 1.8;
			text-align: center;
		}
		.customer-notes {
			margin-top: 25px;
			padding: 15px;
			background: linear-gradient(135deg, rgba(14, 149, 148, 0.05) 0%, rgba(245, 158, 11, 0.05) 100%);
			border-left: 4px solid <?php echo esc_attr( $data['color_accent'] ); ?>;
			border-radius: 8px;
			font-size: 12px;
		}
	</style>
</head>
<body>
	<div class="container">
		<div class="header">
			<?php if ( ! empty( $data['show_company_logo'] ) && ! empty( $data['company_logo'] ) ) : ?>
				<img src="<?php echo esc_url( $data['company_logo'] ); ?>" class="company-logo" alt="<?php echo esc_attr( $data['company_name'] ); ?>">
			<?php endif; ?>
			<div class="invoice-title">INVOICE</div>
			<div class="invoice-meta">
				Invoice #<?php echo esc_html( $data['invoice_number'] ); ?> | 
				Date: <?php echo esc_html( $data['invoice_date'] ); ?>
				<?php if ( ! empty( $data['show_order_number'] ) ) : ?>
					 | Order #<?php echo esc_html( $data['order_id'] ); ?>
				<?php endif; ?>
			</div>
		</div>

		<div class="addresses">
			<div class="address-box">
				<h4>From</h4>
				<p>
					<strong><?php echo esc_html( $data['company_name'] ); ?></strong><br>
					<?php if ( ! empty( $data['company_tagline'] ) ) : ?>
						<em><?php echo esc_html( $data['company_tagline'] ); ?></em><br>
					<?php endif; ?>
					<?php if ( ! empty( $data['company_address'] ) ) : ?>
						<?php echo nl2br( esc_html( $data['company_address'] ) ); ?><br>
					<?php endif; ?>
					<?php if ( ! empty( $data['company_city_region'] ) ) : ?>
						<?php echo esc_html( $data['company_city_region'] ); ?><br>
					<?php endif; ?>
					<?php if ( ! empty( $data['company_phone'] ) ) : ?>
						Phone: <?php echo esc_html( $data['company_phone'] ); ?><br>
					<?php endif; ?>
					<?php if ( ! empty( $data['company_email'] ) ) : ?>
						Email: <?php echo esc_html( $data['company_email'] ); ?><br>
					<?php endif; ?>
					<?php if ( ! empty( $data['company_website'] ) ) : ?>
						Web: <?php echo esc_html( $data['company_website'] ); ?><br>
					<?php endif; ?>
					<?php if ( ! empty( $data['company_tax_id'] ) ) : ?>
						Tax ID: <?php echo esc_html( $data['company_tax_id'] ); ?>
					<?php endif; ?>
				</p>
			</div>
			<div class="address-box">
				<h4>Bill To</h4>
				<p>
					<strong><?php echo esc_html( $order->get_formatted_billing_full_name() ); ?></strong><br>
					<?php echo wp_kses_post( $order->get_formatted_billing_address() ); ?><br>
					<?php if ( $order->get_billing_phone() ) : ?>
						<?php echo esc_html( $order->get_billing_phone() ); ?><br>
					<?php endif; ?>
					<?php echo esc_html( $order->get_billing_email() ); ?>
				</p>
			</div>
		</div>

		<table class="items-table">
			<thead>
				<tr>
					<?php if ( ! empty( $data['column_image'] ) ) : ?>
						<th style="width: 8%;">Image</th>
					<?php endif; ?>
					<th style="width: <?php echo ! empty( $data['column_image'] ) ? '42%' : '50%'; ?>;">Item Description</th>
					<?php if ( ! empty( $data['column_sku'] ) ) : ?>
						<th style="width: 12%;">SKU</th>
					<?php endif; ?>
					<?php if ( ! empty( $data['column_attributes'] ) ) : ?>
						<th style="width: 15%;">Attributes</th>
					<?php endif; ?>
					<th style="width: 10%; text-align: center;">Qty</th>
					<th style="width: 14%; text-align: right;">Price</th>
					<?php if ( ! empty( $data['column_tax'] ) ) : ?>
						<th style="width: 10%; text-align: right;">Tax</th>
					<?php endif; ?>
					<?php if ( ! empty( $data['column_discount'] ) ) : ?>
						<th style="width: 10%; text-align: right;">Discount</th>
					<?php endif; ?>
					<th style="width: 14%; text-align: right;">Total</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $items as $item ) : 
					$product = $item->get_product();
				?>
				<tr>
					<?php if ( ! empty( $data['column_image'] ) ) : ?>
						<td>
							<?php if ( $product && $product->get_image_id() ) : ?>
								<img src="<?php echo esc_url( wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) ); ?>" style="max-width: 40px; max-height: 40px; border-radius: 4px;">
							<?php endif; ?>
						</td>
					<?php endif; ?>
					<td><strong><?php echo esc_html( $item->get_name() ); ?></strong></td>
					<?php if ( ! empty( $data['column_sku'] ) ) : ?>
						<td><small><?php echo $product ? esc_html( $product->get_sku() ) : '-'; ?></small></td>
					<?php endif; ?>
					<?php if ( ! empty( $data['column_attributes'] ) ) : ?>
						<td style="font-size: 11px; color: #666;">
							<?php 
							$meta = $item->get_formatted_meta_data();
							if ( ! empty( $meta ) ) {
								foreach ( $meta as $meta_item ) {
									echo esc_html( $meta_item->display_key ) . ': ' . wp_kses_post( $meta_item->display_value ) . '<br>';
								}
							} else {
								echo '-';
							}
							?>
						</td>
					<?php endif; ?>
					<td style="text-align: center;"><?php echo esc_html( $item->get_quantity() ); ?></td>
					<td style="text-align: right;"><?php echo wp_kses_post( wc_price( $item->get_subtotal() / $item->get_quantity(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
					<?php if ( ! empty( $data['column_tax'] ) ) : ?>
						<td style="text-align: right;"><?php echo wp_kses_post( wc_price( $item->get_total_tax(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
					<?php endif; ?>
					<?php if ( ! empty( $data['column_discount'] ) ) : ?>
						<td style="text-align: right;"><?php echo wp_kses_post( wc_price( $item->get_subtotal() - $item->get_total(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
					<?php endif; ?>
					<td style="text-align: right;"><strong><?php echo wp_kses_post( wc_price( $item->get_total(), [ 'currency' => $order->get_currency() ] ) ); ?></strong></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<div class="totals">
			<div class="totals-row">
				<span>Subtotal:</span>
				<span><?php echo wp_kses_post( wc_price( $order->get_subtotal(), [ 'currency' => $order->get_currency() ] ) ); ?></span>
			</div>
			<?php if ( ! empty( $data['show_discount_row'] ) && $order->get_total_discount() > 0 ) : ?>
			<div class="totals-row">
				<span>Discount:</span>
				<span>-<?php echo wp_kses_post( wc_price( $order->get_total_discount(), [ 'currency' => $order->get_currency() ] ) ); ?></span>
			</div>
			<?php endif; ?>
			<?php if ( ! empty( $data['show_shipping_row'] ) && $order->get_shipping_total() > 0 ) : ?>
			<div class="totals-row">
				<span>Shipping:</span>
				<span><?php echo wp_kses_post( wc_price( $order->get_shipping_total(), [ 'currency' => $order->get_currency() ] ) ); ?></span>
			</div>
			<?php endif; ?>
			<?php if ( ! empty( $data['show_tax_breakdown'] ) && $order->get_total_tax() > 0 ) : ?>
			<div class="totals-row">
				<span>Tax:</span>
				<span><?php echo wp_kses_post( wc_price( $order->get_total_tax(), [ 'currency' => $order->get_currency() ] ) ); ?></span>
			</div>
			<?php endif; ?>
			<div class="totals-row total-row">
				<span>Total:</span>
				<span><?php echo wp_kses_post( wc_price( $order->get_total(), [ 'currency' => $order->get_currency() ] ) ); ?></span>
			</div>
			<?php if ( ! empty( $data['show_payment_method'] ) ) : ?>
			<div class="totals-row" style="font-size: 12px; margin-top: 8px;">
				<span>Payment Method:</span>
				<span><?php echo esc_html( $order->get_payment_method_title() ); ?></span>
			</div>
			<?php endif; ?>
		</div>

		<?php if ( $data['show_customer_notes'] && $order->get_customer_note() ) : ?>
		<div class="customer-notes">
			<strong>Customer Note:</strong><br>
			<?php echo esc_html( $order->get_customer_note() ); ?>
		</div>
		<?php endif; ?>

		<?php if ( ! empty( $data['footer_text'] ) || ! empty( $data['legal_text'] ) ) : ?>
		<div class="footer">
			<?php if ( ! empty( $data['footer_text'] ) ) : ?>
				<?php echo nl2br( esc_html( $data['footer_text'] ) ); ?><br><br>
			<?php endif; ?>
			<?php if ( ! empty( $data['legal_text'] ) ) : ?>
				<?php echo nl2br( esc_html( $data['legal_text'] ) ); ?>
			<?php endif; ?>
		</div>
		<?php endif; ?>
	</div>
</body>
</html>
