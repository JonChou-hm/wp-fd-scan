<?php
/**
 * Unit conversion and API number formatting for package measurements.
 *
 * @package CepCerto
 */

namespace CepCerto\Domain\Package;

final class MeasurementConverter {
	/** @param mixed $value Numeric value from settings. */
	public function decimal( $value ) {
		$value = str_replace( ',', '.', (string) $value );
		$value = preg_replace( '/[^0-9.\-]/', '', $value );
		if ( '' === $value || '-' === $value ) {
			return 0.0;
		}

		return (float) $value;
	}

	/**
	 * @param mixed  $value Dimension value.
	 * @param string $unit  WooCommerce dimension unit.
	 */
	public function dimension_to_centimeters( $value, $unit ) {
		$value = $this->decimal( $value );
		$unit  = strtolower( (string) $unit );

		if ( 'm' === $unit ) {
			return $value * 100;
		}
		if ( 'mm' === $unit ) {
			return $value / 10;
		}

		return $value;
	}

	/**
	 * @param mixed  $value Weight value.
	 * @param string $unit  WooCommerce weight unit.
	 */
	public function weight_to_kilograms( $value, $unit ) {
		$value = $this->decimal( $value );
		return 'g' === strtolower( (string) $unit ) ? $value / 1000 : $value;
	}

	/** @param mixed $value Number sent to the CepCerto API. */
	public function format( $value ) {
		return rtrim( rtrim( number_format( (float) $value, 3, '.', '' ), '0' ), '.' );
	}
}
