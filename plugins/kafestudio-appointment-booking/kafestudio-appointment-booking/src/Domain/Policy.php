<?php
/**
 * Cancellation and rescheduling rules, as shown to the client when booking.
 *
 * - Up to $cancelHours before the appointment: the client cancels or moves it online.
 * - Later: the client must contact the business.
 */

namespace KafeStudio\BookingDeposit\Domain;

defined( 'ABSPATH' ) || exit;

final class Policy {

	public function __construct(
		public int $cancelHours = 24,
		public bool $allowReschedule = true
	) {
	}

	public function inTime( int $start, int $now ): bool {
		return $start - $now >= $this->cancelHours * 3600;
	}

	public function canCancel( string $status, int $start, int $now ): bool {
		return 'confirmed' === $status && $start > $now && $this->inTime( $start, $now );
	}

	public function canReschedule( string $status, int $start, int $now ): bool {
		return $this->allowReschedule && 'confirmed' === $status && $start > $now && $this->inTime( $start, $now );
	}

	/** Snapshot stored with each booking: the conditions in force when it was made. */
	public function toArray(): array {
		return [ 'cancel_hours' => $this->cancelHours, 'reschedule' => $this->allowReschedule ];
	}

	public static function fromArray( array $a, self $fallback ): self {
		return new self(
			isset( $a['cancel_hours'] ) ? (int) $a['cancel_hours'] : $fallback->cancelHours,
			isset( $a['reschedule'] ) ? (bool) $a['reschedule'] : $fallback->allowReschedule
		);
	}
}
