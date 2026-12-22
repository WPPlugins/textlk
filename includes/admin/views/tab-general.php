<?php
/**
 * Connection tab.
 *
 * @package TextLK
 */

use TextLK\Admin\Admin;
use TextLK\Messenger;
use TextLK\Settings;

defined( 'ABSPATH' ) || exit;

// Included from Admin::page(), so these variables are method-local, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited

$balance    = Admin::cached_balance(); // Never blocks on the API; admin.js fills it in.
$from_const = Settings::api_key_from_constant();
$has_key    = Settings::has_api_key();
$strategies = Messenger::strategies();
$steps      = Admin::show_setup() ? Admin::setup_steps() : array();
$done       = count( array_filter( wp_list_pluck( $steps, 'done' ) ) );
?>
<?php if ( $steps ) : ?>
	<section class="textlk-card textlk-setup" aria-labelledby="textlk-setup-title">
		<div class="textlk-setup-head">
			<h2 id="textlk-setup-title"><?php esc_html_e( 'Get started', 'textlk' ); ?></h2>
			<span class="textlk-muted">
				<?php
				/* translators: 1: steps done, 2: total steps */
				echo esc_html( sprintf( __( '%1$d of %2$d done', 'textlk' ), $done, count( $steps ) ) );
				?>
			</span>
		</div>
		<progress class="textlk-progress" max="<?php echo esc_attr( (string) count( $steps ) ); ?>" value="<?php echo esc_attr( (string) $done ); ?>"></progress>
		<ol class="textlk-steps">
			<?php foreach ( $steps as $step ) : ?>
				<li class="<?php echo $step['done'] ? 'is-done' : ''; ?>">
					<?php if ( $step['done'] ) : ?>
						<span class="screen-reader-text"><?php esc_html_e( 'Done:', 'textlk' ); ?></span> <?php echo esc_html( $step['label'] ); ?>
					<?php else : ?>
						<a href="<?php echo esc_url( $step['link'] ); ?>"><?php echo esc_html( $step['label'] ); ?></a>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<p><a class="button button-primary" href="<?php echo esc_url( Admin::url( 'setup' ) ); ?>"><?php esc_html_e( 'Open the setup guide', 'textlk' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="textlk-setup-dismiss">
			<input type="hidden" name="action" value="textlk_setup_dismiss" />
			<?php wp_nonce_field( 'textlk_setup_dismiss' ); ?>
			<button type="submit" class="button-link"><?php esc_html_e( 'Hide this checklist', 'textlk' ); ?></button>
		</form>
	</section>
<?php endif; ?>
<?php $textlk_dupes = \TextLK\Phone_Index::conflicts(); ?>
<?php if ( $textlk_dupes ) : ?>
	<section class="textlk-card textlk-dupes" aria-labelledby="textlk-dupes-title">
		<h2 id="textlk-dupes-title"><?php esc_html_e( 'Mobile numbers used by more than one account', 'textlk' ); ?></h2>
		<p><?php esc_html_e( 'Each number can belong to one account only. These were found on existing accounts and were not changed: the first account keeps the number. Open the other accounts and correct or clear their number; this list updates by itself.', 'textlk' ); ?></p>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Number', 'textlk' ); ?></th><th><?php esc_html_e( 'Accounts', 'textlk' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( array_slice( $textlk_dupes, 0, 50, true ) as $textlk_num => $textlk_ids ) : ?>
				<tr>
					<td class="textlk-nowrap">+<?php echo esc_html( (string) $textlk_num ); ?></td>
					<td>
						<?php
						$textlk_links = array();
						foreach ( $textlk_ids as $textlk_id ) {
							$textlk_u = get_userdata( $textlk_id );
							if ( $textlk_u ) {
								$textlk_links[] = '<a href="' . esc_url( get_edit_user_link( $textlk_id ) ) . '">' . esc_html( $textlk_u->display_name ) . '</a>';
							}
						}
						echo wp_kses( implode( ', ', $textlk_links ), array( 'a' => array( 'href' => array() ) ) );
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</section>
<?php endif; ?>
<div class="textlk-grid">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="textlk-card">
		<h2><?php esc_html_e( 'Connect your Text.lk account', 'textlk' ); ?></h2>
		<input type="hidden" name="action" value="textlk_save" />
		<input type="hidden" name="tab" value="general" />
		<?php wp_nonce_field( 'textlk_save_general' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="textlk_api_key"><?php esc_html_e( 'API token', 'textlk' ); ?></label></th>
				<td>
					<?php if ( $from_const ) : ?>
						<p><code>TEXTLK_API_KEY</code> <?php esc_html_e( 'is set in wp-config.php.', 'textlk' ); ?></p>
					<?php else : ?>
						<input type="password" id="textlk_api_key" name="api_key" class="regular-text" autocomplete="new-password" spellcheck="false"
							placeholder="<?php echo $has_key ? esc_attr__( 'Saved — leave blank to keep', 'textlk' ) : ''; ?>" />
						<p class="description">
							<?php
							printf(
								/* translators: %s: link to app.text.lk */
								esc_html__( 'Find it in %s → Developers. Stored encrypted.', 'textlk' ),
								'<a href="https://app.text.lk/developers" target="_blank" rel="noopener">app.text.lk</a>'
							);
							?>
						</p>
						<?php if ( $has_key ) : ?>
							<label><input type="checkbox" name="remove_api_key" value="1" /> <?php esc_html_e( 'Remove saved token', 'textlk' ); ?></label>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="textlk_sender"><?php esc_html_e( 'Sender ID', 'textlk' ); ?></label></th>
				<td>
					<input type="text" id="textlk_sender" name="sender_id" class="regular-text" maxlength="20" value="<?php echo esc_attr( (string) Settings::get( 'sender_id' ) ); ?>" required />
					<p class="description"><?php esc_html_e( 'An approved sender ID from your Text.lk account (e.g. TextLKDemo).', 'textlk' ); ?></p>
				</td>
			</tr>
			<?php if ( count( $strategies ) > 1 ) : ?>
			<tr>
				<th scope="row"><label for="textlk_channel"><?php esc_html_e( 'Send via', 'textlk' ); ?></label></th>
				<td>
					<select id="textlk_channel" name="channel">
						<?php foreach ( $strategies as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( Settings::get( 'channel' ), $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<?php else : ?>
				<input type="hidden" name="channel" value="sms" />
			<?php endif; ?>
			<tr>
				<th scope="row"><label for="textlk_log_days"><?php esc_html_e( 'Keep logs for', 'textlk' ); ?></label></th>
				<td><input type="number" id="textlk_log_days" name="log_days" min="1" max="365" class="small-text" value="<?php echo esc_attr( (string) Settings::get( 'log_days' ) ); ?>" /> <?php esc_html_e( 'days', 'textlk' ); ?></td>
			</tr>
		</table>
		<?php submit_button( __( 'Save and connect', 'textlk' ) ); ?>
	</form>

	<div>
		<div class="textlk-card">
			<h2><?php esc_html_e( 'Status', 'textlk' ); ?></h2>
			<?php if ( ! $has_key ) : ?>
				<p class="textlk-pill is-off"><?php esc_html_e( 'Not connected', 'textlk' ); ?></p>
				<p class="textlk-muted"><?php esc_html_e( 'Add your API token and sender ID to start sending.', 'textlk' ); ?></p>
			<?php else : ?>
				<div data-textlk-card>
					<?php if ( $balance && ! $balance['ok'] ) : ?>
						<p class="textlk-pill is-error"><?php esc_html_e( 'Connection problem', 'textlk' ); ?></p>
						<p data-textlk-error><?php echo esc_html( $balance['error'] ); ?></p>
					<?php else : ?>
						<p class="textlk-pill <?php echo $balance ? 'is-on' : 'is-off'; ?>" data-textlk-pill><?php echo $balance ? esc_html__( 'Connected', 'textlk' ) : esc_html__( 'Checking…', 'textlk' ); ?></p>
						<p class="textlk-balance"><strong data-textlk-balance><?php echo esc_html( $balance ? $balance['balance'] : '—' ); ?></strong> <?php esc_html_e( 'SMS credits', 'textlk' ); ?></p>
					<?php endif; ?>
				</div>
				<?php if ( $balance && $balance['expires'] && apply_filters( 'textlk_show_balance_expiry', false ) ) : // Hidden for now. ?>
					<p class="description">
						<?php
						/* translators: %s: date */
						echo esc_html( sprintf( __( 'Valid until %s', 'textlk' ), $balance['expires'] ) );
						?>
					</p>
				<?php endif; ?>
				<p class="textlk-row">
					<a href="https://app.text.lk/" target="_blank" rel="noopener" class="button button-primary"><?php esc_html_e( 'Top up', 'textlk' ); ?></a>
					<button type="button" class="button" data-textlk-refresh><?php esc_html_e( 'Refresh', 'textlk' ); ?></button>
				</p>
			<?php endif; ?>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="textlk-card">
			<h2><?php esc_html_e( 'Send a test SMS', 'textlk' ); ?></h2>
			<input type="hidden" name="action" value="textlk_test" />
			<?php wp_nonce_field( 'textlk_test' ); ?>
			<p>
				<label for="textlk_test_phone" class="screen-reader-text"><?php esc_html_e( 'Mobile number', 'textlk' ); ?></label>
				<input type="tel" id="textlk_test_phone" name="test_phone" class="regular-text" placeholder="07X XXX XXXX" required />
			</p>
			<?php submit_button( __( 'Send test', 'textlk' ), 'secondary', 'submit', false, Messenger::is_ready() ? array() : array( 'disabled' => 'disabled' ) ); ?>
		</form>
	</div>
</div>
