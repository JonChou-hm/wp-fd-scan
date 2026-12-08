<?php

namespace Rma\Helpers;

use Rma\Options\RmaOptions;

/**
 * URL generation helpers for RateMyAgent domains
 *
 * Provides regional URL generation for both public RateMyAgent sites and API endpoints.
 *
 * @package Rma\Helpers
 * @since 1.0.0
 */
class UrlHelpers {

	/**
	 * Get URL to RateMyAgent WordPress integration configuration page
	 *
	 * @return string Full URL to the WordPress integration dashboard
	 * @since 1.0.0
	 */
	public static function get_rma_config_url(): string {
		$path = 'dashboard/integrations/wordpress';

		return self::get_rma_url( $path );
	}

	/**
	 * Get regional RateMyAgent public site URL
	 *
	 * Returns the appropriate domain based on configured region (AU, NZ, or US).
	 *
	 * @param string $path Optional path to append to domain. Default empty string.
	 * @return string Full URL with regional domain
	 * @since 1.0.0
	 */
	public static function get_rma_url( string $path = '' ): string {
		$region = RmaOptions::get_options()->region;

		switch ( $region ) {
			case 'NZ':
				return 'https://www.ratemyagent.co.nz/' . $path;
			case 'US':
				return 'https://www.ratemyagent.com/' . $path;
			default:
				return 'https://www.ratemyagent.com.au/' . $path;
		}
	}

	/**
	 * Get regional RateMyAgent API domain URL
	 *
	 * Returns the appropriate API endpoint based on configured region (AU, NZ, or US).
	 *
	 * @param string|null $path API path to append to domain
	 * @return string Full API URL with regional domain
	 * @since 1.0.0
	 */
	public static function get_dev_api_domain( ?string $path ): string {
		$region = RmaOptions::get_options()->region;
		switch ( $region ) {
			case 'NZ':
				return 'https://developers.ratemyagent.co.nz/' . $path;
			case 'US':
				return 'https://developers.ratemyagent.com/' . $path;
			default:
				return 'https://developers.ratemyagent.com.au/' . $path;
		}
	}

}
