<?php
namespace AcademyChatgpt\Classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
use AcademyChatgpt\Exceptions\{ EmptyUrlException, ReqFailedException };
class Http {
	const METHOD_GET    = 'GET';
	const METHOD_POST   = 'POST';
	const METHOD_PUT    = 'PUT';
	const METHOD_PATCH  = 'PATCH';
	const METHOD_DELETE = 'DELETE';

	protected array $allowed_http_verb = [
		self::METHOD_GET,
		self::METHOD_POST,
		self::METHOD_PUT,
		self::METHOD_PATCH,
		self::METHOD_DELETE,
	];

	protected string $url;
	protected string $method      = self::METHOD_POST;
	protected bool $blocking      = true;
	protected string $httpversion = '1.0';
	protected array $payload      = [];
	protected array $headers      = [];
	protected array $cookies      = [];
	protected ?string $user_agent = null;
	protected int $redirection    = 0;
	protected int $timeout        = MINUTE_IN_SECONDS;
	protected ?MultipartFormData $multipart_form_data = null;
	/** @var callable|null */
	protected $on_progress = null;

	public function __construct( string $url = '' ) {
		$this->url = $url;
	}

	public static function request( string $url ): Http {
		return new self( $url );
	}

	public function get( string $path = '' ): HttpResponse {
		return $this->make( $path, self::METHOD_GET );
	}

	public function post( string $path = '' ): HttpResponse {
		return $this->make( $path, self::METHOD_POST );
	}

	public function set_payload( array $data ): self {
		$this->payload = $data;

		return $this;
	}
	public function set_multipart_form_data( array $data ): self {
		$this->multipart_form_data = new MultipartFormData( $data );

		return $this;
	}

	public function set_headers( array $headers ): self {
		$this->headers = array_merge( $this->headers, $headers );

		return $this;
	}

	public function set_timeout( int $seconds ): self {
		$this->timeout = $seconds;

		return $this;
	}

	/**
	 * Called each time part of the response body arrives, while the request is still running.
	 */
	public function set_on_progress( ?callable $callback ): self {
		$this->on_progress = $callback;

		return $this;
	}

	public function set_user_agent( string $user_agent ): self {
		$this->user_agent = $user_agent;

		return $this;
	}

	public function make( string $path = '', ?string $method = null ): HttpResponse {
		if ( empty( $this->url . $path ) ) {
			throw new EmptyUrlException( esc_html__( 'URL is empty', 'academy' ) );
		}

		if ( $method && in_array( strtoupper( $method ), $this->allowed_http_verb, true ) ) {
			$this->method = strtoupper( $method );
		}

		$args = [
			'redirection' => $this->redirection,
			'method'      => $this->method,
			'timeout'     => $this->timeout,
			'blocking'    => $this->blocking,
			'httpversion' => $this->httpversion,
		];

		if ( ! empty( $this->user_agent ) ) {
			$args['user-agent'] = $this->user_agent;
		}

		if ( ! empty( $this->headers ) ) {
			$args['headers'] = $this->headers;
		}

		if ( ! empty( $this->cookies ) ) {
			$args['cookies'] = $this->cookies;
		}

		if ( ! empty( $this->payload ) ) {
			$args['body'] = trim( wp_json_encode( $this->payload ) );
		}
		if ( ! is_null( $this->multipart_form_data ) ) {
			$args['body'] = $this->multipart_form_data->body;
			$args['headers'] = array_merge( $args['headers'] ?? [], $this->multipart_form_data->headers );
		}
		$curl_ticker = $this->on_progress ? $this->curl_ticker( $this->on_progress ) : null;
		if ( $this->on_progress ) {
			// Fires for each chunk of the response body as it arrives (streamed answers).
			add_action( 'requests-request.progress', $this->on_progress );
			// Fires about once a second even while nothing arrives (an image being drawn).
			add_action( 'http_api_curl', $curl_ticker );
		}
		try {
			$response = wp_remote_request( $this->url . $path, $args );
		} finally {
			if ( $this->on_progress ) {
				remove_action( 'requests-request.progress', $this->on_progress );
				remove_action( 'http_api_curl', $curl_ticker );
			}
		}

		if ( is_wp_error( $response ) ) {
			throw new ReqFailedException( esc_html__( 'Request failed.', 'academy' ) );
		}

		return new HttpResponse( $response );
	}

	/**
	 * An `http_api_curl` callback that makes curl call `$callback` about once a
	 * second for the whole transfer. curl only reports progress when asked to;
	 * without this, an image model that sends nothing until the image is done
	 * leaves no chance to keep the browser's connection alive.
	 */
	protected function curl_ticker( callable $callback ): callable {
		return static function ( $handle ) use ( $callback ) {
			// PHP 8.2 added CURLOPT_XFERINFOFUNCTION; older versions only have the PROGRESSFUNCTION form.
			$option = defined( 'CURLOPT_XFERINFOFUNCTION' ) ? CURLOPT_XFERINFOFUNCTION : CURLOPT_PROGRESSFUNCTION;
			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_setopt -- http_api_curl hands us WordPress's own curl handle to configure.
			curl_setopt( $handle, CURLOPT_NOPROGRESS, false );
			curl_setopt(
				$handle,
				$option,
				static function () use ( $callback ) {
					$callback();
					return 0; // Anything else would abort the transfer.
				}
			);
			// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_setopt
		};
	}
}
