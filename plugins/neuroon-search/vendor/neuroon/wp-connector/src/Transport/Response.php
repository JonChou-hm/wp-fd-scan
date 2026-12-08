<?php

namespace Neuroon\Connector\Transport;

defined( 'ABSPATH' ) || exit;

final class Response {
	private $status;
	private $body;
	private $transport_error;

	public function __construct( int $status, ?array $body, bool $transport_error = false ) {
		$this->status          = $status;
		$this->body            = $body;
		$this->transport_error = $transport_error;
	}

	public function status(): int {
		return $this->status;
	}

	public function body(): ?array {
		return $this->body;
	}

	public function transport_error(): bool {
		return $this->transport_error;
	}

	public function code(): ?string {
		return isset( $this->body['code'] ) && is_string( $this->body['code'] ) ? $this->body['code'] : null;
	}

	public function message(): string {
		return isset( $this->body['message'] ) && is_string( $this->body['message'] ) ? $this->body['message'] : '';
	}

	public function details(): array {
		return isset( $this->body['details'] ) && is_array( $this->body['details'] ) ? $this->body['details'] : array();
	}
}
