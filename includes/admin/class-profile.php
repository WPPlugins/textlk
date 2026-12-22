<?php
/**
 * "Mobile number" on the wp-admin user profile screens, backed by the
 * Phone_Index (so a number can belong to one account only).
 *
 * @package TextLK
 */

namespace TextLK\Admin;

use TextLK\Phone;
use TextLK\Phone_Index;

defined( 'ABSPATH' ) || exit;

final class Profile {

	private const FIELD = 'textlk_mobile';

	public static function init(): void {
		add_action( 'show_user_profile', array( __CLASS__, 'field' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'field' ) );
		add_action( 'user_profile_update_errors', array( __CLASS__, 'validate' ), 10, 3 );
		add_action( 'personal_options_update', array( __CLASS__, 'save' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** @param string $hook Admin screen. */
	public static function assets( $hook ): void {
		if ( 'profile.php' === $hook || 'user-edit.php' === $hook ) {
			wp_enqueue_style( 'textlk-admin', TEXTLK_URL . 'assets/css/admin.css', array(), TEXTLK_VERSION );
			wp_enqueue_style( 'textlk-otp', TEXTLK_URL . 'assets/css/otp.css', array(), TEXTLK_VERSION ); // The +94 input.
		}
	}

	/** @param \WP_User $user User being edited. */
	public static function field( $user ): void {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$row   = Phone_Index::of_user( (int) $user->ID );
		$value = $row ? $row['phone'] : (string) get_user_meta( $user->ID, Phone_Index::META, true );
		?>
		<h2><?php esc_html_e( 'Text.lk', 'textlk' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="<?php echo esc_attr( self::FIELD ); ?>"><?php esc_html_e( 'Mobile number', 'textlk' ); ?></label></th>
				<td>
					<?php wp_nonce_field( 'textlk_profile_' . $user->ID, 'textlk_profile_nonce' ); ?>
					<div class="textlk-profile-phone">
						<?php
						// Same 🇱🇰 +94 input customers see; a Sri Lankan number is shown in local form.
						$textlk_local = ( 11 === strlen( $value ) && 0 === strpos( $value, '94' ) ) ? substr( $value, 2, 2 ) . ' ' . substr( $value, 4, 3 ) . ' ' . substr( $value, 7 ) : $value;
						\TextLK\Otp\Widget::phone_input(
							array(
								'name'  => self::FIELD,
								'id'    => self::FIELD,
								'class' => 'regular-text',
								'value' => $textlk_local,
							)
						);
						?>
					</div>
					<?php if ( $row && $row['verified'] ) : ?>
						<span class="textlk-pill is-on"><?php esc_html_e( 'Verified by SMS', 'textlk' ); ?></span>
					<?php elseif ( '' !== $value ) : ?>
						<span class="textlk-pill is-off"><?php esc_html_e( 'Not verified', 'textlk' ); ?></span>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'Used for SMS verification and sign-in. Each number can belong to one account only. A number changed here counts as not verified until the customer confirms it by SMS.', 'textlk' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * @param \WP_Error $errors Errors.
	 * @param bool      $update Existing user.
	 * @param \stdClass $user   User data.
	 */
	public static function validate( $errors, $update, $user ): void {
		if ( ! $update || empty( $user->ID ) || ! self::verified_request( (int) $user->ID ) ) {
			return;
		}
		$raw = self::posted();
		if ( '' === $raw ) {
			return;
		}
		$phone = Phone::normalize( $raw );
		if ( ! $phone ) {
			$errors->add( 'textlk_mobile', __( '<strong>Error:</strong> Please enter a valid mobile number.', 'textlk' ), array( 'form-field' => self::FIELD ) );
			return;
		}
		$owner = Phone_Index::owner( $phone );
		if ( null !== $owner && (int) $user->ID !== $owner ) {
			$errors->add( 'textlk_mobile', __( '<strong>Error:</strong> This mobile number already belongs to another account.', 'textlk' ), array( 'form-field' => self::FIELD ) );
		}
	}

	/** @param int $user_id User being saved (only runs when validation passed). */
	public static function save( $user_id ): void {
		$user_id = (int) $user_id;
		if ( ! current_user_can( 'edit_user', $user_id ) || ! self::verified_request( $user_id ) ) {
			return;
		}
		$raw = self::posted();
		if ( '' === $raw ) {
			Phone_Index::remove( $user_id );
			delete_user_meta( $user_id, Phone_Index::META );
			return;
		}
		$phone = Phone::normalize( $raw );
		if ( $phone ) {
			Phone_Index::set( $user_id, $phone, false ); // Same number again keeps its verified status.
		}
	}

	private static function verified_request( int $user_id ): bool {
		$nonce = isset( $_POST['textlk_profile_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['textlk_profile_nonce'] ) ) : '';
		return isset( $_POST[ self::FIELD ] ) && wp_verify_nonce( $nonce, 'textlk_profile_' . $user_id );
	}

	private static function posted(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in verified_request().
		return isset( $_POST[ self::FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) : '';
	}
}
