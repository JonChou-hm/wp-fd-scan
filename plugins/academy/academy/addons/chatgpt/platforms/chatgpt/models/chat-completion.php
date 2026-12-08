<?php
namespace AcademyChatgpt\Platforms\Chatgpt\Models;

use AcademyChatgpt\Classes\{ HttpResponse, ModelRegistry };
use AcademyChatgpt\Exceptions\InvalidResponseException;
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Any OpenAI text model served by Chat Completions. The model ID comes from
 * the settings, so a new OpenAI model works without a new class.
 *
 * The answer is streamed. The browser still gets one JSON response at the end,
 * but streaming lets Init send keep-alive bytes while a long answer (a full
 * course outline takes about a minute) is still being written, so nginx and
 * proxies don't drop the request at their 60-second limit.
 */
class ChatCompletion extends Abstracts\Model {
	/**
	 * Seconds to wait for OpenAI. A default course outline (5 modules with
	 * lessons and quizzes) took 55s on gpt-6-luna; a prompt asking for more
	 * modules takes proportionally longer.
	 */
	public const TIMEOUT = 4 * MINUTE_IN_SECONDS;

	public string $name     = ModelRegistry::DEFAULT_TEXT_MODEL;
	public string $base_url = 'https://api.openai.com/v1/chat/completions';

	public function headers(): array {
		return [
			'Content-Type'  => 'application/json',
			'Accept'        => 'application/json',
			'Authorization' => "Bearer {$this->api}",
		];
	}

	public function payload(): array {
		return array_merge(
			[
				'model'    => $this->name,
				'messages' => $this->prompt->get(),
				'stream'   => true,
			],
			ModelRegistry::chat_request_options( $this->name )
		);
	}

	public function request(): HttpResponse {
		$this->http->set_timeout( self::TIMEOUT );

		return parent::request();
	}

	/**
	 * Joins the streamed pieces of the answer. A streamed response is a list of
	 * `data: {json}` lines ending with `data: [DONE]`. When OpenAI rejects the
	 * request (bad key, unknown model) it answers with a plain JSON error instead.
	 */
	protected function content_from( HttpResponse $res ): string {
		$msg = ( $res->as_array()['error']['message'] ?? false );
		if ( $msg ) {
			throw new InvalidResponseException( esc_html( $msg ) );
		}

		$content = '';
		foreach ( preg_split( '/\r?\n/', $res->body() ) as $line ) {
			if ( 0 !== strpos( $line, 'data:' ) ) {
				continue;
			}
			$data = trim( substr( $line, 5 ) );
			if ( '[DONE]' === $data ) {
				break;
			}
			$chunk = json_decode( $data, true );
			if ( isset( $chunk['error']['message'] ) ) {
				throw new InvalidResponseException( esc_html( $chunk['error']['message'] ) );
			}
			$content .= (string) ( $chunk['choices'][0]['delta']['content'] ?? '' );
		}
		return $content;
	}
}
