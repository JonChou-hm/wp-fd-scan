<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Lifecycle;

/**
 * Plugin deactivation logic. User settings are NOT removed.
 */
class Deactivator
{
    public static function deactivate(): void
    {
        self::clearScheduledEvents();
        self::clearTransients();

        // Extension point: future deactivation of the Sendigram connection.
    }

    /**
     * Unschedules the plugin's cron events (the background sync batch runner).
     */
    private static function clearScheduledEvents(): void
    {
        $hooks = ['sendigram_mail_run_sync_batch', 'sendigram_mail_reconcile_imports'];
        foreach ($hooks as $hook) {
            $timestamp = wp_next_scheduled($hook);
            while ($timestamp !== false) {
                wp_unschedule_event($timestamp, $hook);
                $timestamp = wp_next_scheduled($hook);
            }
        }
    }

    /**
     * Removes the plugin transients.
     */
    private static function clearTransients(): void
    {
        delete_transient('sendigram_mail_account');
        delete_transient('sendigram_mail_sync_options');
    }
}
