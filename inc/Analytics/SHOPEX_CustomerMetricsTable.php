<?php
/**
 * Shop Explorer Customer Metrics Table.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Analytics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_CustomerMetricsTable {

	/**
	 * Table name without prefix.
	 */
	public const TABLE_NAME = 'shopex_customer_metrics';

	/**
	 * Get full table name with WordPress prefix.
	 *
	 * @return string
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME;
	}

	/**
	 * Create or update the metrics table schema using dbDelta.
	 */
	public static function create(): void {
		global $wpdb;

		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			customer_key VARCHAR(191) NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			email VARCHAR(191) NOT NULL DEFAULT '',
			display_name VARCHAR(255) NOT NULL DEFAULT '',
			first_order_date DATETIME DEFAULT NULL,
			last_order_date DATETIME DEFAULT NULL,
			order_count INT UNSIGNED NOT NULL DEFAULT 0,
			total_spend DECIMAL(19,4) NOT NULL DEFAULT 0.0000,
			aov DECIMAL(19,4) NOT NULL DEFAULT 0.0000,
			days_since_last_order INT NOT NULL DEFAULT 0,
			rfm_r TINYINT NOT NULL DEFAULT 0,
			rfm_f TINYINT NOT NULL DEFAULT 0,
			rfm_m TINYINT NOT NULL DEFAULT 0,
			rfm_segment VARCHAR(50) NOT NULL DEFAULT '',
			acquisition_month VARCHAR(7) NOT NULL DEFAULT '',
			predicted_next_order_date DATETIME DEFAULT NULL,
			computed_at DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY customer_key (customer_key),
			KEY user_id (user_id),
			KEY email (email),
			KEY rfm_segment (rfm_segment),
			KEY total_spend (total_spend),
			KEY last_order_date (last_order_date),
			KEY acquisition_month (acquisition_month)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Replace/Upsert a customer metrics row.
	 *
	 * @param array $row
	 * @return bool
	 */
	public static function upsert( array $row ): bool {
		global $wpdb;
		$table_name = self::get_table_name();

		$format = [
			'customer_key'              => '%s',
			'user_id'                   => '%d',
			'email'                     => '%s',
			'display_name'              => '%s',
			'first_order_date'          => '%s',
			'last_order_date'           => '%s',
			'order_count'               => '%d',
			'total_spend'               => '%f',
			'aov'                       => '%f',
			'days_since_last_order'     => '%d',
			'rfm_r'                     => '%d',
			'rfm_f'                     => '%d',
			'rfm_m'                     => '%d',
			'rfm_segment'               => '%s',
			'acquisition_month'         => '%s',
			'predicted_next_order_date' => '%s',
			'computed_at'               => '%s',
		];

		$data = [];
		$formats = [];
		foreach ( $format as $key => $fmt ) {
			if ( array_key_exists( $key, $row ) ) {
				$data[ $key ] = $row[ $key ];
				$formats[]    = $fmt;
			}
		}

		$result = $wpdb->replace( $table_name, $data, $formats );
		return false !== $result;
	}

	/**
	 * Bulk replace rows for efficiency.
	 *
	 * @param array $rows Array of metric row arrays.
	 * @return int Number of rows inserted/updated.
	 */
	public static function bulk_upsert( array $rows ): int {
		if ( empty( $rows ) ) {
			return 0;
		}

		global $wpdb;
		$table_name = self::get_table_name();
		$success = 0;

		$wpdb->query( 'START TRANSACTION' );
		foreach ( $rows as $row ) {
			if ( self::upsert( $row ) ) {
				$success++;
			}
		}
		$wpdb->query( 'COMMIT' );

		return $success;
	}

	/**
	 * Truncate the table.
	 */
	public static function truncate(): void {
		global $wpdb;
		$table_name = self::get_table_name();
		$wpdb->query( "TRUNCATE TABLE {$table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Get most recent computed_at timestamp.
	 *
	 * @return string|null
	 */
	public static function get_computed_at(): ?string {
		global $wpdb;
		$table_name = self::get_table_name();
		return $wpdb->get_var( "SELECT MAX(computed_at) FROM {$table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Get count of rows matching filters.
	 *
	 * @param array $filters
	 * @return int
	 */
	public static function get_count( array $filters = [] ): int {
		global $wpdb;
		$table_name = self::get_table_name();
		$where      = self::build_where_clause( $filters );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name} {$where['sql']}" );
	}

	/**
	 * Get paginated customer metrics.
	 *
	 * @param array $filters
	 * @param int   $page
	 * @param int   $per_page
	 * @param string $sort_by
	 * @param string $sort_order
	 * @return array
	 */
	public static function get_all( array $filters = [], int $page = 1, int $per_page = 20, string $sort_by = 'total_spend', string $sort_order = 'DESC' ): array {
		global $wpdb;
		$table_name = self::get_table_name();
		$where      = self::build_where_clause( $filters );

		$allowed_sorts = [
			'total_spend'           => 'total_spend',
			'order_count'           => 'order_count',
			'aov'                   => 'aov',
			'last_order_date'       => 'last_order_date',
			'days_since_last_order' => 'days_since_last_order',
			'display_name'          => 'display_name',
			'rfm_segment'           => 'rfm_segment',
		];

		$order_col = $allowed_sorts[ $sort_by ] ?? 'total_spend';
		$order_dir = 'ASC' === strtoupper( $sort_order ) ? 'ASC' : 'DESC';

		$offset = max( 0, ( $page - 1 ) * $per_page );

		$sql = "SELECT * FROM {$table_name} {$where['sql']} ORDER BY {$order_col} {$order_dir} LIMIT %d OFFSET %d";
		$prepared = $wpdb->prepare( $sql, $per_page, $offset ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$results = $wpdb->get_results( $prepared, ARRAY_A );
		return $results ?: [];
	}

	/**
	 * Get high-level summary metrics.
	 *
	 * @return array
	 */
	public static function get_summary(): array {
		global $wpdb;
		$table_name = self::get_table_name();

		$row = $wpdb->get_row(
			"SELECT 
				COUNT(*) as total_customers,
				SUM(CASE WHEN order_count > 1 THEN 1 ELSE 0 END) as repeat_customers,
				COALESCE(AVG(total_spend), 0) as avg_ltv,
				COALESCE(SUM(total_spend), 0) as total_ltv,
				COALESCE(AVG(aov), 0) as avg_aov,
				SUM(CASE WHEN rfm_segment IN ('At Risk', 'Can\'t Lose Them', 'About to Sleep') OR (days_since_last_order > 90 AND order_count > 0) THEN 1 ELSE 0 END) as at_risk_count
			FROM {$table_name}",
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $row || 0 === (int) $row['total_customers'] ) {
			$computed_time = self::get_computed_at();
			return [
				'total_customers'  => 0,
				'repeat_customers' => 0,
				'repeat_pct'       => 0,
				'repeat_rate'      => 0,
				'avg_ltv'          => 0,
				'average_ltv'      => 0,
				'median_ltv'       => 0,
				'total_ltv'        => 0,
				'total_revenue'    => 0,
				'avg_aov'          => 0,
				'at_risk_count'    => 0,
				'top_customer'     => null,
				'computed_at'      => $computed_time,
				'last_computed'    => $computed_time,
			];
		}

		$total_customers = (int) $row['total_customers'];
		$repeat_count    = (int) $row['repeat_customers'];
		$repeat_pct      = $total_customers > 0 ? round( ( $repeat_count / $total_customers ) * 100, 1 ) : 0;

		// Calculate median LTV
		$offset = (int) floor( $total_customers / 2 );
		$median_ltv = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT total_spend FROM {$table_name} ORDER BY total_spend ASC LIMIT 1 OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$offset
			)
		);

		// Top customer by spend
		$top_customer = $wpdb->get_row(
			"SELECT customer_key, user_id, display_name, email, total_spend, order_count, aov, last_order_date, predicted_next_order_date
			FROM {$table_name} ORDER BY total_spend DESC LIMIT 1",
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$computed_time = self::get_computed_at();

		return [
			'total_customers'  => $total_customers,
			'repeat_customers' => $repeat_count,
			'repeat_pct'       => $repeat_pct,
			'repeat_rate'      => $repeat_pct,
			'avg_ltv'          => round( (float) $row['avg_ltv'], 2 ),
			'average_ltv'      => round( (float) $row['avg_ltv'], 2 ),
			'median_ltv'       => round( $median_ltv, 2 ),
			'total_ltv'        => round( (float) $row['total_ltv'], 2 ),
			'total_revenue'    => round( (float) $row['total_ltv'], 2 ),
			'avg_aov'          => round( (float) $row['avg_aov'], 2 ),
			'at_risk_count'    => (int) ( $row['at_risk_count'] ?? 0 ),
			'top_customer'     => $top_customer,
			'computed_at'      => $computed_time,
			'last_computed'    => $computed_time,
		];
	}

	/**
	 * Build SQL WHERE clause from filters.
	 *
	 * @param array $filters
	 * @return array ['sql' => string, 'params' => array]
	 */
	private static function build_where_clause( array $filters ): array {
		global $wpdb;
		$clauses = [];

		if ( ! empty( $filters['segment'] ) ) {
			$clauses[] = $wpdb->prepare( 'rfm_segment = %s', sanitize_text_field( $filters['segment'] ) );
		}

		if ( ! empty( $filters['search'] ) ) {
			$search = '%' . $wpdb->esc_like( sanitize_text_field( $filters['search'] ) ) . '%';
			$clauses[] = $wpdb->prepare( '(display_name LIKE %s OR email LIKE %s OR customer_key LIKE %s)', $search, $search, $search );
		}

		if ( ! empty( $filters['acquisition_month'] ) ) {
			$clauses[] = $wpdb->prepare( 'acquisition_month = %s', sanitize_text_field( $filters['acquisition_month'] ) );
		}

		$sql = '';
		if ( ! empty( $clauses ) ) {
			$sql = 'WHERE ' . implode( ' AND ', $clauses );
		}

		return [
			'sql' => $sql,
		];
	}
}
