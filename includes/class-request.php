<?php
/**
 * Typed, sanitised access to $_POST.
 *
 * Every value is unslashed and sanitised at the moment it is read
 * ("sanitize early"). Callers must verify the nonce and capability first;
 * this class only reads.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Missing -- Callers verify nonces before reading.

final class Request {

	public static function text( string $key, string $fallback = '' ): string {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $fallback;
	}

	public static function textarea( string $key, string $fallback = '' ): string {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : $fallback;
	}

	public static function key( string $key, string $fallback = '' ): string {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : $fallback;
	}

	public static function int( string $key, int $fallback = 0 ): int {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : $fallback;
	}

	public static function bool( string $key ): bool {
		return ! empty( $_POST[ $key ] );
	}

	/** @return string[] List of sanitize_key() values. */
	public static function key_list( string $key ): array {
		if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'sanitize_key', wp_unslash( $_POST[ $key ] ) ) ) );
	}

	/** @return array<string, bool> Keys sanitised with sanitize_key(). */
	public static function bool_map( string $key ): array {
		$out = array();
		if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) {
			foreach ( wp_unslash( $_POST[ $key ] ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keys and values sanitised below.
				$out[ sanitize_key( (string) $k ) ] = ! empty( $v );
			}
		}
		return $out;
	}

	/** @return array<string, string> Keys sanitised with sanitize_key(), values with sanitize_textarea_field(). */
	public static function textarea_map( string $key ): array {
		$out = array();
		if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) {
			foreach ( wp_unslash( $_POST[ $key ] ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keys and values sanitised below.
				if ( is_scalar( $v ) ) {
					$out[ sanitize_key( (string) $k ) ] = sanitize_textarea_field( (string) $v );
				}
			}
		}
		return $out;
	}
}
