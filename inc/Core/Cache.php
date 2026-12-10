<?php
/**
 * Versioned Cache Helper
 *
 * Wraps object cache / WordPress transients with automatic dependency version
 * key suffixes from SHOPEX_DataVersion so mutations invalidate stale entries
 * in O(1) without scanning wp_options.
 *
 * @package SHOPEXPLORER\Core
 * @since 1.10.0
 */

namespace SHOPEXPLORER\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SHOPEX_Cache
 */
class SHOPEX_Cache {

	/**
	 * Object cache group.
	 */
	const CACHE_GROUP = 'shopex';

	/**
	 * Default TTL (12 hours; freshness comes from version bumps).
	 */
	const DEFAULT_TTL = 43200;

	/**
	 * Bump when a cached payload's shape or meaning changes, so old entries are never served.
	 * 2: conversion_rate may be null when tracked visits < orders.
	 * 3: total_orders counts paid orders; rates.total counts all real orders.
	 */
	const SCHEMA = 3;

	/**
	 * Build a version-scoped cache key (<= 172 chars for transient safety).
	 *
	 * @param string $key  Logical cache key.
	 * @param array  $deps Dependency keys ('orders', 'products', 'customers').
	 * @return string
	 */
	public static function build_key( string $key, array $deps = [ 'orders' ] ): string {
		$versions = SHOPEX_DataVersion::get_versions();
		$parts    = [];
		foreach ( $deps as $dep ) {
			$parts[] = $dep . ':' . ( $versions[ $dep ] ?? 1 );
		}
		$ver_hash = implode( '_', $parts );
		$raw      = 'shopex_s' . self::SCHEMA . '_' . $key . '_' . $ver_hash;

		if ( strlen( $raw ) > 150 ) {
			return 'shopex_' . md5( $raw );
		}

		return sanitize_key( str_replace( ':', '_', $raw ) );
	}

	/**
	 * Read from cache without computing on a miss.
	 *
	 * @param string $key  Logical cache key.
	 * @param array  $deps Dependency keys.
	 * @return array{hit:bool, value:mixed}
	 */
	public static function get( string $key, array $deps = [ 'orders' ] ): array {
		$cache_key = self::build_key( $key, $deps );

		if ( wp_using_ext_object_cache() ) {
			$found = false;
			$val   = wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );
			if ( $found ) {
				return [
					'hit'   => true,
					'value' => $val,
				];
			}
			return [
				'hit'   => false,
				'value' => null,
			];
		}

		$val = get_transient( $cache_key );
		if ( false !== $val ) {
			return [
				'hit'   => true,
				'value' => $val,
			];
		}

		return [
			'hit'   => false,
			'value' => null,
		];
	}

	/**
	 * Store a value in the versioned cache.
	 *
	 * @param string $key   Logical cache key.
	 * @param array  $deps  Dependency keys.
	 * @param mixed  $value Value to cache.
	 * @param int    $ttl   Expiration in seconds.
	 * @return bool
	 */
	public static function set( string $key, array $deps, $value, int $ttl = self::DEFAULT_TTL ): bool {
		$cache_key = self::build_key( $key, $deps );

		if ( wp_using_ext_object_cache() ) {
			return wp_cache_set( $cache_key, $value, self::CACHE_GROUP, $ttl );
		}

		return set_transient( $cache_key, $value, $ttl );
	}

	/**
	 * Retrieve from cache or compute via callback and store.
	 *
	 * @param string   $key      Logical cache key.
	 * @param array    $deps     Dependency keys ('orders', 'products', 'customers').
	 * @param int      $ttl      TTL in seconds (default 12h).
	 * @param callable $callback Value producer on miss.
	 * @return mixed
	 */
	public static function remember( string $key, array $deps, int $ttl, callable $callback ) {
		$existing = self::get( $key, $deps );
		if ( $existing['hit'] ) {
			return $existing['value'];
		}

		$value = $callback();
		if ( null !== $value && false !== $value ) {
			self::set( $key, $deps, $value, $ttl > 0 ? $ttl : self::DEFAULT_TTL );
		}

		return $value;
	}
}
