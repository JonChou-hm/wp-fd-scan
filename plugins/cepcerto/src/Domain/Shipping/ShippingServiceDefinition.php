<?php
/**
 * Immutable mapping between a service and the CepCerto API response.
 *
 * @package CepCerto
 */

namespace CepCerto\Domain\Shipping;

final class ShippingServiceDefinition implements ShippingServiceDefinitionInterface {
	/** @var string */
	private $service;

	/** @var string */
	private $price_key;

	/** @var string */
	private $delivery_days_key;

	public function __construct( $service, $price_key, $delivery_days_key ) {
		$this->service           = strtoupper( (string) $service );
		$this->price_key         = (string) $price_key;
		$this->delivery_days_key = (string) $delivery_days_key;
	}

	public function service() {
		return $this->service;
	}

	public function price_key() {
		return $this->price_key;
	}

	public function delivery_days_key() {
		return $this->delivery_days_key;
	}
}
