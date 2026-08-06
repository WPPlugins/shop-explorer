<?php
/**
 * Invoice Template: Classic
 * Traditional invoice layout with professional borders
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
			font-family: Georgia, 'Times New Roman', serif;
			color: <?php echo esc_attr( $data['color_text'] ); ?>;
			margin: 0;
			padding: 0;
		}
		.container {
			max-width: 800px;
			margin: 0 auto;
			padding: 40px;
			border: 3px solid <?php echo esc_attr( $data['color_primary'] ); ?>;
		}
		.header {
			border-bottom: 3px double <?php echo esc_attr( $data['color_primary'] ); ?>;
			padding-bottom: 25px;
			margin-bottom: 30px;
			text-align: center;
		}
		.company-logo {
			max-width: 160px;
			margin-bottom: 15px;
		}
		.invoice-title {
			font-size: 36px;
			font-weight: bold;
			color: <?php echo esc_attr( $data['color_primary'] ); ?>;
			margin: 10px 0;
			letter-spacing: 3px;
		}
		.invoice-meta {
			font-size: 12px;
			color: #555;
			line-height: 1.8;
			margin-top: 15px;
		}
		.addresses {
			display: table;
			width: 100%;
			margin-bottom: 35px;
			border: 2px solid #e5e5e5;
		}
		.address-col {
			display: table-cell;
			width: 50%;
			vertical-align: top;
			padding: 20px;
		}
		.address-col:first-child {
			border-right: 2px solid #e5e5e5;
		}
		.address-col h4 {
			font-size: 14px;
			text-transform: uppercase;
			color: <?php echo esc_attr( $data['color_primary'] ); ?>;
			margin: 0 0 12px 0;
			font-weight: bold;
			letter-spacing: 1px;
		}
		.address-col p {
			margin: 0;
			font-size: 13px;
			line-height: 1.8;
		}
		.items-table {
			width: 100%;
			border-collapse: collapse;
			margin-bottom: 25px;
			border: 2px solid <?php echo esc_attr( $data['color_primary'] ); ?>;
		}
		.items-table th {
			background: <?php echo esc_attr( $data['color_primary'] ); ?>;
			color: white;
			padding: 12px 10px;
			text-align: left;
			font-size: 13px;
			font-weight: bold;
			text-transform: uppercase;
			letter-spacing: 0.5px;
			border: 1px solid <?php echo esc_attr( $data['color_primary'] ); ?>;
		}
		.items-table td {
			padding: 12px 10px;
			border: 1px solid #e5e5e5;
			font-size: 13px;
		}
		.items-table tbody tr:nth-child(even) {
			background: #f9f9f9;
		}
		.totals {
			text-align: right;
			margin-top: 30px;
			border: 2px solid #e5e5e5;
			padding: 20px;
			background: #fafafa;
		}
		.totals-row {
			padding: 8px 0;
			font-size: 14px;
			display: flex;
			justify-content: flex-end;
			gap: 50px;
		}
		.totals-row.total-row {
			font-size: 18px;
			font-weight: bold;
			color: <?php echo esc_attr( $data['color_primary'] ); ?>;
			padding-top: 15px;
			margin-top: 12px;
			border-top: 3px double <?php echo esc_attr( $data['color_primary'] ); ?>;
		}
		.footer {
			margin-top: 40px;
			padding-top: 25px;
			border-top: 3px double <?php echo esc_attr( $data['color_primary'] ); ?>;
			font-size: 11px;
			color: #666;
			line-height: 1.8;
			text-align: center;
		}
		.customer-notes {
			margin-top: 25px;
			padding: 15px;
			border: 2px solid #e5e5e5;
			background: #fef9f3;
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
				<strong>Invoice Number:</strong> <?php echo esc_html( $data['invoice_number'] ); ?><br>
				<strong>Invoice Date:</strong> <?php echo esc_html( $data['invoice_date'] ); ?><br>
				<?php if ( ! empty( $data['show_order_number'] ) ) : ?>
					<strong>Order Number:</strong> <?php echo esc_html( $data['order_id'] ); ?>
				<?php endif; ?>
			</div>
		</div>

		<div class="addresses">
			<div class="address-col">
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
			<div class="address-col">
				<h4>Bill To</h4>
				<p>
					<strong><?php echo esc_html( $order->get_formatted_billing_full_name() ); ?></strong><br>
					<?php echo wp_kses_post( $order->get_formatted_billing_address() ); ?><br>
					<?php if ( $order->get_billing_phone() ) : ?>
						Phone: <?php echo esc_html( $order->get_billing_phone() ); ?><br>
					<?php endif; ?>
					Email: <?php echo esc_html( $order->get_billing_email() ); ?>
				</p>
			</div>
		</div>

		<table class="items-table">
			<thead>
				<tr>
					<?php if ( ! empty( $data['column_image'] ) ) : ?>
						<th style="width: 8%;">Image</th>
					<?php endif; ?>
					<th style="width: <?php echo ! empty( $data['column_image'] ) ? '42%' : '50%'; ?>;">Description</th>
					<?php if ( ! empty( $data['column_sku'] ) ) : ?>
						<th style="width: 12%;">SKU</th>
					<?php endif; ?>
					<?php if ( ! empty( $data['column_attributes'] ) ) : ?>
						<th style="width: 15%;">Attributes</th>
					<?php endif; ?>
					<th style="width: 10%; text-align: center;">Quantity</th>
					<th style="width: 14%; text-align: right;">Unit Price</th>
					<?php if ( ! empty( $data['column_tax'] ) ) : ?>
						<th style="width: 10%; text-align: right;">Tax</th>
					<?php endif; ?>
					<?php if ( ! empty( $data['column_discount'] ) ) : ?>
						<th style="width: 10%; text-align: right;">Discount</th>
					<?php endif; ?>
					<th style="width: 14%; text-align: right;">Amount</th>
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
					<td><?php echo esc_html( $item->get_name() ); ?></td>
					<?php if ( ! empty( $data['column_sku'] ) ) : ?>
						<td><?php echo $product ? esc_html( $product->get_sku() ) : '-'; ?></td>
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
					<td style="text-align: right;"><?php echo wp_kses_post( wc_price( $item->get_total(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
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
				<span>Total Due:</span>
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
				<strong>Terms & Conditions:</strong><br>
				<?php echo nl2br( esc_html( $data['legal_text'] ) ); ?>
			<?php endif; ?>
		</div>
		<?php endif; ?>
	</div>
</body>
</html>
