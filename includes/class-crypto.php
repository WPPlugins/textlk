<?php
/**
 * Encrypts secrets at rest with libsodium (bundled with WordPress via sodium_compat).
 *
 * The key is derived from the site's AUTH salt, so a leaked database dump alone
 * does not reveal the Text.lk API token. If the salts are rotated the token must
 * be entered again.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Crypto {

	private const PREFIX = 'tlk1:';

	public static function encrypt( string $plain ): string {
		try {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$box   = sodium_crypto_secretbox( $plain, $nonce, self::key() );
			return self::PREFIX . base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	public static function decrypt( string $stored ): string {
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		try {
			$plain = sodium_crypto_secretbox_open(
				substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				self::key()
			);
		} catch ( \Throwable $e ) {
			return '';
		}
		return false === $plain ? '' : $plain;
	}

	private static function key(): string {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . '|textlk', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
