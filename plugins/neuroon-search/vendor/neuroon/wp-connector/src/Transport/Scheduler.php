<?php

namespace Neuroon\Connector\Transport;

defined( 'ABSPATH' ) || exit;

interface Scheduler {
	public function schedule( int $timestamp, string $hook, array $args ): void;

	public function enqueue_async( string $hook, array $args ): void;

	public function has( string $hook, array $args ): bool;

	public function has_pending( string $hook, array $args ): bool;

	public function unschedule_all( string $hook ): void;
}
