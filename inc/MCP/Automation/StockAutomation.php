<?php
/**
 * Optional stock automation driven by MCP settings (option shopex_mcp_settings).
 * Call StockAutomation::init() once on plugins_loaded/init.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Automation;

defined( 'ABSPATH' ) || exit;

class StockAutomation {

	public static function init(): void {
		add_action( 'woocommerce_low_stock', [ __CLASS__, 'on_low_stock' ] );
		add_action( 'woocommerce_no_stock', [ __CLASS__, 'on_no_stock' ] );
		add_action( 'woocommerce_product_set_stock_status', [ __CLASS__, 'on_status' ], 20, 3 );
		add_action( 'woocommerce_variation_set_stock_status', [ __CLASS__, 'on_status' ], 20, 3 );
	}

	public static function setting( string $key ): bool {
		$s = get_option( 'shopex_mcp_settings', [] );
		return is_array( $s ) && ! empty( $s[ $key ] );
	}

	private static function admin_email(): string {
		$to = get_option( 'woocommerce_stock_email_recipient' );
		return $to ? (string) $to : (string) get_option( 'admin_email' );
	}

	private static function send( string $to, string $subject, string $heading, string $html ): bool {
		if ( ! is_email( $to ) || ! function_exists( 'WC' ) ) {
			return false;
		}
		$body = WC()->mailer()->wrap_message( $heading, $html );
		return (bool) wc_mail( $to, $subject, $body );
	}

	private static function once( string $key ): bool {
		if ( get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		return true;
	}

	public static function on_low_stock( $product ): void {
		self::alert( $product, 'low' );
	}

	public static function on_no_stock( $product ): void {
		self::alert( $product, 'out' );
	}

	private static function alert( $product, string $type ): void {
		if ( ! $product instanceof \WC_Product || ! self::setting( 'auto_admin_stock_alerts' ) ) {
			return;
		}
		if ( ! self::once( 'shopex_mcp_alert_' . $type . '_' . $product->get_id() ) ) {
			return;
		}
		$label = 'out' === $type ? __( 'is out of stock', 'shop-explorer' ) : __( 'is low on stock', 'shop-explorer' );
		$name  = esc_html( $product->get_formatted_name() );
		$qty   = null === $product->get_stock_quantity() ? '' : ' (' . (int) $product->get_stock_quantity() . ')';
		self::send( self::admin_email(), sprintf( '[%s] %s %s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), wp_strip_all_tags( $product->get_name() ), $label ), __( 'Stock alert', 'shop-explorer' ), '<p>' . $name . ' ' . esc_html( $label ) . esc_html( $qty ) . '.</p>' );
	}

	public static function on_status( $product_id, $status, $product = null ): void {
		if ( 'instock' !== $status || ! self::setting( 'auto_back_in_stock_customers' ) ) {
			return;
		}
		self::notify_back_in_stock( (int) $product_id );
	}

	/**
	 * Email customers whose on-hold/backordered orders contain the product. Once per order.
	 *
	 * @return array{notified:int[],skipped:int,matched:int[]}
	 */
	public static function notify_back_in_stock( int $product_id, bool $dry_run = false ): array {
		$product = wc_get_product( $product_id );
		$res     = [ 'matched' => [], 'notified' => [], 'skipped' => 0 ];
		if ( ! $product ) {
			return $res;
		}
		$parent   = $product->get_parent_id() ?: $product_id;
		$statuses = array_values( array_intersect( [ 'on-hold', 'backordered' ], array_map( static fn( $s ) => str_replace( 'wc-', '', $s ), array_keys( wc_get_order_statuses() ) ) ) );
		$orders   = $statuses ? wc_get_orders( [ 'status' => $statuses, 'limit' => 200 ] ) : [];
		$flag     = '_shopex_mcp_bis_' . $product_id;
		foreach ( $orders as $o ) {
			$has = false;
			foreach ( $o->get_items() as $it ) {
				if ( (int) $it->get_product_id() === $parent || (int) $it->get_variation_id() === $product_id || (int) $it->get_product_id() === $product_id ) {
					$has = true;
					break;
				}
			}
			if ( ! $has ) {
				continue;
			}
			$res['matched'][] = $o->get_id();
			if ( $o->get_meta( $flag ) || ! is_email( $o->get_billing_email() ) ) {
				++$res['skipped'];
				continue;
			}
			if ( $dry_run ) {
				continue;
			}
			$html = '<p>' . sprintf( esc_html__( 'Good news: %s is back in stock. We will continue processing your order #%s.', 'shop-explorer' ), esc_html( $product->get_name() ), esc_html( $o->get_order_number() ) ) . '</p>';
			if ( self::send( $o->get_billing_email(), sprintf( __( '%s is back in stock', 'shop-explorer' ), wp_strip_all_tags( $product->get_name() ) ), __( 'Back in stock', 'shop-explorer' ), $html ) ) {
				$o->update_meta_data( $flag, time() );
				$o->save();
				$res['notified'][] = $o->get_id();
			}
		}
		return $res;
	}

	/** Send the admin low/out-of-stock digest now. */
	public static function send_admin_digest(): array {
		$b = \SHOPEXPLORER\MCP\Services\StoreStock::buckets( 100 );
		$li = static function ( array $rows ): string {
			$h = '';
			foreach ( $rows as $r ) {
				$h .= '<li>' . esc_html( $r['name'] ) . ( $r['sku'] ? ' (' . esc_html( $r['sku'] ) . ')' : '' ) . ( null !== $r['stock_qty'] ? ' - ' . (int) $r['stock_qty'] : '' ) . '</li>';
			}
			return $h ? '<ul>' . $h . '</ul>' : '<p>-</p>';
		};
		$html = '<h3>' . esc_html__( 'Out of stock', 'shop-explorer' ) . '</h3>' . $li( $b['out'] ) . '<h3>' . esc_html__( 'Low stock', 'shop-explorer' ) . '</h3>' . $li( $b['low'] );
		$sent = self::send( self::admin_email(), '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . __( 'Stock digest', 'shop-explorer' ), __( 'Stock digest', 'shop-explorer' ), $html );
		return [ 'sent' => $sent, 'recipient_configured' => true, 'counts' => $b['counts'] ];
	}
}
