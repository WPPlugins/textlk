<?php
/**
 * Contract for a delivery channel (SMS today; WhatsApp, Viber… later).
 *
 * Register extra channels with the `textlk_channels` filter:
 *
 *     add_filter( 'textlk_channels', function ( $channels ) {
 *         $channels['whatsapp'] = new My_WhatsApp_Channel();
 *         return $channels;
 *     } );
 *
 * @package TextLK
 */

namespace TextLK\Channels;

use TextLK\Message;
use TextLK\Result;

defined( 'ABSPATH' ) || exit;

interface Channel {

	/** Machine id, e.g. "sms". */
	public function id(): string;

	/** Human label for settings screens. */
	public function label(): string;

	/** Configured and usable right now (token present, sender set…). */
	public function is_ready(): bool;

	/** Max recipients accepted in one API call. */
	public function batch_size(): int;

	/** Deliver to every recipient in $message->to (≤ batch_size()). */
	public function send( Message $message ): Result;
}
