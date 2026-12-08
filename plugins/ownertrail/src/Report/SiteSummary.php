<?php
namespace OwnerTrail\Report;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Cron\Scheduler;
use OwnerTrail\Plugin;
use OwnerTrail\Score\TrustScore;
use OwnerTrail\Storage\StateRecord;

/**
 * The numbers every "how is my site" surface shows: the dashboard card, the
 * first-run report and the weekly email. Pure, so each surface says the
 * same thing.
 */
final class SiteSummary
{
    /**
     * @param StateRecord[] $records
     *
     * @return array{checked: int, attention: int, notMonitorable: int, stale: int, openFindings: int, updates: int, lastChecked: int, headline: string}
     */
    public static function build(array $records, int $openFindings, int $updatesWaiting, int $lastFullScan, int $now): array
    {
        $attention = 0;
        $unknown = 0;
        $stale = 0;
        foreach ($records as $record) {
            $band = TrustScore::band($record->trustScore);
            if ($band === 'unknown') {
                $unknown++;
            } elseif (!$record->muted && ($band === 'risk' || $band === 'watch')) {
                $attention++;
            }
            $last = $record->snapshot->lastCommitDate ? strtotime($record->snapshot->lastCommitDate . ' UTC') : false;
            if ($last !== false && $now - $last > TrustScore::VERY_STALE_DAYS * TrustScore::DAY) {
                $stale++;
            }
        }
        $checked = count($records);

        // Scheduled checks that stopped (DISABLE_WP_CRON without a real cron,
        // a broken scheduler) must not keep saying everything is fine.
        $stalled = $checked > 0 && $lastFullScan > 0 && $now - $lastFullScan > 3 * 86400;
        if ($checked === 0) {
            $headline = __('OwnerTrail has not checked your plugins yet.', 'ownertrail');
        } elseif ($stalled) {
            /* translators: %d: days since the last full check */
            $headline = sprintf(_n('OwnerTrail last checked your plugins %d day ago: scheduled checks may not be running on this site.', 'OwnerTrail last checked your plugins %d days ago: scheduled checks may not be running on this site.', (int) floor(($now - $lastFullScan) / 86400), 'ownertrail'), (int) floor(($now - $lastFullScan) / 86400));
        } elseif ($attention > 0) {
            /* translators: %d: plugins needing attention */
            $headline = sprintf(_n('%d plugin needs your attention.', '%d plugins need your attention.', $attention, 'ownertrail'), $attention);
        } elseif ($unknown === $checked) {
            $headline = __('None of your plugins can be checked.', 'ownertrail');
        } elseif ($unknown > 0) {
            // A plugin OwnerTrail cannot read is never called fine.
            $headline = sprintf(
                /* translators: 1: plugins that look fine, 2: plugins that cannot be checked */
                __('%1$s %2$s', 'ownertrail'),
                /* translators: %d: number of plugins that look fine */
                sprintf(_n('%d plugin looks fine.', '%d plugins look fine.', $checked - $unknown, 'ownertrail'), $checked - $unknown),
                /* translators: %d: number of plugins that cannot be checked */
                sprintf(_n('%d cannot be checked.', '%d cannot be checked.', $unknown, 'ownertrail'), $unknown)
            );
        } else {
            /* translators: %d: plugins checked */
            $headline = sprintf(_n('Your %d plugin looks fine.', 'All %d plugins look fine.', $checked, 'ownertrail'), $checked);
        }

        return array(
            'checked' => $checked,
            'attention' => $attention,
            'notMonitorable' => $unknown,
            'stale' => $stale,
            'openFindings' => $openFindings,
            'updates' => $updatesWaiting,
            'lastChecked' => $lastFullScan,
            'headline' => $headline,
        );
    }

    /** The same summary from this site's live data. */
    public static function fromPlugin(Plugin $plugin, int $now): array
    {
        $updates = get_site_transient('update_plugins');
        $waiting = is_object($updates) && isset($updates->response) && is_array($updates->response) ? count($updates->response) : 0;

        return self::build(
            $plugin->state()->all(),
            // Info findings (such as "cannot be checked") are already counted
            // on their own line; "to review" means something worth a look.
            // One number everywhere: unacknowledged findings above a note.
            $plugin->events()->openCount(\OwnerTrail\Model\Event::SEVERITY_LOW),
            $waiting,
            (int) get_option(Scheduler::LAST_FULL_SCAN_OPTION, 0),
            $now
        );
    }
}
