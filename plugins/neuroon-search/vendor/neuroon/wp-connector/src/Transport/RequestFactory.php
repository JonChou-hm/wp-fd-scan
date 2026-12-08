<?php

namespace Neuroon\Connector\Transport;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Connection\Credentials;
use Neuroon\Connector\Registry\Registry;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class RequestFactory {
	private $connection;
	private $registry;

	public function __construct( Connection $connection, Registry $registry ) {
		$this->connection = $connection;
		$this->registry   = $registry;
	}

	public function headers( string $idempotency_key, ?Credentials $credentials = null ): array {
		$api_key = null === $credentials ? $this->connection->api_key() : $credentials->api_key();
		$headers = array(
			'X-Shop-API-Key'      => $api_key,
			'Origin'              => get_site_url(),
			'Content-Type'        => 'application/json',
			'Accept'              => 'application/json',
			'X-Neuroon-Connector' => Version::CURRENT,
		);
		$plugins = $this->registry->header_value();
		if ( '' !== $plugins ) {
			$headers['X-Neuroon-Plugins'] = $plugins;
		}
		$key = preg_replace( '/[^\x20-\x7E]/', '', $idempotency_key );
		if ( '' !== $key ) {
			$headers['Idempotency-Key'] = substr( $key, 0, 160 );
		}
		return $headers;
	}
}
