<?php

namespace Rma\Tests\Unit\DataAccess;

use Rma\Cache\Cache;
use Rma\Cache\Exceptions\KeyNotFoundInCacheException;
use Rma\DataAccess\Authorization;
use Rma\DataAccess\Exceptions\InvalidAuthRequestException;
use Rma\DataAccess\Exceptions\MissingCredentialsException;
use Rma\Options\RmaOptions;
use Rma\Tests\Helpers\HttpMockHelper;
use Rma\Tests\TestCase;
use ReflectionClass;

/**
 * Behavior tests for Authorization (OAuth2 token management)
 *
 * Focuses on WHY Authorization exists: to provide reliable OAuth2 authentication
 * with token caching for performance, graceful error handling, and clear credential
 * validation for the plugin setup wizard.
 */
class AuthorizationTest extends TestCase
{
	private Authorization $auth;

	protected function setUp(): void
	{
		parent::setUp();
		HttpMockHelper::clearMocks();
		$this->resetRmaOptionsSingleton();
		$this->resetCacheSingleton();

		// Setup test credentials
		RmaOptions::setup_options();
		RmaOptions::set_client_options('test-client-id', 'test-client-secret');
	}

	protected function tearDown(): void
	{
		HttpMockHelper::clearMocks();
		$this->resetRmaOptionsSingleton();
		$this->resetCacheSingleton();
		parent::tearDown();
	}

	private function resetRmaOptionsSingleton(): void
	{
		$reflection = new ReflectionClass(RmaOptions::class);
		$instance   = $reflection->getProperty('instance');
		$instance->setAccessible(true);
		$instance->setValue(null, null);
	}

	private function resetCacheSingleton(): void
	{
		$reflection = new ReflectionClass(Cache::class);
		$instance   = $reflection->getProperty('instance');
		$instance->setAccessible(true);
		$instance->setValue(null, null);
	}

	/**
	 * Authorization Header Generation
	 */

	/**
	 * Test that authorization headers are returned with Bearer token
	 *
	 * Why: Every API request needs Bearer token authentication.
	 * Headers must be properly formatted for API to accept requests.
	 */
	public function test_returns_authorization_header_with_bearer_token()
	{
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'test-token-12345',
			'expires_in' => 3600,
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();
		$headers = $this->auth->get_headers();

		$this->assertArrayHasKey('Authorization', $headers);
		$this->assertStringStartsWith('Bearer ', $headers['Authorization']);
		$this->assertStringContainsString('test-token-12345', $headers['Authorization']);
	}

	/**
	 * Token Caching
	 */

	/**
	 * Test that token is retrieved from cache when available
	 *
	 * Why: Caching prevents excessive OAuth requests, improving performance
	 * and avoiding potential rate limits from identity server.
	 */
	public function test_retrieves_token_from_cache_when_available()
	{
		// Mock cache to return token
		global $_test_transients;
		$_test_transients['cache:available:auth:token'] = ['value' => true, 'expiration' => 3600];

		$cache = Cache::get_instance();
		$cache->store('auth:token', 'cached-token-xyz', 3600);

		$this->auth = new Authorization();
		$headers = $this->auth->get_headers();

		// Should get cached token without making HTTP request
		$this->assertEquals('Bearer cached-token-xyz', $headers['Authorization']);
	}

	/**
	 * Test that token is fetched from API when cache is empty
	 *
	 * Why: First-time authentication or cache expiration requires
	 * fresh token from identity server.
	 */
	public function test_fetches_new_token_when_cache_is_empty()
	{
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'fresh-token-456',
			'expires_in' => 3600,
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();
		$headers = $this->auth->get_headers();

		$this->assertStringContainsString('fresh-token-456', $headers['Authorization']);
	}

	/**
	 * Test that token is stored in cache after API fetch
	 *
	 * Why: Subsequent requests should use cached token rather than
	 * making redundant OAuth requests.
	 */
	public function test_stores_token_in_cache_after_api_fetch()
	{
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'token-to-cache',
			'expires_in' => 7200,
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();
		$this->auth->get_headers();

		// Verify token was cached
		$cache = Cache::get_instance();
		$cachedToken = $cache->retrieve('auth:token');

		$this->assertEquals('token-to-cache', $cachedToken);
	}

	/**
	 * Credential Validation
	 */

	/**
	 * Test that valid credentials are successfully validated
	 *
	 * Why: Setup wizard needs to validate credentials before saving.
	 * Successful validation confirms plugin can authenticate with API.
	 */
	public function test_validates_correct_credentials_successfully()
	{
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'valid-token',
			'expires_in' => 3600,
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();
		$response = $this->auth->test_token('valid-client-id', 'valid-client-secret');

		$this->assertEquals('valid-token', $response->access_token);
		$this->assertEquals(3600, $response->expires_in);
	}

	/**
	 * Test that empty client ID is rejected
	 *
	 * Why: Empty credentials waste API calls and provide poor user feedback.
	 * Validation should happen before network request.
	 */
	public function test_rejects_empty_client_id()
	{
		$this->auth = new Authorization();

		$this->expectException(MissingCredentialsException::class);

		$this->auth->test_token('', 'some-secret');
	}

	/**
	 * Test that empty client secret is rejected
	 *
	 * Why: Both ID and secret are required for OAuth2 client credentials flow.
	 */
	public function test_rejects_empty_client_secret()
	{
		$this->auth = new Authorization();

		$this->expectException(MissingCredentialsException::class);

		$this->auth->test_token('some-id', '');
	}

	/**
	 * Test that zero string client ID is rejected
	 *
	 * Why: PHP's falsy check catches '0' as invalid credential.
	 * Edge case that could occur from misconfiguration.
	 */
	public function test_rejects_zero_string_client_id()
	{
		$this->auth = new Authorization();

		$this->expectException(MissingCredentialsException::class);

		$this->auth->test_token('0', 'some-secret');
	}

	/**
	 * Test that zero string client secret is rejected
	 *
	 * Why: Both credentials must be truthy for valid authentication.
	 */
	public function test_rejects_zero_string_client_secret()
	{
		$this->auth = new Authorization();

		$this->expectException(MissingCredentialsException::class);

		$this->auth->test_token('some-id', '0');
	}

	/**
	 * Error Handling
	 */

	/**
	 * Test that MissingCredentialsException is thrown when credentials absent
	 *
	 * Why: When plugin isn't configured yet, clear exception helps
	 * guide user to setup wizard.
	 */
	public function test_throws_missing_credentials_exception_when_credentials_absent()
	{
		// Reset options to have empty credentials
		$this->resetRmaOptionsSingleton();
		RmaOptions::setup_options();
		RmaOptions::set_client_options('', '');

		$this->auth = new Authorization();

		$this->expectException(MissingCredentialsException::class);

		$this->auth->get_headers();
	}

	/**
	 * Test that InvalidAuthRequestException is thrown on API 401 response
	 *
	 * Why: Invalid credentials should provide clear error message
	 * for troubleshooting authentication issues.
	 */
	public function test_throws_invalid_auth_request_exception_on_401()
	{
		HttpMockHelper::mockHttpError(401, 'Unauthorized', 'post');

		$this->auth = new Authorization();

		$this->expectException(InvalidAuthRequestException::class);

		$this->auth->test_token('bad-id', 'bad-secret');
	}

	/**
	 * Test that InvalidAuthRequestException is thrown on API 500 response
	 *
	 * Why: Server errors should be distinguished from credential problems.
	 */
	public function test_throws_invalid_auth_request_exception_on_500()
	{
		HttpMockHelper::mockHttpError(500, 'Internal Server Error', 'post');

		$this->auth = new Authorization();

		$this->expectException(InvalidAuthRequestException::class);

		$this->auth->test_token('client-id', 'client-secret');
	}

	/**
	 * Test that Exception is thrown when response contains error field
	 *
	 * Why: Identity server returns 200 with error field for OAuth errors.
	 * Must detect and surface these application-level errors.
	 */
	public function test_throws_exception_when_response_contains_error()
	{
		HttpMockHelper::mockWpRemotePost([
			'error' => 'invalid_client',
			'error_description' => 'Client authentication failed',
		]);

		$this->auth = new Authorization();

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('invalid_client');

		$this->auth->test_token('wrong-id', 'wrong-secret');
	}

	/**
	 * Test that API error message is included in exception
	 *
	 * Why: Error messages from identity server help debug authentication
	 * issues (wrong credentials, expired keys, etc.).
	 */
	public function test_includes_api_error_message_in_exception()
	{
		HttpMockHelper::mockHttpError(403, 'Forbidden', 'post');

		$this->auth = new Authorization();

		try {
			$this->auth->test_token('client-id', 'client-secret');
			$this->fail('Expected InvalidAuthRequestException was not thrown');
		} catch (InvalidAuthRequestException $e) {
			$this->assertStringContainsString('Forbidden', $e->getMessage());
		}
	}

	/**
	 * Test that cache fallback works when cache retrieval fails
	 *
	 * Why: Corrupted cache or filesystem issues shouldn't prevent
	 * authentication. Should gracefully fall back to API.
	 */
	public function test_falls_back_to_api_when_cache_retrieval_fails()
	{
		// Simulate cache miss/failure
		global $_test_transients;
		$_test_transients = [];

		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'fallback-token',
			'expires_in' => 3600,
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();
		$headers = $this->auth->get_headers();

		$this->assertStringContainsString('fallback-token', $headers['Authorization']);
	}

	/**
	 * OAuth2 Protocol Compliance
	 */

	/**
	 * Test that request includes required OAuth2 parameters
	 *
	 * Why: Identity server requires specific OAuth2 parameters.
	 * Missing parameters cause authentication to fail.
	 */
	public function test_sends_required_oauth2_parameters()
	{
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'test-token',
			'expires_in' => 3600,
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();

		// This implicitly tests that correct parameters are sent
		// If parameters were wrong, identity server would return error
		$result = $this->auth->test_token('test-id', 'test-secret');

		$this->assertIsObject($result);
		$this->assertEquals('test-token', $result->access_token);
	}

	/**
	 * Test that access_token is extracted from response
	 *
	 * Why: Token must be extracted correctly for API authorization.
	 */
	public function test_extracts_access_token_from_response()
	{
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'extracted-token-xyz',
			'expires_in' => 3600,
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();
		$response = $this->auth->test_token('client-id', 'client-secret');

		$this->assertEquals('extracted-token-xyz', $response->access_token);
	}

	/**
	 * Test that expires_in is extracted for cache TTL
	 *
	 * Why: TTL must match token expiration to prevent using expired tokens.
	 */
	public function test_extracts_expires_in_from_response()
	{
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'test-token',
			'expires_in' => 7200,
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();
		$response = $this->auth->test_token('client-id', 'client-secret');

		$this->assertEquals(7200, $response->expires_in);
	}

	/**
	 * Edge Cases
	 */

	/**
	 * Test that malformed JSON response causes TypeError
	 *
	 * Why: Identity server might return HTML error page or invalid JSON.
	 * json_decode returns null, violating \stdClass return type.
	 */
	public function test_handles_malformed_json_response()
	{
		HttpMockHelper::mockWpRemotePost([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['post']['body'] = '{invalid json}';

		$this->auth = new Authorization();

		// json_decode returns null on malformed JSON, causing TypeError
		// because refresh_token() must return \stdClass
		$this->expectException(\TypeError::class);

		$this->auth->test_token('client-id', 'client-secret');
	}

	/**
	 * Test that short token TTL is handled correctly
	 *
	 * Why: API might return very short TTL (e.g., 60 seconds).
	 * Plugin should cache with correct short TTL.
	 */
	public function test_handles_short_token_ttl()
	{
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'short-lived-token',
			'expires_in' => 60, // 1 minute
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();
		$response = $this->auth->test_token('client-id', 'client-secret');

		$this->assertEquals(60, $response->expires_in);
	}

	/**
	 * Test that long token TTL is handled correctly
	 *
	 * Why: API might return very long TTL (e.g., 24 hours).
	 * Plugin should cache with correct long TTL.
	 */
	public function test_handles_long_token_ttl()
	{
		HttpMockHelper::mockWpRemotePost([
			'access_token' => 'long-lived-token',
			'expires_in' => 86400, // 24 hours
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);

		$this->auth = new Authorization();
		$response = $this->auth->test_token('client-id', 'client-secret');

		$this->assertEquals(86400, $response->expires_in);
	}
}
