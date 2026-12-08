<?php
/**
 * OpenAI-compatible chat on the Modelflare gateway.
 *
 * @package Modelflare
 */

namespace Modelflare;

use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;

defined( 'ABSPATH' ) || exit;

class ModelflareTextGenerationModel extends AbstractOpenAiCompatibleTextGenerationModel {

	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = array(), $data = null ): Request {
		return new Request(
			$method,
			ModelflareProvider::url( $path ),
			array_merge( $headers, modelflare_attribution_headers() ),
			$data,
			$this->getRequestOptions()
		);
	}
}
