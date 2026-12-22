<?php
/**
 * Verify the mobile number on the WooCommerce Checkout block.
 *
 * The block places orders through the Store API, so:
 *  - the browser sends the verification proof as Store API extension data
 *    (namespace "textlk"), and
 *  - the order is refused server-side unless that proof matches the order's
 *    phone number. Nothing on the browser side can skip this check.
 *
 * @package TextLK
 */

namespace TextLK\Woo;

use TextLK\Otp\Widget;
use TextLK\Otp_Service;
use TextLK\Phone;

defined( 'ABSPATH' ) || exit;

final class Checkout_Block {

	public const NS = 'textlk';

	public static function init(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_data();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_data' ) );
		}
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate' ), 10, 2 );
		add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'render' ), 10, 1 );
	}

	/** Accept { extensions: { textlk: { proof } } } on the Store API checkout route. */
	public static function register_data(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'checkout',
				'namespace'       => self::NS,
				'schema_type'     => ARRAY_A,
				'schema_callback' => static function () {
					return array(
						'proof' => array(
							'description' => __( 'Mobile number verification proof.', 'textlk' ),
							'type'        => array( 'string', 'null' ),
							'context'     => array(),
							'arg_options' => array(
								'sanitize_callback' => static function ( $value ) {
									return is_string( $value ) ? substr( sanitize_text_field( $value ), 0, 512 ) : '';
								},
							),
						),
					);
				},
			)
		);
	}

	/**
	 * Add the widget template and script after the Checkout block. Runs only
	 * when the block is actually rendered.
	 *
	 * @param string $content Block HTML.
	 */
	public static function render( $content ): string {
		if ( ! Checkout_Otp::required() || is_admin() ) {
			return (string) $content;
		}

		ob_start();
		Widget::render( 'checkout', '', '', 'inline' ); // Phone comes from the checkout data store (see checkout-block.js).
		$widget = (string) ob_get_clean();

		wp_enqueue_script(
			'textlk-checkout-block',
			TEXTLK_URL . 'assets/js/checkout-block.js',
			array( 'textlk-otp', 'wp-data' ),
			TEXTLK_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		return (string) $content . '<template id="textlk-otp-block">' . $widget . '</template>';
	}

	/**
	 * Refuse the order unless the phone was verified.
	 *
	 * @param \WC_Order        $order   Order being placed.
	 * @param \WP_REST_Request $request Store API request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When verification is missing.
	 */
	public static function validate( $order, $request ): void {
		if ( ! Checkout_Otp::required() || ! $order instanceof \WC_Order ) {
			return;
		}

		// Billing phone, or the shipping phone when billing uses the same address.
		$raw     = $order->get_billing_phone() ? $order->get_billing_phone() : $order->get_shipping_phone();
		$country = $order->get_billing_phone() ? $order->get_billing_country() : $order->get_shipping_country();
		$phone   = Phone::normalize( (string) $raw, Phone::calling_code_for_country( (string) $country ) );

		if ( ! $phone ) {
			self::fail( 'textlk_phone', __( 'Please enter a valid mobile number to receive your verification code.', 'textlk' ) );
		}

		$ext   = $request instanceof \WP_REST_Request ? $request->get_param( 'extensions' ) : array();
		$proof = is_array( $ext ) && isset( $ext[ self::NS ]['proof'] ) && is_string( $ext[ self::NS ]['proof'] ) ? $ext[ self::NS ]['proof'] : '';

		if ( '' === $proof || ! Otp_Service::check_proof( $proof, 'checkout', $phone ) ) {
			self::fail( 'textlk_otp', __( 'Please verify your mobile number with the code we send you.', 'textlk' ) );
		}
	}

	/**
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @throws \Exception Always.
	 */
	private static function fail( string $code, string $message ): void {
		if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( esc_html( $code ), esc_html( $message ), 400 );
		}
		throw new \Exception( esc_html( $message ) );
	}
}
