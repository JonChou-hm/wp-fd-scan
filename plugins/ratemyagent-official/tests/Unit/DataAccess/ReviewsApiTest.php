<?php

namespace Rma\Tests\Unit\DataAccess;

use Exception;
use Rma\DataAccess\ReviewsApi;
use Rma\DataAccess\Exceptions\MissingProfileCodeException;
use Rma\Interfaces\ApiClientInterface;
use Rma\Interfaces\CacheInterface;
use Rma\Tests\TestCase;

/**
 * Behavior tests for ReviewsApi (review data retrieval with caching)
 *
 * Focuses on WHY ReviewsApi exists: to efficiently retrieve and cache review
 * data for agents, agencies, and mortgage brokers with support for sales vs
 * leasing reviews, pagination, and graceful error handling.
 */
class ReviewsApiTest extends TestCase
{
	private $mockCache;
	private $mockApiClient;
	private ReviewsApi $reviewsApi;

	protected function setUp(): void
	{
		parent::setUp();

		$this->mockCache = $this->createMock(CacheInterface::class);
		$this->mockApiClient = $this->createMock(ApiClientInterface::class);
		$this->reviewsApi = new ReviewsApi($this->mockCache, $this->mockApiClient);
	}

	/**
	 * Review Retrieval
	 */

	/**
	 * Test that sales reviews are retrieved successfully for agents
	 *
	 * Why: The most common use case is displaying agent sales reviews in
	 * review carousels. This is the primary business value of ReviewsApi.
	 * Sales reviews are the default review type (is_leasing = false).
	 */
	public function test_retrieves_sales_reviews_for_agent_successfully()
	{
		$reviewsData = [
			[
				'Id' => 1,
				'ReviewerName' => 'John Doe',
				'Rating' => 5,
				'Comment' => 'Excellent service!',
			],
			[
				'Id' => 2,
				'ReviewerName' => 'Jane Smith',
				'Rating' => 4,
				'Comment' => 'Very professional.',
			],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('reviews:agent-code-123:agent:sales');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agent/agent-code-123/sales/reviews',
				['take' => 9, 'skip' => 0]
			)
			->willReturn($reviewsData);

		$this->mockCache
			->expects($this->once())
			->method('store')
			->with('reviews:agent-code-123:agent:sales', $reviewsData);

		$result = $this->reviewsApi->get_reviews('agent-code-123', 'agent', false, 9, 0);

		$this->assertIsArray($result);
		$this->assertCount(2, $result);
		$this->assertEquals('John Doe', $result[0]['ReviewerName']);
		$this->assertEquals(5, $result[0]['Rating']);
	}

	/**
	 * Test that leasing reviews are retrieved successfully for agents
	 *
	 * Why: Agents can have both sales and leasing reviews. The plugin must
	 * support toggling between review types via the is_leasing flag. Leasing
	 * reviews use the same API endpoint but different review type parameter.
	 */
	public function test_retrieves_leasing_reviews_for_agent_successfully()
	{
		$leasingReviews = [
			[
				'Id' => 10,
				'ReviewerName' => 'Tenant Bob',
				'Rating' => 5,
				'Comment' => 'Found me the perfect rental!',
			],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('reviews:agent-code-123:agent:leasing');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agent/agent-code-123/sales/reviews',
				['take' => 9, 'skip' => 0]
			)
			->willReturn($leasingReviews);

		$result = $this->reviewsApi->get_reviews('agent-code-123', 'agent', true, 9, 0);

		$this->assertIsArray($result);
		$this->assertCount(1, $result);
		$this->assertEquals('Tenant Bob', $result[0]['ReviewerName']);
	}

	/**
	 * Test that reviews are retrieved successfully for agencies
	 *
	 * Why: Agencies have different API endpoint structure. The path construction
	 * logic must handle agency type differently: "agency/{code}/{review_type}/reviews"
	 * instead of "agent/{code}/sales/reviews".
	 */
	public function test_retrieves_reviews_for_agency_successfully()
	{
		$agencyReviews = [
			[
				'Id' => 20,
				'ReviewerName' => 'Client Charlie',
				'Rating' => 5,
				'AgencyName' => 'Best Realty',
			],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('reviews:best-realty:agency:sales');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agency/best-realty/sales/reviews',
				['take' => 9, 'skip' => 0]
			)
			->willReturn($agencyReviews);

		$result = $this->reviewsApi->get_reviews('best-realty', 'agency', false, 9, 0);

		$this->assertIsArray($result);
		$this->assertEquals('Best Realty', $result[0]['AgencyName']);
	}

	/**
	 * Test that reviews are retrieved successfully for mortgage brokers
	 *
	 * Why: Mortgage brokers are the third supported profile type with unique
	 * endpoint structure: "mortgage-broker/{code}/reviews" (no sales/leasing
	 * distinction). Tests ensure path construction handles multi-word profile
	 * types and different endpoint patterns.
	 */
	public function test_retrieves_reviews_for_mortgage_broker_successfully()
	{
		$brokerReviews = [
			[
				'Id' => 30,
				'ReviewerName' => 'Homebuyer David',
				'Rating' => 5,
				'Comment' => 'Helped me get the best mortgage rate!',
			],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('reviews:broker-sarah:mortgage-broker:sales');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'mortgage-broker/broker-sarah/reviews',
				['take' => 9, 'skip' => 0]
			)
			->willReturn($brokerReviews);

		$result = $this->reviewsApi->get_reviews('broker-sarah', 'mortgage-broker', false, 9, 0);

		$this->assertIsArray($result);
		$this->assertEquals('Homebuyer David', $result[0]['ReviewerName']);
	}

	/**
	 * Test that custom pagination parameters are applied correctly
	 *
	 * Why: Review carousels need pagination for performance (don't load all
	 * reviews at once). Tests verify that take/skip parameters are passed
	 * correctly to API for load-more/infinite-scroll functionality.
	 */
	public function test_applies_custom_pagination_parameters()
	{
		$paginatedReviews = [
			['Id' => 10],
			['Id' => 11],
			['Id' => 12],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('reviews:agent-code:agent:sales');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agent/agent-code/sales/reviews',
				['take' => 3, 'skip' => 10]
			)
			->willReturn($paginatedReviews);

		$result = $this->reviewsApi->get_reviews('agent-code', 'agent', false, 3, 10);

		$this->assertCount(3, $result);
		$this->assertEquals(10, $result[0]['Id']);
	}

	/**
	 * Cache-First Strategy
	 */

	/**
	 * Test that cached reviews are returned immediately when available
	 *
	 * Why: Cache-first strategy improves page load performance by avoiding
	 * redundant API calls. When reviews are cached, they should be returned
	 * immediately without touching the API client.
	 */
	public function test_returns_cached_reviews_when_available()
	{
		$cachedReviews = [
			['Id' => 100, 'ReviewerName' => 'Cached User', 'Rating' => 5],
			['Id' => 101, 'ReviewerName' => 'Another Cached', 'Rating' => 4],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('reviews:cached-agent:agent:sales');

		$this->mockCache
			->expects($this->once())
			->method('retrieve_or_fail')
			->with('reviews:cached-agent:agent:sales')
			->willReturn($cachedReviews);

		// API client should NOT be called when cache hit
		$this->mockApiClient
			->expects($this->never())
			->method('get');

		$result = $this->reviewsApi->get_reviews('cached-agent', 'agent', false, 9, 0);

		$this->assertSame($cachedReviews, $result);
	}

	/**
	 * Test that API response is stored in cache after successful fetch
	 *
	 * Why: Subsequent requests for the same reviews should use cached data.
	 * Storing after successful fetch ensures cache is populated for next request,
	 * reducing load on RateMyAgent API.
	 */
	public function test_stores_api_response_in_cache_after_successful_fetch()
	{
		$freshReviews = [
			['Id' => 200, 'Rating' => 5],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('reviews:new-agent:agent:sales');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willReturn($freshReviews);

		// Verify cache->store is called with correct key and data
		$this->mockCache
			->expects($this->once())
			->method('store')
			->with(
				$this->equalTo('reviews:new-agent:agent:sales'),
				$this->equalTo($freshReviews)
			);

		$this->reviewsApi->get_reviews('new-agent', 'agent', false, 9, 0);
	}

	/**
	 * Test that separate cache keys are generated for sales vs leasing
	 *
	 * Why: Sales and leasing reviews are different datasets that must not
	 * collide in cache. Cache key must include review type to prevent
	 * returning sales reviews when leasing reviews are requested.
	 */
	public function test_generates_separate_cache_keys_for_sales_vs_leasing()
	{
		$this->mockCache
			->expects($this->once())
			->method('generate_key')
			->with(['reviews', 'agent-code', 'agent', 'leasing'])
			->willReturn('reviews:agent-code:agent:leasing');

		$this->mockCache
			->method('retrieve_or_fail')
			->willReturn([]);

		$this->reviewsApi->get_reviews('agent-code', 'agent', true, 9, 0);
	}

	/**
	 * Input Validation
	 */

	/**
	 * Test that exception is thrown when profile code is empty
	 *
	 * Why: Empty profile code would result in invalid API endpoint. Early
	 * validation prevents wasted API calls and provides clear error message
	 * for misconfigured blocks/shortcodes.
	 */
	public function test_throws_exception_when_profile_code_is_empty()
	{
		$this->expectException(MissingProfileCodeException::class);

		$this->reviewsApi->get_reviews('', 'agent', false, 9, 0);
	}

	/**
	 * Error Handling
	 */

	/**
	 * Test that empty array is returned when API returns error
	 *
	 * Why: API errors (404 Not Found, 500 Server Error, 403 Forbidden) should
	 * not break the website. Returning empty array allows graceful UI handling
	 * (show "no reviews" message, hide carousel) rather than crashing the page.
	 */
	public function test_returns_empty_array_when_api_returns_error()
	{
		$this->mockCache
			->method('generate_key')
			->willReturn('reviews:error-agent:agent:sales');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willThrowException(new Exception('API returned status code: 500'));

		$result = $this->reviewsApi->get_reviews('error-agent', 'agent', false, 9, 0);

		$this->assertIsArray($result);
		$this->assertEmpty($result);
	}

	/**
	 * Test that empty array is returned on network failure
	 *
	 * Why: Network timeouts, DNS failures, SSL errors should not crash the
	 * WordPress site. Graceful degradation is critical for production reliability.
	 * Empty array allows fallback UI (cached data if available, or "try again").
	 */
	public function test_returns_empty_array_on_network_failure()
	{
		$this->mockCache
			->method('generate_key')
			->willReturn('reviews:network-fail:agent:sales');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willThrowException(new Exception('HTTP request failed: Connection timeout'));

		$result = $this->reviewsApi->get_reviews('network-fail', 'agent', false, 9, 0);

		$this->assertIsArray($result);
		$this->assertEmpty($result);
	}
}
