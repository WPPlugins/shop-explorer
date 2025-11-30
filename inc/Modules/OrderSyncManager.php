<?php
/**
 * Order Synchronization Manager Class
 *
 * @package ShopExplorer\Modules
 * @since 1.0.0
 */

namespace SHOPEXPLORER\Modules;

use SHOPEXPLORER\GoogleSheets\SheetDataSync;
use SHOPEXPLORER\Models\OrderDataModel;
use SHOPEXPLORER\Models\SyncDataModel;
use SHOPEXPLORER\Database\DatabaseManager;
use SHOPEXPLORER\Exceptions\SyncException;
use SHOPEXPLORER\Auth\AuthenticationManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Order Synchronization Manager class
 *
 * Handles order synchronization between WooCommerce and Google Sheets
 *
 * @since 1.0.0
 */
class SHOPEX_OrderSyncManager {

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
	 * Order manager instance
	 *
	 * @var OrderManager
	 */
	private $order_manager;

	/**
	 * Field mapping configuration
	 *
	 * @var array
	 */
	private $field_mappings = [];

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->sheet_sync = new SheetDataSync();
		$this->database_manager = new DatabaseManager();
		$this->auth_manager = new AuthenticationManager();
		$this->order_manager = new OrderManager();
		$this->init_field_mappings();
	}

	/**
	 * Sync orders to Google Sheets
	 *
	 * @param array  $order_ids Array of order IDs to sync
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $options Sync options
	 * @return SyncDataModel
	 * @throws SyncException
	 */
	public function sync_orders_to_sheets( $order_ids, $spreadsheet_id, $options = [] ) {
		try {
			// Check permissions
			if ( ! $this->auth_manager->check_permissions( AuthenticationManager::CAPABILITY_SYNC_DATA ) ) {
				return false;
			}

			$sync_data = new SyncDataModel( [
				'entity_type' => 'order',
				'operation' => 'sync',
				'direction' => 'to_sheets',
				'source_data' => [
					'order_ids' => $order_ids,
					'count' => count( $order_ids ),
				],
			] );

			$sync_data->mark_processing();

			// Get orders data
			$orders = [];
			foreach ( $order_ids as $order_id ) {
				$order = $this->order_manager->get_order( $order_id );
				if ( $order ) {
					$orders[] = $order;
				}
			}

			if ( empty( $orders ) ) {
				$sync_data->mark_failed( 'No valid orders found to sync' );
				return $sync_data;
			}

			// Get sheet configuration
			$sheet_name = $options['sheet_name'] ?? 'Orders';
			$append_mode = $options['append_mode'] ?? false;

			// Perform sync
			if ( $append_mode ) {
				$result = $this->append_orders_to_sheet( $spreadsheet_id, $orders, $sheet_name );
			} else {
				$result = $this->sheet_sync->sync_orders_to_sheets( $spreadsheet_id, $orders, $sheet_name );
			}

			if ( $result->is_completed() ) {
				$sync_data->mark_completed( [
					'synced_orders' => count( $orders ),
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
	 * Sync orders from Google Sheets
	 *
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $options Sync options
	 * @return SyncDataModel
	 * @throws SyncException
	 */
	public function sync_orders_from_sheets( $spreadsheet_id, $options = [] ) {
		try {
			// Check permissions
			if ( ! $this->auth_manager->check_permissions( AuthenticationManager::CAPABILITY_SYNC_DATA ) ) {
				return false;
			}

			$sync_data = new SyncDataModel( [
				'entity_type' => 'order',
				'operation' => 'sync',
				'direction' => 'from_sheets',
				'source_data' => [ 'spreadsheet_id' => $spreadsheet_id ],
			] );

			$sync_data->mark_processing();

			// Get sheet configuration
			$sheet_name = $options['sheet_name'] ?? 'Orders';
			$update_existing = $options['update_existing'] ?? true;
			$create_new = $options['create_new'] ?? false;

			// Get orders from sheets
			$sheet_orders = $this->sheet_sync->sync_orders_from_sheets( $spreadsheet_id, $sheet_name );

			if ( empty( $sheet_orders ) ) {
				$sync_data->mark_completed( [ 'message' => 'No orders found in sheet' ] );
				return $sync_data;
			}

			$results = [
				'total_orders' => count( $sheet_orders ),
				'updated_orders' => 0,
				'created_orders' => 0,
				'skipped_orders' => 0,
				'errors' => [],
			];

			foreach ( $sheet_orders as $sheet_order ) {
				try {
					$existing_order = $this->order_manager->get_order( $sheet_order->order_id );

					if ( $existing_order ) {
						// Update existing order
						if ( $update_existing ) {
							$update_data = $this->prepare_order_update_data( $sheet_order, $existing_order );

							if ( ! empty( $update_data ) ) {
								$success = $this->order_manager->update_order( $sheet_order->order_id, $update_data );

								if ( $success ) {
									$results['updated_orders']++;
								} else {
									$results['errors'][] = "Failed to update order ID: {$sheet_order->order_id}";
								}
							} else {
								$results['skipped_orders']++;
							}
						} else {
							$results['skipped_orders']++;
						}
					} else {
						// Create new order
						if ( $create_new ) {
							$new_order_id = $this->create_order_from_sheet_data( $sheet_order );

							if ( $new_order_id ) {
								$results['created_orders']++;
							} else {
								$results['errors'][] = 'Failed to create order from sheet data';
							}
						} else {
							$results['skipped_orders']++;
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
	 * Bidirectional order sync
	 *
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $local_order_ids Local order IDs to sync
	 * @param array  $options Sync options
	 * @return SyncDataModel
	 * @throws SyncException
	 */
	public function bidirectional_order_sync( $spreadsheet_id, $local_order_ids = [], $options = [] ) {
		try {
			// Check permissions
			if ( ! $this->auth_manager->check_permissions( AuthenticationManager::CAPABILITY_SYNC_DATA ) ) {
								return false;

			}

			$sync_data = new SyncDataModel( [
				'entity_type' => 'order',
				'operation' => 'sync',
				'direction' => 'bidirectional',
				'source_data' => [
					'spreadsheet_id' => $spreadsheet_id,
					'local_order_ids' => $local_order_ids,
				],
			] );

			$sync_data->mark_processing();

			// Get local orders
			$local_orders = [];
			if ( empty( $local_order_ids ) ) {
				// Get all orders if no specific IDs provided
				$orders_result = $this->order_manager->get_orders( [ 'limit' => -1 ] );
				$local_orders = $orders_result['orders'];
			} else {
				foreach ( $local_order_ids as $order_id ) {
					$order = $this->order_manager->get_order( $order_id );
					if ( $order ) {
						$local_orders[] = $order;
					}
				}
			}

			// Perform bidirectional sync
			$sheet_name = $options['sheet_name'] ?? 'Orders';
			$sync_results = $this->sheet_sync->bidirectional_sync(
				$spreadsheet_id,
				'order',
				$local_orders,
				$sheet_name
			);

			// Process sync results
			$results = [
				'local_orders' => count( $local_orders ),
				'conflicts_detected' => count( $sync_results['conflicts'] ),
				'orders_to_sheets' => count( $sync_results['to_sheets'] ),
				'orders_to_local' => count( $sync_results['to_local'] ),
				'conflicts' => $sync_results['conflicts'],
			];

			// Update local orders if needed
			if ( ! empty( $sync_results['to_local'] ) ) {
				foreach ( $sync_results['to_local'] as $order ) {
					try {
						$update_data = $this->prepare_order_update_data( $order );
						$this->order_manager->update_order( $order->order_id, $update_data );
					} catch ( \Exception $e ) {
									return false;
					}
				}
			}

			$sync_data->mark_completed( $results );
			return $sync_data;

		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Sync order items and custom fields
	 *
	 * @param int    $order_id Order ID
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $options Sync options
	 * @return bool
	 * @throws SyncException
	 */
	public function sync_order_details( $order_id, $spreadsheet_id, $options = [] ) {
		try {
			$order = $this->order_manager->get_order( $order_id );
			if ( ! $order ) {
								return false;

			}

			// Sync order items to separate sheet
			if ( ! empty( $options['sync_items'] ) ) {
				$this->sync_order_items_to_sheet( $order, $spreadsheet_id, $options );
			}

			// Sync custom fields
			if ( ! empty( $options['sync_custom_fields'] ) ) {
				$this->sync_order_custom_fields( $order, $spreadsheet_id, $options );
			}

			return true;

		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Map order fields for synchronization
	 *
	 * @param array $custom_mappings Custom field mappings
	 * @return bool
	 */
	public function set_field_mappings( $custom_mappings ) {
		try {
			$this->field_mappings = array_merge( $this->field_mappings, $custom_mappings );
			$this->sheet_sync->set_field_mappings( 'order', $this->field_mappings );

			// Save mappings to database
			update_option( 'shopex_order_field_mappings', $this->field_mappings );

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
	 * Validate order data before sync
	 *
	 * @param OrderDataModel $order Order data model
	 * @return array Validation errors
	 */
	public function validate_order_for_sync( $order ) {
		$errors = [];

		// Basic validation
		$validation_result = $order->validate();
		if ( $validation_result !== true ) {
			$errors = array_merge( $errors, $validation_result );
		}

		// Sync-specific validation
		if ( empty( $order->order_number ) ) {
			$errors[] = 'Order number is required for synchronization';
		}

		if ( empty( $order->customer_email ) || ! is_email( $order->customer_email ) ) {
			$errors[] = 'Valid customer email is required for synchronization';
		}

		return $errors;
	}

	/**
	 * Initialize default field mappings
	 */
	private function init_field_mappings() {
		// Load saved mappings or use defaults
		$saved_mappings = get_option( 'shopex_order_field_mappings', [] );

		$default_mappings = [
			'order_id' => 'A',
			'order_number' => 'B',
			'status' => 'C',
			'customer_name' => 'D',
			'customer_email' => 'E',
			'total' => 'F',
			'currency' => 'G',
			'payment_method' => 'H',
			'date_created' => 'I',
			'date_modified' => 'J',
			'billing_address' => 'K',
			'shipping_address' => 'L',
			'items_summary' => 'M',
			'notes' => 'N',
			'vendor_id' => 'O',
		];

		$this->field_mappings = array_merge( $default_mappings, $saved_mappings );
		$this->sheet_sync->set_field_mappings( 'order', $this->field_mappings );
	}

	/**
	 * Append orders to sheet (instead of replacing)
	 *
	 * @param string $spreadsheet_id Spreadsheet ID
	 * @param array  $orders Orders array
	 * @param string $sheet_name Sheet name
	 * @return SyncDataModel
	 */
	private function append_orders_to_sheet( $spreadsheet_id, $orders, $sheet_name ) {
		$sync_data = new SyncDataModel( [
			'entity_type' => 'order',
			'operation' => 'append',
			'direction' => 'to_sheets',
		] );

		try {
			$sheets_manager = $this->sheet_sync->sheets_manager;

			// Prepare rows data
			$rows = [];
			foreach ( $orders as $order ) {
				$rows[] = $this->map_order_to_row( $order );
			}

			// Append to sheet
			$range = $sheet_name . '!A:Z';
			$success = $sheets_manager->append_to_spreadsheet( $spreadsheet_id, $range, $rows );

			if ( $success ) {
				$sync_data->mark_completed( [ 'appended_rows' => count( $rows ) ] );
			} else {
				$sync_data->mark_failed( 'Failed to append orders to sheet' );
			}
		} catch ( \Exception $e ) {
						return false;
		}

		return $sync_data;
	}

	/**
	 * Prepare order update data from sheet order
	 *
	 * @param OrderDataModel      $sheet_order Sheet order data
	 * @param OrderDataModel|null $existing_order Existing order data
	 * @return array
	 */
	private function prepare_order_update_data( $sheet_order, $existing_order = null ) {
		$update_data = [];

		// Only update fields that have changed
		$updatable_fields = [
			'status',
			'customer_name',
			'customer_email',
			'total',
			'currency',
			'payment_method',
			'notes',
		];

		foreach ( $updatable_fields as $field ) {
			if ( $existing_order ) {
				// Compare with existing order
				if ( $sheet_order->$field !== $existing_order->$field ) {
					$update_data[ $field ] = $sheet_order->$field;
				}
			} else {
				// No existing order, include all fields
				if ( ! empty( $sheet_order->$field ) ) {
					$update_data[ $field ] = $sheet_order->$field;
				}
			}
		}

		return $update_data;
	}

	/**
	 * Create order from sheet data
	 *
	 * @param OrderDataModel $sheet_order Sheet order data
	 * @return int|false New order ID or false on failure
	 */
	private function create_order_from_sheet_data( $sheet_order ) {
		try {
			// Validate order data
			$validation_errors = $this->validate_order_for_sync( $sheet_order );
			if ( ! empty( $validation_errors ) ) {
								return false;

			}

			// Create order via WooCommerce if available
			if ( function_exists( 'wc_create_order' ) ) {
				$wc_order = wc_create_order();

				// Set order properties
				$wc_order->set_customer_id( 0 ); // Guest order
				$wc_order->set_billing_email( $sheet_order->customer_email );
				$wc_order->set_billing_first_name( $sheet_order->customer_name );
				$wc_order->set_total( $sheet_order->total );
				$wc_order->set_currency( $sheet_order->currency );
				$wc_order->set_payment_method( $sheet_order->payment_method );
				$wc_order->set_status( $sheet_order->status );

				if ( ! empty( $sheet_order->notes ) ) {
					$wc_order->set_customer_note( $sheet_order->notes );
				}

				$wc_order->save();
				return $wc_order->get_id();
			}

			// Fallback to direct database creation
			return $this->database_manager->create_order( $sheet_order->to_array() );

		} catch ( \Exception $e ) {
						return false;
		}
	}

	/**
	 * Sync order items to separate sheet
	 *
	 * @param OrderDataModel $order Order data
	 * @param string         $spreadsheet_id Spreadsheet ID
	 * @param array          $options Options
	 */
	private function sync_order_items_to_sheet( $order, $spreadsheet_id, $options ) {
		$sheet_name = $options['items_sheet_name'] ?? 'Order Items';
		$sheets_manager = $this->sheet_sync->sheets_manager;

		// Prepare items data
		$rows = [];
		foreach ( $order->items as $item ) {
			$rows[] = [
				$order->order_id,
				$order->order_number,
				$item['product_id'] ?? '',
				$item['name'] ?? '',
				$item['quantity'] ?? 1,
				$item['price'] ?? 0,
				$item['total'] ?? 0,
			];
		}

		if ( ! empty( $rows ) ) {
			// Add headers if sheet is empty
			$existing_data = $sheets_manager->get_spreadsheet_data( $spreadsheet_id, $sheet_name . '!A1:G1' );

			if ( empty( $existing_data ) ) {
				$headers = [ 'Order ID', 'Order Number', 'Product ID', 'Product Name', 'Quantity', 'Price', 'Total' ];
				array_unshift( $rows, $headers );
			}

			$sheets_manager->append_to_spreadsheet( $spreadsheet_id, $sheet_name . '!A:G', $rows );
		}
	}

	/**
	 * Sync order custom fields
	 *
	 * @param OrderDataModel $order Order data
	 * @param string         $spreadsheet_id Spreadsheet ID
	 * @param array          $options Options
	 */
	private function sync_order_custom_fields( $order, $spreadsheet_id, $options ) {
		if ( empty( $order->custom_fields ) ) {
			return;
		}

		$sheet_name = $options['custom_fields_sheet_name'] ?? 'Order Custom Fields';
		$sheets_manager = $this->sheet_sync->sheets_manager;

		// Prepare custom fields data
		$rows = [];
		foreach ( $order->custom_fields as $field_key => $field_value ) {
			$rows[] = [
				$order->order_id,
				$order->order_number,
				$field_key,
				$field_value,
			];
		}

		if ( ! empty( $rows ) ) {
			// Add headers if sheet is empty
			$existing_data = $sheets_manager->get_spreadsheet_data( $spreadsheet_id, $sheet_name . '!A1:D1' );

			if ( empty( $existing_data ) ) {
				$headers = [ 'Order ID', 'Order Number', 'Field Key', 'Field Value' ];
				array_unshift( $rows, $headers );
			}

			$sheets_manager->append_to_spreadsheet( $spreadsheet_id, $sheet_name . '!A:D', $rows );
		}
	}

	/**
	 * Map order to sheet row
	 *
	 * @param OrderDataModel $order Order data
	 * @return array
	 */
	private function map_order_to_row( $order ) {
		return [
			$order->order_id,
			$order->order_number,
			$order->status,
			$order->customer_name,
			$order->customer_email,
			$order->total,
			$order->currency,
			$order->payment_method,
			$order->date_created,
			$order->date_modified,
			$this->format_address( $order->billing_address ),
			$this->format_address( $order->shipping_address ),
			$this->format_items_summary( $order->items ),
			$order->notes,
			$order->vendor_id ?? '',
		];
	}

	/**
	 * Format address for display
	 *
	 * @param array $address Address array
	 * @return string
	 */
	private function format_address( $address ) {
		if ( empty( $address ) ) {
			return '';
		}

		$parts = array_filter( [
			$address['address_1'] ?? '',
			$address['city'] ?? '',
			$address['state'] ?? '',
			$address['postcode'] ?? '',
			$address['country'] ?? '',
		] );

		return implode( ', ', $parts );
	}

	/**
	 * Format items summary
	 *
	 * @param array $items Items array
	 * @return string
	 */
	private function format_items_summary( $items ) {
		if ( empty( $items ) ) {
			return '';
		}

		$summary = [];
		foreach ( $items as $item ) {
			$summary[] = sprintf(
				/* translators: %s: is the product id */
				'%s (x%d)',
				$item['name'] ?? 'Unknown',
				$item['quantity'] ?? 1
			);
		}

		return implode( '; ', $summary );
	}
}
