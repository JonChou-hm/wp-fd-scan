<?php
/**
 * A refund amount cannot be attributed to a single VAT rate.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class AmbiguousRateException extends CalculationException {

	/** @param int[] $rates_bp */
	public function __construct( public array $rates_bp, public int $amount_minor ) {
		parent::__construct(
			sprintf(
				'Cannot tell which VAT rate (%s%%) the un-itemized refund of %s belongs to. Refund by line items instead.',
				implode( '% / ', array_map( array( Rate::class, 'label' ), $rates_bp ) ),
				Money::to_decimal( $amount_minor )
			)
		);
	}
}
