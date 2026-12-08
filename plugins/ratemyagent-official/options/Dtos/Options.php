<?php

namespace Rma\Options\Dtos;

use Rma\Helpers\ValidationConstants;

/**
 * Main Data Transfer Object for all plugin options
 *
 * Aggregates all configuration settings including profile, client, theme, cache, and regional settings.
 *
 * @package Rma\Options\Dtos
 * @since 1.0.0
 */
class Options {
	/**
	 * @var ProfileOptions Profile configuration (type and code)
	 */
	public ProfileOptions $profile;

	/**
	 * @var ClientOptions API client credentials (id and secret)
	 */
	public ClientOptions $client;

	/**
	 * @var ReviewThemeOptions Theme colors for review display
	 */
	public ReviewThemeOptions $review_theme;

	/**
	 * @var bool Whether initial plugin setup is complete
	 */
	public bool $setup_complete;

	/**
	 * @var int Cache duration in seconds
	 */
	public int $cache_duration;

	/**
	 * @var int Minimum star rating to display (1-5)
	 */
	public int $rating_limit;

	/**
	 * @var string|null Regional configuration ('AU', 'NZ', or 'US')
	 */
	public ?string $region;

	/**
	 * Initialize all plugin options with defaults
	 *
	 * @param array|null $vars Associative array of option values
	 * @since 1.0.0
	 */
	public function __construct( ?array $vars = null ) {
		$this->profile        = new ProfileOptions( $vars['profile'] ?? null );
		$this->client         = new ClientOptions( $vars['client'] ?? null );
		$this->review_theme   = new ReviewThemeOptions( $vars['review_theme'] ?? null );
		$this->rating_limit   = $vars['rating_limit'] ?? ValidationConstants::DEFAULT_RATING_LIMIT;
		$this->region         = $vars['region'] ?? null;
		$this->cache_duration = (int) ($vars['cache_duration'] ?? ValidationConstants::DEFAULT_CACHE_DURATION);
		$this->setup_complete = $vars['setup_complete'] ?? false;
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
