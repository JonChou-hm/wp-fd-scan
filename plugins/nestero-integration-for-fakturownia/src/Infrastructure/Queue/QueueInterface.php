<?php

/**
 * Queue interface.
 *
 * @package Nestero\Fakturownia\Infrastructure\Queue
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Queue;

/**
 * Abstraction over the background job queue.
 */
interface QueueInterface
{
    /**
     * Schedule a single background action.
     *
     * @param array<mixed> $args   Arguments passed to the action callback.
     * @param int|null     $when   Timestamp when the action should run.
     * @param bool         $unique Skip when the same hook, args and group is already pending or running.
     */
    public function schedule( string $hook, array $args = array(), ?int $when = null, bool $unique = true ): void;

    /**
     * Schedule an action with retry delay.
     *
     * @param array<mixed> $args   Arguments passed to the action callback.
     * @param bool         $unique Skip when the same hook, args and group is already pending or running.
     */
    public function scheduleLater( string $hook, int $delay_seconds, array $args = array(), bool $unique = true ): void;
}
