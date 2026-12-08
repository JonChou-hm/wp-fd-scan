<?php
namespace AcademyChatgpt\Platforms\Chatgpt\Models;

use AcademyChatgpt\Classes\{ HttpResponse, ModelRegistry };
use AcademyChatgpt\Exceptions\InvalidResponseException;
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Text-to-image with the GPT Image models (`gpt-image-2`, `gpt-image-2.6-flare`, ...).
 *
 * These models always answer with base64 image data (`data[0].b64_json`),
 * not a URL like DALL·E did, so the image doesn't need a second download.
 */
class GptImage extends Abstracts\Model {
	// OpenAI says complex image prompts can take up to two minutes.
	public const TIMEOUT = 150;

	public string $name     = ModelRegistry::DEFAULT_IMAGE_MODEL;
	public string $base_url = 'https://api.openai.com/v1/images/generations';

	public function headers(): array {
		return [
			'Accept'        => 'application/json',
			'Authorization' => "Bearer {$this->api}",
		];
	}

	public function payload(): array {
		return [
			'model'  => $this->name,
			'prompt' => $this->prompt->get()[0]['content'],
			'n'      => 1,
			// The smallest square size the GPT Image models accept.
			'size'   => '1024x1024',
		];
	}

	public function request(): HttpResponse {
		$this->http->set_headers( array_merge( $this->headers(), [ 'Content-Type' => 'application/json' ] ) );
		$this->http->set_payload( $this->payload() );

		return $this->send();
	}

	/**
	 * Posts the prepared request and stores the image as a data URL in `$content`.
	 */
	protected function send(): HttpResponse {
		$this->http->set_timeout( self::TIMEOUT );

		$res = $this->http->post();
		$msg = ( $res->as_array()['error']['message'] ?? false );
		if ( $msg ) {
			throw new InvalidResponseException( esc_html( $msg ) );
		}

		$b64   = (string) ( $res->as_array()['data'][0]['b64_json'] ?? '' );
		$bytes = '' !== $b64 ? base64_decode( $b64, true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding image data returned by OpenAI.
		$info  = false !== $bytes ? getimagesizefromstring( $bytes ) : false;
		if ( empty( $info['mime'] ) ) {
			throw new InvalidResponseException( esc_html__( 'Unable to handle this request.', 'academy' ) );
		}

		$this->content = 'data:' . $info['mime'] . ';base64,' . $b64;
		return $res;
	}
}
