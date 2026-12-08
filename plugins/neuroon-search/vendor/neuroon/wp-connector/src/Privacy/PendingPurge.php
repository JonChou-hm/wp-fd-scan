<?php

namespace Neuroon\Connector\Privacy;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\State\Fact;
use Neuroon\Connector\Store\PendingFacts;

defined( 'ABSPATH' ) || exit;

final class PendingPurge {
	private const TYPES = array( 'commerce.shopper.identified', 'commerce.cart.updated' );
	private const SCAN  = 500;

	private $pending;
	private $connection;

	public function __construct( PendingFacts $pending, Connection $connection ) {
		$this->pending    = $pending;
		$this->connection = $connection;
	}

	public function purge( string $email, ?string $customer_id ): int {
		$shop    = $this->connection->shop_id();
		$removed = 0;
		foreach ( self::TYPES as $type ) {
			foreach ( array( Fact::QUEUED, Fact::HELD ) as $state ) {
				$removed += $this->purge_state( $type, $state, $shop, $email, $customer_id );
			}
		}
		return $removed;
	}

	private function purge_state( string $type, string $state, string $shop, string $email, ?string $customer_id ): int {
		$removed = 0;
		$kept    = 0;
		do {
			$refs = $this->pending->refs_in( $type, $shop, $state, null, self::SCAN, $kept );
			foreach ( $refs as $ref ) {
				$row = $this->pending->find( $type, $ref, $shop );
				if ( null !== $row && null !== $row['payload'] && $this->belongs( $row['payload'], $email, $customer_id ) ) {
					$this->pending->mark_sent( $type, $ref, $shop );
					++$removed;
				} else {
					++$kept;
				}
			}
		} while ( count( $refs ) === self::SCAN );
		return $removed;
	}

	private function belongs( array $payload, string $email, ?string $customer_id ): bool {
		$customer   = isset( $payload['customer'] ) && is_array( $payload['customer'] ) ? $payload['customer'] : array();
		$same_email = isset( $customer['email'] ) && 0 === strcasecmp( (string) $customer['email'], $email );
		$same_id    = null !== $customer_id && isset( $customer['externalCustomerId'] ) && (string) $customer['externalCustomerId'] === $customer_id;
		return $same_email || $same_id;
	}
}
