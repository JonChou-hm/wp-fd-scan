<?php

namespace Neuroon\Connector\Connection;

use Neuroon\Connector\Transport\HttpGateway;
use Neuroon\Connector\Transport\Response;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class Verifier {
	private const TIMEOUT = 15;

	private $gateway;
	private $connection;

	public function __construct( HttpGateway $gateway, Connection $connection ) {
		$this->gateway    = $gateway;
		$this->connection = $connection;
	}

	public function verify( string $api_key ) {
		$response = $this->gateway->request(
			'POST',
			rtrim( $this->connection->api_url(), '/' ) . '/plugin/shops/verify',
			$this->headers( $api_key ),
			(string) wp_json_encode( array( 'domain' => get_site_url() ) ),
			self::TIMEOUT
		);
		$body = $response->body();
		if ( 200 !== $response->status() || ! is_array( $body ) ) {
			return new \WP_Error( 'nrn_verification_error', $this->message( $response ) );
		}
		if ( empty( $body['shopId'] ) || empty( $body['verificationCode'] ) ) {
			return new \WP_Error( 'nrn_verification_invalid', __( 'Invalid response from Neuroon. Please try again.', 'neuroon-connector' ) );
		}
		return array(
			'shopId'           => (string) $body['shopId'],
			'verificationCode' => (string) $body['verificationCode'],
			'name'             => isset( $body['name'] ) ? (string) $body['name'] : '',
		);
	}

	public function unverify( string $shop_id, string $api_key ) {
		$response = $this->gateway->request(
			'DELETE',
			rtrim( $this->connection->api_url(), '/' ) . '/plugin/shops/' . rawurlencode( $shop_id ) . '/verify',
			$this->headers( $api_key ),
			null,
			self::TIMEOUT
		);
		if ( 200 === $response->status() || 204 === $response->status() ) {
			return true;
		}
		return new \WP_Error( 'nrn_unverification_error', '' !== $response->message() ? $response->message() : __( 'Could not disconnect your store. Please try again.', 'neuroon-connector' ) );
	}

	private function headers( string $api_key ): array {
		return array(
			'X-Shop-API-Key'      => $api_key,
			'Origin'              => get_site_url(),
			'Content-Type'        => 'application/json',
			'Accept'              => 'application/json',
			'X-Neuroon-Connector' => Version::CURRENT,
		);
	}

	private function message( Response $response ): string {
		return '' !== $response->message() ? $response->message() : __( 'Verification failed. Please check your API key and try again.', 'neuroon-connector' );
	}
}
