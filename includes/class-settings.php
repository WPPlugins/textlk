<?php
/**
 * Settings storage.
 *
 * Three options, split by how often they are read:
 *  - textlk_settings   (autoload) small flags needed on most requests.
 *  - textlk_templates  (no autoload) message bodies, read only when sending.
 *  - textlk_api_key    (no autoload) encrypted API token, read only when sending.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION    = 'textlk_settings';
	public const TEMPLATES = 'textlk_templates';
	public const API_KEY   = 'textlk_api_key';

	/** @var array|null */
	private static $settings = null;

	/** @var array|null */
	private static $templates = null;

	public static function defaults(): array {
		return array(
			'sender_id' => '',
			'channel'   => 'sms',
			'otp'       => array(
				'login'         => false,
				'login_roles'   => array(), // Empty = every role.
				'register_wp'   => false,
				'register_wc'   => false,
				'checkout'      => false,
				'length'        => 6,
				'expiry'        => 5,   // Minutes.
				'countries'     => array( '94' ),
				'hourly_cap'    => 200, // Site-wide OTP sends per hour.
			),
			'display'   => array( // popup | inline (for login: inline = the separate code page).
				'login'    => 'popup',
				'register' => 'popup',
				'checkout' => 'inline', // Buyers expect the checkout to stay on the page; the block checkout is always inline.
			),
			'widget'    => array(
				'style'  => 'theme',   // theme = use the theme's buttons and fields | branded = our own look.
				'accent' => '#0070d6', // Button colour when branded.
				'radius' => 6,         // Corner radius (px) when branded.
			),
			'woo'       => array(
				'admin_new_order' => false,
				'admin_phones'    => '',
				'admin_sender'    => '', // Optional sender ID for shop-team alerts; '' = main sender ID.
				'statuses'        => array(), // slug => bool.
			),
			'captcha'   => array(
				'provider'  => '', // turnstile | recaptcha_v2 | recaptcha_v3 | hcaptcha.
				'site_key'  => '',
				'min_score' => 0.5, // reCAPTCHA v3 only.
			),
			'log_days'  => 7, // SMS + verification log retention (days).
		);
	}

	public static function default_templates(): array {
		return array(
			'otp'               => __( '[otp] is your [site_name] verification code. It expires in [minutes] minutes. Do not share it.', 'textlk' ),
			'admin_new_order'   => __( 'New order #[order_number] on [store_name] from [billing_first_name] - [order_currency] [order_amount].', 'textlk' ),
			'status_pending'    => __( 'Hi [billing_first_name], we received order #[order_number] at [store_name]. It is awaiting payment.', 'textlk' ),
			'status_processing' => __( 'Hi [billing_first_name], your order #[order_number] at [store_name] is being processed. Total: [order_currency] [order_amount].', 'textlk' ),
			'status_on-hold'    => __( 'Hi [billing_first_name], your order #[order_number] at [store_name] is on hold. We will update you soon.', 'textlk' ),
			'status_completed'  => __( 'Hi [billing_first_name], your order #[order_number] at [store_name] is complete. Thank you!', 'textlk' ),
			'status_cancelled'  => __( 'Hi [billing_first_name], your order #[order_number] at [store_name] was cancelled.', 'textlk' ),
			'status_refunded'   => __( 'Hi [billing_first_name], your order #[order_number] at [store_name] was refunded.', 'textlk' ),
			'status_failed'     => __( 'Hi [billing_first_name], payment for order #[order_number] at [store_name] failed. Please try again.', 'textlk' ),
		);
	}

	public static function all(): array {
		if ( null === self::$settings ) {
			$saved          = get_option( self::OPTION, array() );
			self::$settings = self::merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$settings;
	}

	/**
	 * Read a value by dot path, e.g. get( 'otp.login' ).
	 *
	 * @param string $path    Dot path.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( string $path, $default = null ) {
		$value = self::all();
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return $default;
			}
			$value = $value[ $key ];
		}
		return $value;
	}

	public static function update( array $settings ): void {
		update_option( self::OPTION, $settings, true );
		self::$settings = null;
	}

	public static function template( string $key ): string {
		if ( null === self::$templates ) {
			$saved           = get_option( self::TEMPLATES, array() );
			self::$templates = array_merge( self::default_templates(), is_array( $saved ) ? $saved : array() );
		}
		return isset( self::$templates[ $key ] ) ? (string) self::$templates[ $key ] : '';
	}

	public static function update_templates( array $templates ): void {
		update_option( self::TEMPLATES, $templates, false );
		self::$templates = null;
	}

	/* ------------------------------------------------------------------ */
	/* API key: prefer a wp-config constant; otherwise encrypted at rest.  */
	/* ------------------------------------------------------------------ */

	public static function api_key_from_constant(): bool {
		return defined( 'TEXTLK_API_KEY' ) && '' !== (string) TEXTLK_API_KEY;
	}

	public static function api_key(): string {
		if ( self::api_key_from_constant() ) {
			return (string) TEXTLK_API_KEY;
		}
		$stored = get_option( self::API_KEY, '' );
		return is_string( $stored ) && '' !== $stored ? Crypto::decrypt( $stored ) : '';
	}

	public static function set_api_key( string $key ): void {
		if ( '' === $key ) {
			delete_option( self::API_KEY );
			return;
		}
		update_option( self::API_KEY, Crypto::encrypt( $key ), false );
	}

	public static function has_api_key(): bool {
		return '' !== self::api_key();
	}

	/** Recursive merge that keeps list values (e.g. countries) from $saved intact. */
	private static function merge( array $defaults, array $saved ): array {
		foreach ( $saved as $key => $value ) {
			if ( isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && is_array( $value ) && self::is_assoc( $defaults[ $key ] ) ) {
				$defaults[ $key ] = self::merge( $defaults[ $key ], $value );
			} else {
				$defaults[ $key ] = $value;
			}
		}
		return $defaults;
	}

	private static function is_assoc( array $arr ): bool {
		return array() === $arr ? true : array_keys( $arr ) !== range( 0, count( $arr ) - 1 );
	}
}
