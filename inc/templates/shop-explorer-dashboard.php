<?php
/**
 * Template Name: Shop Explorer Dashboard
 *
 * Full-screen frontend dashboard & login template with theme isolation (R4.1)
 * and no-flash appearance initialization (A3.4).
 *
 * @package ShopExplorer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$se_error_message = '';
if ( isset( $_POST['se_login_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['se_login_nonce'] ) ), 'se_login_action' ) ) {
	if ( isset( $_POST['log'], $_POST['pwd'] ) ) {
		$se_creds = [
			'user_login'    => sanitize_user( wp_unslash( $_POST['log'] ) ),
			'user_password' => sanitize_text_field( wp_unslash( $_POST['pwd'] ) ),
			'remember'      => isset( $_POST['rememberme'] ),
		];

		$se_user = wp_signon( $se_creds, false );

		if ( is_wp_error( $se_user ) ) {
			$se_error_message = $se_user->get_error_message();
		} else {
			$redirect_target = home_url( '/shop-explorer-dashboard' );
			if ( ! empty( $_POST['redirect_to'] ) ) {
				$redirect_target = esc_url_raw( wp_unslash( $_POST['redirect_to'] ) );
			}
			wp_safe_redirect( $redirect_target );
			exit;
		}
	}
}

$se_appearance = class_exists( '\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry' )
	? \SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::get_resolved_appearance()
	: [
		'mode'           => 'light',
		'dark_theme'     => 'midnight',
		'color'          => 'teal',
		'custom_color'   => '#0E9594',
		'layout'         => 'modern',
		'logo_light_url' => '',
		'logo_dark_url'  => '',
		'brand_name'     => 'Shop Explorer',
	];
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> data-se-mode="<?php echo esc_attr( 'dark' === ( $se_appearance['mode'] ?? 'light' ) ? 'dark' : 'light' ); ?>" data-se-dark="<?php echo esc_attr( $se_appearance['dark_theme'] ?? 'midnight' ); ?>" data-se-color="<?php echo esc_attr( $se_appearance['color'] ?? 'teal' ); ?>" data-se-layout="<?php echo esc_attr( $se_appearance['layout'] ?? 'modern' ); ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<?php
	if ( class_exists( '\SHOPEXPLORER\Core\SHOPEX_ThemeHeadScript' ) ) {
		\SHOPEXPLORER\Core\SHOPEX_ThemeHeadScript::print_inline_script();
	}
	wp_head();
	?>
</head>
<body <?php body_class( 'se-app' ); ?>>
	<?php
	if ( is_user_logged_in() ) {
		$se_user_obj       = wp_get_current_user();
		$se_has_permission = false;

		if ( ! class_exists( 'SHOPEXPLORER\\Modules\\SHOPEX_RoleManager' ) ) {
			require_once SHOPEX_PATH . 'inc/Modules/RoleManager.php';
		}
		$role_manager = new \SHOPEXPLORER\Modules\SHOPEX_RoleManager();

		if ( $role_manager->user_can_access_frontend( $se_user_obj->ID ) ) {
			$se_has_permission = true;
		}

		$se_legacy_roles = [ 'administrator', 'shop_manager', 'editor' ];
		foreach ( $se_legacy_roles as $se_check_role ) {
			if ( in_array( $se_check_role, $se_user_obj->roles, true ) ) {
				$se_has_permission = true;
				break;
			}
		}

		if ( ! $se_has_permission ) {
			echo '<div class="se-root shop-explorer-login-form-wrapper"><div class="shop-explorer-login-form"><div class="error-message">';
			echo esc_html__( "You don't have permission to access this page.", 'shop-explorer' );
			echo '</div></div></div>';
			wp_footer();
			echo '</body></html>';
			return;
		}
		?>
		<div id="shopexplore_dashboard" class="se-root"></div>
		<?php
	} else {
		$se_brand_name = $se_appearance['brand_name'] ?? 'Shop Explorer';
		$se_logo_light = $se_appearance['logo_light_url'] ?? '';
		$se_logo_dark  = ! empty( $se_appearance['logo_dark_url'] ) ? $se_appearance['logo_dark_url'] : $se_logo_light;
		?>
		<div class="se-root shop-explorer-login-form-wrapper">
			<div class="shop-explorer-login-form">
				<div class="se-login-brand">
					<?php if ( $se_logo_light ) : ?>
						<img src="<?php echo esc_url( $se_logo_light ); ?>" alt="<?php echo esc_attr( $se_brand_name ); ?>" class="se-login-logo se-logo-light">
						<img src="<?php echo esc_url( $se_logo_dark ); ?>" alt="<?php echo esc_attr( $se_brand_name ); ?>" class="se-login-logo se-logo-dark">
					<?php else : ?>
						<div class="se-login-brand-badge"><?php echo esc_html( strtoupper( substr( $se_brand_name, 0, 1 ) ) ); ?></div>
						<div class="se-login-brand-name"><?php echo esc_html( $se_brand_name ); ?></div>
					<?php endif; ?>
				</div>
				<h2><?php echo esc_html__( 'Sign in to your dashboard', 'shop-explorer' ); ?></h2>
				<?php
				if ( $se_error_message ) {
					echo '<div class="error-message">' . wp_kses_post( $se_error_message ) . '</div>';
				}

				$se_current_url = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
				?>
				<form name="loginform" id="loginform" action="<?php echo esc_url( $se_current_url ); ?>" method="post">
					<?php wp_nonce_field( 'se_login_action', 'se_login_nonce' ); ?>
					<p class="login-container">
						<label for="user_login"><?php esc_html_e( 'Username or Email Address', 'shop-explorer' ); ?></label>
						<input type="text" name="log" id="user_login" class="login-input" value="<?php echo esc_attr( isset( $_POST['log'] ) ? sanitize_user( wp_unslash( $_POST['log'] ) ) : '' ); ?>" size="20" autocapitalize="off" autocomplete="username" required>
					</p>
					<p class="login-container">
						<label for="user_pass"><?php esc_html_e( 'Password', 'shop-explorer' ); ?></label>
						<input type="password" name="pwd" id="user_pass" class="login-input" value="" size="20" autocomplete="current-password" required>
					</p>
					<p class="login-remember">
						<label>
							<input name="rememberme" type="checkbox" id="rememberme" value="forever">
							<?php esc_html_e( 'Remember Me', 'shop-explorer' ); ?>
						</label>
					</p>
					<p class="login-submit">
						<input type="submit" name="wp-submit" id="wp-submit" class="login-button" value="<?php esc_attr_e( 'Log In', 'shop-explorer' ); ?>">
						<input type="hidden" name="redirect_to" value="<?php echo esc_url( $se_current_url ?: home_url( '/shop-explorer-dashboard' ) ); ?>">
					</p>
				</form>
				<p class="login-help">
					<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php echo esc_html__( 'Forgot your password?', 'shop-explorer' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}
	wp_footer();
	?>
</body>
</html>
