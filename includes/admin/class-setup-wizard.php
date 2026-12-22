<?php
/**
 * Setup guide: connect, send a test, pick what to turn on. Four short steps on the plugin's own page (tab=setup).
 * Never opens by itself: linked from the "not connected yet" notice on the Plugins screen and from the checklist.
 *
 * @package TextLK
 */

namespace TextLK\Admin;

use TextLK\Phone;
use TextLK\Request;
use TextLK\Settings;

defined( 'ABSPATH' ) || exit;

final class Setup_Wizard {

	/** Order statuses offered in the guide (the rest stay on the WooCommerce tab). */
	public const STATUSES = array( 'processing', 'completed', 'on-hold', 'cancelled' );

	public static function init(): void {
		add_action( 'admin_post_textlk_wizard', array( __CLASS__, 'save' ) );
	}


	/** @return array<string,string> step => label */
	public static function steps(): array {
		return array(
			'connect'  => __( 'Connect', 'textlk' ),
			'test'     => __( 'Test', 'textlk' ),
			'features' => __( 'Choose features', 'textlk' ),
			'done'     => __( 'Done', 'textlk' ),
		);
	}

	public static function current_step(): string {
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : 'connect'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! array_key_exists( $step, self::steps() ) ) {
			$step = 'connect';
		}
		// Later steps need a working connection.
		if ( 'connect' !== $step && ! Settings::has_api_key() ) {
			$step = 'connect';
		}
		return $step;
	}

	public static function url( string $step ): string {
		return Admin::url( 'setup', array( 'step' => $step ) );
	}

	private static function go( string $step ): void {
		wp_safe_redirect( self::url( $step ) );
		exit;
	}

	public static function save(): void {
		$step = Request::key( 'step' );
		Admin::guard( 'textlk_wizard_' . $step );

		switch ( $step ) {
			case 'connect':
				$settings              = Settings::all();
				$sender                = Admin::clean_sender( Request::text( 'sender_id' ) );
				$settings['sender_id'] = $sender;
				Settings::update( $settings );

				$token = trim( Request::text( 'api_key' ) );
				if ( ! Settings::api_key_from_constant() && '' !== $token ) {
					$error = Admin::connect_token( $token );
					if ( '' !== $error ) {
						/* translators: %s: API error */
						Admin::flash( sprintf( __( 'Text.lk did not accept that API token: %s', 'textlk' ), $error ), 'error' );
						self::go( 'connect' );
					}
				}
				if ( ! Settings::has_api_key() ) {
					Admin::flash( __( 'Paste your API token to continue.', 'textlk' ), 'error' );
					self::go( 'connect' );
				}
				if ( '' === $sender ) {
					Admin::flash( __( 'Add your sender ID to continue.', 'textlk' ), 'error' );
					self::go( 'connect' );
				}
				self::go( 'test' );
				break;

			case 'test':
				$phone = Phone::normalize( Request::text( 'test_phone' ) );
				if ( ! $phone ) {
					Admin::flash( __( 'Enter a valid mobile number for the test.', 'textlk' ), 'error' );
					self::go( 'test' );
				}
				$result = Admin::send_test( $phone );
				if ( ! $result->ok ) {
					/* translators: %s: error */
					Admin::flash( sprintf( __( 'The test did not send: %s', 'textlk' ), $result->message ), 'error' );
					self::go( 'test' );
				}
				update_user_meta( get_current_user_id(), 'textlk_test_phone', $phone );
				/* translators: %s: phone number */
				Admin::flash( sprintf( __( 'Test SMS sent to %s. It should arrive within a minute.', 'textlk' ), Phone::pretty( $phone ) ) );
				self::go( 'features' );
				break;

			case 'features':
				$settings = Settings::all();
				if ( class_exists( 'WooCommerce' ) ) {
					$on = Request::bool_map( 'status' );
					foreach ( self::STATUSES as $slug ) {
						$settings['woo']['statuses'][ $slug ] = ! empty( $on[ $slug ] );
					}
					$settings['woo']['admin_new_order'] = Request::bool( 'admin_new_order' );
					$phones                             = Request::text( 'admin_phones' );
					if ( $settings['woo']['admin_new_order'] && '' === trim( $phones ) ) {
						$settings['woo']['admin_new_order'] = false;
						Admin::flash( __( 'New-order alerts stay off until you add a number to send them to.', 'textlk' ), 'error' );
					}
					$settings['woo']['admin_phones'] = $phones;
					$settings['otp']['checkout']     = Request::bool( 'checkout' );
				}
				Settings::update( $settings );
				update_option( 'textlk_setup_done', 1, false );
				self::go( 'done' );
				break;

			default:
				self::go( 'connect' );
		}
	}
}
