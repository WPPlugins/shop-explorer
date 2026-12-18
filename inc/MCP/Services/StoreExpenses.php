<?php
/**
 * Expenses access for MCP (same table as the Expenses module).
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Services;

defined( 'ABSPATH' ) || exit;

class StoreExpenses {

	private static function table(): string {
		global $wpdb;
		$t = $wpdb->prefix . 'shopex_expenses';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( "CREATE TABLE $t (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				name varchar(255) NOT NULL,
				amount decimal(10,2) NOT NULL,
				category varchar(100) NOT NULL,
				expense_date datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
				is_recurring tinyint(1) DEFAULT 0 NOT NULL,
				notes text,
				created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
				PRIMARY KEY  (id)
			) " . $wpdb->get_charset_collate() . ';' );
		}
		return $t;
	}

	private static function fmt( ?array $r ): ?array {
		if ( ! $r ) {
			return null;
		}
		$r['id']           = (int) $r['id'];
		$r['amount']       = StoreFmt::money( $r['amount'] );
		$r['is_recurring'] = (bool) $r['is_recurring'];
		return $r;
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$t = self::table();
		return self::fmt( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A ) );
	}

	public static function list( array $in ): array {
		global $wpdb;
		$t     = self::table();
		$pg    = max( 1, (int) ( $in['page'] ?? 1 ) );
		$pp    = min( 100, max( 1, (int) ( $in['per_page'] ?? 20 ) ) );
		$where = [ '1=1' ];
		$args  = [];
		if ( ! empty( $in['category'] ) ) { $where[] = 'category = %s'; $args[] = sanitize_text_field( $in['category'] ); }
		if ( ! empty( $in['date_from'] ) ) { $where[] = 'expense_date >= %s'; $args[] = sanitize_text_field( $in['date_from'] ) . ' 00:00:00'; }
		if ( ! empty( $in['date_to'] ) ) { $where[] = 'expense_date <= %s'; $args[] = sanitize_text_field( $in['date_to'] ) . ' 23:59:59'; }
		$w     = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE $w", $args ) : "SELECT COUNT(*) FROM $t" );
		$sum   = (float) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT SUM(amount) FROM $t WHERE $w", $args ) : "SELECT SUM(amount) FROM $t" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $w ORDER BY expense_date DESC LIMIT %d OFFSET %d", array_merge( $args, [ $pp, ( $pg - 1 ) * $pp ] ) ), ARRAY_A );
		return [ 'expenses' => array_map( [ __CLASS__, 'fmt' ], (array) $rows ), 'total_amount' => StoreFmt::money( $sum ), 'meta' => StoreFmt::page_meta( $total, $pg, $pp ) ];
	}

	private static function clean( array $in ): array {
		$d = [];
		if ( isset( $in['name'] ) ) { $d['name'] = sanitize_text_field( $in['name'] ); }
		if ( isset( $in['amount'] ) ) { $d['amount'] = round( (float) $in['amount'], 2 ); }
		if ( isset( $in['category'] ) ) { $d['category'] = sanitize_text_field( $in['category'] ); }
		if ( isset( $in['expense_date'] ) ) { $d['expense_date'] = gmdate( 'Y-m-d H:i:s', strtotime( (string) $in['expense_date'] ) ?: time() ); }
		if ( isset( $in['is_recurring'] ) ) { $d['is_recurring'] = $in['is_recurring'] ? 1 : 0; }
		if ( isset( $in['notes'] ) ) { $d['notes'] = sanitize_textarea_field( $in['notes'] ); }
		return $d;
	}

	public static function create( array $in ) {
		global $wpdb;
		$d = self::clean( $in );
		$d += [ 'expense_date' => current_time( 'mysql' ) ];
		if ( ! $wpdb->insert( self::table(), $d ) ) {
			return new \WP_Error( 'db_error', 'Failed to save the expense.' );
		}
		return self::get( (int) $wpdb->insert_id );
	}

	public static function update( int $id, array $in ) {
		global $wpdb;
		if ( ! self::get( $id ) ) {
			return new \WP_Error( 'expense_not_found', 'Expense not found.' );
		}
		$d = self::clean( $in );
		if ( ! $d ) {
			return new \WP_Error( 'nothing_to_update', 'Provide at least one field.' );
		}
		$wpdb->update( self::table(), $d, [ 'id' => $id ] );
		return self::get( $id );
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), [ 'id' => $id ] );
	}
}
