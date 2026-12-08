<?php
/**
 * Normalised tracking state of a shipment.
 *
 * Only an explicit courier statement maps to "delivered"; anything the
 * plugin does not recognise stays "unknown" and never completes an order.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class TrackingStatus {

	public const PREPARED   = 'prepared';
	public const IN_TRANSIT = 'in_transit';
	/** At the office or parcel locker the buyer chose, waiting to be collected. */
	public const WAITING    = 'waiting';
	public const DELIVERED  = 'delivered';
	public const RETURNING  = 'returning';
	public const RETURNED   = 'returned';
	public const CANCELLED  = 'cancelled';
	/** Lost, missing or damaged according to the courier; not final, the parcel may still be found. */
	public const PROBLEM    = 'problem';
	public const UNKNOWN    = 'unknown';

	public function __construct(
		public string $state,
		public string $courier_text,
		public string $checked_at,
		public string $last_event = ''
	) {}

	public function is_final(): bool {
		return in_array( $this->state, array( self::DELIVERED, self::RETURNED, self::CANCELLED ), true );
	}

	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( array $data ): self {
		return new self( (string) ( $data['state'] ?? self::UNKNOWN ), (string) ( $data['courier_text'] ?? '' ), (string) ( $data['checked_at'] ?? '' ), (string) ( $data['last_event'] ?? '' ) );
	}
}
