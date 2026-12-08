<?php

namespace Neuroon\Connector\Transport;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Connection\Credentials;

defined( 'ABSPATH' ) || exit;

final class Sender {
	private $connection;
	private $requests;
	private $gateway;

	public function __construct( Connection $connection, RequestFactory $requests, HttpGateway $gateway ) {
		$this->connection = $connection;
		$this->requests   = $requests;
		$this->gateway    = $gateway;
	}

	public function send( Route $route, ?array $payload, string $ref, string $idempotency_key, int $timeout = 15, ?Credentials $credentials = null ): Outcome {
		$connected = null !== $credentials || $this->connection->is_connected();
		if ( ! $connected ) {
			return new Outcome( Outcome::STOP_CHANNEL, 'not_connected' );
		}
		if ( null !== $payload && false === wp_json_encode( $payload ) ) {
			return new Outcome( Outcome::FAILED, 'not_json' );
		}
		return Policy::classify( $this->send_raw( $route, $payload, $ref, $idempotency_key, $timeout, $credentials ) );
	}

	public function send_raw( Route $route, ?array $payload, string $ref, string $idempotency_key, int $timeout = 15, ?Credentials $credentials = null ): Response {
		if ( $this->connection->site_url_changed() ) {
			return new Response( 0, null, true );
		}
		$credentials = null === $credentials ? $this->connection->credentials() : $credentials;
		$body        = null === $payload ? null : wp_json_encode( $payload );
		return $this->gateway->request(
			$route->method(),
			$route->url( $credentials->api_url(), $credentials->shop_id(), $ref ),
			$this->requests->headers( $idempotency_key, $credentials ),
			false === $body ? null : $body,
			$timeout
		);
	}
}
