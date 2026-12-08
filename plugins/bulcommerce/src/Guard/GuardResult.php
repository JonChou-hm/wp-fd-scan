<?php
/**
 * The outcome of a Guard check, ready to store on the order and to show.
 *
 * A phone is "risky" when the network knows it AND either it has appeared in
 * two or more shops or its share of not-collected parcels is over the shop's
 * threshold. Anything the check could not establish stays "unknown" and never
 * blocks an order. The phone is kept masked, never shown in full to anyone.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Guard;

final class GuardResult {

	public const CLEAN     = 'clean';
	public const ATTENTION = 'attention';
	public const RISKY     = 'risky';
	public const UNKNOWN   = 'unknown';

	public function __construct(
		public string $level,
		public bool $found,
		public int $undelivered_pct,
		public int $distinct_shops,
		public int $undelivered,
		public int $total,
		public string $phone_masked,
		public int $checked_at,
		public string $error = '',
		/** @var string[] Comments the network returned about this customer (from other shops). */
		public array $notes = array()
	) {}

	/** A check that could not be made (network down, no key). */
	public static function unknown( string $phone_masked, string $error ): self {
		return new self( self::UNKNOWN, false, 0, 0, 0, 0, $phone_masked, time(), $error );
	}

	/** Risky for a reason of our own (a test number, or a customer the shop reported), not from counts. */
	public static function flagged( string $phone_masked, string $note ): self {
		return new self( self::RISKY, true, 0, 0, 0, 0, $phone_masked, time(), $note );
	}

	/**
	 * Build from the network's answer and the shop's threshold.
	 *
	 * @param array{found:bool,stats:array<string,mixed>,notes:string[]} $answer
	 */
	public static function from_answer( array $answer, int $threshold, string $phone_masked ): self {
		$stats       = is_array( $answer['stats'] ?? null ) ? $answer['stats'] : array();
		$found       = (bool) ( $answer['found'] ?? false );
		$undel_pct   = (int) round( (float) ( $stats['undelivered_percentage'] ?? 0 ) );
		$shops       = (int) ( $stats['distinct_shops'] ?? 0 );
		$undelivered = (int) ( $stats['undelivered'] ?? 0 );
		$total       = (int) ( $stats['total'] ?? 0 );

		$notes = array();
		foreach ( is_array( $answer['notes'] ?? null ) ? $answer['notes'] : array() as $note ) {
			$note = trim( (string) $note );
			if ( '' !== $note ) {
				$notes[] = $note;
			}
		}

		$level = self::CLEAN;
		if ( $found && ( $shops >= 2 || $undel_pct >= $threshold ) ) {
			$level = self::RISKY;
		} elseif ( $found && $undelivered > 0 ) {
			$level = self::ATTENTION;
		}
		return new self( $level, $found, $undel_pct, $shops, $undelivered, $total, $phone_masked, time(), '', $notes );
	}

	public function is_risky(): bool {
		return self::RISKY === $this->level;
	}

	/** Green / amber / red / grey for the admin. */
	public function color(): string {
		return array(
			self::CLEAN     => '#008a20',
			self::ATTENTION => '#996800',
			self::RISKY     => '#b32d2e',
			self::UNKNOWN   => '#646970',
		)[ $this->level ] ?? '#646970';
	}

	/** A short line for the merchant — never the full phone number. */
	public function summary(): string {
		switch ( $this->level ) {
			case self::RISKY:
				if ( 0 === $this->total && '' !== $this->error ) {
					return $this->error; // a flagged reason (test number, reported by the shop)
				}
				return sprintf(
					/* translators: 1: undelivered count, 2: total, 3: percent, 4: shops */
					__( 'High risk: %1$d of %2$d parcels not collected (%3$d%%), in %4$d shops.', 'bulcommerce' ),
					$this->undelivered,
					$this->total,
					$this->undelivered_pct,
					$this->distinct_shops
				);
			case self::ATTENTION:
				return sprintf(
					/* translators: 1: undelivered count, 2: total */
					__( 'Attention: %1$d of %2$d parcels not collected.', 'bulcommerce' ),
					$this->undelivered,
					$this->total
				);
			case self::UNKNOWN:
				return '' !== $this->error
					/* translators: %s: reason */
					? sprintf( __( 'Not checked (%s).', 'bulcommerce' ), $this->error )
					: __( 'Not checked.', 'bulcommerce' );
			default:
				return __( 'No problems found in the network.', 'bulcommerce' );
		}
	}

	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( array $data ): self {
		return new self(
			(string) ( $data['level'] ?? self::UNKNOWN ),
			(bool) ( $data['found'] ?? false ),
			(int) ( $data['undelivered_pct'] ?? 0 ),
			(int) ( $data['distinct_shops'] ?? 0 ),
			(int) ( $data['undelivered'] ?? 0 ),
			(int) ( $data['total'] ?? 0 ),
			(string) ( $data['phone_masked'] ?? '' ),
			(int) ( $data['checked_at'] ?? 0 ),
			(string) ( $data['error'] ?? '' ),
			array_values( array_filter( array_map( 'strval', is_array( $data['notes'] ?? null ) ? $data['notes'] : array() ) ) )
		);
	}
}
