<?php

namespace Rma\Tests\Unit\DataAccess;

use Exception;
use Rma\DataAccess\ProfileApi;
use Rma\DataAccess\Exceptions\MissingProfileCodeException;
use Rma\Interfaces\ApiClientInterface;
use Rma\Interfaces\CacheInterface;
use Rma\Tests\TestCase;

/**
 * Behavior tests for ProfileApi (profile data retrieval with caching)
 *
 * Focuses on WHY ProfileApi exists: to efficiently retrieve and cache profile
 * data for agents, agencies, and mortgage brokers with cache-first strategy
 * and graceful error handling.
 */
class ProfileApiTest extends TestCase
{
	private $mockCache;
	private $mockApiClient;
	private ProfileApi $profileApi;

	protected function setUp(): void
	{
		parent::setUp();

		$this->mockCache = $this->createMock(CacheInterface::class);
		$this->mockApiClient = $this->createMock(ApiClientInterface::class);
		$this->profileApi = new ProfileApi($this->mockCache, $this->mockApiClient);
	}

	/**
	 * Profile Retrieval
	 */

	/**
	 * Test that agent profile is retrieved successfully
	 *
	 * Why: The most common use case is fetching agent profiles for display
	 * in review carousels and profile widgets. This is the core business value
	 * of the ProfileApi.
	 */
	public function test_retrieves_agent_profile_successfully()
	{
		$profileData = (object)[
			'Id' => 12345,
			'FirstName' => 'John',
			'LastName' => 'Smith',
			'ProfileCode' => 'john-smith-1234',
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('profile:agent:john-smith-1234');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with('agent/john-smith-1234/profile')
			->willReturn($profileData);

		$this->mockCache
			->expects($this->once())
			->method('store')
			->with('profile:agent:john-smith-1234', $profileData);

		$result = $this->profileApi->get_profile('john-smith-1234', 'agent');

		$this->assertIsObject($result);
		$this->assertEquals(12345, $result->Id);
		$this->assertEquals('John', $result->FirstName);
	}

	/**
	 * Test that agency profile is retrieved successfully
	 *
	 * Why: Agency profiles have different data structure and endpoint.
	 * The plugin must handle agency profile type for agency roster features.
	 */
	public function test_retrieves_agency_profile_successfully()
	{
		$agencyData = (object)[
			'Id' => 67890,
			'Name' => 'Best Realty Group',
			'ProfileCode' => 'best-realty',
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('profile:agency:best-realty');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with('agency/best-realty/profile')
			->willReturn($agencyData);

		$result = $this->profileApi->get_profile('best-realty', 'agency');

		$this->assertIsObject($result);
		$this->assertEquals('Best Realty Group', $result->Name);
	}

	/**
	 * Test that mortgage broker profile is retrieved successfully
	 *
	 * Why: Mortgage broker is the third supported profile type with
	 * specific endpoint format. Ensures endpoint construction handles
	 * multi-word profile types correctly.
	 */
	public function test_retrieves_mortgage_broker_profile_successfully()
	{
		$brokerData = (object)[
			'Id' => 11111,
			'FirstName' => 'Sarah',
			'LastName' => 'Johnson',
			'ProfileCode' => 'sarah-johnson-broker',
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('profile:mortgage-broker:sarah-johnson-broker');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with('mortgage-broker/sarah-johnson-broker/profile')
			->willReturn($brokerData);

		$result = $this->profileApi->get_profile('sarah-johnson-broker', 'mortgage-broker');

		$this->assertIsObject($result);
		$this->assertEquals('Sarah', $result->FirstName);
	}

	/**
	 * Cache-First Strategy
	 */

	/**
	 * Test that cached profile is returned when available
	 *
	 * Why: Cache-first strategy improves performance by avoiding redundant
	 * API calls. Cached profiles should be returned immediately without
	 * touching the API client.
	 */
	public function test_returns_cached_profile_when_available()
	{
		$cachedProfile = (object)[
			'Id' => 99999,
			'FirstName' => 'Cached',
			'LastName' => 'User',
		];

		$this->mockCache
			->method('generate_key')
			->willReturn('profile:agent:cached-user');

		$this->mockCache
			->expects($this->once())
			->method('retrieve_or_fail')
			->with('profile:agent:cached-user')
			->willReturn($cachedProfile);

		// API client should NOT be called
		$this->mockApiClient
			->expects($this->never())
			->method('get');

		$result = $this->profileApi->get_profile('cached-user', 'agent');

		$this->assertSame($cachedProfile, $result);
	}

	/**
	 * Test that API response is stored in cache after successful fetch
	 *
	 * Why: Subsequent requests for the same profile should use cached data.
	 * Storing after fetch ensures cache is populated for next request.
	 */
	public function test_stores_api_response_in_cache_after_successful_fetch()
	{
		$profileData = (object)['Id' => 12345];

		$this->mockCache
			->method('generate_key')
			->willReturn('profile:agent:test-code');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willReturn($profileData);

		// Verify cache->store is called with correct key and data
		$this->mockCache
			->expects($this->once())
			->method('store')
			->with(
				$this->equalTo('profile:agent:test-code'),
				$this->equalTo($profileData)
			);

		$this->profileApi->get_profile('test-code', 'agent');
	}

	/**
	 * Input Validation
	 */

	/**
	 * Test that exception is thrown when profile code is empty
	 *
	 * Why: Empty profile code would result in invalid API endpoint.
	 * Early validation prevents wasted API calls and provides clear
	 * error message for misconfigured blocks/shortcodes.
	 */
	public function test_throws_exception_when_profile_code_is_empty()
	{
		$this->mockCache
			->method('generate_key')
			->willReturn('profile:agent:');

		$this->expectException(MissingProfileCodeException::class);

		$this->profileApi->get_profile('', 'agent');
	}

	/**
	 * Test that profile code with hyphens and numbers is accepted
	 *
	 * Why: Real profile codes contain hyphens, numbers, and lowercase letters
	 * (e.g., 'john-smith-1234'). Validation should only reject empty strings.
	 */
	public function test_accepts_profile_code_with_special_characters()
	{
		$this->mockCache
			->method('generate_key')
			->willReturn('profile:agent:john-smith-1234');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->expects($this->once())
			->method('get')
			->with('agent/john-smith-1234/profile')
			->willReturn((object)['Id' => 123]);

		// Should not throw exception
		$result = $this->profileApi->get_profile('john-smith-1234', 'agent');

		$this->assertIsObject($result);
	}

	/**
	 * Error Handling
	 */

	/**
	 * Test that null is returned when API returns 404
	 *
	 * Why: Profile not found is a common scenario (wrong code, deleted profile).
	 * Returning null allows graceful handling in UI (show "profile not found"
	 * message) rather than breaking the page.
	 */
	public function test_returns_null_when_api_returns_404()
	{
		$this->mockCache
			->method('generate_key')
			->willReturn('profile:agent:nonexistent');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willThrowException(new Exception('API returned status code: 404'));

		$result = $this->profileApi->get_profile('nonexistent', 'agent');

		$this->assertNull($result);
	}

	/**
	 * Test that null is returned when API returns 500
	 *
	 * Why: Server errors should not break the website. Returning null
	 * allows fallback UI (show cached data, hide block, or display error)
	 * rather than throwing exception that crashes the page.
	 */
	public function test_returns_null_when_api_returns_500()
	{
		$this->mockCache
			->method('generate_key')
			->willReturn('profile:agent:test');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willThrowException(new Exception('API returned status code: 500'));

		$result = $this->profileApi->get_profile('test', 'agent');

		$this->assertNull($result);
	}

	/**
	 * Test that null is returned on network failure
	 *
	 * Why: Network timeouts, DNS failures, SSL errors should not crash
	 * the WordPress site. Graceful degradation is critical for production
	 * reliability.
	 */
	public function test_returns_null_on_network_failure()
	{
		$this->mockCache
			->method('generate_key')
			->willReturn('profile:agent:test');

		$this->mockCache
			->method('retrieve_or_fail')
			->willThrowException(new Exception('Cache miss'));

		$this->mockApiClient
			->method('get')
			->willThrowException(new Exception('HTTP request failed: Connection timeout'));

		$result = $this->profileApi->get_profile('test', 'agent');

		$this->assertNull($result);
	}

	/**
	 * Cache Key Generation
	 */

	/**
	 * Test that unique cache key is generated per profile code
	 *
	 * Why: Different profiles must be cached separately. Cache key must
	 * include profile code to prevent collision between different profiles.
	 */
	public function test_generates_unique_cache_key_per_profile_code()
	{
		$this->mockCache
			->expects($this->once())
			->method('generate_key')
			->with(['profile', 'agent', 'unique-code-123'])
			->willReturn('profile:agent:unique-code-123');

		$this->mockCache
			->method('retrieve_or_fail')
			->willReturn((object)['Id' => 123]);

		$this->profileApi->get_profile('unique-code-123', 'agent');
	}

	/**
	 * Test that unique cache key is generated per agent type
	 *
	 * Why: Same profile code might exist across different profile types
	 * (unlikely but possible). Agent type must be part of cache key to
	 * prevent returning agency data when agent data is requested.
	 */
	public function test_generates_unique_cache_key_per_agent_type()
	{
		$this->mockCache
			->expects($this->once())
			->method('generate_key')
			->with(['profile', 'agency', 'test-code'])
			->willReturn('profile:agency:test-code');

		$this->mockCache
			->method('retrieve_or_fail')
			->willReturn((object)['Id' => 456]);

		$this->profileApi->get_profile('test-code', 'agency');
	}
}
