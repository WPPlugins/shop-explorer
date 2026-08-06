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
	}

	/**
	 * Create all Shop Explorer roles if they don't exist
	 *
	 * @return bool True if all roles were created or already exist
	 */
	public function maybe_create_roles(): bool {
		$success = true;

		foreach ( self::ROLES as $slug => $role_data ) {
			if ( ! get_role( $slug ) ) {
				$capabilities = $this->get_capabilities_for_role( $slug );
				$role = add_role( $slug, $role_data['name'], $capabilities );
				if ( null === $role ) {
					$success = false;
				}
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
	 * Get capabilities for a specific role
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
					'se_view_orders'                 => true,
					'se_update_order_status'         => true,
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
					'se_view_products'               => true,
					'se_edit_products'               => true,
					'se_manage_inventory'            => true,
				];

			case 'se_accountant':
				return [
					'read'                           => true,
					'se_access_frontend'             => true,
					'se_view_dashboard'              => true,
					'se_view_analytics'              => true,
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
					'se_view_orders'                 => true,
					'se_edit_orders'                 => true,
					'se_view_products'               => true,
					'se_edit_products'               => true,
					'se_view_customers'              => true,
					'se_edit_customers'              => true,
					'se_view_analytics'              => true,
					'se_manage_settings'             => true,
				];

			case 'se_store_owner':
				return [
					'read'                           => true,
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
					'se_view_orders'                 => true,
					'se_edit_orders'                 => true,
					'se_view_products'               => true,
					'se_edit_products'               => true,
					'se_view_customers'              => true,
					'se_edit_customers'              => true,
					'se_view_analytics'              => true,
					'se_manage_settings'             => true,
				];

			default:
				return [];
		}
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

		// Get user's Shop Explorer role
		$se_role = $this->get_user_se_role( $user );

		if ( ! $se_role ) {
			return;
		}

		// Redirect based on role access level
		$role_data = self::ROLES[ $se_role ] ?? null;
		if ( ! $role_data ) {
			return;
		}

		// Frontend-only roles redirect to frontend dashboard
		if ( 'frontend' === $role_data['access'] ) {
			wp_safe_redirect( home_url( '/shop-explorer-dashboard/' ) );
			exit;
		}

		// Backend and both access roles redirect to backend dashboard
		if ( in_array( $role_data['access'], [ 'backend', 'both' ], true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=shop-explorer' ) );
			exit;
		}

		// Legacy shop_manager redirect
		if ( in_array( self::ROLE_SLUG, $user->roles, true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=shop-explorer' ) );
			exit;
		}
	}

	/**
	 * Redirect users on login based on their role
	 *
	 * @param string $redirect_to URL to redirect to.
	 * @param string $request Requested redirect URL.
	 * @param object $user User object.
	 * @return string Redirect URL
	 */
	public function login_redirect_by_role( $redirect_to, $request, $user ): string {
		// Check if we have a valid user
		if ( ! isset( $user->roles ) || ! is_array( $user->roles ) ) {
			return $redirect_to;
		}

		// Treat administrators as Store Owner
		if ( in_array( 'administrator', $user->roles, true ) ) {
			return admin_url( 'admin.php?page=shop-explorer' );
		}

		// Get user's Shop Explorer role
		$se_role = $this->get_user_se_role( $user );

		if ( ! $se_role ) {
			return $redirect_to;
		}

		// Get role access configuration
		$role_data = self::ROLES[ $se_role ] ?? null;
		if ( ! $role_data ) {
			return $redirect_to;
		}

		// Redirect based on role access
		switch ( $role_data['access'] ) {
			case 'frontend':
				return home_url( '/shop-explorer-dashboard/' );

			case 'backend':
			case 'both':
				return admin_url( 'admin.php?page=shop-explorer' );

			default:
				return $redirect_to;
		}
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

		// Add fixed Shop Explorer roles
		foreach ( self::ROLES as $slug => $role_data ) {
			$role = get_role( $slug );
			$users = $this->get_users_by_role( $slug );

			$roles_info[ $slug ] = [
				'role_exists'  => $role !== null,
				'role_name'    => $role_data['name'],
				'role_slug'    => $slug,
				'access'       => $role_data['access'],
				'user_count'   => count( $users ),
				'capabilities' => $role ? $role->capabilities : [],
				'is_fixed'     => true, // All predefined roles are fixed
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
					'is_fixed'     => false, // Custom roles are editable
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

		// Administrators always have backend access
		if ( in_array( 'administrator', $user->roles, true ) ) {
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

		// Administrators always have frontend access
		if ( in_array( 'administrator', $user->roles, true ) ) {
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
}
