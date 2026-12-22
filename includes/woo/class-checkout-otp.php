<?php
/**
 * Verify the billing mobile number at WooCommerce checkout (classic checkout).
 *
 * Applies to guests by default (filter `textlk_checkout_otp_required`).
 * The Checkout block is handled by Checkout_Block.
 *
 * @package TextLK
 */

namespace TextLK\Woo;

use TextLK\Otp\Widget;
use TextLK\Phone;

defined( 'ABSPATH' ) || exit;

final class Checkout_Otp {

	public static function init(): void {
		add_action( 'woocommerce_after_checkout_billing_form', array( __CLASS__, 'render' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate' ), 20, 2 );
		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'require_phone' ), 20 );
		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'require_phone_locale' ), 20 );
	}

	/**
	 * The billing phone is what gets verified, so it cannot be optional.
	 *
	 * @param array $fields Billing fields.
	 * @return array
	 */
	/**
	 * Woo's checkout JS re-applies "optional" from the country locale; keep it required there too.
	 *
	 * @param array $locale Locale settings keyed by country.
	 * @return array
	 */
	public static function require_phone_locale( $locale ) {
		if ( is_array( $locale ) && self::required() ) {
			foreach ( $locale as $country => $fields ) {
				if ( is_array( $fields ) ) {
					$locale[ $country ]['phone']['required'] = true;
				}
			}
		}
		return $locale;
	}

	public static function require_phone( $fields ) {
		if ( is_array( $fields ) && isset( $fields['billing_phone'] ) && self::required() ) {
			$fields['billing_phone']['required'] = true;
		}
		return $fields;
	}

	public static function required(): bool {
		return (bool) apply_filters( 'textlk_checkout_otp_required', ! is_user_logged_in() );
	}

	public static function render(): void {
		if ( self::required() ) {
			Widget::render( 'checkout', '#billing_phone', '#billing_country' );
		}
	}

	/**
	 * @param array     $data   Posted checkout data.
	 * @param \WP_Error $errors Errors.
	 */
	public static function validate( $data, $errors ): void {
		if ( ! self::required() || ! $errors instanceof \WP_Error ) {
			return;
		}
		$raw   = isset( $data['billing_phone'] ) ? (string) $data['billing_phone'] : '';
		$cc    = Phone::calling_code_for_country( isset( $data['billing_country'] ) ? (string) $data['billing_country'] : '' );
		$phone = Phone::normalize( $raw, $cc );

		if ( ! $phone ) {
			// Never let an empty or invalid number skip verification.
			$errors->add( 'textlk_phone', __( 'Please enter a valid mobile number to receive your verification code.', 'textlk' ) );
			return;
		}

		$result = Widget::validate( 'checkout', $phone );
		if ( ! $result->ok ) {
			$errors->add( 'textlk_otp', esc_html( $result->message ) );
		}
	}
}
