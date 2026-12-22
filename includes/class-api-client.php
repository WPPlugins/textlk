<?php
/**
 * Thin HTTP client for the Text.lk REST API (v3).
 *
 * TLS verification is always on, timeouts are short, and the token is sent
 * only as a Bearer header — never in the URL or the body.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Api_Client {

	private const DEFAULT_BASE = 'https://app.text.lk/api/v3';

	/** @var string */
	private $token;

	public function __construct( ?string $token = null ) {
		$this->token = null === $token ? Settings::api_key() : $token;
	}

	public static function base_url(): string {
		$base = defined( 'TEXTLK_API_BASE' ) ? (string) TEXTLK_API_BASE : self::DEFAULT_BASE;
		// Only HTTPS endpoints are ever accepted.
		return 0 === strpos( $base, 'https://' ) ? untrailingslashit( $base ) : self::DEFAULT_BASE;
	}

	/**
	 * POST /sms/send. Recipients: one number or a comma-separated list.
	 *
	 * @param string $recipients Normalised numbers, comma separated.
	 * @param string $message    Message body.
	 * @param string $sender_id  Approved sender ID.
	 * @param string $type       plain | unicode | whatsapp | otp … (API decides unicode itself).
	 */
	public function send_message( string $recipients, string $message, string $sender_id, string $type = 'plain' ): Result {
		return $this->request(
			'POST',
			'/sms/send',
			array(
				'recipient' => $recipients,
				'sender_id' => $sender_id,
				'type'      => $type,
				'message'   => $message,
			)
		);
	}

	/** GET /balance */
	public function balance(): Result {
		return $this->request( 'GET', '/balance' );
	}

	/** GET /me — used to validate a token. */
	public function me(): Result {
		return $this->request( 'GET', '/me' );
	}

	/**
	 * Low-level request. Public so future channels (e.g. WhatsApp templates)
	 * can reuse the authenticated client.
	 */
	public function request( string $method, string $path, array $body = array(), int $timeout = 15 ): Result {
		if ( '' === $this->token ) {
			return Result::fail( __( 'Text.lk API token is not set.', 'textlk' ), 'no_token' );
		}

		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'sslverify'   => true,
			'user-agent'  => 'TextLK-WP/' . TEXTLK_VERSION . '; ' . home_url( '/' ),
			'headers'     => array(
				'Authorization' => 'Bearer ' . $this->token,
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
			),
		);
		if ( 'GET' !== $method ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_safe_remote_request( self::base_url() . $path, $args );

		if ( is_wp_error( $response ) ) {
			return Result::fail( $response->get_error_message(), 'http_error' );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $json ) ) {
			/* translators: %d: HTTP status code */
			return Result::fail( sprintf( __( 'Unexpected response from Text.lk (HTTP %d).', 'textlk' ), $code ), 'bad_response' );
		}

		$message = isset( $json['message'] ) && is_string( $json['message'] ) ? $json['message'] : '';
		$data    = isset( $json['data'] ) ? $json['data'] : null;

		if ( isset( $json['status'] ) && 'success' === $json['status'] && $code < 400 ) {
			return Result::ok( $message, is_array( $data ) ? $data : array( 'value' => $data ) );
		}

		return Result::fail( '' !== $message ? $message : __( 'Text.lk rejected the request.', 'textlk' ), 'api_error', $code );
	}
}
