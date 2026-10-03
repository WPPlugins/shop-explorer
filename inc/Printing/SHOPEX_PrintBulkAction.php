<?php
/**
 * Shop Explorer Bulk Printing Action.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Printing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_PrintBulkAction {

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		add_filter( 'bulk_actions-edit-shop_order', [ self::class, 'register_bulk_actions' ] );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', [ self::class, 'register_bulk_actions' ] );

		add_filter( 'handle_bulk_actions-edit-shop_order', [ self::class, 'handle_bulk_action' ], 10, 3 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', [ self::class, 'handle_bulk_action' ], 10, 3 );
	}

	/**
	 * Register bulk actions.
	 *
	 * @param array $actions
	 * @return array
	 */
	public static function register_bulk_actions( array $actions ): array {
		if ( current_user_can( 'se_print_documents' ) || current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) {
			$actions['shopex_bulk_print_order_sheet'] = __( 'Print Order Sheets', 'shop-explorer' );
			$actions['shopex_bulk_print_packing_slip'] = __( 'Print Packing Slips', 'shop-explorer' );
		}
		return $actions;
	}

	/**
	 * Handle bulk action submission.
	 *
	 * @param string $redirect_to
	 * @param string $action
	 * @param array $order_ids
	 * @return string
	 */
	public static function handle_bulk_action( $redirect_to, $action, $order_ids ) {
		if ( ! in_array( $action, [ 'shopex_bulk_print_order_sheet', 'shopex_bulk_print_packing_slip' ], true ) ) {
			return $redirect_to;
		}

		if ( ( ! current_user_can( 'se_print_documents' ) && ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) || empty( $order_ids ) ) {
			return $redirect_to;
		}

		$doc_type = 'shopex_bulk_print_packing_slip' === $action ? 'packing_slip' : 'order_sheet';
		$nonce = wp_create_nonce( SHOPEX_PrintController::NONCE_ACTION );

		$print_url = add_query_arg([
			'action'    => 'shopex_print_document',
			'doc_type'  => $doc_type,
			'order_ids' => implode( ',', array_map( 'absint', $order_ids ) ),
			'nonce'     => $nonce,
		], admin_url( 'admin-post.php' ) );

		wp_redirect( $print_url );
		exit;
	}
}
