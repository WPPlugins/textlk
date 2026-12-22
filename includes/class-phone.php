<?php
/**
 * Phone number normalisation (to digits-only international format, e.g. 94771234567).
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Phone {

	/**
	 * Normalise a phone number.
	 *
	 * @param string $raw          Anything a user typed: "077 123 4567", "+94771234567", "0094-77…".
	 * @param string $calling_code Country calling code to assume for local numbers (default Sri Lanka, 94).
	 * @return string|null Digits with country code, or null if not a usable mobile number.
	 */
	public static function normalize( string $raw, string $calling_code = '94' ): ?string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return null;
		}

		$international = ( 0 === strpos( $raw, '+' ) );
		$digits        = preg_replace( '/\D+/', '', $raw );

		if ( 0 === strpos( $digits, '00' ) ) {
			$digits        = substr( $digits, 2 );
			$international = true;
		}

		if ( ! $international ) {
			if ( '94' === $calling_code ) {
				$digits = self::local_lk( $digits );
			} elseif ( 0 === strpos( $digits, '0' ) ) {
				$digits = $calling_code . ltrim( $digits, '0' );
			} elseif ( 0 !== strpos( $digits, $calling_code ) ) {
				$digits = $calling_code . $digits;
			}
		} elseif ( 0 === strpos( $digits, '940' ) && 12 === strlen( $digits ) ) {
			$digits = '94' . substr( $digits, 3 ); // +94 077… typed with the trunk zero.
		}

		$valid = 0 === strpos( $digits, '94' )
			? (bool) preg_match( '/^947[0124-8]\d{7}$/', $digits ) // Sri Lanka mobile ranges.
			: (bool) preg_match( '/^[1-9]\d{7,14}$/', $digits );    // Generic E.164.

		/**
		 * Filter the normalised number. Return null to reject it.
		 *
		 * @param string|null $number Normalised number or null.
		 * @param string      $raw    Original input.
		 */
		return apply_filters( 'textlk_normalize_phone', $valid ? $digits : null, $raw );
	}

	/** Whether a normalised number belongs to one of the allowed calling codes. */
	public static function is_allowed( string $number, array $calling_codes ): bool {
		if ( array() === $calling_codes ) {
			return true;
		}
		foreach ( $calling_codes as $code ) {
			if ( '' !== $code && 0 === strpos( $number, (string) $code ) ) {
				return true;
			}
		}
		return false;
	}

	/** Full number for admin screens: 94771234567 → +94 77 123 4567. */
	public static function pretty( string $number ): string {
		if ( ! preg_match( '/^\d{8,15}$/', $number ) ) {
			return $number;
		}
		foreach ( self::countries() as $country ) {
			$cc = $country['code'];
			if ( 0 === strpos( $number, $cc ) && 9 === strlen( $number ) - strlen( $cc ) ) {
				$local = substr( $number, strlen( $cc ) );
				return '+' . $cc . ' ' . substr( $local, 0, 2 ) . ' ' . substr( $local, 2, 3 ) . ' ' . substr( $local, 5 );
			}
		}
		return '+' . $number;
	}

	/** Masks a number for display: 94771234567 → +94 77 ••• 4567. */
	/** A Sri Lankan number the way people type it (077 123 4567); others as +digits. */
	public static function local( string $number ): string {
		$n = preg_replace( '/\D+/', '', $number );
		if ( '' === $n ) {
			return '';
		}
		if ( 11 === strlen( $n ) && 0 === strpos( $n, '94' ) ) {
			return '0' . substr( $n, 2, 2 ) . ' ' . substr( $n, 4, 3 ) . ' ' . substr( $n, 7 );
		}
		return '+' . $n;
	}

	public static function mask( string $number ): string {
		$len = strlen( $number );
		if ( $len < 8 ) {
			return $number;
		}
		foreach ( self::countries() as $country ) {
			$cc = $country['code'];
			if ( 0 === strpos( $number, $cc ) ) {
				return '+' . $cc . ' ' . substr( $number, strlen( $cc ), 2 ) . ' ••• ' . substr( $number, -4 );
			}
		}
		return '+' . substr( $number, 0, 4 ) . ' ••• ' . substr( $number, -4 );
	}

	/**
	 * Countries the phone input offers. Only Sri Lanka for now; adding a
	 * country here (plus its local-number rules in normalize()) is all a
	 * future country picker needs. With one country the input shows a fixed
	 * flag + code; a picker appears only when there are several.
	 *
	 * @return array<string,array{name:string,code:string,flag:string,example:string}>
	 */
	public static function countries(): array {
		return array(
			'LK' => array(
				'name'    => __( 'Sri Lanka', 'textlk' ),
				'code'    => '94',
				'flag'    => "\u{1F1F1}\u{1F1F0}", // Regional indicators L + K.
				'example' => '77 123 4567',
			),
		);
	}

	/**
	 * Calling code for a WooCommerce billing country, e.g. "LK" → "94".
	 */
	public static function calling_code_for_country( string $country ): string {
		if ( '' !== $country && function_exists( 'WC' ) && WC()->countries ) {
			$code = WC()->countries->get_country_calling_code( $country );
			$code = is_array( $code ) ? reset( $code ) : $code;
			$code = preg_replace( '/\D+/', '', (string) $code );
			if ( '' !== $code ) {
				return $code;
			}
		}
		return '94';
	}

	private static function local_lk( string $digits ): string {
		$len = strlen( $digits );
		if ( 9 === $len && '7' === $digits[0] ) {
			return '94' . $digits;            // 771234567
		}
		if ( 10 === $len && '0' === $digits[0] ) {
			return '94' . substr( $digits, 1 ); // 0771234567
		}
		if ( 12 === $len && 0 === strpos( $digits, '940' ) ) {
			return '94' . substr( $digits, 3 ); // 940771234567
		}
		return $digits;                        // Already 94…, or invalid.
	}
}
