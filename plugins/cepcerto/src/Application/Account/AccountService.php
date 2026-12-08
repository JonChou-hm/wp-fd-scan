<?php
/** Account balance, credit and statement use cases. */

namespace CepCerto\Application\Account;

use CepCerto\Application\Contracts\AccountGatewayInterface;

final class AccountService {
	/** @var AccountGatewayInterface */
	private $gateway;

	/** @var callable */
	private $token_provider;

	public function __construct( AccountGatewayInterface $gateway, callable $token_provider ) {
		$this->gateway        = $gateway;
		$this->token_provider = $token_provider;
	}

	public function balance() {
		return $this->gateway->balance( $this->token() );
	}

	public function add_credit( $amount ) {
		$amount = (float) $amount;
		if ( $amount < 5 || $amount > 5000 ) {
			throw new AccountException( 'Informe um valor entre R$ 5,00 e R$ 5.000,00.' );
		}

		return $this->gateway->add_credit( $this->token(), number_format( $amount, 2, '.', '' ) );
	}

	public function transactions( $limit = null, $offset = null ) {
		$limit  = null === $limit ? null : (int) $limit;
		$offset = null === $offset ? null : (int) $offset;
		$limit  = null !== $limit && $limit > 0 ? $limit : null;
		$offset = null !== $offset && $offset >= 0 ? $offset : null;

		return $this->gateway->transactions( $this->token(), $limit, $offset );
	}

	private function token() {
		$token = (string) call_user_func( $this->token_provider );
		if ( '' === trim( $token ) ) {
			throw new AccountException( 'Token de cliente não configurado.' );
		}
		return $token;
	}
}
