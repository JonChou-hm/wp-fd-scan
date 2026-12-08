<?php
/**
 * Result of TotalsCalculator: printable lines, VAT breakdown and totals.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class Totals {

	/**
	 * @param array<int,array<string,mixed>> $lines
	 * @param array<int,array<string,int>>   $groups rate_bp, base_minor, vat_minor, gross_minor
	 */
	public function __construct(
		public array $lines,
		public array $groups,
		public int $net_minor,
		public int $vat_minor,
		public int $gross_minor
	) {}

	/** @return array<int,int> rate_bp => gross_minor */
	public function gross_by_rate(): array {
		return array_column( $this->groups, 'gross_minor', 'rate_bp' );
	}

	public function to_array(): array {
		return array(
			'lines'       => $this->lines,
			'groups'      => $this->groups,
			'net_minor'   => $this->net_minor,
			'vat_minor'   => $this->vat_minor,
			'gross_minor' => $this->gross_minor,
		);
	}
}
