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
 * Generates PDF invoices for WooCommerce orders using mPDF.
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

		// Handle customer download invoice action
		add_action( 'template_redirect', [ $this, 'handle_customer_download_invoice' ] );

		// Admin AJAX download handler
		add_action( 'wp_ajax_shopex_admin_download_invoice', [ $this, 'handle_admin_download_invoice' ] );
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
	 * @param string $old_status Old statusc
	 * @param string $new_status New status
	 */
	public function maybe_generate_invoice( $order_id, $old_status, $new_status ) {
		$settings = $this->get_settings();

		// Check if auto-generation is enabled
		if ( ! ( $settings['enabled'] ?? false ) ) {
			return;
		}

		// Check if new status is in trigger statuses
		$trigger_statuses = $settings['trigger_statuses'] ?? [ 'completed' ];
		if ( ! in_array( $new_status, $trigger_statuses, true ) ) {
			return;
		}

		// Generate invoice
		try {
			$this->generate_invoice( $order_id );
		} catch ( \Exception $e ) {
			error_log( 'Shop Explorer - Invoice Generation Error: ' . $e->getMessage() );
		}
	}

	/**
	 * Generate PDF invoice for an order
	 *
	 * @param int $order_id Order ID
	 * @return string PDF file path
	 * @throws \Exception If generation fails
	 */
	public function generate_invoice( int $order_id ): string {
		// Check if invoice already exists
		if ( $this->invoice_exists( $order_id ) ) {
			return $this->get_invoice_path( $order_id );
		}

		// Get order
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			throw new \Exception( 'Order not found' );
		}

		// Check if mPDF is available
		if ( ! class_exists( '\\Mpdf\\Mpdf' ) ) {
			throw new \Exception( 'mPDF library not found. Please run: composer require mpdf/mpdf' );
		}

		// Get invoice HTML
		$html = $this->get_invoice_html( $order_id );

		// Get page size from settings
		$settings = $this->get_settings();
		$page_size = $settings['invoice_page_size'] ?? 'A4';

		// Initialize mPDF
		$mpdf = new \Mpdf\Mpdf( [
			'format'       => $page_size,
			'margin_left'  => 15,
			'margin_right' => 15,
			'margin_top'   => 20,
			'margin_bottom' => 20,
		] );

		// Write HTML to PDF
		$mpdf->WriteHTML( $html );

		// Ensure upload directory exists
		$this->ensure_upload_dir();

		// Save to file
		$file_path = $this->get_invoice_path( $order_id );
		$mpdf->Output( $file_path, \Mpdf\Output\Destination::FILE );

		return $file_path;
	}

	/**
	 * Get invoice HTML
	 *
	 * @param int $order_id Order ID
	 * @return string Invoice HTML
	 */
	private function get_invoice_html( int $order_id ): string {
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
		return $this->get_template_html( $template, $data );
	}

	/**
	 * Get template HTML
	 *
	 * @param string $template Template name
	 * @param array  $data Template data
	 * @return string Template HTML
	 */
	private function get_template_html( string $template, array $data ): string {
		$extra_templates = [ 'corporate', 'premium', 'elegant' ];
		
		// Check if this is a pro template
		if ( in_array( $template, $extra_templates, true ) ) {
			// Check if PRO plugin is active
			$db_manager = new \SHOPEXPLORER\Database\DatabaseManager();
			$is_pro = $db_manager->is_pro_active();
			
			if ( $is_pro && defined( 'SHOPEX_PRO_PATH' ) ) {
				// Load template from others plugin. 
				$pro_template_file = SHOPEX_PRO_PATH . 'inc/templates/invoice-' . $template . '.php';
				
				if ( file_exists( $pro_template_file ) ) {
					ob_start();
					include $pro_template_file;
					return ob_get_clean();
				}
			}
			
			// Pro not active or template not found - fallback to free template
			$template = 'minimal';
		}
		
		// Load free template from free plugin directory
		$template_file = SHOPEX_PATH . 'inc/templates/invoice-' . $template . '.php';

		if ( ! file_exists( $template_file ) ) {
			$template_file = SHOPEX_PATH . 'inc/templates/invoice-minimal.php';
		}

		ob_start();
		include $template_file;
		return ob_get_clean();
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
		$year  = gmdate( 'Y' );
		$month = gmdate( 'm' );

		return $this->upload_dir . "/{$year}/{$month}/invoice-{$order_id}.pdf";
	}

	/**
	 * Check if invoice exists
	 *
	 * @param int $order_id Order ID
	 * @return bool True if exists
	 */
	public function invoice_exists( int $order_id ): bool {
		return file_exists( $this->get_invoice_path( $order_id ) );
	}

	/**
	 * Delete invoice
	 *
	 * @param int $order_id Order ID
	 * @return bool True on success
	 */
	public function delete_invoice( int $order_id ): bool {
		$file_path = $this->get_invoice_path( $order_id );
		if ( file_exists( $file_path ) ) {
			return unlink( $file_path );
		}
		return false;
	}

	/**
	 * Delete all cached invoices
	 * Called when settings change that affect invoice appearance
	 *
	 * @return int Number of invoices deleted
	 */
	private function delete_all_invoices(): int {
		$deleted = 0;
		
		// Delete all invoice files in the upload directory
		if ( file_exists( $this->upload_dir ) ) {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $this->upload_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST
			);
			
			foreach ( $iterator as $file ) {
				if ( $file->isFile() && $file->getExtension() === 'pdf' ) {
					if ( unlink( $file->getRealPath() ) ) {
						$deleted++;
					}
				}
			}
		}
		
		return $deleted;
	}

	/**
	 * Ensure upload directory exists
	 *
	 * @return bool True on success
	 */
	private function ensure_upload_dir(): bool {
		$year  = gmdate( 'Y' );
		$month = gmdate( 'm' );
		$dir   = $this->upload_dir . "/{$year}/{$month}";

		if ( ! file_exists( $dir ) ) {
			return wp_mkdir_p( $dir );
		}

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

		$order_id = $order->get_id();
		$exists   = $this->invoice_exists( $order_id );

		?>
		<div class="invoice-download-section" style="margin-top: 12px; padding: 12px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 4px;">
			<h4 style="margin: 0 0 8px 0; font-size: 14px;"><?php esc_html_e( 'Invoice', 'shop-explorer' ); ?></h4>
			<?php if ( $exists ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=shopex_download_invoice&order_id=' . $order_id . '&_wpnonce=' . wp_create_nonce( 'download_invoice_' . $order_id ) ) ); ?>" 
				   class="button button-secondary" target="_blank">
					<?php esc_html_e( 'Download Invoice PDF', 'shop-explorer' ); ?>
				</a>
				<a href="#" class="button button-secondary" onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to regenerate the invoice?', 'shop-explorer' ); ?>');">
					<?php esc_html_e( 'Regenerate Invoice', 'shop-explorer' ); ?>
				</a>
			<?php else : ?>
				<a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=shopex_generate_invoice&order_id=' . $order_id . '&_wpnonce=' . wp_create_nonce( 'generate_invoice_' . $order_id ) ) ); ?>" 
				   class="button button-primary">
					<?php esc_html_e( 'Generate Invoice', 'shop-explorer' ); ?>
				</a>
			<?php endif; ?>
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

		// ALWAYS show download link - invoice will be generated on-demand if it doesn't exist
		// This ensures customers can always download their invoice for eligible orders
		$actions['download_invoice'] = [
			'url'  => wp_nonce_url( 
				add_query_arg( [ 'action' => 'shopex_customer_download_invoice', 'order_id' => $order_id ], home_url() ),
				'download_invoice_' . $order_id
			),
			'name' => __( 'Download Invoice', 'shop-explorer' ),
		];

		return $actions;
	}

	/**
	 * Handle customer download invoice request
	 */
	public function handle_customer_download_invoice() {
		// Check if this is a download invoice request
		if ( ! isset( $_GET['action'] ) || 'shopex_customer_download_invoice' !== $_GET['action'] ) {
			return;
		}

		// Get order ID
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		if ( ! $order_id ) {
			wp_die( __( 'Invalid order ID.', 'shop-explorer' ) );
		}

		// Verify nonce
		if ( ! wp_verify_nonce( $_GET['_wpnonce'], 'download_invoice_' . $order_id ) ) {
			wp_die( __( 'Security check failed.', 'shop-explorer' ) );
		}

		// Get order
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( __( 'Order not found.', 'shop-explorer' ) );
		}

		// Check if current user can download this invoice
		$current_user = wp_get_current_user();
		if ( ! $current_user->ID || $order->get_customer_id() !== $current_user->ID ) {
			wp_die( __( 'You do not have permission to download this invoice.', 'shop-explorer' ) );
		}

		// Generate invoice if it doesn't exist
		// If it exists, use the cached version (don't regenerate every time)
		if ( ! $this->invoice_exists( $order_id ) ) {
			try {
				$this->generate_invoice( $order_id );
			} catch ( \Exception $e ) {
				wp_die( __( 'Invoice could not be generated: ', 'shop-explorer' ) . $e->getMessage() );
			}
		}

		// Get invoice file path
		$file_path = $this->get_invoice_path( $order_id );
		
		if ( ! file_exists( $file_path ) ) {
			wp_die( __( 'Invoice file not found.', 'shop-explorer' ) );
		}

		// Send file to browser
		$filename = 'invoice-' . $order->get_order_number() . '.pdf';
		
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $file_path ) );
		header( 'Cache-Control: private, max-age=0, must-revalidate' );
		header( 'Pragma: public' );
		
		readfile( $file_path );
		exit;
	}

	/**
	 * Handle admin download invoice request via AJAX
	 */
	public function handle_admin_download_invoice() {
		// Check if user has permission
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( __( 'You do not have permission to download invoices.', 'shop-explorer' ) );
		}

		// Get order ID
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		if ( ! $order_id ) {
			wp_die( __( 'Invalid order ID.', 'shop-explorer' ) );
		}

		// Get order
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( __( 'Order not found.', 'shop-explorer' ) );
		}

		// Generate invoice if it doesn't exist
		if ( ! $this->invoice_exists( $order_id ) ) {
			try {
				$this->generate_invoice( $order_id );
			} catch ( \Exception $e ) {
				wp_die( __( 'Invoice could not be generated: ', 'shop-explorer' ) . $e->getMessage() );
			}
		}

		// Get invoice file path
		$file_path = $this->get_invoice_path( $order_id );
		
		if ( ! file_exists( $file_path ) ) {
			wp_die( __( 'Invoice file not found.', 'shop-explorer' ) );
		}

		// Send file to browser
		$filename = 'invoice-' . $order->get_order_number() . '.pdf';
		
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $file_path ) );
		header( 'Cache-Control: private, max-age=0, must-revalidate' );
		header( 'Pragma: public' );
		
		readfile( $file_path );
		exit;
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
		// Check if PRO version is active using the same method as the rest of the plugin
		$db_manager = new \SHOPEXPLORER\Database\DatabaseManager();
		$is_pro = $db_manager->is_pro_active();

		return [
			[
				'id'          => 'minimal',
				'name'        => __( 'Minimal', 'shop-explorer' ),
				'description' => __( 'Clean white background with simple table layout', 'shop-explorer' ),
				'is_pro'      => false,
				'preview_url' => SHOPEX_URL . 'assets/invoices/minimal-preview.png',
			],
			[
				'id'          => 'modern',
				'name'        => __( 'Modern', 'shop-explorer' ),
				'description' => __( 'Gradient accents with rounded corners and modern typography', 'shop-explorer' ),
				'is_pro'      => false,
				'preview_url' => SHOPEX_URL . 'assets/invoices/modern-preview.png',
			],
			[
				'id'          => 'classic',
				'name'        => __( 'Classic', 'shop-explorer' ),
				'description' => __( 'Traditional invoice layout with professional borders', 'shop-explorer' ),
				'is_pro'      => false,
				'preview_url' => SHOPEX_URL . 'assets/invoices/classic-preview.png',
			],
			[
				'id'          => 'corporate',
				'name'        => __( 'Corporate', 'shop-explorer' ),
				'description' => __( 'Multi-column layout with executive styling', 'shop-explorer' ),
				'is_pro'      => true,
				'locked'      => ! $is_pro,
				'preview_url' => SHOPEX_URL . 'assets/invoices/corporate-preview.png',
			],
			[
				'id'          => 'premium',
				'name'        => __( 'Premium', 'shop-explorer' ),
				'description' => __( 'Luxury design with gold accents and premium paper texture', 'shop-explorer' ),
				'is_pro'      => true,
				'locked'      => ! $is_pro,
				'preview_url' => SHOPEX_URL . 'assets/invoices/premium-preview.png',
			],
			[
				'id'          => 'elegant',
				'name'        => __( 'Elegant', 'shop-explorer' ),
				'description' => __( 'Minimalist luxury with sophisticated typography', 'shop-explorer' ),
				'is_pro'      => true,
				'locked'      => ! $is_pro,
				'preview_url' => SHOPEX_URL . 'assets/invoices/elegant-preview.png',
			],
		];
	}
}
