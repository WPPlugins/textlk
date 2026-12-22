<?php
/**
 * Removes everything the plugin stored. Users' mobile numbers (user meta
 * "mobile_phone") are kept, because they belong to the user accounts.
 *
 * @package TextLK
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( array( 'textlk_settings', 'textlk_templates', 'textlk_api_key', 'textlk_captcha_secret', 'textlk_version', 'textlk_db_version', 'textlk', 'textlk_notices', 'textlk_setup_dismissed', 'textlk_test_sent', 'textlk_phones_db', 'textlk_phone_backfill_cursor', 'textlk_phone_conflicts' ) as $textlk_option ) {
	delete_option( $textlk_option );
}

// Transients (OTP state, rate limits, cached balance).
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_textlk\_%' OR option_name LIKE '\_transient\_timeout\_textlk\_%'" );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}textlk_log" );
// The number lookup is only an index: the numbers stay in user meta "mobile_phone".
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->base_prefix}textlk_phones" );
wp_clear_scheduled_hook( 'textlk_phone_backfill' );

wp_clear_scheduled_hook( 'textlk_prune_logs' );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'textlk' );
}

delete_site_transient( 'textlk_update_feed' );
