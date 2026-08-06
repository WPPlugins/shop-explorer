<?php
/*
Template Name: Shop Explorer Dashboard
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
			wp_safe_redirect( home_url( '/shop-explorer-dashboard' ) );
			exit;
		}
	}
}

?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php 
	// Suppress all PHP errors/warnings on frontend dashboard
	@ini_set( 'display_errors', '0' );
	@ini_set( 'display_startup_errors', '0' );
	error_reporting( 0 );
	
	wp_head(); 
	?>
	<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
</head>
<body>
	<?php
	if ( is_page_template( 'templates/shop-explorer-dashboard.php' ) ) {
		if ( is_user_logged_in() ) {
			$se_user_obj = wp_get_current_user();
			$se_has_permission = false;

			// Load RoleManager to check permissions
			if ( ! class_exists( 'SHOPEXPLORER\\Modules\\SHOPEX_RoleManager' ) ) {
				require_once SHOPEX_PATH . 'inc/Modules/RoleManager.php';
			}
			$role_manager = new \SHOPEXPLORER\Modules\SHOPEX_RoleManager();

			// Check if user has Shop Explorer role with frontend access
			if ( $role_manager->user_can_access_frontend( $se_user_obj->ID ) ) {
				$se_has_permission = true;
			}

			// Also check legacy roles for backward compatibility
			$se_legacy_roles = [ 'administrator', 'shop_manager', 'editor' ];
			foreach ( $se_legacy_roles as $se_check_role ) {
				if ( in_array( $se_check_role, $se_user_obj->roles, true ) ) {
					$se_has_permission = true;
					break;
				}
			}

			if ( ! $se_has_permission ) {
				echo '<div class="error-message">';
				echo esc_html__( "You don't have the permission to access this page", 'shop-explorer' );
				echo '</div>';
				wp_die();
			}
			?>
			<div id="shopexplore_dashboard"></div>
			<?php
		} else {
			?>
			<div class="shop-explorer-login-form-wrapper">
				<div class="shop-explorer-login-form">
					<h2><?php echo esc_html__( 'Please log in to access the dashboard', 'shop-explorer' ); ?></h2>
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
							<input type="hidden" name="redirect_to" value="<?php echo esc_url( home_url( '/shop-explorer-dashboard' ) ); ?>">
						</p>
					</form>
					<p class="login-help">
						<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php echo esc_html__( 'Forgot your password?', 'shop-explorer' ); ?></a>
					</p>
				</div>
			</div>
			<?php
		}
	}
	wp_footer();
	?>
</body>
</html>
