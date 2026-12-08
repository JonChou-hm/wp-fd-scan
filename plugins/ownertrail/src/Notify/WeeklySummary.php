<?php
namespace OwnerTrail\Notify;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;
use OwnerTrail\Report\SiteSummary;
use OwnerTrail\Support\SettingsInterface;

/**
 * The optional Monday email: proof, once a week, that OwnerTrail is
 * watching. Off until the owner turns it on in Settings.
 */
final class WeeklySummary
{
    const HOOK = 'ownertrail_weekly_summary';
    const MIN_GAP = 518400; // six days

    public static function register(): void
    {
        add_action(self::HOOK, static function (): void {
            $plugin = Plugin::instance();
            self::send($plugin->settings(), SiteSummary::fromPlugin($plugin, time()) + \OwnerTrail\Admin\ProMoments::weeklyFromPlugin($plugin, time()), time());
        });
    }

    /** Schedules the weekly event once; safe to call on every admin load. */
    public static function schedule(): void
    {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(self::nextMonday(), 'weekly', self::HOOK);
        }
    }

    /** Next Monday 08:00 in the site's time zone, as a UTC timestamp. */
    public static function nextMonday(): int
    {
        return (new \DateTimeImmutable('next monday 08:00', wp_timezone()))->getTimestamp();
    }

    public static function send(SettingsInterface $settings, array $summary, int $now): bool
    {
        if (!$settings->get('weekly_summary', false) || $now - (int) $settings->get('last_weekly_at', 0) < self::MIN_GAP) {
            return false;
        }
        $to = (string) $settings->get('email_address', '');
        $to = $to !== '' ? $to : (string) get_option('admin_email', '');
        if ($to === '') {
            return false;
        }
        /* translators: %s: site name */
        $subject = sprintf(__('[%s] OwnerTrail weekly summary', 'ownertrail'), wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES));
        if (!wp_mail($to, $subject, self::body($summary))) {
            return false;
        }
        $settings->set('last_weekly_at', $now);

        return true;
    }

    public static function body(array $summary): string
    {
        $lines = array(
            $summary['headline'],
            '',
            /* translators: %d: plugins checked */
            sprintf(__('Plugins checked: %d', 'ownertrail'), $summary['checked']),
            /* translators: %d: number of plugin updates waiting */
            sprintf(_n('%d update waiting', '%d updates waiting', $summary['updates'], 'ownertrail'), $summary['updates']),
        );
        if ($summary['stale'] > 0) {
            /* translators: %d: plugins with no commit in two years */
            $lines[] = sprintf(_n('%d plugin has not been updated in two years.', '%d plugins have not been updated in two years.', $summary['stale'], 'ownertrail'), $summary['stale']);
        }
        $hold = isset($summary['proHold']) ? (int) $summary['proHold'] : 0;
        $restore = isset($summary['proRestore']) ? (int) $summary['proRestore'] : 0;
        if ($hold > 0 || $restore > 0) {
            $parts = array();
            if ($hold > 0) {
                /* translators: %d: updates OwnerTrail Pro would have held */
                $parts[] = sprintf(_n('held %d update until you approved it', 'held %d updates until you approved them', $hold, 'ownertrail'), $hold);
            }
            if ($restore > 0) {
                /* translators: %d: changed files OwnerTrail Pro could have put back */
                $parts[] = sprintf(_n('put %d changed file back to the genuine copy', 'put %d changed files back to the genuine copy', $restore, 'ownertrail'), $restore);
            }
            $lines[] = '';
            /* translators: %s: what OwnerTrail Pro would have done, e.g. "held 1 update until you approved it" */
            $lines[] = sprintf(__('This week, OwnerTrail Pro would have %s.', 'ownertrail'), implode(__(' and ', 'ownertrail'), $parts));
        }
        $lines[] = '';
        $lines[] = admin_url('admin.php?page=ownertrail');
        $lines[] = '';
        $lines[] = __('You get this because the weekly summary is on in OwnerTrail > Settings.', 'ownertrail');

        return implode("\n", $lines);
    }
}
