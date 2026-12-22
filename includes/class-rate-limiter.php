<?php
/**
 * Fixed-window rate limiter on transients (object cache when present).
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Rate_Limiter {

	/**
	 * Record a hit and report whether it is within the limit.
	 *
	 * @param string $bucket Logical bucket name.
	 * @param int    $max    Allowed hits per window.
	 * @param int    $window Window length in seconds.
	 * @return bool True if allowed.
	 */
	public static function hit( string $bucket, int $max, int $window ): bool {
		$key   = 'textlk_rl_' . md5( $bucket );
		$state = get_transient( $key );
		$now   = time();

		if ( ! is_array( $state ) || $state['reset'] <= $now ) {
			$state = array(
				'count' => 0,
				'reset' => $now + $window,
			);
		}

		if ( $state['count'] >= $max ) {
			return false;
		}

		++$state['count'];
		set_transient( $key, $state, max( 1, $state['reset'] - $now ) );
		return true;
	}

	/** Seconds until the bucket resets (0 if open). */
	public static function retry_after( string $bucket ): int {
		$state = get_transient( 'textlk_rl_' . md5( $bucket ) );
		return is_array( $state ) ? max( 0, $state['reset'] - time() ) : 0;
	}

	public static function client_ip(): string {
		// REMOTE_ADDR only. Sites behind a trusted proxy/CDN can supply the real IP via this filter.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'textlk_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}
}
