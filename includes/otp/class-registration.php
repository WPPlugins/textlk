<?php
/**
 * Mobile number + SMS verification on the WordPress and WooCommerce
 * registration forms.
 *
 * @package TextLK
 */

namespace TextLK\Otp;

use TextLK\Phone;
use TextLK\Phone_Index;
use TextLK\Settings;

defined( 'ABSPATH' ) || exit;

final class Registration {

	public const META_PHONE = Phone_Index::META; // Same key as plugin 1.x.

	/**
	 * True while this plugin creates an account for a number it has already
	 * verified: the registration-form OTP checks below must stand aside.
	 *
	 * @var bool
	 */
	public static $trusted = false;

	public static function init(): void {
		if ( Settings::get( 'otp.register_wp' ) ) {
			add_action( 'register_form', array( __CLASS__, 'wp_fields' ) );
			add_filter( 'registration_errors', array( __CLASS__, 'wp_validate' ), 10, 3 );
			add_action( 'user_register', array( __CLASS__, 'save_phone' ), 10, 1 );
		}

		if ( class_exists( 'WooCommerce' ) && Settings::get( 'otp.register_wc' ) ) {
			add_action( 'woocommerce_register_form', array( __CLASS__, 'wc_fields' ) );
			add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'wc_validate' ), 10, 3 );
			add_action( 'woocommerce_created_customer', array( __CLASS__, 'save_phone' ), 10, 1 );
		}
	}

	/* ---------------- WordPress (wp-login.php?action=register) ---------------- */

	public static function wp_fields(): void {
		self::phone_field( 'textlk_phone', 'input' );
		Widget::render( 'register', '#textlk_phone' );
	}

	/**
	 * @param \WP_Error $errors Errors.
	 * @return \WP_Error
	 */
	public static function wp_validate( $errors, $login = '', $email = '' ) {
		if ( self::$trusted ) {
			return $errors;
		}
		return self::validate( $errors );
	}

	/* ---------------- WooCommerce (My Account) ---------------- */

	public static function wc_fields(): void {
		self::phone_field( 'textlk_phone', 'woocommerce-Input woocommerce-Input--text input-text' );
		Widget::render( 'register', '#textlk_phone' );
	}

	/**
	 * @param \WP_Error $errors Errors.
	 * @return \WP_Error
	 */
	public static function wc_validate( $errors, $username = '', $email = '' ) {
		// Woo's checkout "create account" also runs this filter; checkout has its own OTP.
		if ( self::$trusted || is_checkout() ) {
			return $errors;
		}
		return self::validate( $errors );
	}

	/* ---------------- Shared ---------------- */

	/**
	 * @param \WP_Error $errors Errors.
	 * @return \WP_Error
	 */
	private static function validate( $errors ) {
		$phone = self::posted_phone();

		if ( ! $phone ) {
			$errors->add( 'textlk_phone', __( '<strong>Error:</strong> Please enter a valid mobile number.', 'textlk' ) );
			return $errors;
		}

		if ( null !== Phone_Index::owner( $phone ) ) {
			$errors->add( 'textlk_phone_used', __( '<strong>Error:</strong> This mobile number is already registered.', 'textlk' ) );
			return $errors;
		}

		$result = Widget::validate( 'register', $phone );
		if ( ! $result->ok ) {
			$errors->add( 'textlk_otp', '<strong>' . esc_html__( 'Error:', 'textlk' ) . '</strong> ' . esc_html( $result->message ) );
		}
		return $errors;
	}

	/** @param int $user_id New user. */
	public static function save_phone( $user_id ): void {
		if ( self::$trusted ) {
			return;
		}
		$phone = self::posted_phone();
		// Only store a number that passed verification in this request.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$proof = Widget::issued_proof( 'register' );
		if ( '' === $proof ) {
			$proof = isset( $_POST['textlk_otp_proof'] ) ? sanitize_text_field( wp_unslash( $_POST['textlk_otp_proof'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( ! $phone || ! \TextLK\Otp_Service::check_proof( $proof, 'register', $phone ) ) {
			return;
		}
		if ( 'ok' !== Phone_Index::set( (int) $user_id, $phone, true ) ) {
			return; // Another account took the number a moment ago; the database refused the duplicate.
		}
		if ( class_exists( 'WooCommerce' ) && ! get_user_meta( (int) $user_id, 'billing_phone', true ) ) {
			update_user_meta( (int) $user_id, 'billing_phone', $phone );
		}
	}

	private static function posted_phone(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core / Woo verify the registration form.
		$raw = isset( $_POST['textlk_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['textlk_phone'] ) ) : '';
		return '' === $raw ? null : Phone::normalize( $raw );
	}

	private static function phone_field( string $name, string $class ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$value = isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
		?>
		<p class="form-row form-row-wide textlk-phone-row">
			<label for="<?php echo esc_attr( $name ); ?>"><?php esc_html_e( 'Mobile number', 'textlk' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
			<?php
			Widget::phone_input(
				array(
					'name'     => $name,
					'id'       => $name,
					'class'    => $class,
					'value'    => $value,
					'required' => true,
				)
			);
			?>
		</p>
		<?php
	}
}
