<?php
/**
 * Shop Explorer Tracking Order Metabox Card.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Shipping;

use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_TrackingOrderCard {

	/**
	 * Nonce action.
	 */
	public const NONCE_ACTION = 'shopex_tracking_nonce_action';

	/**
	 * Nonce name.
	 */
	public const NONCE_NAME = 'shopex_tracking_nonce';

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', [ self::class, 'register_meta_box' ], 20, 2 );
		add_action( 'wp_ajax_shopex_save_tracking', [ self::class, 'ajax_save' ] );
		add_action( 'wp_ajax_shopex_delete_tracking', [ self::class, 'ajax_delete' ] );
	}

	/**
	 * Register meta box on both HPOS and legacy screens.
	 *
	 * @param string $post_type_or_screen
	 * @param mixed $post_or_order
	 */
	public static function register_meta_box( $post_type_or_screen, $post_or_order = null ): void {
		if ( ! current_user_can( 'se_shipping_tracking' ) ) {
			return;
		}

		$screen_ids = [
			'shop_order',
			'woocommerce_page_wc-orders',
		];

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = wc_get_page_screen_id( 'shop_order' );
			if ( $hpos_screen && ! in_array( $hpos_screen, $screen_ids, true ) ) {
				$screen_ids[] = $hpos_screen;
			}
		}

		foreach ( $screen_ids as $screen ) {
			add_meta_box(
				'shopex_order_tracking_card',
				__( 'Shipping & Tracking', 'shop-explorer' ),
				[ self::class, 'render_meta_box' ],
				$screen,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render the metabox content.
	 *
	 * @param mixed $post_or_order
	 */
	public static function render_meta_box( $post_or_order ): void {
		$order = self::get_wc_order( $post_or_order );
		if ( ! $order ) {
			echo '<p>' . esc_html__( 'Unable to load order details.', 'shop-explorer' ) . '</p>';
			return;
		}

		$order_id = $order->get_id();
		$shipment = SHOPEX_Shipment::primary( $order );
		$has_tracking = ! empty( $shipment['tracking_number'] );
		$enabled_carriers = SHOPEX_CarrierRegistry::enabled();
		$nonce = wp_create_nonce( self::NONCE_ACTION );
		$carrier_label = SHOPEX_Shipment::carrier_label( $shipment );
		$tracking_url = SHOPEX_Shipment::resolve_tracking_url( $shipment );

		?>
		<div id="shopex-tracking-metabox" class="shopex-tracking-wrap" data-order-id="<?php echo esc_attr( $order_id ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<!-- Saved State -->
			<div class="shopex-tracking-display" style="<?php echo $has_tracking ? '' : 'display:none;'; ?>">
				<div class="shopex-tracking-row">
					<span class="shopex-label"><?php esc_html_e( 'Carrier:', 'shop-explorer' ); ?></span>
					<strong class="shopex-val-carrier"><?php echo esc_html( $carrier_label ); ?></strong>
				</div>
				<div class="shopex-tracking-row">
					<span class="shopex-label"><?php esc_html_e( 'Tracking #:', 'shop-explorer' ); ?></span>
					<span class="shopex-val-number font-mono"><?php echo esc_html( $shipment['tracking_number'] ); ?></span>
				</div>
				<div class="shopex-tracking-row">
					<span class="shopex-label"><?php esc_html_e( 'Shipped On:', 'shop-explorer' ); ?></span>
					<span class="shopex-val-date"><?php echo esc_html( $shipment['ship_date'] ); ?></span>
				</div>
				<div class="shopex-tracking-actions-bar">
					<a href="<?php echo esc_url( $tracking_url ); ?>" class="button button-secondary shopex-track-link" target="_blank" rel="noopener noreferrer" style="<?php echo ! empty( $tracking_url ) ? '' : 'display:none;'; ?>">
						<span class="dashicons dashicons-external" style="font-size:16px;line-height:26px;vertical-align:middle;margin-right:2px;"></span>
						<?php esc_html_e( 'Track Parcel', 'shop-explorer' ); ?>
					</a>
					<button type="button" class="button button-small shopex-edit-tracking-btn">
						<?php esc_html_e( 'Edit', 'shop-explorer' ); ?>
					</button>
					<button type="button" class="button button-small button-link-delete shopex-delete-tracking-btn">
						<?php esc_html_e( 'Remove', 'shop-explorer' ); ?>
					</button>
				</div>
			</div>

			<!-- Empty State -->
			<div class="shopex-tracking-empty" style="<?php echo $has_tracking ? 'display:none;' : ''; ?>">
				<p class="description" style="margin-bottom:10px;">
					<?php esc_html_e( 'No tracking information added yet.', 'shop-explorer' ); ?>
				</p>
				<button type="button" class="button button-primary shopex-add-tracking-btn">
					<span class="dashicons dashicons-location-alt" style="font-size:16px;line-height:26px;vertical-align:middle;margin-right:2px;"></span>
					<?php esc_html_e( 'Add Tracking', 'shop-explorer' ); ?>
				</button>
			</div>

			<!-- Form State (Add / Edit) -->
			<div class="shopex-tracking-form-wrap" style="display:none; margin-top:12px; padding-top:12px; border-top:1px solid #e2e8f0;">
				<div class="shopex-form-group" style="margin-bottom:10px;">
					<label for="shopex_carrier_select" style="display:block;font-weight:600;margin-bottom:4px;font-size:12px;">
						<?php esc_html_e( 'Courier', 'shop-explorer' ); ?>
					</label>
					<select id="shopex_carrier_select" class="shopex-carrier-select" style="width:100%;">
						<option value="<?php echo esc_attr( SHOPEX_CarrierRegistry::CUSTOM ); ?>">
							<?php esc_html_e( '★ Custom Carrier (Type below)', 'shop-explorer' ); ?>
						</option>
						<optgroup label="<?php esc_attr_e( 'Available Carriers', 'shop-explorer' ); ?>">
							<?php foreach ( $enabled_carriers as $c ) : ?>
								<option value="<?php echo esc_attr( $c['id'] ); ?>" data-url="<?php echo esc_attr( $c['url'] ); ?>" <?php selected( $shipment['carrier'], $c['id'] ); ?>>
									<?php echo esc_html( $c['name'] . ' (' . $c['country_name'] . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</optgroup>
					</select>
				</div>

				<!-- Custom carrier extra fields -->
				<div class="shopex-custom-carrier-fields" style="<?php echo ( empty( $shipment['carrier'] ) || SHOPEX_CarrierRegistry::CUSTOM === $shipment['carrier'] ) ? '' : 'display:none;'; ?>margin-bottom:10px;">
					<label for="shopex_carrier_name" style="display:block;font-weight:600;margin-bottom:4px;font-size:12px;">
						<?php esc_html_e( 'Carrier Name', 'shop-explorer' ); ?>
					</label>
					<input type="text" id="shopex_carrier_name" class="regular-text" style="width:100%;margin-bottom:8px;" placeholder="<?php esc_attr_e( 'e.g. Local Delivery Service', 'shop-explorer' ); ?>" value="<?php echo esc_attr( $shipment['carrier_name'] ); ?>">

					<label for="shopex_tracking_url_custom" style="display:block;font-weight:600;margin-bottom:4px;font-size:12px;">
						<?php esc_html_e( 'Tracking Link / URL Template', 'shop-explorer' ); ?>
					</label>
					<input type="text" id="shopex_tracking_url_custom" class="regular-text" style="width:100%;" placeholder="https://example.com/track/{tracking_number}" value="<?php echo esc_attr( $shipment['tracking_url'] ); ?>">
					<span class="description" style="font-size:11px;display:block;margin-top:2px;">
						<?php esc_html_e( 'Optional. Use {tracking_number} as placeholder.', 'shop-explorer' ); ?>
					</span>
				</div>

				<div class="shopex-form-group" style="margin-bottom:10px;">
					<label for="shopex_tracking_number" style="display:block;font-weight:600;margin-bottom:4px;font-size:12px;">
						<?php esc_html_e( 'Tracking Number', 'shop-explorer' ); ?>
					</label>
					<input type="text" id="shopex_tracking_number" class="regular-text" style="width:100%;" placeholder="<?php esc_attr_e( 'Enter tracking / AWB number', 'shop-explorer' ); ?>" value="<?php echo esc_attr( $shipment['tracking_number'] ); ?>">
				</div>

				<div class="shopex-form-group" style="margin-bottom:12px;">
					<label for="shopex_ship_date" style="display:block;font-weight:600;margin-bottom:4px;font-size:12px;">
						<?php esc_html_e( 'Ship Date', 'shop-explorer' ); ?>
					</label>
					<input type="date" id="shopex_ship_date" style="width:100%;" value="<?php echo esc_attr( ! empty( $shipment['ship_date'] ) ? $shipment['ship_date'] : current_time( 'Y-m-d' ) ); ?>">
				</div>

				<!-- Live Preview Line -->
				<div class="shopex-live-url-preview" style="background:#f8fafc;padding:8px 10px;border-radius:4px;border:1px solid #e2e8f0;font-size:11px;color:#475569;margin-bottom:12px;word-break:break-all;">
					<?php esc_html_e( 'The customer will be sent to:', 'shop-explorer' ); ?><br>
					<span class="shopex-live-url" style="color:#0284c7;font-weight:600;"><?php echo ! empty( $tracking_url ) ? esc_html( $tracking_url ) : esc_html__( '(No tracking link available)', 'shop-explorer' ); ?></span>
				</div>

				<div class="shopex-form-actions" style="display:flex;justify-content:space-between;align-items:center;">
					<button type="button" class="button button-primary shopex-save-tracking-btn">
						<?php esc_html_e( 'Save Tracking', 'shop-explorer' ); ?>
					</button>
					<button type="button" class="button button-secondary shopex-cancel-tracking-btn">
						<?php esc_html_e( 'Cancel', 'shop-explorer' ); ?>
					</button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle AJAX save tracking.
	 */
	public static function ajax_save(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'se_shipping_tracking' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'shop-explorer' ) ] );
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order = self::get_wc_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( [ 'message' => __( 'Order not found.', 'shop-explorer' ) ] );
		}

		$carrier = sanitize_text_field( wp_unslash( $_POST['carrier'] ?? '' ) );
		$carrier_name = sanitize_text_field( wp_unslash( $_POST['carrier_name'] ?? '' ) );
		$tracking_number = sanitize_text_field( wp_unslash( $_POST['tracking_number'] ?? '' ) );
		$tracking_url = esc_url_raw( wp_unslash( $_POST['tracking_url'] ?? '' ) );
		$ship_date = sanitize_text_field( wp_unslash( $_POST['ship_date'] ?? '' ) );

		if ( empty( $tracking_number ) ) {
			wp_send_json_error( [ 'message' => __( 'Please enter a valid tracking number.', 'shop-explorer' ) ] );
		}

		$data = [
			'carrier'         => $carrier,
			'carrier_name'    => $carrier_name,
			'tracking_number' => $tracking_number,
			'tracking_url'    => $tracking_url,
			'ship_date'       => ! empty( $ship_date ) ? $ship_date : current_time( 'Y-m-d' ),
		];

		$saved = SHOPEX_Shipment::save( $order, $data, 0 );
		if ( ! $saved ) {
			wp_send_json_error( [ 'message' => __( 'Failed to save tracking information.', 'shop-explorer' ) ] );
		}

		$shipment = SHOPEX_Shipment::primary( $order );
		$resolved_url = SHOPEX_Shipment::resolve_tracking_url( $shipment );
		$carrier_label = SHOPEX_Shipment::carrier_label( $shipment );

		wp_send_json_success([
			'message'       => __( 'Tracking information saved successfully.', 'shop-explorer' ),
			'shipment'      => $shipment,
			'carrier_label' => $carrier_label,
			'tracking_url'  => $resolved_url,
		]);
	}

	/**
	 * Handle AJAX delete tracking.
	 */
	public static function ajax_delete(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'se_shipping_tracking' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'shop-explorer' ) ] );
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order = self::get_wc_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( [ 'message' => __( 'Order not found.', 'shop-explorer' ) ] );
		}

		$deleted = SHOPEX_Shipment::delete( $order, 0 );
		if ( ! $deleted ) {
			wp_send_json_error( [ 'message' => __( 'Failed to delete tracking information.', 'shop-explorer' ) ] );
		}

		wp_send_json_success([
			'message' => __( 'Tracking information removed successfully.', 'shop-explorer' ),
		]);
	}

	/**
	 * Safely resolve WC_Order instance.
	 *
	 * @param mixed $post_or_order
	 * @return WC_Order|null
	 */
	private static function get_wc_order( $post_or_order ): ?WC_Order {
		if ( $post_or_order instanceof WC_Order ) {
			return $post_or_order;
		}

		if ( is_numeric( $post_or_order ) && function_exists( 'wc_get_order' ) ) {
			$wc_order = wc_get_order( (int) $post_or_order );
			return $wc_order instanceof WC_Order ? $wc_order : null;
		}

		if ( is_object( $post_or_order ) && isset( $post_or_order->ID ) && function_exists( 'wc_get_order' ) ) {
			$wc_order = wc_get_order( $post_or_order->ID );
			return $wc_order instanceof WC_Order ? $wc_order : null;
		}

		return null;
	}
}
