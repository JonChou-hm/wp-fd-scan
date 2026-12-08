<?php

namespace Rma\Tests\Helpers;

/**
 * Helper class for mocking RateMyAgent API responses in tests
 *
 * Why: Testing API client classes requires simulating various API response
 * scenarios without making actual HTTP requests. This helper builds on
 * HttpMockHelper to provide high-level API-specific mocking patterns.
 *
 * Usage:
 *   MockApiClient::mockProfileSuccess(['id' => 123, 'name' => 'John Smith']);
 *   MockApiClient::mockReviewsSuccess(['review1', 'review2']);
 *   MockApiClient::mockApiError(404, 'Not Found');
 */
class MockApiClient
{
	/**
	 * Mock a successful profile API response
	 *
	 * Why: ProfileApi returns unwrapped profile objects. Tests need to
	 * simulate successful profile retrieval for various agent types.
	 *
	 * @param array $profileData Profile data (will be converted to stdClass by JSON decode)
	 * @return void
	 */
	public static function mockProfileSuccess(array $profileData): void
	{
		HttpMockHelper::mockWpRemoteRequest($profileData, 200);
	}

	/**
	 * Mock a successful reviews API response with Results wrapper
	 *
	 * Why: ReviewsApi returns data wrapped in Results property.
	 * Tests need to simulate paginated review responses.
	 *
	 * @param array $reviews Array of review data
	 * @param int $totalCount Optional total count for pagination
	 * @return void
	 */
	public static function mockReviewsSuccess(
		array $reviews,
		int $totalCount = null
	): void {
		$response = [
			'Results' => $reviews,
			'TotalCount' => $totalCount ?? count($reviews),
			'PageSize' => 10, // Default page size
		];
		HttpMockHelper::mockWpRemoteRequest($response, 200);
	}

	/**
	 * Mock a successful listings API response with Results wrapper
	 *
	 * Why: CampaignsApi returns listings wrapped in Results property.
	 * Tests need to simulate active campaign responses.
	 *
	 * @param array $listings Array of listing data
	 * @param int $totalCount Optional total count for pagination
	 * @return void
	 */
	public static function mockListingsSuccess(
		array $listings,
		int $totalCount = null
	): void {
		$response = [
			'Results' => $listings,
			'TotalCount' => $totalCount ?? count($listings),
			'PageSize' => 10, // Default page size
		];
		HttpMockHelper::mockWpRemoteRequest($response, 200);
	}

	/**
	 * Mock a listings response with non-200 Status field
	 *
	 * Why: CampaignsApi checks Status property in response body and
	 * returns empty array when Status !== 200. Tests need to verify
	 * this application-level error handling.
	 *
	 * @param int $statusCode Status code in response body
	 * @param string $message Optional error message
	 * @return void
	 */
	public static function mockListingsErrorStatus(
		int $statusCode = 403,
		string $message = 'Forbidden'
	): void {
		$response = [
			'Status' => $statusCode,
			'Message' => $message,
		];
		HttpMockHelper::mockWpRemoteRequest($response, 200);
	}

	/**
	 * Mock an empty results response (valid but no data)
	 *
	 * Why: API returns Results wrapper with empty array when no data found.
	 * This is semantically different from an error - it's a successful
	 * response indicating "no results match your criteria".
	 *
	 * @return void
	 */
	public static function mockEmptyResults(): void
	{
		$response = [
			'Results' => [],
			'TotalCount' => 0,
			'PageSize' => 10,
		];
		HttpMockHelper::mockWpRemoteRequest($response, 200);
	}

	/**
	 * Mock a direct array response (no Results wrapper)
	 *
	 * Why: Some API endpoints return arrays directly without Results wrapper.
	 * DevApiClient passes these through unchanged.
	 *
	 * @param array $data Array of data to return
	 * @return void
	 */
	public static function mockArrayResponse(array $data): void
	{
		HttpMockHelper::mockWpRemoteRequest($data, 200);
	}

	/**
	 * Mock a 404 Not Found error
	 *
	 * Why: Profile or resource not found is a common scenario that
	 * API clients must handle gracefully (return null or empty array).
	 *
	 * @return void
	 */
	public static function mock404NotFound(): void
	{
		HttpMockHelper::mockHttpError(404, 'Not Found');
	}

	/**
	 * Mock a 403 Forbidden error (HTTP level)
	 *
	 * Why: Access control failures at HTTP level should trigger
	 * ForbiddenException. Tests verify proper exception handling.
	 *
	 * @return void
	 */
	public static function mock403Forbidden(): void
	{
		HttpMockHelper::mockHttpError(403, 'Forbidden');
	}

	/**
	 * Mock a 403 Forbidden in response body Status field
	 *
	 * Why: API sometimes returns 200 OK but includes Status=403 in body
	 * for application-level access control. DevApiClient must detect
	 * this pattern and throw ForbiddenException.
	 *
	 * @return void
	 */
	public static function mock403InResponseBody(): void
	{
		$response = [
			'Status' => 403,
			'Message' => 'Access denied - invalid credentials or permissions',
		];
		HttpMockHelper::mockWpRemoteRequest($response, 200);
	}

	/**
	 * Mock a 500 Internal Server Error
	 *
	 * Why: Server errors should be caught and logged. Tests verify that
	 * API clients return null/empty array rather than throwing exceptions.
	 *
	 * @return void
	 */
	public static function mock500ServerError(): void
	{
		HttpMockHelper::mockHttpError(500, 'Internal Server Error');
	}

	/**
	 * Mock a 503 Service Unavailable error
	 *
	 * Why: Temporary API downtime should be handled gracefully with
	 * fallback behavior (return cached data if available, or empty result).
	 *
	 * @return void
	 */
	public static function mock503ServiceUnavailable(): void
	{
		HttpMockHelper::mockHttpError(503, 'Service Unavailable');
	}

	/**
	 * Mock an empty response body (no data)
	 *
	 * Why: Empty body with success status should trigger NoResultsException
	 * in DevApiClient. Tests verify proper exception propagation.
	 *
	 * @return void
	 */
	public static function mockEmptyBody(): void
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['request']['body'] = '';
	}

	/**
	 * Mock a malformed JSON response
	 *
	 * Why: Corrupted or malformed API responses must be detected and
	 * handled gracefully. Tests verify proper error logging and fallback.
	 *
	 * @param string $invalidJson Invalid JSON string
	 * @return void
	 */
	public static function mockMalformedJson(string $invalidJson = '{invalid'): void
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['request']['body'] = $invalidJson;
	}

	/**
	 * Mock a null JSON response (valid JSON but null value)
	 *
	 * Why: "null" is valid JSON but provides no usable data.
	 * DevApiClient should throw NoResultsException.
	 *
	 * @return void
	 */
	public static function mockNullResponse(): void
	{
		HttpMockHelper::mockWpRemoteRequest([], 200);
		global $_mock_http_responses;
		$_mock_http_responses['request']['body'] = 'null';
	}

	/**
	 * Mock a network failure (WP_Error)
	 *
	 * Why: Network failures (timeout, DNS error, SSL failure) should
	 * be caught and logged by API clients, returning null or empty array.
	 *
	 * @param string $errorCode WP_Error code
	 * @param string $errorMessage WP_Error message
	 * @return void
	 */
	public static function mockNetworkFailure(
		string $errorCode = 'http_request_failed',
		string $errorMessage = 'Connection timeout'
	): void {
		HttpMockHelper::mockWpRemoteRequestError($errorCode, $errorMessage);
	}

	/**
	 * Mock OAuth token response for Authorization
	 *
	 * Why: API client tests need valid OAuth token to pass authentication.
	 * This mocks the identity server response that Authorization expects.
	 *
	 * @param string $accessToken Access token to return
	 * @param int $expiresIn Token TTL in seconds
	 * @return void
	 */
	public static function mockOAuthToken(
		string $accessToken = 'test_bearer_token',
		int $expiresIn = 3600
	): void {
		HttpMockHelper::mockWpRemotePost([
			'access_token' => $accessToken,
			'expires_in' => $expiresIn,
			'token_type' => 'Bearer',
			'scope' => 'api',
		]);
	}

	/**
	 * Mock a complete API scenario with auth and data
	 *
	 * Why: Most API client tests need both OAuth authentication and
	 * a data response. This convenience method sets up both in one call.
	 *
	 * @param array $apiResponse Response data to return from API
	 * @param bool $wrapInResults Whether to wrap response in Results property
	 * @return void
	 */
	public static function mockAuthenticatedApiCall(
		array $apiResponse,
		bool $wrapInResults = false
	): void {
		self::mockOAuthToken();

		if ($wrapInResults) {
			$wrapped = [
				'Results' => $apiResponse,
				'TotalCount' => count($apiResponse),
			];
			HttpMockHelper::mockWpRemoteRequest($wrapped, 200);
		} else {
			HttpMockHelper::mockWpRemoteRequest($apiResponse, 200);
		}
	}

	/**
	 * Clear all HTTP mocks
	 *
	 * Why: Tests need clean state between test cases. Should be called
	 * in setUp() and tearDown() to prevent mock pollution.
	 *
	 * @return void
	 */
	public static function clearMocks(): void
	{
		HttpMockHelper::clearMocks();
	}
}
