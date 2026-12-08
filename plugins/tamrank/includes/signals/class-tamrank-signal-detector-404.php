<?php
/**
 * Tam Rank™ — tech_404_new, the free plugin's own signal.
 *
 * The 404 log already feeds a task: "Review and fix N broken link(s)", the top
 * fifty by hit count. This signal is not that list again. It is the delta —
 * what turned up since the previous scan — and that is the context the task
 * cannot give, because a task ranked on lifetime hits will never tell you that
 * three new dead URLs appeared yesterday.
 *
 * It is also the first user of the card contract, not an exception to it: the
 * strings below are translated here, in the detector, and the renderer sees
 * plain text and a whitelisted icon key like it would from any add-on.
 *
 * Definition of "new" (spec §4): a URL whose earliest logged hit is at or after
 * the previous scan. That uses the site option tam_rank_signals_last_scan, not
 * the per-user tam_rank_last_seen_404 the admin bar keeps — a signal belongs to
 * the site, not to whoever happened to look last.
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Signal_Detector_404
{
    /** Hits that make a single new URL worth mentioning on its own. */
    const HEAVY_HITS = 3;

    /** Trigger: this many new URLs, whatever their hit counts. */
    const MIN_NEW_URLS = 3;

    /** impact_clicks per new URL, split on the heavy threshold. */
    const IMPACT_HEAVY = 5;
    const IMPACT_LIGHT = 1;

    /**
     * Run the detector.
     *
     * @param array $context Scan context; carries only `last_scan`.
     * @return array[] Zero or one candidate.
     */
    public static function run($context = array())
    {
        global $wpdb;

        $last_scan = isset($context['last_scan']) ? $context['last_scan'] : null;

        // No previous scan means no delta yet. The first run sets the baseline
        // and says nothing, which is what "sinds vorige scan" promises.
        if (empty($last_scan)) {
            return array();
        }

        $table = $wpdb->prefix . 'tam_rank_404_log';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- existence check on a custom plugin table; the name binds via prepare(); cron-context, caching not applicable.
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return array();
        }

        // A 404 the user already answered with an active redirect is not new
        // traffic into a hole; the same predicate the task and the monitor use.
        $unresolved = class_exists('TamRank_404_Resolution')
            ? ' AND ' . TamRank_404_Resolution::unresolved_sql_for_column('url')
            : '';
        // Flagged scanner noise (TamRank_404_Noise) is not a signal.
        if (class_exists('TamRank_404_Noise')) {
            $unresolved .= ' AND ' . TamRank_404_Noise::real_sql();
        }

        // The far end of the window, taken before the count rather than after:
        // the query has no upper bound, so everything it can possibly see was
        // logged at or before this moment. The registry writes its own baseline
        // a fraction later, once every detector has run, which is why the
        // detector states its end itself instead of letting a consumer guess it
        // from a row timestamp.
        $scanned_at = current_time('mysql');

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read on a custom plugin table; only the prefix-built identifier and the plugin's own resolution predicate are interpolated, the cutoff binds via prepare(); cron-context read, caching not applicable.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT url, COUNT(*) AS hits, MIN(timestamp) AS first_hit
                 FROM {$table}
                 WHERE 1 = 1{$unresolved}
                 GROUP BY url
                 HAVING MIN(timestamp) >= %s
                 ORDER BY hits DESC
                 LIMIT 200",
                $last_scan
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if (empty($rows)) {
            return array();
        }

        // A pattern rule has no SQL equivalent, so the regex step runs here —
        // and only on a site that actually has active regex rules.
        if (class_exists('TamRank_404_Resolution') && TamRank_404_Resolution::has_regex_rules()) {
            $still_broken = array_flip(TamRank_404_Resolution::drop_regex_resolved(wp_list_pluck($rows, 'url')));
            $rows = array_values(array_filter($rows, function ($row) use ($still_broken) {
                return isset($still_broken[$row->url]);
            }));
        }

        if (empty($rows)) {
            return array();
        }

        $new_urls = count($rows);
        $heavy    = 0;
        $hits     = 0;

        foreach ($rows as $row) {
            $row_hits = (int) $row->hits;
            $hits    += $row_hits;
            if ($row_hits >= self::HEAVY_HITS) {
                $heavy++;
            }
        }

        // Trigger (spec §4): three new URLs, or one that was hit three times.
        if ($new_urls < self::MIN_NEW_URLS && $heavy < 1) {
            return array();
        }

        $impact = ($heavy * self::IMPACT_HEAVY) + (($new_urls - $heavy) * self::IMPACT_LIGHT);

        return array(
            array(
                'subject'      => 'site',
                'subject_type' => 'site',
                'subject_id'   => 0,
                'subject_url'  => null,
                'impact'       => $impact,
                'confidence'   => TamRank_Signal_Registry::CONFIDENCE_TECHNICAL,
                'payload'      => array(
                    'v'        => 1,
                    'detector' => 'tech_404_new',
                    'card'     => self::card($new_urls, $heavy, $hits, $last_scan),
                    'detail'   => array(
                        'new_urls'  => $new_urls,
                        'heavy'     => $heavy,
                        'hits'      => $hits,
                        // The signal contract's window shape: two moments, so a
                        // consumer never has to fall back on first_seen, which
                        // is when the scan created the row and therefore lies
                        // after everything the signal counted.
                        'window'    => array(
                            'start' => $last_scan,
                            'end'   => $scanned_at,
                        ),
                        // Kept alongside it, deliberately. It states the same
                        // fact as window.start and costs one short string, while
                        // dropping it would blank the field for every consumer
                        // that still reads only this key — the MCP signal reader
                        // shipped before `window` existed, and it is frozen in a
                        // PRO release that this plugin can be updated ahead of.
                        'since'     => $last_scan,
                        // Exact members of this observation, not reconstructed
                        // later from a count or a moving "since" query.
                        'members'   => array_map(function ($row) {
                            return array('url' => (string) $row->url);
                        }, $rows),
                    ),
                ),
            ),
        );
    }

    /**
     * The card: plain, translated text plus a whitelisted icon key.
     *
     * The headline is an observation with a number in it, never an instruction
     * — that is the grammar that separates the radar from the queue.
     *
     * @param int         $new_urls  New URLs since the previous scan.
     * @param int         $heavy     Of those, how many were hit HEAVY_HITS times or more.
     * @param int         $hits      Total hits on the new URLs.
     * @param string|null $last_scan The previous scan moment, as stored.
     * @return array
     */
    private static function card($new_urls, $heavy, $hits, $last_scan = null)
    {
        if ($heavy > 0 && $new_urls === 1) {
            $explain = sprintf(
                tamrank__('signal_404_explain_single', 'This new URL was hit %s times or more.'),
                self::num(self::HEAVY_HITS)
            );
        } elseif ($heavy > 0) {
            $explain = sprintf(
                tamrank__('signal_404_explain_some', '%1$s of the %2$s new URLs were hit %3$s times or more.'),
                self::num($heavy),
                self::num($new_urls),
                self::num(self::HEAVY_HITS)
            );
        } else {
            $explain = sprintf(
                tamrank__('signal_404_explain_none', 'None of these %1$s new URLs was hit %2$s times or more.'),
                self::num($new_urls),
                self::num(self::HEAVY_HITS)
            );
        }

        return array(
            'icon'     => 'alert-404',
            'label'    => tamrank__('signal_404_label', 'Technical'),
            'source'   => tamrank__('signal_404_source', '404 monitor · since the previous scan'),
            'headline' => sprintf(
                $new_urls === 1
                    ? tamrank__('signal_404_headline_one', 'Visitors landed %s times on a page that does not exist')
                    : tamrank__('signal_404_headline_many', 'Visitors landed %s times on pages that do not exist'),
                self::num($hits)
            ),
            'explain'  => $explain,
            'evidence' => array(
                array(
                    'label' => tamrank__('signal_404_evidence_new', 'New 404s'),
                    'value' => self::num($new_urls),
                    'tone'  => 'negative',
                ),
                array(
                    'label' => sprintf(tamrank__('signal_404_evidence_heavy', 'With %s hits or more'), self::num(self::HEAVY_HITS)),
                    'value' => self::num($heavy),
                    'tone'  => $heavy > 0 ? 'negative' : 'neutral',
                ),
            ),
            'cta'      => array(
                'label' => tamrank__('signal_404_cta', 'Open the 404 monitor'),
                'url'   => self::monitor_url($last_scan),
            ),
        );
    }

    /**
     * The monitor link, carrying the same window the card counted in.
     *
     * Without it the user lands on a list of fifty URLs sorted on lifetime hits
     * and has to guess which four the card meant. The parameter is seconds, so
     * it survives a copied link; the monitor treats anything that is not a
     * positive integer as absent and renders exactly what it renders today.
     *
     * Both sides read the same wall clock: last_scan is written with
     * current_time('mysql') and WordPress keeps the default timezone on UTC, so
     * strtotime() here and gmdate() on the monitor round-trip the same string.
     *
     * @param string|null $last_scan The previous scan moment, as stored.
     * @return string
     */
    private static function monitor_url($last_scan)
    {
        $url = admin_url('admin.php?page=tam-rank-404');

        $since = (is_string($last_scan) && $last_scan !== '') ? strtotime($last_scan) : false;
        if (!$since || $since < 1) {
            return $url;
        }

        return add_query_arg('tr_since', (string) (int) $since, $url);
    }

    /**
     * Thousands separator per interface language (spec §7): a point in Dutch
     * and German, a thin gap in French, a comma in English.
     *
     * @param int $number Value.
     * @return string
     */
    private static function num($number)
    {
        $language  = function_exists('tamrank_get_language') ? tamrank_get_language() : 'en';
        $separator = 'en' === $language ? ',' : ('fr' === $language ? ' ' : '.');

        return number_format((int) $number, 0, ',', $separator);
    }
}
