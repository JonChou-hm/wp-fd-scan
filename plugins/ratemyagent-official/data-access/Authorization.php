<?php
/**
 * Authorization handler for OAuth2 authentication
 *
 * @package Rma\DataAccess
 * @since 1.0.0
 */

namespace Rma\DataAccess;

use Exception;
use Rma\Cache\Cache;
use Rma\DataAccess\Exceptions\InvalidAuthRequestException;
use Rma\DataAccess\Exceptions\MissingCredentialsException;
use Rma\Options\RmaOptions;

/**
 * Handles OAuth2 client credentials flow for RateMyAgent API
 *
 * @since 1.0.0
 */
class Authorization {
	private Cache $cache;

	private string $cacheKey = 'auth:token';

	public function __construct() {
		$this->cache = Cache::get_instance();
	}

	public function get_headers(): array {
		$options = RmaOptions::get_options();
		$token   = $this->get_token_from_cache_or_api( $options->client->id, $options->client->secret );

		return [ 'Authorization' => 'Bearer ' . $token ];
	}

	/**
	 * Test API credentials by requesting a token
	 *
	 * @param string $client_id     API client ID.
	 * @param string $client_secret API client secret.
	 * @return \stdClass Token response object
	 * @throws MissingCredentialsException When credentials are missing or invalid.
	 */
	public function test_token( string $client_id, string $client_secret ): \stdClass {
		return $this->request_token_from_api( $client_id, $client_secret );
	}

	private function get_token_from_cache_or_api( $client_id, $client_secret ): string {
		try {
			return $this->cache->retrieve_or_fail( $this->cacheKey );
		} catch ( Exception $e ) {
			$request = $this->request_token_from_api( $client_id, $client_secret );
			$this->cache->store( $this->cacheKey, $request->access_token, $request->expires_in );

			return $request->access_token;
		}
	}

	/**
	 * Request authentication token from API
	 *
	 * @param string $client_id     API client ID.
	 * @param string $client_secret API client secret.
	 * @return \stdClass Token response object
	 * @throws MissingCredentialsException When credentials are missing or invalid.
	 * @throws Exception When API request fails.
	 *
	 * @phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- Method can throw exceptions from called methods
	 */
	private function request_token_from_api( $client_id, $client_secret ): \stdClass {
		if ( ! $client_id || ! $client_secret ) {
			throw new MissingCredentialsException();
		}


		return $this->refresh_token( $client_id, $client_secret );
	}

	/**
	 * Refresh OAuth2 token using client credentials flow
	 *
	 * @param string $client_id     API client ID.
	 * @param string $client_secret API client secret.
	 * @return \stdClass Token response with access_token, expires_in, token_type, and scope
	 * @throws InvalidAuthRequestException When authentication request fails with non-200 status.
	 * @throws Exception When token response contains an error.
	 */
	private function refresh_token( string $client_id, string $client_secret ): \stdClass {
		$body = [
			"client_id"     => $client_id,
			"client_secret" => $client_secret,
			"audience"      => "developer.api",
			"grant_type"    => "client_credentials"
		];

		$args = [
			'method'  => 'POST',
			'headers' => [ 'Content-type: application/x-www-form-urlencoded' ],
			'body'    => $body,
		];

		$response = wp_remote_post( 'https://identity.ratemyagent.com/connect/token', $args );

		// If the status code is not 200, throw an error with the raw response body
		if ( isset( $response['response'] ) && $response['response']['code'] !== 200 ) {
			throw new InvalidAuthRequestException( esc_attr($response['response']['message']) );
		}

		$token_response = json_decode( $response['body'] );

		if ( isset( $token_response->error ) ) {
			$token_response = json_decode( $response['body'] );
			throw new Exception( esc_attr($token_response->error));
		}

		return $token_response;
	}
}
