<?php
/** Postal-code lookup use case. */

namespace CepCerto\Application\Sender;

use CepCerto\Application\Contracts\PostalCodeGatewayInterface;

final class PostalCodeLookupService {
	/** @var PostalCodeGatewayInterface */
	private $gateway;

	public function __construct( PostalCodeGatewayInterface $gateway ) {
		$this->gateway = $gateway;
	}

	public function lookup( $postal_code ) {
		$result = $this->gateway->lookup( $this->digits( $postal_code ) );
		return array(
			'cep'        => isset( $result['cep'] ) ? (string) $result['cep'] : '',
			'logradouro' => isset( $result['logradouro'] ) ? (string) $result['logradouro'] : '',
			'bairro'     => isset( $result['bairro'] ) ? (string) $result['bairro'] : '',
			'localidade' => isset( $result['localidade'] ) ? (string) $result['localidade'] : '',
			'uf'         => isset( $result['uf'] ) ? (string) $result['uf'] : '',
		);
	}

	private function digits( $value ) {
		return (string) preg_replace( '/\D+/', '', (string) $value );
	}
}
