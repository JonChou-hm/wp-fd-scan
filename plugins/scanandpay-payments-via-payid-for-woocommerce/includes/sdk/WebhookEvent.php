<?php

declare(strict_types=1);

namespace ScanAndPay;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Typed payload of an inbound webhook event.
 */
final class WebhookEvent
{
	/** @var string */
	public $orderId;

	/** @var string */
	public $paymentSessionId;

	/** @var string */
	public $status;

	/** @var float */
	public $amount;

	/** @var string */
	public $currency;

	/** @var string */
	public $txId;

	/** @var int */
	public $timestamp;

	/** @var string */
	public $nonce;

	/** @var array */
	public $raw;

	public function __construct(
		string $orderId,
		string $paymentSessionId,
		string $status,
		float $amount,
		string $currency,
		string $txId,
		int $timestamp,
		string $nonce,
		array $raw
	) {
		$this->orderId          = $orderId;
		$this->paymentSessionId = $paymentSessionId;
		$this->status           = $status;
		$this->amount           = $amount;
		$this->currency         = $currency;
		$this->txId             = $txId;
		$this->timestamp        = $timestamp;
		$this->nonce            = $nonce;
		$this->raw              = $raw;
	}

	public function isPaid(): bool {
		return 'confirmed' === $this->status;
	}

	public function isFailed(): bool {
		return 'failed' === $this->status;
	}

	public function isExpired(): bool {
		return 'expired' === $this->status;
	}

	/** @param array $raw */
	public static function fromArray( array $raw ): self {
		$required = [ 'order_id', 'payment_session_id', 'status', 'amount', 'currency', 'tx_id', 'timestamp', 'nonce' ];
		foreach ( $required as $field ) {
			if ( ! array_key_exists( $field, $raw ) ) {
				throw new \InvalidArgumentException( "Webhook payload missing required field: {$field}" );
			}
		}

		return new self(
			(string) $raw['order_id'],
			(string) $raw['payment_session_id'],
			(string) $raw['status'],
			(float) $raw['amount'],
			(string) $raw['currency'],
			(string) $raw['tx_id'],
			(int) $raw['timestamp'],
			(string) $raw['nonce'],
			$raw
		);
	}
}
