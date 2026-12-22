<?php
/**
 * Logs tab: totals and SMS per day over the days the log keeps.
 * One series (SMS sent), so no legend; hover/focus shows each day; a table view carries every value.
 *
 * @package TextLK
 */

defined( 'ABSPATH' ) || exit;

$textlk_sum   = \TextLK\Logger::summary();
$textlk_daily = $textlk_sum['daily'];
$textlk_peak  = max( 1, (int) max( $textlk_daily ) );

// Clean y-axis top at or above the busiest day, chosen so the middle line is a whole number too (2, 4, 6, 10, 20, 40…).
$textlk_mag = (int) pow( 10, (int) floor( log10( $textlk_peak ) ) );
$textlk_top = $textlk_mag;
foreach ( array( 1, 2, 4, 6, 10 ) as $textlk_m ) {
	if ( $textlk_m * $textlk_mag >= max( 2, $textlk_peak ) ) {
		$textlk_top = $textlk_m * $textlk_mag;
		break;
	}
}

// Geometry (viewBox units; the SVG scales to the card's width).
$textlk_w     = 1000; // About the card's width on a laptop, so text and bars render near true size.
$textlk_h     = 180;
$textlk_left  = 44;
$textlk_right = 8;
$textlk_tp    = 10;
$textlk_bot   = 24;
$textlk_pw    = $textlk_w - $textlk_left - $textlk_right;
$textlk_ph    = $textlk_h - $textlk_tp - $textlk_bot;
$textlk_n     = count( $textlk_daily );
$textlk_band  = $textlk_pw / $textlk_n;
$textlk_bar   = min( 24, $textlk_band * 0.62 );
$textlk_base  = $textlk_tp + $textlk_ph;
$textlk_every = (int) max( 1, ceil( $textlk_n / 7 ) ); // About 7 date labels at most.

$textlk_rate = $textlk_sum['codes'] > 0 ? (int) round( 100 * min( 1, $textlk_sum['verified'] / $textlk_sum['codes'] ) ) : null;
$textlk_fmt  = function ( string $date, string $format ): string {
	return wp_date( $format, (int) strtotime( $date . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
};
?>
<section class="textlk-card textlk-summary" aria-labelledby="textlk-summary-title">
	<h2 id="textlk-summary-title">
		<?php
		/* translators: %d: number of days */
		echo esc_html( sprintf( _n( 'Last %d day', 'Last %d days', $textlk_sum['days'], 'textlk' ), $textlk_sum['days'] ) );
		?>
	</h2>

	<div class="textlk-tiles">
		<div class="textlk-tile">
			<span class="textlk-tile-label"><?php esc_html_e( 'SMS sent', 'textlk' ); ?></span>
			<span class="textlk-tile-value"><?php echo esc_html( number_format_i18n( $textlk_sum['sms'] ) ); ?></span>
			<span class="textlk-tile-note"><?php esc_html_e( 'Accepted by Text.lk, all kinds', 'textlk' ); ?></span>
		</div>
		<div class="textlk-tile">
			<span class="textlk-tile-label"><?php esc_html_e( 'Failed to send', 'textlk' ); ?></span>
			<span class="textlk-tile-value">
				<?php if ( $textlk_sum['failed'] > 0 ) : ?>
					<span class="textlk-status-icon is-critical" aria-hidden="true">!</span>
				<?php endif; ?>
				<?php echo esc_html( number_format_i18n( $textlk_sum['failed'] ) ); ?>
			</span>
			<span class="textlk-tile-note">
				<?php if ( $textlk_sum['failed'] > 0 ) : ?>
					<a href="<?php echo esc_url( \TextLK\Admin\Admin::url( 'logs', array( 'status' => 'failed' ) ) ); ?>"><?php esc_html_e( 'See why', 'textlk' ); ?></a>
				<?php else : ?>
					<?php esc_html_e( 'Nothing failed', 'textlk' ); ?>
				<?php endif; ?>
			</span>
		</div>
		<div class="textlk-tile">
			<span class="textlk-tile-label"><?php esc_html_e( 'Numbers verified', 'textlk' ); ?></span>
			<span class="textlk-tile-value"><?php echo esc_html( number_format_i18n( $textlk_sum['verified'] ) ); ?></span>
			<span class="textlk-tile-note">
				<?php
				echo null === $textlk_rate
					? esc_html__( 'No codes sent yet', 'textlk' )
					/* translators: 1: percentage, 2: number of codes sent */
					: esc_html( sprintf( __( '%1$d%% of %2$s codes sent', 'textlk' ), $textlk_rate, number_format_i18n( $textlk_sum['codes'] ) ) );
				?>
			</span>
		</div>
		<div class="textlk-tile">
			<span class="textlk-tile-label"><?php esc_html_e( 'Code requests blocked', 'textlk' ); ?></span>
			<span class="textlk-tile-value"><?php echo esc_html( number_format_i18n( $textlk_sum['blocked'] ) ); ?></span>
			<span class="textlk-tile-note"><?php esc_html_e( 'By limits, CAPTCHA or country rules', 'textlk' ); ?></span>
		</div>
	</div>

	<h3 class="textlk-chart-title"><?php esc_html_e( 'SMS sent per day', 'textlk' ); ?></h3>
	<div class="textlk-chart" data-textlk-chart>
		<svg viewBox="0 0 <?php echo esc_attr( (string) $textlk_w ); ?> <?php echo esc_attr( (string) $textlk_h ); ?>" role="group" aria-label="<?php esc_attr_e( 'SMS sent per day', 'textlk' ); ?>">
			<?php foreach ( array( 0, $textlk_top / 2, $textlk_top ) as $textlk_tick ) : ?>
				<?php $textlk_y = $textlk_base - ( $textlk_tick / $textlk_top ) * $textlk_ph; ?>
				<line class="textlk-grid" x1="<?php echo esc_attr( (string) $textlk_left ); ?>" x2="<?php echo esc_attr( (string) ( $textlk_w - $textlk_right ) ); ?>" y1="<?php echo esc_attr( (string) $textlk_y ); ?>" y2="<?php echo esc_attr( (string) $textlk_y ); ?>" />
				<text class="textlk-axis" x="<?php echo esc_attr( (string) ( $textlk_left - 8 ) ); ?>" y="<?php echo esc_attr( (string) ( $textlk_y + 4 ) ); ?>" text-anchor="end"><?php echo esc_html( number_format_i18n( $textlk_tick ) ); ?></text>
			<?php endforeach; ?>
			<?php
			$textlk_i = 0;
			foreach ( $textlk_daily as $textlk_date => $textlk_count ) :
				$textlk_cx  = $textlk_left + ( $textlk_i + 0.5 ) * $textlk_band;
				$textlk_bh  = $textlk_count > 0 ? max( 2, ( $textlk_count / $textlk_top ) * $textlk_ph ) : 0;
				$textlk_x   = $textlk_cx - $textlk_bar / 2;
				$textlk_r   = min( 4, $textlk_bh, $textlk_bar / 2 );
				$textlk_lbl = sprintf(
					/* translators: 1: date, 2: number of SMS */
					_n( '%1$s: %2$s SMS sent', '%1$s: %2$s SMS sent', $textlk_count, 'textlk' ),
					$textlk_fmt( $textlk_date, 'D j M' ),
					number_format_i18n( $textlk_count )
				);
				?>
				<?php if ( $textlk_bh > 0 ) : ?>
					<?php // Rounded data end (4px), square at the baseline. ?>
					<path class="textlk-bar" d="<?php echo esc_attr( sprintf( 'M%1$.1f %2$.1f V%3$.1f Q%1$.1f %4$.1f %5$.1f %4$.1f H%6$.1f Q%7$.1f %4$.1f %7$.1f %3$.1f V%2$.1f Z', $textlk_x, $textlk_base, $textlk_base - $textlk_bh + $textlk_r, $textlk_base - $textlk_bh, $textlk_x + $textlk_r, $textlk_x + $textlk_bar - $textlk_r, $textlk_x + $textlk_bar ) ); ?>" />
				<?php endif; ?>
				<?php if ( 0 === $textlk_i % $textlk_every || $textlk_n - 1 === $textlk_i ) : ?>
					<text class="textlk-axis" x="<?php echo esc_attr( (string) $textlk_cx ); ?>" y="<?php echo esc_attr( (string) ( $textlk_h - 6 ) ); ?>" text-anchor="middle"><?php echo esc_html( $textlk_fmt( $textlk_date, 'j M' ) ); ?></text>
				<?php endif; ?>
				<?php // Hit target: the whole day band, bigger than the bar. ?>
				<rect class="textlk-hit" x="<?php echo esc_attr( (string) ( $textlk_left + $textlk_i * $textlk_band ) ); ?>" y="<?php echo esc_attr( (string) $textlk_tp ); ?>" width="<?php echo esc_attr( (string) $textlk_band ); ?>" height="<?php echo esc_attr( (string) $textlk_ph ); ?>" tabindex="0" role="img" aria-label="<?php echo esc_attr( $textlk_lbl ); ?>" data-tip="<?php echo esc_attr( $textlk_lbl ); ?>" />
				<?php
				++$textlk_i;
			endforeach;
			?>
			<line class="textlk-baseline" x1="<?php echo esc_attr( (string) $textlk_left ); ?>" x2="<?php echo esc_attr( (string) ( $textlk_w - $textlk_right ) ); ?>" y1="<?php echo esc_attr( (string) $textlk_base ); ?>" y2="<?php echo esc_attr( (string) $textlk_base ); ?>" />
		</svg>
		<div class="textlk-tip" role="presentation" hidden></div>
	</div>
	<?php if ( 0 === $textlk_sum['sms'] ) : ?>
		<p class="textlk-muted"><?php esc_html_e( 'Nothing was sent in this period.', 'textlk' ); ?></p>
	<?php endif; ?>
	<details class="textlk-chart-table">
		<summary><?php esc_html_e( 'Show as table', 'textlk' ); ?></summary>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Day', 'textlk' ); ?></th><th><?php esc_html_e( 'SMS sent', 'textlk' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( array_reverse( $textlk_daily, true ) as $textlk_date => $textlk_count ) : ?>
					<tr><td><?php echo esc_html( $textlk_fmt( $textlk_date, get_option( 'date_format' ) ) ); ?></td><td class="textlk-num"><?php echo esc_html( number_format_i18n( $textlk_count ) ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</details>
</section>
