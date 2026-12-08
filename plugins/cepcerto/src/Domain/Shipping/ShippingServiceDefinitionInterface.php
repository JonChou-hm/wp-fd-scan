<?php
/**
 * Shipping service definition contract.
 *
 * @package CepCerto
 */

namespace CepCerto\Domain\Shipping;

interface ShippingServiceDefinitionInterface {
	public function service();

	public function price_key();

	public function delivery_days_key();
}
