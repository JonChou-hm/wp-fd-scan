<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Decides when the next scheduled backup is due. The due time is stored in an option and
 * checked by the 5-minute heartbeat (WP-Cron) and by the external cron URL, so a site with
 * DISABLE_WP_CRON or little traffic can still run backups on time.
 */
final class SWPB_Scheduler
{
    public const NEXT_OPTION = 'swpb_next_run';

    private SWPB_Settings $settings;
    private SWPB_Runner $runner;

    public function __construct(SWPB_Settings $settings, SWPB_Runner $runner)
    {
        $this->settings = $settings;
        $this->runner = $runner;
    }

    /**
     * Start the scheduled backup if it is due. Safe to call often.
     */
    public function maybe_run(): void
    {
        $next = $this->next_run();
        if ($next === 0 || $next > time() || $this->runner->is_running()) {
            return;
        }
        // Move the schedule forward first so a failure can't cause a retry loop.
        $this->reschedule(time() + MINUTE_IN_SECONDS);
        try {
            $this->runner->start((string)$this->settings->get('schedule_type'), 'schedule');
        } catch (SWPB_Exception $e) {
            // Already running: nothing to do, the next slot is scheduled.
        }
    }

    public function next_run(): int
    {
        if ($this->settings->get('schedule') === 'off') {
            return 0;
        }
        $next = (int)get_option(self::NEXT_OPTION, 0);
        if ($next === 0) {
            $next = $this->reschedule();
        }
        return $next;
    }

    /**
     * Compute and store the next run time strictly after $after (defaults to now).
     */
    public function reschedule(int $after = 0): int
    {
        $schedule = (string)$this->settings->get('schedule');
        if ($schedule === 'off') {
            delete_option(self::NEXT_OPTION);
            return 0;
        }

        $tz = wp_timezone();
        $after_dt = (new DateTimeImmutable('@' . ($after > 0 ? $after : time())))->setTimezone($tz);
        [$hour, $minute] = array_map('intval', explode(':', (string)$this->settings->get('schedule_time')));

        $candidate = $after_dt->setTime($hour, $minute);
        if ($schedule === 'weekly') {
            $weekday = (int)$this->settings->get('schedule_weekday');
            $diff = ($weekday - (int)$candidate->format('w') + 7) % 7;
            $candidate = $candidate->modify('+' . $diff . ' days');
            if ($candidate <= $after_dt) {
                $candidate = $candidate->modify('+7 days');
            }
        } elseif ($schedule === 'monthly') {
            $day = (int)$this->settings->get('schedule_monthday');
            $candidate = $candidate->setDate((int)$candidate->format('Y'), (int)$candidate->format('n'), $day);
            if ($candidate <= $after_dt) {
                $next_month = $candidate->modify('first day of next month');
                $candidate = $next_month->setDate((int)$next_month->format('Y'), (int)$next_month->format('n'), $day);
            }
        } else {
            if ($candidate <= $after_dt) {
                $candidate = $candidate->modify('+1 day');
            }
        }

        $ts = $candidate->getTimestamp();
        update_option(self::NEXT_OPTION, $ts, false);
        return $ts;
    }

    public function describe(): string
    {
        $next = $this->next_run();
        if ($next === 0) {
            return __('Automatic backups are off.', 'seljebackup');
        }
        return sprintf(
            /* translators: 1: date and time, 2: relative time like "5 hours" */
            __('Next automatic backup: %1$s (in %2$s)', 'seljebackup'),
            wp_date(get_option('date_format') . ' ' . get_option('time_format'), $next),
            human_time_diff(time(), $next)
        );
    }
}
