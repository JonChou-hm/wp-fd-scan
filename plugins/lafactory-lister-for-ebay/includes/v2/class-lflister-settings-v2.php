<?php
defined('ABSPATH') || exit;

/**
 * Settings v2: the writers of the sync settings, shared by the onboarding
 * wizard and the settings screens.
 */
class LFLISTER_Settings_V2 {




    const SYNC_CADENCES   = ['disabled', '15m', '1h', '6h', 'daily'];
    const SYNC_DIRECTIONS = ['woo_to_ebay', 'ebay_to_woo', 'bidirectional'];

    /**
     * Cadence -> WP schedule name, shared with the onboarding wizard.
     * Concatenating 'lflister_' . $interval is not enough: it would yield the
     * non-existent schedule `lflister_15m` for the 15m cadence.
     */
    const CADENCE_SCHEDULES = [
        '15m'   => 'lflister_30min',
        '1h'    => 'lflister_1h',
        '6h'    => 'lflister_6h',
        'daily' => 'lflister_daily',
    ];




    // - Public writers of the real settings --------------
    //
    // These methods are the only write path: the Settings page and the
    // onboarding wizard call the same ones, so they cannot diverge.

    /**
     * Write capability for the settings. `manage_lflister` is accepted because the
     * onboarding wizard runs under that capability (it is its REST entry
     * point): without it, its writes would be silently ignored.
     */
    private static function can_write_settings(): bool {
        return current_user_can('lflister_manage_settings') || current_user_can('manage_lflister');
    }

    /**
     * Writes the cadence AND reschedules the cron. Both, always: setting the
     * option without touching `lflister_cron_sync` would leave the old interval
     * running.
     */
    public static function set_cadence(string $cadence): bool {
        if (!self::can_write_settings()) return false;
        $c = sanitize_key($cadence);
        // The cadences only the classic Settings page offers (2h, 4h, 12h,
        // 30min) are accepted too: this page displays them, so saving it must
        // be able to write back what it displayed.
        if (!in_array($c, self::SYNC_CADENCES, true)
            && !isset(LFLISTER_Settings::SYNC_INTERVAL_SCHEDULES[$c])) return false;

        update_option('lflister_sync_interval', $c, false);
        wp_clear_scheduled_hook('lflister_cron_sync');
        $sched = LFLISTER_Settings::cron_schedule_for_interval($c);
        if ($sched !== '') wp_schedule_event(time() + 60, $sched, 'lflister_cron_sync');
        return true;
    }

    public static function set_direction(string $direction): bool {
        if (!self::can_write_settings()) return false;
        $d = sanitize_key($direction);
        if (!in_array($d, self::SYNC_DIRECTIONS, true)) return false;
        update_option('lflister_sync_direction', $d, false);
        return true;
    }



}
