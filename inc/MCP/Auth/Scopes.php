<?php
/**
 * OAuth-style scopes for MCP access.
 *
 * @since 3.28.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Auth;

use SHOPEXPLORER\MCP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Scope list, parsing and checks.
 *
 * @since 3.28.0
 */
class Scopes {

	const READ    = 'shopex:read';
	const WRITE   = 'shopex:write';
	const PUBLISH = 'shopex:publish';
	const DELETE  = 'shopex:delete';

	/**
	 * Every scope, in canonical order.
	 *
	 * @return string[]
	 */
	public static function all() {
		return [ self::READ, self::WRITE, self::PUBLISH, self::DELETE ];
	}

	/**
	 * Scopes that can be granted right now (delete needs the policy).
	 *
	 * @return string[]
	 */
	public static function grantable() {
		$all = self::all();
		if ( ! Settings::policy( 'delete' ) ) {
			$all = array_values( array_diff( $all, [ self::DELETE ] ) );
		}
		return $all;
	}

	/**
	 * Parses a space separated scope string. Unknown scopes are dropped,
	 * read is always added.
	 *
	 * @param mixed $scope_string Scope string.
	 * @return string[]
	 */
	public static function parse( $scope_string ) {
		$given = is_string( $scope_string ) ? preg_split( '/\s+/', trim( $scope_string ), -1, PREG_SPLIT_NO_EMPTY ) : [];
		$given = is_array( $given ) ? $given : [];
		$given[] = self::READ;

		return array_values( array_intersect( self::all(), $given ) );
	}

	/**
	 * Space separated string.
	 *
	 * @param string[] $scopes Scopes.
	 * @return string
	 */
	public static function to_string( array $scopes ) {
		return implode( ' ', $scopes );
	}

	/**
	 * Whether the granted scopes allow the required one.
	 *
	 * @param string[] $granted  Granted scopes.
	 * @param string   $required Required scope.
	 * @return bool
	 */
	public static function allows( array $granted, $required ) {
		if ( self::READ === $required ) {
			return true;
		}
		if ( self::DELETE === $required && ! Settings::policy( 'delete' ) ) {
			return false;
		}
		return in_array( $required, $granted, true );
	}

	/**
	 * Scope a tool handler needs.
	 *
	 * @param object $handler Ability.
	 * @return string
	 */
	public static function for_handler( $handler ) {
		return $handler->scope();
	}

	/**
	 * Translated label and description per scope.
	 *
	 * @return array<string,array{label:string,description:string}>
	 */
	public static function labels() {
		return [
			self::READ    => [
				'label'       => __( 'Read', 'shop-explorer' ),
				'description' => __( 'See orders, products, stock, reports and store settings.', 'shop-explorer' ),
			],
			self::WRITE   => [
				'label'       => __( 'Write', 'shop-explorer' ),
				'description' => __( 'Change orders, products, stock, coupons, expenses and other store data.', 'shop-explorer' ),
			],
			self::PUBLISH => [
				'label'       => __( 'Publish', 'shop-explorer' ),
				'description' => __( 'Actions customers can see: emails to customers, refunds, publishing products.', 'shop-explorer' ),
			],
			self::DELETE  => [
				'label'       => __( 'Delete', 'shop-explorer' ),
				'description' => __( 'Delete orders, products, coupons and other items (needs the Allow deleting policy).', 'shop-explorer' ),
			],
		];
	}
}
