<?php
/**
 * Outcome of a delivery-history check of a phone number.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Risk;

final class RiskResult {

	public const OK      = 'ok';
	public const RISKY   = 'risky';
	public const NO_DATA = 'no_data';
	/** The check could not be made (service down, bad key, invalid phone): never treated as risky or safe. */
	public const UNKNOWN = 'unknown';

	public function __construct(
		public string $verdict,
		public string $phone,
		public int $total = 0,
		public int $delivered = 0,
		public int $undelivered = 0,
		public int $undelivered_percent = 0,
		public string $error = '',
		public int $checked_at = 0
	) {}

	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( array $data ): self {
		return new self(
			(string) ( $data['verdict'] ?? self::UNKNOWN ),
			(string) ( $data['phone'] ?? '' ),
			(int) ( $data['total'] ?? 0 ),
			(int) ( $data['delivered'] ?? 0 ),
			(int) ( $data['undelivered'] ?? 0 ),
			(int) ( $data['undelivered_percent'] ?? 0 ),
			(string) ( $data['error'] ?? '' ),
			(int) ( $data['checked_at'] ?? 0 )
		);
	}

	public function summary(): string {
		return match ( $this->verdict ) {
			self::UNKNOWN => sprintf( /* translators: %s: reason */ __( 'Risk check not available: %s', 'bulcommerce' ), $this->error ),
			self::NO_DATA => __( 'No delivery history for this phone number.', 'bulcommerce' ),
			default       => sprintf( /* translators: 1: delivered, 2: total, 3: not collected, 4: percent */ __( '%1$d of %2$d parcels delivered, %3$d not collected (%4$d%%).', 'bulcommerce' ), $this->delivered, $this->total, $this->undelivered, $this->undelivered_percent ),
		};
	}
}
