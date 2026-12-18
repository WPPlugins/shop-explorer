<?php
/**
 * Authorization codes (single use, 60 seconds, PKCE bound).
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\OAuth;

use SHOPEXPLORER\MCP\Auth\Scopes;
use SHOPEXPLORER\MCP\Auth\TokenStore;
use SHOPEXPLORER\MCP\Database\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, finds and consumes authorization codes. Only hashes are stored.
 *
 * @since 3.28.0
 */
class Codes {

	/**
	 * Code lifetime in seconds.
	 */
	const TTL = 60;

	/**
	 * Creates a code and returns the plain value.
	 *
	 * @param array $args client_id, user_id, redirect_uri, code_challenge, resource, scopes (array), duration.
	 * @return string Plain code ('' on failure).
	 */
	public static function create( array $args ) {
		global $wpdb;

		$plain = TokenStore::generate_plain( 'semcp_ac_' );
		$now   = time();

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Migrations::codes_table(),
			[
				'code_hash'      => TokenStore::hash( $plain ),
				'client_id'      => substr( (string) $args['client_id'], 0, 191 ),
				'user_id'        => (int) $args['user_id'],
				'redirect_uri'   => (string) $args['redirect_uri'],
				'code_challenge' => substr( (string) $args['code_challenge'], 0, 128 ),
				'resource'       => substr( (string) $args['resource'], 0, 255 ),
				'scopes'         => substr( Scopes::to_string( (array) $args['scopes'] ), 0, 191 ),
				'duration'       => substr( (string) $args['duration'], 0, 8 ),
				'grant_id'       => 0,
				'created_at'     => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at'     => gmdate( 'Y-m-d H:i:s', $now + self::TTL ),
			],
			[ '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' ]
		);

		return $ok ? $plain : '';
	}

	/**
	 * Finds a code by its plain value (any state).
	 *
	 * @param string $plain Plain code.
	 * @return array|null Row with unix times.
	 */
	public static function find( $plain ) {
		global $wpdb;

		if ( ! is_string( $plain ) || 0 !== strpos( $plain, 'semcp_ac_' ) || strlen( $plain ) > 100 ) {
			return null;
		}

		$table = Migrations::codes_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE code_hash = %s", TokenStore::hash( $plain ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( ! $row ) {
			return null;
		}

		$row['id']         = (int) $row['id'];
		$row['user_id']    = (int) $row['user_id'];
		$row['grant_id']   = (int) $row['grant_id'];
		$row['expires_at'] = TokenStore::to_unix( $row['expires_at'] );
		$row['used_at']    = TokenStore::to_unix( $row['used_at'] );

		return $row;
	}

	/**
	 * Atomically marks a code as used.
	 *
	 * @param int $id Code ID.
	 * @return bool True only for the one caller that consumed it.
	 */
	public static function consume( $id ) {
		global $wpdb;
		$table = Migrations::codes_table();

		$rows = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET used_at = %s WHERE id = %d AND used_at IS NULL", gmdate( 'Y-m-d H:i:s' ), (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return 1 === (int) $rows;
	}

	/**
	 * Stores the grant created from a code.
	 *
	 * @param int $id       Code ID.
	 * @param int $grant_id Grant ID.
	 * @return void
	 */
	public static function set_grant( $id, $grant_id ) {
		global $wpdb;
		$table = Migrations::codes_table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET grant_id = %d WHERE id = %d", (int) $grant_id, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Grant ID currently stored on a code.
	 *
	 * @param int $id Code ID.
	 * @return int
	 */
	public static function grant_of( $id ) {
		global $wpdb;
		$table = Migrations::codes_table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT grant_id FROM {$table} WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * PKCE S256 check.
	 *
	 * @param mixed  $verifier  code_verifier.
	 * @param string $challenge Stored code_challenge.
	 * @return bool
	 */
	public static function pkce_ok( $verifier, $challenge ) {
		if ( ! is_string( $verifier ) || ! preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $verifier ) ) {
			return false;
		}
		$computed = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return hash_equals( (string) $challenge, $computed );
	}
}
