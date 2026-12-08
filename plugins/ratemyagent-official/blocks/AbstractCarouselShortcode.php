<?php

namespace Rma\Blocks;

use Rma\DataAccess\Exceptions\MissingCredentialsException;
use Rma\DataAccess\Exceptions\MissingProfileCodeException;
use Rma\Helpers\CarouselRenderer;
use Rma\Helpers\RmaLogger;
use Rma\Helpers\TemplateHelpers;

/**
 * Abstract base class for carousel shortcodes
 *
 * Provides common carousel rendering logic for review and listing carousels.
 * Reduces code duplication by extracting shared patterns.
 *
 * @package Rma\Blocks
 * @since 1.7.0
 */
abstract class AbstractCarouselShortcode
{
	protected CarouselRenderer $renderer;

	public function __construct()
	{
		$this->renderer = new CarouselRenderer();
	}

	/**
	 * Render the carousel shortcode
	 *
	 * Template method that orchestrates the rendering process:
	 * 1. Get attributes
	 * 2. Fetch data (reviews/listings)
	 * 3. Fetch profile
	 * 4. Build render data
	 * 5. Render template
	 *
	 * @param array $attributes Shortcode attributes
	 * @return string Rendered HTML
	 * @since 1.7.0
	 */
	public function render($attributes): string
	{
		$attrs = $this->renderer->get_attributes($attributes, $this->get_default_attributes());
		$is_agency = $attrs['profile_type'] === 'agency';

		// Fetch carousel-specific data (reviews or listings)
		try {
			$data = $this->fetch_data($attrs);
		} catch (MissingCredentialsException | MissingProfileCodeException $e) {
			RmaLogger::exception($e, $this->get_error_context());
			return $this->renderer->render_error(RmaLogger::get_safe_message($e->getMessage()));
		}

		// Fetch profile
		$profile = $this->renderer->fetch_profile(
			$attrs['profile_code'],
			$attrs['profile_type'],
			$this->get_carousel_type()
		);

		if (!$profile) {
			return $this->renderer->render_missing_profile_error();
		}

		// Build carousel-specific custom data
		$custom_data = $this->build_custom_data($attrs, $data, $profile, $is_agency);

		// Build complete data array using renderer
		$complete_data = $this->renderer->build_carousel_data(
			$custom_data,
			$this->get_id_prefix(),
			$attributes
		);

		// Get partial file and render
		$partial = $this->renderer->get_partial_file(
			$attrs['template_type'],
			$this->get_partials_directory(),
			$this->get_template_map()
		);

		return TemplateHelpers::render_partial($partial, $complete_data);
	}

	/**
	 * Fetch carousel-specific data (reviews or listings)
	 *
	 * @param array $attrs Processed attributes
	 * @return mixed Carousel data (reviews array, listings array, etc.)
	 * @throws MissingCredentialsException When API credentials are missing or invalid.
	 * @throws MissingProfileCodeException When profile code is empty or missing.
	 * @since 1.7.0
	 */
	abstract protected function fetch_data(array $attrs);

	/**
	 * Build carousel-specific custom data for template
	 *
	 * @param array $attrs     Processed attributes
	 * @param mixed $data      Fetched data (reviews/listings)
	 * @param mixed $profile   Profile object
	 * @param bool  $is_agency Whether profile is an agency
	 * @return array Custom data array for template
	 * @since 1.7.0
	 */
	abstract protected function build_custom_data(
		array $attrs,
		$data,
		$profile,
		bool $is_agency
	): array;

	/**
	 * Get default shortcode attributes
	 *
	 * @return array Default attributes
	 * @since 1.7.0
	 */
	abstract protected function get_default_attributes(): array;

	/**
	 * Get carousel type for logging/error messages
	 *
	 * @return string Carousel type (e.g., 'review carousel', 'listing carousel')
	 * @since 1.7.0
	 */
	abstract protected function get_carousel_type(): string;

	/**
	 * Get error context for logging
	 *
	 * @return string Error context message
	 * @since 1.7.0
	 */
	abstract protected function get_error_context(): string;

	/**
	 * Get ID prefix for carousel HTML elements
	 *
	 * @return string ID prefix (e.g., 'rma-review-', 'rma-campaign-')
	 * @since 1.7.0
	 */
	abstract protected function get_id_prefix(): string;

	/**
	 * Get directory path containing partial templates
	 *
	 * @return string Partials directory path
	 * @since 1.7.0
	 */
	abstract protected function get_partials_directory(): string;

	/**
	 * Get template name mapping for get_partial_file()
	 *
	 * Maps template_type values to partial file names.
	 * Override to provide custom mappings.
	 *
	 * @return array Template map (empty by default)
	 * @since 1.7.0
	 */
	protected function get_template_map(): array
	{
		return [];
	}
}
