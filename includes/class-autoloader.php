<?php
/**
 * PSR-4-style autoloader using WordPress file naming.
 *
 * TextLK\Otp_Service        → includes/class-otp-service.php
 * TextLK\Channels\Channel   → includes/channels/interface-channel.php (interfaces)
 * TextLK\Woo\Notifications  → includes/woo/class-notifications.php
 *
 * Classes load only when first used, so a request that never touches
 * a feature never parses its code.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	public static function load( string $class ): void {
		if ( 0 !== strpos( $class, __NAMESPACE__ . '\\' ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class, strlen( __NAMESPACE__ ) + 1 ) );
		$name  = strtolower( str_replace( '_', '-', array_pop( $parts ) ) );
		$dir   = TEXTLK_DIR . 'includes/' . ( $parts ? strtolower( implode( '/', $parts ) ) . '/' : '' );

		foreach ( array( 'class-', 'interface-' ) as $prefix ) {
			$file = $dir . $prefix . $name . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
				return;
			}
		}
	}
}
