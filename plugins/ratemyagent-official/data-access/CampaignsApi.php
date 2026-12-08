<?php

namespace Rma\DataAccess;

use Exception;
use Rma\Cache\Cache;
use Rma\DataAccess\Exceptions\MissingProfileCodeException;
use Rma\Helpers\DevApiClient;
use Rma\Helpers\ValidationConstants;
use Rma\Interfaces\ApiClientInterface;
use Rma\Interfaces\CacheInterface;

/**
 * API client for fetching active property listings/campaigns from RateMyAgent API
 *
 * Handles retrieval of current sales listings with caching and pagination.
 *
 * @package Rma\DataAccess
 * @since 1.0.0
 */
class CampaignsApi {
	private CacheInterface $cache;
	private ApiClientInterface $devApiClient;

	/**
	 * Initialize the CampaignsApi with cache and API client
	 *
	 * @param CacheInterface|null     $cache      Cache implementation. Default: Cache singleton.
	 * @param ApiClientInterface|null $api_client API client implementation. Default: new DevApiClient.
	 * @since 1.0.0
	 */
	public function __construct(?CacheInterface $cache = null, ?ApiClientInterface $api_client = null) {
		$this->cache        = $cache ?? Cache::get_instance();
		$this->devApiClient = $api_client ?? new DevApiClient();
	}

	/**
	 * Retrieve paginated active property listings for an agent or agency
	 *
	 * Attempts to retrieve from cache first, falls back to API if cache miss.
	 * For supported types see: https://developers.ratemyagent.com.au/index.html
	 *
	 * @param string $profile_code The unique profile identifier code
	 * @param string $agent_type   Profile type: 'agent' or 'agency'. Default 'agent'.
	 * @param array  $statuses     Listing statuses to filter: ['Active'], ['Sold'], or ['Active', 'Sold']. Default ['Active', 'Sold'].
	 * @param int    $take         Number of listings to retrieve (pagination limit). Default 9.
	 * @param int    $skip         Number of listings to skip (pagination offset). Default 0.
	 * @return array Listing data array on success, empty array on failure
	 * @throws MissingProfileCodeException If profile code is empty.
	 *
	 * @since 1.0.0
	 */
	public function get_active_campaigns( $profile_code, $agent_type = 'agent', $statuses = ['Active', 'Sold'], $take = ValidationConstants::DEFAULT_PAGE_SIZE, $skip = ValidationConstants::DEFAULT_PAGE_OFFSET ): array {
		$cacheKey = $this->cache->generate_key( [ 'listing', $profile_code, $agent_type, implode(',', $statuses) ] );
		$path     = $this->get_path( $profile_code, $agent_type );
		$params   = [ 'take' => $take, 'skip' => $skip, 'statuses' => $statuses ];

		if ( ! $profile_code ) {
			throw new MissingProfileCodeException();
		}

		try {
			return $this->cache->retrieve_or_fail( $cacheKey );
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Cache miss - proceed to API fetch below.
		}

		try {

			$result = $this->devApiClient->get( $path, $params );

			if (is_object($result) && property_exists( $result, "Status") && $result->Status !== 200 ) {
				return [];
			}

			$this->cache->store( $cacheKey, $result );

			return $result;
		} catch ( Exception $e ) {
			return [];
		}
	}

	/**
	 * Generate API endpoint path for listings retrieval
	 *
	 * @param string $profile_code The unique profile identifier code
	 * @param string $agent_type   Profile type (agent, agency)
	 * @return string The API endpoint path
	 *
	 * @since 1.0.0
	 */
	private function get_path( $profile_code, $agent_type ): string {
		return $agent_type . '/' . $profile_code . '/sales/listings';
	}
}
