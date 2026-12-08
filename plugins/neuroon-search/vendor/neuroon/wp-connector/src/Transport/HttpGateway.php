<?php

namespace Neuroon\Connector\Transport;

defined( 'ABSPATH' ) || exit;

interface HttpGateway {
	public function request( string $method, string $url, array $headers, ?string $body, int $timeout ): Response;
}
