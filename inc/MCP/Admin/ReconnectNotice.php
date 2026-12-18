<?php
/**
 * Admin notice shown once after the upgrade to token-based MCP sign-in.
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Tells administrators that previous AI connections were disconnected.
 *
 * @since 3.28.0
 */
class ReconnectNotice {

	const OPTION = 'shopex_mcp_reconnect_notice';
	const ACTION = 'shopex_mcp_dismiss_notice';

	/**
	 * Notices older than this are removed automatically.
	 */
	const MAX_AGE = 30 * DAY_IN_SECONDS;

	/**
	 * Hooks the notice and the dismiss handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_notices', [ __CLASS__, 'maybe_render' ] );
		add_action( 'admin_post_' . self::ACTION, [ __CLASS__, 'handle_dismiss' ] );
	}

	/**
	 * Whether the notice is pending. Removes it when older than 30 days.
	 *
	 * @return bool
	 */
	public static function is_active() {
		$since = get_option( self::OPTION, false );
		if ( false === $since ) {
			return false;
		}

		if ( time() - (int) $since > self::MAX_AGE ) {
			self::dismiss();
			return false;
		}

		return true;
	}

	/**
	 * Removes the notice.
	 *
	 * @return void
	 */
	public static function dismiss() {
		if ( false !== get_option( self::OPTION, false ) ) {
			delete_option( self::OPTION );
		}
	}

	/**
	 * Link to the MCP tab of Shop Explorer settings.
	 *
	 * @return string
	 */
	public static function settings_url() {
		return admin_url( 'admin.php?page=shop-explorer#/mcp' );
	}

	/**
	 * Prints the notice for administrators.
	 *
	 * @return void
	 */
	public static function maybe_render() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::is_active() ) {
			return;
		}

		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
		?>
		<div class="notice" style="border:1px solid #c3c4c7;background:#f0f6fc;">
			<p>
				<?php esc_html_e( 'Shop Explorer MCP now connects with secure sign-in. Your previous AI connections were disconnected for security. Reconnect in Shop Explorer → MCP.', 'shop-explorer' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::settings_url() ); ?>"><?php esc_html_e( 'Open MCP settings', 'shop-explorer' ); ?></a>
				<a class="button" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'shop-explorer' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * admin-post handler: nonce and capability checked, then redirects back.
	 *
	 * @return void
	 */
	public static function handle_dismiss() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'shop-explorer' ), '', [ 'response' => 403 ] );
		}

		check_admin_referer( self::ACTION );

		self::dismiss();

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}
}
