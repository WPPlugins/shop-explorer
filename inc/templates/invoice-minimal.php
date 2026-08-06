<?php
/**
 * Invoice Template: Minimal
 * Clean white background with simple table layout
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
			font-family: Arial, sans-serif;
			color: <?php echo esc_attr( $data['color_text'] ); ?>;
			margin: 0;
			padding: 0;
		}
		.header {
			margin-bottom: 30px;
			border-bottom: 2px solid <?php echo esc_attr( $data['color_primary'] ); ?>;
			padding-bottom: 20px;
		}
		.company-logo {
			max-width: 200px;
			margin-bottom: 10px;
		}
		.invoice-title {
			font-size: 28px;
			font-weight: bold;
			color: <?php echo esc_attr( $data['color_primary'] ); ?>;
			margin: 10px 0;
		}
		.invoice-meta {
			font-size: 12px;
			color: #666;
			line-height: 1.6;
		}
		.addresses {
			width: 100%;
			margin-bottom: 30px;
		}
		.address-col {
			width: 48%;
			vertical-align: top;
			display: inline-block;
		}
		.address-col h4 {
			font-size: 14px;
			font-weight: bold;
			margin: 0 0 8px 0;
			color: <?php echo esc_attr( $data['color_primary'] ); ?>;
		}
		.address-col p {
			margin: 0;
			font-size: 13px;
			line-height: 1.6;
		}
		.items-table {
			width: 100%;
			border-collapse: collapse;
			margin-bottom: 20px;
		}
		.items-table th {
			background: <?php echo esc_attr( $data['color_primary'] ); ?>;
			color: white;
			padding: 12px 10px;
			text-align: left;
			font-size: 13px;
			font-weight: 600;
		}
		.items-table td {
			padding: 12px 10px;
			border-bottom: 1px solid #e5e5e5;
			font-size: 13px;
		}
		.items-table tr:last-child td {
			border-bottom: none;
		}
		.totals {
			text-align: right;
			margin-top: 20px;
		}
		.totals-row {
			padding: 6px 0;
			font-size: 14px;
		}
		.totals-row.total-row {
			font-size: 18px;
			font-weight: bold;
			color: <?php echo esc_attr( $data['color_primary'] ); ?>;
			padding-top: 12px;
			border-top: 2px solid <?php echo esc_attr( $data['color_primary'] ); ?>;
			margin-top: 8px;
		}
		.footer {
			margin-top: 40px;
			padding-top: 20px;
			border-top: 1px solid #e5e5e5;
			font-size: 11px;
			color: #666;
			line-height: 1.6;
		}
		.customer-notes {
			margin-top: 20px;
			padding: 12px;
			background: #f9fafb;
			border-left: 3px solid <?php echo esc_attr( $data['color_accent'] ); ?>;
			font-size: 12px;
		}
	</style>
</head>
<body>
	<div class="header">
		<?php if ( ! empty( $data['show_company_logo'] ) && ! empty( $data['company_logo'] ) ) : ?>
			<img src="<?php echo esc_url( $data['company_logo'] ); ?>" class="company-logo" alt="<?php echo esc_attr( $data['company_name'] ); ?>">
		<?php endif; ?>
		<div class="invoice-title">INVOICE</div>
		<div class="invoice-meta">
			<strong>Invoice #:</strong> <?php echo esc_html( $data['invoice_number'] ); ?><br>
			<strong>Date:</strong> <?php echo esc_html( $data['invoice_date'] ); ?><br>
			<?php if ( ! empty( $data['show_order_number'] ) ) : ?>
				<strong>Order #:</strong> <?php echo esc_html( $data['order_id'] ); ?><br>
			<?php endif; ?>
		</div>
	</div>

	<div class="addresses">
		<div class="address-col">
			<h4>From:</h4>
			<p>
				<strong><?php echo esc_html( $data['company_name'] ); ?></strong><br>
				<?php if ( ! empty( $data['company_tagline'] ) ) : ?>
					<em><?php echo esc_html( $data['company_tagline'] ); ?></em><br>
				<?php endif; ?>
				<?php if ( ! empty( $data['company_address'] ) ) : ?>
					<?php echo nl2br( esc_html( $data['company_address'] ) ); ?>
					<br>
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
					Tax ID: <?php echo esc_html( $data['company_tax_id'] ); ?><br>
				<?php endif; ?>
			</p>
		</div>
		<div class="address-col" style="float: right;">
			<h4>Bill To:</h4>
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
					<th style="width: 10%;">Image</th>
				<?php endif; ?>
				<th style="width: <?php echo ! empty( $data['column_image'] ) ? '35%' : '50%'; ?>;">Item</th>
				<?php if ( ! empty( $data['column_sku'] ) ) : ?>
					<th style="width: 15%;">SKU</th>
				<?php endif; ?>
				<?php if ( ! empty( $data['column_attributes'] ) ) : ?>
					<th style="width: 15%;">Attributes</th>
				<?php endif; ?>
				<th style="width: 10%; text-align: center;">Qty</th>
				<th style="width: 15%; text-align: right;">Price</th>
				<?php if ( ! empty( $data['column_tax'] ) ) : ?>
					<th style="width: 10%; text-align: right;">Tax</th>
				<?php endif; ?>
				<?php if ( ! empty( $data['column_discount'] ) ) : ?>
					<th style="width: 10%; text-align: right;">Discount</th>
				<?php endif; ?>
				<th style="width: 15%; text-align: right;">Total</th>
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
							<img src="<?php echo esc_url( wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) ); ?>" style="max-width: 40px; max-height: 40px;">
						<?php endif; ?>
					</td>
				<?php endif; ?>
				<td><?php echo esc_html( $item->get_name() ); ?></td>
				<?php if ( ! empty( $data['column_sku'] ) ) : ?>
					<td><?php echo $product ? esc_html( $product->get_sku() ) : '-'; ?></td>
				<?php endif; ?>
				<?php if ( ! empty( $data['column_attributes'] ) ) : ?>
					<td>
						<?php 
						$meta = $item->get_formatted_meta_data();
						if ( ! empty( $meta ) ) {
							foreach ( $meta as $meta_item ) {
								echo esc_html( $meta_item->display_key ) . ': ' . wp_kses_post( $meta_item->display_value ) . '<br>';
							}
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
			<strong>Subtotal:</strong> <?php echo wp_kses_post( wc_price( $order->get_subtotal(), [ 'currency' => $order->get_currency() ] ) ); ?>
		</div>
		<?php if ( ! empty( $data['show_shipping_row'] ) && $order->get_shipping_total() > 0 ) : ?>
		<div class="totals-row">
			<strong>Shipping:</strong> <?php echo wp_kses_post( wc_price( $order->get_shipping_total(), [ 'currency' => $order->get_currency() ] ) ); ?>
		</div>
		<?php endif; ?>
		<?php if ( ! empty( $data['show_discount_row'] ) && $order->get_total_discount() > 0 ) : ?>
		<div class="totals-row">
			<strong>Discount:</strong> -<?php echo wp_kses_post( wc_price( $order->get_total_discount(), [ 'currency' => $order->get_currency() ] ) ); ?>
		</div>
		<?php endif; ?>
		<?php if ( ! empty( $data['show_tax_breakdown'] ) && $order->get_total_tax() > 0 ) : ?>
		<div class="totals-row">
			<strong>Tax:</strong> <?php echo wp_kses_post( wc_price( $order->get_total_tax(), [ 'currency' => $order->get_currency() ] ) ); ?>
		</div>
		<?php endif; ?>
		<div class="totals-row total-row">
			<strong>Total:</strong> <?php echo wp_kses_post( wc_price( $order->get_total(), [ 'currency' => $order->get_currency() ] ) ); ?>
		</div>
		<?php if ( ! empty( $data['show_payment_method'] ) ) : ?>
		<div class="totals-row" style="font-size: 12px; margin-top: 8px;">
			<strong>Payment Method:</strong> <?php echo esc_html( $order->get_payment_method_title() ); ?>
		</div>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $data['show_customer_notes'] ) && $order->get_customer_note() ) : ?>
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
</body>
</html>
