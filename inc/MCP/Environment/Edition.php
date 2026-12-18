<?php
/**
 * Which plugins extend the MCP module (reporting only).
 *
 * Free never checks for Pro to unlock anything: Pro tools and settings exist
 * only when Shop Explorer Pro registers them through the MCP hooks. This class
 * just reports which extensions did so.
 *
 * @since 3.26.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Environment;

defined( 'ABSPATH' ) || exit;

/**
 * Extension registry for status reports.
 *
 * @since 3.26.0
 */
class Edition {

	/**
	 * Extensions that registered with MCP.
	 *
	 * @return array slug => {label, version}
	 */
	public static function extensions() {
		/**
		 * Filters the plugins that extend Shop Explorer MCP.
		 *
		 * Shop Explorer Pro adds 'pro' => [ 'label' => 'Shop Explorer Pro', 'version' => '…' ]
		 * when it registers its tools.
		 *
		 * @since 3.26.0
		 *
		 * @param array $extensions slug => {label, version}.
		 */
		$extensions = apply_filters( 'shopex_mcp_extensions', [] );

		return is_array( $extensions ) ? $extensions : [];
	}

	/**
	 * Short form for tool results.
	 *
	 * @return array
	 */
	public static function envelope() {
		return [ 'extensions' => array_keys( self::extensions() ) ];
	}

	/**
	 * Summary used by get-status and the admin API.
	 *
	 * @return array
	 */
	public static function summary() {
		return [
			'free_version' => defined( 'SHOPEX_VERSION' ) ? SHOPEX_VERSION : '',
			'extensions'   => self::extensions(),
		];
	}
}
