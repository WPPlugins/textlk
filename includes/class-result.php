<?php
/**
 * Immutable outcome of a send / API call.
 *
 * @package TextLK
 */

namespace TextLK;

defined( 'ABSPATH' ) || exit;

final class Result {

	/** @var bool */
	public $ok;

	/** @var string */
	public $message;

	/** @var string */
	public $code;

	/** @var int */
	public $http_status;

	/** @var array */
	public $data;

	/** @var string Channel that produced this result (sms, whatsapp…). */
	public $channel = '';

	private function __construct( bool $ok, string $message, string $code, int $http_status, array $data ) {
		$this->ok          = $ok;
		$this->message     = $message;
		$this->code        = $code;
		$this->http_status = $http_status;
		$this->data        = $data;
	}

	public static function ok( string $message = '', array $data = array() ): self {
		return new self( true, $message, 'ok', 200, $data );
	}

	public static function fail( string $message, string $code = 'error', int $http_status = 0 ): self {
		return new self( false, $message, $code, $http_status, array() );
	}

	public function with_channel( string $channel ): self {
		$clone          = clone $this;
		$clone->channel = $channel;
		return $clone;
	}
}
