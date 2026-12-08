<?php
/**
 * Successful TagDuck API response carrying an image.
 *
 * @package TagDuck
 */

namespace TagDuck\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable success result of a binary route (`/thumbnail`, `/file`). The body is empty when it was streamed
 * to a file.
 */
final class BinaryResponse {

	/**
	 * Constructor.
	 *
	 * @param int       $status     HTTP status.
	 * @param string    $body       Image bytes ('' when streamed to a file).
	 * @param int       $size       Size of the image in bytes.
	 * @param RateLimit $rate_limit Rate-limit headers (fields may be null).
	 */
	public function __construct(
		public readonly int $status,
		public readonly string $body,
		public readonly int $size,
		public readonly RateLimit $rate_limit
	) {}
}
