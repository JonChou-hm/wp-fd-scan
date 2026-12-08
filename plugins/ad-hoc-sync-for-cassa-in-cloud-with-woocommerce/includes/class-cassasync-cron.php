<?php

defined('ABSPATH') || exit;

/**
 * Schedulazioni.
 *
 *  cassasync_import_period_hook  frequenza scelta dall'utente (8 ore o giornaliera): avvia l'importazione
 *  cassasync_import_hook         "giro di lavoro" ogni 5 minuti, attivo finche' l'importazione non e' completa
 *  cassasync_check_modalita_vendita_hook   aggiorna modalita' di vendita e reparti (giornaliero)
 *  cassasync_purge_logs_hook     pulizia dei log vecchi (giornaliero)
 */
class CassaSync_Cron
{
    const HOOK_IMPORT_WORKER = 'cassasync_import_hook';
    const HOOK_IMPORT_PERIOD = 'cassasync_import_period_hook';
    const HOOK_MODES         = 'cassasync_check_modalita_vendita_hook';
    const HOOK_PURGE         = 'cassasync_purge_logs_hook';

    public static function init(): void
    {
        add_filter('cron_schedules', [__CLASS__, 'add_schedules']);

        add_action(self::HOOK_IMPORT_WORKER, ['CassaSync_Importer', 'run']);
        add_action(self::HOOK_IMPORT_PERIOD, [__CLASS__, 'schedule_import']);
        add_action(self::HOOK_MODES, [__CLASS__, 'refresh_sales_modes']);
        add_action(self::HOOK_PURGE, [__CLASS__, 'purge_logs']);

        add_action('update_option_' . CassaSync_Settings::OPT_SCHEDULER, [__CLASS__, 'on_scheduler_saved'], 10, 2);
    }

    public static function add_schedules(array $schedules): array
    {
        $schedules['five_minutes']  = ['interval' => 5 * MINUTE_IN_SECONDS, 'display' => __('Ogni 5 minuti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')];
        $schedules['eight_hours']   = ['interval' => 8 * HOUR_IN_SECONDS, 'display' => __('Ogni 8 ore', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')];

        return $schedules;
    }

    /** Avvia il giro di lavoro dell'importazione. */
    public static function schedule_import(): void
    {
        if (!wp_next_scheduled(self::HOOK_IMPORT_WORKER)) wp_schedule_event(time(), 'five_minutes', self::HOOK_IMPORT_WORKER);
    }

    /** Programma l'avvio periodico dell'importazione con la frequenza scelta. */
    public static function schedule_frequency(string $frequency): void
    {
        $allowed = CassaSync_Features::allowed_frequencies();
        if (!isset($allowed[$frequency])) $frequency = array_key_first($allowed);

        if (wp_next_scheduled(self::HOOK_IMPORT_PERIOD)) return;

        $time = time();
        if ($frequency === 'daily') {
            // Alle 4 di notte, ora di Roma.
            $dt = new DateTime('today 04:00', new DateTimeZone('Europe/Rome'));
            if ($dt->getTimestamp() <= $time) $dt->modify('+1 day');
            $time = $dt->getTimestamp();
        }

        wp_schedule_event($time, $frequency, self::HOOK_IMPORT_PERIOD);
    }

    public static function on_scheduler_saved($old, $value): void
    {
        $was_running = wp_next_scheduled(self::HOOK_IMPORT_WORKER);

        wp_clear_scheduled_hook(self::HOOK_IMPORT_WORKER);
        wp_clear_scheduled_hook(self::HOOK_IMPORT_PERIOD);

        if (empty($value['active_cron'])) return;

        self::schedule_frequency($value['frequency_cron'] ?? 'eight_hours');
        if ($was_running) wp_schedule_event($was_running, 'five_minutes', self::HOOK_IMPORT_WORKER);
    }

    public static function reschedule_maintenance(): void
    {
        if (!wp_next_scheduled(self::HOOK_MODES)) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK_MODES);
        if (!wp_next_scheduled(self::HOOK_PURGE)) wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'daily', self::HOOK_PURGE);
    }

    public static function refresh_sales_modes(): void
    {
        global $wpdb;

        $api = new CassaSync_Cic_Api($wpdb);
        $api->getSalesModes();
        $api->syncDepartments();
    }

    public static function purge_logs(): void
    {
        CassaSync_Logger::purge(14);
    }

    public static function clear_import(): void
    {
        wp_clear_scheduled_hook(self::HOOK_IMPORT_WORKER);
        wp_clear_scheduled_hook(self::HOOK_IMPORT_PERIOD);
    }

    public static function clear_all(): void
    {
        foreach ([self::HOOK_IMPORT_WORKER, self::HOOK_IMPORT_PERIOD, self::HOOK_MODES, self::HOOK_PURGE] as $hook) {
            wp_clear_scheduled_hook($hook);
        }
    }

    /** Prossima esecuzione leggibile (ora di Roma). */
    public static function next_run_label(string ...$hooks): string
    {
        foreach ($hooks as $hook) {
            $next = wp_next_scheduled($hook);
            if ($next) return wp_date('d/m/Y H:i', $next, new DateTimeZone('Europe/Rome'));
        }

        return __('Nessuna schedulazione attiva', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce');
    }
}
