<?php
/**
 * Shop Explorer Bulk Tracking Action.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Shipping;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_TrackingBulkAction {

	/**
	 * Nonce action.
	 */
	public const NONCE_ACTION = 'shopex_bulk_tracking_nonce_action';

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		add_filter( 'bulk_actions-edit-shop_order', [ self::class, 'register_bulk_action' ] );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', [ self::class, 'register_bulk_action' ] );
		add_action( 'admin_footer', [ self::class, 'render_modal' ] );
		add_action( 'wp_ajax_shopex_bulk_save_tracking', [ self::class, 'ajax_bulk_save' ] );
	}

	/**
	 * Register bulk action in orders dropdown.
	 *
	 * @param array $actions
	 * @return array
	 */
	public static function register_bulk_action( array $actions ): array {
		if ( current_user_can( 'se_shipping_tracking' ) ) {
			$actions['shopex_add_bulk_tracking'] = __( 'Add Tracking', 'shop-explorer' );
		}
		return $actions;
	}

	/**
	 * Check if current admin screen is the Orders list.
	 *
	 * @return bool
	 */
	private static function is_orders_list_screen(): bool {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}

		if ( 'edit-shop_order' === $screen->id ) {
			return true;
		}

		if ( 'woocommerce_page_wc-orders' === $screen->id ) {
			return true;
		}

		if ( function_exists( 'wc_get_page_screen_id' ) && wc_get_page_screen_id( 'shop_order' ) === $screen->id ) {
			return true;
		}

		return false;
	}

	/**
	 * Render bulk tracking modal in admin footer.
	 */
	public static function render_modal(): void {
		if ( ! current_user_can( 'se_shipping_tracking' ) || ! self::is_orders_list_screen() ) {
			return;
		}

		$enabled_carriers = SHOPEX_CarrierRegistry::enabled();
		$nonce = wp_create_nonce( self::NONCE_ACTION );
		?>
		<div id="shopex-bulk-tracking-modal" class="shopex-modal-backdrop" style="display:none;" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<div class="shopex-modal-dialog">
				<div class="shopex-modal-header">
					<h3><?php esc_html_e( 'Bulk Add Tracking Numbers', 'shop-explorer' ); ?></h3>
					<button type="button" class="shopex-modal-close-btn" aria-label="<?php esc_attr_e( 'Close', 'shop-explorer' ); ?>">&times;</button>
				</div>
				<div class="shopex-modal-body">
					<!-- Top Shared Settings -->
					<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;background:#f8fafc;padding:14px;border-radius:8px;border:1px solid #e2e8f0;margin-bottom:16px;">
						<div>
							<label for="shopex_bulk_carrier" style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;">
								<?php esc_html_e( 'Courier (Applied to all below)', 'shop-explorer' ); ?>
							</label>
							<select id="shopex_bulk_carrier" style="width:100%;">
								<option value="<?php echo esc_attr( SHOPEX_CarrierRegistry::CUSTOM ); ?>">
									<?php esc_html_e( '★ Custom Carrier (Type below)', 'shop-explorer' ); ?>
								</option>
								<optgroup label="<?php esc_attr_e( 'Available Carriers', 'shop-explorer' ); ?>">
									<?php foreach ( $enabled_carriers as $c ) : ?>
										<option value="<?php echo esc_attr( $c['id'] ); ?>" data-url="<?php echo esc_attr( $c['url'] ); ?>">
											<?php echo esc_html( $c['name'] . ' (' . $c['country_name'] . ')' ); ?>
										</option>
									<?php endforeach; ?>
								</optgroup>
							</select>
						</div>
						<div>
							<label for="shopex_bulk_ship_date" style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;">
								<?php esc_html_e( 'Ship Date', 'shop-explorer' ); ?>
							</label>
							<input type="date" id="shopex_bulk_ship_date" style="width:100%;" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
						</div>
					</div>

					<div id="shopex-bulk-custom-carrier-fields" style="display:none;background:#f1f5f9;padding:12px;border-radius:6px;margin-bottom:16px;">
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
							<div>
								<label for="shopex_bulk_carrier_name" style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;">
									<?php esc_html_e( 'Custom Carrier Name', 'shop-explorer' ); ?>
								</label>
								<input type="text" id="shopex_bulk_carrier_name" style="width:100%;" placeholder="<?php esc_attr_e( 'e.g. Local Courier', 'shop-explorer' ); ?>">
							</div>
							<div>
								<label for="shopex_bulk_tracking_url" style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;">
									<?php esc_html_e( 'Tracking URL Template (Optional)', 'shop-explorer' ); ?>
								</label>
								<input type="text" id="shopex_bulk_tracking_url" style="width:100%;" placeholder="https://example.com/track/{tracking_number}">
							</div>
						</div>
					</div>

					<p class="description" style="margin-bottom:8px;">
						<?php esc_html_e( 'Enter tracking numbers for the selected orders. Empty rows will be skipped.', 'shop-explorer' ); ?>
					</p>

					<!-- Table with rows for selected orders -->
					<table class="shopex-bulk-orders-table">
						<thead>
							<tr>
								<th style="width:25%;"><?php esc_html_e( 'Order #', 'shop-explorer' ); ?></th>
								<th style="width:35%;"><?php esc_html_e( 'Customer', 'shop-explorer' ); ?></th>
								<th style="width:40%;"><?php esc_html_e( 'Tracking Number', 'shop-explorer' ); ?></th>
							</tr>
						</thead>
						<tbody id="shopex-bulk-orders-tbody">
							<!-- Injected dynamically via JS from checked checkboxes -->
						</tbody>
					</table>
				</div>
				<div class="shopex-modal-footer">
					<button type="button" class="button button-secondary shopex-modal-cancel-btn">
						<?php esc_html_e( 'Cancel', 'shop-explorer' ); ?>
					</button>
					<button type="button" class="button button-primary shopex-bulk-save-btn">
						<?php esc_html_e( 'Save All Tracking', 'shop-explorer' ); ?>
					</button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle AJAX bulk save tracking.
	 */
	public static function ajax_bulk_save(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'se_shipping_tracking' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'shop-explorer' ) ] );
		}

		$carrier = sanitize_text_field( wp_unslash( $_POST['carrier'] ?? '' ) );
		$carrier_name = sanitize_text_field( wp_unslash( $_POST['carrier_name'] ?? '' ) );
		$tracking_url = esc_url_raw( wp_unslash( $_POST['tracking_url'] ?? '' ) );
		$ship_date = sanitize_text_field( wp_unslash( $_POST['ship_date'] ?? '' ) );
		if ( empty( $ship_date ) ) {
			$ship_date = current_time( 'Y-m-d' );
		}

		$raw_rows = isset( $_POST['rows'] ) ? (array) $_POST['rows'] : [];
		if ( empty( $raw_rows ) ) {
			wp_send_json_error( [ 'message' => __( 'No orders provided.', 'shop-explorer' ) ] );
		}

		$success_ids = [];
		$errors = [];

		foreach ( $raw_rows as $row ) {
			$order_id = absint( $row['order_id'] ?? 0 );
			$tracking_number = sanitize_text_field( wp_unslash( $row['tracking_number'] ?? '' ) );

			// Empty rows are skipped silently
			if ( empty( $tracking_number ) ) {
				continue;
			}

			if ( ! $order_id ) {
				continue;
			}

			// Validate alphanumeric + standard tracking chars (- and _)
			if ( ! preg_match( '/^[A-Za-z0-9\-\._]+$/', $tracking_number ) ) {
				$errors[] = [
					'order_id' => $order_id,
					'message'  => __( 'Invalid tracking number format (alphanumeric and dashes only).', 'shop-explorer' ),
				];
				continue;
			}

			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
			if ( ! $order ) {
				$errors[] = [
					'order_id' => $order_id,
					'message'  => __( 'Order not found.', 'shop-explorer' ),
				];
				continue;
			}

			$data = [
				'carrier'         => $carrier,
				'carrier_name'    => $carrier_name,
				'tracking_number' => $tracking_number,
				'tracking_url'    => $tracking_url,
				'ship_date'       => $ship_date,
			];

			$saved = SHOPEX_Shipment::save( $order, $data, 0 );
			if ( $saved ) {
				$success_ids[] = $order_id;
			} else {
				$errors[] = [
					'order_id' => $order_id,
					'message'  => __( 'Could not save tracking to this order.', 'shop-explorer' ),
				];
			}
		}

		wp_send_json_success([
			'success_ids' => $success_ids,
			'errors'      => $errors,
			'message'     => sprintf(
				/* translators: 1: number of saved orders, 2: number of errors */
				__( 'Processed: %1$d saved, %2$d error(s).', 'shop-explorer' ),
				count( $success_ids ),
				count( $errors )
			),
		]);
	}
}
