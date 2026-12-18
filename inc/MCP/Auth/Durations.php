<?php
/**
 * Allowed access durations for MCP connections.
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Auth;

defined( 'ABSPATH' ) || exit;

/**
 * Fixed list of durations. There is deliberately no "never".
 *
 * @since 3.28.0
 */
class Durations {

	/**
	 * Duration key => seconds.
	 *
	 * @var int[]
	 */
	const CHOICES = [
		'1h'  => HOUR_IN_SECONDS,
		'1d'  => DAY_IN_SECONDS,
		'7d'  => 7 * DAY_IN_SECONDS,
		'15d' => 15 * DAY_IN_SECONDS,
		'30d' => 30 * DAY_IN_SECONDS,
		'90d' => 90 * DAY_IN_SECONDS,
	];

	const DEFAULT_KEY = '1d';

	/**
	 * Seconds for a key (unknown key gives the default).
	 *
	 * @param mixed $key Duration key.
	 * @return int
	 */
	public static function seconds( $key ) {
		return self::CHOICES[ self::sanitize( $key ) ];
	}

	/**
	 * Normalises a key.
	 *
	 * @param mixed $key Duration key.
	 * @return string
	 */
	public static function sanitize( $key ) {
		return ( is_string( $key ) && isset( self::CHOICES[ $key ] ) ) ? $key : self::DEFAULT_KEY;
	}

	/**
	 * Translated labels.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return [
			'1h'  => __( '1 hour', 'shop-explorer' ),
			'1d'  => __( '1 day', 'shop-explorer' ),
			'7d'  => __( '7 days', 'shop-explorer' ),
			'15d' => __( '15 days', 'shop-explorer' ),
			'30d' => __( '30 days', 'shop-explorer' ),
			'90d' => __( '90 days', 'shop-explorer' ),
		];
	}
}
