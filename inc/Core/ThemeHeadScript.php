<?php
/**
 * No-Flash Theme Head Script (A3.4)
 *
 * Prints an inline <script> in <head> (admin_head on SE pages & frontend template
 * before wp_head) to apply `data-se-mode`, `data-se-dark`, `data-se-color`,
 * `data-se-layout`, and custom `--se-primary` on <html> before first paint.
 *
 * @package SHOPEXPLORER\Core
 * @since 1.10.0
 */

namespace SHOPEXPLORER\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SHOPEX_ThemeHeadScript
 */
class SHOPEX_ThemeHeadScript {

	/**
	 * Register admin_head hook.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_head', [ __CLASS__, 'maybe_print_admin_head' ], 1 );
	}

	/**
	 * Print only on Shop Explorer admin page.
	 *
	 * @return void
	 */
	public static function maybe_print_admin_head() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'shop-explorer' ) ) {
			return;
		}
		self::print_inline_script();
	}

	/**
	 * Output the tiny no-flash inline script.
	 *
	 * @return void
	 */
	public static function print_inline_script() {
		$a = class_exists( '\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry' )
			? SHOPEX_SettingsRegistry::get_resolved_appearance()
			: [
				'mode'         => 'light',
				'dark_theme'   => 'midnight',
				'color'        => 'teal',
				'custom_color' => '#0E9594',
				'layout'       => 'modern',
			];

		$payload = wp_json_encode( [
			'mode'        => $a['mode'] ?? 'light',
			'darkTheme'   => $a['dark_theme'] ?? 'midnight',
			'color'       => $a['color'] ?? 'teal',
			'customColor' => $a['custom_color'] ?? '#0E9594',
			'layout'      => $a['layout'] ?? 'modern',
		] );
		?>
		<script id="shopex-theme-init">
		(function(){
			try {
				var cfg = <?php echo $payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;
				var root = document.documentElement;
				var apply = function(isDark) {
					var m = cfg.mode === 'system' ? (isDark ? 'dark' : 'light') : (cfg.mode === 'dark' ? 'dark' : 'light');
					root.setAttribute('data-se-mode', m);
					root.setAttribute('data-se-dark', cfg.darkTheme || 'midnight');
					root.setAttribute('data-se-color', cfg.color || 'teal');
					root.setAttribute('data-se-layout', cfg.layout || 'modern');
					if (cfg.color === 'custom' && cfg.customColor) {
						root.style.setProperty('--se-primary', cfg.customColor);
					}
				};
				var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
				apply(mq ? mq.matches : false);
				if (cfg.mode === 'system' && mq && mq.addEventListener) {
					mq.addEventListener('change', function(e){ apply(e.matches); });
				}
			} catch (e) {}
		})();
		</script>
		<?php
	}
}
