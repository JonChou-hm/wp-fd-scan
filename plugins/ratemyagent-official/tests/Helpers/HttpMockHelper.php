<?php

namespace Rma\Tests\Helpers;

/**
 * Helper class for mocking WordPress HTTP functions in tests
 *
 * Provides convenient methods to set up mock responses for wp_remote_post,
 * wp_remote_request, and related WordPress HTTP API functions.
 */
class HttpMockHelper
{
	/**
	 * Mock a successful wp_remote_post response
	 *
	 * Why: Used for OAuth2 token requests and other POST operations.
	 * Tests need to simulate successful API authentication responses.
	 *
	 * @param array $response Response body data to encode as JSON
	 * @param int   $status_code HTTP status code (default 200)
	 * @return void
	 */
	public static function mockWpRemotePost(
		array $response = ['access_token' => 'test_token', 'expires_in' => 3600],
		int $status_code = 200
	): void {
		global $_mock_http_responses;
		$_mock_http_responses['post'] = [
			'response' => ['code' => $status_code, 'message' => self::getStatusMessage($status_code)],
			'body' => json_encode($response),
		];
	}

	/**
	 * Mock a successful wp_remote_request (GET) response
	 *
	 * Why: Used for API GET requests to fetch profiles, reviews, listings.
	 * Tests need to simulate successful API data responses.
	 *
	 * @param array $response Response body data to encode as JSON
	 * @param int   $status_code HTTP status code (default 200)
	 * @return void
	 */
	public static function mockWpRemoteRequest(
		array $response,
		int $status_code = 200
	): void {
		global $_mock_http_responses;
		$_mock_http_responses['request'] = [
			'response' => ['code' => $status_code, 'message' => self::getStatusMessage($status_code)],
			'body' => json_encode($response),
		];
	}

	/**
	 * Mock a WP_Error response for wp_remote_post
	 *
	 * Why: Tests need to verify error handling when HTTP requests fail
	 * (network errors, timeouts, DNS failures, etc.).
	 *
	 * @param string $error_code Error code for WP_Error
	 * @param string $error_message Error message for WP_Error
	 * @return void
	 */
	public static function mockWpRemotePostError(
		string $error_code = 'http_request_failed',
		string $error_message = 'Request failed'
	): void {
		global $_mock_http_responses;
		$_mock_http_responses['post'] = new \WP_Error($error_code, $error_message);
	}

	/**
	 * Mock a WP_Error response for wp_remote_request
	 *
	 * Why: Tests need to verify error handling when API requests fail.
	 *
	 * @param string $error_code Error code for WP_Error
	 * @param string $error_message Error message for WP_Error
	 * @return void
	 */
	public static function mockWpRemoteRequestError(
		string $error_code = 'http_request_failed',
		string $error_message = 'Request failed'
	): void {
		global $_mock_http_responses;
		$_mock_http_responses['request'] = new \WP_Error($error_code, $error_message);
	}

	/**
	 * Mock an HTTP error status code response
	 *
	 * Why: API can return various HTTP error codes (403 Forbidden, 500 Internal Server Error, etc.).
	 * Tests need to verify proper handling of different error scenarios.
	 *
	 * @param int    $status_code HTTP error status code (e.g., 403, 500)
	 * @param string $body Response body (default empty)
	 * @param string $type Request type ('post' or 'request')
	 * @return void
	 */
	public static function mockHttpError(
		int $status_code,
		string $body = '',
		string $type = 'request'
	): void {
		global $_mock_http_responses;
		$_mock_http_responses[$type] = [
			'response' => ['code' => $status_code, 'message' => self::getStatusMessage($status_code)],
			'body' => $body,
		];
	}

	/**
	 * Clear all mock responses
	 *
	 * Why: Tests need clean state between test cases to prevent pollution.
	 *
	 * @return void
	 */
	public static function clearMocks(): void
	{
		global $_mock_http_responses;
		$_mock_http_responses = [];
	}

	/**
	 * Get HTTP status message for a given status code
	 *
	 * @param int $code HTTP status code
	 * @return string HTTP status message
	 */
	private static function getStatusMessage(int $code): string
	{
		$messages = [
			200 => 'OK',
			201 => 'Created',
			204 => 'No Content',
			400 => 'Bad Request',
			401 => 'Unauthorized',
			403 => 'Forbidden',
			404 => 'Not Found',
			500 => 'Internal Server Error',
			502 => 'Bad Gateway',
			503 => 'Service Unavailable',
		];

		return $messages[$code] ?? 'Unknown';
	}
}
