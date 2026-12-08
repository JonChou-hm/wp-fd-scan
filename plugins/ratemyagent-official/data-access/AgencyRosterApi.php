<?php

namespace Rma\DataAccess;

use Exception;
use Rma\Cache\Cache;
use Rma\DataAccess\Exceptions\MissingProfileCodeException;
use Rma\Helpers\DevApiClient;

/**
 * API client for fetching agency roster data from RateMyAgent API
 *
 * Handles retrieval of agent listings for agencies with caching.
 *
 * @package Rma\DataAccess
 * @since 1.0.0
 */
class AgencyRosterApi {

	/**
	 * Retrieve the roster of agents for an agency
	 *
	 * Attempts to retrieve from cache first, falls back to API if cache miss.
	 * For supported types see: https://developers.ratemyagent.com.au/index.html
	 *
	 * @param string $profile_code The unique agency profile identifier code
	 * @return array Agent roster data on success, empty array on failure
	 * @throws MissingProfileCodeException If profile code is empty.
	 *
	 * @since 1.0.0
	 */
	public static function get_roster( $profile_code ) {
		$cache        = Cache::get_instance();
		$devApiClient = new DevApiClient();
		$baseCacheKey = 'roster';
		$cacheKey     = $cache->generate_key( [ $baseCacheKey, $profile_code ] );
		$path         = 'agency/' . $profile_code . '/agents';
		$params       = [];

		if ( ! $profile_code ) {
			throw new MissingProfileCodeException();
		}

		try {
			return $cache->retrieve_or_fail( $cacheKey );
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Cache miss - proceed to API fetch below.
		}

		try {
			$result = $devApiClient->get( $path, $params );

			$cache->store( $cacheKey, $result );

			return $result;
		} catch ( Exception $e ) {
			return [];
		}
	}
}
