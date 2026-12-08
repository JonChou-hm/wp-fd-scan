<?php

namespace Neuroon\Connector\Transport;

defined( 'ABSPATH' ) || exit;

final class Route {
	private $method;
	private $path;
	private $contract;

	public function __construct( string $method, string $path, string $contract ) {
		$this->method   = $method;
		$this->path     = $path;
		$this->contract = $contract;
	}

	public function method(): string {
		return $this->method;
	}

	public function contract(): string {
		return $this->contract;
	}

	public function with_order( string $order_id ): self {
		return new self( $this->method, str_replace( '{order}', rawurlencode( $order_id ), $this->path ), $this->contract );
	}

	public function url( string $api_url, string $shop_id, string $ref = '' ): string {
		$path = str_replace( '{ref}', rawurlencode( $ref ), $this->path );
		return rtrim( $api_url, '/' ) . '/plugin/shops/' . rawurlencode( $shop_id ) . $path;
	}
}
