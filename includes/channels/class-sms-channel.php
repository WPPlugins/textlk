<?php
/**
 * Text.lk SMS channel.
 *
 * @package TextLK
 */

namespace TextLK\Channels;

use TextLK\Api_Client;
use TextLK\Message;
use TextLK\Result;
use TextLK\Settings;

defined( 'ABSPATH' ) || exit;

final class Sms_Channel implements Channel {

	public function id(): string {
		return 'sms';
	}

	public function label(): string {
		return __( 'SMS', 'textlk' );
	}

	public function is_ready(): bool {
		return Settings::has_api_key() && '' !== (string) Settings::get( 'sender_id', '' );
	}

	public function batch_size(): int {
		return (int) apply_filters( 'textlk_sms_batch_size', 500 );
	}

	public function send( Message $message ): Result {
		if ( ! $this->is_ready() ) {
			return Result::fail( __( 'SMS is not configured: add your API token and sender ID.', 'textlk' ), 'not_ready' );
		}
		if ( array() === $message->to ) {
			return Result::fail( __( 'No valid recipients.', 'textlk' ), 'no_recipients' );
		}

		$client = new Api_Client();
		return $client->send_message(
			implode( ',', $message->to ),
			$message->text,
			'' !== $message->sender ? $message->sender : (string) Settings::get( 'sender_id' ),
			'plain' // Text.lk switches to unicode automatically for Sinhala/Tamil.
		);
	}
}
