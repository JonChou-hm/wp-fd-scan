<?php
/**
 * What the gateway answered.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Status and JSON body of a gateway answer.
 */
final class Gateway_Answer {

	/**
	 * Keeps the answer.
	 *
	 * @param int                  $status HTTP status.
	 * @param array<string, mixed> $body   Decoded JSON, or an empty array.
	 */
	public function __construct(
		public readonly int $status,
		public readonly array $body
	) {}

	/**
	 * Whether the gateway did what was asked.
	 */
	public function ok(): bool {
		return $this->status >= 200 && $this->status < 300;
	}

	/**
	 * The machine-readable reason of a refusal, such as unknown_or_expired.
	 */
	public function reason(): string {
		return is_string( $this->body['reason'] ?? null ) ? $this->body['reason'] : '';
	}

	/**
	 * The gateway's own explanation, as plain text.
	 */
	public function message(): string {
		return is_string( $this->body['message'] ?? null ) ? sanitize_text_field( $this->body['message'] ) : '';
	}
}
