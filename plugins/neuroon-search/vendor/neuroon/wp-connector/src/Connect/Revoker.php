<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Connection\Panel;
use Neuroon\Connector\Transport\HttpGateway;

defined( 'ABSPATH' ) || exit;

final class Revoker {
	private $metadata;
	private $gateway;
	private $connection;

	public function __construct( Metadata $metadata, HttpGateway $gateway, Connection $connection ) {
		$this->metadata   = $metadata;
		$this->gateway    = $gateway;
		$this->connection = $connection;
	}

	public function revoke( string $api_key ): void {
		$fields = array(
			'token'           => $api_key,
			'token_type_hint' => 'access_token',
			'client_id'       => Module::CLIENT_ID,
		);
		if ( ! ConnectContract::valid( 'revoke_request', $fields ) ) {
			return;
		}
		$metadata = $this->metadata->for_issuer( Panel::api_origin( $this->connection->api_url() ) );
		if ( null === $metadata ) {
			return;
		}
		FormBody::post( $this->gateway, $metadata['revocation_endpoint'], $fields );
	}
}
