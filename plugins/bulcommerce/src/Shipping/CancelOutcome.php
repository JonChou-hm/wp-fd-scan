<?php
/**
 * Result of asking a courier to cancel a waybill.
 *
 * Only CONFIRMED allows the plugin to forget the waybill. A refusal ("already
 * sent"), a transport failure and an unrecognised answer are each reported
 * as what they are.
 *
 * ACCEPTED sits between CONFIRMED and UNEXPECTED: the courier took the request and will carry it out,
 * but has not done so yet. BOX NOW answers a cancellation that way - it flags the parcel as having a
 * cancellation requested and leaves its state alone until it processes the request. The waybill stays
 * on the order, because the courier has not committed; but this is the courier working as intended, so
 * it is a note on the order and not an alert telling the merchant it may have failed.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class CancelOutcome {

	public const CONFIRMED  = 'confirmed';
	public const REFUSED    = 'refused';
	public const FAILED     = 'failed';
	public const UNEXPECTED = 'unexpected';
	public const ACCEPTED   = 'accepted';

	private function __construct( public string $result, public string $message = '' ) {}

	public static function confirmed(): self {
		return new self( self::CONFIRMED );
	}

	public static function refused( string $message ): self {
		return new self( self::REFUSED, $message );
	}

	public static function failed( string $message ): self {
		return new self( self::FAILED, $message );
	}

	public static function unexpected( string $message ): self {
		return new self( self::UNEXPECTED, $message );
	}

	/** The courier took the request and will carry it out; nothing is confirmed yet. */
	public static function accepted( string $message ): self {
		return new self( self::ACCEPTED, $message );
	}

	/**
	 * The outcome for a courier error thrown while asking for a cancellation: a refusal or an
	 * unrecognised answer are kept as they are, anything else (transport, config) is a plain failure.
	 * Every courier maps its cancel() exception the same way, so they share this.
	 */
	public static function from_error( CourierError $e ): self {
		return match ( $e->kind ) {
			CourierError::REFUSED    => self::refused( $e->getMessage() ),
			CourierError::UNEXPECTED => self::unexpected( $e->getMessage() ),
			default                  => self::failed( $e->getMessage() ),
		};
	}

	public function is_confirmed(): bool {
		return self::CONFIRMED === $this->result;
	}
}
