<?php
/**
 * Storage for Shop Explorer MCP tokens (personal, access and refresh).
 *
 * Only an HMAC hash of a token is stored. The plain value exists in the
 * array returned by issue() and nowhere else.
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Auth;

use SHOPEXPLORER\MCP\Admin\ReconnectNotice;
use SHOPEXPLORER\MCP\Database\Migrations;
use SHOPEXPLORER\MCP\OAuth\Clients;

defined( 'ABSPATH' ) || exit;

/**
 * Issues, finds and revokes tokens. All stored times are UTC.
 *
 * @since 3.28.0
 */
class TokenStore {

	const KIND_PERSONAL = 'personal';
	const KIND_ACCESS   = 'access';
	const KIND_REFRESH  = 'refresh';

	/**
	 * Longest lifetime of any token or grant, in seconds.
	 */
	const MAX_TTL = 90 * DAY_IN_SECONDS;

	/**
	 * Keyed hash of a plain token, code or secret.
	 *
	 * @param string $plain Plain value.
	 * @return string 64 hex chars.
	 */
	public static function hash( $plain ) {
		return hash_hmac( 'sha256', (string) $plain, wp_salt( 'auth' ) );
	}

	/**
	 * Random value: prefix + 43 base64url chars from 32 random bytes.
	 *
	 * @param string $prefix Prefix, e.g. "semcp_at_".
	 * @return string
	 */
	public static function generate_plain( $prefix ) {
		return $prefix . rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Creates a token.
	 *
	 * @param array $args kind, user_id, scopes (array), resource, ttl (seconds),
	 *                    client_id, grant_id, family_id, label, client_key.
	 * @return array { id: int, token: string (plain), expires_at: int (unix) }
	 */
	public static function issue( array $args ) {
		global $wpdb;

		$args = array_merge(
			[
				'kind'       => self::KIND_PERSONAL,
				'user_id'    => 0,
				'scopes'     => [],
				'resource'   => '',
				'ttl'        => 0,
				'client_id'  => '',
				'grant_id'   => 0,
				'family_id'  => '',
				'label'      => '',
				'client_key' => '',
			],
			$args
		);

		$kinds  = [
			self::KIND_PERSONAL => 'semcp_pat_',
			self::KIND_ACCESS   => 'semcp_at_',
			self::KIND_REFRESH  => 'semcp_rt_',
		];
		$kind   = isset( $kinds[ $args['kind'] ] ) ? $args['kind'] : self::KIND_PERSONAL;
		$ttl    = max( 1, min( (int) $args['ttl'], self::MAX_TTL ) );
		$plain  = self::generate_plain( $kinds[ $kind ] );
		$now    = time();
		$expiry = $now + $ttl;

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Migrations::tokens_table(),
			[
				'token_hash' => self::hash( $plain ),
				'kind'       => $kind,
				'user_id'    => (int) $args['user_id'],
				'client_id'  => substr( (string) $args['client_id'], 0, 191 ),
				'grant_id'   => (int) $args['grant_id'],
				'family_id'  => substr( (string) $args['family_id'], 0, 32 ),
				'scopes'     => substr( Scopes::to_string( Scopes::parse( Scopes::to_string( (array) $args['scopes'] ) ) ), 0, 191 ),
				'resource'   => substr( (string) $args['resource'], 0, 255 ),
				'label'      => substr( (string) $args['label'], 0, 191 ),
				'client_key' => substr( (string) $args['client_key'], 0, 32 ),
				'created_at' => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at' => gmdate( 'Y-m-d H:i:s', $expiry ),
			],
			[ '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);

		$id = (int) $wpdb->insert_id;

		// A new token means the user has reconnected.
		ReconnectNotice::dismiss();

		return [
			'id'         => $id,
			'token'      => $plain,
			'expires_at' => $expiry,
		];
	}

	/**
	 * Finds a token that is neither revoked nor expired.
	 *
	 * Grant, user and resource checks are the caller's job.
	 *
	 * @param string $plain Plain token.
	 * @return array|null
	 */
	public static function find_valid( $plain ) {
		$row = self::find_by_hash_any( $plain );
		if ( ! $row || null !== $row['revoked_at'] || $row['expires_at'] <= time() ) {
			return null;
		}
		return $row;
	}

	/**
	 * Finds a token even when revoked or expired.
	 *
	 * @param string $plain Plain token.
	 * @return array|null
	 */
	public static function find_by_hash_any( $plain ) {
		global $wpdb;

		if ( ! is_string( $plain ) || '' === $plain || strlen( $plain ) > 200 ) {
			return null;
		}

		$table = Migrations::tokens_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token_hash = %s", self::hash( $plain ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::normalize( $row ) : null;
	}

	/**
	 * Returns a token row by ID (any state).
	 *
	 * @param int $id Token ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = Migrations::tokens_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return $row ? self::normalize( $row ) : null;
	}

	/**
	 * Lists personal tokens of all users (newest first), for the admin UI.
	 *
	 * @return array[]
	 */
	public static function list_personal() {
		global $wpdb;
		$table = Migrations::tokens_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE kind = %s ORDER BY id DESC LIMIT 500", self::KIND_PERSONAL ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return array_map( [ __CLASS__, 'normalize' ], $rows ? $rows : [] );
	}

	/**
	 * Records use of a token, at most once every 60 seconds per token.
	 *
	 * @param int    $id Token ID.
	 * @param string $ip Client IP.
	 * @return void
	 */
	public static function touch( $id, $ip ) {
		global $wpdb;
		$table = Migrations::tokens_table();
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

	/**
	 * Revokes one token.
	 *
	 * @param int    $id     Token ID.
	 * @param string $reason Short reason code.
	 * @return void
	 */
	public static function revoke( $id, $reason ) {
		self::revoke_where( 'id = %d', [ (int) $id ], $reason );
	}

	/**
	 * Revokes every token of a grant.
	 *
	 * @param int    $grant_id Grant ID.
	 * @param string $reason   Reason.
	 * @return void
	 */
	public static function revoke_grant( $grant_id, $reason ) {
		if ( (int) $grant_id <= 0 ) {
			return;
		}
		self::revoke_where( 'grant_id = %d', [ (int) $grant_id ], $reason );
	}

	/**
	 * Revokes every token of a refresh-token family.
	 *
	 * @param string $family_id Family ID.
	 * @param string $reason    Reason.
	 * @return void
	 */
	public static function revoke_family( $family_id, $reason ) {
		if ( '' === (string) $family_id ) {
			return;
		}
		self::revoke_where( 'family_id = %s', [ (string) $family_id ], $reason );
	}

	/**
	 * Revokes every token and grant of a user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $reason  Reason.
	 * @return int Tokens revoked.
	 */
	public static function revoke_user( $user_id, $reason ) {
		global $wpdb;
		$grants = Migrations::grants_table();

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$grants} SET revoked_at = %s, revoked_reason = %s WHERE user_id = %d AND revoked_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s' ),
				substr( (string) $reason, 0, 32 ),
				(int) $user_id
			)
		);

		return self::revoke_where( 'user_id = %d', [ (int) $user_id ], $reason );
	}

	/**
	 * Revokes every token and every grant of every user.
	 *
	 * @param string $reason Reason.
	 * @return int Tokens revoked.
	 */
	public static function revoke_everything( $reason ) {
		global $wpdb;

		if ( ! Migrations::is_installed() ) {
			return 0;
		}

		$grants = Migrations::grants_table();
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$grants} SET revoked_at = %s, revoked_reason = %s WHERE revoked_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s' ),
				substr( (string) $reason, 0, 32 )
			)
		);

		return self::revoke_where( '1 = %d', [ 1 ], $reason );
	}

	/**
	 * Extends an active personal token: new expiry is now + duration (max 90 days).
	 *
	 * @param int    $id           Token ID.
	 * @param string $duration_key Durations key.
	 * @return array|null Updated token row, or null when not found or not active.
	 */
	public static function extend_personal( $id, $duration_key ) {
		global $wpdb;

		$token = self::get( $id );
		if ( ! $token || self::KIND_PERSONAL !== $token['kind'] || null !== $token['revoked_at'] || $token['expires_at'] <= time() ) {
			return null;
		}

		$expiry = time() + min( Durations::seconds( $duration_key ), self::MAX_TTL );
		$table  = Migrations::tokens_table();

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$table} SET expires_at = %s WHERE id = %d AND revoked_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s', $expiry ),
				(int) $id
			)
		);

		return self::get( $id );
	}

	/**
	 * Housekeeping (hourly cron): removes expired and long-revoked rows and
	 * self-registered apps that never connected.
	 *
	 * @return void
	 */
	public static function cleanup() {
		global $wpdb;

		if ( ! Migrations::is_installed() ) {
			return;
		}

		$now      = time();
		$now_sql  = gmdate( 'Y-m-d H:i:s', $now );
		$week_ago = gmdate( 'Y-m-d H:i:s', $now - WEEK_IN_SECONDS );

		$tokens   = Migrations::tokens_table();
		$codes    = Migrations::codes_table();
		$counters = Migrations::counters_table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$tokens} WHERE expires_at < %s OR ( revoked_at IS NOT NULL AND revoked_at < %s )", $now_sql, $week_ago ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$codes} WHERE expires_at < %s", $now_sql ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$counters} WHERE reset_at < %d", $now ) );
		// phpcs:enable

		// Self-registered apps that never connected (no grant, token or code).
		Clients::purge_unused( HOUR_IN_SECONDS );
	}

	/**
	 * Revokes the live (not yet revoked) tokens matching a condition.
	 *
	 * @param string $where  WHERE fragment with placeholders (trusted, built by this class).
	 * @param array  $params Values for the placeholders.
	 * @param string $reason Reason.
	 * @return int Rows revoked.
	 */
	private static function revoke_where( $where, array $params, $reason ) {
		global $wpdb;

		$table  = Migrations::tokens_table();
		$params = array_merge( [ gmdate( 'Y-m-d H:i:s' ), substr( (string) $reason, 0, 32 ) ], $params );

		$count = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$table} SET revoked_at = %s, revoked_reason = %s WHERE revoked_at IS NULL AND {$where}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params
			)
		);

		return (int) $count;
	}

	/**
	 * Converts a DB row: scopes to array, times to unix ints (null stays null).
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function normalize( array $row ) {
		$row['id']       = (int) $row['id'];
		$row['user_id']  = (int) $row['user_id'];
		$row['grant_id'] = (int) $row['grant_id'];
		$row['scopes']   = Scopes::parse( (string) $row['scopes'] );

		foreach ( [ 'created_at', 'expires_at', 'last_used_at', 'revoked_at' ] as $field ) {
			$row[ $field ] = self::to_unix( isset( $row[ $field ] ) ? $row[ $field ] : null );
		}

		return $row;
	}

	/**
	 * UTC DATETIME string to unix time.
	 *
	 * @param string|null $value Value.
	 * @return int|null
	 */
	public static function to_unix( $value ) {
		if ( empty( $value ) || '0000-00-00 00:00:00' === $value ) {
			return null;
		}
		$time = strtotime( $value . ' UTC' );
		return false === $time ? null : $time;
	}
}
