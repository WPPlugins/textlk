<?php
/**
 * Bulk sending from the admin "Send SMS" screen.
 *
 * With Action Scheduler (WooCommerce) the list is split into batches that are
 * sent in the background, so the admin request returns immediately and no
 * PHP time limit is touched. Without it, small lists are sent inline.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Bulk {

	public const JOB                 = 'textlk_send_bulk_batch';
	public const BATCH               = 200;
	public const INLINE_MAX          = 500; // Max recipients sent inline when no queue is available.
	public const INLINE_MAX_PERSONAL = 50; // Personal messages go one by one, so fewer fit in one request.

	/** Placeholders filled per recipient from their account. */
	public const PERSONAL = array( 'first_name', 'last_name' );

	public static function init(): void {
		add_action( self::JOB, array( __CLASS__, 'run_batch' ), 10, 3 );
	}

	public static function can_queue(): bool {
		return function_exists( 'as_enqueue_async_action' );
	}

	/** Does the message use [first_name] or another per-recipient placeholder? */
	public static function is_personal( string $text ): bool {
		foreach ( self::PERSONAL as $key ) {
			if ( false !== strpos( $text, '[' . $key . ']' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Name of the account that owns a number, or empty strings for a number with no account.
	 *
	 * @return array{first_name:string,last_name:string}
	 */
	public static function name_for( string $phone ): array {
		$out  = array(
			'first_name' => '',
			'last_name'  => '',
		);
		$user = Phone_Index::owner( $phone );
		if ( $user ) {
			foreach ( array_keys( $out ) as $key ) {
				$value       = trim( (string) get_user_meta( $user, $key, true ) );
				$out[ $key ] = '' !== $value ? $value : trim( (string) get_user_meta( $user, 'billing_' . $key, true ) );
			}
		}
		return (array) apply_filters( 'textlk_bulk_recipient_name', $out, $phone, $user );
	}

	/**
	 * The message for one recipient. A missing first name becomes $fallback (e.g. "there", so "Hi [first_name]" reads "Hi there");
	 * a missing last name is dropped along with the extra space.
	 */
	public static function personalise( string $text, string $phone, string $fallback ): string {
		$name = self::name_for( $phone );
		if ( '' === $name['first_name'] ) {
			$name['first_name'] = $fallback;
		}
		foreach ( $name as $key => $value ) {
			if ( '' === $value ) {
				// "Hi [first_name], …" becomes "Hi, …", not "Hi , …".
				$text = (string) preg_replace( '/[ \t]*\[' . $key . '\]/', '', $text );
			}
		}
		return Template::render( $text, $name );
	}

	/**
	 * Send or queue a message to many numbers.
	 *
	 * @param string[] $numbers  Normalised numbers.
	 * @param string   $text     Message (shop placeholders already filled in).
	 * @param string   $fallback Used for [first_name] when a number has no account.
	 * @return Result ok + data['queued'] when queued.
	 */
	public static function dispatch( array $numbers, string $text, string $fallback = '' ): Result {
		$personal = self::is_personal( $text );
		if ( self::can_queue() ) {
			foreach ( array_chunk( $numbers, self::BATCH ) as $chunk ) {
				Queue::push( self::JOB, array( implode( ',', $chunk ), $text, $fallback ) );
			}
			return Result::ok( '', array( 'queued' => true ) );
		}

		$max = $personal ? self::INLINE_MAX_PERSONAL : self::INLINE_MAX;
		if ( count( $numbers ) > $max ) {
			/* translators: %d: maximum recipients */
			return Result::fail( sprintf( __( 'Without WooCommerce (Action Scheduler) you can send to at most %d numbers at once.', 'textlk' ), $max ), 'too_many' );
		}
		return self::send_now( $numbers, $text, $fallback );
	}

	/**
	 * One message to the whole list, or, when it uses names, one per number.
	 *
	 * @param string[] $numbers Numbers.
	 */
	private static function send_now( array $numbers, string $text, string $fallback ): Result {
		if ( ! self::is_personal( $text ) ) {
			return Messenger::send( new Message( $numbers, $text, Message::TYPE_CAMPAIGN ) );
		}
		$sent  = 0;
		$error = '';
		foreach ( $numbers as $phone ) {
			$result = Messenger::send( new Message( $phone, self::personalise( $text, $phone, $fallback ), Message::TYPE_CAMPAIGN ) );
			if ( $result->ok ) {
				++$sent;
			} elseif ( '' === $error ) {
				$error = $result->message;
			}
		}
		if ( 0 === $sent ) {
			return Result::fail( $error, 'send_failed' );
		}
		return Result::ok(
			'',
			array(
				'sent'   => $sent,
				'failed' => count( $numbers ) - $sent,
			)
		);
	}

	/**
	 * Job: send one batch.
	 *
	 * @param string $numbers  Comma-separated normalised numbers.
	 * @param string $text     Message.
	 * @param string $fallback Word for a missing first name.
	 */
	public static function run_batch( $numbers, $text, $fallback = '' ): void {
		$list = array_filter( explode( ',', (string) $numbers ) );
		if ( $list && '' !== trim( (string) $text ) ) {
			self::send_now( $list, (string) $text, (string) $fallback );
		}
	}
}
