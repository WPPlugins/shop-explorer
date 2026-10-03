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
 * Generates and renders invoices for WooCommerce orders via browser-based print & PDF.
 * Supports 6 templates: 3 free (Minimal, Modern, Classic) + 3 PRO (Corporate, Premium, Elegant)
 *
 * @since 1.5.0
 */
class SHOPEX_InvoiceGenerator {

	/**
	 * Upload directory for invoices
	 *
	 * @var string
	 */
	private $upload_dir;

	/**
	 * Constructor
	 */
	public function __construct() {
		$upload_dir = wp_upload_dir();
		$this->upload_dir = $upload_dir['basedir'] . '/shop-explorer/invoices';

		// Initialize hooks
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function init_hooks() {
		// WooCommerce order status changed
		add_action( 'woocommerce_order_status_changed', [ $this, 'maybe_generate_invoice' ], 10, 3 );

		// Admin order page - add download button
		add_action( 'woocommerce_admin_order_data_after_order_details', [ $this, 'add_invoice_download_button' ] );

		// Customer My Account - add download link
		add_filter( 'woocommerce_my_account_my_orders_actions', [ $this, 'add_customer_invoice_link' ], 10, 2 );

		// Invoice print view handlers (both admin-post and AJAX)
		add_action( 'admin_post_shopex_print_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'admin_post_nopriv_shopex_print_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'wp_ajax_shopex_print_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'wp_ajax_nopriv_shopex_print_invoice', [ $this, 'handle_print_invoice' ] );

		// Backward compatibility handlers for legacy links / ajax calls
		add_action( 'wp_ajax_shopex_admin_download_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'wp_ajax_shopex_download_invoice', [ $this, 'handle_print_invoice' ] );
		add_action( 'template_redirect', [ $this, 'handle_customer_download_invoice' ] );
	}

	/**
	 * Register REST API routes
	 */
	public function register_routes() {
		// Routes will be registered in RestApiController
	}

	/**
	 * Maybe generate invoice when order status changes
	 *
	 * @param int    $order_id Order ID
	 * @param string $old_status Old status
	 * @param string $new_status New status
	 */
	public function maybe_generate_invoice( $order_id, $old_status, $new_status ) {
		// Invoices are rendered dynamically in the browser print view; no pre-generation required.
		return;
	}

	/**
	 * Generate invoice print URL for an order
	 *
	 * @param int $order_id Order ID
	 * @return string Print view URL
	 * @throws \Exception If order not found
	 */
	public function generate_invoice( int $order_id ): string {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			throw new \Exception( 'Order not found' );
		}

		return $this->get_invoice_print_url( $order_id );
	}

	/**
	 * Get print view URL for an order invoice
	 *
	 * @param int $order_id Order ID
	 * @return string Print view URL
	 */
	public function get_invoice_print_url( int $order_id ): string {
		$nonce = wp_create_nonce( 'download_invoice_' . $order_id );
		return add_query_arg( [
			'action'   => 'shopex_print_invoice',
			'order_id' => $order_id,
			'_wpnonce' => $nonce,
		], admin_url( 'admin-post.php' ) );
	}

	/**
	 * Get invoice HTML
	 *
	 * @param int  $order_id Order ID
	 * @param bool $is_print_view Whether rendering for browser print view
	 * @return string Invoice HTML
	 */
	private function get_invoice_html( int $order_id, bool $is_print_view = false ): string {
		$order    = wc_get_order( $order_id );
		$settings = $this->get_settings();

		$data = [
			'order'                => $order,
			'order_id'             => $order_id,
			'invoice_number'       => $this->get_invoice_number( $order_id ),
			'invoice_date'         => current_time( $settings['date_format'] ?? 'Y-m-d' ),
			
			// Company details
			'company_logo'         => $settings['company_logo'] ?? '',
			'company_name'         => $settings['company_name'] ?? get_bloginfo( 'name' ),
			'company_tagline'      => $settings['company_tagline'] ?? '',
			'company_address'      => $settings['company_address'] ?? '',
			'company_city_region'  => $settings['company_city_region'] ?? '',
			'company_phone'        => $settings['company_phone'] ?? '',
			'company_email'        => $settings['company_email'] ?? get_bloginfo( 'admin_email' ),
			'company_website'      => $settings['company_website'] ?? home_url(),
			'company_tax_id'       => $settings['company_tax_id'] ?? '',
			
			// Colors
			'color_primary'        => $settings['color_primary'] ?? '#0E9594',
			'color_text'           => $settings['color_text'] ?? '#333333',
			'color_accent'         => $settings['color_accent'] ?? '#F59E0B',
			
			// Show/Hide sections
			'show_company_logo'    => $settings['show_company_logo'] ?? true,
			'show_tax_breakdown'   => $settings['show_tax_breakdown'] ?? true,
			'show_shipping_row'    => $settings['show_shipping_row'] ?? true,
			'show_discount_row'    => $settings['show_discount_row'] ?? true,
			'show_customer_notes'  => $settings['show_customer_notes'] ?? false,
			'show_payment_method'  => $settings['show_payment_method'] ?? true,
			'show_order_number'    => $settings['show_order_number'] ?? true,
			
			// Column toggles
			'column_sku'           => $settings['column_sku'] ?? true,
			'column_image'         => $settings['column_image'] ?? false,
			'column_attributes'    => $settings['column_attributes'] ?? false,
			'column_tax'           => $settings['column_tax'] ?? false,
			'column_discount'      => $settings['column_discount'] ?? false,
			
			// Legacy fields
			'show_sku'             => $settings['show_sku'] ?? true,
			'show_tax'             => $settings['show_tax'] ?? true,
			
			// Footer
			'footer_text'          => $settings['footer_text'] ?? '',
			'legal_text'           => $settings['legal_text'] ?? '',
		];

		$template = $settings['template'] ?? 'minimal';
		return $this->get_template_html( $template, $data, $is_print_view );
	}

	/**
	 * Get template HTML using unified SHOPEX_InvoiceRenderer
	 *
	 * @param string $template Template name
	 * @param array  $data Template data
	 * @param bool   $is_print_view Whether rendering for browser print view
	 * @return string Template HTML
	 */
	private function get_template_html( string $template, array $data, bool $is_print_view = false ): string {
		require_once SHOPEX_PATH . 'inc/Modules/InvoiceRenderer.php';
		return \SHOPEXPLORER\Modules\SHOPEX_InvoiceRenderer::render( $template, $data, $is_print_view );
	}

	/**
	 * Get invoice number for an order
	 *
	 * @param int $order_id Order ID
	 * @return string Invoice number
	 */
	private function get_invoice_number( int $order_id ): string {
		$settings = $this->get_settings();
		$prefix   = $settings['invoice_prefix'] ?? 'INV-';
		$padding  = (int) ( $settings['invoice_padding'] ?? 5 );

		// Use year prefix + order ID with padding
		$year = gmdate( 'Y' );
		$number = str_pad( $order_id, $padding, '0', STR_PAD_LEFT );

		return $prefix . $year . '-' . $number;
	}

	/**
	 * Get invoice file path
	 *
	 * @param int $order_id Order ID
	 * @return string File path
	 */
	public function get_invoice_path( int $order_id ): string {
		return '';
	}

	/**
	 * Check if invoice exists (always true for dynamic rendering)
	 *
	 * @param int $order_id Order ID
	 * @return bool True if exists
	 */
	public function invoice_exists( int $order_id ): bool {
		return true;
	}

	/**
	 * Delete invoice
	 *
	 * @param int $order_id Order ID
	 * @return bool True on success
	 */
	public function delete_invoice( int $order_id ): bool {
		return true;
	}

	/**
	 * Delete all cached invoices
	 *
	 * @return int Number of invoices deleted
	 */
	private function delete_all_invoices(): int {
		return 0;
	}

	/**
	 * Ensure upload directory exists
	 *
	 * @return bool True on success
	 */
	private function ensure_upload_dir(): bool {
		return true;
	}

	/**
	 * Add invoice download button to admin order page
	 *
	 * @param \WC_Order $order Order object
	 */
	public function add_invoice_download_button( $order ) {
		$settings = $this->get_settings();

		if ( ! ( $settings['enabled'] ?? false ) ) {
			return;
		}

		$order_id  = $order->get_id();
		$print_url = $this->get_invoice_print_url( $order_id );

		?>
		<div class="invoice-download-section" style="margin-top: 12px; padding: 12px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 4px;">
			<h4 style="margin: 0 0 8px 0; font-size: 14px;"><?php esc_html_e( 'Invoice', 'shop-explorer' ); ?></h4>
			<a href="<?php echo esc_url( $print_url ); ?>" 
			   class="button button-secondary" target="_blank" title="<?php esc_attr_e( 'Opens print view — use browser Save as PDF', 'shop-explorer' ); ?>">
				<span class="dashicons dashicons-printer" style="margin-top: 4px; vertical-align: middle;"></span>
				<?php esc_html_e( 'Download Invoice PDF', 'shop-explorer' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * Add invoice download link to customer My Account orders
	 *
	 * @param array     $actions Order actions
	 * @param \WC_Order $order Order object
	 * @return array Modified actions
	 */
	public function add_customer_invoice_link( $actions, $order ) {
		$settings = $this->get_settings();

		// Check if invoices are enabled at all
		if ( ! ( $settings['enabled'] ?? false ) ) {
			return $actions;
		}

		// Check if customer download is enabled
		if ( ! ( $settings['customer_download_enabled'] ?? true ) ) {
			return $actions;
		}

		// Check if order status is in allowed list
		$allowed_statuses = $settings['customer_allowed_statuses'] ?? [ 'completed', 'processing' ];
		if ( ! in_array( $order->get_status(), $allowed_statuses, true ) ) {
			return $actions;
		}

		$order_id = $order->get_id();

		$actions['download_invoice'] = [
			'url'  => $this->get_invoice_print_url( $order_id ),
			'name' => __( 'Download Invoice', 'shop-explorer' ),
		];

		return $actions;
	}

	/**
	 * Handle print invoice request
	 */
	public function handle_print_invoice() {
		$order_id = isset( $_REQUEST['order_id'] ) ? absint( $_REQUEST['order_id'] ) : 0;
		if ( ! $order_id ) {
			wp_die( esc_html__( 'Invalid order ID.', 'shop-explorer' ), 400 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'shop-explorer' ), 404 );
		}

		// Security & permission verification
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? ( $_REQUEST['nonce'] ?? '' ) ) );

		$is_admin = current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
		$current_user_id = get_current_user_id();
		$is_customer = $current_user_id && ( $order->get_customer_id() === $current_user_id );

		$valid_nonce = false;
		if ( ! empty( $nonce ) ) {
			if ( wp_verify_nonce( $nonce, 'download_invoice_' . $order_id ) || 
			     wp_verify_nonce( $nonce, 'generate_invoice_' . $order_id ) || 
			     wp_verify_nonce( $nonce, 'shopex_invoice_' . $order_id ) ||
			     wp_verify_nonce( $nonce, 'shopex_print_nonce_action' ) ) {
				$valid_nonce = true;
			}
		}

		if ( $is_admin ) {
			// Admin authorized
		} elseif ( $is_customer && $valid_nonce ) {
			// Customer authorized with valid nonce
		} else {
			wp_die( esc_html__( 'You do not have permission to view this invoice.', 'shop-explorer' ), 403 );
		}

		// Render invoice HTML with print bar and auto-print trigger
		$html = $this->get_invoice_html( $order_id, true );

		header( 'Content-Type: text/html; charset=utf-8' );
		echo $html;
		exit;
	}

	/**
	 * Handle customer download invoice request via template_redirect
	 */
	public function handle_customer_download_invoice() {
		if ( isset( $_GET['action'] ) && 'shopex_customer_download_invoice' === $_GET['action'] ) {
			$this->handle_print_invoice();
		}
	}

	/**
	 * Handle admin download invoice request via AJAX
	 */
	public function handle_admin_download_invoice() {
		$this->handle_print_invoice();
	}

	/**
	 * Get invoice settings
	 *
	 * @return array Settings
	 */
	public function get_settings(): array {
		$defaults = [
			'enabled'                  => false,
			'template'                 => 'minimal',
			'trigger_statuses'         => [ 'completed' ],
			'invoice_prefix'           => 'INV-',
			'invoice_start_number'     => 1000,
			'invoice_padding'          => 5,
			'date_format'              => 'Y-m-d',
			'show_customer_notes'      => false,
			'customer_download_enabled' => true,
			'customer_allowed_statuses' => [ 'completed', 'processing' ],
			
			// Company details
			'company_logo'             => '',
			'company_name'             => get_bloginfo( 'name' ),
			'company_tagline'          => '',
			'company_address'          => '',
			'company_city_region'      => '',
			'company_phone'            => '',
			'company_email'            => get_bloginfo( 'admin_email' ),
			'company_website'          => home_url(),
			'company_tax_id'           => '',
			
			// Colors
			'color_primary'            => '#0E9594',
			'color_text'               => '#333333',
			'color_accent'             => '#F59E0B',
			
			// Invoice options
			'invoice_auto_generate'    => false,
			'invoice_attach_to_email'  => false,
			'invoice_number_prefix'    => 'INV-',
			'invoice_number_padding'   => 4,
			'invoice_page_size'        => 'A4',
			
			// Show/Hide sections
			'show_company_logo'        => true,
			'show_tax_breakdown'       => true,
			'show_shipping_row'        => true,
			'show_discount_row'        => true,
			'show_payment_method'      => true,
			'show_order_number'        => true,
			
			// Column toggles
			'column_sku'               => true,
			'column_image'             => false,
			'column_attributes'        => false,
			'column_tax'               => false,
			'column_discount'          => false,
			
			// Legacy fields
			'show_sku'                 => true,
			'show_quantity'            => true,
			'show_price'               => true,
			'show_tax'                 => true,
			'show_total'               => true,
			
			// Footer
			'footer_text'              => 'Thank you for your business!',
			'legal_text'               => '',
		];

		$settings = get_option( 'shop_explorer_invoice_settings', [] );
		return array_merge( $defaults, $settings );
	}

	/**
	 * Update invoice settings
	 *
	 * @param array $settings Settings to update
	 * @return bool Success
	 */
	public function update_settings( array $settings ): bool {
		try {
			$current = $this->get_settings();
			
			// Check if template changed - if so, delete all cached invoices
			if ( isset( $settings['template'] ) && $settings['template'] !== $current['template'] ) {
				$this->delete_all_invoices();
			}
			
			// Check if any visual settings changed that require regeneration
			$visual_keys = [
				'company_logo', 'company_name', 'company_tagline', 'company_address',
				'company_city_region', 'company_phone', 'company_email', 'company_website',
				'company_tax_id', 'color_primary', 'color_text', 'color_accent',
				'show_company_logo', 'show_tax_breakdown', 'show_shipping_row',
				'show_discount_row', 'show_customer_notes', 'show_payment_method',
				'show_order_number', 'column_sku', 'column_image', 'column_attributes',
				'column_tax', 'column_discount', 'footer_text', 'legal_text'
			];
			
			foreach ( $visual_keys as $key ) {
				if ( isset( $settings[ $key ] ) && $settings[ $key ] !== ( $current[ $key ] ?? null ) ) {
					$this->delete_all_invoices();
					break;
				}
			}
			
			$updated = array_merge( $current, $settings );
			$result = update_option( 'shop_explorer_invoice_settings', $updated );
			
			// update_option returns false if value is unchanged or error
			// We'll consider it success if no exception thrown
			return true;
		} catch ( \Exception $e ) {
			error_log( 'Invoice settings update failed: ' . $e->getMessage() );
			return false;
		}
	}

	/**
	 * Get available templates
	 *
	 * @return array Templates list
	 */
	public function get_available_templates(): array {
		return [
			[
				'id'          => 'minimal',
				'name'        => __( 'Minimal', 'shop-explorer' ),
				'description' => __( 'Clean white background with simple table layout', 'shop-explorer' ),
				'preview_url' => SHOPEX_URL . 'assets/invoices/minimal-preview.png',
			],
			[
				'id'          => 'modern',
				'name'        => __( 'Modern', 'shop-explorer' ),
				'description' => __( 'Gradient accents with rounded corners and modern typography', 'shop-explorer' ),
				'preview_url' => SHOPEX_URL . 'assets/invoices/modern-preview.png',
			],
			[
				'id'          => 'classic',
				'name'        => __( 'Classic', 'shop-explorer' ),
				'description' => __( 'Traditional invoice layout with professional borders', 'shop-explorer' ),
				'preview_url' => SHOPEX_URL . 'assets/invoices/classic-preview.png',
			],
			[
				'id'          => 'corporate',
				'name'        => __( 'Corporate', 'shop-explorer' ),
				'description' => __( 'Multi-column layout with executive styling', 'shop-explorer' ),
				'preview_url' => SHOPEX_URL . 'assets/invoices/corporate-preview.png',
			],
			[
				'id'          => 'premium',
				'name'        => __( 'Premium', 'shop-explorer' ),
				'description' => __( 'Luxury design with gold accents and premium paper texture', 'shop-explorer' ),
				'preview_url' => SHOPEX_URL . 'assets/invoices/premium-preview.png',
			],
			[
				'id'          => 'elegant',
				'name'        => __( 'Elegant', 'shop-explorer' ),
				'description' => __( 'Minimalist luxury with sophisticated typography', 'shop-explorer' ),
				'preview_url' => SHOPEX_URL . 'assets/invoices/elegant-preview.png',
			],
		];
	}
}
