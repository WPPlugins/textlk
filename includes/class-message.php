<?php
/**
 * A message to deliver, independent of channel.
 *
 * Channels that need structured content (WhatsApp templates outside the 24-hour
 * window) read $template / $variables; text channels read $text.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Message {

	public const TYPE_OTP         = 'otp';
	public const TYPE_TRANSACTION = 'transactional';
	public const TYPE_CAMPAIGN    = 'campaign';
	public const TYPE_TEST        = 'test';

	/** @var string[] Normalised recipient numbers. */
	public $to;

	/** @var string */
	public $text;

	/** @var string One of the TYPE_* constants. */
	public $type;

	/** @var string Optional channel-side template name (e.g. WhatsApp). */
	public $template = '';

	/** @var array Template variables, in order. */
	public $variables = array();

	/** @var array Free-form context for logging / hooks (order_id, purpose…). */
	public $context = array();

	/** @var string Sender ID for this message only; '' uses the channel default. */
	public $sender = '';

	/** @var bool Do not store the text in logs (OTP). */
	public $sensitive = false;

	/**
	 * @param string|string[] $to   Recipient(s), already normalised.
	 * @param string          $text Body.
	 * @param string          $type Message type.
	 */
	public function __construct( $to, string $text, string $type = self::TYPE_TRANSACTION ) {
		$this->to   = array_values( array_unique( array_filter( (array) $to ) ) );
		$this->text = $text;
		$this->type = $type;
	}
}
