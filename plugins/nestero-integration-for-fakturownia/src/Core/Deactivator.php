<?php

/**
 * Plugin deactivation logic.
 *
 * @package Nestero\Fakturownia\Core
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Core;

use Nestero\Fakturownia\Infrastructure\Queue\ActionSchedulerQueue;

/**
 * Runs during plugin deactivation.
 *
 * Zatrzymuje wyłącznie zadania w tle. Konfiguracja, token i powiązania faktur
 * zostają — usuwa je dopiero deinstalacja (uninstall.php), zgodnie ze
 * specyfikacją (deaktywacja nie może niszczyć danych księgowych ani ustawień).
 */
final class Deactivator
{
    /**
     * Deactivate the plugin.
     */
    public static function deactivate(): void
    {
        delete_transient( 'nestero_fakt_connection_status' );

        self::cancelScheduledActions();
    }

    /**
     * Cancel all background jobs scheduled by the plugin.
     *
     * Całą grupę naraz: `as_unschedule_all_actions( $hook, array(), $group )`
     * dopasowuje wyłącznie akcje z PUSTĄ listą argumentów, więc zadania faktur i
     * maili (zawsze z argumentami) przeżywały dezaktywację i odpalały się na
     * hooku, którego nikt już nie obsługiwał. Wiersze w bazie zostają w swoim
     * stanie — aktywacja wznawia te, które na coś czekały.
     */
    private static function cancelScheduledActions(): void
    {
        if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
            return;
        }

        as_unschedule_all_actions( '', array(), ActionSchedulerQueue::GROUP );
    }
}
