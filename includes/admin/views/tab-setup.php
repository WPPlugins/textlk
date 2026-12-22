<?php
/**
 * Setup guide (tab=setup): one step per screen.
 *
 * @package TextLK
 */

use TextLK\Admin\Admin;
use TextLK\Admin\Setup_Wizard;
use TextLK\Phone;
use TextLK\Settings;

defined( 'ABSPATH' ) || exit;

// Included from Admin::page(), so these variables are method-local, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited

$step     = Setup_Wizard::current_step();
$steps    = Setup_Wizard::steps();
$keys     = array_keys( $steps );
$index    = (int) array_search( $step, $keys, true );
$has_woo  = class_exists( 'WooCommerce' );
$settings = Settings::all();
$post_url = admin_url( 'admin-post.php' );
?>
<div class="textlk-wizard">
	<ol class="textlk-wizard-steps">
		<?php foreach ( $keys as $i => $key ) : ?>
			<li class="<?php echo esc_attr( $i < $index ? 'is-done' : ( $i === $index ? 'is-current' : '' ) ); ?>"<?php echo $i === $index ? ' aria-current="step"' : ''; ?>>
				<span class="textlk-wizard-num" aria-hidden="true"><?php echo $i < $index ? '✓' : esc_html( (string) ( $i + 1 ) ); ?></span>
				<?php if ( $i < $index ) : ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Done:', 'textlk' ); ?></span>
				<?php endif; ?>
				<?php echo esc_html( $steps[ $key ] ); ?>
			</li>
		<?php endforeach; ?>
	</ol>

	<div class="textlk-card textlk-wizard-card">
	<?php if ( 'connect' === $step ) : ?>
		<h2><?php esc_html_e( 'Connect your Text.lk account', 'textlk' ); ?></h2>
		<p><?php esc_html_e( 'Two things from your Text.lk account let this store send SMS. It takes about a minute.', 'textlk' ); ?></p>
		<form method="post" action="<?php echo esc_url( $post_url ); ?>">
			<input type="hidden" name="action" value="textlk_wizard" />
			<input type="hidden" name="step" value="connect" />
			<?php wp_nonce_field( 'textlk_wizard_connect' ); ?>

			<div class="textlk-field">
				<label for="textlk_w_token"><?php esc_html_e( 'API token', 'textlk' ); ?></label>
				<?php if ( Settings::api_key_from_constant() ) : ?>
					<p><code>TEXTLK_API_KEY</code> <?php esc_html_e( 'is set in wp-config.php.', 'textlk' ); ?></p>
				<?php else : ?>
					<input type="password" id="textlk_w_token" name="api_key" class="large-text" autocomplete="new-password" spellcheck="false"
						placeholder="<?php echo Settings::has_api_key() ? esc_attr__( 'Saved — leave blank to keep', 'textlk' ) : ''; ?>"<?php echo Settings::has_api_key() ? '' : ' required'; ?> />
					<p class="description">
						<?php
						printf(
							/* translators: %s: link to app.text.lk */
							esc_html__( 'Sign in at %s, open Developers and copy your API token. It is stored encrypted.', 'textlk' ),
							'<a href="https://app.text.lk/developers" target="_blank" rel="noopener">app.text.lk</a>'
						);
						?>
					</p>
				<?php endif; ?>
			</div>

			<div class="textlk-field">
				<label for="textlk_w_sender"><?php esc_html_e( 'Sender ID', 'textlk' ); ?></label>
				<input type="text" id="textlk_w_sender" name="sender_id" class="regular-text" maxlength="20" value="<?php echo esc_attr( (string) $settings['sender_id'] ); ?>" required />
				<p class="description"><?php esc_html_e( 'The name your SMS come from, as approved in your Text.lk account (for example TextLKDemo).', 'textlk' ); ?></p>
			</div>

			<p class="textlk-wizard-actions">
				<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Connect and continue', 'textlk' ); ?></button>
			</p>
		</form>

	<?php elseif ( 'test' === $step ) : ?>
		<?php $cached = Admin::cached_balance(); ?>
		<h2><?php esc_html_e( 'Send yourself a test SMS', 'textlk' ); ?></h2>
		<p>
			<?php esc_html_e( 'Connected.', 'textlk' ); ?>
			<?php if ( $cached && $cached['ok'] && '' !== $cached['balance'] ) : ?>
				<?php
				/* translators: %s: number of SMS credits */
				echo esc_html( sprintf( __( 'Your account has %s SMS credits.', 'textlk' ), $cached['balance'] ) );
				?>
			<?php endif; ?>
			<?php esc_html_e( 'Send one SMS to your own phone to see it arrive. It uses one credit.', 'textlk' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( $post_url ); ?>">
			<input type="hidden" name="action" value="textlk_wizard" />
			<input type="hidden" name="step" value="test" />
			<?php wp_nonce_field( 'textlk_wizard_test' ); ?>
			<div class="textlk-field">
				<label for="textlk_w_phone"><?php esc_html_e( 'Your mobile number', 'textlk' ); ?></label>
				<?php $last = (string) get_user_meta( get_current_user_id(), 'textlk_test_phone', true ); ?>
				<input type="tel" id="textlk_w_phone" name="test_phone" class="regular-text" placeholder="07X XXX XXXX" value="<?php echo esc_attr( '' !== $last ? Phone::local( $last ) : '' ); ?>" required />
			</div>
			<p class="textlk-wizard-actions">
				<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Send test SMS', 'textlk' ); ?></button>
				<a class="button button-link" href="<?php echo esc_url( Setup_Wizard::url( 'features' ) ); ?>"><?php esc_html_e( 'Skip this step', 'textlk' ); ?></a>
			</p>
		</form>

	<?php elseif ( 'features' === $step ) : ?>
		<h2><?php esc_html_e( 'Choose what to send', 'textlk' ); ?></h2>
		<?php if ( ! $has_woo ) : ?>
			<p><?php esc_html_e( 'Order updates and checkout verification need WooCommerce. You can still send SMS from the Send SMS tab and use 2-step login on the OTP & Login tab.', 'textlk' ); ?></p>
			<p class="textlk-wizard-actions">
				<a class="button button-primary button-large" href="<?php echo esc_url( Setup_Wizard::url( 'done' ) ); ?>"><?php esc_html_e( 'Continue', 'textlk' ); ?></a>
			</p>
		<?php else : ?>
			<?php $statuses = \TextLK\Woo\Notifications::statuses(); ?>
			<p><?php esc_html_e( 'You can change any of this later, and edit the wording of every message.', 'textlk' ); ?></p>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>">
				<input type="hidden" name="action" value="textlk_wizard" />
				<input type="hidden" name="step" value="features" />
				<?php wp_nonce_field( 'textlk_wizard_features' ); ?>

				<fieldset class="textlk-field">
					<legend><?php esc_html_e( 'Text customers when their order is…', 'textlk' ); ?></legend>
					<?php foreach ( Setup_Wizard::STATUSES as $slug ) : ?>
						<?php
						if ( ! isset( $statuses[ $slug ] ) ) {
							continue;
						}
						$on = isset( $settings['woo']['statuses'][ $slug ] ) ? (bool) $settings['woo']['statuses'][ $slug ] : in_array( $slug, array( 'processing', 'completed' ), true );
						?>
						<label class="textlk-check"><input type="checkbox" name="status[<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( $on ); ?> /> <?php echo esc_html( $statuses[ $slug ] ); ?></label>
					<?php endforeach; ?>
				</fieldset>

				<fieldset class="textlk-field">
					<legend><?php esc_html_e( 'Text the shop team', 'textlk' ); ?></legend>
					<label class="textlk-check"><input type="checkbox" name="admin_new_order" value="1" <?php checked( (bool) $settings['woo']['admin_new_order'] ); ?> /> <?php esc_html_e( 'When a new order comes in', 'textlk' ); ?></label>
					<div class="textlk-sub" data-show-when="admin_new_order">
						<label for="textlk_w_admin"><?php esc_html_e( 'Send to', 'textlk' ); ?></label>
						<?php $team = '' !== (string) $settings['woo']['admin_phones'] ? (string) $settings['woo']['admin_phones'] : Phone::local( (string) get_user_meta( get_current_user_id(), 'textlk_test_phone', true ) ); ?>
						<input type="text" id="textlk_w_admin" name="admin_phones" class="regular-text" placeholder="07X XXX XXXX" value="<?php echo esc_attr( $team ); ?>" />
						<p class="description"><?php esc_html_e( 'Separate more than one number with commas.', 'textlk' ); ?></p>
					</div>
				</fieldset>

				<fieldset class="textlk-field">
					<legend><?php esc_html_e( 'Verify mobile numbers', 'textlk' ); ?></legend>
					<label class="textlk-check"><input type="checkbox" name="checkout" value="1" <?php checked( ! empty( $settings['otp']['checkout'] ) ); ?> /> <?php esc_html_e( 'At checkout, with a code by SMS', 'textlk' ); ?></label>
					<p class="description textlk-check-note"><?php esc_html_e( 'Stops fake or mistyped numbers on orders, which matters most for cash on delivery.', 'textlk' ); ?></p>
				</fieldset>

				<p class="textlk-wizard-actions">
					<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save and finish', 'textlk' ); ?></button>
					<a class="button button-link" href="<?php echo esc_url( Setup_Wizard::url( 'test' ) ); ?>"><?php esc_html_e( 'Back', 'textlk' ); ?></a>
				</p>
			</form>
		<?php endif; ?>

	<?php else : ?>
		<h2><?php esc_html_e( 'You’re all set', 'textlk' ); ?></h2>
		<p><?php esc_html_e( 'Text.lk is connected and ready. Here is where to go next:', 'textlk' ); ?></p>
		<ul class="textlk-wizard-next">
			<?php if ( $has_woo ) : ?>
				<li><a href="<?php echo esc_url( Admin::url( 'woocommerce' ) ); ?>"><?php esc_html_e( 'Edit the wording of order messages', 'textlk' ); ?></a></li>
			<?php endif; ?>
			<li><a href="<?php echo esc_url( Admin::url( 'otp' ) ); ?>"><?php esc_html_e( 'Verification and sign-in settings', 'textlk' ); ?></a></li>
			<li><a href="<?php echo esc_url( Admin::url( 'send' ) ); ?>"><?php esc_html_e( 'Send an SMS to your customers', 'textlk' ); ?></a></li>
			<li><a href="<?php echo esc_url( Admin::url( 'logs' ) ); ?>"><?php esc_html_e( 'See everything that was sent', 'textlk' ); ?></a></li>
		</ul>
		<p class="textlk-wizard-actions">
			<a class="button button-primary button-large" href="<?php echo esc_url( Admin::url( 'general' ) ); ?>"><?php esc_html_e( 'Go to Text.lk settings', 'textlk' ); ?></a>
		</p>
	<?php endif; ?>
	</div>

	<?php if ( 'done' !== $step ) : ?>
		<p class="textlk-wizard-exit"><a href="<?php echo esc_url( Admin::url( 'general' ) ); ?>"><?php esc_html_e( 'Leave the setup guide', 'textlk' ); ?></a></p>
	<?php endif; ?>
</div>
