<?php
namespace AcademyChatgpt\Platforms\Chatgpt\Models\Abstracts;

use AcademyChatgpt\Classes\{ Http, HttpResponse };
use AcademyChatgpt\Exceptions\InvalidResponseException;
use AcademyChatgpt\Platforms\Chatgpt\Prompts\Abstracts\Prompt;
use AcademyChatgpt\Interfaces\ExpectsJson;
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
abstract class Model {
	public string $name;
	public string $api;
	public string $base_url;
	public Http $http;
	public Prompt $prompt;
	public $content;

	public function __construct( string $api, Prompt $prompt, string $name = '' ) {
		if ( '' !== $name ) {
			$this->name = $name;
		}
		$this->http   = Http::request( $this->base_url );
		$this->api    = $api;
		$this->prompt = $prompt;
	}
	abstract public function headers(): array;

	abstract public function payload(): array;

	/**
	 * Runs `$callback` each time part of the answer arrives (only useful when the model streams).
	 */
	public function on_progress( callable $callback ): self {
		$this->http->set_on_progress( $callback );

		return $this;
	}

	public function request(): HttpResponse {
		$this->http->set_headers( $this->headers() );
		$this->http->set_payload( $this->payload() );

		$res           = $this->http->post();
		$this->content = $this->content_from( $res );
		if ( $this->prompt instanceof ExpectsJson ) {
			preg_match( '|\{.*\}|s', $this->content, $matches );
			if ( ! isset( $matches[0] ) ) {
				throw new InvalidResponseException( esc_html( $this->content ) );
			}
			$this->content = json_decode( $matches[0], true );
			$this->content = json_last_error() === JSON_ERROR_NONE ? $this->content : [];
		}
		$this->content = $this->prompt->format_response( $this->content );

		if ( empty( $this->content ) ) {
			throw new InvalidResponseException( esc_html__( 'Unable to handle this request.', 'academy' ) );
		}

		return $res;
	}

	/**
	 * The answer text from a (non-streamed) Chat Completions response.
	 */
	protected function content_from( HttpResponse $res ): string {
		$msg = ( $res->as_array()['error']['message'] ?? false );
		if ( $msg ) {
			throw new InvalidResponseException( esc_html( $msg ) );
		}
		return (string) ( $res->as_array()['choices'][0]['message']['content'] ?? '' );
	}
}
