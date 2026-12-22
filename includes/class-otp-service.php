<?php
/**
 * One-time passcodes.
 *
 * - Codes come from random_int() and are stored only as an HMAC, bound to
 *   purpose + phone, in a transient that expires with the code.
 * - No PHP sessions or cookies, so full-page caches keep working.
 * - Abuse controls (SMS pumping / brute force): allowed country codes, resend
 *   cooldown, per-phone, per-IP and site-wide hourly caps, 5 attempts per code.
 * - After a successful check a short-lived signed "proof" is issued so a form
 *   can be re-submitted (e.g. checkout failed on another field) without a new SMS.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Otp_Service {

	public const MAX_ATTEMPTS   = 5;
	public const RESEND_SECONDS = 60;
	public const PROOF_TTL      = 1800;

	/** Purposes this service will issue codes for. */
	public const PURPOSES = array( 'login', 'register', 'checkout', 'signin', 'link' );

	/**
	 * Send a code.
	 *
	 * @param string $purpose One of PURPOSES.
	 * @param string $phone   Normalised number.
	 */
	public static function send( string $purpose, string $phone ): Result {
		$result = self::do_send( $purpose, $phone );
		// Successful and failed deliveries are logged by Messenger; log the requests we blocked.
		if ( ! $result->ok && 'send_failed' !== $result->code ) {
			Logger::event( 'verification', $phone, 'blocked', $result->code, array( 'purpose' => $purpose ) );
		}
		return $result;
	}

	private static function do_send( string $purpose, string $phone ): Result {
		if ( ! in_array( $purpose, self::PURPOSES, true ) ) {
			return Result::fail( __( 'Invalid request.', 'textlk' ), 'bad_purpose' );
		}

		if ( ! Phone::is_allowed( $phone, (array) Settings::get( 'otp.countries', array( '94' ) ) ) ) {
			return Result::fail( __( 'Verification codes cannot be sent to this country.', 'textlk' ), 'country' );
		}

		$state = self::state( $purpose, $phone );
		if ( $state && ( time() - $state['sent'] ) < self::RESEND_SECONDS ) {
			/* translators: %d: seconds */
			return Result::fail( sprintf( __( 'Please wait %d seconds before requesting another code.', 'textlk' ), self::RESEND_SECONDS - ( time() - $state['sent'] ) ), 'cooldown' );
		}

		$ip     = Rate_Limiter::client_ip();
		$limits = apply_filters(
			'textlk_otp_limits',
			array(
				'phone'  => 5,
				'ip'     => 10,
				'global' => (int) Settings::get( 'otp.hourly_cap', 200 ),
			)
		);

		if ( ! Rate_Limiter::hit( 'otp_phone_' . $phone, (int) $limits['phone'], HOUR_IN_SECONDS )
			|| ! Rate_Limiter::hit( 'otp_ip_' . $ip, (int) $limits['ip'], HOUR_IN_SECONDS ) ) {
			return Result::fail( __( 'Too many code requests. Please try again later.', 'textlk' ), 'rate_limited' );
		}
		if ( ! Rate_Limiter::hit( 'otp_global', max( 1, (int) $limits['global'] ), HOUR_IN_SECONDS ) ) {
			do_action( 'textlk_otp_global_cap_reached', $limits['global'] );
			return Result::fail( __( 'Verification is temporarily unavailable. Please try again later.', 'textlk' ), 'global_cap' );
		}

		$length = min( 8, max( 4, (int) Settings::get( 'otp.length', 6 ) ) );
		$expiry = min( 30, max( 1, (int) Settings::get( 'otp.expiry', 5 ) ) );
		$code   = str_pad( (string) random_int( 0, ( 10 ** $length ) - 1 ), $length, '0', STR_PAD_LEFT );

		$message            = new Message(
			$phone,
			Template::render(
				Settings::template( 'otp' ),
				array(
					'otp'       => $code,
					'site_name' => Template::site_name(),
					'minutes'   => $expiry,
				)
			),
			Message::TYPE_OTP
		);
		$message->sensitive = true;
		$message->context   = array( 'purpose' => $purpose );

		$result = Messenger::send( $message );
		if ( ! $result->ok ) {
			return Result::fail( __( 'We could not send the code. Please try again shortly.', 'textlk' ), 'send_failed' );
		}

		set_transient(
			self::key( $purpose, $phone ),
			array(
				'hash'     => self::hash( $code, $purpose, $phone ),
				'expires'  => time() + $expiry * MINUTE_IN_SECONDS,
				'sent'     => time(),
				'attempts' => 0,
			),
			$expiry * MINUTE_IN_SECONDS
		);

		return Result::ok( __( 'Verification code sent.', 'textlk' ), array( 'resend_after' => self::RESEND_SECONDS ) );
	}

	/**
	 * Check a code. A correct code is consumed.
	 */
	public static function verify( string $purpose, string $phone, string $code ): Result {
		$result = self::do_verify( $purpose, $phone, $code );
		Logger::event( 'verification', $phone, $result->ok ? 'verified' : 'failed', $result->ok ? '' : $result->code, array( 'purpose' => $purpose ) );
		return $result;
	}

	private static function do_verify( string $purpose, string $phone, string $code ): Result {
		$code  = preg_replace( '/\D+/', '', $code );
		$key   = self::key( $purpose, $phone );
		$state = self::state( $purpose, $phone );

		if ( ! $state || $state['expires'] < time() ) {
			return Result::fail( __( 'The code has expired. Please request a new one.', 'textlk' ), 'expired' );
		}
		if ( $state['attempts'] >= self::MAX_ATTEMPTS ) {
			delete_transient( $key );
			return Result::fail( __( 'Too many wrong attempts. Please request a new code.', 'textlk' ), 'locked' );
		}

		if ( '' === $code || ! hash_equals( $state['hash'], self::hash( $code, $purpose, $phone ) ) ) {
			++$state['attempts'];
			set_transient( $key, $state, max( 1, $state['expires'] - time() ) );
			return Result::fail( __( 'The code is incorrect.', 'textlk' ), 'mismatch' );
		}

		delete_transient( $key );
		return Result::ok( __( 'Phone number verified.', 'textlk' ) );
	}

	/** Signed token proving $phone was verified for $purpose recently. */
	public static function issue_proof( string $purpose, string $phone ): string {
		$expires = time() + self::PROOF_TTL;
		return $expires . '.' . hash_hmac( 'sha256', "proof|{$purpose}|{$phone}|{$expires}", wp_salt( 'nonce' ) );
	}

	public static function check_proof( string $proof, string $purpose, string $phone ): bool {
		$parts = explode( '.', $proof, 2 );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || (int) $parts[0] < time() ) {
			return false;
		}
		return hash_equals( hash_hmac( 'sha256', "proof|{$purpose}|{$phone}|{$parts[0]}", wp_salt( 'nonce' ) ), $parts[1] );
	}

	private static function state( string $purpose, string $phone ): ?array {
		$state = get_transient( self::key( $purpose, $phone ) );
		return is_array( $state ) && isset( $state['hash'], $state['expires'], $state['sent'], $state['attempts'] ) ? $state : null;
	}

	private static function key( string $purpose, string $phone ): string {
		return 'textlk_otp_' . md5( $purpose . '|' . $phone );
	}

	private static function hash( string $code, string $purpose, string $phone ): string {
		return hash_hmac( 'sha256', "{$purpose}|{$phone}|{$code}", wp_salt( 'auth' ) );
	}
}
