<?php
/**
 * Shop Explorer Customer-Facing Tracking Output.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Shipping;

use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_CustomerTracking {

	/**
	 * Initialize customer tracking hooks.
	 */
	public static function init(): void {
		// AST write-through runs on shipment save
		add_action( 'shopex_shipment_saved', [ self::class, 'write_through_to_ast' ], 10, 2 );

		// If AST is active or display is suppressed, skip rendering our own output
		if ( self::is_suppressed() ) {
			return;
		}

		add_action( 'woocommerce_email_before_order_table', [ self::class, 'render_email_block' ], 15, 4 );
		add_action( 'woocommerce_order_details_after_order_table', [ self::class, 'render_account_block' ], 10, 1 );
		add_filter( 'woocommerce_my_account_my_orders_actions', [ self::class, 'add_my_account_orders_action' ], 10, 2 );
		add_shortcode( 'shopex_order_tracking', [ self::class, 'render_tracking_shortcode' ] );
	}

	/**
	 * Check if customer-facing output should be suppressed.
	 *
	 * @return bool
	 */
	public static function is_suppressed(): bool {
		$ast_active = function_exists( 'ast_insert_tracking_number' );

		/**
		 * Filter whether Shop Explorer renders its own customer-facing tracking.
		 *
		 * @param bool $suppressed True to suppress output.
		 */
		return (bool) apply_filters( 'shopex_suppress_customer_tracking', $ast_active );
	}

	/**
	 * Write tracking number through to Advanced Shipment Tracking if installed.
	 *
	 * @param WC_Order $order
	 * @param array $shipment
	 */
	public static function write_through_to_ast( $order, array $shipment ): void {
		if ( ! function_exists( 'ast_insert_tracking_number' ) || ! ( $order instanceof WC_Order ) ) {
			return;
		}

		$number = trim( (string) ( $shipment['tracking_number'] ?? '' ) );
		if ( '' === $number ) {
			return;
		}

		$carrier_name = SHOPEX_Shipment::carrier_label( $shipment );
		$date = trim( (string) ( $shipment['ship_date'] ?? '' ) );

		try {
			ast_insert_tracking_number(
				$order->get_id(),
				$number,
				'' !== $carrier_name ? $carrier_name : __( 'Other', 'shop-explorer' ),
				$date
			);
		} catch ( \Throwable $e ) {
			// Fail silently if AST signature or internal state differs
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Shop Explorer AST write-through error: ' . $e->getMessage() );
			}
		}
	}

	/**
	 * Render tracking block in customer order emails.
	 *
	 * @param WC_Order $order
	 * @param bool $sent_to_admin
	 * @param bool $plain_text
	 * @param mixed $email
	 */
	public static function render_email_block( $order, bool $sent_to_admin, bool $plain_text = false, $email = null ): void {
		// Only show to customers, not admin notification emails
		if ( $sent_to_admin || ! ( $order instanceof WC_Order ) ) {
			return;
		}

		$settings = get_option( 'shopex_tracking_settings', [] );
		if ( empty( $settings['email_tracking_enabled'] ) ) {
			return;
		}

		$shipment = SHOPEX_Shipment::primary( $order );
		if ( empty( $shipment['tracking_number'] ) ) {
			return;
		}

		$output = self::render_tracking_card_html( $order, $shipment, $settings, true );
		if ( $plain_text ) {
			echo "\n" . wp_strip_all_tags( $output ) . "\n\n";
		} else {
			echo $output;
		}
	}

	/**
	 * Render tracking block on My Account view-order screen.
	 *
	 * @param mixed $order
	 */
	public static function render_account_block( $order ): void {
		if ( ! ( $order instanceof WC_Order ) ) {
			if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
				$order = wc_get_order( (int) $order );
			}
		}

		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		$settings = get_option( 'shopex_tracking_settings', [] );
		if ( empty( $settings['account_tracking_enabled'] ) ) {
			return;
		}

		$shipment = SHOPEX_Shipment::primary( $order );
		if ( empty( $shipment['tracking_number'] ) ) {
			return;
		}

		echo self::render_tracking_card_html( $order, $shipment, $settings, false );
	}

	/**
	 * Generate formatted tracking HTML for emails and My Account.
	 *
	 * @param WC_Order $order
	 * @param array $shipment
	 * @param array $settings
	 * @param bool $is_email
	 * @return string
	 */
	private static function render_tracking_card_html( WC_Order $order, array $shipment, array $settings, bool $is_email ): string {
		$heading = ! empty( $settings['tracking_heading'] )
			? sanitize_text_field( $settings['tracking_heading'] )
			: __( 'Your order has been shipped', 'shop-explorer' );

		$message_template = ! empty( $settings['tracking_message'] )
			? $settings['tracking_message']
			: __( 'Your order was shipped via {carrier} with tracking number {tracking_number} on {ship_date}.', 'shop-explorer' );

		// Resolve order status label safely (including custom WooCommerce order statuses)
		$status_slug = $order->get_status();
		$statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : [];
		$status_key = 'wc-' . $status_slug;
		$status_label = $statuses[ $status_key ] ?? ( $statuses[ $status_slug ] ?? ucfirst( $status_slug ) );

		$carrier_label = SHOPEX_Shipment::carrier_label( $shipment );
		$tracking_url = SHOPEX_Shipment::resolve_tracking_url( $shipment );
		$ship_date_formatted = ! empty( $shipment['ship_date'] )
			? date_i18n( get_option( 'date_format' ), strtotime( $shipment['ship_date'] ) )
			: '';

		$replacements = [
			'{carrier}'         => esc_html( $carrier_label ),
			'{tracking_number}' => esc_html( $shipment['tracking_number'] ),
			'{tracking_url}'    => esc_url( $tracking_url ),
			'{ship_date}'       => esc_html( $ship_date_formatted ),
			'{status}'          => esc_html( $status_label ),
		];

		$compiled_message = str_replace( array_keys( $replacements ), array_values( $replacements ), esc_html( $message_template ) );

		$track_button_html = '';
		if ( ! empty( $tracking_url ) ) {
			$btn_style = $is_email
				? 'background-color:#0284c7;color:#ffffff;padding:10px 18px;text-decoration:none;border-radius:6px;font-weight:600;display:inline-block;font-size:13px;'
				: 'background-color:#0284c7;color:#ffffff;padding:10px 18px;text-decoration:none;border-radius:6px;font-weight:600;display:inline-block;font-size:13px;';

			$track_button_html = sprintf(
				'<p style="margin:14px 0 0 0;"><a href="%s" class="button" target="_blank" rel="noopener noreferrer" style="%s">%s &rarr;</a></p>',
				esc_url( $tracking_url ),
				esc_attr( $btn_style ),
				esc_html__( 'Track your parcel', 'shop-explorer' )
			);
		}

		$card_style = $is_email
			? 'background:#f8fafc;border:1px solid #e2e8f0;border-left:4px solid #0284c7;padding:18px 20px;margin:20px 0;border-radius:6px;font-family:sans-serif;'
			: 'background:#f8fafc;border:1px solid #e2e8f0;border-left:4px solid #0284c7;padding:20px 24px;margin:24px 0;border-radius:8px;';

		return sprintf(
			'<div class="shopex-customer-tracking-block" style="%s">
				<h3 style="margin:0 0 8px 0;font-size:16px;color:#0f172a;font-weight:700;">%s</h3>
				<p style="margin:0 0 6px 0;color:#334155;font-size:14px;line-height:1.6;">%s</p>
				%s
			</div>',
			esc_attr( $card_style ),
			esc_html( $heading ),
			$compiled_message,
			$track_button_html
		);
	}

	/**
	 * Add Track parcel action link in WooCommerce My Account orders list.
	 *
	 * @param array $actions
	 * @param WC_Order $order
	 * @return array
	 */
	public static function add_my_account_orders_action( array $actions, $order ): array {
		if ( ! ( $order instanceof WC_Order ) ) {
			return $actions;
		}

		$shipment = SHOPEX_Shipment::primary( $order->get_id() );
		if ( ! $shipment || empty( $shipment['tracking_number'] ) ) {
			return $actions;
		}

		$tracking_url = SHOPEX_Shipment::resolve_tracking_url( $shipment );
		if ( ! empty( $tracking_url ) ) {
			$actions['shopex_track'] = [
				'url'  => esc_url( $tracking_url ),
				'name' => __( 'Track Parcel', 'shop-explorer' ),
			];
		}

		return $actions;
	}

	/**
	 * Render public tracking lookup shortcode: [shopex_order_tracking]
	 *
	 * @param array $atts
	 * @return string
	 */
	public static function render_tracking_shortcode( $atts = [] ): string {
		ob_start();
		$order_id = isset( $_REQUEST['order_id'] ) ? absint( $_REQUEST['order_id'] ) : 0;
		$email    = isset( $_REQUEST['order_email'] ) ? sanitize_email( wp_unslash( $_REQUEST['order_email'] ) ) : '';
		$found_order = null;
		$error_message = '';

		if ( $order_id && $email ) {
			$order = wc_get_order( $order_id );
			if ( $order && strtolower( trim( $order->get_billing_email() ) ) === strtolower( $email ) ) {
				$found_order = $order;
			} else {
				$error_message = __( 'No matching order found for the provided Order ID and email address.', 'shop-explorer' );
			}
		}
		?>
		<div class="shopex-public-tracking-wrap" style="max-width:640px;margin:24px auto;padding:24px;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;font-family:inherit;">
			<h3 style="margin:0 0 6px 0;font-size:20px;font-weight:700;color:#0f172a;"><?php esc_html_e( 'Track Your Shipment', 'shop-explorer' ); ?></h3>
			<p style="margin:0 0 18px 0;color:#64748b;font-size:14px;"><?php esc_html_e( 'Enter your order ID and the billing email address used during purchase.', 'shop-explorer' ); ?></p>

			<form method="get" action="" style="display:grid;grid-template-columns:1fr 1fr auto;gap:10px;align-items:end;margin-bottom:20px;">
				<div>
					<label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:4px;"><?php esc_html_e( 'Order ID', 'shop-explorer' ); ?></label>
					<input type="text" name="order_id" value="<?php echo esc_attr( $order_id ? $order_id : '' ); ?>" placeholder="e.g. 1042" required style="width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
				</div>
				<div>
					<label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:4px;"><?php esc_html_e( 'Billing Email', 'shop-explorer' ); ?></label>
					<input type="email" name="order_email" value="<?php echo esc_attr( $email ); ?>" placeholder="name@example.com" required style="width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;" />
				</div>
				<div>
					<button type="submit" style="padding:10px 20px;background:#0d9488;color:#ffffff;border:none;border-radius:6px;font-size:14px;font-weight:600;cursor:pointer;"><?php esc_html_e( 'Track', 'shop-explorer' ); ?></button>
				</div>
			</form>

			<?php if ( $error_message ) : ?>
				<div style="padding:12px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:6px;font-size:13px;">
					<?php echo esc_html( $error_message ); ?>
				</div>
			<?php elseif ( $found_order ) : ?>
				<?php
				$shipments = SHOPEX_Shipment::get_all( $found_order->get_id() );
				$settings  = get_option( 'shopex_tracking_settings', [] );
				?>
				<div style="border-top:1px solid #e2e8f0;padding-top:16px;margin-top:16px;">
					<h4 style="margin:0 0 10px 0;font-size:15px;color:#0f172a;"><?php printf( esc_html__( 'Order #%s Status: %s', 'shop-explorer' ), esc_html( $found_order->get_order_number() ), esc_html( wc_get_order_status_name( $found_order->get_status() ) ) ); ?></h4>
					<?php if ( ! empty( $shipments ) ) : ?>
						<?php foreach ( $shipments as $sh ) : ?>
							<?php echo self::render_tracking_card_html( $found_order, $sh, $settings, false ); ?>
						<?php endforeach; ?>
					<?php else : ?>
						<p style="color:#64748b;font-size:13px;"><?php esc_html_e( 'No tracking code has been assigned to this order yet. The warehouse will dispatch your order shortly.', 'shop-explorer' ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
