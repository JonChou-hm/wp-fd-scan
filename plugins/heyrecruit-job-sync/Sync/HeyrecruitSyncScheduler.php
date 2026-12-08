<?php

namespace heyrecruit\JobSync\Sync;

defined('ABSPATH') || exit;

/**
 * Haengt den Sync an WP-Cron.
 *
 * WP-Cron feuert nur, wenn die Seite aufgerufen wird. Auf einer Karriereseite
 * mit wenig Traffic heisst das: der Sync laeuft unregelmaessig oder gar nicht.
 * Deshalb kennt der Hook auch einen direkten Einstieg - ein echter Server-Cron
 * auf wp-cron.php ist die empfohlene Betriebsart und wird in den Einstellungen
 * dokumentiert.
 */
final class HeyrecruitSyncScheduler {

    /**
     * @var string
     */
    public const CRON_HOOK = 'heyrecruit_sync_jobs';

    /**
     * Eigener Intervallname - WordPress kennt von Haus aus nur hourly und
     * groeber, und eine Stunde Verzug beim Publish ist fachlich zu viel.
     *
     * @var string
     */
    public const INTERVAL = 'heyrecruit_quarter_hour';

    /**
     * @var int
     */
    private const INTERVAL_SECONDS = 900;

    /**
     * Registriert Intervall und Hook. Muss bei jedem Request laufen, nicht nur
     * bei der Aktivierung - ein Hook ohne registrierte Callback-Funktion feuert
     * ins Leere und WP-Cron raeumt den Eintrag irgendwann ab.
     *
     * @return void
     */
    public function boot(): void {

        add_filter('cron_schedules', [$this, 'registerInterval']);

        add_action(self::CRON_HOOK, [$this, 'runSync']);
    }

    /**
     * @param mixed $schedules
     *
     * @return array<string, array<string, mixed>>
     */
    public function registerInterval($schedules): array {

        if (!is_array($schedules))
            $schedules = [];

        $schedules[self::INTERVAL] = [
            'interval' => self::INTERVAL_SECONDS,
            'display'  => __('Every 15 minutes (Heyrecruit)', 'heyrecruit-job-sync'),
        ];

        return $schedules;
    }

    /**
     * Der Cron-Einstieg.
     *
     * Der Service wird erst hier gebaut: sein Konstruktor authentifiziert gegen
     * die API, und das darf nicht bei jedem Seitenaufbau passieren, nur weil
     * der Hook registriert ist.
     *
     * @return void
     */
    public function runSync(): void {

        $service = new HeyrecruitJobSyncService();

        $service->run();
    }

    /**
     * @return void
     */
    public function schedule(): void {

        if (wp_next_scheduled(self::CRON_HOOK) !== false)
            return;

        wp_schedule_event(time() + 60, self::INTERVAL, self::CRON_HOOK);
    }

    /**
     * @return void
     */
    public function unschedule(): void {

        // wp_clear_scheduled_hook statt wp_unschedule_event: bei einem
        // erneuten Aktivieren oder nach einem Absturz koennen mehrere Eintraege
        // desselben Hooks in der Warteschlange stehen.
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    /**
     * @return int 0, wenn nichts geplant ist
     */
    public function nextRun(): int {

        $next = wp_next_scheduled(self::CRON_HOOK);

        return $next === false ? 0 : (int)$next;
    }
}
