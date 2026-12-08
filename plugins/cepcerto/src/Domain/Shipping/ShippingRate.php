<?php
/**
 * Normalized shipping rate returned by the domain parser.
 *
 * @package CepCerto
 */

namespace CepCerto\Domain\Shipping;

final class ShippingRate {
	/** @var float */
	private $price;

	/** @var int|null */
	private $delivery_days;

	public function __construct( $price, $delivery_days = null ) {
		$this->price         = (float) $price;
		$this->delivery_days = null === $delivery_days ? null : (int) $delivery_days;
	}

	public function price() {
		return $this->price;
	}

	public function delivery_days() {
		return $this->delivery_days;
	}
}
