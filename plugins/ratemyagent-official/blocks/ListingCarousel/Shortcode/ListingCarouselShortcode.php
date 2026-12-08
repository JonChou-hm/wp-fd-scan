<?php

namespace Rma\Blocks\ListingCarousel\Shortcode;

use Rma\Blocks\AbstractCarouselShortcode;
use Rma\DataAccess\CampaignsApi;

/**
 * Listing Carousel Shortcode
 *
 * Renders a carousel of active property listings for agents or agencies.
 *
 * @package Rma\Blocks\ListingCarousel\Shortcode
 * @since 1.0.0
 */
class ListingCarouselShortcode extends AbstractCarouselShortcode
{
	private CampaignsApi $campaigns;

	public function __construct()
	{
		parent::__construct();
		$this->campaigns = new CampaignsApi();
	}

	/**
	 * Fetch active campaigns from API
	 *
	 * @param array $attrs Processed attributes
	 * @return array Active listings
	 * @since 1.7.0
	 */
	protected function fetch_data(array $attrs)
	{
		$listing_status = $attrs['listing_status'] ?? 'both';

		// Map UI value to API statuses
		$statuses = match ($listing_status) {
			'active' => ['Active'],
			'sold' => ['Sold'],
			default => ['Active', 'Sold'],  // 'both' or any invalid value defaults to both
		};

		return $this->campaigns->get_active_campaigns(
			$attrs['profile_code'],
			$attrs['profile_type'],
			$statuses
		);
	}

	/**
	 * Build custom data for listing carousel template
	 *
	 * @param array $attrs     Processed attributes
	 * @param mixed $listings  Active listings
	 * @param mixed $profile   Profile object
	 * @param bool  $is_agency Whether profile is an agency
	 * @return array Custom data for template
	 * @since 1.7.0
	 */
	protected function build_custom_data(
		array $attrs,
		$listings,
		$profile,
		bool $is_agency
	): array {
		return [
			'is_agency'   => $is_agency,
			'listings'    => $listings,
			'profile_url' => $this->renderer->get_profile_url($profile, $is_agency),
		];
	}

	/**
	 * Get default shortcode attributes
	 *
	 * @return array Default attributes
	 * @since 1.7.0
	 */
	protected function get_default_attributes(): array
	{
		return [
			'profile_code'   => null,
			'profile_type'   => 'agent',
			'template_type'  => 'full',
			'listing_status' => 'both',
		];
	}

	/**
	 * Get carousel type for logging
	 *
	 * @return string Carousel type
	 * @since 1.7.0
	 */
	protected function get_carousel_type(): string
	{
		return 'listing carousel';
	}

	/**
	 * Get error context for logging
	 *
	 * @return string Error context
	 * @since 1.7.0
	 */
	protected function get_error_context(): string
	{
		return 'Failed to get campaigns for listing carousel';
	}

	/**
	 * Get ID prefix for carousel HTML elements
	 *
	 * @return string ID prefix
	 * @since 1.7.0
	 */
	protected function get_id_prefix(): string
	{
		return 'rma-campaign-';
	}

	/**
	 * Get partials directory path
	 *
	 * @return string Partials directory path
	 * @since 1.7.0
	 */
	protected function get_partials_directory(): string
	{
		return dirname(__FILE__) . '/partials';
	}
}
