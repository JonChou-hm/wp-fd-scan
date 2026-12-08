<?php

declare(strict_types=1);

namespace ScanAndPay;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Official Scan & Pay PHP client (WordPress / PHP 7.4 compatible).
 */
final class ScanAndPay
{
	public const DEFAULT_BASE_URL = 'https://api.scanandpay.com.au';

	/** @var Resources\SessionResource */
	public $sessions;

	/** @var HttpClient */
	private $http;

	/** @var string */
	private $merchantId;

	public function __construct(
		string $merchantId,
		string $apiSecret,
		?HttpClient $http = null,
		string $baseUrl = self::DEFAULT_BASE_URL
	) {
		if ( $merchantId === '' ) {
			throw new \InvalidArgumentException( 'merchantId must not be empty' );
		}

		$this->merchantId = $merchantId;
		$this->http       = $http ?? new HttpClient( $apiSecret, $baseUrl );
		$this->sessions   = new Resources\SessionResource( $this->merchantId, $this->http );
	}

	/**
	 * Health check — returns true if the API is reachable.
	 */
	public function ping(): bool {
		try {
			$response = $this->http->get( '/ping' );
			return ( $response['success'] ?? false ) === true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	public function getMerchantId(): string {
		return $this->merchantId;
	}
}
