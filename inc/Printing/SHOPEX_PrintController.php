<?php
/**
 * Shop Explorer Print Controller.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Printing;

use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_PrintController {

	/**
	 * Nonce action.
	 */
	public const NONCE_ACTION = 'shopex_print_nonce_action';

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		// Single order action buttons (HPOS & Legacy)
		add_action( 'woocommerce_order_actions', [ self::class, 'add_order_actions' ] );
		add_action( 'woocommerce_order_action_shopex_print_order_sheet', [ self::class, 'handle_single_action_print_sheet' ] );
		add_action( 'woocommerce_order_action_shopex_print_packing_slip', [ self::class, 'handle_single_action_print_slip' ] );

		// Print buttons in order meta side box
		add_action( 'add_meta_boxes', [ self::class, 'register_print_meta_box' ], 25, 2 );

		// AJAX and Admin Post handlers for print window
		add_action( 'wp_ajax_shopex_print_document', [ self::class, 'handle_print_request' ] );
		add_action( 'admin_post_shopex_print_document', [ self::class, 'handle_print_request' ] );

		// REST: server-rendered live preview + template list (overrides the legacy preview route).
		add_action( 'rest_api_init', [ self::class, 'register_rest_routes' ], 99 );
	}

	/**
	 * Register print preview / template REST routes.
	 */
	public static function register_rest_routes(): void {
		register_rest_route( 'shop-explorer/v1', '/print/preview', [
			'methods'             => 'POST',
			'callback'            => [ self::class, 'rest_preview' ],
			'permission_callback' => [ self::class, 'can_print' ],
		], true );

		register_rest_route( 'shop-explorer/v1', '/print/templates', [
			'methods'             => 'GET',
			'callback'            => [ self::class, 'rest_templates' ],
			'permission_callback' => [ self::class, 'can_print' ],
		] );
	}

	/**
	 * Permission: print capability or WooCommerce manager.
	 */
	public static function can_print(): bool {
		return current_user_can( 'se_print_documents' ) || current_user_can( 'manage_woocommerce' );
	}

	/**
	 * GET /print/templates
	 */
	public static function rest_templates() {
		return rest_ensure_response( [
			'success'   => true,
			'templates' => array_values( SHOPEX_DocumentRenderer::templates() ),
		] );
	}

	/**
	 * POST /print/preview
	 * Body: { settings?: {...unsaved form state}, doc_type, templates?: [ids], order_id? }
	 * Returns { success, html } or, with templates, { success, previews: {id: html} }.
	 *
	 * @param \WP_REST_Request $request
	 */
	public static function rest_preview( $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : [];

		$saved    = get_option( 'shopex_print_settings', [] );
		$saved    = is_array( $saved ) ? $saved : [];
		// Legacy callers posted the settings at the top level.
		$incoming = isset( $params['settings'] ) && is_array( $params['settings'] ) ? $params['settings'] : $params;
		unset( $incoming['doc_type'], $incoming['templates'], $incoming['order_id'] );
		$settings = array_merge( $saved, $incoming );

		$doc_type = sanitize_key( $params['doc_type'] ?? 'order_sheet' );
		if ( ! in_array( $doc_type, [ 'order_sheet', 'packing_slip' ], true ) ) {
			$doc_type = 'order_sheet';
		}

		$order    = [];
		$order_id = absint( $params['order_id'] ?? 0 );
		if ( $order_id && function_exists( 'wc_get_order' ) ) {
			$found = wc_get_order( $order_id );
			if ( $found instanceof \WC_Order ) {
				$order = $found;
			}
		}

		if ( ! empty( $params['templates'] ) && is_array( $params['templates'] ) ) {
			$valid    = SHOPEX_DocumentRenderer::templates();
			$previews = [];
			foreach ( array_slice( $params['templates'], 0, 12 ) as $tpl ) {
				$tpl = sanitize_key( (string) $tpl );
				if ( isset( $valid[ $tpl ] ) ) {
					$previews[ $tpl ] = SHOPEX_DocumentRenderer::render( $doc_type, $order, array_merge( $settings, [ 'print_template' => $tpl ] ), true, 'embed' );
				}
			}
			return rest_ensure_response( [ 'success' => true, 'previews' => $previews ] );
		}

		return rest_ensure_response( [
			'success' => true,
			'html'    => SHOPEX_DocumentRenderer::render( $doc_type, $order, $settings, true, 'embed' ),
		] );
	}

	/**
	 * Add print actions to WooCommerce Order Actions dropdown.
	 *
	 * @param array $actions
	 * @return array
	 */
	public static function add_order_actions( array $actions ): array {
		if ( current_user_can( 'se_print_documents' ) || current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) {
			$actions['shopex_print_order_sheet'] = __( 'Print Order Sheet', 'shop-explorer' );
			$actions['shopex_print_packing_slip'] = __( 'Print Packing Slip', 'shop-explorer' );
		}
		return $actions;
	}

	/**
	 * Handle native WC order action for Order Sheet.
	 *
	 * @param WC_Order $order
	 */
	public static function handle_single_action_print_sheet( $order ): void {
		self::redirect_to_print( $order->get_id(), 'order_sheet' );
	}

	/**
	 * Handle native WC order action for Packing Slip.
	 *
	 * @param WC_Order $order
	 */
	public static function handle_single_action_print_slip( $order ): void {
		self::redirect_to_print( $order->get_id(), 'packing_slip' );
	}

	/**
	 * Helper to redirect to print window.
	 *
	 * @param int $order_id
	 * @param string $doc_type
	 */
	private static function redirect_to_print( int $order_id, string $doc_type ): void {
		$nonce = wp_create_nonce( self::NONCE_ACTION );
		$url = add_query_arg([
			'action'   => 'shopex_print_document',
			'doc_type' => $doc_type,
			'order_ids' => $order_id,
			'nonce'    => $nonce,
		], admin_url( 'admin-post.php' ) );

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Register print buttons metabox on Order details screen.
	 *
	 * @param string $post_type_or_screen
	 * @param mixed $post_or_order
	 */
	public static function register_print_meta_box( $post_type_or_screen, $post_or_order = null ): void {
		if ( ! current_user_can( 'se_print_documents' ) && ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen_ids = [ 'shop_order', 'woocommerce_page_wc-orders' ];
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = wc_get_page_screen_id( 'shop_order' );
			if ( $hpos_screen && ! in_array( $hpos_screen, $screen_ids, true ) ) {
				$screen_ids[] = $hpos_screen;
			}
		}

		foreach ( $screen_ids as $screen ) {
			add_meta_box(
				'shopex_order_print_card',
				__( 'Order Printing', 'shop-explorer' ),
				[ self::class, 'render_print_meta_box' ],
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render print buttons metabox.
	 *
	 * @param mixed $post_or_order
	 */
	public static function render_print_meta_box( $post_or_order ): void {
		$order_id = 0;
		if ( $post_or_order instanceof WC_Order ) {
			$order_id = $post_or_order->get_id();
		} elseif ( is_numeric( $post_or_order ) ) {
			$order_id = absint( $post_or_order );
		} elseif ( is_object( $post_or_order ) && isset( $post_or_order->ID ) ) {
			$order_id = absint( $post_or_order->ID );
		}

		if ( ! $order_id ) {
			return;
		}

		$nonce = wp_create_nonce( self::NONCE_ACTION );
		$sheet_url = add_query_arg([
			'action'   => 'shopex_print_document',
			'doc_type' => 'order_sheet',
			'order_ids' => $order_id,
			'nonce'    => $nonce,
		], admin_url( 'admin-post.php' ) );

		$slip_url = add_query_arg([
			'action'   => 'shopex_print_document',
			'doc_type' => 'packing_slip',
			'order_ids' => $order_id,
			'nonce'    => $nonce,
		], admin_url( 'admin-post.php' ) );

		?>
		<div class="shopex-print-metabox-actions">
			<a href="<?php echo esc_url( $sheet_url ); ?>" class="button button-secondary shopex-print-btn-sheet" target="_blank" rel="noopener noreferrer">
				<span class="dashicons dashicons-clipboard"></span>
				<?php esc_html_e( 'Print Order Sheet', 'shop-explorer' ); ?>
			</a>
			<a href="<?php echo esc_url( $slip_url ); ?>" class="button button-primary shopex-print-btn-slip" target="_blank" rel="noopener noreferrer">
				<span class="dashicons dashicons-media-document"></span>
				<?php esc_html_e( 'Print Packing Slip', 'shop-explorer' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * Handle print request and output the print document HTML.
	 */
	public static function handle_print_request(): void {
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Security check failed.', 'shop-explorer' ), 403 );
		}

		if ( ! current_user_can( 'se_print_documents' ) && ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'shop-explorer' ), 403 );
		}

		$doc_type = sanitize_key( wp_unslash( $_REQUEST['doc_type'] ?? 'order_sheet' ) );
		if ( ! in_array( $doc_type, [ 'order_sheet', 'packing_slip' ], true ) ) {
			$doc_type = 'order_sheet';
		}

		$raw_ids = $_REQUEST['order_ids'] ?? [];
		if ( is_string( $raw_ids ) ) {
			$raw_ids = explode( ',', $raw_ids );
		}
		$order_ids = array_filter( array_map( 'absint', (array) $raw_ids ) );

		if ( empty( $order_ids ) ) {
			wp_die( esc_html__( 'No valid orders specified for printing.', 'shop-explorer' ), 400 );
		}

		$settings = get_option( 'shopex_print_settings', [] );
		$settings = is_array( $settings ) ? $settings : [];
		$sheets_html = '';

		foreach ( $order_ids as $id ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
			if ( ! $order ) {
				continue;
			}
			$sheets_html .= SHOPEX_DocumentRenderer::render( $doc_type, $order, $settings, false );
		}

		if ( empty( $sheets_html ) ) {
			wp_die( esc_html__( 'No orders could be loaded.', 'shop-explorer' ), 404 );
		}

		$title = 'packing_slip' === $doc_type ? __( 'Packing Slips', 'shop-explorer' ) : __( 'Order Sheets', 'shop-explorer' );
		$paper_size = $settings['paper_size'] ?? 'A4';

		header( 'Content-Type: text/html; charset=utf-8' );
		nocache_headers();
		echo SHOPEX_DocumentRenderer::wrap_html_document( $title, $sheets_html, (string) $paper_size, $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in renderer.
		exit;
	}
}
