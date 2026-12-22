<?php
/**
 * Send SMS (bulk) tab.
 *
 * @package TextLK
 */

use TextLK\Admin\Admin;
use TextLK\Messenger;

defined( 'ABSPATH' ) || exit;

// Included from Admin::page(), so these variables are method-local, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="textlk-card" id="textlk-send-form">
	<h2><?php esc_html_e( 'Send an SMS', 'textlk' ); ?></h2>
	<input type="hidden" name="action" value="textlk_send" />
	<?php wp_nonce_field( 'textlk_send' ); ?>

	<p>
		<label for="textlk_recipients"><strong><?php esc_html_e( 'Recipients', 'textlk' ); ?></strong></label><br />
		<textarea id="textlk_recipients" name="recipients" rows="4" class="large-text" placeholder="0771234567&#10;0712345678"></textarea>
		<span class="description"><?php esc_html_e( 'One per line, or separated by commas.', 'textlk' ); ?></span>
	</p>
	<p>
		<label><input type="checkbox" name="all_customers" value="1" /> <?php esc_html_e( 'Also send to every registered user / customer with a mobile number', 'textlk' ); ?></label>
	</p>
	<p>
		<label for="textlk_message"><strong><?php esc_html_e( 'Message', 'textlk' ); ?></strong></label><br />
		<textarea id="textlk_message" name="message" rows="5" class="large-text textlk-sms" maxlength="1600" required></textarea>
		<span class="textlk-chipbar" data-textlk-chipbar>
			<span class="textlk-chipbar-label"><?php esc_html_e( 'Insert:', 'textlk' ); ?></span>
			<?php foreach ( array_merge( \TextLK\Bulk::PERSONAL, array_keys( Admin::shop_placeholders() ) ) as $textlk_ph ) : ?>
				<button type="button" class="textlk-chip" data-insert="[<?php echo esc_attr( $textlk_ph ); ?>]">[<?php echo esc_html( $textlk_ph ); ?>]</button>
			<?php endforeach; ?>
		</span>
	</p>
	<div class="textlk-personal" data-textlk-personal hidden>
		<p class="description"><?php esc_html_e( 'Names come from the customer account that owns each number, so every person gets their own SMS.', 'textlk' ); ?></p>
		<p>
			<label for="textlk_name_fallback"><?php esc_html_e( 'For numbers with no account, [first_name] becomes', 'textlk' ); ?></label>
			<input type="text" id="textlk_name_fallback" name="name_fallback" class="regular-text" maxlength="30" value="<?php echo esc_attr__( 'there', 'textlk' ); ?>" />
			<span class="description"><?php esc_html_e( 'So “Hi [first_name]” reads “Hi there”. Leave empty to drop it.', 'textlk' ); ?></span>
		</p>
	</div>
	<p class="description"><?php esc_html_e( 'Send marketing messages only to people who agreed to receive them.', 'textlk' ); ?></p>
	<?php
	submit_button(
		__( 'Send now', 'textlk' ),
		'primary',
		'submit',
		true,
		Messenger::is_ready()
			? array( 'data-confirm' => __( 'Send this message now? This uses SMS credits and cannot be undone.', 'textlk' ) )
			: array( 'disabled' => 'disabled' )
	);
	?>
</form>
