<?php
/**
 * What a credit note should contain: lines plus the exact figures the
 * calculator must honour.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class CreditPlan {

	/**
	 * @param Line[]                              $lines
	 * @param array<int,int>|null                 $authoritative_vat VAT recorded on the refund for net lines
	 * @param array<int,array{gross:int,vat:int}> $fixed_groups exact gross and VAT per rate
	 * @param bool                                $exact_vat the fixed VAT is already exact (planned), so it may
	 *        differ from per-line extraction by more than rounding
	 */
	public function __construct(
		public array $lines,
		public ?array $authoritative_vat,
		public array $fixed_groups,
		public int $expected_gross,
		public bool $exact_vat = false
	) {}

	public function totals( ?TotalsCalculator $calculator = null ): Totals {
		$calculator = $calculator ?? new TotalsCalculator();
		$totals     = $calculator->calculate( $this->lines, $this->authoritative_vat, $this->fixed_groups, $this->exact_vat );
		if ( $totals->gross_minor !== $this->expected_gross ) {
			throw new CalculationException( sprintf( 'Credit note total %1$s does not equal the amount to credit %2$s.', Money::to_decimal( $totals->gross_minor ), Money::to_decimal( $this->expected_gross ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $totals;
	}
}
