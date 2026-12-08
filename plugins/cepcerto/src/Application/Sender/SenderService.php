<?php
/** Sender validation and persistence use case. */

namespace CepCerto\Application\Sender;

use CepCerto\Application\Contracts\SenderRepositoryInterface;

final class SenderService {
	/** @var SenderRepositoryInterface */
	private $repository;

	/** @var callable */
	private $email_validator;

	public function __construct( SenderRepositoryInterface $repository, callable $email_validator ) {
		$this->repository      = $repository;
		$this->email_validator = $email_validator;
	}

	public function save( array $sender ) {
		$normalized = array(
			'name'          => trim( (string) ( isset( $sender['name'] ) ? $sender['name'] : '' ) ),
			'document'      => $this->digits( isset( $sender['document'] ) ? $sender['document'] : '' ),
			'whatsapp'      => $this->digits( isset( $sender['whatsapp'] ) ? $sender['whatsapp'] : '' ),
			'email'         => (string) ( isset( $sender['email'] ) ? $sender['email'] : '' ),
			'postal_code'   => $this->digits( isset( $sender['postal_code'] ) ? $sender['postal_code'] : '' ),
			'street'        => trim( (string) ( isset( $sender['street'] ) ? $sender['street'] : '' ) ),
			'neighborhood'  => trim( (string) ( isset( $sender['neighborhood'] ) ? $sender['neighborhood'] : '' ) ),
			'number'        => trim( (string) ( isset( $sender['number'] ) ? $sender['number'] : '' ) ),
			'complement'    => trim( (string) ( isset( $sender['complement'] ) ? $sender['complement'] : '' ) ),
			'city'          => trim( (string) ( isset( $sender['city'] ) ? $sender['city'] : '' ) ),
			'state'         => strtoupper( trim( (string) ( isset( $sender['state'] ) ? $sender['state'] : '' ) ) ),
		);

		$this->validate( $normalized );
		$this->repository->save( $normalized );
		return $normalized;
	}

	/** @return array */
	public function current() {
		return $this->repository->get();
	}

	private function validate( array $sender ) {
		if ( '' === $sender['name'] ) {
			throw new SenderValidationException( 'Informe o nome completo.' );
		}
		if ( 11 !== strlen( $sender['document'] ) && 14 !== strlen( $sender['document'] ) ) {
			throw new SenderValidationException( 'Informe um CPF ou CNPJ válido.' );
		}
		if ( 10 > strlen( $sender['whatsapp'] ) || 11 < strlen( $sender['whatsapp'] ) ) {
			throw new SenderValidationException( 'Informe um WhatsApp com DDD.' );
		}
		if ( '' === $sender['email'] || ! call_user_func( $this->email_validator, $sender['email'] ) ) {
			throw new SenderValidationException( 'Informe um e-mail válido.' );
		}
		if ( 8 !== strlen( $sender['postal_code'] ) ) {
			throw new SenderValidationException( 'Informe um CEP válido.' );
		}
		if ( '' === $sender['street'] || '' === $sender['neighborhood'] || '' === $sender['number'] ) {
			throw new SenderValidationException( 'Preencha o endereço completo.' );
		}
		if ( '' === $sender['city'] || 2 !== strlen( $sender['state'] ) ) {
			throw new SenderValidationException( 'Consulte novamente o CEP para preencher cidade e UF.' );
		}
	}

	private function digits( $value ) {
		return (string) preg_replace( '/\D+/', '', (string) $value );
	}
}
