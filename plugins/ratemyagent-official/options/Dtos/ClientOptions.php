<?php

namespace Rma\Options\Dtos;

/**
 * Data Transfer Object for API client credentials
 *
 * @package Rma\Options\Dtos
 * @since 1.0.0
 */
class ClientOptions {
	/**
	 * @var string|null API Client ID from RateMyAgent developer portal
	 */
	public ?string $id;

	/**
	 * @var string|null API Client Secret from RateMyAgent developer portal
	 */
	public ?string $secret;

	/**
	 * Initialize client credentials
	 *
	 * @param array|null $vars Associative array with 'id' and 'secret' keys
	 * @since 1.0.0
	 */
	public function __construct( ?array $vars = null ) {
		$this->id = $vars['id'] ?? null;
		$this->secret = $vars['secret'] ?? null;
	}

	/**
	 * Convert to JSON string representation
	 *
	 * @return string JSON encoded object
	 * @since 1.0.0
	 */
	public function __toString() {
		return json_encode( $this );
	}
}
