<?php
/**
 * WordPress miss-path page-cache orchestration.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

use BasilCache\Rules\RuleRepository;
use BasilCache\Rules\RuleResolver;
use BasilCache\Rules\WordPressMatchContextFactory;
use Throwable;

/**
 * Resolves an eligible request and starts final HTML capture.
 */
final class PageCacheController {
	/**
	 * Impossible marker returned when sanitization would alter request bytes.
	 */
	private const INVALID_SERVER_VALUE = "\0!";

	/**
	 * Active capture retained for the output-handler lifetime.
	 *
	 * @var ResponseCapture|null
	 */
	private ?ResponseCapture $capture = null;

	/**
	 * Create the miss-path controller.
	 *
	 * @param RequestEligibility           $requests  Early request gate.
	 * @param WordPressContextEligibility  $wordpress WordPress context gate.
	 * @param WordPressMatchContextFactory $contexts  Rule context factory.
	 * @param RuleRepository               $rules     Stored rules.
	 * @param RuleResolver                 $resolver  Rule cascade resolver.
	 * @param CacheKey                     $keys      Cache key builder.
	 * @param CacheStorage                 $storage   Owned cache storage.
	 * @param ResponseEligibility          $responses Final response gate.
	 */
	public function __construct(
		private readonly RequestEligibility $requests,
		private readonly WordPressContextEligibility $wordpress,
		private readonly WordPressMatchContextFactory $contexts,
		private readonly RuleRepository $rules,
		private readonly RuleResolver $resolver,
		private readonly CacheKey $keys,
		private readonly CacheStorage $storage,
		private readonly ResponseEligibility $responses
	) {
	}

	/**
	 * Register the post-query capture boundary.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_capture' ), 0 );
	}

	/**
	 * Start capture only after every request and rule gate passes.
	 */
	public function maybe_capture(): void {
		$facts = $this->request_facts();
		if ( null === $facts || ! $this->storage->is_ready() ) {
			return;
		}

		if (
			! $this->requests->can_generate(
				$facts['method'],
				$facts['query'],
				$facts['request_host'],
				$facts['site_host'],
				$facts['authorization'],
				$facts['cookie']
			)
			|| ! $this->wordpress->allows( $this->wordpress->current_state() )
		) {
			return;
		}

		$context = $this->contexts->create();
		if ( null === $context ) {
			return;
		}

		try {
			$decision = $this->resolver->resolve( $this->rules->all(), $context );
			if ( 'cache' !== $decision->action ) {
				return;
			}

			$key           = $this->keys->build(
				$facts['scheme'],
				$facts['site_host'],
				$context->path
			);
			$this->capture = new ResponseCapture(
				$this->storage,
				$this->responses,
				$decision,
				$key
			);
			$this->capture->start();
		} catch ( Throwable ) {
			return;
		}
	}

	/**
	 * Read only the exact unslashed server fields needed by the cache gate.
	 *
	 * @return array{
	 *   method: string,
	 *   query: string,
	 *   request_host: string,
	 *   site_host: string,
	 *   scheme: string,
	 *   authorization: string|null,
	 *   cookie: string|null
	 * }|null
	 */
	private function request_facts(): ?array {
		$home = get_option( 'home' );
		if ( ! is_string( $home ) ) {
			return null;
		}

		$scheme         = wp_parse_url( $home, PHP_URL_SCHEME );
		$host           = wp_parse_url( $home, PHP_URL_HOST );
		$port           = wp_parse_url( $home, PHP_URL_PORT );
		$method         = $this->server_value( 'REQUEST_METHOD' );
		$request_host   = $this->server_value( 'HTTP_HOST' );
		$request_scheme = $this->request_scheme(
			$this->server_value( 'HTTPS' ),
			$this->server_value( 'SERVER_PORT' )
		);
		if (
			! is_string( $scheme )
			|| ! is_string( $host )
			|| null === $method
			|| null === $request_host
			|| null === $request_scheme
		) {
			return null;
		}

		$scheme = strtolower( $scheme );
		if ( $request_scheme !== $scheme ) {
			return null;
		}

		if ( str_contains( $host, ':' ) && ! str_starts_with( $host, '[' ) ) {
			$host = '[' . $host . ']';
		}

		$site_host = strtolower( $host ) . ( is_int( $port ) ? ':' . $port : '' );
		$query     = $this->server_value( 'QUERY_STRING' ) ?? '';
		$auth      = $this->server_value( 'HTTP_AUTHORIZATION' )
			?? $this->server_value( 'REDIRECT_HTTP_AUTHORIZATION' );

		return array(
			'method'        => $method,
			'query'         => $query,
			'request_host'  => $request_host,
			'site_host'     => $site_host,
			'scheme'        => $scheme,
			'authorization' => $auth,
			'cookie'        => $this->server_value( 'HTTP_COOKIE' ),
		);
	}

	/**
	 * Read and unslash one scalar server field without normalizing security bytes.
	 *
	 * @param string $name Server field name.
	 */
	private function server_value( string $name ): ?string {
		if ( ! isset( $_SERVER[ $name ] ) || ! is_string( $_SERVER[ $name ] ) ) {
			return null;
		}

		$sanitized = sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) );

		return hash_equals( wp_unslash( $_SERVER[ $name ] ), $sanitized )
			? $sanitized
			: self::INVALID_SERVER_VALUE;
	}

	/**
	 * Resolve transport using the same exact server indicators as the drop-in.
	 *
	 * @param string|null $https HTTPS server indicator.
	 * @param string|null $port  Server port.
	 */
	private function request_scheme( ?string $https, ?string $port ): ?string {
		if ( self::INVALID_SERVER_VALUE === $https || self::INVALID_SERVER_VALUE === $port ) {
			return null;
		}
		if (
			null !== $port
			&& (
				! ctype_digit( $port )
				|| 1 > (int) $port
				|| 65535 < (int) $port
			)
		) {
			return null;
		}

		return (
			'on' === strtolower( $https ?? '' )
			|| '1' === $https
			|| '443' === $port
		) ? 'https' : 'http';
	}
}
