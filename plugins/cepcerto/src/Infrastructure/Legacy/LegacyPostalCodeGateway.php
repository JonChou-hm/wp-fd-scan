<?php
/** Adapter around the legacy CepCerto API client. */

namespace CepCerto\Infrastructure\Legacy;

use CepCerto\Application\Contracts\PostalCodeGatewayInterface;
use CepCerto\Application\Sender\PostalCodeLookupException;

final class LegacyPostalCodeGateway implements PostalCodeGatewayInterface {
	public function lookup( $postal_code ) {
		$result = ( new \CEPCERTO_Api() )->consultar_cep( $postal_code );
		if ( is_wp_error( $result ) ) {
			throw new PostalCodeLookupException(
				sanitize_text_field( $result->get_error_message() ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Transported to the JSON controller, not rendered as HTML.
				sanitize_key( $result->get_error_code() )
			);
		}
		return is_array( $result ) ? $result : array();
	}
}
