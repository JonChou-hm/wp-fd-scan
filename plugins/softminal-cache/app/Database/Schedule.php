<?php

namespace SoftminalCache\App\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The automatic cleanup: runs at 03:00 site time, daily, weekly (Sunday) or monthly (the 1st), as a
 * single WP-Cron event that is set again after each run. It removes only the kinds the owner ticked,
 * and keeps the revisions the owner chose. A long cleanup is continued by a follow-up event a minute
 * later, so one run never holds the site for long.
 */
final class Schedule
{
    const HOOK = 'softminal_cache_database_clean';

    /** The hour (site time) it runs at. */
    const HOUR = 3;

    /** Seconds one run may work before it hands over to the next. */
    const RUN_SECONDS = 20;

    public function init(): void
    {
        add_action(self::HOOK, [self::class, 'run']);
    }

    /**
     * When the next run is due, as a Unix time, or null when it is off. Pure: no WordPress calls.
     */
    public static function nextRun(string $frequency, int $from, \DateTimeZone $zone): ?int
    {
        if (!in_array($frequency, ['daily', 'weekly', 'monthly'], true)) {
            return null;
        }

        $now = (new \DateTimeImmutable('@' . $from))->setTimezone($zone);
        $at  = $now->setTime(self::HOUR, 0, 0);

        if ($frequency === 'daily') {
            if ($at <= $now) {
                $at = $at->modify('+1 day');
            }
        } elseif ($frequency === 'weekly') {
            $at = $at->modify('+' . ((7 - (int) $at->format('w')) % 7) . ' days');
            if ($at <= $now) {
                $at = $at->modify('+7 days');
            }
        } else {
            $at = $now->modify('first day of this month')->setTime(self::HOUR, 0, 0);
            if ($at <= $now) {
                $at = $now->modify('first day of next month')->setTime(self::HOUR, 0, 0);
            }
        }

        return $at->getTimestamp();
    }

    /** Set the cron event to match the saved frequency. */
    public static function sync(): void
    {
        wp_clear_scheduled_hook(self::HOOK);

        $next = self::nextRun(Settings::get()['schedule'], time(), wp_timezone());
        if ($next !== null) {
            wp_schedule_single_event($next, self::HOOK);
        }
    }

    /** Cron callback. */
    public static function run(): void
    {
        $settings = Settings::get();
        if ($settings['schedule'] === 'off' || $settings['types'] === []) {
            self::sync();

            return;
        }

        $result = Cleaner::run($settings['types'], $settings['keep'], self::RUN_SECONDS);
        Settings::recordRun(array_sum($result['deleted']), $result['done']);

        if ($result['done']) {
            self::sync();
        } elseif (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK);
        }
    }

    /** Stop the automatic run (deactivation and uninstall). */
    public static function clear(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    /**
     * @return array{next: int|null}
     */
    public static function status(): array
    {
        $next = wp_next_scheduled(self::HOOK);

        return ['next' => is_int($next) ? $next : null];
    }
}
