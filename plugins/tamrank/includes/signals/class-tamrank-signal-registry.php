<?php
/**
 * Tam Rank™ — the detector registry and the daily scan.
 *
 * Detectors find candidates; this class turns a candidate into a stored,
 * scored, deduplicated signal, and closes the scan by ageing out what nobody
 * found any more. It is the only place that knows the score formula and the
 * only place that writes tam_rank_signals_last_scan.
 *
 * PRO hooks in here and nowhere else:
 *
 *     add_filter( 'tamrank_signal_detectors', function ( $detectors ) {
 *         $detectors['perf_decline'] = array(
 *             'tier'     => 'pro',
 *             'callback' => array( 'My_Detector', 'run' ),
 *         );
 *         return $detectors;
 *     } );
 *
 * The callback receives one argument, the scan context, and that context holds
 * exactly one key: `last_scan`, the site option, or null on the first run. No
 * window arithmetic, no lag constant, no CTR curve — a detector that needs
 * those computes them itself, in its own plugin, because the free plugin has
 * no consumer for them.
 *
 * A candidate looks like this:
 *
 *     array(
 *         'subject'      => 'site',   // fingerprint subject: 'site', a post id, a hash
 *         'subject_type' => 'site',   // site | post | url | group
 *         'subject_id'   => 0,
 *         'subject_url'  => null,
 *         'impact'       => 12,       // estimated clicks per 28 days at stake
 *         'confidence'   => 0.7,
 *         'expires_at'   => null,     // MySQL datetime, optional
 *         'payload'      => array( 'v' => 1, 'detector' => '…', 'card' => …, 'detail' => … ),
 *     )
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Signal_Registry
{
    /** Cron hook that runs the scan. */
    const CRON_HOOK = 'tamrank_signals_scan';

    /** Site option holding the previous scan's timestamp. */
    const LAST_SCAN_OPTION = 'tam_rank_signals_last_scan';

    /** Fixed confidence for a technical signal with no Search Console behind it. */
    const CONFIDENCE_TECHNICAL = 0.7;

    /**
     * Wire the cron and the retention pass.
     *
     * @return void
     */
    public static function init()
    {
        add_action(self::CRON_HOOK, array(__CLASS__, 'run_scan'));
        add_action('tamrank_signals_relabel', array(__CLASS__, 'relabel'));
        add_action('tamrank_daily_cleanup', array('TamRank_Signal_Store', 'prune'));
        add_action('update_option_tam_rank_general_settings', array(__CLASS__, 'maybe_rescan_for_language'), 10, 2);

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), 'daily', self::CRON_HOOK);
        }
    }

    /**
     * A card carries rendered strings, not keys — that is what keeps the free
     * plugin from having to know a single PRO translation key. The price is
     * that a stored card stays in the language it was written in, so switching
     * the interface language would leave yesterday's Dutch card under a German
     * heading until the next daily run.
     *
     * So a language change books one extra scan. The detectors write their
     * cards again in the new language and upsert onto the same fingerprints,
     * which keeps state, shown_count and first_seen exactly where they were.
     *
     * @param array $old Previous settings.
     * @param array $new Saved settings.
     * @return void
     */
    public static function maybe_rescan_for_language($old, $new)
    {
        $before = is_array($old) && isset($old['language']) ? $old['language'] : '';
        $after  = is_array($new) && isset($new['language']) ? $new['language'] : '';

        if ($before === $after || $after === '') {
            return;
        }

        if (!wp_next_scheduled('tamrank_signals_relabel')) {
            wp_schedule_single_event(time() + 5, 'tamrank_signals_relabel');
        }
    }

    /**
     * The detectors the free plugin ships itself, before the filter runs.
     *
     * One on purpose: FREE does no Search Console arithmetic, so its only
     * detector is the 404 delta.
     *
     * @return array<string,array{tier:string,callback:callable}>
     */
    private static function core_detectors()
    {
        return array(
            'tech_404_new' => array(
                'tier'     => 'free',
                'callback' => array('TamRank_Signal_Detector_404', 'run'),
            ),
        );
    }

    /**
     * Has anything joined the free plugin's own detectors through the
     * tamrank_signal_detectors filter (PRO S2, a site's own mu-plugin)?
     *
     * Only a valid, callable registration counts: it is read off the cleaned
     * list detectors() returns, so a broken filter entry cannot switch on the
     * Search Console empty states for a detector that will never run.
     *
     * @return bool
     */
    public static function has_added_detectors()
    {
        return array() !== array_diff(array_keys(self::detectors()), array_keys(self::core_detectors()));
    }

    /**
     * Every registered detector, keyed by type.
     *
     * @return array<string,array{tier:string,callback:callable}>
     */
    public static function detectors()
    {
        $detectors = self::core_detectors();

        /**
         * Register a signal detector.
         *
         * @since 1.3.10
         * @param array<string,array{tier:string,callback:callable}> $detectors Keyed by signal type.
         */
        $detectors = apply_filters('tamrank_signal_detectors', $detectors);

        if (!is_array($detectors)) {
            return array();
        }

        $clean = array();

        foreach ($detectors as $type => $detector) {
            if (!is_string($type) || $type === '' || !is_array($detector)) {
                continue;
            }
            if (empty($detector['callback']) || !is_callable($detector['callback'])) {
                continue;
            }

            $tier = isset($detector['tier']) ? (string) $detector['tier'] : 'pro';
            if (!in_array($tier, array('free', 'pro', 'preview'), true)) {
                $tier = 'pro';
            }

            $clean[substr($type, 0, 40)] = array('tier' => $tier, 'callback' => $detector['callback']);
        }

        return $clean;
    }

    /**
     * The daily scan: run every detector, upsert what it found, age out what it
     * did not.
     *
     * @return array{found:int,types:int} Small report, handy from WP-CLI/tests.
     */
    public static function run_scan($advance_baseline = true)
    {
        if (!tam_rank_signals_enabled()) {
            return array('found' => 0, 'types' => 0);
        }

        TamRank_Signal_Store::maybe_install();

        if (!TamRank_Signal_Store::table_exists()) {
            return array('found' => 0, 'types' => 0);
        }

        $last_scan = get_option(self::LAST_SCAN_OPTION, '');
        $context   = array('last_scan' => $last_scan !== '' ? $last_scan : null);

        $seen  = array();
        $types = array();
        $found = 0;

        foreach (self::detectors() as $type => $detector) {
            $candidates = call_user_func($detector['callback'], $context);
            if (!is_array($candidates)) {
                // A detector may return WP_Error (or another non-array value)
                // when it could not run. Do not pass that type to close_scan():
                // preserving its open rows is different from a successful run
                // that found zero candidates and returned array().
                continue;
            }

            $types[] = $type;

            foreach ($candidates as $candidate) {
                if (!is_array($candidate) || empty($candidate['payload'])) {
                    continue;
                }

                $subject     = isset($candidate['subject']) ? (string) $candidate['subject'] : 'site';
                $fingerprint = TamRank_Signal_Store::fingerprint($type, $subject);
                $impact      = isset($candidate['impact']) ? (int) $candidate['impact'] : 0;
                $confidence  = isset($candidate['confidence']) ? (float) $candidate['confidence'] : self::CONFIDENCE_TECHNICAL;

                $existing    = TamRank_Signal_Store::get_by_fingerprint($fingerprint);
                $shown_count = $existing ? (int) $existing['shown_count'] : 0;

                $stored = TamRank_Signal_Store::upsert(array(
                    'type'         => $type,
                    'fingerprint'  => $fingerprint,
                    'subject_type' => isset($candidate['subject_type']) ? (string) $candidate['subject_type'] : 'site',
                    'subject_id'   => isset($candidate['subject_id']) ? (int) $candidate['subject_id'] : 0,
                    'subject_url'  => isset($candidate['subject_url']) ? $candidate['subject_url'] : null,
                    'tier'         => $detector['tier'],
                    'impact'       => $impact,
                    'confidence'   => $confidence,
                    'score'        => self::score($impact, $confidence, $shown_count),
                    'payload'      => $candidate['payload'],
                    'expires_at'   => isset($candidate['expires_at']) ? $candidate['expires_at'] : null,
                ));

                if ($stored) {
                    $seen[] = $fingerprint;
                    $found++;
                }
            }
        }

        TamRank_Signal_Store::close_scan($seen, $types);

        // A relabel run re-renders existing cards and must not move the delta
        // baseline: tech_404_new counts from the last real scan, and shifting
        // that would make the next card report a smaller window than it lived
        // through, purely because someone changed the interface language.
        if ($advance_baseline) {
            update_option(self::LAST_SCAN_OPTION, current_time('mysql'), false);
        }

        return array('found' => $found, 'types' => count($types));
    }

    /**
     * Re-render the stored cards in the current interface language, without
     * touching the delta baseline.
     *
     * @return array{found:int,types:int}
     */
    public static function relabel()
    {
        return self::run_scan(false);
    }

    /**
     * score = impact_clicks × confidence × recency_penalty (spec §2.4).
     *
     * The recency penalty is the honest half: a card that has been on the
     * screen six times without anyone acting on it has said what it had to say.
     *
     * @param int   $impact      Estimated clicks per 28 days at stake.
     * @param float $confidence  0.4 / 0.7 / 0.9 / 1.0.
     * @param int   $shown_count Times the card was actually painted.
     * @return float
     */
    public static function score($impact, $confidence, $shown_count)
    {
        $penalty = 1.0;

        if ((int) $shown_count >= 6) {
            $penalty = 0.5;
        } elseif ((int) $shown_count >= 3) {
            $penalty = 0.7;
        }

        return round((int) $impact * (float) $confidence * $penalty, 2);
    }

    /**
     * Clear the cron on deactivation.
     *
     * @return void
     */
    public static function unschedule()
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }
}
