<?php
/** Label provider gateway contract. */

namespace CepCerto\Application\Contracts;

interface LabelGatewayInterface {
	public function create( array $payload );

	public function cancel( $token, $tracking_code );
}
