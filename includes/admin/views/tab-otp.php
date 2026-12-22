<?php
/**
 * OTP & Login tab.
 *
 * @package TextLK
 */

use TextLK\Settings;

defined( 'ABSPATH' ) || exit;

// Included from Admin::page(), so these variables are method-local, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited

$otp   = (array) Settings::get( 'otp' );
$woo   = class_exists( 'WooCommerce' );
$roles = wp_roles()->get_names();

?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="textlk_save" />
	<input type="hidden" name="tab" value="otp" />
	<?php wp_nonce_field( 'textlk_save_otp' ); ?>

	<div class="textlk-card">
		<h2><?php esc_html_e( 'Where to verify', 'textlk' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Login (2-step)', 'textlk' ); ?></th>
				<td>
					<label><input type="checkbox" name="login" value="1" <?php checked( ! empty( $otp['login'] ) ); ?> /> <?php esc_html_e( 'Ask for an SMS code after the password (wp-login and WooCommerce My Account)', 'textlk' ); ?></label>
					<fieldset class="textlk-roles">
						<legend class="description"><?php esc_html_e( 'Only for these roles (none ticked = everyone with a mobile number on file):', 'textlk' ); ?></legend>
						<?php foreach ( $roles as $role => $name ) : ?>
							<label><input type="checkbox" name="login_roles[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, (array) $otp['login_roles'], true ) ); ?> /> <?php echo esc_html( translate_user_role( $name ) ); ?></label>
						<?php endforeach; ?>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Registration', 'textlk' ); ?></th>
				<td>
					<label><input type="checkbox" name="register_wp" value="1" <?php checked( ! empty( $otp['register_wp'] ) ); ?> /> <?php esc_html_e( 'WordPress registration form', 'textlk' ); ?></label>
					<?php if ( ! get_option( 'users_can_register' ) ) : ?>
						<span class="description">— <?php esc_html_e( '“Anyone can register” is off in Settings → General.', 'textlk' ); ?></span>
					<?php endif; ?>
					<br />
					<label><input type="checkbox" name="register_wc" value="1" <?php checked( ! empty( $otp['register_wc'] ) ); ?> <?php disabled( ! $woo ); ?> /> <?php esc_html_e( 'WooCommerce My Account registration', 'textlk' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Checkout', 'textlk' ); ?></th>
				<td>
					<label><input type="checkbox" name="checkout" value="1" <?php checked( ! empty( $otp['checkout'] ) ); ?> <?php disabled( ! $woo ); ?> /> <?php esc_html_e( 'Verify the billing mobile number for guest checkout', 'textlk' ); ?></label>
					<p class="description"><?php esc_html_e( 'Works with both the Checkout block and the classic checkout.', 'textlk' ); ?></p>
				</td>
			</tr>
		</table>
	</div>

	<div class="textlk-card">
		<h2><?php esc_html_e( 'Code & security', 'textlk' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="textlk_len"><?php esc_html_e( 'Code length', 'textlk' ); ?></label></th>
				<td><input type="number" id="textlk_len" name="length" min="4" max="8" class="small-text" value="<?php echo esc_attr( (string) $otp['length'] ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="textlk_exp"><?php esc_html_e( 'Code expires after', 'textlk' ); ?></label></th>
				<td><input type="number" id="textlk_exp" name="expiry" min="1" max="30" class="small-text" value="<?php echo esc_attr( (string) $otp['expiry'] ); ?>" /> <?php esc_html_e( 'minutes', 'textlk' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="textlk_cc"><?php esc_html_e( 'Allowed country codes', 'textlk' ); ?></label></th>
				<td>
					<input type="text" id="textlk_cc" name="countries" class="regular-text" value="<?php echo esc_attr( implode( ', ', (array) $otp['countries'] ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Codes are only sent to these calling codes (94 = Sri Lanka). Blocks SMS-pumping fraud to premium international numbers. Leave empty to allow all — not recommended.', 'textlk' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="textlk_cap"><?php esc_html_e( 'Site-wide limit', 'textlk' ); ?></label></th>
				<td>
					<input type="number" id="textlk_cap" name="hourly_cap" min="1" class="small-text" value="<?php echo esc_attr( (string) $otp['hourly_cap'] ); ?>" /> <?php esc_html_e( 'codes per hour', 'textlk' ); ?>
					<p class="description"><?php esc_html_e( 'Also enforced: 1 code per number per minute, 5 per number and 10 per IP address per hour, 5 wrong attempts per code.', 'textlk' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="textlk_tpl_otp"><?php esc_html_e( 'Message', 'textlk' ); ?></label></th>
				<td>
					<textarea id="textlk_tpl_otp" name="tpl_otp" rows="2" class="large-text textlk-sms"><?php echo esc_textarea( Settings::template( 'otp' ) ); ?></textarea>
					<div class="textlk-chipbar" data-textlk-chipbar>
						<span class="textlk-chipbar-label"><?php esc_html_e( 'Insert:', 'textlk' ); ?></span>
						<?php foreach ( array( 'otp', 'site_name', 'minutes' ) as $textlk_ph ) : ?>
							<button type="button" class="textlk-chip" data-insert="[<?php echo esc_attr( $textlk_ph ); ?>]">[<?php echo esc_html( $textlk_ph ); ?>]</button>
						<?php endforeach; ?>
					</div>
					<p class="description"><?php esc_html_e( 'Must contain [otp], the code itself. [minutes] is how long the code works.', 'textlk' ); ?></p>
				</td>
			</tr>
		</table>
	</div>

	<div class="textlk-card">
		<h2><?php esc_html_e( 'How customers enter the code', 'textlk' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Popup: the customer fills in the form and clicks the usual button; a small window sends the code and asks for it, then the form continues by itself. Inline: the code box stays on the page.', 'textlk' ); ?></p>
		<?php
		$textlk_display = (array) Settings::get( 'display' );
		$textlk_places  = array(
			'login'    => array( __( 'Login', 'textlk' ), __( 'Separate page', 'textlk' ), '' ),
			'register' => array( __( 'Registration', 'textlk' ), __( 'Inline', 'textlk' ), '' ),
			'checkout' => array( __( 'Checkout', 'textlk' ), __( 'Inline', 'textlk' ), __( 'The Checkout block always shows the code box inline.', 'textlk' ) ),
		);
		?>
		<table class="form-table" role="presentation">
			<?php foreach ( $textlk_places as $textlk_key => $textlk_place ) : ?>
				<tr>
					<th scope="row"><label for="textlk_display_<?php echo esc_attr( $textlk_key ); ?>"><?php echo esc_html( $textlk_place[0] ); ?></label></th>
					<td>
						<select id="textlk_display_<?php echo esc_attr( $textlk_key ); ?>" name="display_<?php echo esc_attr( $textlk_key ); ?>">
							<option value="popup" <?php selected( 'inline' !== ( $textlk_display[ $textlk_key ] ?? '' ) ); ?>><?php esc_html_e( 'Popup (recommended)', 'textlk' ); ?></option>
							<option value="inline" <?php selected( 'inline', $textlk_display[ $textlk_key ] ?? '' ); ?>><?php echo esc_html( $textlk_place[1] ); ?></option>
						</select>
						<?php if ( '' !== $textlk_place[2] ) : ?>
							<p class="description"><?php echo esc_html( $textlk_place[2] ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
	</div>

	<div class="textlk-card">
		<h2><?php esc_html_e( 'Appearance', 'textlk' ); ?></h2>
		<p class="description"><?php esc_html_e( 'How the verification boxes and popups look to customers.', 'textlk' ); ?></p>
		<?php $textlk_w = (array) Settings::get( 'widget' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Style', 'textlk' ); ?></th>
				<td>
					<fieldset data-textlk-style>
						<legend class="screen-reader-text"><?php esc_html_e( 'Style', 'textlk' ); ?></legend>
						<label><input type="radio" name="widget_style" value="theme" <?php checked( 'branded' !== $textlk_w['style'] ); ?> /> <?php esc_html_e( 'Match my theme (uses your theme\'s buttons)', 'textlk' ); ?></label><br />
						<label><input type="radio" name="widget_style" value="branded" <?php checked( 'branded', $textlk_w['style'] ); ?> /> <?php esc_html_e( 'Custom colour', 'textlk' ); ?></label>
					</fieldset>
				</td>
			</tr>
			<tr data-textlk-branded>
				<th scope="row"><label for="textlk_w_accent"><?php esc_html_e( 'Button colour', 'textlk' ); ?></label></th>
				<td><input type="color" id="textlk_w_accent" name="widget_accent" value="<?php echo esc_attr( (string) $textlk_w['accent'] ); ?>" /></td>
			</tr>
			<tr data-textlk-branded>
				<th scope="row"><label for="textlk_w_radius"><?php esc_html_e( 'Corner rounding', 'textlk' ); ?></label></th>
				<td><input type="range" id="textlk_w_radius" name="widget_radius" min="0" max="24" value="<?php echo esc_attr( (string) $textlk_w['radius'] ); ?>" /> <output for="textlk_w_radius" data-textlk-radius-out><?php echo esc_html( (string) $textlk_w['radius'] ); ?></output> px</td>
			</tr>
			<tr data-textlk-branded>
				<th scope="row"><?php esc_html_e( 'Preview', 'textlk' ); ?></th>
				<td>
					<div class="textlk-widget-preview">
						<button type="button" class="textlk-preview-btn" data-textlk-preview tabindex="-1"><?php esc_html_e( 'Send verification code', 'textlk' ); ?></button>
					</div>
				</td>
			</tr>
		</table>
	</div>
	<div class="textlk-card">
		<h2><?php esc_html_e( 'CAPTCHA', 'textlk' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Ask visitors to pass a CAPTCHA before a verification code is sent (registration and checkout). Stops bots from spending your SMS credits.', 'textlk' ); ?></p>
		<?php $textlk_other = \TextLK\Captcha::detected_plugins(); ?>
		<?php if ( $textlk_other ) : ?>
			<div class="textlk-note">
				<p>
					<?php
					/* translators: %s: plugin names */
					echo esc_html( sprintf( __( 'Detected: %s.', 'textlk' ), implode( ', ', $textlk_other ) ) );
					?>
					<?php esc_html_e( 'That plugin protects form submission. The CAPTCHA here protects sending verification codes, which bots can request without submitting the form, so keep it on.', 'textlk' ); ?>
				</p>
				<p><?php esc_html_e( 'Tip: choose the same provider and keys as that plugin so the CAPTCHA script loads only once, or use reCAPTCHA v3 (invisible) so shoppers never see two challenges.', 'textlk' ); ?></p>
			</div>
		<?php endif; ?>
		<?php $textlk_cap = (array) Settings::get( 'captcha' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="textlk_cap_provider"><?php esc_html_e( 'Provider', 'textlk' ); ?></label></th>
				<td>
					<select id="textlk_cap_provider" name="captcha_provider">
						<option value=""><?php esc_html_e( 'Off', 'textlk' ); ?></option>
						<?php foreach ( \TextLK\Captcha::providers() as $textlk_id => $textlk_p ) : ?>
							<option value="<?php echo esc_attr( $textlk_id ); ?>" <?php selected( $textlk_cap['provider'], $textlk_id ); ?>><?php echo esc_html( $textlk_p['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( '' !== \TextLK\Captcha::provider() && ! \TextLK\Captcha::enabled() ) : ?>
						<p class="textlk-warn"><?php esc_html_e( 'Not active yet: add both the site key and the secret key.', 'textlk' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr data-show-when="captcha_provider">
				<th scope="row"><label for="textlk_cap_site"><?php esc_html_e( 'Site key', 'textlk' ); ?></label></th>
				<td><input type="text" id="textlk_cap_site" name="captcha_site_key" class="regular-text" spellcheck="false" value="<?php echo esc_attr( (string) $textlk_cap['site_key'] ); ?>" /></td>
			</tr>
			<tr data-show-when="captcha_provider">
				<th scope="row"><label for="textlk_cap_secret"><?php esc_html_e( 'Secret key', 'textlk' ); ?></label></th>
				<td>
					<input type="password" id="textlk_cap_secret" name="captcha_secret" class="regular-text" autocomplete="new-password" spellcheck="false"
						placeholder="<?php echo '' !== \TextLK\Captcha::secret() ? esc_attr__( 'Saved — leave blank to keep', 'textlk' ) : ''; ?>" />
					<p class="description"><?php esc_html_e( 'Stored encrypted. Never shown again after saving.', 'textlk' ); ?></p>
				</td>
			</tr>
			<tr data-show-when="captcha_provider=recaptcha_v3">
				<th scope="row"><label for="textlk_cap_score"><?php esc_html_e( 'Minimum score', 'textlk' ); ?></label></th>
				<td>
					<input type="number" id="textlk_cap_score" name="captcha_min_score" min="0.1" max="0.9" step="0.1" class="small-text" value="<?php echo esc_attr( (string) $textlk_cap['min_score'] ); ?>" />
					<p class="description"><?php esc_html_e( '0.5 is a good default; higher is stricter.', 'textlk' ); ?></p>
				</td>
			</tr>
		</table>
	</div>

	<?php submit_button(); ?>
</form>
