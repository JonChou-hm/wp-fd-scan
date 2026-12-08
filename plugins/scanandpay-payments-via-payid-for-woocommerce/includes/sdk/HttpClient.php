<?php

declare(strict_types=1);

namespace ScanAndPay;

use ScanAndPay\Exceptions\ApiException;
use ScanAndPay\Exceptions\AuthenticationException;
use ScanAndPay\Exceptions\ScanAndPayException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HttpClient
{
	public const VERSION = '0.1.0-woo';

	/** @var string */
	private $apiSecret;

	/** @var string */
	private $baseUrl;

	/** @var int */
	private $timeoutSeconds;

	public function __construct(
		string $apiSecret,
		string $baseUrl,
		int $timeoutSeconds = 30
	) {
		if ( $apiSecret === '' ) {
			throw new \InvalidArgumentException( 'apiSecret must not be empty' );
		}
		if ( ! filter_var( $baseUrl, FILTER_VALIDATE_URL ) ) {
			throw new \InvalidArgumentException( 'baseUrl must be a valid URL' );
		}
		$this->apiSecret      = $apiSecret;
		$this->baseUrl         = $baseUrl;
		$this->timeoutSeconds = $timeoutSeconds;
	}

	/**
	 * @param string $path
	 * @param array  $body
	 * @return array
	 */
	public function post( string $path, array $body ): array {
		return $this->request( 'POST', $path, $body );
	}

	/**
	 * @param string $path
	 * @param array  $query
	 * @return array
	 */
	public function get( string $path, array $query = [] ): array {
		return $this->request( 'GET', $path, null, $query );
	}

	/**
	 * @param string $method
	 * @param string $path
	 * @param array|null $body
	 * @param array $query
	 * @return array
	 */
	private function request( string $method, string $path, ?array $body, array $query = [] ): array {
		$url = rtrim( $this->baseUrl, '/' ) . '/' . ltrim( $path, '/' );
		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		$args = [
			'method'      => $method,
			'timeout'     => $this->timeoutSeconds,
			'redirection' => 5,
			'httpversion' => '1.0',
			'blocking'    => true,
			'headers'     => [
				'X-Scanpay-Key' => $this->apiSecret,
				'Accept'        => 'application/json',
				'User-Agent'    => 'scanandpay-php-woo/' . self::VERSION,
			],
			'cookies'     => [],
		];

		if ( 'POST' === $method && null !== $body ) {
			$args['body']                    = wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			$args['headers']['Content-Type'] = 'application/json';
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			throw new ScanAndPayException( 'Network error: ' . $response->get_error_message() );
		}

		$statusCode   = (int) wp_remote_retrieve_response_code( $response );
		$responseBody = wp_remote_retrieve_body( $response );
		$decoded      = json_decode( $responseBody, true );

		if ( ! is_array( $decoded ) ) {
			throw new ApiException(
				'Non-JSON response from API',
				$statusCode,
				[ 'raw' => substr( (string) $responseBody, 0, 512 ) ]
			);
		}

		if ( 401 === $statusCode ) {
			throw new AuthenticationException(
				$decoded['error'] ?? 'Invalid API key'
			);
		}

		if ( $statusCode < 200 || $statusCode >= 300 ) {
			$message = $decoded['error']
				?? $decoded['message']
				?? sprintf( 'HTTP %d', $statusCode );
			throw new ApiException( (string) $message, $statusCode, $decoded );
		}

		return $decoded;
	}
}
