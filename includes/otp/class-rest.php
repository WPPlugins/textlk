<?php
/**
 * REST endpoints used by the OTP widget (lighter than admin-ajax.php).
 *
 * POST /wp-json/textlk/v1/otp/send    { purpose, phone, country, _tlk }
 * POST /wp-json/textlk/v1/otp/verify  { purpose, phone, country, code, _tlk } → { proof }
 *
 * @package TextLK
 */

namespace TextLK\Otp;

use TextLK\Captcha;
use TextLK\Logger;
use TextLK\Otp_Service;
use TextLK\Phone;
use TextLK\Settings;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public const NS           = 'textlk/v1';
	public const NONCE_ACTION = 'textlk_otp';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		if ( Settings::get( 'otp.login' ) ) {
			Login::routes(); // Popup login: start / verify / resend.
		}

		$args = array(
			'purpose' => array(
				'type'     => 'string',
				'required' => true,
				'enum'     => array( 'register', 'checkout' ),
			),
			'phone'   => array(
				'type'      => 'string',
				'required'  => true,
				'maxLength' => 32,
			),
			'country' => array(
				'type'      => 'string',
				'required'  => false,
				'maxLength' => 2,
			),
			'_tlk'    => array(
				'type'     => 'string',
				'required' => true,
			),
		);

		$send_args            = $args;
		$send_args['captcha'] = array(
			'type'      => 'string',
			'required'  => false,
			'maxLength' => 4096,
		);

		register_rest_route(
			self::NS,
			'/otp/send',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'send' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => $send_args,
			)
		);

		$args['code'] = array(
			'type'      => 'string',
			'required'  => true,
			'maxLength' => 8,
		);

		register_rest_route(
			self::NS,
			'/otp/verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'verify' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => $args,
			)
		);

		// Fresh token for pages served from a page cache (their embedded nonce may have expired).
		register_rest_route(
			self::NS,
			'/otp/nonce',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'nonce' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Never cached. The token only proves the request came via a page with the
	 * widget; anonymous visitors all get the same kind of token from the page
	 * anyway. Abuse is limited by rate limits and CAPTCHA, not by this token.
	 */
	public static function nonce(): \WP_REST_Response {
		$response = new \WP_REST_Response( array( 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ) );
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			if ( $value ) {
				$response->header( $name, $value );
			}
		}
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		return $response;
	}

	/**
	 * Public endpoint guarded by a nonce + the purpose being enabled.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function permission( $request ) {
		if ( ! wp_verify_nonce( (string) $request->get_param( '_tlk' ), self::NONCE_ACTION ) ) {
			return new \WP_Error( 'textlk_nonce', __( 'Your session has expired. Please refresh the page.', 'textlk' ), array( 'status' => 403 ) );
		}
		if ( ! self::purpose_enabled( (string) $request->get_param( 'purpose' ) ) ) {
			return new \WP_Error( 'textlk_disabled', __( 'Verification is not enabled.', 'textlk' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/** @param \WP_REST_Request $request Request. */
	public static function send( $request ) {
		$phone = self::phone( $request );
		if ( ! $phone ) {
			return self::error( __( 'Please enter a valid mobile number.', 'textlk' ), 400 );
		}

		$captcha = Captcha::verify( (string) $request->get_param( 'captcha' ) );
		if ( ! $captcha->ok ) {
			Logger::event( 'verification', $phone, 'blocked', $captcha->code, array( 'purpose' => (string) $request->get_param( 'purpose' ) ) );
			return self::error( $captcha->message, 400 );
		}

		$result = Otp_Service::send( (string) $request->get_param( 'purpose' ), $phone );
		if ( ! $result->ok ) {
			return self::error( $result->message, 'rate_limited' === $result->code || 'cooldown' === $result->code ? 429 : 400 );
		}

		return rest_ensure_response(
			array(
				'ok'           => true,
				'message'      => sprintf(
					/* translators: %s: masked phone number */
					__( 'We sent a code to %s.', 'textlk' ),
					Phone::mask( $phone )
				),
				'resend_after' => Otp_Service::RESEND_SECONDS,
			)
		);
	}

	/** @param \WP_REST_Request $request Request. */
	public static function verify( $request ) {
		$phone   = self::phone( $request );
		$purpose = (string) $request->get_param( 'purpose' );
		if ( ! $phone ) {
			return self::error( __( 'Please enter a valid mobile number.', 'textlk' ), 400 );
		}

		$result = Otp_Service::verify( $purpose, $phone, (string) $request->get_param( 'code' ) );
		if ( ! $result->ok ) {
			return self::error( $result->message, 400 );
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => $result->message,
				'proof'   => Otp_Service::issue_proof( $purpose, $phone ),
			)
		);
	}

	public static function purpose_enabled( string $purpose ): bool {
		$woo = class_exists( 'WooCommerce' );
		switch ( $purpose ) {
			case 'register':
				return (bool) Settings::get( 'otp.register_wp' ) || ( $woo && Settings::get( 'otp.register_wc' ) );
			case 'checkout':
				return $woo && (bool) Settings::get( 'otp.checkout' );
		}
		return false;
	}

	/** @param \WP_REST_Request $request Request. */
	private static function phone( $request ): ?string {
		$country = strtoupper( (string) $request->get_param( 'country' ) );
		return Phone::normalize( (string) $request->get_param( 'phone' ), Phone::calling_code_for_country( $country ) );
	}

	private static function error( string $message, int $status ): \WP_REST_Response {
		$response = new \WP_REST_Response(
			array(
				'ok'      => false,
				'message' => $message,
			),
			$status
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
