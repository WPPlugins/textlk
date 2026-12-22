<?php
/**
 * WooCommerce tab.
 *
 * @package TextLK
 */

use TextLK\Settings;
use TextLK\Woo\Notifications;

defined( 'ABSPATH' ) || exit;

// Included from Admin::page(), so these variables are method-local, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited

if ( ! class_exists( 'WooCommerce' ) ) {
	echo '<div class="textlk-card"><p>' . esc_html__( 'Install and activate WooCommerce to send order SMS notifications.', 'textlk' ) . '</p></div>';
	return;
}

$statuses = Notifications::statuses();
$enabled  = (array) Settings::get( 'woo.statuses', array() );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="textlk_save" />
	<input type="hidden" name="tab" value="woocommerce" />
	<?php wp_nonce_field( 'textlk_save_woocommerce' ); ?>

	<?php // One placeholder bar. admin.js moves it under whichever message is being edited; without JS it stays here as a card. ?>
	<div class="textlk-card" data-textlk-chipcard>
		<h2><?php esc_html_e( 'Placeholders', 'textlk' ); ?></h2>
		<div class="textlk-chipbar" data-textlk-chipbar>
			<span class="textlk-chipbar-label"><?php esc_html_e( 'Insert:', 'textlk' ); ?></span>
			<?php foreach ( Notifications::placeholder_names() as $ph ) : ?>
				<button type="button" class="textlk-chip" data-insert="[<?php echo esc_attr( $ph ); ?>]">[<?php echo esc_html( $ph ); ?>]</button>
			<?php endforeach; ?>
		</div>
		<p class="description"><?php esc_html_e( 'Click a placeholder to insert it into the message you are editing.', 'textlk' ); ?></p>
	</div>

	<div class="textlk-card">
		<h2><?php esc_html_e( 'New order alert for the shop team', 'textlk' ); ?></h2>
		<p><label><input type="checkbox" name="admin_new_order" value="1" <?php checked( Settings::get( 'woo.admin_new_order' ) ); ?> /> <?php esc_html_e( 'Send an SMS when a new order is placed', 'textlk' ); ?></label></p>
		<p>
			<label for="textlk_admin_phones"><strong><?php esc_html_e( 'Send to', 'textlk' ); ?></strong></label><br />
			<input type="text" id="textlk_admin_phones" name="admin_phones" class="large-text" value="<?php echo esc_attr( (string) Settings::get( 'woo.admin_phones' ) ); ?>" placeholder="0771234567, 0712345678" />
		</p>
		<p>
			<label for="textlk_admin_sender"><strong><?php esc_html_e( 'Sender ID', 'textlk' ); ?></strong> <?php esc_html_e( '(optional)', 'textlk' ); ?></label><br />
			<input type="text" id="textlk_admin_sender" name="admin_sender" class="regular-text" maxlength="20" spellcheck="false" value="<?php echo esc_attr( (string) Settings::get( 'woo.admin_sender' ) ); ?>" placeholder="<?php echo esc_attr( (string) Settings::get( 'sender_id' ) ); ?>" />
			<br /><span class="description"><?php esc_html_e( 'Send shop-team alerts from a different sender ID, e.g. one only your staff see. It must be approved in your Text.lk account. Leave empty to use the main sender ID.', 'textlk' ); ?></span>
		</p>
		<textarea name="tpl_admin_new_order" rows="3" class="large-text textlk-sms" aria-label="<?php esc_attr_e( 'New order alert message', 'textlk' ); ?>"><?php echo esc_textarea( Settings::template( 'admin_new_order' ) ); ?></textarea>
	</div>

	<div class="textlk-card">
		<h2><?php esc_html_e( 'Customer order updates', 'textlk' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Sent in the background, so checkout never waits. Statuses added by other plugins appear here automatically.', 'textlk' ); ?></p>
		<table class="widefat striped textlk-status-table">
			<thead><tr><th class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'On', 'textlk' ); ?></span></th><th><?php esc_html_e( 'Status', 'textlk' ); ?></th><th><?php esc_html_e( 'Message', 'textlk' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $statuses as $slug => $label ) : ?>
				<tr class="textlk-status-row<?php echo empty( $enabled[ $slug ] ) ? ' is-off' : ''; ?>">
					<td class="check-column"><input type="checkbox" id="textlk_st_<?php echo esc_attr( $slug ); ?>" name="status[<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( ! empty( $enabled[ $slug ] ) ); ?> /></td>
					<td><label for="textlk_st_<?php echo esc_attr( $slug ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label></td>
					<td>
						<?php $tpl = Settings::template( 'status_' . $slug ); ?>
						<textarea name="tpl_status[<?php echo esc_attr( $slug ); ?>]" rows="2" class="large-text textlk-sms" aria-label="<?php echo esc_attr( $label ); ?>"
							placeholder="<?php esc_attr_e( 'Write the message for this status…', 'textlk' ); ?>"><?php echo esc_textarea( $tpl ); ?></textarea>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php submit_button(); ?>
</form>
