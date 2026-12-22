<?php
/**
 * The "Send code / enter code" block used on registration and checkout forms,
 * plus the matching server-side check.
 *
 * Assets (~4 KB JS, <1 KB CSS, no jQuery) load only on pages that render it.
 *
 * @package TextLK
 */

namespace TextLK\Otp;

use TextLK\Captcha;
use TextLK\Otp_Service;
use TextLK\Settings;
use TextLK\Result;

defined( 'ABSPATH' ) || exit;

final class Widget {

	/** @var array<string, string> Proofs issued during this request, keyed by purpose. */
	private static $issued = array();

	/**
	 * @param string $purpose          register | checkout.
	 * @param string $phone_selector   CSS selector of the phone input.
	 * @param string $country_selector CSS selector of a country <select> (optional).
	 * @param string $mode             popup | inline | '' (= the store's setting for this purpose).
	 */
	public static function render( string $purpose, string $phone_selector, string $country_selector = '', string $mode = '' ): void {
		self::enqueue();
		if ( '' === $mode ) {
			$mode = self::mode( $purpose );
		}
		$popup = 'popup' === $mode;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Re-displaying our own hidden field after a failed submit; it is verified server-side.
		$proof = isset( $_POST['textlk_otp_proof'] ) ? sanitize_text_field( wp_unslash( $_POST['textlk_otp_proof'] ) ) : '';
		if ( isset( self::$issued[ $purpose ] ) ) {
			$proof = self::$issued[ $purpose ];
		}
		?>
		<div class="<?php echo esc_attr( self::css_class() . ( $popup ? ' textlk-otp--popup' : '' ) ); ?>"
			data-mode="<?php echo esc_attr( $popup ? 'popup' : 'inline' ); ?>"
			data-purpose="<?php echo esc_attr( $purpose ); ?>"
			data-phone="<?php echo esc_attr( $phone_selector ); ?>"
			data-country="<?php echo esc_attr( $country_selector ); ?>"
			data-length="<?php echo esc_attr( (string) min( 8, max( 4, (int) \TextLK\Settings::get( 'otp.length', 6 ) ) ) ); ?>">
			<input type="hidden" name="textlk_otp_proof" value="<?php echo esc_attr( $proof ); ?>" />
			<?php if ( $popup ) : ?>
				<dialog class="textlk-dialog" aria-labelledby="textlk_dlg_<?php echo esc_attr( $purpose ); ?>">
					<div class="textlk-dialog-inner">
						<button type="button" class="textlk-dialog-close" aria-label="<?php esc_attr_e( 'Close', 'textlk' ); ?>">&times;</button>
						<p class="textlk-dialog-title" id="textlk_dlg_<?php echo esc_attr( $purpose ); ?>"><?php esc_html_e( 'Verify your mobile number', 'textlk' ); ?></p>
						<p class="textlk-dialog-to">
							<?php esc_html_e( 'Code for', 'textlk' ); ?> <strong data-textlk-to></strong>
							<button type="button" class="textlk-link textlk-change"><?php esc_html_e( 'Change', 'textlk' ); ?></button>
						</p>
						<?php self::ui( $purpose, true ); ?>
					</div>
				</dialog>
			<?php else : ?>
				<?php self::ui( $purpose, false ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Send button, code field and status line, shared by both modes. */
	private static function ui( string $purpose, bool $popup ): void {
		if ( Captcha::enabled() && 'recaptcha_v3' !== Captcha::provider() ) :
			?>
			<div class="textlk-otp-captcha"></div>
		<?php endif; ?>
		<p class="textlk-otp-row textlk-otp-code" hidden>
			<label for="textlk_otp_code_<?php echo esc_attr( $purpose ); ?>"><?php esc_html_e( 'Verification code', 'textlk' ); ?></label>
			<input type="text" class="input-text input" id="textlk_otp_code_<?php echo esc_attr( $purpose ); ?>" name="textlk_otp_code"
				inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code" maxlength="8" />
		</p>
		<p class="textlk-otp-row">
			<button type="button" class="button wp-element-button textlk-otp-send"><?php $popup ? esc_html_e( 'Send code', 'textlk' ) : esc_html_e( 'Send verification code', 'textlk' ); ?></button>
		</p>
		<p class="textlk-otp-status" role="status" aria-live="polite"></p>
		<?php
	}

	/** Display mode for a purpose (popup or inline), from the store's settings. */
	public static function mode( string $purpose ): string {
		return 'inline' === Settings::get( 'display.' . $purpose ) ? 'inline' : 'popup';
	}

	/**
	 * Server-side check: accept a signed proof (from the inline verify step) or,
	 * as a no-JS fallback, the code itself.
	 *
	 * @param string $purpose Purpose.
	 * @param string $phone   Normalised phone.
	 */
	public static function validate( string $purpose, string $phone ): Result {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Called inside core/Woo form handlers that verify their own nonces.
		$proof = isset( $_POST['textlk_otp_proof'] ) ? sanitize_text_field( wp_unslash( $_POST['textlk_otp_proof'] ) ) : '';
		$code  = isset( $_POST['textlk_otp_code'] ) ? sanitize_text_field( wp_unslash( $_POST['textlk_otp_code'] ) ) : '';
		// phpcs:enable

		if ( '' !== $proof && Otp_Service::check_proof( $proof, $purpose, $phone ) ) {
			return Result::ok();
		}
		if ( '' === $code ) {
			return Result::fail( __( 'Please verify your mobile number with the code we send you.', 'textlk' ), 'missing' );
		}

		$result = Otp_Service::verify( $purpose, $phone, $code );
		if ( $result->ok ) {
			// Let a re-displayed form skip re-verification if another field fails.
			self::$issued[ $purpose ] = Otp_Service::issue_proof( $purpose, $phone );
		}
		return $result;
	}

	/**
	 * Phone input with the country flag and calling code in front, e.g. 🇱🇰 +94.
	 * Customers type the local number (77 123 4567); 077…, +94… and pasted
	 * numbers are accepted too and tidied when the field loses focus.
	 *
	 * @param array{name:string,id:string,class?:string,value?:string,required?:bool} $args Field.
	 */
	public static function phone_input( array $args ): void {
		$country = \TextLK\Phone::countries()['LK'];
		$value   = (string) ( $args['value'] ?? '' );
		wp_enqueue_style( 'textlk-otp', TEXTLK_URL . 'assets/css/otp.css', array(), TEXTLK_VERSION );
		?>
		<span class="textlk-tel" data-textlk-cc="<?php echo esc_attr( $country['code'] ); ?>">
			<span class="textlk-tel-cc" title="<?php echo esc_attr( $country['name'] ); ?>">
				<span class="textlk-flag" aria-hidden="true"><?php echo esc_html( $country['flag'] ); ?></span>
				<span class="textlk-tel-code">+<?php echo esc_html( $country['code'] ); ?></span>
				<span class="screen-reader-text"><?php echo esc_html( $country['name'] ); ?></span>
			</span>
			<input type="tel" inputmode="tel" class="<?php echo esc_attr( (string) ( $args['class'] ?? '' ) ); ?>" name="<?php echo esc_attr( $args['name'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>"
				value="<?php echo esc_attr( $value ); ?>" autocomplete="tel-national" placeholder="<?php echo esc_attr( $country['example'] ); ?>"<?php echo empty( $args['required'] ) ? '' : ' required'; ?> />
		</span>
		<?php
	}

	/** Root CSS class (adds the branded modifier when that style is chosen). */
	public static function css_class(): string {
		return 'branded' === Settings::get( 'widget.style' ) ? 'textlk-otp textlk-otp--branded' : 'textlk-otp';
	}

	/**
	 * Readable text colour (white or near-black) for a background colour, by WCAG contrast.
	 *
	 * @param string $hex #rrggbb.
	 */
	public static function text_on( string $hex ): string {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$lum = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$lum += $weight * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
		}
		// Contrast with white vs with #1d2327 (luminance ≈ 0.016): pick the larger.
		return ( 1.05 / ( $lum + 0.05 ) ) >= ( ( $lum + 0.05 ) / 0.066 ) ? '#ffffff' : '#1d2327';
	}

	/** Proof issued in this request for $purpose (after a code was verified), or ''. */
	public static function issued_proof( string $purpose ): string {
		return isset( self::$issued[ $purpose ] ) ? self::$issued[ $purpose ] : '';
	}

	public static function enqueue(): void {
		if ( wp_script_is( 'textlk-otp', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'textlk-otp', TEXTLK_URL . 'assets/css/otp.css', array(), TEXTLK_VERSION );
		if ( 'branded' === Settings::get( 'widget.style' ) ) {
			$accent = sanitize_hex_color( (string) Settings::get( 'widget.accent', '#0070d6' ) );
			wp_add_inline_style(
				'textlk-otp',
				sprintf(
					'.textlk-otp,.textlk-signin{--textlk-accent:%1$s;--textlk-on-accent:%2$s;--textlk-radius:%3$dpx}',
					$accent ? $accent : '#0070d6',
					self::text_on( $accent ? $accent : '#0070d6' ),
					min( 24, max( 0, (int) Settings::get( 'widget.radius', 6 ) ) )
				)
			);
		}
		if ( Captcha::enabled() ) {
			// Provider script, loaded only where a verification form is shown. Version null: the provider manages it.
			// phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Provider script; the provider versions it.
			wp_enqueue_script(
				'textlk-captcha',
				Captcha::script_url(),
				array(),
				null,
				array(
					'in_footer' => true,
					'strategy'  => 'async',
				)
			);
			// phpcs:enable
			add_action( 'wp_print_footer_scripts', array( Captcha::class, 'dedupe' ), 1 );
		}
		wp_enqueue_script(
			'textlk-otp',
			TEXTLK_URL . 'assets/js/otp.js',
			array(),
			TEXTLK_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'textlk-otp',
			'textlkOtp',
			array(
				'endpoint' => esc_url_raw( rest_url( Rest::NS . '/otp/' ) ),
				'nonce'    => wp_create_nonce( Rest::NONCE_ACTION ),
				'captcha'  => Captcha::enabled() ? Captcha::client_config() : null,
				'i18n'     => array(
					'sending'  => __( 'Sending…', 'textlk' ),
					'resend'   => __( 'Resend code', 'textlk' ),
					/* translators: %s: seconds placeholder, keep "%s" */
					'wait'     => __( 'Resend in %ss', 'textlk' ),
					'phone'    => __( 'Enter your mobile number first.', 'textlk' ),
					'verified' => __( 'Mobile number verified ✓', 'textlk' ),
					'sent'     => __( 'Code sent by SMS. It can take a few seconds.', 'textlk' ),
					'error'    => __( 'Something went wrong. Please try again.', 'textlk' ),
					'captcha'  => __( 'Please complete the CAPTCHA first.', 'textlk' ),
					'title'    => __( 'Verify your mobile number', 'textlk' ),
					/* translators: %s: phone number */
					'sendTo'   => __( 'Verify your mobile number: %s', 'textlk' ),
				),
			)
		);
	}
}
