<?php
/**
 * Routes a Message to one or more channels according to the delivery strategy.
 *
 * Strategies:
 *   sms           SMS only (default).
 *   whatsapp      WhatsApp only.
 *   both          Send on every ready channel.
 *   whatsapp_sms  WhatsApp first, fall back to SMS if it fails.
 *
 * Only strategies whose channels are registered and ready are offered in the UI,
 * so today merchants see SMS only; adding a WhatsApp channel lights up the rest.
 *
 * @package TextLK
 */

namespace TextLK;

use TextLK\Channels\Channel;
use TextLK\Channels\Sms_Channel;

defined( 'ABSPATH' ) || exit;

final class Messenger {

	/** @var Channel[]|null */
	private static $channels = null;

	/** @return Channel[] keyed by id. */
	public static function channels(): array {
		if ( null === self::$channels ) {
			$channels       = apply_filters( 'textlk_channels', array( 'sms' => new Sms_Channel() ) );
			self::$channels = array_filter(
				is_array( $channels ) ? $channels : array(),
				static function ( $c ) {
					return $c instanceof Channel;
				}
			);
		}
		return self::$channels;
	}

	public static function channel( string $id ): ?Channel {
		$channels = self::channels();
		return isset( $channels[ $id ] ) ? $channels[ $id ] : null;
	}

	/** Strategies available with the channels currently registered. */
	public static function strategies(): array {
		$out = array( 'sms' => __( 'SMS', 'textlk' ) );
		if ( self::channel( 'whatsapp' ) ) {
			$out['whatsapp']     = __( 'WhatsApp', 'textlk' );
			$out['both']         = __( 'WhatsApp and SMS', 'textlk' );
			$out['whatsapp_sms'] = __( 'WhatsApp, fall back to SMS', 'textlk' );
		}
		return $out;
	}

	public static function is_ready(): bool {
		foreach ( self::plan( (string) Settings::get( 'channel', 'sms' ) ) as $ids ) {
			foreach ( $ids as $id ) {
				$c = self::channel( $id );
				if ( $c && $c->is_ready() ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Deliver a message. Large recipient lists are split into channel-sized batches.
	 * Returns the first failure, or the last success.
	 */
	public static function send( Message $message ): Result {
		$strategy = (string) apply_filters( 'textlk_channel_strategy', Settings::get( 'channel', 'sms' ), $message );
		$message  = apply_filters( 'textlk_before_send', $message );

		if ( ! $message instanceof Message || array() === $message->to || '' === trim( $message->text ) ) {
			return Result::fail( __( 'Nothing to send.', 'textlk' ), 'empty' );
		}

		$final = Result::fail( __( 'No messaging channel is ready.', 'textlk' ), 'not_ready' );

		// Each step is a list of channels sent in parallel; a later step runs only if the previous one failed.
		foreach ( self::plan( $strategy ) as $step ) {
			$step_ok = false;
			foreach ( $step as $id ) {
				$channel = self::channel( $id );
				if ( ! $channel || ! $channel->is_ready() ) {
					continue;
				}
				$result  = self::send_batched( $channel, $message );
				$final   = $result;
				$step_ok = $step_ok || $result->ok;
			}
			if ( $step_ok ) {
				break;
			}
		}

		if ( 'not_ready' === $final->code ) {
			Logger::log( $message, $final ); // Nothing was attempted; still record it.
		}

		do_action( 'textlk_after_send', $final, $message );
		return $final;
	}

	/** @return string[][] Ordered steps of channel ids. */
	private static function plan( string $strategy ): array {
		switch ( $strategy ) {
			case 'whatsapp':
				return array( array( 'whatsapp' ) );
			case 'both':
				return array( array( 'whatsapp', 'sms' ) );
			case 'whatsapp_sms':
				return array( array( 'whatsapp' ), array( 'sms' ) );
			default:
				return array( array( 'sms' ) );
		}
	}

	private static function send_batched( Channel $channel, Message $message ): Result {
		$size   = max( 1, $channel->batch_size() );
		$result = Result::fail( __( 'No valid recipients.', 'textlk' ), 'no_recipients' );
		$failed = null;

		foreach ( array_chunk( $message->to, $size ) as $chunk ) {
			$part     = clone $message;
			$part->to = $chunk;
			$result   = $channel->send( $part )->with_channel( $channel->id() );
			Logger::log( $part, $result );
			if ( ! $result->ok && null === $failed ) {
				$failed = $result;
			}
		}

		return $failed ? $failed : $result;
	}
}
