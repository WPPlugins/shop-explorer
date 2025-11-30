<?php
/**
 * Product Synchronization Manager Class
 *
 * @package ShopExplorer\Modules
 * @since 1.0.0
 */

namespace SHOPEXPLORER\Modules;

use SHOPEXPLORER\GoogleSheets\SheetDataSync;
use SHOPEXPLORER\Models\ProductDataModel;
use SHOPEXPLORER\Models\SyncDataModel;
use SHOPEXPLORER\Database\DatabaseManager;
use SHOPEXPLORER\Exceptions\SyncException;
use SHOPEXPLORER\Auth\AuthenticationManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Product Synchronization Manager class
 *
 * Handles product synchronization between WooCommerce and Google Sheets
 *
 * @since 1.0.0
 */
class SHOPEX_ProductSyncManager {

	/**
	 * Sheet data sync instance
	 *
	 * @var SheetDataSync
	 */
	private $sheet_sync;

	/**
	 * Database manager instance
	 *
	 * @var DatabaseManager
	 */
	private $database_manager;

	/**
	 * Authentication manager instance
	 *
	 * @var AuthenticationManager
	 */
	private $auth_manager;

	/**
	 * Product manager instance
	 *
	 * @var ProductManager
	 */
	private $product_manager;

	/**
	 * Field mapping configuration
	 *
	 * @var array
	 */
	private $field_mappings = [];

	/**
	 * Real-time sync enabled
	 *
	 * @var bool
	 */
	private $real_time_sync = true;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->sheet_sync = new SheetDataSync();
		$this->database_manager = new DatabaseManager();
		$this->auth_manager = new AuthenticationManager();
		$this->product_manager = new ProductManager();
		$this->init_field_mappings();
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks for real-time sync
	 */
	private function init_hooks() {
		if ( $this->real_time_sync ) {
			// Hook into WooCommerce product events
			add_action( 'woocommerce_update_product', [ $this, 'on_product_update' ], 20, 1 );
			add_action( 'woocommerce_new_product', [ $this, 'on_product_create' ], 20, 1 );
			add_action( 'woocommerce_delete_product', [ $this, 'on_product_delete' ], 20, 1 );

			// Hook into stock changes
			add_action( 'woocommerce_product_set_stock', [ $this, 'on_stock_change' ], 20, 1 );
			add_action( 'woocommerce_variation_set_stock', [ $this, 'on_stock_change' ], 20, 1 );

			// Hook into price changes
			add_action( 'woocommerce_product_object_updated_props', [ $this, 'on_product_props_update' ], 20, 2 );
		}
	}

	/**
	 * Sync products to Google Sheets
	 *
	 * @param array  $product_ids Array of product IDs to sync
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $options Sync options
	 * @return SyncDataModel
	 * @throws SyncException
	 */
	public function sync_products_to_sheets( $product_ids, $spreadsheet_id, $options = [] ) {
		try {
			// Check permissions
			if ( ! $this->auth_manager->check_permissions( AuthenticationManager::CAPABILITY_SYNC_DATA ) ) {
								return false;

			}

			$sync_data = new SyncDataModel( [
				'entity_type' => 'product',
				'operation' => 'sync',
				'direction' => 'to_sheets',
				'source_data' => [
					'product_ids' => $product_ids,
					'count' => count( $product_ids ),
				],
			] );

			$sync_data->mark_processing();

			// Get products data
			$products = [];
			foreach ( $product_ids as $product_id ) {
				$product = $this->product_manager->get_product( $product_id );
				if ( $product ) {
					$products[] = $product;
				}
			}

			if ( empty( $products ) ) {
				$sync_data->mark_failed( 'No valid products found to sync' );
				return $sync_data;
			}

			// Get sheet configuration
			$sheet_name = $options['sheet_name'] ?? 'Products';
			$append_mode = $options['append_mode'] ?? false;
			$include_variations = $options['include_variations'] ?? true;

			// Include product variations if requested
			if ( $include_variations ) {
				$products = $this->include_product_variations( $products );
			}

			// Perform sync
			if ( $append_mode ) {
				$result = $this->append_products_to_sheet( $spreadsheet_id, $products, $sheet_name );
			} else {
				$result = $this->sheet_sync->sync_products_to_sheets( $spreadsheet_id, $products, $sheet_name );
			}

			if ( $result->is_completed() ) {
				$sync_data->mark_completed( [
					'synced_products' => count( $products ),
					'sheet_name' => $sheet_name,
				] );
			} else {
				$sync_data->mark_failed( 'Sheet sync operation failed' );
			}

			return $sync_data;

		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Sync products from Google Sheets
	 *
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $options Sync options
	 * @return SyncDataModel
	 * @throws SyncException
	 */
	public function sync_products_from_sheets( $spreadsheet_id, $options = [] ) {
		try {
			// Check permissions
			if ( ! $this->auth_manager->check_permissions( AuthenticationManager::CAPABILITY_SYNC_DATA ) ) {
								return false;

			}

			$sync_data = new SyncDataModel( [
				'entity_type' => 'product',
				'operation' => 'sync',
				'direction' => 'from_sheets',
				'source_data' => [ 'spreadsheet_id' => $spreadsheet_id ],
			] );

			$sync_data->mark_processing();

			// Get sheet configuration
			$sheet_name = $options['sheet_name'] ?? 'Products';
			$update_existing = $options['update_existing'] ?? true;
			$create_new = $options['create_new'] ?? false;
			$update_stock_only = $options['update_stock_only'] ?? false;

			// Get products from sheets
			$sheet_products = $this->sheet_sync->sync_products_from_sheets( $spreadsheet_id, $sheet_name );

			if ( empty( $sheet_products ) ) {
				$sync_data->mark_completed( [ 'message' => 'No products found in sheet' ] );
				return $sync_data;
			}

			$results = [
				'total_products' => count( $sheet_products ),
				'updated_products' => 0,
				'created_products' => 0,
				'skipped_products' => 0,
				'stock_updates' => 0,
				'errors' => [],
			];

			foreach ( $sheet_products as $sheet_product ) {
				try {
					$existing_product = $this->product_manager->get_product( $sheet_product->product_id );

					if ( $existing_product ) {
						// Update existing product
						if ( $update_existing ) {
							if ( $update_stock_only ) {
								// Only update stock levels
								$success = $this->update_product_stock_from_sheet( $existing_product, $sheet_product );
								if ( $success ) {
									$results['stock_updates']++;
								}
							} else {
								// Full product update
								$update_data = $this->prepare_product_update_data( $sheet_product, $existing_product );

								if ( ! empty( $update_data ) ) {
									$success = $this->product_manager->update_product( $sheet_product->product_id, $update_data );

									if ( $success ) {
										$results['updated_products']++;
									} else {
										$results['errors'][] = "Failed to update product ID: {$sheet_product->product_id}";
									}
								} else {
									$results['skipped_products']++;
								}
							}
						} else {
							$results['skipped_products']++;
						}
					} else {
						// Create new product
						if ( $create_new ) {
							$new_product_id = $this->create_product_from_sheet_data( $sheet_product );

							if ( $new_product_id ) {
								$results['created_products']++;
							} else {
								$results['errors'][] = 'Failed to create product from sheet data';
							}
						} else {
							$results['skipped_products']++;
						}
					}
				} catch ( \Exception $e ) {
								return false;
				}
			}

			$sync_data->mark_completed( $results );
			return $sync_data;

		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Real-time stock level synchronization
	 *
	 * @param array  $stock_updates Array of product_id => stock_quantity
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $options Sync options
	 * @return SyncDataModel
	 * @throws SyncException
	 */
	public function real_time_stock_sync( $stock_updates, $spreadsheet_id, $options = [] ) {
		try {
			$sync_data = new SyncDataModel( [
				'entity_type' => 'product',
				'operation' => 'stock_update',
				'direction' => 'to_sheets',
				'source_data' => [ 'stock_updates' => $stock_updates ],
			] );

			$sync_data->mark_processing();

			$sheet_name = $options['sheet_name'] ?? 'Products';
			$sheets_manager = $this->sheet_sync->sheets_manager;

			// Get current sheet data to find row positions
			$sheet_data = $sheets_manager->get_spreadsheet_data( $spreadsheet_id, $sheet_name . '!A:M' );

			if ( empty( $sheet_data ) ) {
								return false;

			}

			// Find header row and product ID column
			$headers = $sheet_data[0];
			$product_id_col = array_search( 'product_id', $headers );
			$stock_col = array_search( 'stock_quantity', $headers );
			$stock_status_col = array_search( 'stock_status', $headers );

			if ( $product_id_col === false || $stock_col === false ) {
								return false;

			}

			$batch_updates = [];
			$updated_count = 0;

			// Process each stock update
			foreach ( $stock_updates as $product_id => $stock_quantity ) {
				// Find the row for this product
				$row_index = $this->find_product_row( $sheet_data, $product_id, $product_id_col );

				if ( $row_index !== false ) {
					$row_number = $row_index + 1; // Convert to 1-based indexing

					// Update stock quantity
					$stock_col_letter = $this->get_column_letter( $stock_col + 1 );
					$batch_updates[] = [
						'range' => $sheet_name . '!' . $stock_col_letter . $row_number,
						'values' => [ [ $stock_quantity ] ],
					];

					// Update stock status if column exists
					if ( $stock_status_col !== false ) {
						$stock_status = $stock_quantity > 0 ? 'instock' : 'outofstock';
						$status_col_letter = $this->get_column_letter( $stock_status_col + 1 );
						$batch_updates[] = [
							'range' => $sheet_name . '!' . $status_col_letter . $row_number,
							'values' => [ [ $stock_status ] ],
						];
					}

					$updated_count++;
				}
			}

			// Perform batch update
			if ( ! empty( $batch_updates ) ) {
				$success = $sheets_manager->batch_update_spreadsheet( $spreadsheet_id, $batch_updates );

				if ( $success ) {
					$sync_data->mark_completed( [
						'updated_products' => $updated_count,
						'total_updates' => count( $batch_updates ),
					] );
				} else {
					$sync_data->mark_failed( 'Batch update failed' );
				}
			} else {
				$sync_data->mark_completed( [ 'message' => 'No matching products found for update' ] );
			}

			return $sync_data;

		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Sync product variations and custom attributes
	 *
	 * @param int    $product_id Product ID
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $options Sync options
	 * @return bool
	 * @throws SyncException
	 */
	public function sync_product_variations( $product_id, $spreadsheet_id, $options = [] ) {
		try {
			$product = $this->product_manager->get_product( $product_id );
			if ( ! $product ) {
								return false;

			}

			// Only process variable products
			if ( $product->type !== 'variable' ) {
				return true; // Not an error, just not applicable
			}

			// Get product variations
			if ( function_exists( 'wc_get_product' ) ) {
				$wc_product = wc_get_product( $product_id );
				if ( $wc_product && $wc_product->is_type( 'variable' ) ) {
					$variations = $wc_product->get_children();

					if ( ! empty( $variations ) ) {
						$this->sync_variations_to_sheet( $variations, $spreadsheet_id, $options );
					}
				}
			}

			// Sync custom attributes
			if ( ! empty( $options['sync_attributes'] ) ) {
				$this->sync_product_attributes( $product, $spreadsheet_id, $options );
			}

			return true;

		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Handle product update event
	 *
	 * @param int $product_id Product ID
	 */
	public function on_product_update( $product_id ) {
		if ( ! $this->real_time_sync ) {
			return;
		}

		// Get spreadsheet configuration
		$spreadsheet_config = $this->get_spreadsheet_config();
		if ( ! $spreadsheet_config ) {
			return;
		}

		// Queue sync operation
		try {
			$this->sync_products_to_sheets( [ $product_id ], $spreadsheet_config['spreadsheet_id'], [
				'sheet_name' => $spreadsheet_config['products_sheet'] ?? 'Products',
				'append_mode' => false,
			] );
		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Handle product creation event
	 *
	 * @param int $product_id Product ID
	 */
	public function on_product_create( $product_id ) {
		if ( ! $this->real_time_sync ) {
			return;
		}

		// Get spreadsheet configuration
		$spreadsheet_config = $this->get_spreadsheet_config();
		if ( ! $spreadsheet_config ) {
			return;
		}

		// Queue sync operation for new product
		try {
			$this->sync_products_to_sheets( [ $product_id ], $spreadsheet_config['spreadsheet_id'], [
				'sheet_name' => $spreadsheet_config['products_sheet'] ?? 'Products',
				'append_mode' => true, // Append new products
			] );
		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Handle product deletion event
	 *
	 * @param int $product_id Product ID
	 */
	public function on_product_delete( $product_id ) {
		if ( ! $this->real_time_sync ) {
			return;
		}

		// Note: For deletions, we might want to mark the product as deleted
		// rather than removing the row entirely for audit purposes
		$this->mark_product_as_deleted( $product_id );
	}

	/**
	 * Handle stock change event
	 *
	 * @param \WC_Product $product WooCommerce product
	 */
	public function on_stock_change( $product ) {
		if ( ! $this->real_time_sync || ! $product instanceof \WC_Product ) {
			return;
		}

		$product_id = $product->get_id();
		$stock_quantity = $product->get_stock_quantity();

		// Get spreadsheet configuration
		$spreadsheet_config = $this->get_spreadsheet_config();
		if ( ! $spreadsheet_config ) {
			return;
		}

		// Perform real-time stock sync
		try {
			$this->real_time_stock_sync(
				[ $product_id => $stock_quantity ],
				$spreadsheet_config['spreadsheet_id'],
				[ 'sheet_name' => $spreadsheet_config['products_sheet'] ?? 'Products' ]
			);
		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Handle product properties update
	 *
	 * @param \WC_Product $product WooCommerce product
	 * @param array       $updated_props Updated properties
	 */
	public function on_product_props_update( $product, $updated_props ) {
		if ( ! $this->real_time_sync || ! $product instanceof \WC_Product ) {
			return;
		}

		// Check if price-related properties were updated
		$price_props = [ 'regular_price', 'sale_price', 'price' ];
		$price_updated = array_intersect( $price_props, $updated_props );

		if ( ! empty( $price_updated ) ) {
			$this->on_product_update( $product->get_id() );
		}
	}

	/**
	 * Set field mappings for product sync
	 *
	 * @param array $custom_mappings Custom field mappings
	 * @return bool
	 */
	public function set_field_mappings( $custom_mappings ) {
		try {
			$this->field_mappings = array_merge( $this->field_mappings, $custom_mappings );
			$this->sheet_sync->set_field_mappings( 'product', $this->field_mappings );

			// Save mappings to database
			update_option( 'shopex_product_field_mappings', $this->field_mappings );

			return true;

		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Get current field mappings
	 *
	 * @return array
	 */
	public function get_field_mappings() {
		return $this->field_mappings;
	}

	/**
	 * Enable or disable real-time sync
	 *
	 * @param bool $enabled Whether to enable real-time sync
	 */
	public function set_real_time_sync( $enabled ) {
		$this->real_time_sync = (bool) $enabled;
		update_option( 'shopex_real_time_sync', $this->real_time_sync );
	}

	/**
	 * Initialize default field mappings
	 */
	private function init_field_mappings() {
		// Load saved mappings or use defaults
		$saved_mappings = get_option( 'shopex_product_field_mappings', [] );

		$default_mappings = [
			'product_id' => 'A',
			'name' => 'B',
			'sku' => 'C',
			'stock_quantity' => 'D',
			'price' => 'E',
			'regular_price' => 'F',
			'sale_price' => 'G',
			'stock_status' => 'H',
			'manage_stock' => 'I',
			'type' => 'J',
			'status' => 'K',
			'vendor_id' => 'L',
			'last_modified' => 'M',
		];

		$this->field_mappings = array_merge( $default_mappings, $saved_mappings );
		$this->sheet_sync->set_field_mappings( 'product', $this->field_mappings );

		// Load real-time sync setting
		$this->real_time_sync = get_option( 'shopex_real_time_sync', true );
	}

	/**
	 * Include product variations in sync
	 *
	 * @param array $products Products array
	 * @return array Products with variations
	 */
	private function include_product_variations( $products ) {
		$all_products = $products;

		foreach ( $products as $product ) {
			if ( $product->type === 'variable' && function_exists( 'wc_get_product' ) ) {
				$wc_product = wc_get_product( $product->product_id );
				if ( $wc_product && $wc_product->is_type( 'variable' ) ) {
					$variations = $wc_product->get_children();

					foreach ( $variations as $variation_id ) {
						$variation_product = $this->product_manager->get_product( $variation_id );
						if ( $variation_product ) {
							$all_products[] = $variation_product;
						}
					}
				}
			}
		}

		return $all_products;
	}

	/**
	 * Append products to sheet
	 *
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $products Products array
	 * @param string $sheet_name Sheet name
	 * @return SyncDataModel
	 */
	private function append_products_to_sheet( $spreadsheet_id, $products, $sheet_name ) {
		$sync_data = new SyncDataModel( [
			'entity_type' => 'product',
			'operation' => 'append',
			'direction' => 'to_sheets',
		] );

		try {
			$sheets_manager = $this->sheet_sync->sheets_manager;

			// Prepare rows data
			$rows = [];
			foreach ( $products as $product ) {
				$rows[] = $product->to_sheets_row();
			}

			// Append to sheet
			$range = $sheet_name . '!A:M';
			$success = $sheets_manager->append_to_spreadsheet( $spreadsheet_id, $range, $rows );

			if ( $success ) {
				$sync_data->mark_completed( [ 'appended_rows' => count( $rows ) ] );
			} else {
				$sync_data->mark_failed( 'Failed to append products to sheet' );
			}
		} catch ( \Exception $e ) {
						return false;
		}

		return $sync_data;
	}

	/**
	 * Prepare product update data from sheet product
	 *
	 * @param ProductDataModel      $sheet_product Sheet product data
	 * @param ProductDataModel|null $existing_product Existing product data
	 * @return array
	 */
	private function prepare_product_update_data( $sheet_product, $existing_product = null ) {
		$update_data = [];

		// Only update fields that have changed
		$updatable_fields = [
			'name',
			'sku',
			'stock_quantity',
			'price',
			'regular_price',
			'sale_price',
			'stock_status',
			'manage_stock',
			'status',
		];

		foreach ( $updatable_fields as $field ) {
			if ( $existing_product ) {
				// Compare with existing product
				if ( $sheet_product->$field !== $existing_product->$field ) {
					$update_data[ $field ] = $sheet_product->$field;
				}
			} else {
				// No existing product, include all fields
				if ( ! empty( $sheet_product->$field ) || $field === 'sale_price' ) {
					$update_data[ $field ] = $sheet_product->$field;
				}
			}
		}

		return $update_data;
	}

	/**
	 * Update product stock from sheet data
	 *
	 * @param ProductDataModel $existing_product Existing product
	 * @param ProductDataModel $sheet_product Sheet product
	 * @return bool
	 */
	private function update_product_stock_from_sheet( $existing_product, $sheet_product ) {
		if ( $existing_product->stock_quantity !== $sheet_product->stock_quantity ) {
			return $this->product_manager->update_stock_level(
				$existing_product->product_id,
				$sheet_product->stock_quantity,
				false // Don't sync back to sheets
			);
		}

		return true; // No update needed
	}

	/**
	 * Create product from sheet data
	 *
	 * @param ProductDataModel $sheet_product Sheet product data
	 * @return int|false New product ID or false on failure
	 */
	private function create_product_from_sheet_data( $sheet_product ) {
		try {
			// Validate product data
			$validation_errors = $sheet_product->validate();
			if ( $validation_errors !== true ) {
								return false;

			}

			// Create product via WooCommerce if available
			if ( function_exists( 'wc_get_product' ) ) {
				$wc_product = new \WC_Product_Simple();

				// Set product properties
				$wc_product->set_name( $sheet_product->name );
				$wc_product->set_sku( $sheet_product->sku );
				$wc_product->set_regular_price( $sheet_product->regular_price );
				$wc_product->set_sale_price( $sheet_product->sale_price );
				$wc_product->set_stock_quantity( $sheet_product->stock_quantity );
				$wc_product->set_stock_status( $sheet_product->stock_status );
				$wc_product->set_manage_stock( $sheet_product->manage_stock );
				$wc_product->set_status( $sheet_product->status );

				$wc_product->save();
				return $wc_product->get_id();
			}

			// Fallback to direct database creation
			return $this->database_manager->create_product( $sheet_product->to_array() );

		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Find product row in sheet data
	 *
	 * @param array $sheet_data Sheet data
	 * @param int   $product_id Product ID to find
	 * @param int   $product_id_col Product ID column index
	 * @return int|false Row index or false if not found
	 */
	private function find_product_row( $sheet_data, $product_id, $product_id_col ) {
		for ( $i = 1; $i < count( $sheet_data ); $i++ ) { // Skip header row
			if ( isset( $sheet_data[ $i ][ $product_id_col ] ) &&
				 (int) $sheet_data[ $i ][ $product_id_col ] === (int) $product_id ) {
				return $i;
			}
		}

		return false;
	}

	/**
	 * Get column letter from number
	 *
	 * @param int $column_number Column number (1-based)
	 * @return string
	 */
	private function get_column_letter( $column_number ) {
		$letter = '';
		while ( $column_number > 0 ) {
			$column_number--;
			$letter = chr( 65 + ( $column_number % 26 ) ) . $letter;
			$column_number = intval( $column_number / 26 );
		}
		return $letter;
	}

	/**
	 * Sync variations to separate sheet
	 *
	 * @param array  $variation_ids Variation IDs
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $options Options
	 */
	private function sync_variations_to_sheet( $variation_ids, $spreadsheet_id, $options ) {
		$sheet_name = $options['variations_sheet_name'] ?? 'Product Variations';
		$sheets_manager = $this->sheet_sync->sheets_manager;

		$rows = [];
		foreach ( $variation_ids as $variation_id ) {
			$variation = $this->product_manager->get_product( $variation_id );
			if ( $variation ) {
				$rows[] = $variation->to_sheets_row();
			}
		}

		if ( ! empty( $rows ) ) {
			// Add headers if sheet is empty
			$existing_data = $sheets_manager->get_spreadsheet_data( $spreadsheet_id, $sheet_name . '!A1:M1' );

			if ( empty( $existing_data ) ) {
				$headers = array_keys( $this->field_mappings );
				array_unshift( $rows, $headers );
			}

			$sheets_manager->append_to_spreadsheet( $spreadsheet_id, $sheet_name . '!A:M', $rows );
		}
	}

	/**
	 * Sync product attributes
	 *
	 * @param ProductDataModel $product Product data
	 * @param string           $spreadsheet_id Spreadsheet ID
	 * @param array            $options Options
	 */
	private function sync_product_attributes( $product, $spreadsheet_id, $options ) {
		if ( empty( $product->custom_fields ) ) {
			return;
		}

		$sheet_name = $options['attributes_sheet_name'] ?? 'Product Attributes';
		$sheets_manager = $this->sheet_sync->sheets_manager;

		// Prepare attributes data
		$rows = [];
		foreach ( $product->custom_fields as $attribute_key => $attribute_value ) {
			$rows[] = [
				$product->product_id,
				$product->name,
				$attribute_key,
				$attribute_value,
			];
		}

		if ( ! empty( $rows ) ) {
			// Add headers if sheet is empty
			$existing_data = $sheets_manager->get_spreadsheet_data( $spreadsheet_id, $sheet_name . '!A1:D1' );

			if ( empty( $existing_data ) ) {
				$headers = [ 'Product ID', 'Product Name', 'Attribute Key', 'Attribute Value' ];
				array_unshift( $rows, $headers );
			}

			$sheets_manager->append_to_spreadsheet( $spreadsheet_id, $sheet_name . '!A:D', $rows );
		}
	}

	/**
	 * Mark product as deleted in sheet
	 *
	 * @param int $product_id Product ID
	 */
	private function mark_product_as_deleted( $product_id ) {
		// This would update the product status to 'deleted' in the sheet
		// Implementation depends on specific requirements
		error_log( "Product {$product_id} deleted - consider updating sheet status" );
	}

	/**
	 * Get spreadsheet configuration
	 *
	 * @return array|null
	 */
	private function get_spreadsheet_config() {
		// Get global or vendor-specific configuration
		if ( $this->auth_manager->is_vendor_user() ) {
			$vendor_id = $this->auth_manager->get_current_vendor_id();
			return get_user_meta( $vendor_id, 'vendor_sheet_configurations', true );
		} else {
			return get_option( 'shopex_sheets_config' );
		}
	}
}
