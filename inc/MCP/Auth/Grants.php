<?php
/**
 * OAuth grants: one approved connection between a user and a client.
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Auth;

use SHOPEXPLORER\MCP\Admin\ReconnectNotice;
use SHOPEXPLORER\MCP\Database\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, extends and revokes grants. Times are UTC in the database and
 * unix ints in the arrays returned here.
 *
 * @since 3.28.0
 */
class Grants {

	/**
	 * Creates a grant.
	 *
	 * @param string   $client_id    Client ID.
	 * @param int      $user_id      User ID.
	 * @param string[] $scopes       Granted scopes.
	 * @param string   $resource     Canonical resource.
	 * @param string   $duration_key Durations key.
	 * @return array { id: int, expires_at: int (unix) }
	 */
	public static function create( $client_id, $user_id, array $scopes, $resource, $duration_key ) {
		global $wpdb;

		$duration = Durations::sanitize( $duration_key );
		$now      = time();
		$expiry   = $now + min( Durations::seconds( $duration ), TokenStore::MAX_TTL );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Migrations::grants_table(),
			[
				'client_id'  => substr( (string) $client_id, 0, 191 ),
				'user_id'    => (int) $user_id,
				'scopes'     => substr( Scopes::to_string( Scopes::parse( Scopes::to_string( $scopes ) ) ), 0, 191 ),
				'resource'   => substr( (string) $resource, 0, 255 ),
				'duration'   => $duration,
				'created_at' => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at' => gmdate( 'Y-m-d H:i:s', $expiry ),
			],
			[ '%s', '%d', '%s', '%s', '%s', '%s', '%s' ]
		);

		ReconnectNotice::dismiss();

		return [
			'id'         => (int) $wpdb->insert_id,
			'expires_at' => $expiry,
		];
	}

	/**
	 * Returns a grant by ID (any state).
	 *
	 * @param int $id Grant ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = Migrations::grants_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::normalize( $row ) : null;
	}

	/**
	 * Whether the grant is neither revoked nor expired.
	 *
	 * @param array $grant Grant from get().
	 * @return bool
	 */
	public static function is_active( array $grant ) {
		return empty( $grant['revoked_at'] ) && ! empty( $grant['expires_at'] ) && (int) $grant['expires_at'] > time();
	}

	/**
	 * Revokes a grant and all of its tokens.
	 *
	 * @param int    $id     Grant ID.
	 * @param string $reason Reason.
	 * @return void
	 */
	public static function revoke( $id, $reason ) {
		global $wpdb;
		$table = Migrations::grants_table();

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$table} SET revoked_at = %s, revoked_reason = %s WHERE id = %d AND revoked_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s' ),
				substr( (string) $reason, 0, 32 ),
				(int) $id
			)
		);

		TokenStore::revoke_grant( $id, $reason );
	}

	/**
	 * Extends an active grant: new expiry is now + duration (max 90 days).
	 * Live refresh tokens of the grant move to the same expiry.
	 *
	 * @param int    $id           Grant ID.
	 * @param string $duration_key Durations key.
	 * @return array|null Updated grant, or null when not found or not active.
	 */
	public static function extend( $id, $duration_key ) {
		global $wpdb;

		$grant = self::get( $id );
		if ( ! $grant || ! self::is_active( $grant ) ) {
			return null;
		}

		$duration = Durations::sanitize( $duration_key );
		$expiry   = gmdate( 'Y-m-d H:i:s', time() + min( Durations::seconds( $duration ), TokenStore::MAX_TTL ) );
		$grants   = Migrations::grants_table();
		$tokens   = Migrations::tokens_table();

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$grants} SET expires_at = %s, duration = %s WHERE id = %d AND revoked_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$expiry,
				$duration,
				(int) $id
			)
		);

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$tokens} SET expires_at = %s WHERE grant_id = %d AND kind = %s AND revoked_at IS NULL AND expires_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$expiry,
				(int) $id,
				TokenStore::KIND_REFRESH,
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		return self::get( $id );
	}

	/**
	 * Every grant of every user (newest first), with the client name and kind,
	 * for the admin UI. Each item has a `status`: active, expired or revoked.
	 *
	 * @return array[]
	 */
	public static function list_all() {
		global $wpdb;
		$grants  = Migrations::grants_table();
		$clients = Migrations::clients_table();

		$rows = $wpdb->get_results( "SELECT g.*, c.client_name AS client_name, c.kind AS client_kind FROM {$grants} g LEFT JOIN {$clients} c ON c.client_id = g.client_id ORDER BY g.id DESC LIMIT 500", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		$out = [];
		foreach ( $rows ? $rows : [] as $row ) {
			$name  = isset( $row['client_name'] ) ? (string) $row['client_name'] : '';
			$kind  = isset( $row['client_kind'] ) ? (string) $row['client_kind'] : '';
			$grant = self::normalize( $row );

			$grant['client_name'] = $name;
			$grant['client_kind'] = $kind;
			$grant['status']      = ! empty( $grant['revoked_at'] ) ? 'revoked' : ( self::is_active( $grant ) ? 'active' : 'expired' );
			$out[]                = $grant;
		}

		return $out;
	}

	/**
	 * Converts a DB row: scopes to array, times to unix ints.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function normalize( array $row ) {
		$row['id']      = (int) $row['id'];
		$row['user_id'] = (int) $row['user_id'];
		$row['scopes']  = Scopes::parse( (string) $row['scopes'] );

		foreach ( [ 'created_at', 'expires_at', 'last_used_at', 'revoked_at' ] as $field ) {
			$row[ $field ] = TokenStore::to_unix( isset( $row[ $field ] ) ? $row[ $field ] : null );
		}

		return $row;
	}

	/**
	 * Records use of a grant (called for access tokens), at most once a minute.
	 *
	 * @param int    $id Grant ID.
	 * @param string $ip Client IP.
	 * @return void
	 */
	public static function touch( $id, $ip ) {
		global $wpdb;
		$table = Migrations::grants_table();
		$now   = time();

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$table} SET last_used_at = %s, last_ip = %s WHERE id = %d AND ( last_used_at IS NULL OR last_used_at < %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s', $now ),
				substr( (string) $ip, 0, 45 ),
				(int) $id,
				gmdate( 'Y-m-d H:i:s', $now - 60 )
			)
		);
	}
}
