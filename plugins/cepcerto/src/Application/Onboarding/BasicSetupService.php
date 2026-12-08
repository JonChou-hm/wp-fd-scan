<?php
/** Validation and normalization for the first-run setup. */

namespace CepCerto\Application\Onboarding;

final class BasicSetupService {
	const CARRIERS = array( 'correios', 'jadlog', 'loggi' );

	/** @return array{postal_code:string,carriers:array<int,string>} */
	public function normalize( $postal_code, $carriers ) {
		$postal_code = preg_replace( '/\D+/', '', (string) $postal_code );
		if ( 8 !== strlen( $postal_code ) ) {
			throw new BasicSetupException( 'Informe um CEP válido com 8 dígitos.' );
		}

		$carriers = is_array( $carriers ) ? array_map( 'strval', $carriers ) : array();
		$carriers = array_values( array_unique( array_intersect( $carriers, self::CARRIERS ) ) );
		if ( empty( $carriers ) ) {
			throw new BasicSetupException( 'Selecione pelo menos uma transportadora.' );
		}

		return array( 'postal_code' => $postal_code, 'carriers' => $carriers );
	}
}
