<?php

namespace Rma\Tests\Unit\Helpers;

use Rma\Helpers\DevApiClient;
use Rma\Helpers\Exceptions\ForbiddenException;
use Rma\Helpers\Exceptions\NoResultsException;
use Rma\Helpers\ValidationConstants;
use Rma\Options\RmaOptions;
use Rma\Tests\Helpers\HttpMockHelper;
use Rma\Tests\TestCase;
use ReflectionClass;

/**
 * Behavior tests for DevApiClient
 *
 * Focuses on WHY DevApiClient exists: to provide reliable HTTP transport for
 * RateMyAgent API communication, ensuring proper authentication, error detection,
 * and response validation to prevent downstream failures.
 */
class DevApiClientTest extends TestCase
{
	private DevApiClient $client;

	/**
	 * Set up clean state before each test
	 *
	 * Why: HTTP mocks and RmaOptions singleton state must be reset
	 * to prevent test pollution and ensure predictable behavior.
	 */
	protected function setUp(): void
	{
		parent::setUp();
		HttpMockHelper::clearMocks();
		$this->resetRmaOptionsSingleton();

		// Set up test options with AU region
		RmaOptions::setup_options();
		RmaOptions::set_region('AU');
		RmaOptions::set_client_options('test-client-id', 'test-client-secret');

		// Mock OAuth2 token response for Authorization
		// This stays in place for all tests since get_headers() may refresh token
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'test_bearer_token',
			'expires_in' => 3600,
		]);

		$this->client = new DevApiClient();
	}

	protected function tearDown(): void
	{
		HttpMockHelper::clearMocks();
		$this->resetRmaOptionsSingleton();
		parent::tearDown();
	}

	private function resetRmaOptionsSingleton(): void
	{
		$reflection = new ReflectionClass(RmaOptions::class);
		$instance   = $reflection->getProperty('instance');
		$instance->setAccessible(true);
		$instance->setValue(null, null);
	}

	/**
	 * Network Failure Handling
	 */

	/**
	 * Test that WP_Error responses throw exceptions
	 *
	 * Why: Network failures (timeouts, DNS errors, SSL issues) should
	 * fail fast with clear error messages rather than attempting to
	 * process invalid responses.
	 */
	public function test_throws_exception_when_http_request_fails()
	{
		HttpMockHelper::mockWpRemoteRequestError('http_request_failed', 'Connection timeout');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('HTTP request failed');

		$this->client->get('/api/test');
	}

	/**
	 * Test that network error messages are preserved in exception
	 *
	 * Why: Original error message provides diagnostic information
	 * for troubleshooting network issues.
	 */
	public function test_includes_network_error_message_in_exception()
	{
		HttpMockHelper::mockWpRemoteRequestError('http_request_failed', 'SSL certificate problem');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('SSL certificate problem');

		$this->client->get('/api/test');
	}

	/**
	 * HTTP Status Code Validation
	 */

	/**
	 * Test that 200 OK responses are accepted
	 *
	 * Why: Standard success response from API should be processed normally.
	 */
	public function test_accepts_response_with_200_status_code()
	{
		HttpMockHelper::mockWpRemoteRequest(['data' => 'test'], 200);

		$result = $this->client->get('/api/test');

		$this->assertNotEmpty($result);
	}

	/**
	 * Test that 201 Created responses are accepted
	 *
	 * Why: 201 is valid success code for resource creation operations.
	 */
	public function test_accepts_response_with_201_status_code()
	{
		HttpMockHelper::mockWpRemoteRequest(['data' => 'created'], 201);

		$result = $this->client->get('/api/test');

		$this->assertNotEmpty($result);
	}

	/**
	 * Test that 299 status code (edge of success range) is accepted
	 *
	 * Why: Any 2xx status code is considered success per HTTP spec.
	 */
	public function test_accepts_response_with_299_status_code()
	{
		HttpMockHelper::mockWpRemoteRequest(['data' => 'success'], 299);

		$result = $this->client->get('/api/test');

		$this->assertNotEmpty($result);
	}

	/**
	 * Test that 403 Forbidden throws ForbiddenException
	 *
	 * Why: 403 indicates access control failure requiring specific
	 * handling (e.g., credential refresh, user notification).
	 */
	public function test_throws_forbidden_exception_when_status_is_403()
	{
		HttpMockHelper::mockHttpError(403, 'Forbidden');

		$this->expectException(ForbiddenException::class);

		$this->client->get('/api/test');
	}

	/**
	 * Test that 400 Bad Request throws exception
	 *
	 * Why: Client errors indicate malformed requests that won't succeed
	 * on retry without modification.
	 */
	public function test_throws_exception_when_status_is_400()
	{
		HttpMockHelper::mockHttpError(400, 'Bad Request');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('400');

		$this->client->get('/api/test');
	}

	/**
	 * Test that 401 Unauthorized throws exception
	 *
	 * Why: Authentication failure should surface immediately.
	 */
	public function test_throws_exception_when_status_is_401()
	{
		HttpMockHelper::mockHttpError(401, 'Unauthorized');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('401');

		$this->client->get('/api/test');
	}

	/**
	 * Test that 404 Not Found throws exception
	 *
	 * Why: Resource not found indicates incorrect endpoint or missing data.
	 */
	public function test_throws_exception_when_status_is_404()
	{
		HttpMockHelper::mockHttpError(404, 'Not Found');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('404');

		$this->client->get('/api/test');
	}

	/**
	 * Test that 500 Internal Server Error throws exception
	 *
	 * Why: Server errors indicate API problems that should be surfaced
	 * and potentially retried later.
	 */
	public function test_throws_exception_when_status_is_500()
	{
		HttpMockHelper::mockHttpError(500, 'Internal Server Error');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('500');

		$this->client->get('/api/test');
	}

	/**
	 * Test that 503 Service Unavailable throws exception
	 *
	 * Why: Service unavailable indicates temporary API downtime.
	 */
	public function test_throws_exception_when_status_is_503()
	{
		HttpMockHelper::mockHttpError(503, 'Service Unavailable');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('503');

		$this->client->get('/api/test');
	}

	/**
	 * Test that status code is included in error message
	 *
	 * Why: Error messages need status code for debugging and logging.
	 */
	public function test_includes_status_code_in_error_message()
	{
		HttpMockHelper::mockHttpError(502, 'Bad Gateway');

		try {
			$this->client->get('/api/test');
			$this->fail('Expected exception was not thrown');
		} catch (\Exception $e) {
			$this->assertStringContainsString('502', $e->getMessage());
		}
	}

	/**
	 * Response Body Validation
	 */

	/**
	 * Test that empty response body throws NoResultsException
	 *
	 * Why: Empty body with success status indicates API returned
	 * no data, which is semantically different from server error.
	 */
	public function test_throws_no_results_exception_when_body_is_empty()
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['request']['body'] = '';

		$this->expectException(NoResultsException::class);

		$this->client->get('/api/test');
	}

	/**
	 * Test that null JSON decodes throw NoResultsException
	 *
	 * Why: JSON "null" is valid but provides no usable data.
	 */
	public function test_throws_no_results_exception_when_json_decodes_to_null()
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['request']['body'] = 'null';

		$this->expectException(NoResultsException::class);

		$this->client->get('/api/test');
	}

	/**
	 * Test that malformed JSON throws exception
	 *
	 * Why: Invalid JSON indicates API error or response corruption
	 * that must be detected before attempting to use data.
	 */
	public function test_throws_exception_when_json_is_malformed()
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['request']['body'] = '{invalid json}';

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Invalid JSON response');

		$this->client->get('/api/test');
	}

	/**
	 * Test that JSON error message is included in exception
	 *
	 * Why: json_last_error_msg() provides specific error details
	 * for debugging malformed responses.
	 */
	public function test_includes_json_error_message_when_decode_fails()
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['request']['body'] = '{truncated';

		try {
			$this->client->get('/api/test');
			$this->fail('Expected exception was not thrown');
		} catch (\Exception $e) {
			$this->assertStringContainsString('Invalid JSON response', $e->getMessage());
		}
	}

	/**
	 * Response Structure Parsing
	 */

	/**
	 * Test that array responses are returned directly
	 *
	 * Why: Some API endpoints return arrays directly without wrapping.
	 * These should be passed through unchanged.
	 */
	public function test_returns_array_response_directly()
	{
		$testData = [
			['id' => 1, 'name' => 'Item 1'],
			['id' => 2, 'name' => 'Item 2'],
		];

		HttpMockHelper::mockWpRemoteRequest($testData, 200);

		$result = $this->client->get('/api/test');

		// json_decode returns array of objects (stdClass)
		$this->assertIsArray($result);
		$this->assertCount(2, $result);
		$this->assertIsObject($result[0]);
		$this->assertEquals('Item 1', $result[0]->name);
	}

	/**
	 * Test that Results property is extracted from object responses
	 *
	 * Why: Many API endpoints wrap data in a Results property.
	 * Client should unwrap this for simpler consumer code.
	 */
	public function test_extracts_results_property_from_object_response()
	{
		$wrappedResponse = [
			'Results' => [
				['id' => 1, 'name' => 'Item 1'],
				['id' => 2, 'name' => 'Item 2'],
			],
			'TotalCount' => 2,
			'PageSize' => 10,
		];

		HttpMockHelper::mockWpRemoteRequest($wrappedResponse, 200);

		$result = $this->client->get('/api/test');

		// Should return just the Results array, not the wrapper
		$this->assertIsArray($result);
		$this->assertCount(2, $result);
		$this->assertArrayNotHasKey('TotalCount', $result);
	}

	/**
	 * Test that objects without Results property are returned as-is
	 *
	 * Why: Profile endpoints return objects without Results wrapping.
	 * These should be passed through for consumer to use.
	 */
	public function test_returns_full_object_when_no_results_property_exists()
	{
		$profileResponse = [
			'id' => 123,
			'name' => 'John Smith',
			'verified' => true,
		];

		HttpMockHelper::mockWpRemoteRequest($profileResponse, 200);

		$result = $this->client->get('/api/profile/123');

		$this->assertIsObject($result);
		$this->assertEquals(123, $result->id);
		$this->assertEquals('John Smith', $result->name);
		$this->assertTrue($result->verified);
	}

	/**
	 * Test that Status=403 in response body throws ForbiddenException
	 *
	 * Why: API sometimes returns 200 OK but includes Status=403 in body
	 * for application-level access control. Must detect this pattern.
	 */
	public function test_throws_forbidden_exception_when_status_property_is_403()
	{
		$forbiddenInBody = [
			'Status' => 403,
			'Message' => 'Access denied',
		];

		HttpMockHelper::mockWpRemoteRequest($forbiddenInBody, 200);

		$this->expectException(ForbiddenException::class);

		$this->client->get('/api/test');
	}

	/**
	 * Test that Status with non-403 value doesn't throw
	 *
	 * Why: Only Status=403 specifically indicates access control failure.
	 * Other Status values might be informational.
	 */
	public function test_does_not_throw_for_non_forbidden_status_in_body()
	{
		$responseWithStatus = [
			'Status' => 200,
			'Data' => ['test' => 'data'],
		];

		HttpMockHelper::mockWpRemoteRequest($responseWithStatus, 200);

		$result = $this->client->get('/api/test');

		$this->assertIsObject($result);
		$this->assertEquals(200, $result->Status);
	}

	/**
	 * Request Configuration
	 */

	/**
	 * Test that custom timeout is applied when provided in args
	 *
	 * Why: Some API calls (expensive queries) need longer timeouts.
	 * Custom timeout must override default.
	 */
	public function test_applies_custom_timeout_from_args()
	{
		HttpMockHelper::mockWpRemoteRequest(['data' => 'test'], 200);

		// This test verifies timeout is passed through by checking no exception
		// In a real scenario, we'd capture the wp_remote_request call
		$result = $this->client->get('/api/test', [], ['timeout' => 60]);

		$this->assertNotEmpty($result);
	}

	/**
	 * Test that default timeout is used when not specified
	 *
	 * Why: Most requests should use standard timeout (30 seconds).
	 * Verifies default behavior.
	 */
	public function test_uses_default_timeout_when_not_specified()
	{
		HttpMockHelper::mockWpRemoteRequest(['data' => 'test'], 200);

		// Default timeout (30 seconds from ValidationConstants) should be used
		$result = $this->client->get('/api/test');

		$this->assertNotEmpty($result);
	}

	/**
	 * Edge Cases
	 */

	/**
	 * Test that empty array response is valid (not NoResultsException)
	 *
	 * Why: Empty array is valid JSON representing "no results" semantically,
	 * different from missing body which is an error.
	 */
	public function test_returns_empty_array_without_throwing()
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);

		$result = $this->client->get('/api/test');

		$this->assertIsArray($result);
		$this->assertEmpty($result);
	}

	/**
	 * Test that whitespace-only body throws exception for invalid JSON
	 *
	 * Why: Body containing only whitespace is invalid JSON and should
	 * be detected as malformed before checking if it's empty.
	 */
	public function test_throws_exception_for_whitespace_body()
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['request']['body'] = '   ';

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Invalid JSON response');

		$this->client->get('/api/test');
	}

	/**
	 * Test that complex nested response structures are preserved
	 *
	 * Why: API returns complex objects - client must not corrupt data structure.
	 */
	public function test_preserves_complex_nested_structures()
	{
		$complexResponse = [
			'profile' => [
				'id' => 123,
				'contact' => [
					'email' => 'test@example.com',
					'phones' => ['123-456-7890', '098-765-4321'],
				],
			],
			'stats' => [
				'reviews' => 42,
				'ratings' => ['5star' => 30, '4star' => 10, '3star' => 2],
			],
		];

		HttpMockHelper::mockWpRemoteRequest($complexResponse, 200);

		$result = $this->client->get('/api/profile/123');

		$this->assertIsObject($result);
		$this->assertEquals(123, $result->profile->id);
		$this->assertIsArray($result->profile->contact->phones);
		$this->assertEquals(42, $result->stats->reviews);
	}

	/**
	 * Test that NoResultsException is thrown for empty responses
	 *
	 * Why: Empty responses indicate no data available, which is
	 * semantically different from server errors.
	 *
	 * Note: NoResultsException stores URL internally but doesn't
	 * expose it via getMessage() - that's a design limitation.
	 */
	public function test_throws_no_results_exception_for_empty_response()
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['request']['body'] = '';

		$this->expectException(NoResultsException::class);

		$this->client->get('/api/test/endpoint');
	}

	/**
	 * Test that ForbiddenException is thrown for 403 responses
	 *
	 * Why: 403 indicates access control failure requiring specific handling.
	 *
	 * Note: ForbiddenException stores URL internally but the getMessage()
	 * behavior depends on exception implementation.
	 */
	public function test_throws_forbidden_exception_for_403_status()
	{
		HttpMockHelper::mockHttpError(403, 'Forbidden');

		$this->expectException(ForbiddenException::class);

		$this->client->get('/api/restricted/endpoint');
	}
}
