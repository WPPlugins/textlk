<?php
/**
 * Activation, upgrades and migration from plugin 1.x.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Installer {

	public const VERSION_OPTION = 'textlk_version';
	public const CRON_PRUNE     = 'textlk_prune_logs';

	public static function activate(): void {
		self::install();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_PRUNE );
		Queue::cancel_all();
	}

	/** Cheap check on every load (one autoloaded option). */
	public static function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) !== TEXTLK_VERSION
			|| get_option( 'textlk_db_version' ) !== Logger::DB_VERSION
			|| get_option( Phone_Index::DB_OPTION ) !== Phone_Index::DB_VERSION ) {
			self::install();
		}
	}

	private static function install(): void {
		self::migrate_v1();
		Logger::install();
		Phone_Index::install(); // First run also queues the import of existing numbers.

		if ( ! wp_next_scheduled( self::CRON_PRUNE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_PRUNE );
		}

		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', true );
		}

		update_option( self::VERSION_OPTION, TEXTLK_VERSION, true );
	}

	/**
	 * Convert the 1.x single "textlk" option into the 2.x layout, then remove it
	 * (it held the API key in plain text).
	 */
	private static function migrate_v1(): void {
		$old = get_option( 'textlk' );
		if ( ! is_array( $old ) || false !== get_option( Settings::OPTION ) ) {
			return;
		}

		$settings              = Settings::defaults();
		$settings['sender_id'] = isset( $old['sender_id'] ) ? sanitize_text_field( $old['sender_id'] ) : '';

		$settings['otp']['login']       = ! empty( $old['wp_login'] ) || ! empty( $old['wc_login'] );
		$settings['otp']['register_wp'] = ! empty( $old['wp_reg'] );
		$settings['otp']['register_wc'] = ! empty( $old['wc_reg'] );
		$settings['otp']['checkout']    = ! empty( $old['otp_checkout'] );

		$settings['woo']['admin_new_order'] = ! empty( $old['order_status_admin'] );
		$settings['woo']['admin_phones']    = isset( $old['admin_phones'] ) ? sanitize_text_field( $old['admin_phones'] ) : '';

		$templates = array();
		foreach ( $old as $key => $value ) {
			if ( preg_match( '/^order_status_([a-z_]+)$/', (string) $key, $m ) && 'admin' !== $m[1] ) {
				$slug                                 = str_replace( '_', '-', $m[1] );
				$settings['woo']['statuses'][ $slug ] = ! empty( $value );
			} elseif ( preg_match( '/^ORDER_STATUS_([A-Z_]+)_SMS$/', (string) $key, $m ) && '' !== trim( (string) $value ) ) {
				$slug                           = str_replace( '_', '-', strtolower( $m[1] ) );
				$templates[ 'status_' . $slug ] = sanitize_textarea_field( html_entity_decode( (string) $value, ENT_QUOTES ) );
			}
		}
		if ( ! empty( $old['ADMIN_STATUS_SMS'] ) ) {
			$templates['admin_new_order'] = sanitize_textarea_field( html_entity_decode( (string) $old['ADMIN_STATUS_SMS'], ENT_QUOTES ) );
		}

		add_option( Settings::OPTION, $settings, '', true );
		update_option( Settings::TEMPLATES, $templates, false );

		if ( ! empty( $old['textlk_sms_api_key'] ) ) {
			Settings::set_api_key( html_entity_decode( (string) $old['textlk_sms_api_key'], ENT_QUOTES ) );
		}

		delete_option( 'textlk' );
		delete_option( 'textlk_notices' );
	}
}
