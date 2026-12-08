<?php
/**
 * Turns document input lines into printable lines, a VAT breakdown by rate,
 * and grand totals — all in integer minor units and reconciling to the cent.
 *
 * Rules:
 *  - VAT is decided per rate group, not per line: for VAT-inclusive (gross)
 *    lines it is extracted once from the group's gross sum; for lines that
 *    carry WooCommerce-computed tax, the tax recorded on the order is used.
 *  - Per-line VAT is an allocation of the group VAT (each line's own rounded
 *    VAT, then the residual cents spread over the largest lines), so line
 *    figures always add up to the group figures exactly.
 *  - A residual larger than rounding can explain (one cent per line) is an
 *    error, never spread silently; no line's VAT may take the opposite sign
 *    to the line or exceed the line.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class TotalsCalculator {

	/**
	 * @param Line[]                              $lines
	 * @param array<int,int>|null                 $authoritative_vat VAT per rate (bp => minor) for the
	 *        net-shaped lines, taken from the order's own tax totals.
	 * @param array<int,array{gross:int,vat:int}> $fixed_groups Exact gross and VAT for a rate group
	 *        (e.g. a credit note that exhausts what is left of an invoice at that rate).
	 * @param bool                                $planned_vat the fixed VAT was planned exactly, so per-line
	 *        extraction may be further from it than one cent per line.
	 */
	public function calculate( array $lines, ?array $authoritative_vat = null, array $fixed_groups = array(), bool $planned_vat = false ): Totals {
		if ( array() === $lines ) {
			throw new CalculationException( 'A document needs at least one line.' );
		}

		$groups = array();
		foreach ( array_values( $lines ) as $index => $line ) {
			if ( ! $line instanceof Line ) {
				throw new \InvalidArgumentException( 'Expected Line instances.' );
			}
			$groups[ $line->rate_bp ][ $index ] = $line;
		}

		foreach ( (array) $authoritative_vat as $bp => $vat ) {
			$has_net_line = isset( $groups[ $bp ] ) && array_filter( $groups[ $bp ], static fn( Line $l ) => ! $l->is_gross() );
			if ( ! $has_net_line && 0 !== $vat ) {
				throw new CalculationException( sprintf( 'The order records %s VAT at %s%% but no line uses that rate.', Money::to_decimal( $vat ), Rate::label( (int) $bp ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
		}
		foreach ( $fixed_groups as $bp => $fixed ) {
			if ( ! isset( $groups[ $bp ] ) ) {
				throw new CalculationException( sprintf( 'No line uses the %s%% rate.', Rate::label( (int) $bp ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
		}

		krsort( $groups );
		$out_lines  = array();
		$out_groups = array();

		foreach ( $groups as $bp => $group_lines ) {
			if ( isset( $fixed_groups[ $bp ] ) ) {
				[ $line_gross, $line_vat ] = $this->fixed_group( $group_lines, $bp, $fixed_groups[ $bp ]['gross'], $fixed_groups[ $bp ]['vat'], $planned_vat );
			} else {
				[ $line_gross, $line_vat ] = $this->open_group( $group_lines, $bp, $authoritative_vat[ $bp ] ?? null );
			}

			foreach ( $group_lines as $index => $line ) {
				$gross = $line_gross[ $index ];
				$vat   = $line_vat[ $index ];
				$net   = $gross - $vat;

				$out_lines[ $index ] = array(
					'kind'           => $line->kind,
					'name'           => $line->name,
					'sku'            => $line->sku,
					'ref'            => $line->ref,
					'quantity'       => $line->quantity,
					'unit'           => $line->unit,
					'rate_bp'        => $bp,
					'unit_net_minor' => $this->per_unit( $net, $line->quantity ),
					'net_minor'      => $net,
					'vat_minor'      => $vat,
					'gross_minor'    => $gross,
				);
			}

			$group_vat   = array_sum( $line_vat );
			$group_gross = array_sum( $line_gross );
			if ( 0 === $bp && 0 !== $group_vat ) {
				throw new CalculationException( 'VAT recorded on a line with a 0% rate.' );
			}
			$out_groups[] = array(
				'rate_bp'     => $bp,
				'base_minor'  => $group_gross - $group_vat,
				'vat_minor'   => $group_vat,
				'gross_minor' => $group_gross,
			);
		}

		ksort( $out_lines );

		return new Totals(
			array_values( $out_lines ),
			$out_groups,
			array_sum( array_column( $out_groups, 'base_minor' ) ),
			array_sum( array_column( $out_groups, 'vat_minor' ) ),
			array_sum( array_column( $out_groups, 'gross_minor' ) )
		);
	}

	/**
	 * @param array<int,Line> $lines
	 * @return array{0:array<int,int>,1:array<int,int>} gross and VAT per line
	 */
	private function open_group( array $lines, int $bp, ?int $authoritative ): array {
		$gross_sum = 0;
		$tax_hints = 0;
		$has_net   = false;
		foreach ( $lines as $line ) {
			if ( $line->is_gross() ) {
				$gross_sum += $line->gross_minor;
			} else {
				$has_net    = true;
				$tax_hints += $line->tax_minor;
			}
		}
		$group_vat = Rate::extract( $gross_sum, $bp ) + ( $has_net ? ( $authoritative ?? $tax_hints ) : 0 );

		$vat = array();
		foreach ( $lines as $index => $line ) {
			$vat[ $index ] = $line->is_gross() ? Rate::extract( $line->gross_minor, $bp ) : $line->tax_minor;
		}

		// Net lines absorb VAT changes by changing their gross; gross lines by changing their net.
		$vat   = $this->spread( $lines, $vat, $group_vat - array_sum( $vat ), null );
		$gross = array();
		foreach ( $lines as $index => $line ) {
			$gross[ $index ] = $line->is_gross() ? $line->gross_minor : $line->net_minor + $vat[ $index ];
		}
		return array( $gross, $vat );
	}

	/**
	 * @param array<int,Line> $lines
	 * @return array{0:array<int,int>,1:array<int,int>}
	 */
	private function fixed_group( array $lines, int $bp, int $group_gross, int $group_vat, bool $planned_vat ): array {
		$gross = array();
		foreach ( $lines as $index => $line ) {
			$gross[ $index ] = $line->is_gross() ? $line->gross_minor : $line->net_minor + $line->tax_minor;
		}
		$gross = $this->spread( $lines, $gross, $group_gross - array_sum( $gross ), null, false, true );

		$vat = array();
		foreach ( $lines as $index => $line ) {
			$vat[ $index ] = $line->is_gross() ? Rate::extract( $gross[ $index ], $bp ) : $line->tax_minor;
		}
		$vat = $this->spread( $lines, $vat, $group_vat - array_sum( $vat ), $gross, true, ! $planned_vat );
		return array( $gross, $vat );
	}

	/**
	 * Distribute a residual of whole cents one at a time, largest lines first.
	 *
	 * @param array<int,Line>     $lines
	 * @param array<int,int>      $values  per-line figure being adjusted
	 * @param array<int,int>|null $gross   per-line gross that VAT must stay within (null: derive)
	 * @param bool                $is_vat  whether $values are VAT amounts (sign/size limits apply)
	 * @param bool                $bounded refuse residuals larger than one cent per line
	 * @return array<int,int>
	 */
	private function spread( array $lines, array $values, int $residual, ?array $gross, bool $is_vat = true, bool $bounded = true ): array {
		if ( 0 === $residual ) {
			return $values;
		}
		if ( $bounded && abs( $residual ) > count( $lines ) ) {
			throw new CalculationException(
				sprintf(
					'Line %1$s differ from the expected total by %2$s - more than rounding can explain. The document was not issued.',
					$is_vat ? 'taxes' : 'amounts',
					Money::to_decimal( $residual ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				)
			);
		}

		$size  = static fn( Line $l ): int => abs( $l->is_gross() ? $l->gross_minor : $l->net_minor + $l->tax_minor );
		$order = array_keys( $lines );
		usort( $order, static fn( int $a, int $b ): int => array( $size( $lines[ $b ] ), $a ) <=> array( $size( $lines[ $a ] ), $b ) );

		$step = $residual > 0 ? 1 : -1;
		while ( 0 !== $residual ) {
			$moved = false;
			foreach ( $order as $index ) {
				if ( 0 === $residual ) {
					break;
				}
				if ( $is_vat ) {
					$line_gross = $gross[ $index ] ?? ( $lines[ $index ]->is_gross() ? $lines[ $index ]->gross_minor : $lines[ $index ]->net_minor + $values[ $index ] + $step );
					$candidate  = $values[ $index ] + $step;
					$sign_ok    = 0 === $candidate || ( $candidate > 0 ) === ( $line_gross > 0 );
					if ( ! $sign_ok || abs( $candidate ) > abs( $line_gross ) ) {
						continue;
					}
				}
				$values[ $index ] += $step;
				$residual         -= $step;
				$moved             = true;
			}
			if ( ! $moved ) {
				throw new CalculationException( 'VAT cannot be allocated to the lines without giving a line VAT of the wrong sign or larger than the line.' );
			}
		}
		return $values;
	}

	private function per_unit( int $amount, string $quantity ): int {
		$scaled_qty = (int) round( (float) $quantity * 10000 );
		if ( 0 === $scaled_qty ) {
			return $amount;
		}
		$sign = $scaled_qty < 0 ? -1 : 1;
		return $sign * Money::div_round( $amount * 10000, abs( $scaled_qty ) );
	}
}
