<?php
/** Postal-code lookup gateway contract. */

namespace CepCerto\Application\Contracts;

interface PostalCodeGatewayInterface {
	public function lookup( $postal_code );
}
