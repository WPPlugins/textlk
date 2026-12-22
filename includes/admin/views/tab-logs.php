<?php
/**
 * Logs tab: filters, export, paged table.
 *
 * @package TextLK
 */

use TextLK\Admin\Admin;
use TextLK\Logger;

defined( 'ABSPATH' ) || exit;

// Included from Admin::page(), so these variables are method-local, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited

$filters  = Admin::log_filters();
$per_page = 50;
$paged    = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$total    = Logger::total( $filters );
$rows     = Logger::search( $filters, $per_page, ( $paged - 1 ) * $per_page );
$pages    = max( 1, (int) ceil( $total / $per_page ) );
$types    = Logger::types();
$statuses = Logger::statuses();
$export   = wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'textlk_logs_export' ), $filters ), admin_url( 'admin-post.php' ) ), 'textlk_logs_export' );
$pills    = array(
	'sent'     => 'is-on',
	'verified' => 'is-on',
	'blocked'  => 'is-warn',
);

if ( ! $filters && 1 === $paged ) {
	include __DIR__ . '/logs-summary.php';
}
?>
<div class="textlk-card">
	<div class="textlk-logs-head">
		<h2>
			<?php
			/* translators: %s: number of entries */
			echo esc_html( sprintf( _n( '%s entry', '%s entries', $total, 'textlk' ), number_format_i18n( $total ) ) );
			?>
		</h2>
		<div class="textlk-actions">
			<?php if ( $total ) : ?>
				<a class="button" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( 'Export CSV', 'textlk' ); ?></a>
			<?php endif; ?>
			<?php if ( Logger::count() ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="textlk_logs" />
					<?php wp_nonce_field( 'textlk_logs' ); ?>
					<button type="submit" class="button button-link-delete" data-confirm="<?php esc_attr_e( 'Delete all log entries?', 'textlk' ); ?>"><?php esc_html_e( 'Clear log', 'textlk' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
	</div>

	<form method="get" class="textlk-filters" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="<?php echo esc_attr( Admin::SLUG ); ?>" />
		<input type="hidden" name="tab" value="logs" />
		<label>
			<span class="screen-reader-text"><?php esc_html_e( 'Type', 'textlk' ); ?></span>
			<select name="type">
				<option value=""><?php esc_html_e( 'All types', 'textlk' ); ?></option>
				<?php foreach ( $types as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['type'] ?? '', $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label>
			<span class="screen-reader-text"><?php esc_html_e( 'Result', 'textlk' ); ?></span>
			<select name="status">
				<option value=""><?php esc_html_e( 'All results', 'textlk' ); ?></option>
				<?php foreach ( $statuses as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['status'] ?? '', $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><?php esc_html_e( 'From', 'textlk' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $filters['from'] ?? '' ); ?>" /></label>
		<label><?php esc_html_e( 'To', 'textlk' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $filters['to'] ?? '' ); ?>" /></label>
		<label>
			<span class="screen-reader-text"><?php esc_html_e( 'Phone number', 'textlk' ); ?></span>
			<input type="search" name="q" inputmode="tel" placeholder="<?php esc_attr_e( 'Phone number', 'textlk' ); ?>" value="<?php echo esc_attr( $filters['q'] ?? '' ); ?>" />
		</label>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'textlk' ); ?></button>
		<?php if ( $filters ) : ?>
			<a href="<?php echo esc_url( Admin::url( 'logs' ) ); ?>"><?php esc_html_e( 'Reset', 'textlk' ); ?></a>
		<?php endif; ?>
	</form>

	<table class="widefat striped textlk-log-table">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Time', 'textlk' ); ?></th>
				<th><?php esc_html_e( 'Type', 'textlk' ); ?></th>
				<th><?php esc_html_e( 'To', 'textlk' ); ?></th>
				<th><?php esc_html_e( 'Message', 'textlk' ); ?></th>
				<th><?php esc_html_e( 'Result', 'textlk' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( ! $rows ) : ?>
			<tr><td colspan="5" class="textlk-empty"><?php echo $filters ? esc_html__( 'No entries match these filters.', 'textlk' ) : esc_html__( 'Nothing sent yet. Messages and verification attempts will appear here.', 'textlk' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $rows as $row ) : ?>
			<tr>
				<td class="textlk-nowrap"><?php echo esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
				<td>
					<?php echo esc_html( $types[ $row->type ] ?? $row->type ); ?>
					<?php $textlk_ctx = \TextLK\Logger::context_text( (string) $row->context ); ?>
					<?php if ( '' !== $textlk_ctx['label'] ) : ?>
						<br /><span class="textlk-log-ctx"><?php echo esc_html( $textlk_ctx['label'] ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $textlk_ctx['ip'] ) : ?>
						<br /><small class="textlk-muted">
							<?php
							/* translators: %s: IP address */
							echo esc_html( sprintf( __( 'IP %s', 'textlk' ), $textlk_ctx['ip'] ) );
							?>
						</small>
					<?php endif; ?>
				</td>
				<td class="textlk-nowrap">
					<?php
					echo esc_html( (int) $row->recipient_count > 1 ? sprintf( /* translators: %d: count */ __( '%d recipients', 'textlk' ), (int) $row->recipient_count ) : \TextLK\Phone::pretty( (string) $row->recipients ) );
					?>
				</td>
				<td class="textlk-log-msg"><?php echo esc_html( $row->message ); ?></td>
				<td>
					<span class="textlk-pill <?php echo esc_attr( $pills[ $row->status ] ?? 'is-error' ); ?>"><?php echo esc_html( $statuses[ $row->status ] ?? ucfirst( $row->status ) ); ?></span>
					<?php if ( $row->response ) : ?>
						<br /><small class="textlk-muted"><?php echo esc_html( Logger::reason( $row->response, (string) $row->status ) ); ?></small>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $pages > 1 ) : ?>
		<p class="textlk-pager">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => esc_url_raw( add_query_arg( 'paged', '%#%', Admin::url( 'logs', $filters ) ) ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			?>
		</p>
	<?php endif; ?>

	<p class="description"><?php esc_html_e( '"Sent" means Text.lk accepted the message for delivery. This log doesn’t yet confirm that it reached the phone.', 'textlk' ); ?></p>
	<p class="description">
		<?php
		/* translators: %d: days */
		echo esc_html( sprintf( _n( 'Stored on this site only, and kept for %d day.', 'Stored on this site only, and kept for %d days.', (int) \TextLK\Settings::get( 'log_days', 7 ), 'textlk' ), (int) \TextLK\Settings::get( 'log_days', 7 ) ) );
		?>
	</p>
</div>
