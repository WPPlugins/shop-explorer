<?php
/**
 * Settings Manager Class
 *
 * @package ShopExplorer\Admin
 * @since 1.0.0
 */

namespace SHOPEXPLORER\Admin;

use SHOPEXPLORER\Exceptions\SHOPEX_ConfigurationException;
use SHOPEXPLORER\GoogleSheets\SHOPEX_ServiceAccountAuth;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Settings Manager class
 *
 * Handles settings validation, storage, and migration
 *
 * @since 1.0.0
 */
class SHOPEX_SettingsManager {

	/**
	 * Settings option prefix
	 */
	const OPTION_PREFIX = 'shopex_';

	/**
	 * Default settings
	 *
	 * @var array
	 */
	private $default_settings = [
		'database_mode_enabled' => true,
		'google_sheets_mode_enabled' => false,
		'multivendor_enabled' => false,
		'auto_sync_enabled' => true,
		'sync_interval' => 300,
		'spreadsheet_url' => '',
		'sheet_names' => null,
		'sheet_configs' => null,
		'configured_sheets' => null,
		'sync_orders' => true,
		'sync_products' => false,
		'sync_customers' => false,
		'batch_size' => 100,
		'email_notifications' => false,
		'notification_email' => '',
		'sync_success_notifications' => false,
		'sync_error_notifications' => true,
		'default_spreadsheet_id' => '',
		'sheets_config' => [
			'orders_sheet_name' => 'Orders',
			'products_sheet_name' => 'Products',
			'vendors_sheet_name' => 'Vendors',
			'orders_spreadsheet_url' => '',
			'products_spreadsheet_url' => '',
			'vendors_spreadsheet_url' => '',
			'orders_spreadsheet_id' => '',
			'products_spreadsheet_id' => '',
			'vendors_spreadsheet_id' => '',
		],
		'order_field_mappings' => [
			'order_id' => 'Order ID',
			'status' => 'Status',
			'customer_name' => 'Customer Name',
			'customer_email' => 'Customer Email',
			'total' => 'Total',
			'date_created' => 'Date Created',
		],
		'product_field_mappings' => [
			'product_id' => 'Product ID',
			'name' => 'Product Name',
			'sku' => 'SKU',
			'stock_quantity' => 'Stock Quantity',
			'price' => 'Price',
			'status' => 'Status',
		],
	];

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function init_hooks() {
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'update_option_' . self::OPTION_PREFIX . 'database_mode_enabled', [ $this, 'validate_mode_settings' ], 10, 2 );
		add_action( 'update_option_' . self::OPTION_PREFIX . 'google_sheets_mode_enabled', [ $this, 'validate_mode_settings' ], 10, 2 );
		add_filter( 'pre_update_option_' . self::OPTION_PREFIX . 'google_credentials', [ $this, 'encrypt_credentials' ], 10, 2 );
		add_filter( 'option_' . self::OPTION_PREFIX . 'google_credentials', [ $this, 'decrypt_credentials' ] );
	}

	/**
	 * Register all settings
	 */
	public function register_settings() {
		// General settings
		register_setting( 'shop_explorer_general', self::OPTION_PREFIX . 'database_mode_enabled', [
			'type' => 'boolean',
			'sanitize_callback' => [ $this, 'sanitize_boolean' ],
			'default' => true,
		] );

		register_setting( 'shop_explorer_general', self::OPTION_PREFIX . 'google_sheets_mode_enabled', [
			'type' => 'boolean',
			'sanitize_callback' => [ $this, 'sanitize_boolean' ],
			'default' => false,
		] );

		register_setting( 'shop_explorer_general', self::OPTION_PREFIX . 'multivendor_enabled', [
			'type' => 'boolean',
			'sanitize_callback' => [ $this, 'sanitize_boolean' ],
			'default' => false,
		] );

		register_setting( 'shop_explorer_general', self::OPTION_PREFIX . 'auto_sync_enabled', [
			'type' => 'boolean',
			'sanitize_callback' => [ $this, 'sanitize_boolean' ],
			'default' => true,
		] );

		register_setting( 'shop_explorer_general', self::OPTION_PREFIX . 'sync_interval', [
			'type' => 'integer',
			'sanitize_callback' => [ $this, 'sanitize_sync_interval' ],
			'default' => 300,
		] );

		// Google Sheets settings
		register_setting( 'shop_explorer_google_sheets', self::OPTION_PREFIX . 'google_credentials', [
			'type' => 'string',
			'sanitize_callback' => [ $this, 'sanitize_credentials' ],
		] );

		register_setting( 'shop_explorer_google_sheets', self::OPTION_PREFIX . 'default_spreadsheet_id', [
			'type' => 'string',
			'sanitize_callback' => [ $this, 'sanitize_spreadsheet_id' ],
		] );

		register_setting( 'shop_explorer_google_sheets', self::OPTION_PREFIX . 'sheets_config', [
			'type' => 'array',
			'sanitize_callback' => [ $this, 'sanitize_sheets_config' ],
		] );

		// Field mapping settings
		register_setting( 'shop_explorer_field_mapping', self::OPTION_PREFIX . 'order_field_mappings', [
			'type' => 'array',
			'sanitize_callback' => [ $this, 'sanitize_field_mappings' ],
		] );

		register_setting( 'shop_explorer_field_mapping', self::OPTION_PREFIX . 'product_field_mappings', [
			'type' => 'array',
			'sanitize_callback' => [ $this, 'sanitize_field_mappings' ],
		] );
	}

	/**
	 * Sanitize boolean values
	 *
	 * @param mixed $value
	 * @return bool
	 */
	public function sanitize_boolean( $value ) {
		return (bool) $value;
	}

	/**
	 * Sanitize sync interval
	 *
	 * @param mixed $value
	 * @return int
	 * @throws ConfigurationException
	 */
	public function sanitize_sync_interval( $value ) {
		$value = intval( $value );
		$allowed_intervals = [ 300, 600, 1800, 3600 ]; // 5min, 10min, 30min, 1hour

		if ( ! in_array( $value, $allowed_intervals, true ) ) {
			add_settings_error(
				'shop_explorer_sync_interval',
				'invalid_sync_interval',
				__( 'Invalid sync interval. Please select a valid option.', 'shop-explorer' )
			);
			return 300; // Default to 5 minutes
		}

		return $value;
	}

	/**
	 * Sanitize Google credentials
	 *
	 * @param mixed $value
	 * @return string
	 */
	public function sanitize_credentials( $value ) {
		if ( empty( $value ) ) {
			return '';
		}

		// Validate JSON structure
		$decoded = json_decode( $value, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			add_settings_error(
				'shop_explorer_google_credentials',
				'invalid_credentials_format',
				__( 'Invalid credentials format. Please provide valid JSON.', 'shop-explorer' )
			);
			return '';
		}

		// Validate required fields
		$required_fields = [ 'client_id', 'client_secret', 'redirect_uris' ];
		foreach ( $required_fields as $field ) {
			if ( ! isset( $decoded[ $field ] ) ) {
				add_settings_error(
					'shop_explorer_google_credentials',
					'missing_credential_field',
					/* translators: %s: Minimum required credential field client_id, client_secret, redirect_uris */
					sprintf( __( 'Missing required credential field: %s', 'shop-explorer' ), $field )
				);
				return '';
			}
		}

		return sanitize_textarea_field( $value );
	}

	/**
	 * Sanitize spreadsheet ID
	 *
	 * @param mixed $value
	 * @return string
	 */
	public function sanitize_spreadsheet_id( $value ) {
		$value = sanitize_text_field( $value );

		// Basic validation for Google Sheets ID format
		if ( ! empty( $value ) && ! preg_match( '/^[a-zA-Z0-9-_]{44}$/', $value ) ) {
			add_settings_error(
				'shop_explorer_default_spreadsheet_id',
				'invalid_spreadsheet_id',
				__( 'Invalid spreadsheet ID format.', 'shop-explorer' )
			);
			return '';
		}

		return $value;
	}

	/**
	 * Sanitize sheets configuration
	 *
	 * @param mixed $value
	 * @return array
	 */
	public function sanitize_sheets_config( $value ) {
		if ( ! is_array( $value ) ) {
			return $this->default_settings['sheets_config'];
		}

		$sanitized = [];
		$allowed_keys = [
			'orders_sheet_name',
			'products_sheet_name',
			'vendors_sheet_name',
			'orders_spreadsheet_url',
			'products_spreadsheet_url',
			'vendors_spreadsheet_url',
			'orders_spreadsheet_id',
			'products_spreadsheet_id',
			'vendors_spreadsheet_id',
		];

		foreach ( $allowed_keys as $key ) {
			if ( isset( $value[ $key ] ) ) {
				if ( strpos( $key, '_url' ) !== false ) {
					// Sanitize URLs
					$sanitized[ $key ] = esc_url_raw( $value[ $key ] );
				} else {
					// Sanitize text fields
					$sanitized[ $key ] = sanitize_text_field( $value[ $key ] );
				}

				// Ensure sheet names are not empty (but allow empty URLs and IDs)
				if ( strpos( $key, '_sheet_name' ) !== false && empty( $sanitized[ $key ] ) ) {
					$sanitized[ $key ] = $this->default_settings['sheets_config'][ $key ];
				}
			} else {
				$sanitized[ $key ] = $this->default_settings['sheets_config'][ $key ] ?? '';
			}
		}

		return $sanitized;
	}

	/**
	 * Sanitize field mappings
	 *
	 * @param mixed $value
	 * @return array
	 */
	public function sanitize_field_mappings( $value ) {
		if ( ! is_array( $value ) ) {
			return [];
		}

		$sanitized = [];
		foreach ( $value as $field => $column ) {
			$sanitized[ sanitize_key( $field ) ] = sanitize_text_field( $column );
		}

		return $sanitized;
	}

	/**
	 * Validate mode settings
	 *
	 * @param mixed $old_value
	 * @param mixed $new_value
	 */
	public function validate_mode_settings( $old_value, $new_value ) {
		$database_enabled = get_option( self::OPTION_PREFIX . 'database_mode_enabled', true );
		$sheets_enabled = get_option( self::OPTION_PREFIX . 'google_sheets_mode_enabled', false );

		// Ensure at least one mode is enabled
		if ( ! $database_enabled && ! $sheets_enabled ) {
			add_settings_error(
				'shop_explorer_modes',
				'no_mode_enabled',
				__( 'At least one management mode must be enabled.', 'shop-explorer' )
			);

			// Revert to database mode
			update_option( self::OPTION_PREFIX . 'database_mode_enabled', true );
		}
	}

	/**
	 * Encrypt credentials before storage
	 *
	 * @param mixed $new_value
	 * @param mixed $old_value
	 * @return string
	 */
	public function encrypt_credentials( $new_value, $old_value ) {
		if ( empty( $new_value ) ) {
			return '';
		}

		// Use WordPress built-in encryption if available
		if ( function_exists( 'wp_salt' ) ) {
			$key = wp_salt( 'secure_auth' );
			return base64_encode( openssl_encrypt( $new_value, 'AES-256-CBC', $key, 0, substr( $key, 0, 16 ) ) );
		}

		return $new_value;
	}

	/**
	 * Decrypt credentials after retrieval
	 *
	 * @param mixed $value
	 * @return string
	 */
	public function decrypt_credentials( $value ) {
		if ( empty( $value ) ) {
			return '';
		}

		// Use WordPress built-in decryption if available
		if ( function_exists( 'wp_salt' ) && base64_decode( $value, true ) !== false ) {
			$key = wp_salt( 'secure_auth' );
			$decrypted = openssl_decrypt( base64_decode( $value ), 'AES-256-CBC', $key, 0, substr( $key, 0, 16 ) );
			return $decrypted !== false ? $decrypted : $value;
		}

		return $value;
	}

	/**
	 * Export settings configuration
	 *
	 * @return array
	 */
	public function export_settings() {
		$settings = [];

		foreach ( $this->default_settings as $key => $default ) {
			$settings[ $key ] = get_option( self::OPTION_PREFIX . $key, $default );
		}

		// Don't export sensitive credentials
		unset( $settings['google_credentials'] );

		return $settings;
	}

	/**
	 * Import settings configuration
	 *
	 * @param array $settings
	 * @return bool
	 * @throws ConfigurationException
	 */
	public function import_settings( array $settings ) {
		try {
			foreach ( $settings as $key => $value ) {
				if ( array_key_exists( $key, $this->default_settings ) ) {
					update_option( self::OPTION_PREFIX . $key, $value );
				}
			}

			// Validate imported settings
			$this->validate_configuration();

			return true;

		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Validate current configuration
	 *
	 * @return bool
	 * @throws ConfigurationException
	 */
	public function validate_configuration() {
		$errors = [];

		// Check mode settings
		$database_enabled = get_option( self::OPTION_PREFIX . 'database_mode_enabled', true );
		$sheets_enabled = get_option( self::OPTION_PREFIX . 'google_sheets_mode_enabled', false );

		if ( ! $database_enabled && ! $sheets_enabled ) {
			$errors[] = __( 'At least one management mode must be enabled.', 'shop-explorer' );
		}

		// Check Google Sheets configuration if enabled
		if ( $sheets_enabled ) {
			// Check if ServiceAccountAuth has credentials
			$auth_manager = new SHOPEX_ServiceAccountAuth();
			if ( ! $auth_manager->has_credentials() ) {
				$errors[] = __( 'Google Sheets credentials are required when Google Sheets mode is enabled.', 'shop-explorer' );
			}
		}

		// Check sync interval
		$sync_interval = get_option( self::OPTION_PREFIX . 'sync_interval', 300 );
		$allowed_intervals = [ 60, 300, 600, 900, 1800, 3600, 7200 ];
		if ( ! in_array( (int) $sync_interval, $allowed_intervals, true ) ) {
			$errors[] = __( 'Invalid sync interval configured.', 'shop-explorer' );
		}

		if ( ! empty( $errors ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Reset settings to defaults
	 *
	 * @return bool
	 */
	public function reset_to_defaults() {
		foreach ( $this->default_settings as $key => $value ) {
			update_option( self::OPTION_PREFIX . $key, $value );
		}

		// Clear credentials
		delete_option( self::OPTION_PREFIX . 'google_credentials' );

		return true;
	}

	/**
	 * Get setting value with default fallback
	 *
	 * @param string $key
	 * @param mixed  $default
	 * @return mixed
	 */
	public function get_setting( $key, $default = null ) {
		$option_key = self::OPTION_PREFIX . $key;

		if ( $default === null && isset( $this->default_settings[ $key ] ) ) {
			$default = $this->default_settings[ $key ];
		}

		return get_option( $option_key, $default );
	}

	/**
	 * Update setting value
	 *
	 * @param string $key
	 * @param mixed  $value
	 * @return bool
	 */
	public function update_setting( $key, $value ) {
		$option_key = self::OPTION_PREFIX . $key;
		return update_option( $option_key, $value );
	}

	/**
	 * Delete setting
	 *
	 * @param string $key
	 * @return bool
	 */
	public function delete_setting( $key ) {
		$option_key = self::OPTION_PREFIX . $key;
		return delete_option( $option_key );
	}
}
