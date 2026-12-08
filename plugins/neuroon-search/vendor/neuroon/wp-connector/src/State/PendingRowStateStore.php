<?php

namespace Neuroon\Connector\State;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Store\PendingFacts;

defined( 'ABSPATH' ) || exit;

final class PendingRowStateStore implements FactStateStore, ExpiresOpenFacts {
	private $facts;
	private $connection;
	private $type;

	public function __construct( PendingFacts $facts, Connection $connection, string $type ) {
		$this->facts      = $facts;
		$this->connection = $connection;
		$this->type       = $type;
	}

	public function state( string $ref ): ?string {
		return $this->facts->state_of( $this->type, $ref, $this->connection->shop_id() );
	}

	public function mark_queued( string $ref ): void {
	}

	public function mark_sent( string $ref, ?string $digest = null ): void {
		$this->facts->mark_sent( $this->type, $ref, $this->connection->shop_id(), $digest );
	}

	public function mark_failed( string $ref, string $reason, ?string $digest = null ): void {
		$this->facts->mark_failed( $this->type, $ref, $this->connection->shop_id(), $reason, $digest );
	}

	public function mark_held( string $ref, string $kind, string $reason, ?string $digest = null ): void {
		$this->facts->mark_held( $this->type, $ref, $this->connection->shop_id(), $kind, $reason, $digest );
	}

	public function requeue( string $ref, bool $keep_attempts = false ): void {
		$this->facts->requeue( $this->type, $ref, $this->connection->shop_id(), $keep_attempts );
	}

	public function attempts( string $ref ): int {
		return $this->facts->attempts( $this->type, $ref, $this->connection->shop_id() );
	}

	public function bump_attempts( string $ref, ?string $digest = null ): int {
		return $this->facts->bump_attempts( $this->type, $ref, $this->connection->shop_id(), $digest );
	}

	public function held_refs( string $kind ): array {
		return $this->facts->refs_in( $this->type, $this->connection->shop_id(), Fact::HELD, $kind, 200 );
	}

	public function queued_refs( int $limit, int $offset = 0 ): array {
		return $this->facts->refs_in( $this->type, $this->connection->shop_id(), Fact::QUEUED, null, $limit, $offset );
	}

	public function hold_all_queued( string $kind, string $reason ): int {
		return $this->facts->hold_all_queued( $this->type, $this->connection->shop_id(), $kind, $reason );
	}

	public function expire_held( \DateTimeImmutable $now ): int {
		return $this->facts->expire_held( $now );
	}

	public function expire_open( \DateTimeImmutable $created_before ): int {
		return $this->facts->expire_open( $this->type, $this->connection->shop_id(), $created_before );
	}

	public function counts(): array {
		return $this->facts->counts( $this->connection->shop_id(), $this->type );
	}

	public function recent( array $states, int $limit ): array {
		return $this->facts->recent( $this->connection->shop_id(), $this->type, $states, $limit );
	}

	public function forget_all(): void {
		$this->facts->truncate();
	}
}
