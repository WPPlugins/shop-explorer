<?php
/**
 * Shared base for Shop Explorer MCP tools (metadata + schema helpers).
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Services;

use SHOPEXPLORER\MCP\Abilities\AbilityBase;

defined( 'ABSPATH' ) || exit;

/**
 * Tool classes set $meta = [ name, label, cat, pol, scope(read|write|publish|delete), ro, destr ].
 */
abstract class StoreTool extends AbilityBase {

	/** @var array */
	protected $meta = [];

	public function name() {
		return $this->meta['name'];
	}

	public function label() {
		return $this->meta['label'];
	}

	public function category(): string {
		return $this->meta['cat'];
	}

	public function sensitive_policy(): string {
		return $this->meta['pol'] ?? '';
	}

	public function annotations() {
		$ro = ! empty( $this->meta['ro'] );
		return [
			'readonly'    => $ro,
			'destructive' => ! empty( $this->meta['destr'] ),
			'idempotent'  => $ro,
			'open_world'  => ! empty( $this->meta['open'] ),
		];
	}

	public function scope() {
		$s = $this->meta['scope'] ?? 'read';
		$c = '\\SHOPEXPLORER\\MCP\\Auth\\Scopes::' . strtoupper( $s );
		return defined( $c ) ? constant( $c ) : parent::scope();
	}

	/** Schema: property. */
	public static function p( $type, string $desc = '', array $extra = [] ): array {
		return array_merge( [ 'type' => $type, 'description' => $desc ], $extra );
	}

	/** Schema: object. */
	public static function obj( array $props = [], array $req = [] ): array {
		$o = [ 'type' => 'object', 'properties' => $props ? $props : (object) [], 'additionalProperties' => false ];
		if ( $req ) {
			$o['required'] = $req;
		}
		return $o;
	}

	/** Pagination props. */
	public static function pg(): array {
		return [
			'page'     => self::p( 'integer', 'Page number.', [ 'minimum' => 1, 'default' => 1 ] ),
			'per_page' => self::p( 'integer', 'Items per page (max 100).', [ 'minimum' => 1, 'maximum' => 100, 'default' => 20 ] ),
		];
	}

	protected static function err( string $code, string $msg ) {
		return new \WP_Error( $code, $msg );
	}

	protected static function pp( array $in ): array {
		return [ max( 1, (int) ( $in['page'] ?? 1 ) ), min( 100, max( 1, (int) ( $in['per_page'] ?? 20 ) ) ) ];
	}
}
