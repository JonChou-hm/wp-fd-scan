<?php
/**
 * Converts raw CepCerto API responses into domain shipping rates.
 *
 * @package CepCerto
 */

namespace CepCerto\Domain\Shipping;

final class ShippingRateParser {
	/** @var ShippingServiceCatalog */
	private $catalog;

	public function __construct( ShippingServiceCatalog $catalog = null ) {
		$this->catalog = $catalog ?: new ShippingServiceCatalog();
	}

	/**
	 * @param mixed  $data    Raw API response.
	 * @param string $service Public service identifier.
	 * @return ShippingRate|null
	 */
	public function parse( $data, $service ) {
		$definition = $this->catalog->find( $service );
		if ( ! $definition ) {
			return null;
		}

		$data = $this->decode_wrapped_response( $data );
		if ( ! is_array( $data ) || ! isset( $data['frete'] ) || ! is_array( $data['frete'] ) ) {
			return null;
		}

		$freight   = $data['frete'];
		$price_key = $definition->price_key();
		$days_key  = $definition->delivery_days_key();
		$price     = isset( $freight[ $price_key ] ) ? $this->decimal( $freight[ $price_key ] ) : null;

		if ( null === $price || $price <= 0 ) {
			return null;
		}

		$days = isset( $freight[ $days_key ] ) ? $this->integer( $freight[ $days_key ] ) : null;

		return new ShippingRate( $price, $days );
	}

	private function decode_wrapped_response( $data ) {
		if ( is_array( $data ) && isset( $data['response'] ) && is_string( $data['response'] ) ) {
			$decoded = json_decode( $data['response'], true );
			return is_array( $decoded ) ? $decoded : $data;
		}

		return $data;
	}

	private function decimal( $value ) {
		$value = str_replace( ',', '.', trim( (string) $value ) );
		return is_numeric( $value ) ? (float) $value : null;
	}

	private function integer( $value ) {
		$value = preg_replace( '/\D+/', '', (string) $value );
		return '' === $value ? null : (int) $value;
	}
}
