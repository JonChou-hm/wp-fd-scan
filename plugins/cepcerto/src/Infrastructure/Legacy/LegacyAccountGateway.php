<?php
/** Adapter around legacy account API methods. */

namespace CepCerto\Infrastructure\Legacy;

use CepCerto\Application\Account\AccountException;
use CepCerto\Application\Contracts\AccountGatewayInterface;

final class LegacyAccountGateway implements AccountGatewayInterface {
	/** @var \CEPCERTO_Api */
	private $api;

	public function __construct( \CEPCERTO_Api $api = null ) {
		$this->api = $api ?: new \CEPCERTO_Api();
	}

	public function balance( $token ) {
		return $this->result( $this->api->saldo( $token ) );
	}

	public function add_credit( $token, $amount ) {
		return $this->result( $this->api->credito( $token, $amount ) );
	}

	public function transactions( $token, $limit = null, $offset = null ) {
		return $this->result( $this->api->financeiro( $token, $limit, $offset ) );
	}

	private function result( $result ) {
		if ( is_wp_error( $result ) ) {
			throw new AccountException( sanitize_text_field( $result->get_error_message() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Transported to JSON, not rendered as HTML.
		}
		return $result;
	}
}
