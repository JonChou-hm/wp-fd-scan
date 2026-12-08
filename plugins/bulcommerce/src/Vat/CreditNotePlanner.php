<?php
/**
 * Decides what a credit note contains for a refund or cancellation.
 *
 * Tracks base, VAT and gross per rate for the corrected document and the
 * credit notes already issued against it. When a credit uses up everything
 * left at a rate, it credits exactly the remaining base and VAT, so a series
 * of credits can never leave cents of VAT behind or credit more than was
 * charged.
 *
 * All amounts are positive magnitudes; the document type carries the
 * "reduction" meaning.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class CreditNotePlanner {

	/** @var array<int,array{base:int,vat:int,gross:int}> */
	private array $remaining = array();

	/** @var array<int,array{base:int,vat:int,gross:int}> */
	private array $original;

	/** @var array<int,array{base:int,vat:int,gross:int}> */
	private array $credited;

	/**
	 * @param array<int,array{base:int,vat:int,gross:int}> $original rate_bp => figures of the corrected document
	 * @param array<int,array{base:int,vat:int,gross:int}> $credited rate_bp => sum of earlier credit notes
	 */
	public function __construct( array $original, array $credited = array() ) {
		$this->original = $original;
		$this->credited = $credited;
		foreach ( $original as $bp => $figures ) {
			$left = array(
				'base'  => $figures['base'] - ( $credited[ $bp ]['base'] ?? 0 ),
				'vat'   => $figures['vat'] - ( $credited[ $bp ]['vat'] ?? 0 ),
				'gross' => $figures['gross'] - ( $credited[ $bp ]['gross'] ?? 0 ),
			);
			if ( $left['gross'] < 0 || $left['vat'] < 0 || $left['base'] < 0 ) {
				throw new CalculationException( sprintf( 'Earlier credit notes exceed the original at %s%% VAT.', Rate::label( (int) $bp ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			if ( $left['gross'] > 0 || $left['vat'] > 0 ) {
				$this->remaining[ (int) $bp ] = $left;
			}
		}
		foreach ( array_diff_key( $credited, $original ) as $bp => $figures ) {
			if ( 0 !== $figures['gross'] ) {
				throw new CalculationException( sprintf( 'Earlier credit notes use the %s%% rate, which is not on the original document.', Rate::label( (int) $bp ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
		}
		krsort( $this->remaining );
	}

	/**
	 * Build planner figures from stored document group rows.
	 *
	 * @param array<int,array<string,int>> ...$group_lists lists of {rate_bp, base_minor, vat_minor, gross_minor}
	 * @return array<int,array{base:int,vat:int,gross:int}>
	 */
	public static function sum_groups( array ...$group_lists ): array {
		$out = array();
		foreach ( $group_lists as $groups ) {
			foreach ( $groups as $group ) {
				$bp = (int) $group['rate_bp'];
				$out[ $bp ] ??= array( 'base' => 0, 'vat' => 0, 'gross' => 0 );
				$out[ $bp ]['base']  += (int) $group['base_minor'];
				$out[ $bp ]['vat']   += (int) $group['vat_minor'];
				$out[ $bp ]['gross'] += (int) $group['gross_minor'];
			}
		}
		return $out;
	}

	/** @return array<int,int> rate_bp => gross still available to credit */
	public function remaining_by_rate(): array {
		return array_map( static fn( array $f ): int => $f['gross'], $this->remaining );
	}

	public function remaining_total(): int {
		return array_sum( $this->remaining_by_rate() );
	}

	/** Credit everything not yet credited (e.g. cancellation). */
	public function full_credit( string $label ): CreditPlan {
		if ( ! $this->remaining ) {
			throw new CalculationException( 'The document has already been fully credited.' );
		}
		$lines = array();
		$fixed = array();
		foreach ( $this->remaining as $bp => $left ) {
			$lines[]      = Line::gross( Line::KIND_FEE, $label, 1, $left['gross'], $bp );
			$fixed[ $bp ] = array( 'gross' => $left['gross'], 'vat' => $left['vat'] );
		}
		return new CreditPlan( $lines, null, $fixed, $this->remaining_total(), true );
	}

	/**
	 * Credit for a refund of $refund_gross. $itemized lines describe some or
	 * all of it, with $itemized_gross_by_rate their exact gross per rate (as
	 * calculated with the refund's own tax figures). An un-itemized remainder
	 * is attributed to a VAT rate only when that is certain, or when the
	 * merchant explicitly chose the rate ($chosen_bp).
	 *
	 * @param Line[]              $itemized
	 * @param array<int,int>      $itemized_gross_by_rate
	 * @param array<int,int>|null $itemized_vat_by_rate VAT recorded on the refund itself, if any
	 * @throws AmbiguousRateException When the remainder could belong to more than one rate.
	 * @throws CalculationException   When the refund cannot be credited.
	 */
	public function refund( int $refund_gross, array $itemized, array $itemized_gross_by_rate, ?array $itemized_vat_by_rate, string $remainder_label, ?int $chosen_bp = null ): CreditPlan {
		if ( $refund_gross <= 0 ) {
			throw new CalculationException( 'Refund amount must be positive.' );
		}
		if ( $refund_gross > $this->remaining_total() ) {
			throw new CalculationException( sprintf( 'Refund of %1$s exceeds the %2$s left to credit.', Money::to_decimal( $refund_gross ), Money::to_decimal( $this->remaining_total() ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		$left       = $this->remaining;
		$credit     = array(); // rate_bp => gross credited by this note
		$itemized_n = array();
		foreach ( $itemized as $line ) {
			$itemized_n[ $line->rate_bp ] = ( $itemized_n[ $line->rate_bp ] ?? 0 ) + 1;
		}

		$credited_itemized = 0;
		foreach ( $itemized_gross_by_rate as $bp => $gross ) {
			$available = $left[ $bp ]['gross'] ?? 0;
			if ( $gross < 0 ) {
				throw new CalculationException( 'A refunded line has a negative amount.' );
			}
			if ( $gross > $available ) {
				// Refunding every line of a group can exceed the invoiced group by the
				// per-line rounding WooCommerce applies; within one cent per line that
				// is the whole group, credited exactly.
				if ( $gross - $available > ( $itemized_n[ $bp ] ?? 0 ) || 0 === $available ) {
					throw new CalculationException( sprintf( 'Refunded lines exceed what is left to credit at %s%% VAT.', Rate::label( (int) $bp ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				}
				$gross = $available;
			}
			$credit[ $bp ]        = $gross;
			$left[ $bp ]['gross'] = $available - $gross;
			$credited_itemized   += $gross;
		}

		$remainder = $refund_gross - $credited_itemized;
		if ( $remainder < 0 ) {
			throw new CalculationException( 'Refunded lines add up to more than the refund amount.' );
		}

		$lines       = $itemized;
		$from_refund = array_keys( $credit ); // groups whose VAT WooCommerce recorded on the refund
		if ( $remainder > 0 ) {
			$open = array_filter( $left, static fn( array $f ): bool => $f['gross'] > 0 );
			if ( null !== $chosen_bp ) {
				if ( ! isset( $open[ $chosen_bp ] ) ) {
					throw new CalculationException( sprintf( 'Nothing is left to credit at %s%% VAT.', Rate::label( $chosen_bp ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				}
				$attribution = array( $chosen_bp => $remainder );
			} elseif ( 1 === count( $open ) ) {
				$attribution = array( (int) array_key_first( $open ) => $remainder );
			} elseif ( array_sum( array_column( $open, 'gross' ) ) === $remainder ) {
				$attribution = array_map( static fn( array $f ): int => $f['gross'], $open );
			} else {
				throw new AmbiguousRateException( array_keys( $open ), $remainder ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}

			foreach ( $attribution as $bp => $gross ) {
				if ( $gross > $open[ $bp ]['gross'] ) {
					throw new CalculationException( sprintf( 'Only %1$s is left to credit at %2$s%% VAT.', Money::to_decimal( $open[ $bp ]['gross'] ), Rate::label( $bp ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				}
				$lines[]       = Line::gross( Line::KIND_FEE, $remainder_label, 1, $gross, $bp );
				$credit[ $bp ] = ( $credit[ $bp ] ?? 0 ) + $gross;
				$from_refund   = array_diff( $from_refund, array( $bp ) );
			}
		}

		$fixed = array();
		foreach ( $credit as $bp => $gross ) {
			$recorded     = in_array( $bp, $from_refund, true ) ? ( $itemized_vat_by_rate[ $bp ] ?? null ) : null;
			$fixed[ $bp ] = array(
				'gross' => $gross,
				'vat'   => $this->vat_for_credit( $bp, $gross, $recorded ),
			);
		}

		return new CreditPlan( $lines, null, $fixed, $refund_gross, true );
	}

	/**
	 * VAT for crediting $gross at a rate.
	 *
	 * Exhausting a rate credits exactly the VAT still left. Otherwise VAT follows
	 * the invoice cumulatively — VAT(credited so far + this) − VAT(credited so
	 * far), proportional to the invoice's own VAT — so any sequence of credits
	 * ends at exactly the invoiced VAT. VAT that WooCommerce recorded on the
	 * refund itself is used when available, kept within what is left.
	 */
	private function vat_for_credit( int $bp, int $gross, ?int $recorded_vat ): int {
		$left = $this->remaining[ $bp ] ?? null;
		if ( null === $left ) {
			// The invoice has nothing left at this rate: a refund that names it is not creditable.
			throw new CalculationException( sprintf( 'Refunded lines exceed what is left to credit at %s%% VAT.', Rate::label( $bp ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( $gross >= $left['gross'] ) {
			return $left['vat'];
		}
		// A recorded zero at a rate that charges VAT is not a figure, it is a missing one: WooCommerce
		// writes a tax row of 0.00 when the tax column is cleared on a partial refund, and crediting the
		// gross with no VAT at all at 20% is a credit note that contradicts itself - and the VAT on the
		// money given back is never recovered. Only a rate that really charges nothing credits nothing.
		if ( null !== $recorded_vat && ( 0 !== $recorded_vat || 0 === $bp ) ) {
			return max( 0, min( $recorded_vat, $left['vat'] ) );
		}
		$original_gross = $this->original[ $bp ]['gross'];
		$original_vat   = $this->original[ $bp ]['vat'];
		$credited_gross = $this->credited[ $bp ]['gross'] ?? 0;
		$credited_vat   = $this->credited[ $bp ]['vat'] ?? 0;
		if ( $original_gross <= 0 ) {
			return 0;
		}
		$vat_after = Money::div_round( $original_vat * ( $credited_gross + $gross ), $original_gross );
		return max( 0, min( $vat_after - $credited_vat, $left['vat'] ) );
	}
}
