<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Sync;

/**
 * Hourly WP-Cron job that closes the loop the webhook can't: pending batches
 * whose callback never arrived are marked stale after a timeout, and rows past
 * the retention window are pruned.
 */
class Reconciler
{
    /** @var string */
    public const HOOK = 'sendigram_mail_reconcile_imports';

    /** @var int Seconds a batch may stay pending before it is marked stale. */
    public const STALE_AFTER = 1800; // 30 minutes

    /** @var int Days a log row is retained before pruning. */
    public const RETENTION_DAYS = 30;

    /** @var string Transient throttling the inline sweep. */
    private const THROTTLE = 'sendigram_mail_reconcile_throttle';

    /** @var int Minimum seconds between two inline sweeps. */
    private const THROTTLE_TTL = 300;

    /** Registers the cron callback. Called from Plugin::boot unconditionally. */
    public function register(): void
    {
        add_action(self::HOOK, [$this, 'run']);
    }

    /** Schedules the recurring sweep if not already scheduled. */
    public static function schedule(): void
    {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::HOOK);
        }
    }

    /**
     * Runs the sweep inline when its own cron event is overdue or absent.
     *
     * Without this, a site whose WP-Cron never fires would leave every batch
     * `pending` forever, and the UI — which treats pending batches as "still
     * confirming" — would never reach a terminal state. Two statements, so the
     * only real cost is the throttle that keeps it off every page load.
     */
    public static function driveIfCronIsLate(): void
    {
        $next = wp_next_scheduled(self::HOOK);
        $isLate = $next === false || $next < (time() - MINUTE_IN_SECONDS);

        if (!$isLate || get_transient(self::THROTTLE) !== false) {
            return;
        }

        // Set before running: a failing sweep must not retry on every request.
        // On a cron-less site this throttle is effectively the schedule.
        set_transient(self::THROTTLE, time(), self::THROTTLE_TTL);

        (new self())->run();
    }

    public function run(): void
    {
        // Ask the EMS before giving up: only batches the pull channel cannot
        // confirm either are marked stale.
        (new Confirmer())->sweep();

        ImportLog::markStale(self::STALE_AFTER);
        ImportLog::prune(self::RETENTION_DAYS);
    }
}
