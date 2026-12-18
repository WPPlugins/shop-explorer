<?php
/**
 * Fixed-window rate limits for MCP traffic.
 *
 * @since 3.26.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Safety;

use SHOPEXPLORER\MCP\Database\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Atomic counters: the object cache when one is available, otherwise one
 * upsert statement on the counters table. Transients are only a fallback
 * before the table exists.
 *
 * @since 3.26.0
 */
class RateLimiter {

	const CACHE_GROUP = 'shopex_mcp_rl';

	/**
	 * Default limits: bucket => [max, window seconds].
	 *
	 * @return array
	 */
	public static function limits() {
		return apply_filters(
			'shopex_mcp_rate_limits',
			[
				'calls'          => [ 120, MINUTE_IN_SECONDS ],
				'calls_user'     => [ 240, MINUTE_IN_SECONDS ],
				'writes'         => [ 30, MINUTE_IN_SECONDS ],
				'sheet_fetch'    => [ 20, MINUTE_IN_SECONDS ],
				'ai_generate'    => [ 10, HOUR_IN_SECONDS ],
				'auth_fail'      => [ 10, 10 * MINUTE_IN_SECONDS ],
				'oauth_register' => [ 10, HOUR_IN_SECONDS ],
				'oauth_token'    => [ 60, MINUTE_IN_SECONDS ],
			]
		);
	}

	/**
	 * Counts one hit and reports whether the bucket is over its limit.
	 *
	 * @param string $bucket Bucket name.
	 * @param string $scope  Who is counted (caller key, "ip:…", "user:…" or "site").
	 * @return int 0 when allowed, otherwise seconds until the window resets.
	 */
	public static function hit( $bucket, $scope ) {
		$limits = self::limits();
		if ( ! isset( $limits[ $bucket ] ) ) {
			return 0;
		}

		list( $max, $window ) = $limits[ $bucket ];

		$key = self::key( $bucket, $scope );
		$now = time();

		if ( wp_using_ext_object_cache() ) {
			$state = self::hit_cache( $key, (int) $window, $now );
		} elseif ( Migrations::is_installed() ) {
			$state = self::hit_table( $key, (int) $window, $now );
		} else {
			$state = self::hit_transient( $key, (int) $window, $now );
		}

		return $state['hits'] > (int) $max ? max( 1, $state['reset'] - $now ) : 0;
	}

	/**
	 * Reports whether the bucket has reached its limit, without counting a hit.
	 *
	 * @param string $bucket Bucket name.
	 * @param string $scope  Who is counted.
	 * @return int Seconds until the window resets when over the limit, otherwise 0.
	 */
	public static function is_blocked( $bucket, $scope ) {
		$limits = self::limits();
		if ( ! isset( $limits[ $bucket ] ) ) {
			return 0;
		}

		list( $max ) = $limits[ $bucket ];

		$key = self::key( $bucket, $scope );
		$now = time();

		if ( wp_using_ext_object_cache() ) {
			$hits  = (int) wp_cache_get( $key, self::CACHE_GROUP );
			$reset = (int) wp_cache_get( $key . '_r', self::CACHE_GROUP );
			$state = [
				'hits'  => $hits,
				'reset' => $reset,
			];
		} elseif ( Migrations::is_installed() ) {
			global $wpdb;
			$table = Migrations::counters_table();
			$row   = $wpdb->get_row( $wpdb->prepare( "SELECT hits, reset_at FROM {$table} WHERE counter_key = %s", $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$state = [
				'hits'  => $row ? (int) $row['hits'] : 0,
				'reset' => $row ? (int) $row['reset_at'] : 0,
			];
		} else {
			$stored = get_transient( 'shopex_mcp_rl_' . $key );
			$state  = is_array( $stored ) ? [
				'hits'  => (int) $stored['count'],
				'reset' => (int) $stored['reset'],
			] : [
				'hits'  => 0,
				'reset' => 0,
			];
		}

		// The limit is the number of failures allowed: once it is reached the next attempt is refused.
		if ( $state['reset'] >= $now && $state['hits'] >= (int) $max ) {
			return max( 1, $state['reset'] - $now );
		}

		return 0;
	}

	/**
	 * Counter key (32 chars).
	 *
	 * @param string $bucket Bucket.
	 * @param string $scope  Scope.
	 * @return string
	 */
	private static function key( $bucket, $scope ) {
		return md5( $bucket . '|' . $scope );
	}

	/**
	 * Object cache path: wp_cache_add then wp_cache_incr.
	 *
	 * @param string $key    Counter key.
	 * @param int    $window Window seconds.
	 * @param int    $now    Current time.
	 * @return array { hits, reset }
	 */
	private static function hit_cache( $key, $window, $now ) {
		wp_cache_add( $key, 0, self::CACHE_GROUP, $window );
		wp_cache_add( $key . '_r', $now + $window, self::CACHE_GROUP, $window );

		$hits = wp_cache_incr( $key, 1, self::CACHE_GROUP );
		if ( false === $hits ) {
			// The entry expired between add and incr.
			wp_cache_set( $key, 1, self::CACHE_GROUP, $window );
			wp_cache_set( $key . '_r', $now + $window, self::CACHE_GROUP, $window );
			$hits = 1;
		}

		$reset = (int) wp_cache_get( $key . '_r', self::CACHE_GROUP );

		return [
			'hits'  => (int) $hits,
			'reset' => $reset > 0 ? $reset : $now + $window,
		];
	}

	/**
	 * Database path: one atomic upsert, then a read.
	 *
	 * @param string $key    Counter key.
	 * @param int    $window Window seconds.
	 * @param int    $now    Current time.
	 * @return array { hits, reset }
	 */
	private static function hit_table( $key, $window, $now ) {
		global $wpdb;
		$table = Migrations::counters_table();

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"INSERT INTO {$table} (counter_key, hits, reset_at) VALUES (%s, 1, %d) ON DUPLICATE KEY UPDATE hits = IF(reset_at < %d, 1, hits + 1), reset_at = IF(reset_at < %d, %d, reset_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$key,
				$now + $window,
				$now,
				$now,
				$now + $window
			)
		);

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT hits, reset_at FROM {$table} WHERE counter_key = %s", $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return [
			'hits'  => $row ? (int) $row['hits'] : 1,
			'reset' => $row ? (int) $row['reset_at'] : $now + $window,
		];
	}

	/**
	 * Transient fallback (table not created yet). Not atomic.
	 *
	 * @param string $key    Counter key.
	 * @param int    $window Window seconds.
	 * @param int    $now    Current time.
	 * @return array { hits, reset }
	 */
	private static function hit_transient( $key, $window, $now ) {
		$tkey  = 'shopex_mcp_rl_' . $key;
		$state = get_transient( $tkey );

		if ( ! is_array( $state ) || $state['reset'] <= $now ) {
			$state = [
				'count' => 0,
				'reset' => $now + $window,
			];
		}

		$state['count']++;
		set_transient( $tkey, $state, max( 1, $state['reset'] - $now ) );

		return [
			'hits'  => $state['count'],
			'reset' => $state['reset'],
		];
	}
}
