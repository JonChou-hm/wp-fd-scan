<?php

declare(strict_types=1);

namespace ScanAndPay;

use ScanAndPay\Exceptions\WebhookSignatureException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verifies inbound Scan & Pay webhook payloads.
 */
final class WebhookVerifier
{
	public const TIMESTAMP_SKEW_SECONDS = 60;
	public const NONCE_TTL_SECONDS      = 86400; // 24h

	/** @var string */
	private $webhookSecret;

	/** @var NonceStore */
	private $nonceStore;

	public function __construct(
		string $webhookSecret,
		?NonceStore $nonceStore = null
	) {
		if ( $webhookSecret === '' ) {
			throw new \InvalidArgumentException( 'webhookSecret must not be empty' );
		}
		$this->webhookSecret = $webhookSecret;
		$this->nonceStore    = $nonceStore ?? new WPNonceStore();
	}

	/**
	 * @throws WebhookSignatureException if the signature, timestamp, or nonce fails any check.
	 */
	public function verify( string $signature, string $body ): WebhookEvent {
		if ( $signature === '' || $body === '' ) {
			throw new WebhookSignatureException( 'Missing signature or body' );
		}

		$expected = hash_hmac( 'sha256', $body, $this->webhookSecret );
		if ( ! hash_equals( $expected, $signature ) ) {
			throw new WebhookSignatureException( 'Invalid signature' );
		}

		$decoded = json_decode( $body, true );
		if ( ! is_array( $decoded ) ) {
			throw new WebhookSignatureException( 'Invalid JSON payload' );
		}

		try {
			$event = WebhookEvent::fromArray( $decoded );
		} catch ( \InvalidArgumentException $e ) {
			throw new WebhookSignatureException( $e->getMessage() );
		}

		$skew = abs( time() - $event->timestamp );
		if ( $skew > self::TIMESTAMP_SKEW_SECONDS ) {
			throw new WebhookSignatureException( sprintf( 'Timestamp skew %ds exceeds %ds', $skew, self::TIMESTAMP_SKEW_SECONDS ) );
		}

		if ( $this->nonceStore->has( $event->nonce ) ) {
			throw new WebhookSignatureException( 'Replayed nonce' );
		}
		$this->nonceStore->remember( $event->nonce, self::NONCE_TTL_SECONDS );

		return $event;
	}
}
