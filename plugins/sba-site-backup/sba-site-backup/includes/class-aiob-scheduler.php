<?php
/**
 * Optional scheduled backups for SBA Site Backup.
 *
 * Off by default. When the user opts in, a WP-Cron event runs the same
 * chunked export the manual button uses. If the disk cannot hold the
 * backup, it is SKIPPED (never half-written) and the admin is notified.
 * Old backups are pruned to the retention count.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIOB_Scheduler {

    const HOOK = 'aiob_scheduled_backup';

    public static function init() {
        add_action(self::HOOK, array(__CLASS__, 'run'));
        add_filter('cron_schedules', array(__CLASS__, 'add_schedules'));
    }

    public static function add_schedules($schedules) {
        $schedules['aiob_weekly'] = array(
            'interval' => 7 * DAY_IN_SECONDS,
            'display'  => __('Weekly', 'sba-site-backup'),
        );
        $schedules['aiob_monthly'] = array(
            'interval' => 30 * DAY_IN_SECONDS,
            'display'  => __('Monthly', 'sba-site-backup'),
        );
        return $schedules;
    }

    /** (Re)schedule from settings. $freq: off|daily|aiob_weekly|aiob_monthly */
    public static function schedule($freq) {
        self::unschedule();
        if ($freq === 'off' || $freq === '') {
            return;
        }
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, $freq, self::HOOK);
        }
    }

    public static function unschedule() {
        $ts = wp_next_scheduled(self::HOOK);
        if ($ts) {
            wp_unschedule_event($ts, self::HOOK);
        }
    }

    public static function is_scheduled() {
        return (bool) wp_next_scheduled(self::HOOK);
    }

    /** The cron callback: runs a full export synchronously in steps. */
    public static function run() {
        if (get_option('aiob_schedule', 'off') === 'off') {
            return;
        }
        // Disk check first: skip cleanly instead of dying mid-backup.
        $dir = aiob_ensure_backup_dir();
        if ($dir instanceof WP_Error) {
            return;
        }
        $need = max(AIOB_Export::last_backup_size() * 1.5, 100 * 1024 * 1024);
        $free = disk_free_space($dir);
        if ($free !== false && $free < $need) {
            update_option('aiob_last_skip', array(
                'time'   => time(),
                'reason' => __('Not enough free disk space; backup skipped.', 'sba-site-backup'),
            ), false);
            return;
        }

        $state = AIOB_Export::start(__('Scheduled backup', 'sba-site-backup'));
        if ($state instanceof WP_Error) {
            update_option('aiob_last_skip', array('time' => time(), 'reason' => $state->get_error_message()), false);
            return;
        }
        // Run steps back-to-back until done (no browser involved).
        $guard = 0;
        do {
            $r = AIOB_Export::step();
            $guard++;
            if ($guard > 10000) {
                break; // absolute safety valve
            }
        } while (!($r instanceof WP_Error) && empty($r['done']));

        if ($r instanceof WP_Error) {
            AIOB_Export::cancel();
            update_option('aiob_last_skip', array('time' => time(), 'reason' => $r->get_error_message()), false);
            return;
        }
        delete_option('aiob_last_skip');
        self::prune();
    }

    /** Keep only the newest N backups. */
    public static function prune() {
        $keep = max(1, (int) get_option('aiob_retention', 5));
        $backups = AIOB_Export::list_backups();
        $extra = array_slice($backups, $keep);
        foreach ($extra as $b) {
            @unlink(aiob_backup_dir() . '/' . $b['file']); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
    }
}
