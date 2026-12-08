<?php

namespace Rma\DataAccess;

use Exception;
use Rma\Cache\Cache;
use Rma\DataAccess\Exceptions\MissingProfileCodeException;
use Rma\Helpers\DevApiClient;
use Rma\Helpers\RmaLogger;
use Rma\Helpers\ValidationConstants;
use Rma\Interfaces\ApiClientInterface;
use Rma\Interfaces\CacheInterface;

/**
 * API client for fetching customer reviews from RateMyAgent API
 *
 * Handles retrieval of sales and leasing reviews for agents, agencies, and mortgage brokers with caching and pagination.
 *
 * @package Rma\DataAccess
 * @since 1.0.0
 */
class ReviewsApi
{
	private CacheInterface $cache;
	private ApiClientInterface $devApiClient;

	/**
	 * Initialize the ReviewsApi with cache and API client
	 *
	 * @param CacheInterface|null     $cache      Cache implementation. Default: Cache singleton.
	 * @param ApiClientInterface|null $api_client API client implementation. Default: new DevApiClient.
	 * @since 1.0.0
	 */
	public function __construct(?CacheInterface $cache = null, ?ApiClientInterface $api_client = null)
	{
		$this->cache        = $cache ?? Cache::get_instance();
		$this->devApiClient = $api_client ?? new DevApiClient();
	}

	/**
	 * Retrieve paginated reviews for an agent, agency, or mortgage broker
	 *
	 * Attempts to retrieve from cache first, falls back to API if cache miss.
	 * For supported types see: https://developers.ratemyagent.com.au/index.html
	 *
	 * @param string $profile_code The unique profile identifier code
	 * @param string $agent_type   Profile type: 'agent', 'agency', or 'mortgage-broker'. Default 'agent'.
	 * @param bool   $is_leasing   Whether to fetch leasing reviews (true) or sales reviews (false). Default false.
	 * @param int    $take         Number of reviews to retrieve (pagination limit). Default 9.
	 * @param int    $skip         Number of reviews to skip (pagination offset). Default 0.
	 * @return array Review data array on success, empty array on failure
	 * @throws MissingProfileCodeException If profile code is empty.
	 *
	 * @since 1.0.0
	 */
	public function get_reviews($profile_code, $agent_type = 'agent', $is_leasing = false, $take = ValidationConstants::DEFAULT_PAGE_SIZE, $skip = ValidationConstants::DEFAULT_PAGE_OFFSET)
	{
		$review_type = $is_leasing ? 'leasing' : 'sales';
		$baseCacheKey = 'reviews';
		$cacheKey    = $this->cache->generate_key([$baseCacheKey, $profile_code, $agent_type, $review_type]);
		$path        = $this->get_path($profile_code, $agent_type, $review_type);
		$params      = ['take' => $take, 'skip' => $skip];

		if (!$profile_code) {
			throw new MissingProfileCodeException();
		}

		try {
			return $this->cache->retrieve_or_fail($cacheKey);
		} catch (Exception $e) {
			RmaLogger::debug('Cache miss for reviews', ['profile_code' => $profile_code, 'type' => $agent_type, 'review_type' => $review_type]);
		}

		try {
			$result = $this->devApiClient->get($path, $params);

			$this->cache->store($cacheKey, $result);

			return $result;
		} catch (Exception $e) {
			RmaLogger::exception($e, 'Failed to fetch reviews from API');
			return [];
		}
	}

	/**
	 * Generate API endpoint path for reviews retrieval
	 *
	 * @param string $profile_code The unique profile identifier code
	 * @param string $agent_type   Profile type (agent, agency, mortgage-broker)
	 * @param string $review_type  Review category (sales, leasing)
	 * @return string The API endpoint path
	 *
	 * @since 1.0.0
	 */
	private function get_path(string $profile_code, string $agent_type, string $review_type): string
	{
		return $this->get_path_by_type($profile_code, $agent_type, $review_type) . '/reviews';
	}

	/**
	 * Generate base API path by profile and review type
	 *
	 * Handles different path structures for agencies, mortgage brokers, and agents.
	 *
	 * @param string $profile_code The unique profile identifier code
	 * @param string $agent_type   Profile type (agent, agency, mortgage-broker)
	 * @param string $review_type  Review category (sales, leasing)
	 * @return string The base API path
	 *
	 * @since 1.0.0
	 */
	private function get_path_by_type(string $profile_code, string $agent_type, string $review_type): string
	{
		if ($agent_type === 'agency') {

			return $agent_type . '/' . $profile_code . '/' . $review_type;
		}

		$baseAgentEndpoint = $agent_type . '/' . $profile_code;

		if ($agent_type === 'mortgage-broker') {
			return $baseAgentEndpoint;
		}

		return $baseAgentEndpoint . '/sales';
	}
}
