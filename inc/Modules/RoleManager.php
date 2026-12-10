<?php
/**
 * Shop Manager Role Manager Module
 *
 * @package SHOPEXPLORER\Modules
 * @since 1.5.0
 */

namespace SHOPEXPLORER\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role Manager class
 *
 * Manages all Shop Explorer roles, capabilities, and permissions.
 *
 * @since 1.5.0
 */
class SHOPEX_RoleManager {

	/**
	 * Shop Explorer roles definition
	 */
	const ROLES = [
		'se_fulfillment_staff' => [
			'name' => 'SE: Fulfillment Staff',
			'access' => 'frontend',
		],
		'se_product_manager' => [
			'name' => 'SE: Product Manager',
			'access' => 'frontend',
		],
		'se_accountant' => [
			'name' => 'SE: Accountant',
			'access' => 'frontend',
		],
		'se_store_manager' => [
			'name' => 'SE: Store Manager',
			'access' => 'both',
		],
		'se_store_owner' => [
			'name' => 'SE: Store Owner',
			'access' => 'both',
		],
	];

	/**
	 * Legacy role slug (kept for backward compatibility)
	 */
	const ROLE_SLUG = 'shop_manager';

	/**
	 * Legacy role display name
	 */
	const ROLE_NAME = 'Shop Manager';

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'maybe_create_roles' ] );
		add_action( 'admin_init', [ $this, 'redirect_by_role' ] );
		add_filter( 'login_redirect', [ $this, 'login_redirect_by_role' ], 10, 3 );
		add_filter( 'editable_roles', [ $this, 'add_shop_explorer_roles_to_dropdown' ] );
		add_filter( 'user_has_cap', [ $this, 'grant_custom_capabilities' ], 10, 4 );
	}

	/**
	 * Create all Shop Explorer roles if they don't exist, and fully sync
	 * capabilities for existing roles (add new caps, remove explicitly-false SE caps).
	 *
	 * @return bool True if all roles were created or already exist
	 */
	public function maybe_create_roles(): bool {
		$success = true;

		foreach ( self::ROLES as $slug => $role_data ) {
			$existing_role = get_role( $slug );
			if ( ! $existing_role ) {
				$caps = $this->get_effective_capabilities( $slug );
				// Only pass true-valued caps to add_role (WP doesn't accept false for new role).
				$initial_caps = array_filter( $caps );
				$role = add_role( $slug, $role_data['name'], $initial_caps );
				if ( null === $role ) {
					$success = false;
				}
			} else {
				// Sync: apply effective (default + override) capabilities to existing role.
				$this->sync_role_to_db( $slug );
			}
		}

		// Legacy compatibility - keep shop_manager as alias for se_store_manager
		$this->maybe_create_role();

		return $success;
	}

	/**
	 * Create legacy Shop Manager role (backward compatibility)
	 *
	 * @return bool True if role was created or already exists
	 */
	public function maybe_create_role(): bool {
		if ( get_role( self::ROLE_SLUG ) ) {
			return true;
		}

		$capabilities = $this->get_role_capabilities();
		$role = add_role( self::ROLE_SLUG, self::ROLE_NAME, $capabilities );

		return $role !== null;
	}

	/**
	 * All SE capability keys — used for syncing and UI display.
	 *
	 * @return string[]
	 */
	public static function all_se_capabilities(): array {
		return [
			'se_view_dashboard',
			'se_access_frontend',
			'se_access_backend',
			'se_full_access',
			'se_view_orders',
			'se_edit_orders',
			'se_update_order_status',
			'se_view_products',
			'se_edit_products',
			'se_manage_inventory',
			'se_view_customers',
			'se_edit_customers',
			'se_view_analytics',
			'se_view_customer_analytics',
			'se_manage_coupons',
			'se_gift_cards_access',
			'se_gift_cards_create',
			'se_gift_cards_edit',
			'se_gift_cards_delete',
			'se_store_credit_access',
			'se_store_credit_create',
			'se_store_credit_edit',
			'se_store_credit_delete',
			'se_store_credit_refund',
			'se_manage_settings',
			'se_shipping_tracking',
			'se_print_documents',
		];
	}

	/**
	 * Get the default capabilities for a role as defined in code.
	 * This is the source of truth for fresh installs and resets.
	 *
	 * @param string $role_slug Role slug.
	 * @return array Role capabilities
	 */
	public function get_capabilities_for_role( string $role_slug ): array {
		switch ( $role_slug ) {
			case 'se_fulfillment_staff':
				return [
					'read'                           => true,
					'read_shop_orders'               => true,
					'edit_shop_orders'               => true,
					'edit_published_shop_orders'     => true,
					'se_access_frontend'             => true,
					'se_view_dashboard'              => true,
					'se_access_backend'              => false,
					'se_view_orders'                 => true,
					'se_edit_orders'                 => false,
					'se_update_order_status'         => true,
					'se_view_products'               => false,
					'se_edit_products'               => false,
					'se_manage_inventory'            => false,
					'se_view_customers'              => false,
					'se_edit_customers'              => false,
					'se_view_analytics'              => false,
					'se_view_customer_analytics'     => false,
					'se_manage_coupons'              => false,
					'se_gift_cards_access'           => false,
					'se_gift_cards_create'           => false,
					'se_gift_cards_edit'             => false,
					'se_gift_cards_delete'           => false,
					'se_store_credit_access'         => false,
					'se_store_credit_create'         => false,
					'se_store_credit_edit'           => false,
					'se_store_credit_delete'         => false,
					'se_store_credit_refund'         => false,
					'se_manage_settings'             => false,
					'se_shipping_tracking'           => true,
					'se_print_documents'             => true,
				];

			case 'se_product_manager':
				return [
					'read'                           => true,
					'read_products'                  => true,
					'edit_products'                  => true,
					'publish_products'               => true,
					'edit_published_products'        => true,
					'edit_private_products'          => true,
					'read_private_products'          => true,
					'manage_product_terms'           => true,
					'edit_product_terms'             => true,
					'assign_product_terms'           => true,
					'se_access_frontend'             => true,
					'se_view_dashboard'              => true,
					'se_access_backend'              => false,
					'se_view_orders'                 => false,
					'se_edit_orders'                 => false,
					'se_update_order_status'         => false,
					'se_view_products'               => true,
					'se_edit_products'               => true,
					'se_manage_inventory'            => true,
					'se_view_customers'              => false,
					'se_edit_customers'              => false,
					'se_view_analytics'              => false,
					'se_view_customer_analytics'     => false,
					'se_manage_coupons'              => false,
					'se_gift_cards_access'           => false,
					'se_gift_cards_create'           => false,
					'se_gift_cards_edit'             => false,
					'se_gift_cards_delete'           => false,
					'se_store_credit_access'         => false,
					'se_store_credit_create'         => false,
					'se_store_credit_edit'           => false,
					'se_store_credit_delete'         => false,
					'se_store_credit_refund'         => false,
					'se_manage_settings'             => false,
					'se_shipping_tracking'           => false,
					'se_print_documents'             => true,
				];

			case 'se_accountant':
				return [
					'read'                           => true,
					'se_access_frontend'             => true,
					'se_view_dashboard'              => true,
					'se_access_backend'              => false,
					'se_view_orders'                 => false,
					'se_edit_orders'                 => false,
					'se_update_order_status'         => false,
					'se_view_products'               => false,
					'se_edit_products'               => false,
					'se_manage_inventory'            => false,
					'se_view_customers'              => false,
					'se_edit_customers'              => false,
					'se_view_analytics'              => true,
					'se_view_customer_analytics'     => true,
					'se_manage_coupons'              => false,
					'se_gift_cards_access'           => true,
					'se_gift_cards_create'           => false,
					'se_gift_cards_edit'             => false,
					'se_gift_cards_delete'           => false,
					'se_store_credit_access'         => true,
					'se_store_credit_create'         => false,
					'se_store_credit_edit'           => false,
					'se_store_credit_delete'         => false,
					'se_store_credit_refund'         => false,
					'se_manage_settings'             => false,
					'se_shipping_tracking'           => false,
					'se_print_documents'             => false,
					'view_woocommerce_reports'       => true,
				];

			case 'se_store_manager':
				return [
					'read'                           => true,
					'edit_shop_orders'               => true,
					'read_shop_orders'               => true,
					'publish_shop_orders'            => true,
					'edit_published_shop_orders'     => true,
					'edit_private_shop_orders'       => true,
					'read_private_shop_orders'       => true,
					'edit_products'                  => true,
					'read_products'                  => true,
					'publish_products'               => true,
					'edit_published_products'        => true,
					'edit_private_products'          => true,
					'read_private_products'          => true,
					'manage_product_terms'           => true,
					'edit_product_terms'             => true,
					'assign_product_terms'           => true,
					'manage_woocommerce'             => true,
					'view_woocommerce_reports'       => true,
					'read_shop_explorer'             => true,
					'se_access_frontend'             => true,
					'se_access_backend'              => true,
					'se_view_dashboard'              => true,
					'se_view_orders'                 => true,
					'se_edit_orders'                 => true,
					'se_update_order_status'         => true,
					'se_view_products'               => true,
					'se_edit_products'               => true,
					'se_manage_inventory'            => true,
					'se_view_customers'              => true,
					'se_edit_customers'              => true,
					'se_view_analytics'              => true,
					'se_view_customer_analytics'     => true,
					'se_manage_coupons'              => true,
					'se_gift_cards_access'           => true,
					'se_gift_cards_create'           => true,
					'se_gift_cards_edit'             => true,
					'se_gift_cards_delete'           => true,
					'se_store_credit_access'         => true,
					'se_store_credit_create'         => true,
					'se_store_credit_edit'           => true,
					'se_store_credit_delete'         => true,
					'se_store_credit_refund'         => true,
					'se_manage_settings'             => true,
					'se_shipping_tracking'           => true,
					'se_print_documents'             => true,
				];

			case 'se_store_owner':
				return [
					'read'                           => true,
					'manage_options'                 => true,
					'edit_users'                     => true,
					'list_users'                     => true,
					'promote_users'                  => true,
					'create_users'                   => true,
					'delete_users'                   => true,
					'export'                         => true,
					'import'                         => true,
					'edit_shop_orders'               => true,
					'read_shop_orders'               => true,
					'delete_shop_orders'             => true,
					'publish_shop_orders'            => true,
					'edit_published_shop_orders'     => true,
					'edit_private_shop_orders'       => true,
					'read_private_shop_orders'       => true,
					'edit_products'                  => true,
					'read_products'                  => true,
					'delete_products'                => true,
					'publish_products'               => true,
					'edit_published_products'        => true,
					'edit_private_products'          => true,
					'read_private_products'          => true,
					'manage_product_terms'           => true,
					'edit_product_terms'             => true,
					'assign_product_terms'           => true,
					'manage_woocommerce'             => true,
					'view_woocommerce_reports'       => true,
					'read_shop_explorer'             => true,
					'manage_shop_explorer'           => true,
					'se_access_frontend'             => true,
					'se_access_backend'              => true,
					'se_full_access'                 => true,
					'se_view_dashboard'              => true,
					'se_view_orders'                 => true,
					'se_edit_orders'                 => true,
					'se_update_order_status'         => true,
					'se_view_products'               => true,
					'se_edit_products'               => true,
					'se_manage_inventory'            => true,
					'se_view_customers'              => true,
					'se_edit_customers'              => true,
					'se_view_analytics'              => true,
					'se_view_customer_analytics'     => true,
					'se_manage_coupons'              => true,
					'se_gift_cards_access'           => true,
					'se_gift_cards_create'           => true,
					'se_gift_cards_edit'             => true,
					'se_gift_cards_delete'           => true,
					'se_store_credit_access'         => true,
					'se_store_credit_create'         => true,
					'se_store_credit_edit'           => true,
					'se_store_credit_delete'         => true,
					'se_store_credit_refund'         => true,
					'se_manage_settings'             => true,
					'se_shipping_tracking'           => true,
					'se_print_documents'             => true,
				];

			default:
				return [];
		}
	}

	/**
	 * Get the effective capabilities for a role: default merged with any saved override.
	 *
	 * @param string $role_slug Role slug.
	 * @return array Merged capabilities
	 */
	public function get_effective_capabilities( string $role_slug ): array {
		$defaults  = $this->get_capabilities_for_role( $role_slug );
		$overrides = get_option( 'shopex_role_overrides', [] );

		if ( ! empty( $overrides[ $role_slug ] ) && is_array( $overrides[ $role_slug ] ) ) {
			return array_merge( $defaults, $overrides[ $role_slug ] );
		}

		return $defaults;
	}

	/**
	 * Save an override for a fixed role.
	 *
	 * @param string $role_slug    Role slug.
	 * @param array  $cap_changes  Map of capability => bool.
	 * @return bool
	 */
	public function save_role_override( string $role_slug, array $cap_changes ): bool {
		// Sanitize — only accept bool values for known caps.
		$safe = [];
		foreach ( $cap_changes as $cap => $value ) {
			$cap = sanitize_key( $cap );
			if ( $cap ) {
				$safe[ $cap ] = (bool) $value;
			}
		}

		$overrides = get_option( 'shopex_role_overrides', [] );
		if ( ! isset( $overrides[ $role_slug ] ) ) {
			$overrides[ $role_slug ] = [];
		}
		$overrides[ $role_slug ] = array_merge( $overrides[ $role_slug ], $safe );
		$saved = update_option( 'shopex_role_overrides', $overrides );

		// Apply to live WP role immediately.
		$this->sync_role_to_db( $role_slug );

		return $saved;
	}

	/**
	 * Remove the override for a fixed role, restoring code defaults.
	 *
	 * @param string $role_slug Role slug.
	 * @return bool
	 */
	public function reset_role_override( string $role_slug ): bool {
		$overrides = get_option( 'shopex_role_overrides', [] );
		unset( $overrides[ $role_slug ] );
		$saved = update_option( 'shopex_role_overrides', $overrides );

		// Re-apply code defaults to WP role.
		$this->sync_role_to_db( $role_slug );

		return $saved;
	}

	/**
	 * Sync the effective capabilities of a role to the WordPress DB role object.
	 * Adds caps that should be true; removes caps that should be false (for SE caps only).
	 *
	 * @param string $role_slug Role slug.
	 */
	private function sync_role_to_db( string $role_slug ): void {
		$role = get_role( $role_slug );
		if ( ! $role ) {
			return;
		}

		$effective = $this->get_effective_capabilities( $role_slug );

		foreach ( $effective as $cap => $grant ) {
			if ( $grant ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			} else {
				// Only remove SE-specific caps to avoid breaking WP/WC capabilities.
				if ( strpos( $cap, 'se_' ) === 0 && $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
	}

	/**
	 * Get login redirect settings.
	 *
	 * @return array
	 */
	public static function get_login_redirect_settings(): array {
		$defaults = [
			'enabled'       => true,
			'exempt_roles'  => [ 'se_store_owner', 'se_store_manager', 'se_product_manager' ],
			'disabled_for'  => [],
		];

		$stored = get_option( 'shopex_login_redirect', [] );
		return array_merge( $defaults, is_array( $stored ) ? $stored : [] );
	}

	/**
	 * Update login redirect settings.
	 *
	 * @param array $data Settings to save.
	 * @return bool
	 */
	public static function update_login_redirect_settings( array $data ): bool {
		$current  = self::get_login_redirect_settings();
		$merged   = array_merge( $current, $data );
		update_option( 'shopex_login_redirect', $merged );
		return true;
	}

	/**
	 * Get legacy role capabilities (backward compatibility)
	 *
	 * @return array Role capabilities
	 */
	public function get_role_capabilities(): array {
		return [
			// Basic WordPress
			'read' => true,

			// WooCommerce - Orders
			'edit_shop_orders'               => true,
			'read_shop_orders'               => true,
			'delete_shop_orders'             => false,
			'publish_shop_orders'            => true,
			'edit_published_shop_orders'     => true,
			'edit_private_shop_orders'       => true,
			'read_private_shop_orders'       => true,

			// WooCommerce - Products
			'edit_products'                  => true,
			'read_products'                  => true,
			'delete_products'                => false,
			'publish_products'               => true,
			'edit_published_products'        => true,
			'edit_private_products'          => true,
			'read_private_products'          => true,
			'manage_product_terms'           => true,
			'edit_product_terms'             => true,
			'assign_product_terms'           => true,

			// WooCommerce - Admin Access
			'manage_woocommerce'             => true,
			'view_woocommerce_reports'       => true,

			// Shop Explorer
			'read_shop_explorer'             => true,
			'manage_shop_explorer'           => false,

			// WordPress Admin - BLOCKED
			'manage_options'                 => false,
			'edit_users'                     => false,
			'list_users'                     => false,
			'create_users'                   => false,
			'delete_users'                   => false,
			'install_plugins'                => false,
			'activate_plugins'               => false,
			'update_plugins'                 => false,
			'delete_plugins'                 => false,
			'install_themes'                 => false,
			'switch_themes'                  => false,
			'update_themes'                  => false,
			'edit_theme_options'             => false,
			'edit_themes'                    => false,
			'delete_themes'                  => false,
		];
	}

	/**
	 * Reset role to default capabilities
	 *
	 * @return bool True on success
	 */
	public function reset_role(): bool {
		// Remove existing role
		remove_role( self::ROLE_SLUG );

		// Recreate with default capabilities
		return $this->maybe_create_role();
	}

	/**
	 * Get list of users with Shop Manager role
	 *
	 * @return array Array of user objects
	 */
	public function get_shop_managers(): array {
		$users = get_users( [
			'role'   => self::ROLE_SLUG,
			'fields' => [ 'ID', 'display_name', 'user_email' ],
		] );

		return $users;
	}

	/**
	 * Redirect users based on their role after admin_init
	 */
	public function redirect_by_role(): void {
		$user = wp_get_current_user();

		if ( ! $user || empty( $user->roles ) ) {
			return;
		}

		// Check if we're on wp-admin but not on Shop Explorer page
		if ( ! is_admin() || isset( $_GET['page'] ) ) {
			return;
		}

		// Never trap full administrators or Store Owners when they navigate standard wp-admin
		if ( in_array( 'administrator', (array) $user->roles, true ) || in_array( 'se_store_owner', (array) $user->roles, true ) ) {
			return;
		}

		// Get user's Shop Explorer role
		$se_role = $this->get_user_se_role( $user );

		if ( ! $se_role ) {
			return;
		}

		// Check if redirect has been disabled for this role
		$redirect_settings = self::get_login_redirect_settings();
		$disabled_for      = is_array( $redirect_settings['disabled_for'] ) ? $redirect_settings['disabled_for'] : [];

		if ( in_array( $se_role, $disabled_for, true ) ) {
			return;
		}

		// Redirect based on role access level
		$role_data = self::ROLES[ $se_role ] ?? null;
		if ( ! $role_data ) {
			return;
		}

		// Frontend-only roles redirect to frontend dashboard
		if ( 'frontend' === $role_data['access'] ) {
			wp_safe_redirect( self::get_frontend_dashboard_url() );
			exit;
		}

		// Backend and both access roles redirect to backend dashboard
		if ( in_array( $role_data['access'], [ 'backend', 'both' ], true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=shop-explorer' ) );
			exit;
		}

		// Legacy shop_manager redirect
		if ( in_array( self::ROLE_SLUG, (array) $user->roles, true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=shop-explorer' ) );
			exit;
		}
	}

	/**
	 * Get the frontend dashboard URL.
	 *
	 * @return string Frontend dashboard URL
	 */
	public static function get_frontend_dashboard_url(): string {
		$page_id = get_option( 'shop_explorer_dashboard_page_id' );
		if ( $page_id && get_post_status( $page_id ) === 'publish' ) {
			$url = get_permalink( $page_id );
			if ( ! empty( $url ) ) {
				return $url;
			}
		}
		return home_url( '/shop-explorer-dashboard/' );
	}

	/**
	 * Redirect users on login based on their role, respecting the login redirect settings.
	 * When Login Auto-Redirect is enabled, users are redirected to the frontend dashboard.
	 * When disabled for a role, users navigate to their standard WordPress destination.
	 *
	 * @param string $redirect_to URL to redirect to.
	 * @param string $request Requested redirect URL.
	 * @param object $user User object.
	 * @return string Redirect URL
	 */
	public function login_redirect_by_role( $redirect_to, $request, $user ): string {
		// Must have a valid user object.
		if ( ! isset( $user->roles ) || ! is_array( $user->roles ) ) {
			return $redirect_to;
		}

		$redirect_settings = self::get_login_redirect_settings();

		// Global redirect disabled — don't touch ANY user's redirect.
		if ( empty( $redirect_settings['enabled'] ) ) {
			return $redirect_to;
		}

		// Check if redirect has been explicitly disabled for this role by the admin.
		$disabled_for = is_array( $redirect_settings['disabled_for'] ) ? $redirect_settings['disabled_for'] : [];

		// ── Administrator & Store Owner (treated identically) ────────────────────
		$is_admin_or_owner = in_array( 'administrator', (array) $user->roles, true ) || in_array( 'se_store_owner', (array) $user->roles, true );
		if ( $is_admin_or_owner ) {
			// If redirect is disabled for Store Owner or Administrator, leave them alone (standard WP destination)
			if ( in_array( 'se_store_owner', $disabled_for, true ) || in_array( 'administrator', $disabled_for, true ) ) {
				return $redirect_to;
			}
			// When enabled, redirect to frontend dashboard
			return self::get_frontend_dashboard_url();
		}

		// ── Other SE roles ───────────────────────────────────────────────────────
		$se_role = $this->get_user_se_role( $user );

		// Regular WP user with no SE role — no change at all.
		if ( ! $se_role ) {
			return $redirect_to;
		}

		// If redirect has been disabled for this specific role, leave them alone.
		if ( in_array( $se_role, $disabled_for, true ) ) {
			return $redirect_to;
		}

		// All other SE roles with redirect enabled → frontend dashboard
		return self::get_frontend_dashboard_url();
	}

	/**
	 * Get user's Shop Explorer role
	 *
	 * @param WP_User $user User object.
	 * @return string|null Shop Explorer role slug or null
	 */
	private function get_user_se_role( $user ): ?string {
		if ( ! $user || empty( $user->roles ) ) {
			return null;
		}

		// Check for Shop Explorer roles
		foreach ( array_keys( self::ROLES ) as $role_slug ) {
			if ( in_array( $role_slug, $user->roles, true ) ) {
				return $role_slug;
			}
		}

		// Check legacy shop_manager role
		if ( in_array( self::ROLE_SLUG, $user->roles, true ) ) {
			return 'se_store_manager'; // Treat as Store Manager
		}

		return null;
	}

	/**
	 * Redirect Shop Managers to Shop Explorer dashboard on login (legacy)
	 */
	public function redirect_shop_managers(): void {
		$user = wp_get_current_user();

		if ( ! $user || ! in_array( self::ROLE_SLUG, $user->roles, true ) ) {
			return;
		}

		// Check if we're on wp-admin but not Shop Explorer page
		if ( is_admin() && ! isset( $_GET['page'] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=shop-explorer' ) );
			exit;
		}
	}

	/**
	 * Check if role exists
	 *
	 * @return bool True if role exists
	 */
	public function role_exists(): bool {
		return get_role( self::ROLE_SLUG ) !== null;
	}

	/**
	 * Get role info for API
	 *
	 * @return array Role information
	 */
	public function get_role_info(): array {
		$role = get_role( self::ROLE_SLUG );
		$users = $this->get_shop_managers();

		return [
			'role_exists'  => $role !== null,
			'role_name'    => self::ROLE_NAME,
			'role_slug'    => self::ROLE_SLUG,
			'user_count'   => count( $users ),
			'capabilities' => $role ? $role->capabilities : [],
		];
	}

	/**
	 * Get all Shop Explorer roles info for API
	 *
	 * @return array All roles information
	 */
	public function get_all_roles_info(): array {
		$roles_info = [];
		$overrides  = get_option( 'shopex_role_overrides', [] );

		// Add fixed Shop Explorer roles
		foreach ( self::ROLES as $slug => $role_data ) {
			$role  = get_role( $slug );
			$users = $this->get_users_by_role( $slug );

			$roles_info[ $slug ] = [
				'role_exists'  => $role !== null,
				'role_name'    => $role_data['name'],
				'role_slug'    => $slug,
				'access'       => $role_data['access'],
				'user_count'   => count( $users ),
				// Return the live DB capabilities so the UI reflects what is actually stored.
				'capabilities' => $role ? $role->capabilities : [],
				'is_fixed'     => true,
				'has_override' => ! empty( $overrides[ $slug ] ),
			];
		}

		// Add custom roles
		$custom_roles = get_option( 'shop_explorer_custom_roles', [] );
		foreach ( $custom_roles as $slug => $custom_role_data ) {
			$role = get_role( $slug );
			if ( $role ) {
				$users = $this->get_users_by_role( $slug );

				$roles_info[ $slug ] = [
					'role_exists'  => true,
					'role_name'    => $custom_role_data['name'],
					'role_slug'    => $slug,
					'access'       => $custom_role_data['access'] ?? 'both',
					'user_count'   => count( $users ),
					'capabilities' => $role->capabilities,
					'is_fixed'     => false,
					'has_override' => false,
					'description'  => $custom_role_data['description'] ?? '',
				];
			}
		}

		return $roles_info;
	}

	/**
	 * Get users by role
	 *
	 * @param string $role_slug Role slug.
	 * @return array Array of user objects
	 */
	public function get_users_by_role( string $role_slug ): array {
		$users = get_users( [
			'role'   => $role_slug,
			'fields' => [ 'ID', 'display_name', 'user_email' ],
		] );

		return $users;
	}

	/**
	 * Check if user has Shop Explorer role
	 *
	 * @param int $user_id User ID.
	 * @return bool True if user has Shop Explorer role
	 */
	public function user_has_se_role( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}

		return $this->get_user_se_role( $user ) !== null;
	}

	/**
	 * Check if user can access backend
	 *
	 * @param int $user_id User ID.
	 * @return bool True if user can access backend
	 */
	public function user_can_access_backend( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}

		// Administrators and Store Owners always have backend access
		if ( in_array( 'administrator', $user->roles, true ) || in_array( 'se_store_owner', $user->roles, true ) ) {
			return true;
		}

		$se_role = $this->get_user_se_role( $user );
		if ( ! $se_role ) {
			return false;
		}

		$role_data = self::ROLES[ $se_role ] ?? null;
		if ( ! $role_data ) {
			return false;
		}

		return in_array( $role_data['access'], [ 'backend', 'both' ], true );
	}

	/**
	 * Check if user can access frontend
	 *
	 * @param int $user_id User ID.
	 * @return bool True if user can access frontend
	 */
	public function user_can_access_frontend( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}

		// Administrators and Store Owners always have frontend access
		if ( in_array( 'administrator', $user->roles, true ) || in_array( 'se_store_owner', $user->roles, true ) ) {
			return true;
		}

		$se_role = $this->get_user_se_role( $user );
		if ( ! $se_role ) {
			return false;
		}

		$role_data = self::ROLES[ $se_role ] ?? null;
		if ( ! $role_data ) {
			return false;
		}

		return in_array( $role_data['access'], [ 'frontend', 'both' ], true );
	}

	/**
	 * Add Shop Explorer roles to WordPress user role dropdown
	 *
	 * @param array $roles All editable roles.
	 * @return array Modified roles array
	 */
	public function add_shop_explorer_roles_to_dropdown( $roles ) {
		// Make sure all Shop Explorer roles are in the list
		foreach ( self::ROLES as $slug => $role_data ) {
			$role_obj = get_role( $slug );
			if ( $role_obj ) {
				$roles[ $slug ] = [
					'name'         => $role_data['name'],
					'capabilities' => $role_obj->capabilities,
				];
			}
		}

		return $roles;
	}

	/**
	 * Dynamically grant custom capabilities to administrators, store owners, and WooCommerce shop managers.
	 *
	 * @param array $allcaps All capabilities of the user.
	 * @param array $caps Required capabilities.
	 * @param array $args Additional arguments.
	 * @param \WP_User $user The user object.
	 * @return array Modified capabilities.
	 */
	public function grant_custom_capabilities( $allcaps, $caps, $args, $user ) {
		$is_admin = ! empty( $allcaps['administrator'] );
		$is_store_owner = ! empty( $allcaps['se_store_owner'] ) || ( isset( $user->roles ) && in_array( 'se_store_owner', (array) $user->roles, true ) );

		if ( $is_admin || $is_store_owner ) {
			$allcaps['manage_options']             = true;
			$allcaps['manage_woocommerce']         = true;
			$allcaps['view_woocommerce_reports']   = true;
			$allcaps['read_shop_explorer']         = true;
			$allcaps['manage_shop_explorer']       = true;
			$allcaps['se_full_access']             = true;
			$allcaps['se_access_frontend']         = true;
			$allcaps['se_access_backend']          = true;
			$allcaps['se_view_dashboard']          = true;
			$allcaps['se_view_orders']             = true;
			$allcaps['se_edit_orders']             = true;
			$allcaps['se_update_order_status']     = true;
			$allcaps['se_view_products']           = true;
			$allcaps['se_edit_products']           = true;
			$allcaps['se_manage_inventory']        = true;
			$allcaps['se_view_customers']          = true;
			$allcaps['se_edit_customers']          = true;
			$allcaps['se_view_analytics']          = true;
			$allcaps['se_shipping_tracking']       = true;
			$allcaps['se_print_documents']         = true;
			$allcaps['se_view_customer_analytics'] = true;
			$allcaps['se_manage_coupons']          = true;
			$allcaps['se_manage_settings']         = true;
			$allcaps['edit_users']                 = true;
			$allcaps['list_users']                 = true;
			$allcaps['promote_users']              = true;
			$allcaps['create_users']               = true;
			$allcaps['delete_users']               = true;
			$allcaps['delete_shop_orders']         = true;
			$allcaps['delete_products']            = true;
			$allcaps['export']                     = true;
			$allcaps['import']                     = true;
		} elseif ( ! empty( $allcaps['manage_woocommerce'] ) ) {
			$allcaps['se_view_dashboard']          = true;
			$allcaps['se_access_frontend']         = true;
			$allcaps['se_access_backend']          = true;
			$allcaps['se_view_orders']             = true;
			$allcaps['se_edit_orders']             = true;
			$allcaps['se_update_order_status']     = true;
			$allcaps['se_view_products']           = true;
			$allcaps['se_edit_products']           = true;
			$allcaps['se_manage_inventory']        = true;
			$allcaps['se_view_customers']          = true;
			$allcaps['se_edit_customers']          = true;
			$allcaps['se_view_analytics']          = true;
			$allcaps['se_shipping_tracking']       = true;
			$allcaps['se_print_documents']         = true;
			$allcaps['se_view_customer_analytics'] = true;
			$allcaps['se_manage_coupons']          = true;
			$allcaps['se_manage_settings']         = true;
		}

		return $allcaps;
	}
}

