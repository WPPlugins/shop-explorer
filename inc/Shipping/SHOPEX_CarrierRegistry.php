<?php
/**
 * Shop Explorer Carrier Registry.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Shipping;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_CarrierRegistry {

	/**
	 * Custom carrier identifier.
	 */
	public const CUSTOM = 'custom';

	/**
	 * Cached carriers array.
	 *
	 * @var array<string, array<string, string>>|null
	 */
	private static ?array $carriers = null;

	/**
	 * Load all carriers from carriers.json and apply filter.
	 *
	 * @return array<string, array{id: string, name: string, country: string, url: string}>
	 */
	public static function all(): array {
		if ( null !== self::$carriers ) {
			return self::$carriers;
		}

		$raw = self::load_data();
		$carriers = [];

		foreach ( $raw as $item ) {
			$normalized = self::normalize( $item );
			if ( null !== $normalized ) {
				$carriers[ $normalized['id'] ] = $normalized;
			}
		}

		/**
		 * Filter the carrier registry.
		 *
		 * @param array<string, array{id: string, name: string, country: string, url: string}> $carriers
		 */
		$filtered = apply_filters( 'shopex_carriers', $carriers );

		if ( ! is_array( $filtered ) ) {
			$filtered = $carriers;
		}

		$clean = [];
		foreach ( $filtered as $id => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( empty( $item['id'] ) && is_string( $id ) ) {
				$item['id'] = $id;
			}
			$normalized = self::normalize( $item );
			if ( null !== $normalized ) {
				$clean[ $normalized['id'] ] = $normalized;
			}
		}

		self::$carriers = $clean;
		return self::$carriers;
	}

	/**
	 * Get carrier by ID.
	 *
	 * @param string $id Carrier ID.
	 * @return array{id: string, name: string, country: string, url: string}|null
	 */
	public static function get( string $id ): ?array {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Format tracking URL with tracking number.
	 *
	 * @param string $carrier_id Carrier slug.
	 * @param string $tracking_number Tracking number.
	 * @param string $custom_url Optional custom URL template.
	 * @return string
	 */
	public static function format_url( string $carrier_id, string $tracking_number, string $custom_url = '' ): string {
		$tracking_number = trim( $tracking_number );
		if ( '' === $tracking_number ) {
			return '';
		}

		$url_template = '';
		if ( self::CUSTOM === $carrier_id ) {
			$url_template = trim( $custom_url );
		} else {
			$carrier = self::get( $carrier_id );
			if ( $carrier && ! empty( $carrier['url'] ) ) {
				$url_template = $carrier['url'];
			}
		}

		if ( empty( $url_template ) ) {
			return '';
		}

		// Support both {tracking_number} and legacy {number} placeholders
		if ( strpos( $url_template, '{tracking_number}' ) !== false ) {
			return str_replace( '{tracking_number}', rawurlencode( $tracking_number ), $url_template );
		}
		if ( strpos( $url_template, '{number}' ) !== false ) {
			return str_replace( '{number}', rawurlencode( $tracking_number ), $url_template );
		}

		return $url_template;
	}

	/**
	 * Get sorted list of carriers with human-readable country names.
	 *
	 * @return array<int, array{id: string, name: string, country: string, country_name: string, url: string}>
	 */
	public static function list(): array {
		$carriers = array_values( self::all() );
		$countries = function_exists( 'WC' ) && WC()->countries ? (array) WC()->countries->get_countries() : [];

		foreach ( $carriers as &$carrier ) {
			$country = $carrier['country'] ?? 'INT';
			if ( 'INT' === $country ) {
				$carrier['country_name'] = __( 'International', 'shop-explorer' );
			} else {
				$carrier['country_name'] = $countries[ $country ] ?? $country;
			}
		}
		unset( $carrier );

		usort(
			$carriers,
			static fn( array $a, array $b ): int => strcasecmp( $a['name'], $b['name'] )
		);

		return $carriers;
	}

	/**
	 * Get enabled carrier IDs from settings. Empty means all enabled.
	 *
	 * @return string[]
	 */
	public static function enabled_ids(): array {
		$settings = get_option( 'shopex_tracking_settings', [] );
		$chosen = $settings['enabled_carriers'] ?? [];

		if ( ! is_array( $chosen ) || empty( $chosen ) ) {
			return array_keys( self::all() );
		}

		return self::sanitize_ids( $chosen );
	}

	/**
	 * Get enabled carriers list.
	 *
	 * @return array<int, array{id: string, name: string, country: string, country_name: string, url: string}>
	 */
	public static function enabled(): array {
		$ids = array_flip( self::enabled_ids() );

		return array_values(
			array_filter(
				self::list(),
				static fn( array $carrier ): bool => isset( $ids[ $carrier['id'] ] )
			)
		);
	}

	/**
	 * Sanitize carrier IDs list against registry.
	 *
	 * @param array $ids
	 * @return string[]
	 */
	public static function sanitize_ids( array $ids ): array {
		$known = self::all();
		$clean = [];

		foreach ( $ids as $id ) {
			if ( is_string( $id ) && isset( $known[ $id ] ) ) {
				$clean[] = $id;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Load raw data from JSON file.
	 *
	 * @return array
	 */
	private static function load_data(): array {
		$file = defined( 'SHOPEX_PATH' ) ? SHOPEX_PATH . 'inc/data/carriers.json' : __DIR__ . '/../data/carriers.json';

		if ( ! file_exists( $file ) || ! is_readable( $file ) ) {
			return [];
		}

		$content = file_get_contents( $file );
		if ( false === $content ) {
			return [];
		}

		$decoded = json_decode( $content, true );
		return is_array( $decoded ) ? $decoded : [];
	}

	/**
	 * Normalize a carrier entry.
	 *
	 * @param mixed $item
	 * @return array{id: string, name: string, country: string, url: string}|null
	 */
	private static function normalize( $item ): ?array {
		if ( ! is_array( $item ) ) {
			return null;
		}

		$id = sanitize_key( (string) ( $item['id'] ?? $item['slug'] ?? '' ) );
		$name = sanitize_text_field( (string) ( $item['name'] ?? '' ) );
		$country = strtoupper( sanitize_text_field( (string) ( $item['country'] ?? 'INT' ) ) );
		$url = esc_url_raw( (string) ( $item['url'] ?? '' ) );

		if ( '' === $id || '' === $name ) {
			return null;
		}

		// Ensure url has placeholder if possible
		if ( strpos( $url, '{number}' ) !== false ) {
			$url = str_replace( '{number}', '{tracking_number}', $url );
		}

		return [
			'id'      => $id,
			'name'    => $name,
			'country' => $country,
			'url'     => $url,
		];
	}
}
