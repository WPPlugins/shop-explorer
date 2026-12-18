<?php
/**
 * Privacy helpers for MCP tools: PII masking and secret scrubbing.
 *
 * @since 1.11.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Safety;

use SHOPEXPLORER\MCP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Static helpers the abilities call before returning data.
 *
 * @since 1.11.0
 */
class Privacy {

	/**
	 * Keys that are always removed from tool output.
	 */
	const SECRET_PATTERN = '/(api[_-]?key|secret|password|passwd|token|license)/i';

	/**
	 * Whether a sensitive policy (pii, customer_email, refund, delete, settings) is on.
	 *
	 * @param string $policy Policy key.
	 * @return bool
	 */
	public static function allows( string $policy ): bool {
		return Settings::policy( $policy );
	}

	/**
	 * Masks customer personal data unless the `pii` policy is on.
	 *
	 * Masks: first/last/full name (first name + initial), email (j***@d***.com),
	 * phone (last 2 digits), street/address lines, postcode. Keeps city, state, country.
	 * Works on flat arrays and on nested billing/shipping/address arrays.
	 *
	 * @param array $c Customer-like data.
	 * @return array
	 */
	public static function customer( array $c ): array {
		if ( self::allows( 'pii' ) ) {
			return $c;
		}

		// Full name fields: "John Doe" -> "John D.".
		foreach ( [ 'name', 'full_name', 'display_name', 'customer_name', 'billing_name', 'shipping_name' ] as $key ) {
			if ( isset( $c[ $key ] ) && is_string( $c[ $key ] ) ) {
				$c[ $key ] = self::mask_name( $c[ $key ] );
			}
		}

		// Last names: initial only.
		foreach ( $c as $key => $value ) {
			if ( ! is_string( $key ) ) {
				continue;
			}

			if ( is_array( $value ) ) {
				if ( preg_match( '/billing|shipping|address|customer|contact/i', $key ) ) {
					$c[ $key ] = self::customer( $value );
				}
				continue;
			}

			if ( ! is_scalar( $value ) || '' === (string) $value ) {
				continue;
			}

			$value = (string) $value;

			if ( preg_match( '/last_?name$/i', $key ) ) {
				$c[ $key ] = self::initial( $value );
			} elseif ( preg_match( '/e?mail/i', $key ) ) {
				$c[ $key ] = self::mask_email( $value );
			} elseif ( preg_match( '/phone|mobile|tel$/i', $key ) ) {
				$c[ $key ] = self::mask_phone( $value );
			} elseif ( preg_match( '/^(billing_|shipping_)?(address(_[12])?|street.*|postcode|zip|company)$/i', $key ) ) {
				$c[ $key ] = '***';
			} elseif ( preg_match( '/^(ip|ip_address|customer_ip_address|user_agent|customer_user_agent)$/i', $key ) ) {
				$c[ $key ] = '***';
			}
		}

		return $c;
	}

	/**
	 * Recursively removes secret-looking keys. Always on, whatever the settings.
	 *
	 * @param mixed $data Data.
	 * @return mixed
	 */
	public static function scrub( $data ) {
		if ( is_object( $data ) && ! ( $data instanceof \JsonSerializable ) ) {
			$data = get_object_vars( $data );
		}

		if ( ! is_array( $data ) ) {
			return $data;
		}

		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && preg_match( self::SECRET_PATTERN, $key ) ) {
				unset( $data[ $key ] );
				continue;
			}
			if ( is_array( $value ) || is_object( $value ) ) {
				$data[ $key ] = self::scrub( $value );
			}
		}

		return $data;
	}

	/**
	 * "John Doe" -> "John D.".
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function mask_name( string $name ): string {
		$parts = preg_split( '/\s+/', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( empty( $parts ) ) {
			return '';
		}
		$first = array_shift( $parts );
		if ( empty( $parts ) ) {
			return $first;
		}
		return $first . ' ' . self::initial( end( $parts ) );
	}

	/**
	 * "Doe" -> "D.".
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function initial( string $value ): string {
		$value = trim( $value );
		return '' === $value ? '' : mb_strtoupper( mb_substr( $value, 0, 1 ) ) . '.';
	}

	/**
	 * "john@doe.com" -> "j***@d***.com".
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function mask_email( string $email ): string {
		$at = strrpos( $email, '@' );
		if ( false === $at ) {
			return '***';
		}
		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );
		$dot    = strrpos( $domain, '.' );
		$host   = false === $dot ? $domain : substr( $domain, 0, $dot );
		$tld    = false === $dot ? '' : substr( $domain, $dot );

		return mb_substr( $local, 0, 1 ) . '***@' . mb_substr( $host, 0, 1 ) . '***' . $tld;
	}

	/**
	 * "+1 555 123 4567" -> "***67".
	 *
	 * @param string $phone Phone.
	 * @return string
	 */
	public static function mask_phone( string $phone ): string {
		$digits = preg_replace( '/\D+/', '', $phone );
		return strlen( $digits ) < 2 ? '***' : '***' . substr( $digits, -2 );
	}
}
