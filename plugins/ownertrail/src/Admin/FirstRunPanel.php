<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * "Your site at a glance": the first thing a new owner sees on the
 * Overview, until they press Done. The first five minutes decide whether a
 * plugin stays, so it shows what OwnerTrail found and three next steps,
 * including a one-click way to turn on email alerts.
 */
final class FirstRunPanel
{
    const DONE_META = 'ownertrail_first_run_done';

    /** @param array $summary as built by \OwnerTrail\Report\SiteSummary */
    /** @param string $lockUrl '' when Code lock is already full */
    public static function html(array $summary, bool $alertsOn, string $dismissUrl, string $alertsUrl, string $lockUrl = ''): string
    {
        $out = '<section class="ownertrail-first-run ownertrail-section" aria-labelledby="ownertrail-first-run-title">';
        $out .= '<h2 id="ownertrail-first-run-title">' . esc_html__('Your site at a glance', 'ownertrail') . '</h2>';

        if ((int) $summary['checked'] === 0) {
            $out .= '<p>' . esc_html__('OwnerTrail is reading your plugins. Press Scan now to see them straight away.', 'ownertrail') . '</p>';
        } else {
            // Findings lead when there are any: "all plugins look fine" above
            // a list of changed files reads as a contradiction.
            $findings = (int) $summary['openFindings'];
            $important = isset($summary['importantFindings']) ? (int) $summary['importantFindings'] : 0;
            if ($findings > 0) {
                $lead = $important > 0
                    /* translators: 1: findings to review, 2: how many of them are important */
                    ? sprintf(_n('%1$d finding to review, %2$d of them important.', '%1$d findings to review, %2$d of them important.', $findings, 'ownertrail'), $findings, $important)
                    /* translators: %d: findings to review */
                    : sprintf(_n('%d finding to review, nothing urgent.', '%d findings to review, nothing urgent.', $findings, 'ownertrail'), $findings);
                $out .= '<p class="ownertrail-first-run-headline">' . esc_html($lead) . '</p><ul class="ownertrail-first-run-facts">';
                /* translators: %s: e.g. "All 10 plugins look fine." */
                $out .= '<li>' . esc_html(sprintf(__('Plugin ownership: %s', 'ownertrail'), $summary['headline'])) . '</li>';
            } else {
                $out .= '<p class="ownertrail-first-run-headline">' . esc_html($summary['headline']) . '</p><ul class="ownertrail-first-run-facts">';
            }
            /* translators: %d: plugins checked */
            $out .= '<li>' . esc_html(sprintf(_n('%d plugin checked', '%d plugins checked', (int) $summary['checked'], 'ownertrail'), (int) $summary['checked'])) . '</li>';
            /* translators: %d: plugins not on wordpress.org */
            $out .= '<li>' . esc_html(sprintf(_n('%d not on wordpress.org, so its history cannot be read', '%d not on wordpress.org, so their history cannot be read', (int) $summary['notMonitorable'], 'ownertrail'), (int) $summary['notMonitorable'])) . '</li>';
            $out .= '</ul>';
        }

        $steps = array();
        if ((int) $summary['openFindings'] > 0) {
            /* translators: %d: open findings */
            $steps[] = sprintf('<a class="button" href="%s">%s</a>', esc_url(admin_url('admin.php?page=ownertrail-events&open=1')), esc_html(sprintf(_n('Review %d finding', 'Review %d findings', (int) $summary['openFindings'], 'ownertrail'), (int) $summary['openFindings'])));
        }
        if ($lockUrl !== '') {
            $steps[] = sprintf('<a class="button button-primary" href="%s">%s</a>', esc_url($lockUrl), esc_html__('Only allow code changes over FTP', 'ownertrail'));
        }
        if (!$alertsOn) {
            $steps[] = sprintf('<a class="button%s" href="%s">%s</a>', $lockUrl !== '' ? '' : ' button-primary', esc_url($alertsUrl), esc_html__('Email me when something needs attention', 'ownertrail'));
        }
        if (count($steps) < 2) {
            $steps[] = '<span class="ownertrail-first-run-tip">' . esc_html__('Mute a plugin once you have reviewed it, and OwnerTrail stays quiet about it until something new happens.', 'ownertrail') . '</span>';
        }
        $out .= '<p class="ownertrail-first-run-steps">' . implode(' ', $steps) . '</p>';
        $out .= sprintf('<p><a class="ownertrail-first-run-done" href="%s">%s</a></p>', esc_url($dismissUrl), esc_html__('Done, hide this', 'ownertrail'));

        return $out . '</section>';
    }
}
