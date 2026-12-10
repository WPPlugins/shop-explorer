<?php
/**
 * Settings Schema & Grouped REST Surface
 *
 * Centralizes `shopex_general`, `shopex_appearance`, `shopex_setup`,
 * `shopex_store_credit`, `shopex_gift_card_email`, `shopex_store_credit_email`,
 * and `shopex_points` with strict sanitization and per-user appearance resolution.
 *
 * @package SHOPEXPLORER\Core
 * @since 1.10.0
 */

namespace SHOPEXPLORER\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SHOPEX_SettingsRegistry
 */
class SHOPEX_SettingsRegistry {

	const OPTION_GENERAL           = 'shopex_general';
	const OPTION_APPEARANCE        = 'shopex_appearance';
	const OPTION_SETUP             = 'shopex_setup';
	const OPTION_STORE_CREDIT      = 'shopex_store_credit';
	const OPTION_GIFT_CARD_EMAIL   = 'shopex_gift_card_email';
	const OPTION_STORE_CREDIT_EMAIL = 'shopex_store_credit_email';
	const OPTION_POINTS            = 'shopex_points';
	const OPTION_ANALYTICS         = 'shopex_analytics';

	const VALID_MODES       = [ 'light', 'dark', 'system' ];
	const VALID_DARK_THEMES = [ 'midnight', 'slate', 'charcoal', 'forest' ];
	const VALID_COLORS      = [ 'emerald', 'ocean', 'purple', 'sunset', 'rose', 'teal', 'amber', 'slate', 'crimson', 'indigo', 'custom' ];
	const VALID_LAYOUTS     = [ 'bold', 'compact', 'modern', 'classic', 'soft' ];

	const PER_PAGE_KEYS = [
		'orders',
		'products',
		'reviews',
		'terms',
		'attributes',
		'customers',
		'employees',
		'activity',
		'notifications',
		'abandoned_carts',
		'coupons',
		'gift_cards',
		'store_credit',
	];

	/**
	 * Default general settings.
	 *
	 * @return array
	 */
	public static function default_general(): array {
		$per_page = [];
		foreach ( self::PER_PAGE_KEYS as $k ) {
			$per_page[ $k ] = 20;
		}

		$page_id = 0;
		$page    = get_page_by_path( 'shop-explorer-dashboard' );
		if ( $page ) {
			$page_id = (int) $page->ID;
		}

		return [
			'dashboard_page_id'        => $page_id,
			'dashboard_default_period' => 'last_30_days',
			'per_page'                 => $per_page,
		];
	}

	/**
	 * Get sanitized `shopex_general` option.
	 *
	 * @return array
	 */
	public static function get_general(): array {
		$defaults = self::default_general();
		$stored   = get_option( self::OPTION_GENERAL, [] );
		if ( ! is_array( $stored ) ) {
			$stored = [];
		}

		$merged             = array_merge( $defaults, $stored );
		$merged['per_page'] = array_merge( $defaults['per_page'], is_array( $stored['per_page'] ?? null ) ? $stored['per_page'] : [] );
		return $merged;
	}

	/**
	 * Sanitize & save `shopex_general`.
	 *
	 * @param mixed $input Input payload.
	 * @return array
	 */
	public static function save_general( $input ): array {
		$current = self::get_general();
		if ( ! is_array( $input ) ) {
			return $current;
		}

		if ( isset( $input['dashboard_page_id'] ) ) {
			$current['dashboard_page_id'] = absint( $input['dashboard_page_id'] );
		}

		if ( isset( $input['dashboard_default_period'] ) ) {
			$period = sanitize_key( (string) $input['dashboard_default_period'] );
			if ( in_array( $period, SHOPEX_DashboardBootstrap::VALID_PERIODS, true ) && 'custom' !== $period ) {
				$current['dashboard_default_period'] = $period;
			}
		}

		if ( isset( $input['per_page'] ) && is_array( $input['per_page'] ) ) {
			foreach ( self::PER_PAGE_KEYS as $key ) {
				if ( isset( $input['per_page'][ $key ] ) ) {
					$val = (int) $input['per_page'][ $key ];
					$current['per_page'][ $key ] = max( 5, min( 200, $val ) );
				}
			}
		}

		update_option( self::OPTION_GENERAL, $current, true );
		return $current;
	}

	/**
	 * Default appearance settings (Light, Midnight, Teal, Modern — matches existing UI on upgrade).
	 *
	 * @return array
	 */
	public static function default_appearance(): array {
		return [
			'mode'                => 'light',
			'dark_theme'          => 'midnight',
			'color'               => 'teal',
			'custom_color'        => '#0E9594',
			'layout'              => 'modern',
			'logo_light_id'       => 0,
			'logo_dark_id'        => 0,
			'icon_id'             => 0,
			'logo_light_url'      => '',
			'logo_dark_url'       => '',
			'icon_url'            => '',
			'brand_name'          => 'Shop Explorer',
			'allow_user_override' => true,
		];
	}

	/**
	 * Sanitize appearance payload against allowlists.
	 *
	 * @param mixed $input   Input payload.
	 * @param array $base    Base defaults/existing.
	 * @return array
	 */
	public static function sanitize_appearance( $input, array $base = [] ): array {
		$defaults = ! empty( $base ) ? $base : self::default_appearance();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$clean = $defaults;

		if ( isset( $input['mode'] ) ) {
			$mode = sanitize_key( (string) $input['mode'] );
			$clean['mode'] = in_array( $mode, self::VALID_MODES, true ) ? $mode : 'light';
		}

		if ( isset( $input['dark_theme'] ) ) {
			$dt = sanitize_key( (string) $input['dark_theme'] );
			$clean['dark_theme'] = in_array( $dt, self::VALID_DARK_THEMES, true ) ? $dt : 'midnight';
		}

		if ( isset( $input['color'] ) ) {
			$color = sanitize_key( (string) $input['color'] );
			$clean['color'] = in_array( $color, self::VALID_COLORS, true ) ? $color : 'teal';
		}

		if ( isset( $input['custom_color'] ) ) {
			$hex = sanitize_hex_color( (string) $input['custom_color'] );
			$clean['custom_color'] = $hex ?: '#0E9594';
		}

		if ( isset( $input['layout'] ) ) {
			$layout = sanitize_key( (string) $input['layout'] );
			$clean['layout'] = in_array( $layout, self::VALID_LAYOUTS, true ) ? $layout : 'modern';
		}

		foreach ( [ 'logo_light_id', 'logo_dark_id', 'icon_id' ] as $id_key ) {
			if ( isset( $input[ $id_key ] ) ) {
				$clean[ $id_key ] = absint( $input[ $id_key ] );
			}
		}

		if ( isset( $input['brand_name'] ) ) {
			$name = sanitize_text_field( (string) $input['brand_name'] );
			$clean['brand_name'] = '' !== $name ? $name : 'Shop Explorer';
		}

		if ( isset( $input['allow_user_override'] ) ) {
			$clean['allow_user_override'] = (bool) $input['allow_user_override'];
		}

		// Resolve attachment URLs safely.
		$clean['logo_light_url'] = $clean['logo_light_id'] ? (string) wp_get_attachment_url( $clean['logo_light_id'] ) : '';
		$clean['logo_dark_url']  = $clean['logo_dark_id'] ? (string) wp_get_attachment_url( $clean['logo_dark_id'] ) : $clean['logo_light_url'];
		$clean['icon_url']       = $clean['icon_id'] ? (string) wp_get_attachment_url( $clean['icon_id'] ) : '';

		return $clean;
	}

	/**
	 * Get site default appearance.
	 *
	 * @return array
	 */
	/**
	 * Whether Pro features are unlocked (same check as the app's isPro flag).
	 *
	 * @return bool
	 */
	public static function pro_unlocked(): bool {
		static $on = null;
		if ( null !== $on ) {
			return $on;
		}
		if ( ! did_action( 'plugins_loaded' ) ) {
			return function_exists( 'shopex_is_pro_active' ) && shopex_is_pro_active();
		}
		$on = function_exists( 'shopex_is_pro_active' ) && shopex_is_pro_active();
		if ( $on && class_exists( '\SHOPEXPLORER\Database\DatabaseManager' ) ) {
			$on = (bool) ( new \SHOPEXPLORER\Database\DatabaseManager() )->is_pro_active();
		}
		return $on;
	}

	public static function get_site_appearance(): array {
		$defaults = self::default_appearance();
		// Appearance (modes, dark themes, colours, layouts, logos) is a Pro feature.
		if ( ! self::pro_unlocked() ) {
			return self::sanitize_appearance( [], $defaults );
		}
		$stored   = get_option( self::OPTION_APPEARANCE, [] );
		return self::sanitize_appearance( is_array( $stored ) ? $stored : [], $defaults );
	}

	/**
	 * Get resolved appearance (per-user override layered on top of site default when allowed).
	 *
	 * @param int $user_id Optional user ID.
	 * @return array
	 */
	public static function get_resolved_appearance( int $user_id = 0 ): array {
		$site = self::get_site_appearance();
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( $user_id > 0 && ! empty( $site['allow_user_override'] ) && self::pro_unlocked() ) {
			$user_pref = get_user_meta( $user_id, self::OPTION_APPEARANCE, true );
			if ( is_array( $user_pref ) ) {
				if ( isset( $user_pref['mode'] ) && in_array( $user_pref['mode'], self::VALID_MODES, true ) ) {
					$site['mode'] = $user_pref['mode'];
				}
				if ( isset( $user_pref['dark_theme'] ) && in_array( $user_pref['dark_theme'], self::VALID_DARK_THEMES, true ) ) {
					$site['dark_theme'] = $user_pref['dark_theme'];
				}
				if ( isset( $user_pref['layout'] ) && in_array( $user_pref['layout'], self::VALID_LAYOUTS, true ) ) {
					$site['layout'] = $user_pref['layout'];
				}
			}
		}

		return $site;
	}

	/**
	 * Save site appearance (admin) or per-user appearance override (`user_override => true`).
	 *
	 * @param mixed $input Input payload.
	 * @return array
	 */
	public static function save_appearance( $input ): array {
		if ( ! is_array( $input ) || ! self::pro_unlocked() ) {
			return self::get_resolved_appearance();
		}

		if ( ! empty( $input['user_override'] ) ) {
			$site    = self::get_site_appearance();
			$user_id = get_current_user_id();
			if ( $user_id > 0 && ! empty( $site['allow_user_override'] ) ) {
				$existing = get_user_meta( $user_id, self::OPTION_APPEARANCE, true );
				if ( ! is_array( $existing ) ) {
					$existing = [];
				}
				if ( isset( $input['mode'] ) && in_array( sanitize_key( $input['mode'] ), self::VALID_MODES, true ) ) {
					$existing['mode'] = sanitize_key( $input['mode'] );
				}
				if ( isset( $input['dark_theme'] ) && in_array( sanitize_key( $input['dark_theme'] ), self::VALID_DARK_THEMES, true ) ) {
					$existing['dark_theme'] = sanitize_key( $input['dark_theme'] );
				}
				if ( isset( $input['layout'] ) && in_array( sanitize_key( $input['layout'] ), self::VALID_LAYOUTS, true ) ) {
					$existing['layout'] = sanitize_key( $input['layout'] );
				}
				update_user_meta( $user_id, self::OPTION_APPEARANCE, $existing );
			}
			return self::get_resolved_appearance( $user_id );
		}

		$current = self::get_site_appearance();
		$clean   = self::sanitize_appearance( $input, $current );
		update_option( self::OPTION_APPEARANCE, $clean, true );
		return self::get_resolved_appearance();
	}

	/**
	 * Get setup wizard state (`shopex_setup`).
	 *
	 * @return array
	 */
	public static function get_setup(): array {
		$defaults = [
			'status'              => 'pending',
			'step'                => 1,
			'completed_at'        => '',
			'checklist_dismissed' => false,
		];
		$stored = get_option( self::OPTION_SETUP, null );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}
		$status = in_array( $stored['status'] ?? '', [ 'pending', 'done', 'skipped' ], true ) ? $stored['status'] : 'pending';
		return [
			'status'              => $status,
			'step'                => max( 1, min( 7, (int) ( $stored['step'] ?? 1 ) ) ),
			'completed_at'        => sanitize_text_field( (string) ( $stored['completed_at'] ?? '' ) ),
			'checklist_dismissed' => ! empty( $stored['checklist_dismissed'] ),
		];
	}

	/**
	 * Save setup wizard state.
	 *
	 * @param mixed $input Input payload.
	 * @return array
	 */
	public static function save_setup( $input ): array {
		$current = self::get_setup();
		if ( ! is_array( $input ) ) {
			return $current;
		}

		if ( isset( $input['status'] ) && in_array( $input['status'], [ 'pending', 'done', 'skipped' ], true ) ) {
			$current['status'] = $input['status'];
			if ( 'done' === $input['status'] && empty( $current['completed_at'] ) ) {
				$current['completed_at'] = current_time( 'mysql' );
			}
		}
		if ( isset( $input['step'] ) ) {
			$current['step'] = max( 1, min( 7, (int) $input['step'] ) );
		}
		if ( isset( $input['checklist_dismissed'] ) ) {
			$current['checklist_dismissed'] = (bool) $input['checklist_dismissed'];
		}

		update_option( self::OPTION_SETUP, $current, true );
		return $current;
	}

	/**
	 * Default Store Credit + Gift Card settings (`shopex_store_credit` — stored in Free, executed in Pro).
	 *
	 * @return array
	 */
	public static function default_store_credit(): array {
		return [
			// Gift card settings
			'gift_expiry'   => 0, // 0, 12, 24, 36, 60 months
			'gift_coupons'  => false,
			'balance_apply' => 'after', // 'after' | 'before'

			// My Account
			'account_page'  => 'credit', // 'credit' | 'always' | 'off'
			'account_title' => 'Store Credit',
			'show_history'  => true,
			'show_code'     => false,
			'show_left'     => true,

			// Cart & Checkout
			'cart_label'    => 'Use store credit',
			'use_box'       => true,
			'credit_choose' => true,

			// Orders & Refunds
			'order_row'     => true,
			'refund_button' => true,
			'refund_note'   => 'Refunded to store credit',
			'refund_email'  => false,

			// Expiry (months, 0 = never)
			'credit_expiry' => 0,
		];
	}

	/**
	 * Get `shopex_store_credit`.
	 *
	 * @return array
	 */
	public static function get_store_credit(): array {
		$defaults = self::default_store_credit();
		$stored   = get_option( self::OPTION_STORE_CREDIT, [] );
		if ( ! is_array( $stored ) ) {
			$stored = [];
		}
		return array_merge( $defaults, $stored );
	}

	/**
	 * Sanitize & save `shopex_store_credit`.
	 *
	 * @param mixed $input Input payload.
	 * @return array
	 */
	public static function save_store_credit( $input ): array {
		$current = self::get_store_credit();
		if ( ! is_array( $input ) ) {
			return $current;
		}

		if ( isset( $input['gift_expiry'] ) ) {
			$exp = (int) $input['gift_expiry'];
			$current['gift_expiry'] = in_array( $exp, [ 0, 12, 24, 36, 60 ], true ) ? $exp : 0;
		}
		if ( isset( $input['gift_coupons'] ) ) {
			$current['gift_coupons'] = (bool) $input['gift_coupons'];
		}
		if ( isset( $input['balance_apply'] ) ) {
			$apply = sanitize_key( (string) $input['balance_apply'] );
			$current['balance_apply'] = in_array( $apply, [ 'after', 'before' ], true ) ? $apply : 'after';
		}
		if ( isset( $input['account_page'] ) ) {
			$ap = sanitize_key( (string) $input['account_page'] );
			$current['account_page'] = in_array( $ap, [ 'credit', 'always', 'off' ], true ) ? $ap : 'credit';
		}
		foreach ( [ 'account_title', 'cart_label', 'refund_note' ] as $str_key ) {
			if ( isset( $input[ $str_key ] ) ) {
				$current[ $str_key ] = sanitize_text_field( (string) $input[ $str_key ] );
			}
		}
		foreach ( [ 'show_history', 'show_code', 'show_left', 'use_box', 'credit_choose', 'order_row', 'refund_button', 'refund_email' ] as $bool_key ) {
			if ( isset( $input[ $bool_key ] ) ) {
				$current[ $bool_key ] = (bool) $input[ $bool_key ];
			}
		}
		if ( isset( $input['credit_expiry'] ) ) {
			$current['credit_expiry'] = max( 0, min( 120, (int) $input['credit_expiry'] ) );
		}

		update_option( self::OPTION_STORE_CREDIT, $current, false );
		return $current;
	}

	/**
	 * Gift card email text (`shopex_gift_card_email`).
	 *
	 * @return array
	 */
	public static function get_gift_card_email(): array {
		$defaults = [
			'subject'       => __( 'You received a {amount} gift card from {sender}!', 'shop-explorer' ),
			'heading'       => __( 'Here is your Gift Card', 'shop-explorer' ),
			'body'          => __( '{sender} sent you a gift card worth {amount}. Use the code below at checkout.', 'shop-explorer' ),
			'closing_words' => __( 'Enjoy shopping with us!', 'shop-explorer' ),
		];
		$stored = get_option( self::OPTION_GIFT_CARD_EMAIL, [] );
		return array_merge( $defaults, is_array( $stored ) ? $stored : [] );
	}

	/**
	 * Sanitize & save `shopex_gift_card_email`.
	 *
	 * @param mixed $input Input payload.
	 * @return array
	 */
	public static function save_gift_card_email( $input ): array {
		$current = self::get_gift_card_email();
		if ( ! is_array( $input ) ) {
			return $current;
		}
		if ( isset( $input['subject'] ) ) {
			$current['subject'] = sanitize_text_field( (string) $input['subject'] );
		}
		if ( isset( $input['heading'] ) ) {
			$current['heading'] = sanitize_text_field( (string) $input['heading'] );
		}
		if ( isset( $input['body'] ) ) {
			$current['body'] = wp_kses_post( (string) $input['body'] );
		}
		if ( isset( $input['closing_words'] ) ) {
			$current['closing_words'] = wp_kses_post( (string) $input['closing_words'] );
		}
		update_option( self::OPTION_GIFT_CARD_EMAIL, $current, false );
		return $current;
	}

	/**
	 * Store credit email text (`shopex_store_credit_email`).
	 *
	 * @return array
	 */
	public static function get_store_credit_email(): array {
		$defaults = [
			'added_subject'    => __( 'Store credit added to your account', 'shop-explorer' ),
			'added_body'       => __( 'We have added {amount} store credit to your account. Current balance: {balance}.', 'shop-explorer' ),
			'used_subject'     => __( 'You used {amount} of your store credit', 'shop-explorer' ),
			'used_body'        => __( '{amount} of store credit was applied to order #{order_number}. Remaining balance: {balance}.', 'shop-explorer' ),
			'expiring_subject' => __( 'Your store credit expires in 14 days', 'shop-explorer' ),
			'expiring_body'    => __( 'You have {balance} in store credit expiring on {expiry_date}.', 'shop-explorer' ),
		];
		$stored = get_option( self::OPTION_STORE_CREDIT_EMAIL, [] );
		return array_merge( $defaults, is_array( $stored ) ? $stored : [] );
	}

	/**
	 * Sanitize & save `shopex_store_credit_email`.
	 *
	 * @param mixed $input Input payload.
	 * @return array
	 */
	public static function save_store_credit_email( $input ): array {
		$current = self::get_store_credit_email();
		if ( ! is_array( $input ) ) {
			return $current;
		}
		foreach ( array_keys( $current ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$current[ $key ] = str_ends_with( $key, '_subject' )
					? sanitize_text_field( (string) $input[ $key ] )
					: wp_kses_post( (string) $input[ $key ] );
			}
		}
		update_option( self::OPTION_STORE_CREDIT_EMAIL, $current, false );
		return $current;
	}

	/**
	 * Default Points settings (`shopex_points` — all off until enabled, Shop Manager parity).
	 *
	 * @return array
	 */
	public static function default_points(): array {
		return [
			'points_on'            => false,
			'points_percent'       => 5,
			'points_when'          => 'completed',
			'points_no_sale'       => false,
			'points_no_products'   => [],
			'points_no_categories' => [],
			'welcome_on'           => false,
			'welcome_points'       => 500,
			'welcome_when'         => 'first_order',
			'review_on'            => false,
			'review_points'        => 100,
			'review_limit'         => 'first',
			'birthday_on'          => false,
			'birthday_points'      => 500,
			'extra_on'             => false,
			'extra_times'          => 2,
			'extra_from'           => '',
			'extra_to'             => '',
			'points_min'           => 100,
			'points_auto'          => false,
			'points_rate'          => 100, // 100 points = 1 unit of store currency
			'points_cart'          => true,
			'points_page'          => 'points', // 'always' | 'points' | 'off'
			'points_title'         => 'Points',
			'points_bonus_email'   => false,
		];
	}

	/**
	 * Get `shopex_points`.
	 *
	 * @return array
	 */
	public static function get_points(): array {
		$defaults = self::default_points();
		$stored   = get_option( self::OPTION_POINTS, [] );
		return array_merge( $defaults, is_array( $stored ) ? $stored : [] );
	}

	/**
	 * Sanitize & save `shopex_points`.
	 *
	 * @param mixed $input Input payload.
	 * @return array
	 */
	public static function save_points( $input ): array {
		$current = self::get_points();
		if ( ! is_array( $input ) ) {
			return $current;
		}

		$bools = [ 'points_on', 'points_no_sale', 'welcome_on', 'review_on', 'birthday_on', 'extra_on', 'points_auto', 'points_cart', 'points_bonus_email' ];
		foreach ( $bools as $b ) {
			if ( isset( $input[ $b ] ) ) {
				$current[ $b ] = (bool) $input[ $b ];
			}
		}

		if ( isset( $input['points_percent'] ) ) {
			$current['points_percent'] = max( 0, min( 100, (float) $input['points_percent'] ) );
		}
		if ( isset( $input['points_when'] ) ) {
			$w = sanitize_key( (string) $input['points_when'] );
			$current['points_when'] = in_array( $w, [ 'completed', 'processing' ], true ) ? $w : 'completed';
		}
		foreach ( [ 'points_no_products', 'points_no_categories' ] as $arr_key ) {
			if ( isset( $input[ $arr_key ] ) && is_array( $input[ $arr_key ] ) ) {
				$current[ $arr_key ] = array_values( array_unique( array_filter( array_map( 'absint', $input[ $arr_key ] ) ) ) );
			}
		}
		foreach ( [ 'welcome_points', 'review_points', 'birthday_points', 'points_min', 'points_rate' ] as $int_key ) {
			if ( isset( $input[ $int_key ] ) ) {
				$current[ $int_key ] = max( 1, (int) $input[ $int_key ] );
			}
		}
		if ( isset( $input['extra_times'] ) ) {
			$current['extra_times'] = max( 1, min( 20, (float) $input['extra_times'] ) );
		}
		if ( isset( $input['welcome_when'] ) ) {
			$ww = sanitize_key( (string) $input['welcome_when'] );
			$current['welcome_when'] = in_array( $ww, [ 'first_order', 'signup' ], true ) ? $ww : 'first_order';
		}
		if ( isset( $input['review_limit'] ) ) {
			$rl = sanitize_key( (string) $input['review_limit'] );
			$current['review_limit'] = in_array( $rl, [ 'first', 'every' ], true ) ? $rl : 'first';
		}
		if ( isset( $input['points_page'] ) ) {
			$pp = sanitize_key( (string) $input['points_page'] );
			$current['points_page'] = in_array( $pp, [ 'always', 'points', 'off' ], true ) ? $pp : 'points';
		}
		foreach ( [ 'extra_from', 'extra_to', 'points_title' ] as $sk ) {
			if ( isset( $input[ $sk ] ) ) {
				$current[ $sk ] = sanitize_text_field( (string) $input[ $sk ] );
			}
		}

		update_option( self::OPTION_POINTS, $current, false );
		return $current;
	}

	/**
	 * Default Analytics settings (`shopex_analytics` - stored in Free, read by Pro).
	 *
	 * @return array
	 */
	public static function default_analytics(): array {
		return [
			'counted_statuses' => [ 'completed', 'processing' ],
			'default_range'    => 'last_30_days',
			'compare'          => 'previous',
			'stock'            => [
				'low_threshold'  => 5,
				'lead_time'      => 7,
				'safety_days'    => 3,
				'dead_days'      => 60,
				'overstock_days' => 90,
			],
			'forecast'         => [
				'horizon' => 30,
				'method'  => 'ses',
				'alpha'   => 0.3,
			],
			'ai'               => [
				'send_product_names'   => true,
				'daily_limit'          => 100,
				'dashboard_suggestion' => true,
			],
			'dashboard'        => [
				'trends_card' => true,
			],
		];
	}

	/**
	 * Get `shopex_analytics` (defaults deep-merged with stored, sanitised).
	 *
	 * @return array
	 */
	public static function get_analytics(): array {
		$stored = get_option( self::OPTION_ANALYTICS, [] );
		return self::apply_analytics_input( is_array( $stored ) ? $stored : [], self::default_analytics() );
	}

	/**
	 * Sanitize & save `shopex_analytics` (partial deep merge).
	 *
	 * @param mixed $input Input payload.
	 * @return array
	 */
	public static function save_analytics( $input ): array {
		$current = self::get_analytics();
		if ( ! is_array( $input ) ) {
			return $current;
		}
		$current = self::apply_analytics_input( $input, $current );
		update_option( self::OPTION_ANALYTICS, $current, false );
		return $current;
	}

	/**
	 * Apply whitelisted, clamped input over a base settings array. Unknown keys are dropped.
	 *
	 * @param array $input Input.
	 * @param array $base  Base (already valid) settings.
	 * @return array
	 */
	private static function apply_analytics_input( array $input, array $base ): array {
		$out      = $base;
		$defaults = self::default_analytics();

		if ( array_key_exists( 'counted_statuses', $input ) ) {
			$valid = [];
			if ( function_exists( 'wc_get_order_statuses' ) ) {
				foreach ( array_keys( wc_get_order_statuses() ) as $key ) {
					$valid[] = preg_replace( '/^wc-/', '', (string) $key );
				}
			}
			$picked = [];
			foreach ( (array) $input['counted_statuses'] as $status ) {
				$status = preg_replace( '/^wc-/', '', sanitize_key( (string) $status ) );
				if ( '' !== $status && ( empty( $valid ) || in_array( $status, $valid, true ) ) ) {
					$picked[] = $status;
				}
			}
			$picked                  = array_values( array_unique( $picked ) );
			$out['counted_statuses'] = $picked ? $picked : $defaults['counted_statuses'];
		}

		if ( isset( $input['default_range'] ) ) {
			$range                = sanitize_key( (string) $input['default_range'] );
			$out['default_range'] = in_array( $range, [ 'today', 'yesterday', 'last_7_days', 'last_30_days', 'last_90_days', 'this_month', 'last_month', 'last_12_months', 'this_year' ], true ) ? $range : $defaults['default_range'];
		}
		if ( isset( $input['compare'] ) ) {
			$compare        = sanitize_key( (string) $input['compare'] );
			$out['compare'] = in_array( $compare, [ 'previous', 'last_year', 'none' ], true ) ? $compare : $defaults['compare'];
		}

		if ( isset( $input['stock'] ) && is_array( $input['stock'] ) ) {
			$limits = [
				'low_threshold'  => [ 0, 100000 ],
				'lead_time'      => [ 0, 365 ],
				'safety_days'    => [ 0, 365 ],
				'dead_days'      => [ 7, 730 ],
				'overstock_days' => [ 14, 1095 ],
			];
			foreach ( $limits as $key => $bounds ) {
				if ( isset( $input['stock'][ $key ] ) && is_numeric( $input['stock'][ $key ] ) ) {
					$out['stock'][ $key ] = max( $bounds[0], min( $bounds[1], (int) $input['stock'][ $key ] ) );
				}
			}
		}

		if ( isset( $input['forecast'] ) && is_array( $input['forecast'] ) ) {
			$f = $input['forecast'];
			if ( isset( $f['horizon'] ) && is_numeric( $f['horizon'] ) ) {
				$out['forecast']['horizon'] = max( 7, min( 90, (int) $f['horizon'] ) );
			}
			if ( isset( $f['method'] ) ) {
				$method                    = sanitize_key( (string) $f['method'] );
				$out['forecast']['method'] = in_array( $method, [ 'ses', 'holt' ], true ) ? $method : $defaults['forecast']['method'];
			}
			if ( isset( $f['alpha'] ) && is_numeric( $f['alpha'] ) ) {
				$out['forecast']['alpha'] = round( max( 0.01, min( 1, (float) $f['alpha'] ) ), 2 );
			}
		}

		if ( isset( $input['ai'] ) && is_array( $input['ai'] ) ) {
			foreach ( [ 'send_product_names', 'dashboard_suggestion' ] as $bool_key ) {
				if ( isset( $input['ai'][ $bool_key ] ) ) {
					$out['ai'][ $bool_key ] = (bool) $input['ai'][ $bool_key ];
				}
			}
			if ( isset( $input['ai']['daily_limit'] ) && is_numeric( $input['ai']['daily_limit'] ) ) {
				$out['ai']['daily_limit'] = max( 0, min( 10000, (int) $input['ai']['daily_limit'] ) );
			}
		}

		if ( isset( $input['dashboard'] ) && is_array( $input['dashboard'] ) && isset( $input['dashboard']['trends_card'] ) ) {
			$out['dashboard']['trends_card'] = (bool) $input['dashboard']['trends_card'];
		}

		return $out;
	}

	/**
	 * Dispatch GET /settings/{group}.
	 *
	 * @param string $group Group slug.
	 * @return array|null
	 */
	public static function get_group( string $group ) {
		switch ( sanitize_key( $group ) ) {
			case 'general':
				return self::get_general();
			case 'modules':
				return SHOPEX_ModuleRegistry::get_localized_modules();
			case 'appearance':
				return self::get_resolved_appearance();
			case 'setup':
				return self::get_setup();
			case 'store_credit':
				return self::get_store_credit();
			case 'gift_card_email':
				return self::get_gift_card_email();
			case 'store_credit_email':
				return self::get_store_credit_email();
			case 'points':
				return self::get_points();
			case 'analytics':
				return self::get_analytics();
			default:
				return null;
		}
	}

	/**
	 * Dispatch POST /settings/{group}.
	 *
	 * @param string $group Group slug.
	 * @param mixed  $input Payload.
	 * @return array|null
	 */
	public static function save_group( string $group, $input ) {
		switch ( sanitize_key( $group ) ) {
			case 'general':
				return self::save_general( $input );
			case 'modules':
				SHOPEX_ModuleRegistry::save_enabled_map( $input );
				return SHOPEX_ModuleRegistry::get_localized_modules();
			case 'appearance':
				return self::save_appearance( $input );
			case 'setup':
				return self::save_setup( $input );
			case 'store_credit':
				return self::save_store_credit( $input );
			case 'gift_card_email':
				return self::save_gift_card_email( $input );
			case 'store_credit_email':
				return self::save_store_credit_email( $input );
			case 'points':
				return self::save_points( $input );
			case 'analytics':
				return self::save_analytics( $input );
			default:
				return null;
		}
	}
}
