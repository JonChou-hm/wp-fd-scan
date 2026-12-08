<?php

namespace Rma\DataAccess;

use Exception;
use Rma\Cache\Cache;
use Rma\DataAccess\Dtos\Profile;
use Rma\DataAccess\Exceptions\MissingProfileCodeException;
use Rma\Helpers\DevApiClient;
use Rma\Helpers\RmaLogger;
use Rma\Interfaces\ApiClientInterface;
use Rma\Interfaces\CacheInterface;

/**
 * API client for fetching profile data from RateMyAgent API
 *
 * Handles retrieval of agent, agency, and mortgage broker profiles with caching.
 *
 * @package Rma\DataAccess
 * @since 1.0.0
 */
class ProfileApi {
	private string $base_cache_key = 'profile';
	private CacheInterface $cache;
	private ApiClientInterface $dev_api_client;

	/**
	 * Initialize the ProfileApi with cache and API client
	 *
	 * @param CacheInterface|null     $cache      Cache implementation. Default: Cache singleton.
	 * @param ApiClientInterface|null $api_client API client implementation. Default: new DevApiClient.
	 * @since 1.0.0
	 */
	public function __construct(?CacheInterface $cache = null, ?ApiClientInterface $api_client = null) {
		$this->cache          = $cache ?? Cache::get_instance();
		$this->dev_api_client = $api_client ?? new DevApiClient();
	}

	/**
	 * Retrieve profile data for an agent, agency, or mortgage broker
	 *
	 * Attempts to retrieve from cache first, falls back to API if cache miss.
	 * For supported types see: https://developers.ratemyagent.com.au/index.html
	 *
	 * @param string $profile_code The unique profile identifier code
	 * @param string $agent_type   Profile type: 'agent', 'agency', or 'mortgage-broker'. Default 'agent'.
	 * @return mixed|null Profile data object on success, null on failure
	 * @throws MissingProfileCodeException If profile code is empty.
	 *
	 * @since 1.0.0
	 */
	public function get_profile( string $profile_code, string $agent_type = 'agent' ) {
		$cacheKey = $this->cache->generate_key( [ $this->base_cache_key, $agent_type, $profile_code ] );
		$endpoint = $this->get_endpoint( $profile_code, $agent_type );

		if ( ! $profile_code ) {
			throw new MissingProfileCodeException();
		}

		try {
			return $this->cache->retrieve_or_fail( $cacheKey );
		} catch ( Exception $e ) {
			RmaLogger::debug( 'Cache miss for profile', [ 'profile_code' => $profile_code, 'type' => $agent_type ] );
		}

		try {
			$result = $this->dev_api_client->get( $endpoint );
			$this->cache->store( $cacheKey, $result );

			return $result;
		} catch ( Exception $e ) {
			RmaLogger::exception( $e, 'Failed to fetch profile from API' );
			return null;
		}
	}

	/**
	 * Generate API endpoint path for profile retrieval
	 *
	 * @param string $profile_code The unique profile identifier code
	 * @param string $agent_type   Profile type (agent, agency, mortgage-broker)
	 * @return string The API endpoint path
	 *
	 * @since 1.0.0
	 */
	private function get_endpoint( string $profile_code, string $agent_type ): string {
		return $agent_type . '/' . $profile_code . '/profile';
	}
}
