<?php
/** CepCerto account gateway contract. */

namespace CepCerto\Application\Contracts;

interface AccountGatewayInterface {
	public function balance( $token );

	public function add_credit( $token, $amount );

	public function transactions( $token, $limit = null, $offset = null );
}
