<?php

declare(strict_types=1);

namespace ScanAndPay\Resources;

use ScanAndPay\HttpClient;
use ScanAndPay\PaymentSession;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SessionResource
{
	/** @var string */
	private $merchantId;

	/** @var HttpClient */
	private $http;

	public function __construct( string $merchantId, HttpClient $http ) {
		$this->merchantId = $merchantId;
		$this->http       = $http;
	}

	/**
	 * Creates a new payment session.
	 *
	 * Amount handling ported from the official PHP SDK: integer cents (1990 for $19.90).
	 */
	public function create(
		int $amountCents,
		string $platformOrderId,
		?string $payId,
		string $merchantName,
		?string $reference = null,
		string $source = 'api',
		string $currency = 'AUD'
	): PaymentSession {

		$body = [
			'merchantId'      => $this->merchantId,
			'platformOrderId' => $platformOrderId,
			'amountCents'     => $amountCents,
			'currency'        => $currency,
			'merchantName'    => $merchantName,
			'source'          => $source,
		];

		if ( null !== $reference ) {
			$body['reference'] = $reference;
		}

		$response = $this->http->post( '/createPaymentSession', $body );
		return PaymentSession::fromArray( $response );
	}

	/**
	 * Retrieves a payment session status.
	 */
	public function retrieve( string $sessionId ): PaymentSession {
		// str_starts_with polyfill for PHP 7.4
		if ( 0 !== strpos( $sessionId, 'SP_SESS_' ) ) {
			throw new \InvalidArgumentException( 'sessionId must start with SP_SESS_' );
		}

		$response = $this->http->get( '/getPaymentStatus', [ 'sessionId' => $sessionId ] );
		return PaymentSession::fromArray( $response );
	}
}
