<?php
/**
 * Bootstrap. Registers only the hooks the current site configuration needs:
 * a feature that is switched off adds zero hooks and loads zero files.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** @var bool */
	private static $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Installer::maybe_upgrade();

		add_action( Installer::CRON_PRUNE, array( Logger::class, 'prune' ) );

		Phone_Index::init(); // Keeps the number → account lookup in step; a few cheap hooks.
		Bulk::init();

		if ( is_admin() ) {
			Admin\Admin::init();
			Admin\Profile::init();
			Admin\Setup_Wizard::init();
		}

		$woo = class_exists( 'WooCommerce' );

		if ( $woo ) {
			Woo\Notifications::init();
		}

		$otp = (array) Settings::get( 'otp', array() );

		if ( ! empty( $otp['login'] ) ) {
			Otp\Login::init();
		}
		if ( ! empty( $otp['register_wp'] ) || ( $woo && ! empty( $otp['register_wc'] ) ) ) {
			Otp\Registration::init();
		}
		if ( $woo && ! empty( $otp['checkout'] ) ) {
			Woo\Checkout_Otp::init();
			Woo\Checkout_Block::init();
		}
		$rest = ! empty( $otp['login'] ) || ! empty( $otp['register_wp'] ) || ! empty( $otp['register_wc'] ) || ! empty( $otp['checkout'] );
		if ( $rest ) {
			Otp\Rest::init();
		}

		do_action( 'textlk_loaded' );
	}

	public static function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}
}
