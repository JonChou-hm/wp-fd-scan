<?php

/**
 * Action Scheduler queue implementation.
 *
 * @package Nestero\Fakturownia\Infrastructure\Queue
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Queue;

/**
 * Schedules background jobs via WooCommerce Action Scheduler.
 */
final class ActionSchedulerQueue implements QueueInterface
{
    public const GROUP = 'nestero_fakt';

    /**
     * Schedule a single background action.
     *
     * Unikalność w Action Schedulerze obejmuje także akcję, która właśnie się
     * wykonuje. Ponowienie planowane z wnętrza tej akcji, z tymi samymi
     * argumentami, musi więc iść z `$unique = false` — inaczej harmonogram po
     * cichu je odrzuca i dokument zostaje na zawsze w stanie błędu.
     *
     * @param array<mixed> $args   Arguments passed to the action callback.
     * @param int|null     $when   Timestamp when the action should run.
     * @param bool         $unique Skip when the same hook, args and group is already pending or running.
     */
    public function schedule( string $hook, array $args = array(), ?int $when = null, bool $unique = true ): void
    {
        if ( ! function_exists( 'as_enqueue_async_action' ) ) {
            return;
        }

        if ( $when === null || $when <= time() ) {
            as_enqueue_async_action( $hook, $args, self::GROUP, $unique );

            return;
        }

        as_schedule_single_action( $when, $hook, $args, self::GROUP, $unique );
    }

    /**
     * Schedule an action after a delay.
     *
     * @param array<mixed> $args   Arguments passed to the action callback.
     * @param bool         $unique Skip when the same hook, args and group is already pending or running.
     */
    public function scheduleLater( string $hook, int $delay_seconds, array $args = array(), bool $unique = true ): void
    {
        $this->schedule( $hook, $args, time() + $delay_seconds, $unique );
    }
}
