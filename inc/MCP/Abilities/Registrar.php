<?php
/**
 * Registers the Shop Explorer ability category and abilities.
 *
 * @since 1.11.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities;

use SHOPEXPLORER\MCP\MCP;

defined( 'ABSPATH' ) || exit;

/**
 * Holds one handler instance per ability.
 *
 * @since 1.11.0
 */
class Registrar {

	/**
	 * Handler instances keyed by ability name.
	 *
	 * @var AbilityBase[]
	 */
	private static $handlers = [];

	/**
	 * Free ability classes, in display order (from catalog.php).
	 *
	 * @return string[]
	 */
	public static function core_classes() {
		$file    = __DIR__ . '/catalog.php';
		$classes = is_readable( $file ) ? include $file : [];

		return is_array( $classes ) ? $classes : [];
	}

	/**
	 * Every ability class: Free's plus the ones extensions add.
	 *
	 * @return string[]
	 */
	public static function classes() {
		$core = self::core_classes();

		/**
		 * Filters the Shop Explorer MCP ability classes.
		 *
		 * Shop Explorer Pro adds its tools here. Each class must extend
		 * SHOPEXPLORER\MCP\Abilities\AbilityBase; anything else is ignored.
		 *
		 * @since 1.11.0
		 *
		 * @param string[] $classes Fully qualified class names.
		 */
		$classes = apply_filters( 'shopex_mcp_abilities', $core );

		if ( ! is_array( $classes ) ) {
			return $core;
		}

		return array_values(
			array_unique(
				array_filter(
					$classes,
					function ( $class ) {
						return is_string( $class ) && class_exists( $class ) && is_subclass_of( $class, AbilityBase::class );
					}
				)
			)
		);
	}

	/**
	 * Registers the "shopex" category.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( MCP::CATEGORY ) ) {
			return;
		}

		wp_register_ability_category(
			MCP::CATEGORY,
			[
				'label'       => __( 'Shop Explorer', 'shop-explorer' ),
				'description' => __( 'Manage the WooCommerce store: orders, products, stock, customers, invoices and more.', 'shop-explorer' ),
			]
		);
	}

	/**
	 * Registers every ability.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		foreach ( self::handlers() as $name => $handler ) {
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
				continue;
			}
			$handler->register();
		}
	}

	/**
	 * Handler instances.
	 *
	 * @return AbilityBase[]
	 */
	public static function handlers() {
		// Built once per request, after extensions hooked in (abilities load after init).
		if ( empty( self::$handlers ) ) {
			foreach ( self::classes() as $class ) {
				try {
					$handler = new $class();
				} catch ( \Throwable $e ) {
					continue;
				}
				if ( 0 === strpos( $handler->name(), MCP::CATEGORY . '/' ) && ! isset( self::$handlers[ $handler->name() ] ) ) {
					self::$handlers[ $handler->name() ] = $handler;
				}
			}
		}

		return self::$handlers;
	}

	/**
	 * Forgets the handler instances (they are rebuilt on next use).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$handlers = [];
	}

	/**
	 * Handler for an ability name.
	 *
	 * @param string $name Ability name.
	 * @return AbilityBase|null
	 */
	public static function handler( $name ) {
		$handlers = self::handlers();
		return isset( $handlers[ $name ] ) ? $handlers[ $name ] : null;
	}
}
