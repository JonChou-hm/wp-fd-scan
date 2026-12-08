<?php

/**
 * Background queue health for the admin dashboard.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Nestero\Fakturownia\Infrastructure\Queue\ActionSchedulerQueue;

/**
 * Reports whether queued work is actually being processed.
 *
 * Zadania wtyczki wykonuje Action Scheduler, którego z kolei uruchamia WP-Cron.
 * Gdy cron stoi (wyłączony, zepsuta pętla zwrotna, brak ruchu na stronie),
 * dokumenty grzeczne czekają w kolejce, a panel — bez tej informacji — wygląda
 * jakby wszystko było w porządku. To najczęstsza cicha awaria integracji.
 */
final class QueueHealth
{
    /**
     * Po ilu sekundach zaległości uznajemy kolejkę za zatrzymaną. Action
     * Scheduler celuje w przebieg co minutę; kwadrans to margines na wolny
     * hosting i strony bez ruchu, a nie na realną awarię.
     */
    private const STALL_THRESHOLD = 900;

    /**
     * Build the queue status payload.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $status = array(
            'available'  => function_exists( 'as_get_scheduled_actions' ),
            'pending'    => 0,
            'oldest_due' => null,
            'stalled'    => false,
            'cron_off'   => defined( 'DISALLOW_WP_CRON' ) && DISALLOW_WP_CRON,
            'next_sync'  => null,
        );

        if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
            $status['cron_off'] = true;
        }

        if ( ! $status['available'] ) {
            return $status;
        }

        $pending = as_get_scheduled_actions(
            array(
                'group'    => ActionSchedulerQueue::GROUP,
                'status'   => 'pending',
                'per_page' => 200,
                'orderby'  => 'date',
                'order'    => 'ASC',
            ),
            'ids'
        );

        // Liczba z jednego COUNT, bez limitu strony. Lista ograniczona do 200
        // pokazywała „200 w kolejce" przy zaległości kilku tysięcy dokumentów.
        $status['pending'] = count( (array) $pending );

        if ( $status['pending'] >= 200 && class_exists( '\\ActionScheduler' ) ) {
            $total = \ActionScheduler::store()->query_actions(
                array(
                    'group'  => ActionSchedulerQueue::GROUP,
                    'status' => 'pending',
                ),
                'count'
            );

            $status['pending'] = is_numeric( $total ) ? (int) $total : $status['pending'];
        }

        if ( $status['pending'] > 0 ) {
            // Lista przyszła posortowana rosnąco po dacie, więc najstarsze
            // zadanie jest pierwsze — pytanie o datę pozostałych stu dziewięć-
            // dziesięciu dziewięciu było czystą stratą zapytań.
            $oldest = $this->dueTimestamp( $this->firstId( (array) $pending ) );

            if ( $oldest !== null ) {
                $status['oldest_due'] = $oldest;
                $status['stalled']    = ( time() - $oldest ) > self::STALL_THRESHOLD;
            }
        }

        if ( function_exists( 'as_next_scheduled_action' ) ) {
            $next = as_next_scheduled_action( 'nestero_fakt_daily_connection_check', array(), ActionSchedulerQueue::GROUP );

            if ( is_int( $next ) ) {
                $status['next_sync'] = $next;
            }
        }

        return $status;
    }

    /**
     * First action id from the result set.
     *
     * Action Scheduler zwraca identyfikatory raz jako wartości, raz jako klucze
     * tablicy — zależnie od wersji i formatu wyniku.
     *
     * @param array<int|string, int|string> $ids Identyfikatory zadań.
     */
    private function firstId( array $ids ): int
    {
        if ( count( $ids ) === 0 ) {
            return 0;
        }

        $first = (int) reset( $ids );

        if ( $first > 0 ) {
            return $first;
        }

        $keys = array_keys( $ids );

        return (int) $keys[0];
    }

    /**
     * Scheduled timestamp of a single action.
     */
    private function dueTimestamp( int $id ): ?int
    {
        if ( $id <= 0 || ! class_exists( '\ActionScheduler' ) ) {
            return null;
        }

        $date = \ActionScheduler::store()->get_date( $id );

        return $date instanceof \DateTime ? $date->getTimestamp() : null;
    }
}
