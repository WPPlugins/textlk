<?php
/**
 * WooCommerce order SMS notifications.
 *
 * Hooks only record "work to do"; the SMS is sent from an Action Scheduler job,
 * so checkout and admin order updates never wait on the Text.lk API.
 * Works with HPOS and with classic and block checkout. Custom order statuses
 * added by other plugins appear automatically.
 *
 * @package TextLK
 */

namespace TextLK\Woo;

use TextLK\Message;
use TextLK\Messenger;
use TextLK\Phone;
use TextLK\Queue;
use TextLK\Settings;
use TextLK\Template;

defined( 'ABSPATH' ) || exit;

final class Notifications {

	public const JOB_STATUS    = 'textlk_send_order_status';
	public const JOB_NEW_ORDER = 'textlk_send_admin_new_order';
	private const META_LAST    = '_textlk_last_status_sms';

	public static function init(): void {
		$statuses = array_filter( (array) Settings::get( 'woo.statuses', array() ) );
		$admin    = (bool) Settings::get( 'woo.admin_new_order', false );

		// Background job handlers (cheap to register).
		add_action( self::JOB_STATUS, array( __CLASS__, 'send_status' ), 10, 2 );
		add_action( self::JOB_NEW_ORDER, array( __CLASS__, 'send_admin_new_order' ), 10, 1 );

		if ( $statuses ) {
			add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 10, 3 );
		}
		if ( $admin || ! empty( $statuses['pending'] ) ) { // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
			add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_new_order' ), 20, 1 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_new_order' ), 20, 1 );
		}
	}

	/** All order statuses, without the "wc-" prefix: slug => label. */
	public static function statuses(): array {
		$out = array();
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			foreach ( wc_get_order_statuses() as $key => $label ) {
				$slug         = 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;
				$out[ $slug ] = $label;
			}
		}
		unset( $out['checkout-draft'] );
		return $out;
	}

	/**
	 * @param int    $order_id   Order ID.
	 * @param string $old_status Previous status.
	 * @param string $new_status New status.
	 */
	public static function on_status_changed( $order_id, $old_status, $new_status ): void {
		if ( self::status_enabled( (string) $new_status ) ) {
			Queue::push( self::JOB_STATUS, array( (int) $order_id, (string) $new_status ) );
		}
	}

	/**
	 * @param int|\WC_Order $order Order or ID (block checkout passes the object).
	 */
	public static function on_new_order( $order ): void {
		$order_id = is_object( $order ) && method_exists( $order, 'get_id' ) ? (int) $order->get_id() : (int) $order;
		if ( ! $order_id ) {
			return;
		}
		if ( Settings::get( 'woo.admin_new_order', false ) ) {
			Queue::push( self::JOB_NEW_ORDER, array( $order_id ) );
		}
		// Orders are created as "pending" without a status-change event.
		if ( self::status_enabled( 'pending' ) ) {
			Queue::push( self::JOB_STATUS, array( $order_id, 'pending' ) );
		}
	}

	/** Job: notify the customer about a status. */
	public static function send_status( $order_id, $status ): void {
		$order  = wc_get_order( (int) $order_id );
		$status = (string) $status;
		if ( ! $order || ! self::status_enabled( $status ) ) {
			return;
		}

		// Stale job: the order already moved on (e.g. pending → processing within seconds).
		if ( $order->get_status() !== $status ) {
			return;
		}

		// Guard against double events for the same status in a short window.
		$last = $order->get_meta( self::META_LAST );
		if ( is_array( $last ) && isset( $last['status'], $last['time'] ) && $last['status'] === $status && ( time() - (int) $last['time'] ) < 10 * MINUTE_IN_SECONDS ) {
			return;
		}

		$phone = self::customer_phone( $order );
		if ( ! $phone ) {
			$order->add_order_note( __( 'Text.lk: no valid customer phone number, SMS not sent.', 'textlk' ) );
			return;
		}

		$text = Template::render( Settings::template( 'status_' . $status ), self::placeholders( $order ) );
		if ( '' === $text ) {
			return;
		}

		$message          = new Message( $phone, $text, Message::TYPE_TRANSACTION );
		$message->context = array(
			'order'  => $order->get_id(),
			'status' => $status,
		);

		/** Allow last-minute changes or cancellation (return false). */
		$message = apply_filters( 'textlk_order_status_message', $message, $order, $status );
		if ( ! $message instanceof Message ) {
			return;
		}

		$result = Messenger::send( $message );

		$order->update_meta_data(
			self::META_LAST,
			array(
				'status' => $status,
				'time'   => time(),
			)
		);
		$order->add_order_note(
			$result->ok
				/* translators: 1: status label, 2: masked phone */
				? sprintf( __( 'Text.lk: "%1$s" SMS sent to %2$s.', 'textlk' ), wc_get_order_status_name( $status ), Phone::mask( $phone ) )
				/* translators: %s: error message */
				: sprintf( __( 'Text.lk: SMS failed — %s', 'textlk' ), $result->message )
		);
		$order->save();
	}

	/** Job: notify shop admins about a new order. */
	public static function send_admin_new_order( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order || ! Settings::get( 'woo.admin_new_order', false ) ) {
			return;
		}
		if ( $order->get_meta( '_textlk_admin_notified' ) ) {
			return;
		}

		$phones = self::admin_phones();
		if ( ! $phones ) {
			return;
		}

		$message          = new Message( $phones, Template::render( Settings::template( 'admin_new_order' ), self::placeholders( $order ) ), Message::TYPE_TRANSACTION );
		$message->context = array(
			'order' => $order->get_id(),
			'admin' => 1,
		);
		$message->sender  = self::admin_sender();
		if ( '' !== $message->sender ) {
			$message->context['sender'] = $message->sender;
		}

		$result = Messenger::send( $message );
		if ( $result->ok ) {
			$order->update_meta_data( '_textlk_admin_notified', time() );
			$order->save_meta_data();
		}
	}

	public static function status_enabled( string $status ): bool {
		$statuses = (array) Settings::get( 'woo.statuses', array() );
		return ! empty( $statuses[ $status ] );
	}

	/** @return string[] */
	/** Sender ID for shop-team alerts ('' = main sender ID). Filter: textlk_admin_sender_id. */
	public static function admin_sender(): string {
		return (string) apply_filters( 'textlk_admin_sender_id', (string) Settings::get( 'woo.admin_sender', '' ) );
	}

	public static function admin_phones(): array {
		$raw    = (string) Settings::get( 'woo.admin_phones', '' );
		$phones = array();
		foreach ( preg_split( '/[\s,;]+/', $raw ) as $p ) {
			$n = Phone::normalize( (string) $p );
			if ( $n ) {
				$phones[] = $n;
			}
		}
		return array_values( array_unique( $phones ) );
	}

	public static function customer_phone( \WC_Order $order ): ?string {
		$cc  = Phone::calling_code_for_country( (string) $order->get_billing_country() );
		$raw = (string) $order->get_billing_phone();
		if ( '' === $raw && method_exists( $order, 'get_shipping_phone' ) ) {
			$raw = (string) $order->get_shipping_phone();
		}
		return Phone::normalize( $raw, $cc );
	}

	/** Placeholder values for a given order. */
	public static function placeholders( \WC_Order $order ): array {
		$fmt       = get_option( 'date_format' );
		$created   = $order->get_date_created();
		$completed = $order->get_date_completed();

		$vars = array(
			'store_name'           => Template::site_name(),
			'billing_first_name'   => $order->get_billing_first_name(),
			'billing_last_name'    => $order->get_billing_last_name(),
			'billing_phone'        => $order->get_billing_phone(),
			'billing_email'        => $order->get_billing_email(),
			'order_id'             => $order->get_id(),
			'order_number'         => $order->get_order_number(),
			'order_status'         => wc_get_order_status_name( $order->get_status() ),
			'order_currency'       => $order->get_currency(),
			'order_amount'         => wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
			'order_date_created'   => $created ? $created->date_i18n( $fmt ) : '',
			'order_date_completed' => $completed ? $completed->date_i18n( $fmt ) : '',
			'payment_method'       => $order->get_payment_method_title(),
			'shipping_method'      => $order->get_shipping_method(),
			'order_url'            => $order->get_view_order_url(),
		);

		return (array) apply_filters( 'textlk_order_placeholders', $vars, $order );
	}

	/** Placeholder names for the settings screen. */
	public static function placeholder_names(): array {
		return array( 'store_name', 'billing_first_name', 'billing_last_name', 'billing_phone', 'order_number', 'order_id', 'order_status', 'order_currency', 'order_amount', 'order_date_created', 'order_date_completed', 'payment_method', 'shipping_method', 'order_url' );
	}
}
