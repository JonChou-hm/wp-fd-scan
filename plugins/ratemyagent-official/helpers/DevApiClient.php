<?php

namespace Rma\Helpers;

use Rma\DataAccess\Authorization;
use Rma\Helpers\Exceptions\ForbiddenException;
use Rma\Helpers\Exceptions\NoResultsException;
use Rma\Interfaces\ApiClientInterface;
use Rma\Options\RmaOptions;

class DevApiClient implements ApiClientInterface
{
	private Authorization $auth;
	private $region;

	public function __construct()
	{
		$this->auth   = new Authorization();
		$this->region = RmaOptions::get_options()->region;
	}

	/**
	 * Make GET request to API endpoint
	 *
	 * @param string $path   API endpoint path
	 * @param array  $params Query parameters
	 * @param array  $args   Request arguments
	 * @return mixed API response data
	 * @throws NoResultsException When API returns no results.
	 * @throws ForbiddenException When API returns 403 forbidden.
	 * @throws \Exception When HTTP request fails or API returns error.
	 */
	public function get($path, $params = [], $args = [])
	{
		$args['headers'] = $this->auth->get_headers();
		$args['timeout'] = $args['timeout'] ?? ValidationConstants::HTTP_TIMEOUT;
		$url             = UrlHelpers::get_dev_api_domain($path);
		$query_string    = $this->build_query_string($params);
		$response        = wp_remote_request($url . '?' . $query_string, $args);

		// Check for WP_Error
		if (is_wp_error($response)) {
			throw new \Exception('HTTP request failed: ' . esc_html($response->get_error_message()));
		}

		// Validate HTTP status code
		$status_code = wp_remote_retrieve_response_code($response);
		if ($status_code < ValidationConstants::HTTP_SUCCESS_MIN || $status_code > ValidationConstants::HTTP_SUCCESS_MAX) {
			if ($status_code === ValidationConstants::HTTP_FORBIDDEN) {
				throw new ForbiddenException(esc_html($url));
			}
			throw new \Exception('API returned status code: ' . esc_html((string) $status_code));
		}

		// Get body safely
		$body_raw = wp_remote_retrieve_body($response);
		if (empty($body_raw)) {
			throw new NoResultsException(esc_html($url));
		}

		$body = json_decode($body_raw);

		// Check for JSON decode errors
		if (json_last_error() !== JSON_ERROR_NONE) {
			throw new \Exception('Invalid JSON response: ' . esc_html(json_last_error_msg()));
		}

		if (is_null($body)) {
			throw new NoResultsException(esc_html($url));
		}

		if (is_array($body)) {
			return $body;
		}

		if (property_exists($body, "Status") && $body->Status === ValidationConstants::HTTP_FORBIDDEN) {
			throw new ForbiddenException(esc_html($url));
		}

		if (property_exists($body, "Results")) {
			return $body->Results;
		}

		return $body;
	}

	/**
	 * Build query string with proper handling for array parameters
	 *
	 * Converts arrays to repeated parameters (e.g., statuses=Active&statuses=Sold)
	 * instead of indexed format (statuses[0]=Active&statuses[1]=Sold)
	 *
	 * @param array $params Query parameters
	 * @return string Query string
	 * @since 1.7.0
	 */
	private function build_query_string(array $params): string
	{
		$parts = [];

		foreach ($params as $key => $value) {
			if (is_array($value)) {
				// For arrays, create repeated parameters
				foreach ($value as $item) {
					$parts[] = urlencode($key) . '=' . urlencode($item);
				}
			} else {
				$parts[] = urlencode($key) . '=' . urlencode($value);
			}
		}

		return implode('&', $parts);
	}
}
