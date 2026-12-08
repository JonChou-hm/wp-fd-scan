<?php

namespace Rma\Blocks\ReviewCarousel\Shortcode;

use Rma\Blocks\AbstractCarouselShortcode;
use Rma\DataAccess\ReviewsApi;
use Rma\Options\RmaOptions;

/**
 * Review Carousel Shortcode
 *
 * Renders a carousel of customer reviews for agents, agencies, or mortgage brokers.
 *
 * @package Rma\Blocks\ReviewCarousel\Shortcode
 * @since 1.0.0
 */
class ReviewCarouselShortcode extends AbstractCarouselShortcode
{
	private ReviewsApi $reviews_api;

	public function __construct()
	{
		parent::__construct();
		$this->reviews_api = new ReviewsApi();
	}

	/**
	 * Filter reviews to rating limit
	 *
	 * @param object $review Review object
	 * @return bool True if review passes rating filter
	 * @since 1.0.0
	 */
	public static function filter_to_rating_limit($review)
	{
		if (!$review->StarRating) {
			return true;
		}
		return $review->StarRating >= RmaOptions::get_options()->rating_limit;
	}

	/**
	 * Fetch reviews from API
	 *
	 * @param array $attrs Processed attributes
	 * @return array Filtered reviews
	 * @since 1.7.0
	 */
	protected function fetch_data(array $attrs)
	{
		$base = $this->reviews_api->get_reviews(
			$attrs['profile_code'],
			$attrs['profile_type'],
			$attrs['is_leasing']
		);

		return array_filter($base, [self::class, 'filter_to_rating_limit']);
	}

	/**
	 * Build custom data for review carousel template
	 *
	 * @param array $attrs     Processed attributes
	 * @param mixed $reviews   Filtered reviews
	 * @param mixed $profile   Profile object
	 * @param bool  $is_agency Whether profile is an agency
	 * @return array Custom data for template
	 * @since 1.7.0
	 */
	protected function build_custom_data(
		array $attrs,
		$reviews,
		$profile,
		bool $is_agency
	): array {
		// Replace {reviewCount} placeholder in heading
		$heading = isset($attrs['heading'])
			? str_replace("{reviewCount}", $profile->ReviewCount, $attrs['heading'])
			: '';

		return [
			'heading'             => $heading,
			'is_agency'           => $is_agency,
			'profile_url'         => $this->renderer->get_profile_url($profile, $is_agency),
			'reviews'             => $reviews,
			'show_img'            => in_array($attrs['template_type'], ['full', 'no-avatar']),
			'hide_agent_details'  => in_array($attrs['template_type'], ['no-avatar', 'review-only']),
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
			'profile_code'  => null,
			'profile_type'  => 'agent',
			'is_leasing'    => false,
			'template_type' => 'full',
			'heading'       => null,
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
		return 'review carousel';
	}

	/**
	 * Get error context for logging
	 *
	 * @return string Error context
	 * @since 1.7.0
	 */
	protected function get_error_context(): string
	{
		return 'Failed to get reviews for review carousel';
	}

	/**
	 * Get ID prefix for carousel HTML elements
	 *
	 * @return string ID prefix
	 * @since 1.7.0
	 */
	protected function get_id_prefix(): string
	{
		return 'rma-review-';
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

	/**
	 * Get template name mapping
	 *
	 * @return array Template map
	 * @since 1.7.0
	 */
	protected function get_template_map(): array
	{
		return ['full-review' => 'full-review-template'];
	}
}
