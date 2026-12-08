<?php

namespace heyrecruit\JobSync\Sync;

defined('ABSPATH') || exit;

use heyrecruit\JobSync\PostType\HeyrecruitJobPostType;

/**
 * Sammelt alles, was die Einstellungsseite ueber den Sync anzeigt.
 *
 * Eigene Klasse und nicht im Controller, weil die Anzeige die einzige Stelle
 * ist, an der ein Kunde den Sync ueberhaupt beurteilen kann: laeuft er, wann
 * lief er zuletzt, wartet noch etwas, und feuert WP-Cron ueberhaupt. Das
 * gehoert testbar und nicht in ein Template.
 */
final class HeyrecruitSyncStatus {

    /**
     * @var HeyrecruitSyncScheduler
     */
    private $scheduler;

    /**
     * @param HeyrecruitSyncScheduler|null $scheduler
     */
    public function __construct($scheduler = null) {

        $this->scheduler = $scheduler instanceof HeyrecruitSyncScheduler
            ? $scheduler
            : new HeyrecruitSyncScheduler();
    }

    /**
     * Das Ergebnis des letzten Laufs, immer in derselben Form.
     *
     * @return array<string, mixed>
     */
    public function lastRun(): array {

        $status = get_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . HeyrecruitJobSyncService::OPTION_STATUS);

        if (!is_array($status))
            $status = [];

        return [
            'finishedAt'  => (int)($status['finishedAt'] ?? 0),
            'created'     => (int)($status['created'] ?? 0),
            'updated'     => (int)($status['updated'] ?? 0),
            'retired'     => (int)($status['retired'] ?? 0),
            'failed'      => (int)($status['failed'] ?? 0),
            'pending'     => (int)($status['pending'] ?? 0),
            'unreachable' => !empty($status['unreachable']),
            'message'     => (string)($status['message'] ?? ''),
        ];
    }

    /**
     * Ist ueberhaupt schon einmal ein Lauf durchgelaufen?
     *
     * @return bool
     */
    public function hasRun(): bool {

        return $this->lastRun()['finishedAt'] > 0;
    }

    /**
     * Wie viele Eintraege noch in der Arbeitsliste stehen.
     *
     * Liest die Liste selbst und nicht den Zaehler des letzten Laufs: nach
     * einem abgebrochenen Cron-Lauf ist der Zaehler alt, die Liste nicht.
     *
     * @return int
     */
    public function pending(): int {

        $queue = get_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . HeyrecruitJobSyncService::OPTION_QUEUE);

        if (!is_array($queue))
            return 0;

        return count(is_array($queue['items'] ?? null) ? $queue['items'] : [])
            + count(is_array($queue['statusOnly'] ?? null) ? $queue['statusOnly'] : [])
            + count(is_array($queue['retire'] ?? null) ? $queue['retire'] : []);
    }

    /**
     * @return int 0, wenn nichts geplant ist
     */
    public function nextRun(): int {

        return $this->scheduler->nextRun();
    }

    /**
     * Feuert WP-Cron ueberhaupt?
     *
     * Mit DISABLE_WP_CRON in der wp-config.php laeuft nichts, solange kein
     * Server-Cron auf wp-cron.php zeigt - und dann steht die Karriereseite
     * still, ohne dass jemand einen Fehler sieht.
     *
     * @return bool
     */
    public function wpCronDisabled(): bool {

        return defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
    }

    /**
     * Der empfohlene Server-Cron.
     *
     * WP-Cron feuert nur bei einem Seitenaufruf. Auf einer Karriereseite mit
     * wenig Traffic heisst das: der Sync laeuft unregelmaessig. Deshalb steht
     * die Zeile zum Kopieren in den Einstellungen.
     *
     * @return string
     */
    public function serverCronCommand(): string {

        return sprintf(
            '*/15 * * * * wget -q -O - %s >/dev/null 2>&1',
            site_url('wp-cron.php?doing_wp_cron')
        );
    }

    /**
     * Wie viele Stellen liegen im Post Type - veroeffentlicht und als Entwurf.
     *
     * @return array<string, int>
     */
    public function postCounts(): array {

        // Der Post Type entsteht erst auf init. Laeuft die Abfrage davor, liefert
        // wp_count_posts() ein Objekt ohne die Zaehler, und ein direkter Zugriff
        // waere eine Warnung im Backend.
        if (!post_type_exists(HeyrecruitJobPostType::POST_TYPE))
            return ['publish' => 0, 'draft' => 0];

        $counts = wp_count_posts(HeyrecruitJobPostType::POST_TYPE);

        return [
            'publish' => (int)($counts->publish ?? 0),
            'draft'   => (int)($counts->draft ?? 0),
        ];
    }

    /**
     * Alles auf einmal, fuer das Template.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array {

        return [
            'hasRun'            => $this->hasRun(),
            'lastRun'           => $this->lastRun(),
            'pending'           => $this->pending(),
            'nextRun'           => $this->nextRun(),
            'wpCronDisabled'    => $this->wpCronDisabled(),
            'serverCronCommand' => $this->serverCronCommand(),
            'postCounts'        => $this->postCounts(),
        ];
    }
}
