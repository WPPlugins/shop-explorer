<?php
/**
 * Invoice Generator Module
 *
 * @package SHOPEXPLORER\Modules
 * @since 1.5.0
 */

namespace SHOPEXPLORER\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invoice Generator class
 *
 * Renders invoices for WooCommerce orders as HTML print views (the browser's
 * "Save as PDF" produces the PDF). All views go through SHOPEX_InvoiceRenderer.
 *
 * @since 1.5.0
 */
class SHOPEX_InvoiceGenerator {

	const META_NUMBER = '_shopex_invoice_number';
	const META_DATE   = '_shopex_invoice_date';
	const META_SEQ    = '_shopex_invoice_seq';
	const SEQ_OPTION  = 'shopex_invoice_last_sequence';

	/**
	 * Hooks are registered once per request even if the class is instantiated
	 * several times (the REST controller creates throwaway instances).
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Upload directory for invoices (legacy, unused).
	 *
	 * @var string
	 */
	private $upload_dir = '';

	/**
	 * Constructor
	 */
	public function __construct() {
		if ( ! self::$hooked ) {
			self::$hooked = true;
			$this->init_hooks();
		}
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function init_hooks() {
		add_action( 'woocommerce_order_status_changed', [ $this, 'maybe_generate_invoice' ], 10, 3 );
		add_action( 'woocommerce_admin_order_data_after_order_details', [ $this, 'add_invoice_download_button' ] );
		add_filter( 'woocommerce_my_account_my_orders_actions', [ $this, 'add_customer_invoice_link' ], 10, 2 );

		// Customer emails: "View / print your invoice" link block.
		add_action( 'woocommerce_email_after_order_table', [ $this, 'email_invoice_link' ], 15, 4 );

		// Print view handlers (admin-post + AJAX).
		add_action( 'admin_post_shopex_print_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'admin_post_nopriv_shopex_print_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'wp_ajax_shopex_print_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'wp_ajax_nopriv_shopex_print_invoice', [ $this, 'handle_print_invoice' ] );

		// Backward compatibility handlers for legacy links / ajax calls.
		add_action( 'wp_ajax_shopex_admin_download_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'wp_ajax_shopex_download_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'template_redirect', [ $this, 'handle_customer_download_invoice' ] );
	}

	/**
	 * Register REST API routes (done in RestApiController).
	 */
	public function register_routes() {}

	/**
	 * Assign the invoice number when the order reaches a trigger status and
	 * auto-generation is on.
	 *
	 * @param int    $order_id   Order ID.
	 * @param string $old_status Old status.
	 * @param string $new_status New status.
	 */
	public function maybe_generate_invoice( $order_id, $old_status, $new_status ) {
		$settings = $this->get_settings();
		if ( empty( $settings['enabled'] ) || empty( $settings['invoice_auto_generate'] ) ) {
			return;
		}
		$triggers = array_map( [ $this, 'clean_status' ], (array) ( $settings['trigger_statuses'] ?? [ 'completed' ] ) );
		if ( ! in_array( $this->clean_status( $new_status ), $triggers, true ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$this->assign_invoice( $order );
		}
	}

	/**
	 * Generate invoice print URL for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 * @throws \Exception If order not found.
	 */
	public function generate_invoice( int $order_id ): string {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			throw new \Exception( 'Order not found' );
		}
		$this->assign_invoice( $order );
		return $this->get_invoice_print_url( $order_id );
	}

	/**
	 * Print view URL (nonce-protected; for admins and logged-in customers).
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public function get_invoice_print_url( int $order_id ): string {
		return add_query_arg( [
			'action'   => 'shopex_print_invoice',
			'order_id' => $order_id,
			'_wpnonce' => wp_create_nonce( 'download_invoice_' . $order_id ),
		], admin_url( 'admin-post.php' ) );
	}

	/**
	 * Signed, session-independent URL (used in customer emails / guests).
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public function get_signed_invoice_url( \WC_Order $order ): string {
		return add_query_arg( [
			'action'   => 'shopex_print_invoice',
			'order_id' => $order->get_id(),
			'key'      => $order->get_order_key(),
			'sig'      => $this->signature( $order ),
		], admin_url( 'admin-post.php' ) );
	}

	/**
	 * HMAC signature for an order.
	 */
	private function signature( \WC_Order $order ): string {
		return substr( hash_hmac( 'sha256', $order->get_id() . '|' . $order->get_order_key(), wp_salt( 'nonce' ) . 'shopex_invoice' ), 0, 32 );
	}

	/* ------------------------------------------------------------------
	 * Invoice numbering
	 * ------------------------------------------------------------------ */

	/**
	 * Assign a stable invoice number + date to an order (once).
	 *
	 * @param \WC_Order $order Order.
	 * @return string Invoice number.
	 */
	public function assign_invoice( \WC_Order $order ): string {
		$number = (string) $order->get_meta( self::META_NUMBER, true );
		if ( '' !== $number ) {
			return $number;
		}

		$seq    = $this->next_sequence();
		$number = $this->format_invoice_number( $seq );

		$date = $order->get_date_paid() ?: ( $order->get_date_completed() ?: $order->get_date_created() );
		$ts   = $date ? $date->getTimestamp() : time();

		$order->update_meta_data( self::META_NUMBER, $number );
		$order->update_meta_data( self::META_SEQ, $seq );
		if ( ! $order->get_meta( self::META_DATE, true ) ) {
			$order->update_meta_data( self::META_DATE, $ts );
		}
		$order->save();

		return $number;
	}

	/**
	 * Next sequence number (respects invoice_start_number).
	 */
	private function next_sequence(): int {
		global $wpdb;
		$settings = $this->get_settings();
		$start    = max( 1, (int) ( $settings['invoice_start_number'] ?? 1 ) );

		wp_cache_delete( self::SEQ_OPTION, 'options' );
		$last = get_option( self::SEQ_OPTION, null );
		if ( null === $last ) {
			add_option( self::SEQ_OPTION, $start - 1, '', 'no' );
			$last = $start - 1;
		}
		$next = max( (int) $last + 1, $start );

		// Atomic compare-and-set to avoid duplicate numbers on concurrent requests.
		$updated = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
			(string) $next,
			self::SEQ_OPTION,
			(string) $last
		) );
		wp_cache_delete( self::SEQ_OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		if ( ! $updated ) {
			// Someone else took $next; retry once with a fresh value.
			$last = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::SEQ_OPTION ) );
			$next = max( $last + 1, $start );
			update_option( self::SEQ_OPTION, $next, false );
		}
		return $next;
	}

	/**
	 * Preview of the next number without consuming it.
	 */
	public function peek_next_invoice_number(): string {
		$settings = $this->get_settings();
		$start    = max( 1, (int) ( $settings['invoice_start_number'] ?? 1 ) );
		$last     = (int) get_option( self::SEQ_OPTION, $start - 1 );
		return $this->format_invoice_number( max( $last + 1, $start ) );
	}

	/**
	 * Prefix + zero padded sequence.
	 */
	public function format_invoice_number( int $seq ): string {
		$settings = $this->get_settings();
		$prefix   = (string) ( $settings['invoice_number_prefix'] ?? 'INV-' );
		$padding  = min( 12, max( 0, (int) ( $settings['invoice_number_padding'] ?? 4 ) ) );
		return $prefix . str_pad( (string) $seq, $padding, '0', STR_PAD_LEFT );
	}

	/**
	 * Get (and assign if needed) the invoice number for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public function get_invoice_number( int $order_id ): string {
		$order = wc_get_order( $order_id );
		return $order ? $this->assign_invoice( $order ) : '';
	}

	/**
	 * Formatted invoice date for an order.
	 */
	public function get_invoice_date( \WC_Order $order ): string {
		$settings = $this->get_settings();
		$format   = ! empty( $settings['date_format'] ) ? $settings['date_format'] : get_option( 'date_format' );
		$ts       = (int) $order->get_meta( self::META_DATE, true );
		if ( $ts > 0 ) {
			return wp_date( $format, $ts );
		}
		$date = $order->get_date_paid() ?: ( $order->get_date_completed() ?: $order->get_date_created() );
		return $date ? wc_format_datetime( $date, $format ) : wp_date( $format );
	}

	/* ------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------ */

	/**
	 * Full data array for an order (settings + order + invoice identity).
	 */
	public function build_order_data( \WC_Order $order ): array {
		$settings = $this->get_settings();
		return array_merge( $settings, [
			'order'          => $order,
			'order_id'       => $order->get_id(),
			'invoice_number' => $this->assign_invoice( $order ),
			'invoice_date'   => $this->get_invoice_date( $order ),
		] );
	}

	/**
	 * Data for the settings preview: settings + server-side mock order.
	 *
	 * @param array $settings Settings (already merged with saved values).
	 * @param int   $count    Optional number of mock items.
	 * @return array
	 */
	public function build_preview_data( array $settings, int $count = 0 ): array {
		$this->load_renderer();
		$format = ! empty( $settings['date_format'] ) ? $settings['date_format'] : get_option( 'date_format' );
		$mock   = SHOPEX_InvoiceRenderer::mock_data( $count );

		$mock['order_date'] = wp_date( $format, time() - DAY_IN_SECONDS );
		$mock['paid_date']  = wp_date( $format );

		// Preview number reflects the (unsaved) prefix / padding from the request.
		$prefix  = (string) ( $settings['invoice_number_prefix'] ?? 'INV-' );
		$padding = min( 12, max( 0, (int) ( $settings['invoice_number_padding'] ?? 4 ) ) );
		$start   = max( 1, (int) ( $settings['invoice_start_number'] ?? 1 ) );
		$last    = (int) get_option( self::SEQ_OPTION, $start - 1 );

		return array_merge( $settings, $mock, [
			'invoice_number' => $prefix . str_pad( (string) max( $last + 1, $start ), $padding, '0', STR_PAD_LEFT ),
			'invoice_date'   => wp_date( $format ),
		] );
	}

	/**
	 * Invoice HTML for an order.
	 */
	private function get_invoice_html( int $order_id, bool $is_print_view = false ): string {
		$order    = wc_get_order( $order_id );
		$settings = $this->get_settings();
		return $this->get_template_html( $settings['template'] ?? 'minimal', $this->build_order_data( $order ), $is_print_view );
	}

	private function load_renderer() {
		if ( ! class_exists( __NAMESPACE__ . '\\SHOPEX_InvoiceRenderer' ) ) {
			require_once SHOPEX_PATH . 'inc/Modules/InvoiceRenderer.php';
		}
	}

	/**
	 * Render through the unified renderer. Pro templates are locked in the UI only.
	 */
	private function get_template_html( string $template, array $data, bool $is_print_view = false ): string {
		$this->load_renderer();
		$template = SHOPEX_InvoiceRenderer::sanitize_template( $template );
		return SHOPEX_InvoiceRenderer::render( $template, $data, $is_print_view );
	}

	/* ------------------------------------------------------------------
	 * Legacy file API (dynamic rendering – nothing is stored)
	 * ------------------------------------------------------------------ */

	public function get_invoice_path( int $order_id ): string {
		return '';
	}

	public function invoice_exists( int $order_id ): bool {
		return true;
	}

	public function delete_invoice( int $order_id ): bool {
		return true;
	}

	/* ------------------------------------------------------------------
	 * Access rules
	 * ------------------------------------------------------------------ */

	private function clean_status( $status ): string {
		return preg_replace( '/^wc-/', '', (string) $status );
	}

	/**
	 * Whether customers may see the invoice for this order status.
	 */
	public function customer_can_access( \WC_Order $order ): bool {
		$settings = $this->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return false;
		}
		$allowed = array_map( [ $this, 'clean_status' ], (array) ( $settings['customer_allowed_statuses'] ?? [ 'completed', 'processing' ] ) );
		return in_array( $order->get_status(), $allowed, true );
	}

	/**
	 * Admin order page button.
	 *
	 * @param \WC_Order $order Order object.
	 */
	public function add_invoice_download_button( $order ) {
		$settings = $this->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}
		$print_url = $this->get_invoice_print_url( $order->get_id() );
		$number    = (string) $order->get_meta( self::META_NUMBER, true );
		?>
		<div class="invoice-download-section" style="clear:both;margin-top:12px;padding:12px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:4px;">
			<h4 style="margin:0 0 8px 0;font-size:14px;"><?php esc_html_e( 'Invoice', 'shop-explorer' ); ?><?php echo $number ? ' <span style="font-weight:400;color:#64748b;">' . esc_html( $number ) . '</span>' : ''; ?></h4>
			<a href="<?php echo esc_url( $print_url ); ?>" class="button button-secondary" target="_blank" rel="noopener" title="<?php esc_attr_e( 'Opens the print view. Choose Save as PDF to download.', 'shop-explorer' ); ?>">
				<span class="dashicons dashicons-printer" style="margin-top:4px;vertical-align:middle;"></span>
				<?php esc_html_e( 'Print / Download Invoice', 'shop-explorer' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * My Account orders list action.
	 *
	 * @param array     $actions Order actions.
	 * @param \WC_Order $order   Order object.
	 * @return array
	 */
	public function add_customer_invoice_link( $actions, $order ) {
		$settings = $this->get_settings();
		if ( empty( $settings['customer_download_enabled'] ) || ! $this->customer_can_access( $order ) ) {
			return $actions;
		}
		$actions['download_invoice'] = [
			'url'  => $this->get_invoice_print_url( $order->get_id() ),
			'name' => __( 'Invoice', 'shop-explorer' ),
		];
		return $actions;
	}

	/**
	 * "View / print your invoice" block in customer emails.
	 *
	 * @param \WC_Order $order         Order.
	 * @param bool      $sent_to_admin Sent to admin.
	 * @param bool      $plain_text    Plain text email.
	 * @param mixed     $email         WC_Email instance.
	 */
	public function email_invoice_link( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( $sent_to_admin || ! $order instanceof \WC_Order ) {
			return;
		}
		$settings = $this->get_settings();
		if ( empty( $settings['invoice_attach_to_email'] ) || ! $this->customer_can_access( $order ) ) {
			return;
		}
		if ( is_object( $email ) && isset( $email->id ) && 0 !== strpos( (string) $email->id, 'customer_' ) ) {
			return;
		}

		$url   = $this->get_signed_invoice_url( $order );
		$label = __( 'View / print your invoice', 'shop-explorer' );

		if ( $plain_text ) {
			echo "\n" . esc_html( $label ) . ': ' . esc_url_raw( $url ) . "\n\n";
			return;
		}
		$color = sanitize_hex_color( $settings['color_primary'] ?? '' ) ?: '#0E9594';
		echo '<div style="margin:0 0 32px;padding:16px 18px;border:1px solid #e5e7eb;border-radius:8px;">';
		echo '<p style="margin:0 0 10px;font-weight:600;">' . esc_html__( 'Your invoice is ready', 'shop-explorer' ) . '</p>';
		echo '<a href="' . esc_url( $url ) . '" style="display:inline-block;padding:10px 18px;background:' . esc_attr( $color ) . ';color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;">' . esc_html( $label ) . '</a>';
		echo '<p style="margin:10px 0 0;font-size:12px;color:#6b7280;">' . esc_html__( 'Use "Save as PDF" in the print dialog to keep a copy.', 'shop-explorer' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Print view handler.
	 */
	public function handle_print_invoice() {
		$order_id = isset( $_REQUEST['order_id'] ) ? absint( $_REQUEST['order_id'] ) : 0;
		if ( ! $order_id ) {
			wp_die( esc_html__( 'Invalid order ID.', 'shop-explorer' ), 400 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Order not found.', 'shop-explorer' ), 404 );
		}

		$is_admin = current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );

		if ( ! $is_admin ) {
			$settings = $this->get_settings();
			$nonce    = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? ( $_REQUEST['nonce'] ?? '' ) ) );
			$user_id  = get_current_user_id();

			$valid_nonce = '' !== $nonce && (
				wp_verify_nonce( $nonce, 'download_invoice_' . $order_id ) ||
				wp_verify_nonce( $nonce, 'generate_invoice_' . $order_id ) ||
				wp_verify_nonce( $nonce, 'shopex_invoice_' . $order_id ) ||
				wp_verify_nonce( $nonce, 'shopex_print_nonce_action' )
			);
			$is_owner = $user_id && (int) $order->get_customer_id() === (int) $user_id;

			$key       = sanitize_text_field( wp_unslash( $_REQUEST['key'] ?? '' ) );
			$sig       = sanitize_text_field( wp_unslash( $_REQUEST['sig'] ?? '' ) );
			$valid_sig = '' !== $key && '' !== $sig && hash_equals( (string) $order->get_order_key(), $key ) && hash_equals( $this->signature( $order ), $sig );

			$allowed = false;
			if ( $is_owner && $valid_nonce && ! empty( $settings['customer_download_enabled'] ) ) {
				$allowed = true;
			} elseif ( $valid_sig && ( ! empty( $settings['customer_download_enabled'] ) || ! empty( $settings['invoice_attach_to_email'] ) ) ) {
				$allowed = true;
			}

			if ( ! $allowed ) {
				wp_die( esc_html__( 'You do not have permission to view this invoice.', 'shop-explorer' ), 403 );
			}
			if ( ! $this->customer_can_access( $order ) ) {
				wp_die( esc_html__( 'The invoice for this order is not available yet.', 'shop-explorer' ), 403 );
			}
		}

		$html = $this->get_invoice_html( $order_id, true );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fully escaped by the renderer.
		exit;
	}

	/**
	 * Legacy front-end handler.
	 */
	public function handle_customer_download_invoice() {
		if ( isset( $_GET['action'] ) && 'shopex_customer_download_invoice' === $_GET['action'] ) {
			$this->handle_print_invoice();
		}
	}

	/**
	 * Legacy admin AJAX handler.
	 */
	public function handle_admin_download_invoice() {
		$this->handle_print_invoice();
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	/**
	 * Get invoice settings (defaults + saved). UI keys are authoritative;
	 * legacy numbering keys are migrated once and kept as read aliases.
	 *
	 * @return array
	 */
	public function get_settings(): array {
		$defaults = [
			'enabled'                   => false,
			'template'                  => 'minimal',
			'trigger_statuses'          => [ 'completed' ],
			'invoice_start_number'      => 1,
			'date_format'               => get_option( 'date_format', 'F j, Y' ),
			'show_customer_notes'       => false,
			'customer_download_enabled' => true,
			'customer_allowed_statuses' => [ 'completed', 'processing' ],

			// Company details.
			'company_logo'              => '',
			'company_name'              => get_bloginfo( 'name' ),
			'company_tagline'           => '',
			'company_address'           => '',
			'company_city_region'       => '',
			'company_phone'             => '',
			'company_email'             => get_bloginfo( 'admin_email' ),
			'company_website'           => home_url(),
			'company_tax_id'            => '',

			// Colours.
			'color_primary'             => '#0E9594',
			'color_text'                => '#333333',
			'color_accent'              => '#F59E0B',

			// Invoice options.
			'invoice_auto_generate'     => false,
			'invoice_attach_to_email'   => false,
			'invoice_number_prefix'     => 'INV-',
			'invoice_number_padding'    => 4,
			'invoice_page_size'         => 'A4',

			// Show / hide sections.
			'show_company_logo'         => true,
			'show_tax_breakdown'        => true,
			'show_shipping_row'         => true,
			'show_discount_row'         => true,
			'show_payment_method'       => true,
			'show_order_number'         => true,
			'show_shipping_address'     => true,
			'show_payment_status'       => true,

			// Column toggles.
			'column_sku'                => true,
			'column_image'              => false,
			'column_attributes'         => false,
			'column_tax'                => false,
			'column_discount'           => false,

			// Legacy fields.
			'show_sku'                  => true,
			'show_quantity'             => true,
			'show_price'                => true,
			'show_tax'                  => true,
			'show_total'                => true,

			// Footer.
			'footer_text'               => 'Thank you for your business!',
			'legal_text'                => '',
		];

		$saved = get_option( 'shop_explorer_invoice_settings', [] );
		$saved = is_array( $saved ) ? $saved : [];

		// One-time migration of legacy numbering keys to the UI keys.
		$migrate = false;
		if ( ! array_key_exists( 'invoice_number_prefix', $saved ) && isset( $saved['invoice_prefix'] ) ) {
			$saved['invoice_number_prefix'] = $saved['invoice_prefix'];
			$migrate                        = true;
		}
		if ( ! array_key_exists( 'invoice_number_padding', $saved ) && isset( $saved['invoice_padding'] ) ) {
			$saved['invoice_number_padding'] = (int) $saved['invoice_padding'];
			$migrate                         = true;
		}
		if ( $migrate ) {
			update_option( 'shop_explorer_invoice_settings', $saved );
		}

		$settings = array_merge( $defaults, $saved );

		// Legacy read aliases (always mirror the authoritative UI keys).
		$settings['invoice_prefix']  = $settings['invoice_number_prefix'];
		$settings['invoice_padding'] = (int) $settings['invoice_number_padding'];

		return $settings;
	}

	/**
	 * Update invoice settings.
	 *
	 * @param array $settings Settings to update.
	 * @return bool
	 */
	public function update_settings( array $settings ): bool {
		try {
			$current = get_option( 'shop_explorer_invoice_settings', [] );
			$current = is_array( $current ) ? $current : [];
			// Never persist the read-only legacy aliases from a round-tripped payload.
			unset( $settings['invoice_prefix'], $settings['invoice_padding'] );
			if ( isset( $settings['template'] ) ) {
				$this->load_renderer();
				$settings['template'] = SHOPEX_InvoiceRenderer::sanitize_template( $settings['template'] );
			}
			$updated = array_merge( $this->get_settings(), $current, $settings );
			unset( $updated['invoice_prefix'], $updated['invoice_padding'] );
			update_option( 'shop_explorer_invoice_settings', $updated );
			return true;
		} catch ( \Exception $e ) {
			error_log( 'Invoice settings update failed: ' . $e->getMessage() );
			return false;
		}
	}

	/**
	 * Available templates (id, name, description, is_pro, tags).
	 *
	 * @return array
	 */
	public function get_available_templates(): array {
		$this->load_renderer();
		return SHOPEX_InvoiceRenderer::get_templates();
	}
}
