<?php
/**
 * CAPTCHA check before a verification code is sent.
 *
 * Supported: Cloudflare Turnstile, Google reCAPTCHA v2 (checkbox), Google
 * reCAPTCHA v3 (invisible, score based) and hCaptcha. Off by default. The
 * provider's script loads only on pages that show a verification form, and
 * every token is verified server-side before an SMS is sent.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Captcha {

	public const SECRET_OPTION = 'textlk_captcha_secret';
	public const ACTION        = 'textlk_otp'; // reCAPTCHA v3 action name.

	/** @return array<string, array{label:string, script:string, verify:string}> */
	public static function providers(): array {
		return array(
			'turnstile'    => array(
				'label'  => __( 'Cloudflare Turnstile', 'textlk' ),
				'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=textlkCaptchaReady', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- CAPTCHA must load from the provider; documented under External services.
				'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Server-side verification endpoint.
			),
			'recaptcha_v2' => array(
				'label'  => __( 'Google reCAPTCHA v2 (checkbox)', 'textlk' ),
				'script' => 'https://www.google.com/recaptcha/api.js?render=explicit&onload=textlkCaptchaReady', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- CAPTCHA must load from the provider; documented under External services.
				'verify' => 'https://www.google.com/recaptcha/api/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Server-side verification endpoint.
			),
			'recaptcha_v3' => array(
				'label'  => __( 'Google reCAPTCHA v3 (invisible)', 'textlk' ),
				'script' => 'https://www.google.com/recaptcha/api.js?render=%s', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- CAPTCHA must load from the provider; documented under External services.
				'verify' => 'https://www.google.com/recaptcha/api/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Server-side verification endpoint.
			),
			'hcaptcha'     => array(
				'label'  => __( 'hCaptcha', 'textlk' ),
				'script' => 'https://js.hcaptcha.com/1/api.js?render=explicit&onload=textlkCaptchaReady', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- CAPTCHA must load from the provider; documented under External services.
				'verify' => 'https://api.hcaptcha.com/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Server-side verification endpoint.
			),
		);
	}

	public static function provider(): string {
		$p = (string) Settings::get( 'captcha.provider', '' );
		return array_key_exists( $p, self::providers() ) ? $p : '';
	}

	public static function site_key(): string {
		return (string) Settings::get( 'captcha.site_key', '' );
	}

	public static function secret(): string {
		$stored = get_option( self::SECRET_OPTION, '' );
		return is_string( $stored ) && '' !== $stored ? Crypto::decrypt( $stored ) : '';
	}

	public static function set_secret( string $secret ): void {
		if ( '' === $secret ) {
			delete_option( self::SECRET_OPTION );
			return;
		}
		update_option( self::SECRET_OPTION, Crypto::encrypt( $secret ), false );
	}

	/** On only when a provider and both keys are configured. */
	public static function enabled(): bool {
		return '' !== self::provider() && '' !== self::site_key() && '' !== self::secret();
	}

	/** Script URL for the current provider. */
	public static function script_url(): string {
		$provider = self::provider();
		if ( '' === $provider ) {
			return '';
		}
		$url = self::providers()[ $provider ]['script'];
		return 'recaptcha_v3' === $provider ? sprintf( $url, rawurlencode( self::site_key() ) ) : $url;
	}

	/**
	 * Popular CAPTCHA plugins (wordpress.org folder => name). They protect form
	 * submission, not our code-sending endpoint, so ours stays on; this list is
	 * only used to advise the admin.
	 *
	 * @return array<string, string>
	 */
	public static function known_plugins(): array {
		return array(
			'simple-cloudflare-turnstile'  => 'Simple CAPTCHA with Cloudflare Turnstile',
			'advanced-google-recaptcha'    => 'Advanced Google reCAPTCHA',
			'hcaptcha-for-forms-and-more'  => 'hCaptcha for WP',
			'advanced-nocaptcha-recaptcha' => 'CAPTCHA 4WP',
			'google-captcha'               => 'reCaptcha by BestWebSoft',
			'login-recaptcha'              => 'Login No Captcha reCAPTCHA',
			'recaptcha-woo'                => 'reCAPTCHA for WooCommerce',
		);
	}

	/** @return string[] Names of active known CAPTCHA plugins. */
	public static function detected_plugins(): array {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$known = self::known_plugins();
		$found = array();
		foreach ( $active as $file ) {
			$dir = dirname( (string) $file );
			if ( isset( $known[ $dir ] ) ) {
				$found[ $dir ] = $known[ $dir ];
			}
		}
		return array_values( $found );
	}

	/**
	 * Can a script already loaded by another plugin serve our widget?
	 *
	 * @param string $src Script URL.
	 */
	public static function can_reuse( string $src ): bool {
		switch ( self::provider() ) {
			case 'turnstile':
				return false !== strpos( $src, 'challenges.cloudflare.com/turnstile/' ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Only matches another plugin's script URL; loads nothing.
			case 'hcaptcha':
				return (bool) preg_match( '#//(js\.)?hcaptcha\.com/1/api\.js#', $src );
			case 'recaptcha_v2':
				// Any reCAPTCHA api.js exposes grecaptcha.render().
				return (bool) preg_match( '#//www\.(google|recaptcha)\.(com|net)/recaptcha/api\.js#', $src );
			case 'recaptcha_v3':
				// v3 needs the script loaded with our own site key.
				return (bool) preg_match( '#//www\.(google|recaptcha)\.(com|net)/recaptcha/api\.js#', $src )
					&& false !== strpos( $src, 'render=' . rawurlencode( self::site_key() ) );
		}
		return false;
	}

	/**
	 * Runs just before footer scripts print: if another plugin already loads
	 * the same provider script, drop ours so it never loads twice. The widget
	 * JS waits for the provider's API either way.
	 */
	public static function dedupe(): void {
		$scripts = wp_scripts();
		if ( ! wp_script_is( 'textlk-captcha', 'enqueued' ) ) {
			return;
		}
		foreach ( array_merge( $scripts->queue, $scripts->done ) as $handle ) {
			if ( 'textlk-captcha' === $handle || empty( $scripts->registered[ $handle ]->src ) ) {
				continue;
			}
			if ( self::can_reuse( (string) $scripts->registered[ $handle ]->src ) ) {
				wp_dequeue_script( 'textlk-captcha' );
				return;
			}
		}
	}

	/** Data the front-end widget needs. */
	public static function client_config(): array {
		return array(
			'provider' => self::provider(),
			'siteKey'  => self::site_key(),
			'action'   => self::ACTION,
		);
	}

	/**
	 * Verify a token with the provider.
	 *
	 * @param string $token Token from the browser.
	 */
	public static function verify( string $token ): Result {
		if ( ! self::enabled() ) {
			return Result::ok();
		}
		if ( '' === $token ) {
			return Result::fail( __( 'Please complete the CAPTCHA.', 'textlk' ), 'captcha_missing' );
		}

		$provider = self::provider();
		$response = wp_safe_remote_post(
			self::providers()[ $provider ]['verify'],
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => self::secret(),
					'response' => $token,
					'remoteip' => Rate_Limiter::client_ip(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			// Fail closed by default: no SMS without a verified CAPTCHA.
			return apply_filters( 'textlk_captcha_fail_open', false )
				? Result::ok()
				: Result::fail( __( 'CAPTCHA check is unavailable. Please try again shortly.', 'textlk' ), 'captcha_unavailable' );
		}

		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$ok   = is_array( $json ) && ! empty( $json['success'] );

		if ( $ok && 'recaptcha_v3' === $provider ) {
			$min = (float) Settings::get( 'captcha.min_score', 0.5 );
			$ok  = isset( $json['score'], $json['action'] )
				&& (float) $json['score'] >= $min
				&& self::ACTION === $json['action'];
		}

		return $ok
			? Result::ok()
			: Result::fail( __( 'CAPTCHA check failed. Please try again.', 'textlk' ), 'captcha_failed' );
	}
}
