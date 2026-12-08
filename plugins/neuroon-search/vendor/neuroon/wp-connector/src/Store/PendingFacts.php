<?php

namespace Neuroon\Connector\Store;

defined( 'ABSPATH' ) || exit;

interface PendingFacts {
	public function save( string $shop_id, string $type, string $ref, array $payload, array $snapshot, \DateTimeImmutable $occurred_at ): int;

	public function find( string $type, string $ref, string $shop_id ): ?array;

	public function state_of( string $type, string $ref, string $shop_id ): ?string;

	public function mark_sent( string $type, string $ref, string $shop_id, ?string $digest = null ): void;

	public function mark_failed( string $type, string $ref, string $shop_id, string $reason, ?string $digest = null ): void;

	public function mark_held( string $type, string $ref, string $shop_id, string $kind, string $reason, ?string $digest = null ): void;

	public function requeue( string $type, string $ref, string $shop_id, bool $keep_attempts = false ): void;

	public function bump_attempts( string $type, string $ref, string $shop_id, ?string $digest = null ): int;

	public function attempts( string $type, string $ref, string $shop_id ): int;

	public function refs_in( string $type, string $shop_id, string $state, ?string $kind, int $limit, int $offset = 0 ): array;

	public function hold_all_queued( string $type, string $shop_id, string $kind, string $reason ): int;

	public function expire_held( \DateTimeImmutable $now ): int;

	public function expire_open( string $type, string $shop_id, \DateTimeImmutable $created_before ): int;

	public function delete_type( string $type ): int;

	public function purge_failed( \DateTimeImmutable $before ): int;

	public function counts( string $shop_id, ?string $type = null ): array;

	public function recent( string $shop_id, ?string $type, array $states, int $limit ): array;

	public function truncate(): void;
}
