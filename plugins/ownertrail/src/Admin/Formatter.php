<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Score\TrustScore;

final class Formatter
{
    /** The capital first letter for an avatar; mbstring is optional on some hosts. */
    public static function initial(string $text): string
    {
        return function_exists('mb_strtoupper') && function_exists('mb_substr')
            ? mb_strtoupper(mb_substr($text, 0, 1))
            : strtoupper(substr($text, 0, 1));
    }

    public static function bandClass(?int $score): string
    {
        return 'ownertrail-band-' . TrustScore::band($score);
    }

    public static function scoreLabel(?int $score): string
    {
        if ($score === null) {
            return __('Unknown: not monitorable', 'ownertrail');
        }

        return (string) $score;
    }

    /**
     * The band's own name — OK, Watch, Risk — as raw translated text.
     * Callers must esc_html() it themselves.
     *
     * Used where the ring already carries the number, so the pill beside it
     * names the band instead of repeating the score.
     */
    public static function bandLabel(?int $score): string
    {
        switch (TrustScore::band($score)) {
            case 'ok':
                return __('OK', 'ownertrail');
            case 'watch':
                return __('Watch', 'ownertrail');
            case 'risk':
                return __('Risk', 'ownertrail');
            default:
                return __('Not monitorable', 'ownertrail');
        }
    }

    /**
     * The whole fleet drawn as one donut, as pre-escaped inline SVG.
     *
     * Each band gets an arc proportional to its share, drawn on the same
     * radius-15.9155 circle whose circumference is exactly 100 — so a band's
     * percentage is its stroke-dasharray length, and each arc starts where
     * the previous one ended via stroke-dashoffset. No JavaScript, no
     * charting library, no arithmetic beyond the percentages.
     *
     * Decorative: the legend beside it names every band and its count, so
     * this is hidden from assistive technology.
     *
     * @param array<string,int> $counts keyed by band: risk, watch, ok, unknown
     */
    public static function fleetDonut(array $counts, int $size = 96): string
    {
        $order = array('risk', 'watch', 'ok', 'unknown');
        $total = 0;
        foreach ($order as $band) {
            $total += isset($counts[$band]) ? max(0, (int) $counts[$band]) : 0;
        }

        $path = 'M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831';
        $size = max(48, min(240, $size));
        $arcs = '';
        $offset = 25; // Start at twelve o'clock rather than three.

        if ($total > 0) {
            foreach ($order as $band) {
                $count = isset($counts[$band]) ? max(0, (int) $counts[$band]) : 0;
                if ($count === 0) {
                    continue;
                }

                $share = round($count / $total * 100, 2);
                $arcs .= sprintf(
                    '<path class="ownertrail-donut-arc ownertrail-ring-%s" d="%s" fill="none" stroke="currentColor"'
                    . ' stroke-width="4" stroke-dasharray="%s, %s" stroke-dashoffset="%s"/>',
                    esc_attr($band),
                    $path,
                    $share,
                    round(100 - $share, 2),
                    $offset
                );
                $offset -= $share;
            }
        }

        return sprintf(
            '<span class="ownertrail-donut" aria-hidden="true">'
            . '<svg viewBox="0 0 36 36" width="%1$d" height="%1$d" focusable="false">'
            . '<path class="ownertrail-ring-track" d="%2$s" fill="none" stroke="currentColor" stroke-width="4"/>%3$s'
            . '</svg><span class="ownertrail-donut-total"><b>%4$d</b></span></span>',
            $size,
            $path,
            $arcs,
            $total
        );
    }

    /**
     * A trust score drawn as a ring, as pre-escaped inline SVG.
     *
     * The circle's radius is 15.9155 because that makes its circumference
     * exactly 100, so the score maps straight onto stroke-dasharray with no
     * arithmetic and no JavaScript. An unknown score draws the empty track
     * and an em dash.
     *
     * Safe to echo directly: every interpolated value is an int this method
     * clamps itself, or a class name derived from TrustScore::band(). No
     * caller-supplied or remote string reaches the markup. The ring is
     * decorative — an adjacent label always carries the score as text — so
     * it is hidden from assistive technology.
     */
    public static function scoreRing(?int $score, int $size = 38): string
    {
        $band = TrustScore::band($score);
        $filled = $score === null ? 0 : max(0, min(100, $score));
        $size = max(16, min(160, $size));

        return sprintf(
            '<span class="ownertrail-ring ownertrail-ring-%1$s" aria-hidden="true">'
            . '<svg viewBox="0 0 36 36" width="%2$d" height="%2$d" focusable="false">'
            . '<path class="ownertrail-ring-track" d="%3$s" fill="none" stroke="currentColor" stroke-width="3"/>'
            . '<path class="ownertrail-ring-fill" d="%3$s" fill="none" stroke="currentColor" stroke-width="3"'
            . ' stroke-linecap="round" stroke-dasharray="%4$d, 100"/>'
            . '</svg><span class="ownertrail-ring-value">%5$s</span></span>',
            esc_attr($band),
            $size,
            'M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831',
            $filled,
            $score === null ? '&mdash;' : (int) $score
        );
    }

    /**
     * Raw translated label — NOT escaped, on either branch. Callers must
     * esc_html() the return value themselves (every call site in this
     * codebase does). Rule ids are engine-generated, never remote, so the
     * fallback branch exists only for forward-compatibility with a rule id
     * this method doesn't yet know about.
     */
    public static function ruleLabel(string $ruleId): string
    {
        $labels = array(
            'R1' => __('Ownership change', 'ownertrail'),
            'R2' => __('New committer', 'ownertrail'),
            'R3' => __('Dormant then active', 'ownertrail'),
            'R4a' => __('Not updated recently', 'ownertrail'),
            'R4b' => __('Removed from directory', 'ownertrail'),
            'R5' => __('Not monitorable', 'ownertrail'),
            'R6' => __('Code changed', 'ownertrail'),
            'R7' => __('Unexpected code', 'ownertrail'),
            'R8' => __('Access change', 'ownertrail'),
            'R9' => __('Start-up files', 'ownertrail'),
            'R10' => __('Looks like malware', 'ownertrail'),
            'R12' => __('Code package', 'ownertrail'),
            'R13' => __('Back-dated file', 'ownertrail'),
            'R14' => __('Development files', 'ownertrail'),
            'R11' => __('What search engines see', 'ownertrail'),
            \OwnerTrail\Scan\Reconciler::RULE_REMOVED => __('Plugin removed', 'ownertrail'),
        );

        return isset($labels[$ruleId]) ? $labels[$ruleId] : $ruleId;
    }

    /**
     * Raw translated label — NOT escaped, on either branch. Callers must
     * esc_html() the return value themselves (every call site in this
     * codebase does). Severities are engine-generated, never remote, so the
     * fallback branch exists only for forward-compatibility with a severity
     * this method doesn't yet know about.
     */
    public static function severityLabel(string $severity): string
    {
        $labels = array(
            Event::SEVERITY_CRITICAL => __('Critical', 'ownertrail'),
            Event::SEVERITY_HIGH => __('High', 'ownertrail'),
            Event::SEVERITY_MEDIUM => __('Medium', 'ownertrail'),
            Event::SEVERITY_LOW => __('Low', 'ownertrail'),
            Event::SEVERITY_INFO => __('Info', 'ownertrail'),
        );

        return isset($labels[$severity]) ? $labels[$severity] : $severity;
    }

    /**
     * Localised, HTML-escaped description of an event.
     *
     * Every interpolated value originates in remote data and is escaped here.
     * The return value is safe to echo directly and MUST NOT be escaped again.
     */
    public static function describe(Event $event): string
    {
        $detail = $event->detail;

        switch ($event->ruleId) {
            case 'R1':
                $parts = array();
                $from = self::detailString($detail, 'author_from');
                $to = self::detailString($detail, 'author_to');
                if ($from !== $to) {
                    $parts[] = sprintf(
                        /* translators: 1: previous author, 2: new author */
                        esc_html__('Author changed from %1$s to %2$s.', 'ownertrail'),
                        esc_html($from === '' ? __('(none)', 'ownertrail') : $from),
                        esc_html($to === '' ? __('(none)', 'ownertrail') : $to)
                    );
                }
                $added = self::detailList($detail, 'contributors_added');
                if ($added !== '') {
                    $parts[] = sprintf(
                        /* translators: %s: comma-separated list of contributor usernames */
                        esc_html__('Contributors added: %s.', 'ownertrail'),
                        $added
                    );
                }
                $removed = self::detailList($detail, 'contributors_removed');
                if ($removed !== '') {
                    $parts[] = sprintf(
                        /* translators: %s: comma-separated list of contributor usernames */
                        esc_html__('Contributors removed: %s.', 'ownertrail'),
                        $removed
                    );
                }

                return $parts === array()
                    ? esc_html__('Ownership details changed.', 'ownertrail')
                    : implode(' ', $parts);

            case 'R2':
                return sprintf(
                    /* translators: 1: committer username, 2: SVN revision number */
                    esc_html__('%1$s committed to this plugin for the first time, at revision %2$s.', 'ownertrail'),
                    esc_html(self::detailString($detail, 'committer')),
                    esc_html(self::detailString($detail, 'first_revision'))
                );

            case 'R3':
                return sprintf(
                    /* translators: %s: number of days */
                    esc_html__('A new release arrived after %s days without any commits.', 'ownertrail'),
                    esc_html(self::detailString($detail, 'dormant_days'))
                );

            case 'R4a':
                return sprintf(
                    /* translators: %s: number of days */
                    esc_html__('No update has been published for %s days.', 'ownertrail'),
                    esc_html(self::detailString($detail, 'days_since_update'))
                );

            case 'R4b':
                if (!empty($event->detail['closed'])) {
                    $date = self::detailString($event->detail, 'closed_date');
                    $reason = self::detailString($event->detail, 'reason');

                    return esc_html(sprintf(
                        /* translators: 1: date the plugin was closed, 2: wordpress.org's reason, such as "Security Issue" */
                        __('wordpress.org closed this plugin on %1$s. Reason given: %2$s. A closed plugin gets no more fixes: replace it or remove it.', 'ownertrail'),
                        $date !== '' ? $date : __('an unknown date', 'ownertrail'),
                        $reason !== '' ? $reason : __('none', 'ownertrail')
                    ));
                }

                return esc_html__('This plugin is no longer available on wordpress.org. Directory removal is often a security closure.', 'ownertrail');

            case 'R5':
                return esc_html__('This plugin is not distributed through wordpress.org, so its ownership cannot be monitored.', 'ownertrail');

            case 'R6':
            case 'R7':
            case 'R14':
                $files = isset($event->detail['files']) && is_array($event->detail['files']) ? array_values($event->detail['files']) : array();
                $shown = array_slice($files, 0, 5);
                $more = count($files) - count($shown);

                $restored = '';
                if (isset($event->detail['restored_at']) && is_numeric($event->detail['restored_at'])) {
                    $when = self::relativeAge((int) $event->detail['restored_at'], time());
                    $restored = ' <span class="ownertrail-restored">' . esc_html($event->ruleId === 'R7'
                        /* translators: %s: how long ago, e.g. "2 hours ago" */
                        ? sprintf(__('Since removed, %s. Acknowledge it once you know who did it.', 'ownertrail'), $when)
                        /* translators: %s: how long ago, e.g. "2 hours ago" */
                        : sprintf(__('Since put back as it was, %s. Acknowledge it once you know who did it.', 'ownertrail'), $when)) . '</span>';
                }

                return esc_html($event->summary)
                    . ($shown !== array() ? ' <code>' . implode('</code>, <code>', array_map('esc_html', array_map('strval', $shown))) . '</code>' : '')
                    /* translators: %d: files not listed */
                    . ($more > 0 ? ' ' . esc_html(sprintf(_n('and %d more', 'and %d more', $more, 'ownertrail'), $more)) : '')
                    . $restored;

            case 'R10':
            case 'R13':
                // Each file with what was found in it, by kind. Never content.
                $reasons = isset($event->detail['reasons']) && is_array($event->detail['reasons']) ? $event->detail['reasons'] : array();
                $first = isset($event->detail['first_seen']) && is_array($event->detail['first_seen']) ? $event->detail['first_seen'] : array();
                $parts = array();
                foreach (array_slice($reasons, 0, 6, true) as $path => $codes) {
                    $labels = array();
                    foreach (is_array($codes) ? $codes : array() as $code) {
                        $labels[] = $event->ruleId === 'R13' ? self::backdateLabel((string) $code) : \OwnerTrail\Integrity\Inspector::label((string) $code);
                    }
                    $when = isset($first[$path]) && is_numeric($first[$path])
                        /* translators: %s: date and time */
                        ? ' ' . esc_html(sprintf(__('(first seen %s)', 'ownertrail'), wp_date('Y-m-d H:i', (int) $first[$path])))
                        : '';
                    $shield = isset($event->detail['shield'][$path]) && is_array($event->detail['shield'][$path]) ? $event->detail['shield'][$path] : null;
                    if ($shield !== null) {
                        $found = isset($shield['found']) && is_array($shield['found']) ? array_map('strval', $shield['found']) : array();
                        $labels = array(sprintf(
                            /* translators: %s: file name */
                            __('blocks every PHP file here except %s, a common way to protect planted code', 'ownertrail'),
                            (string) $shield['name']
                        ) . ($found !== array()
                            /* translators: %s: where the file is */
                            ? '; ' . sprintf(__('that file is here: %s', 'ownertrail'), implode(', ', $found))
                            : '; ' . __('that file is not in this folder now', 'ownertrail')));
                    }
                    $parts[] = '<code>' . esc_html((string) $path) . '</code>: ' . esc_html(implode('; ', $labels)) . $when;
                }
                $more = count($reasons) - count($parts);

                return esc_html($event->summary) . ($parts !== array() ? ' ' . implode('. ', $parts) . '.' : '')
                    /* translators: %d: files not listed */
                    . ($more > 0 ? ' ' . esc_html(sprintf(_n('and %d more', 'and %d more', $more, 'ownertrail'), $more)) : '');

            case 'R12':
                $why = isset($event->detail['reasons']) && is_array($event->detail['reasons']) ? $event->detail['reasons'] : array();

                return esc_html($event->summary) . ($why !== array() ? ' ' . esc_html(implode('; ', array_map(array(\OwnerTrail\Scan\PackageWatch::class, 'label'), array_map('strval', $why)))) . '.' : '');

            case 'R9':
            case 'R11':
                // What each file or page showed, by kind and line: never content.
                $parts = array();
                $signals = isset($event->detail['signals']) && is_array($event->detail['signals']) ? $event->detail['signals'] : array();
                foreach (array_slice($signals, 0, 6, true) as $where => $found) {
                    $labels = array();
                    foreach (is_array($found) ? $found : array() as $signal => $lines) {
                        $label = $event->ruleId === 'R9'
                            ? \OwnerTrail\Integrity\BootstrapGuard::label((string) $signal)
                            : \OwnerTrail\Integrity\SearchViewCheck::label((string) $signal);
                        $numbers = is_array($lines) ? array_map('intval', array_slice($lines, 0, 5)) : array();
                        /* translators: %s: line numbers, e.g. "2, 3" */
                        $labels[] = esc_html($label) . ($numbers !== array() ? ' ' . esc_html(sprintf(_n('(line %s)', '(lines %s)', count($numbers), 'ownertrail'), implode(', ', $numbers))) : '');
                    }
                    $parts[] = '<code>' . esc_html((string) $where) . '</code>: ' . implode('; ', $labels);
                }
                $restored = '';
                if (isset($event->detail['restored_at']) && is_numeric($event->detail['restored_at'])) {
                    /* translators: %s: how long ago, e.g. "2 hours ago" */
                    $restored = ' <span class="ownertrail-restored">' . esc_html(sprintf(__('Clean again since %s. Acknowledge it once you know who did it.', 'ownertrail'), self::relativeAge((int) $event->detail['restored_at'], time()))) . '</span>';
                }

                return esc_html($event->summary) . ($parts !== array() ? ' ' . implode('. ', $parts) . '.' : '') . $restored;
        }

        return esc_html($event->summary);
    }

    /**
     * What a finding is, at a glance: a file-content finding (R10) is named
     * by its category, so documentation notes never wear the same pill as
     * malware. Raw, not escaped.
     */
    public static function findingLabel(Event $event): string
    {
        return $event->ruleId === 'R10' ? self::categoryLabel($event->severity) : self::ruleLabel($event->ruleId);
    }

    /** Malware, Suspicious, Exposure or Note, by severity. Raw, not escaped. */
    public static function categoryLabel(string $severity): string
    {
        if ($severity === Event::SEVERITY_CRITICAL) {
            return __('Malware', 'ownertrail');
        }
        if ($severity === Event::SEVERITY_HIGH) {
            return __('Suspicious', 'ownertrail');
        }

        return $severity === Event::SEVERITY_INFO ? __('Note', 'ownertrail') : __('Exposure', 'ownertrail');
    }

    /** Why a file's times look back-dated. Raw, not escaped. */
    public static function backdateLabel(string $code): string
    {
        $labels = array(
            'mtime_before_ctime' => __('its modified time is set over 30 days before the server last changed it', 'ownertrail'),
            'before_install' => __('its modified time is before WordPress was installed here', 'ownertrail'),
        );

        return isset($labels[$code]) ? $labels[$code] : $code;
    }

    /** Neutralises spreadsheet formula injection in exported CSV. */
    public static function csvCell(?string $value): string
    {
        $value = (string) $value;
        if ($value === '') {
            return '';
        }

        $first = substr(ltrim($value, "\t\r"), 0, 1);

        if (in_array($first, array('=', '+', '-', '@'), true) || $value[0] === "\t" || $value[0] === "\r") {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Converts a stored "UTC Y-m-d H:i:s" datetime string to an ISO-8601
     * string suitable for a display or export surface. A CSV is a display
     * surface, so conversion belongs here rather than in the storage layer.
     */
    public static function isoDate(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $timestamp = strtotime($value . ' UTC');

        if ($timestamp === false) {
            return '';
        }

        return gmdate('c', $timestamp);
    }

    public static function relativeAge(?int $timestamp, int $now): string
    {
        if ($timestamp === null || $timestamp <= 0) {
            return __('never', 'ownertrail');
        }

        return sprintf(
            /* translators: %s: human readable time difference, e.g. "2 hours" */
            __('%s ago', 'ownertrail'),
            human_time_diff($timestamp, $now)
        );
    }

    private static function detailString(array $detail, string $key): string
    {
        return isset($detail[$key]) && is_scalar($detail[$key]) ? (string) $detail[$key] : '';
    }

    private static function detailList(array $detail, string $key): string
    {
        if (!isset($detail[$key]) || !is_array($detail[$key]) || $detail[$key] === array()) {
            return '';
        }

        $escaped = array();
        foreach ($detail[$key] as $value) {
            if (is_scalar($value)) {
                $escaped[] = esc_html((string) $value);
            }
        }

        return implode(', ', $escaped);
    }
}
