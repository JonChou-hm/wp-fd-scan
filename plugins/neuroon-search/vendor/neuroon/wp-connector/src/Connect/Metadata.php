<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Transport\HttpGateway;

defined( 'ABSPATH' ) || exit;

final class Metadata {
	private const TTL     = 3600;
	private const TIMEOUT = 15;

	private $gateway;

	public function __construct( HttpGateway $gateway ) {
		$this->gateway = $gateway;
	}

	public function for_issuer( string $issuer ): ?array {
		$cached = get_transient( $this->cache_key( $issuer ) );
		if ( is_array( $cached ) && $this->is_valid_for( $issuer, $cached ) ) {
			return $cached;
		}
		$response = $this->gateway->request(
			'GET',
			$issuer . '/.well-known/oauth-authorization-server',
			array( 'Accept' => 'application/json' ),
			null,
			self::TIMEOUT
		);
		$body = $response->body();
		if ( 200 !== $response->status() || null === $body || ! $this->is_valid_for( $issuer, $body ) ) {
			return null;
		}
		set_transient( $this->cache_key( $issuer ), $body, self::TTL );
		return $body;
	}

	private function is_valid_for( string $issuer, array $metadata ): bool {
		return isset( $metadata['issuer'] ) && $issuer === $metadata['issuer'] && ConnectContract::valid( 'metadata', $metadata );
	}

	private function cache_key( string $issuer ): string {
		return 'nrn_connector_oauth_metadata_' . hash( 'sha256', $issuer );
	}
}
