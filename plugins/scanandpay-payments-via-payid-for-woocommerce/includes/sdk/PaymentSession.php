<?php

declare(strict_types=1);

namespace ScanAndPay;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Typed response from `createSession()` and `getStatus()`.
 */
final class PaymentSession
{
	/** @var string */
	public $sessionId;

	/** @var string */
	public $payUrl;

	/** @var string */
	public $qrUrl;

	/** @var string|null */
	public $payId;

	/** @var float */
	public $amount;

	/** @var string */
	public $currency;

	/** @var string */
	public $reference;

	/** @var string */
	public $status;

	/** @var string */
	public $uiState;

	/** @var string|null */
	public $expiresAt;

	/** @var string|null */
	public $merchantName;

	/** @var string|null */
	public $createdAt;

	/** @var string|null */
	public $paidAt;

	/** @var array */
	public $raw;

	public function __construct(
		string $sessionId,
		string $payUrl,
		string $qrUrl,
		?string $payId,
		float $amount,
		string $currency,
		string $reference,
		string $status,
		string $uiState,
		?string $expiresAt,
		?string $merchantName,
		?string $createdAt,
		?string $paidAt,
		array $raw
	) {
		$this->sessionId    = $sessionId;
		$this->payUrl       = $payUrl;
		$this->qrUrl        = $qrUrl;
		$this->payId        = $payId;
		$this->amount       = $amount;
		$this->currency     = $currency;
		$this->reference    = $reference;
		$this->status       = $status;
		$this->uiState      = $uiState;
		$this->expiresAt    = $expiresAt;
		$this->merchantName = $merchantName;
		$this->createdAt    = $createdAt;
		$this->paidAt       = $paidAt;
		$this->raw          = $raw;
	}

	public function isPaid(): bool {
		return 'PAID' === $this->status;
	}

	public function isExpired(): bool {
		return 'EXPIRED' === $this->status;
	}

	public function isFailed(): bool {
		return 'FAILED' === $this->status;
	}

	public function isTerminal(): bool {
		return in_array( $this->status, [ 'PAID', 'EXPIRED', 'FAILED' ], true );
	}

	/** @param array $raw */
	public static function fromArray( array $raw ): self {
		return new self(
			(string) ( $raw['sessionId'] ?? '' ),
			(string) ( $raw['payUrl'] ?? '' ),
			(string) ( $raw['qrUrl'] ?? '' ),
			isset( $raw['payId'] ) ? (string) $raw['payId'] : null,
			isset( $raw['amountCents'] )
				? (float) $raw['amountCents'] / 100
				: (float) ( $raw['amount'] ?? 0 ),
			(string) ( $raw['currency'] ?? 'AUD' ),
			(string) ( $raw['reference'] ?? '' ),
			(string) ( $raw['status'] ?? '' ),
			(string) ( $raw['ui_state'] ?? '' ),
			isset( $raw['expiresAt'] ) ? (string) $raw['expiresAt'] : null,
			isset( $raw['merchantName'] ) ? (string) $raw['merchantName'] : null,
			isset( $raw['createdAt'] ) ? (string) $raw['createdAt'] : null,
			isset( $raw['paidAt'] ) ? (string) $raw['paidAt'] : null,
			$raw
		);
	}
}
