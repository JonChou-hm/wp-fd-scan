<?php

declare(strict_types=1);

namespace ScanAndPay\Exceptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thrown when the API returns a non-2xx status outside of the auth/webhook paths.
 */
class ApiException extends ScanAndPayException
{
	/** @var int */
	private $statusCode;

	/** @var array */
	private $responseBody;

	public function __construct(
		string $message,
		int $statusCode,
		array $responseBody = []
	) {
		parent::__construct( $message, $statusCode );
		$this->statusCode   = $statusCode;
		$this->responseBody = $responseBody;
	}

	public function getStatusCode(): int {
		return $this->statusCode;
	}

	public function getResponseBody(): array {
		return $this->responseBody;
	}
}
