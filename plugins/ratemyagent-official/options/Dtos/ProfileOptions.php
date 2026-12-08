<?php

namespace Rma\Options\Dtos;

/**
 * Data Transfer Object for profile configuration
 *
 * @package Rma\Options\Dtos
 * @since 1.0.0
 */
class ProfileOptions {
	/**
	 * @var string|null Unique profile identifier code
	 */
	public ?string $code;

	/**
	 * @var string|null Profile type: 'agent', 'agency', or 'mortgage-broker'
	 */
	public ?string $type;

	/**
	 * Initialize profile configuration
	 *
	 * @param array|null $vars Associative array with 'code' and 'type' keys
	 * @since 1.0.0
	 */
	public function __construct( ?array $vars = null ) {
		$this->code = $vars['code'] ?? null;
		$this->type = $vars['type'] ?? null;
	}

	/**
	 * Check if profile is for an agency
	 *
	 * @return bool True if profile type is 'agency'
	 * @since 1.0.0
	 */
	public function isAgency(): bool {
		return $this->type === 'agency';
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
