<?php

namespace Neuroon\Connector\State;

defined( 'ABSPATH' ) || exit;

interface FactStateStore {
	public function state( string $ref ): ?string;

	public function mark_queued( string $ref ): void;

	public function mark_sent( string $ref, ?string $digest = null ): void;

	public function mark_failed( string $ref, string $reason, ?string $digest = null ): void;

	public function mark_held( string $ref, string $kind, string $reason, ?string $digest = null ): void;

	public function requeue( string $ref, bool $keep_attempts = false ): void;

	public function attempts( string $ref ): int;

	public function bump_attempts( string $ref, ?string $digest = null ): int;

	public function held_refs( string $kind ): array;

	public function queued_refs( int $limit, int $offset = 0 ): array;

	public function hold_all_queued( string $kind, string $reason ): int;

	public function expire_held( \DateTimeImmutable $now ): int;

	public function counts(): array;

	public function recent( array $states, int $limit ): array;

	public function forget_all(): void;
}
