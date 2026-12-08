<?php

namespace Rma\Tests\Unit\DataAccess;

use Exception;
use Rma\DataAccess\CampaignsApi;
use Rma\DataAccess\Exceptions\MissingProfileCodeException;
use Rma\Interfaces\ApiClientInterface;
use Rma\Interfaces\CacheInterface;
use Rma\Tests\TestCase;

/**
 * Behavior tests for CampaignsApi (property listing retrieval with caching)
 *
 * Focuses on WHY CampaignsApi exists: to efficiently retrieve and cache active
 * property listings for agents and agencies with graceful error handling,
 * pagination support, and unique Status field validation.
 */
class CampaignsApiTest extends TestCase
{
	private $mockCache;
	private $mockApiClient;
	private CampaignsApi $campaignsApi;

	protected function setUp(): void
	{
		parent::setUp();

		$this->mockCache = $this->createMock(CacheInterface::class);
		$this->mockApiClient = $this->createMock(ApiClientInterface::class);
		$this->campaignsApi = new CampaignsApi($this->mockCache, $this->mockApiClient);
	}

	/**
	 * Listing Retrieval
	 */

	/**
	 * Test that active listings are retrieved successfully for agents
	 *
	 * Why: The primary use case is displaying agent property listings on their
	 * website. This tests the core business value: fetching current campaigns
	 * to show prospective buyers what properties the agent is selling.
	 */
	public function test_retrieves_active_listings_for_agent_successfully()
	{
		$listingsData = [
			[
				'Id' => 1,
				'Address' => '123 Main St',
				'Price' => 850000,
				'Bedrooms' => 3,
				'Status' => 'For Sale',
			],
			[
				'Id' => 2,
				'Address' => '456 Oak Ave',
				'Price' => 1200000,
				'Bedrooms' => 4,
				'Status' => 'For Sale',
			],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('listing:agent-code-123:agent');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agent/agent-code-123/sales/listings',
				['take' => 9, 'skip' => 0, 'statuses' => ['Active', 'Sold']]
			)
			->willReturn($listingsData);

		$this->mockCache
			->expects($this->once())
			->method('store')
			->with('listing:agent-code-123:agent', $listingsData);

		$result = $this->campaignsApi->get_active_campaigns('agent-code-123', 'agent', ['Active', 'Sold'], 9, 0);

		$this->assertIsArray($result);
		$this->assertCount(2, $result);
		$this->assertEquals('123 Main St', $result[0]['Address']);
		$this->assertEquals(850000, $result[0]['Price']);
	}

	/**
	 * Test that active listings are retrieved successfully for agencies
	 *
	 * Why: Agencies have different API endpoint structure. The path construction
	 * must handle agency type: "agency/{code}/sales/listings" instead of
	 * "agent/{code}/sales/listings". Agencies typically display all office listings.
	 */
	public function test_retrieves_active_listings_for_agency_successfully()
	{
		$agencyListings = [
			[
				'Id' => 10,
				'Address' => '789 Business Blvd',
				'Price' => 2500000,
				'PropertyType' => 'Commercial',
			],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('listing:best-realty:agency');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agency/best-realty/sales/listings',
				['take' => 9, 'skip' => 0, 'statuses' => ['Active', 'Sold']]
			)
			->willReturn($agencyListings);

		$result = $this->campaignsApi->get_active_campaigns('best-realty', 'agency', ['Active', 'Sold'], 9, 0);

		$this->assertIsArray($result);
		$this->assertEquals('789 Business Blvd', $result[0]['Address']);
	}

	/**
	 * Test that custom pagination parameters are applied correctly
	 *
	 * Why: Listing carousels need pagination for performance (don't load dozens
	 * of listings at once). Tests verify take/skip parameters are passed correctly
	 * to API for load-more functionality and infinite scroll patterns.
	 */
	public function test_applies_custom_pagination_parameters_correctly()
	{
		$paginatedListings = [
			['Id' => 20, 'Address' => 'Property 20'],
			['Id' => 21, 'Address' => 'Property 21'],
			['Id' => 22, 'Address' => 'Property 22'],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('listing:agent-code:agent');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agent/agent-code/sales/listings',
				['take' => 3, 'skip' => 20, 'statuses' => ['Active', 'Sold']]
			)
			->willReturn($paginatedListings);

		$result = $this->campaignsApi->get_active_campaigns('agent-code', 'agent', ['Active', 'Sold'], 3, 20);

		$this->assertCount(3, $result);
		$this->assertEquals(20, $result[0]['Id']);
	}

	/**
	 * Test that default pagination is used when not specified
	 *
	 * Why: Most blocks/shortcodes use default pagination (9 items, skip 0).
	 * Verifies that ValidationConstants defaults are applied correctly when
	 * callers don't specify custom pagination.
	 */
	public function test_uses_default_pagination_when_not_specified()
	{
		$defaultListings = [
			['Id' => 1],
			['Id' => 2],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('listing:agent-code:agent');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agent/agent-code/sales/listings',
				['take' => 9, 'skip' => 0, 'statuses' => ['Active', 'Sold']]
			)
			->willReturn($defaultListings);

		$result = $this->campaignsApi->get_active_campaigns('agent-code', 'agent');

		$this->assertIsArray($result);
	}

	/**
	 * Cache-First Strategy
	 */

	/**
	 * Test that cached listings are returned immediately when available
	 *
	 * Why: Cache-first strategy improves page load performance by avoiding
	 * redundant API calls. When listings are cached, they should be returned
	 * immediately without touching the API client. Critical for high-traffic sites.
	 */
	public function test_returns_cached_listings_immediately_when_available()
	{
		$cachedListings = [
			['Id' => 100, 'Address' => 'Cached Property 1', 'Price' => 750000],
			['Id' => 101, 'Address' => 'Cached Property 2', 'Price' => 950000],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('listing:cached-agent:agent');

		$this->mockCache
			->expects($this->once())
			->method('retrieve_or_fail')
			->with('listing:cached-agent:agent')
			->willReturn($cachedListings);

		// API client should NOT be called when cache hit occurs
		$this->mockApiClient
			->expects($this->never())
			->method('get');

		$result = $this->campaignsApi->get_active_campaigns('cached-agent', 'agent', ['Active', 'Sold'], 9, 0);

		$this->assertSame($cachedListings, $result);
	}

	/**
	 * Test that API response is stored in cache after successful fetch
	 *
	 * Why: Subsequent requests for the same listings should use cached data.
	 * Storing after successful fetch ensures cache is populated for next request,
	 * reducing load on RateMyAgent API and improving WordPress site performance.
	 */
	public function test_stores_api_response_in_cache_after_successful_fetch()
	{
		$freshListings = [
			['Id' => 200, 'Address' => 'New Listing', 'Price' => 600000],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('listing:new-agent:agent');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willReturn($freshListings);

		// Verify cache->store is called with correct key and data
		$this->mockCache
			->expects($this->once())
			->method('store')
			->with(
				$this->equalTo('listing:new-agent:agent'),
				$this->equalTo($freshListings)
			);

		$this->campaignsApi->get_active_campaigns('new-agent', 'agent', ['Active', 'Sold'], 9, 0);
	}

	/**
	 * Test that unique cache keys are generated per profile and type
	 *
	 * Why: Agent and agency listings are different datasets that must not
	 * collide in cache. Cache key must include both profile code and type
	 * to prevent returning agent listings when agency listings are requested.
	 */
	public function test_generates_unique_cache_keys_per_profile_and_type()
	{
		$this->mockCache
			->expects($this->once())
			->method('generate_key')
			->with(['listing', 'agency-code-456', 'agency', 'Active,Sold'])
			->willReturn('listing:agency-code-456:agency:Active,Sold');

		$this->mockCache
			->method('retrieve_or_fail')
			->willReturn([]);

		$this->campaignsApi->get_active_campaigns('agency-code-456', 'agency', ['Active', 'Sold'], 9, 0);
	}

	/**
	 * Application-Level Status Checking
	 */

	/**
	 * Test that empty array is returned when response Status field is not 200
	 *
	 * Why: CampaignsApi has unique logic to check Status property in response
	 * body. The API can return HTTP 200 OK but include Status=403 or other
	 * error codes in the body to indicate application-level errors (e.g.,
	 * profile not found, access denied). Must handle gracefully without caching.
	 */
	public function test_returns_empty_array_when_response_status_field_is_not_200()
	{
		$errorResponse = (object)[
			'Status' => 403,
			'Message' => 'Profile not found or access denied',
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('listing:invalid-agent:agent');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willReturn($errorResponse);

		// Cache should NOT be called when Status !== 200
		$this->mockCache
			->expects($this->never())
			->method('store');

		$result = $this->campaignsApi->get_active_campaigns('invalid-agent', 'agent', ['Active', 'Sold'], 9, 0);

		$this->assertIsArray($result);
		$this->assertEmpty($result);
	}

	/**
	 * Input Validation
	 */

	/**
	 * Test that exception is thrown when profile code is empty
	 *
	 * Why: Empty profile code would result in invalid API endpoint
	 * (e.g., "agent//sales/listings"). Early validation prevents wasted API
	 * calls and provides clear error message for misconfigured blocks/shortcodes.
	 */
	public function test_throws_exception_when_profile_code_is_empty()
	{
		$this->expectException(MissingProfileCodeException::class);

		$this->campaignsApi->get_active_campaigns('', 'agent', ['Active', 'Sold'], 9, 0);
	}

	/**
	 * Error Handling
	 */

	/**
	 * Test that empty array is returned when API throws exception
	 *
	 * Why: API errors (404 Not Found, 500 Server Error, 403 Forbidden) should
	 * not break the WordPress website. Returning empty array allows graceful
	 * UI handling (show "no listings" message, hide carousel) rather than
	 * crashing the page or exposing error details to visitors.
	 */
	public function test_returns_empty_array_when_api_throws_exception()
	{
		$this->mockCache
			->method('generate_key')
			->willReturn('listing:error-agent:agent');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willThrowException(new Exception('API returned status code: 500'));

		$result = $this->campaignsApi->get_active_campaigns('error-agent', 'agent', ['Active', 'Sold'], 9, 0);

		$this->assertIsArray($result);
		$this->assertEmpty($result);
	}

	/**
	 * Test that empty array is returned on network failure
	 *
	 * Why: Network timeouts, DNS failures, SSL certificate errors should not
	 * crash the WordPress site. Graceful degradation is critical for production
	 * reliability. Empty array allows fallback UI (cached data if available,
	 * or "try again later" message) maintaining site availability.
	 */
	public function test_returns_empty_array_on_network_failure()
	{
		$this->mockCache
			->method('generate_key')
			->willReturn('listing:network-fail:agent');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willThrowException(new Exception('HTTP request failed: Connection timeout'));

		$result = $this->campaignsApi->get_active_campaigns('network-fail', 'agent', ['Active', 'Sold'], 9, 0);

		$this->assertIsArray($result);
		$this->assertEmpty($result);
	}

	/**
	 * Status Filtering
	 */

	/**
	 * Test that active only filter is applied correctly
	 *
	 * Why: Users need to display only active listings (properties currently for sale)
	 * without showing sold properties. This is important for agents who want to
	 * focus visitor attention on available properties.
	 */
	public function test_filters_active_listings_only()
	{
		$activeListings = [
			['Id' => 1, 'Address' => '123 Main St', 'Status' => 'Active'],
			['Id' => 2, 'Address' => '456 Oak Ave', 'Status' => 'Active'],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('listing:agent-code:agent:Active');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agent/agent-code/sales/listings',
				['take' => 9, 'skip' => 0, 'statuses' => ['Active']]
			)
			->willReturn($activeListings);

		$result = $this->campaignsApi->get_active_campaigns('agent-code', 'agent', ['Active'], 9, 0);

		$this->assertIsArray($result);
		$this->assertCount(2, $result);
	}

	/**
	 * Test that sold only filter is applied correctly
	 *
	 * Why: Agents want to showcase their sales history by displaying sold
	 * properties. This builds credibility and demonstrates market expertise
	 * to potential clients.
	 */
	public function test_filters_sold_listings_only()
	{
		$soldListings = [
			['Id' => 10, 'Address' => '789 Park Lane', 'Status' => 'Sold'],
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('listing:agent-code:agent:Sold');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with(
				'agent/agent-code/sales/listings',
				['take' => 9, 'skip' => 0, 'statuses' => ['Sold']]
			)
			->willReturn($soldListings);

		$result = $this->campaignsApi->get_active_campaigns('agent-code', 'agent', ['Sold'], 9, 0);

		$this->assertIsArray($result);
		$this->assertCount(1, $result);
	}

	/**
	 * Test that cache keys include status filter to prevent collisions
	 *
	 * Why: Different status filters return different datasets. Cache keys
	 * must include statuses to prevent returning active listings when sold
	 * listings are requested, and vice versa.
	 */
	public function test_cache_keys_include_status_filter()
	{
		$this->mockCache
			->expects($this->once())
			->method('generate_key')
			->with(['listing', 'agent-code', 'agent', 'Active'])
			->willReturn('listing:agent-code:agent:Active');

		$this->mockCache
			->method('retrieve_or_fail')
			->willReturn([]);

		$this->campaignsApi->get_active_campaigns('agent-code', 'agent', ['Active'], 9, 0);
	}
}
