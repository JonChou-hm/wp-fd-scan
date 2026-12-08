<?php
/**
 * Final WordPress HTML response capture.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

use BasilCache\Rules\CacheDecision;
use Closure;
use Throwable;

/**
 * Captures final output without changing the visitor response.
 */
final class ResponseCapture {

	/**
	 * Final template response bytes.
	 *
	 * @var string
	 */
	private string $html = '';

	/**
	 * Whether the response exceeded the storage bound.
	 *
	 * @var bool
	 */
	private bool $overflowed = false;

	/**
	 * Whether this capture has started.
	 *
	 * @var bool
	 */
	private bool $started = false;

	/**
	 * Whether the final output phase has supplied the complete response body.
	 *
	 * @var bool
	 */
	private bool $finalized = false;

	/**
	 * Whether final publication has already been attempted.
	 *
	 * @var bool
	 */
	private bool $publication_attempted = false;

	/**
	 * Create a response capture.
	 *
	 * @param CacheStorage        $storage     Owned cache storage.
	 * @param ResponseEligibility $eligibility Response safety gate.
	 * @param CacheDecision       $decision    Winning cache decision.
	 * @param string              $key_digest  Canonical request cache key.
	 * @param Closure|null        $clock       Optional Unix-time source.
	 * @param Closure|null        $response    Optional final response state source.
	 * @phpstan-param Closure(): int|null $clock
	 * @phpstan-param Closure(): array{status: int|false, headers: list<string>}|null $response
	 */
	public function __construct(
		private readonly CacheStorage $storage,
		private readonly ResponseEligibility $eligibility,
		private readonly CacheDecision $decision,
		private readonly string $key_digest,
		private readonly ?Closure $clock = null,
		private readonly ?Closure $response = null
	) {
	}

	/**
	 * Subscribe once without opening a buffer or overriding core's streaming opt-out.
	 */
	public function start(): bool {
		if (
			$this->started
			|| ! function_exists( 'wp_start_template_enhancement_output_buffer' )
			|| ! $this->storage->is_ready()
		) {
			return false;
		}

		add_action(
			'wp_finalized_template_enhancement_output_buffer',
			array( $this, 'capture_final_output' )
		);
		$this->started = true;
		if (
			null === $this->response
			&& array_key_exists( 'basil_cache_response_state_v1', $GLOBALS )
		) {
			$GLOBALS['basil_cache_response_publisher_v1'] = array(
				$this,
				'publish_after_headers',
			);
		}

		return $this->started;
	}

	/**
	 * Observe core's finalized template without printing or manipulating buffers.
	 *
	 * Core does not fire this action for discarded buffers or streaming opt-outs.
	 * Headers are still mutable here; publication also requires the drop-in's
	 * immutable outgoing-header snapshot, which may arrive after this action.
	 *
	 * @param string $html Complete template output after core enhancement filters.
	 */
	public function capture_final_output( string $html ): void {
		if ( ! $this->started || $this->finalized ) {
			return;
		}

		remove_action(
			'wp_finalized_template_enhancement_output_buffer',
			array( $this, 'capture_final_output' )
		);
		$this->overflowed = ResponseEligibility::MAX_BODY_BYTES < strlen( $html );
		$this->html       = $this->overflowed ? '' : $html;
		$this->finalized  = true;
		$this->publish();
	}

	/**
	 * Publish after PHP exposes immutable headers later than the final body phase.
	 */
	public function publish_after_headers(): void {
		if ( $this->finalized ) {
			$this->publish();
		}
	}

	/**
	 * Validate final response state and publish without surfacing failures.
	 */
	private function publish(): void {
		if ( $this->publication_attempted ) {
			return;
		}

		if (
			$this->overflowed
			|| 'cache' !== $this->decision->action
			|| null === $this->decision->rule_id
			|| null === $this->decision->browser_ttl
		) {
			$this->publication_attempted = true;
			$this->remove_publisher();
			return;
		}

		$response_state = $this->response_state();
		if ( null === $response_state ) {
			return;
		}
		$this->publication_attempted = true;
		$this->remove_publisher();

		$status_code = $response_state['status'];
		$headers     = $response_state['headers'];

		if ( false === $status_code ) {
			$status_code = 200;
		} elseif ( ! is_int( $status_code ) ) {
			return;
		}

		$content_type = $this->content_type( $headers );
		if (
			null === $content_type
			|| ! $this->eligibility->allows(
				$status_code,
				$content_type,
				$headers,
				strlen( $this->html )
			)
		) {
			return;
		}

		try {
			$created_at = null === $this->clock ? time() : ( $this->clock )();
			$expires_at = null === $this->decision->server_ttl
				? null
				: $created_at + $this->decision->server_ttl;
			$entry      = new CacheEntry(
				$this->key_digest,
				$created_at,
				$expires_at,
				$this->decision->browser_ttl,
				$content_type,
				'"' . hash( 'sha256', $this->html ) . '"',
				$this->decision->rule_id,
				$this->html
			);
			$this->storage->write( $entry );
		} catch ( Throwable ) {
			return;
		}
	}

	/**
	 * Remove only this capture's global callback target.
	 */
	private function remove_publisher(): void {
		$publisher = $GLOBALS['basil_cache_response_publisher_v1'] ?? null;
		if (
			is_array( $publisher )
			&& isset( $publisher[0], $publisher[1] )
			&& $this === $publisher[0]
			&& 'publish_after_headers' === $publisher[1]
		) {
			unset( $GLOBALS['basil_cache_response_publisher_v1'] );
		}
	}

	/**
	 * Read and validate the final response facts supplied by the drop-in or a test seam.
	 *
	 * The drop-in callback runs while PHP still exposes the immutable outgoing headers.
	 * A missing or replaced callback leaves no usable state and therefore fails open.
	 *
	 * @return array{status: int|false, headers: list<string>}|null
	 */
	private function response_state(): ?array {
		$state = null === $this->response
			? ( $GLOBALS['basil_cache_response_state_v1'] ?? null )
			: ( $this->response )();
		if (
			! is_array( $state )
			|| array( 'status', 'headers' ) !== array_keys( $state )
			|| ( ! is_int( $state['status'] ) && false !== $state['status'] )
			|| ! is_array( $state['headers'] )
			|| ! array_is_list( $state['headers'] )
		) {
			return null;
		}

		foreach ( $state['headers'] as $header ) {
			if ( ! is_string( $header ) ) {
				return null;
			}
		}

		return $state;
	}

	/**
	 * Extract the final Content-Type response header.
	 *
	 * @param array $headers Response header lines.
	 * @phpstan-param list<string> $headers
	 */
	private function content_type( array $headers ): ?string {
		$content_type = null;
		foreach ( $headers as $header ) {
			$separator = strpos( $header, ':' );
			if ( false === $separator ) {
				continue;
			}

			if ( 'content-type' === strtolower( trim( substr( $header, 0, $separator ) ) ) ) {
				$content_type = trim( substr( $header, $separator + 1 ) );
			}
		}

		return $content_type;
	}
}
