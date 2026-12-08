<?php
/** Adapter around legacy label API methods. */

namespace CepCerto\Infrastructure\Legacy;

use CepCerto\Application\Contracts\LabelGatewayInterface;
use CepCerto\Application\Label\LabelException;

final class LegacyLabelGateway implements LabelGatewayInterface {
	/** @var \CEPCERTO_Api */
	private $api;

	public function __construct( \CEPCERTO_Api $api = null ) {
		$this->api = $api ?: new \CEPCERTO_Api();
	}

	public function create( array $payload ) {
		return $this->result( $this->api->postagem_frete( $payload ) );
	}

	public function cancel( $token, $tracking_code ) {
		return $this->result( $this->api->cancela_postagem( $token, $tracking_code ) );
	}

	private function result( $result ) {
		if ( is_wp_error( $result ) ) {
			throw new LabelException( sanitize_text_field( $result->get_error_message() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Transported to JSON, not rendered as HTML.
		}
		return $result;
	}
}
