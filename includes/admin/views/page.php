<?php
/**
 * Admin page shell.
 *
 * @package TextLK
 * @var string $tab Current tab.
 */

use TextLK\Admin\Admin;

defined( 'ABSPATH' ) || exit;

// Included from Admin::page(), so these variables are method-local, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited

$flash   = Admin::pull_flash();
$cached  = Admin::cached_balance();
$has_key = \TextLK\Settings::has_api_key();
?>
<div class="wrap textlk-wrap">
	<header class="textlk-header">
		<h1 class="textlk-title">
			<img class="textlk-logo" src="<?php echo esc_url( TEXTLK_URL . 'assets/images/logo.png' ); ?>" width="120" height="34" alt="<?php esc_attr_e( 'Text.lk', 'textlk' ); ?>" />
			<span class="textlk-version">v<?php echo esc_html( TEXTLK_VERSION ); ?></span>
		</h1>
		<div class="textlk-header-status" data-textlk-status>
			<?php if ( ! $has_key ) : ?>
				<span class="textlk-pill is-off"><?php esc_html_e( 'Not connected', 'textlk' ); ?></span>
			<?php elseif ( $cached && $cached['ok'] ) : ?>
				<span class="textlk-pill is-on"><?php esc_html_e( 'Connected', 'textlk' ); ?></span>
				<span class="textlk-header-balance"><strong data-textlk-balance><?php echo esc_html( $cached['balance'] ); ?></strong> <?php esc_html_e( 'SMS credits', 'textlk' ); ?></span>
			<?php elseif ( $cached ) : ?>
				<span class="textlk-pill is-error"><?php esc_html_e( 'Connection problem', 'textlk' ); ?></span>
			<?php else : ?>
				<span class="textlk-pill is-off"><?php esc_html_e( 'Checking…', 'textlk' ); ?></span>
			<?php endif; ?>
		</div>
	</header>
	<?php // WordPress moves admin notices (ours and other plugins') to just after this marker, so they never land inside the header. ?>
	<hr class="wp-header-end" />

	<?php if ( $flash ) : ?>
		<div class="notice notice-<?php echo esc_attr( 'error' === $flash['type'] ? 'error' : 'success' ); ?> is-dismissible"><p><?php echo esc_html( $flash['message'] ); ?></p></div>
	<?php endif; ?>

	<?php if ( 'setup' !== $tab ) : ?>
	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Text.lk sections', 'textlk' ); ?>">
		<?php foreach ( Admin::tabs() as $key => $label ) : ?>
			<a href="<?php echo esc_url( Admin::url( $key ) ); ?>" class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php endif; ?>

	<div class="textlk-body">
		<?php require TEXTLK_DIR . 'includes/admin/views/tab-' . $tab . '.php'; ?>
	</div>

	<p class="textlk-foot">
		<?php
		printf(
			/* translators: %s: link */
			esc_html__( 'Need help? %s', 'textlk' ),
			'<a href="https://text.lk/" target="_blank" rel="noopener">text.lk</a>'
		);
		?>
	</p>
</div>
