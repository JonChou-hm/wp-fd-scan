<?php
/**
 * GreenOrbStatistics_DB_Engagement — Taxonomy, Web Vitals, entry/exit & session queries.
 * Extracted from class-database.php for maintainability; composed into
 * GreenOrbStatistics_Database via `use`. Public API (GreenOrbStatistics_Database::*) unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait GreenOrbStatistics_DB_Engagement {

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics DB layer: direct, uncached queries over the plugin's custom tables are intentional (live time-series aggregates are not object-cacheable and must hit the DB). All table names come from $wpdb->prefix via self::*_table() helpers (never user input); every dynamic value is bound through $wpdb->prepare() with %s/%d. The PreparedSQL / UnescapedDBParameter flags are false positives on that safe table-name interpolation, and the placeholder-count flags are false positives on prepare() calls whose argument lists are assembled conditionally at runtime.
    // ── Taxonomy breakdown queries ──────────────────────────────────────

    /**
     * Top terms for a given taxonomy, ranked by views within a date range.
     *
     * Joins the visits table against WordPress's built-in term tables so no
     * schema changes are required — taxonomy data is already stored in WP.
     * Only singular page views (page_type = 'single') are counted; category
     * and tag archive page views are separate events tracked elsewhere.
     *
     * A post assigned to three categories contributes its view count to each
     * of those categories — accurate for "which content type drives traffic".
     *
     * @param string $taxonomy  WordPress taxonomy slug, e.g. 'category' or 'post_tag'
     * @param string $from      Y-m-d inclusive start
     * @param string $to        Y-m-d inclusive end
     * @param int    $limit     Max rows (1-200)
     * @return array  Objects with term_id, name, total_views, unique_visitors
     */
    /**
     * Weighted average time on page (seconds) for each term in a taxonomy.
     * Only singular post views with a recorded duration are included.
     * Returns array keyed by term_id (int) => avg_seconds (int).
     */
    public static function get_avg_duration_by_taxonomy( string $taxonomy, string $from, string $to ): array {
        global $wpdb;
        $visits = self::visits_table();

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`", 0 );
        if ( ! in_array( 'duration_seconds', $cols, true ) ) return array();

        $pt_filter = in_array( 'page_type', $cols, true ) ? "AND v.page_type = 'single'" : '';

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                t.term_id,
                AVG(v.duration_seconds) AS avg_duration
             FROM {$visits} v
             INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id          = v.post_id
             INNER JOIN {$wpdb->term_taxonomy}      tt ON tt.term_taxonomy_id   = tr.term_taxonomy_id
             INNER JOIN {$wpdb->terms}              t  ON t.term_id             = tt.term_id
             WHERE v.visited_at >= %s
               AND v.visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND v.visitor_hash != 'migrated'
               AND v.duration_seconds IS NOT NULL
               AND v.duration_seconds > 0
               AND tt.taxonomy = %s
               {$pt_filter}
             GROUP BY t.term_id",
            $from, $to, $taxonomy
        ) );

        $result = array();
        foreach ( $rows ?: array() as $row ) {
            $result[ (int) $row->term_id ] = (int) round( (float) $row->avg_duration );
        }
        return $result;
    }

    /**
     * Aggregate page views and unique visitors per taxonomy term using the
     * same summary-table + live-visits hybrid strategy as get_top_posts().
     *
     * Historical totals come from the pre-aggregated summary table (fast).
     * Today's live data comes from the visits table (real-time).
     * Unique visitors are counted from the visits table across the full range
     * so that cross-post deduplication is accurate.
     *
     * @param  string $taxonomy  WordPress taxonomy slug, e.g. 'category', 'post_tag'.
     * @param  string $from      Y-m-d start date.
     * @param  string $to        Y-m-d end date.
     * @param  int    $limit     Max terms to return (1–500).
     * @return array  Objects: term_id, name, total_views, unique_visitors.
     */
    public static function get_views_by_taxonomy( string $taxonomy, string $from, string $to, int $limit = 20 ): array {
        global $wpdb;
        $limit   = max( 1, min( 500, $limit ) );
        $summary = self::summary_table();
        $visits  = self::visits_table();
        $today   = current_time( 'Y-m-d' );
        $tr      = $wpdb->term_relationships;
        $tt      = $wpdb->term_taxonomy;
        $terms   = $wpdb->terms;

        // Check page_type column exists.
        static $tax_cols_cache = null;
        if ( $tax_cols_cache === null ) {
            $tax_cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        $pt_filter = in_array( 'page_type', $tax_cols_cache, true )
            ? "AND v.page_type = 'single'"
            : '';

        // ── Historical: fast aggregate from summary table ──────────────
        $hist_to   = $from && $to
            ? min( $to, gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) ) )
            : gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );

        $hist_rows = array();
        if ( ! $from || $from <= $hist_to ) {
            $hist_sql = $from
                ? $wpdb->prepare(
                    "SELECT t.term_id, t.name, SUM(s.total_views) AS total_views
                     FROM {$summary} s
                     INNER JOIN {$tr} tr ON tr.object_id            = s.post_id
                     INNER JOIN {$tt} tt ON tt.term_taxonomy_id     = tr.term_taxonomy_id
                                        AND tt.taxonomy             = %s
                     INNER JOIN {$terms} t ON t.term_id             = tt.term_id
                     WHERE s.summary_date BETWEEN %s AND %s
                     GROUP BY t.term_id, t.name",
                    $taxonomy, $from, $hist_to )
                : $wpdb->prepare(
                    "SELECT t.term_id, t.name, SUM(s.total_views) AS total_views
                     FROM {$summary} s
                     INNER JOIN {$tr} tr ON tr.object_id            = s.post_id
                     INNER JOIN {$tt} tt ON tt.term_taxonomy_id     = tr.term_taxonomy_id
                                        AND tt.taxonomy             = %s
                     INNER JOIN {$terms} t ON t.term_id             = tt.term_id
                     WHERE s.summary_date < %s
                     GROUP BY t.term_id, t.name",
                    $taxonomy, $today );
            $hist_rows = $wpdb->get_results( $hist_sql ) ?: array();
        }

        // ── Live: today from visits table ──────────────────────────────
        $in_range  = ! $from || ( $today >= $from && $today <= $to );
        $live_rows = array();
        if ( $in_range ) {
            $live_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT t.term_id, t.name, COUNT(v.id) AS total_views
                 FROM {$visits} v
                 INNER JOIN {$tr} tr ON tr.object_id            = v.post_id
                 INNER JOIN {$tt} tt ON tt.term_taxonomy_id     = tr.term_taxonomy_id
                                    AND tt.taxonomy             = %s
                 INNER JOIN {$terms} t ON t.term_id             = tt.term_id
                 WHERE DATE(v.visited_at) = %s
                   AND v.visitor_hash    != 'migrated'
                   {$pt_filter}
                 GROUP BY t.term_id, t.name",
                $taxonomy, $today
            ) ) ?: array();
        }

        // ── Unique visitors: full range from visits table ──────────────
        // Cannot use summary.unique_visitors — summing per-post values
        // across a category double-counts visitors who read multiple posts.
        $uv_date_sql = $from
            ? $wpdb->prepare( 'AND v.visited_at >= %s AND v.visited_at < DATE_ADD(%s, INTERVAL 1 DAY)', $from, $to )
            : '';
        $uv_rows = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT t.term_id, COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             INNER JOIN {$tr} tr ON tr.object_id            = v.post_id
             INNER JOIN {$tt} tt ON tt.term_taxonomy_id     = tr.term_taxonomy_id
                                AND tt.taxonomy             = %s
             INNER JOIN {$terms} t ON t.term_id             = tt.term_id
             WHERE v.visitor_hash != 'migrated'
               {$uv_date_sql}
               {$pt_filter}
             GROUP BY t.term_id",
            $taxonomy
        ) ) ?: array();
        $uv_map = array();
        foreach ( $uv_rows as $uv ) {
            $uv_map[ (int) $uv->term_id ] = (int) $uv->unique_visitors;
        }

        // ── Merge hist + live ──────────────────────────────────────────
        $views_map = array();
        $name_map  = array();
        foreach ( $hist_rows as $row ) {
            $tid               = (int) $row->term_id;
            $views_map[ $tid ] = (int) $row->total_views;
            $name_map[ $tid ]  = (string) $row->name;
        }
        foreach ( $live_rows as $row ) {
            $tid               = (int) $row->term_id;
            $views_map[ $tid ] = ( $views_map[ $tid ] ?? 0 ) + (int) $row->total_views;
            $name_map[ $tid ]  = (string) $row->name;
        }

        arsort( $views_map );

        $results = array();
        $i       = 0;
        foreach ( $views_map as $tid => $total_views ) {
            if ( $i >= $limit ) break;
            $results[] = (object) array(
                'term_id'         => $tid,
                'name'            => $name_map[ $tid ] ?? '',
                'total_views'     => $total_views,
                'unique_visitors' => $uv_map[ $tid ] ?? 0,
            );
            $i++;
        }
        return $results;
    }

    /**
     * Top posts belonging to a specific taxonomy term, ranked by views.
     *
     * Uses the summary + live hybrid. Returns lightweight objects containing
     * only post_id and total_views; callers are expected to enrich with
     * get_post(), get_avg_duration_by_post_keys(), etc.
     *
     * @param  int    $term_id   WordPress term ID.
     * @param  string $taxonomy  Taxonomy slug, e.g. 'category'.
     * @param  string $from      Y-m-d start date.
     * @param  string $to        Y-m-d end date.
     * @param  int    $limit     Max posts (1–500).
     * @return array  Objects: post_id (int), total_views (int).
     */
    public static function get_top_posts_by_term(
        int    $term_id,
        string $taxonomy,
        string $from,
        string $to,
        int    $limit = 200
    ): array {
        global $wpdb;
        $limit   = max( 1, min( 500, $limit ) );
        $summary = self::summary_table();
        $visits  = self::visits_table();
        $today   = current_time( 'Y-m-d' );
        $tr      = $wpdb->term_relationships;
        $tt      = $wpdb->term_taxonomy;

        $hist_to   = min( $to, gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) ) );

        // Historical from summary table.
        $hist_rows = array();
        if ( $from <= $hist_to ) {
            $hist_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT s.post_id, SUM(s.total_views) AS total_views
                 FROM {$summary} s
                 INNER JOIN {$tr} tr ON tr.object_id        = s.post_id
                 INNER JOIN {$tt} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                                    AND tt.taxonomy         = %s
                                    AND tt.term_id          = %d
                 WHERE s.summary_date BETWEEN %s AND %s
                 GROUP BY s.post_id",
                $taxonomy, $term_id, $from, $hist_to
            ) ) ?: array();
        }

        // Live from visits table.
        $live_rows = array();
        if ( $today >= $from && $today <= $to ) {
            $live_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT v.post_id, COUNT(v.id) AS total_views
                 FROM {$visits} v
                 INNER JOIN {$tr} tr ON tr.object_id        = v.post_id
                 INNER JOIN {$tt} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                                    AND tt.taxonomy         = %s
                                    AND tt.term_id          = %d
                 WHERE DATE(v.visited_at) = %s
                   AND v.visitor_hash    != 'migrated'
                 GROUP BY v.post_id",
                $taxonomy, $term_id, $today
            ) ) ?: array();
        }

        // Merge.
        $merged = array();
        foreach ( $hist_rows as $row ) {
            $merged[ (int) $row->post_id ] = (int) $row->total_views;
        }
        foreach ( $live_rows as $row ) {
            $pid             = (int) $row->post_id;
            $merged[ $pid ]  = ( $merged[ $pid ] ?? 0 ) + (int) $row->total_views;
        }

        arsort( $merged );
        $merged  = array_slice( $merged, 0, $limit, true );

        $results = array();
        foreach ( $merged as $pid => $views ) {
            $results[] = (object) array(
                'post_id'     => $pid,
                'total_views' => $views,
            );
        }
        return $results;
    }


    // ── Core Web Vitals queries ─────────────────────────────────────────

    /**
     * Overall 75th-percentile of each CWV metric across all pages in a date
     * range — the statistic Google CrUX uses to rate a site. Returns an object:
     *   readings, p75_lcp_ms, p75_cls_score, p75_ttfb_ms, p75_inp_ms
     *
     * Each metric is percentiled over its own non-null samples, so a page that
     * only reported TTFB still contributes to the TTFB percentile without
     * affecting LCP. Using p75 instead of the mean keeps a handful of slow
     * outlier loads from dragging the headline rating into NI / Poor.
     *
     * @param string $from  Y-m-d inclusive start
     * @param string $to    Y-m-d inclusive end
     * @return object|null
     */
    public static function get_web_vitals_summary( string $from, string $to ): ?object {
        global $wpdb;
        $table = self::web_vitals_table();

        $has_table = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) );
        if ( ! $has_table ) return null;

        $readings = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(id) FROM {$table}
             WHERE recorded_at >= %s
               AND recorded_at <  DATE_ADD(%s, INTERVAL 1 DAY)",
            $from . ' 00:00:00',
            $to
        ) );

        return (object) array(
            'readings'      => $readings,
            'p75_lcp_ms'    => $readings ? self::web_vitals_p75( 'lcp_ms',    $from, $to ) : null,
            'p75_cls_score' => $readings ? self::web_vitals_p75( 'cls_score', $from, $to ) : null,
            'p75_ttfb_ms'   => $readings ? self::web_vitals_p75( 'ttfb_ms',   $from, $to ) : null,
            'p75_inp_ms'    => $readings ? self::web_vitals_p75( 'inp_ms',    $from, $to ) : null,
        );
    }

    /**
     * Nearest-rank 75th percentile of a single Web Vitals metric column over a
     * date range. Returns null when there are no non-null samples. The column is
     * validated against a fixed allowlist before it is interpolated into SQL.
     */
    private static function web_vitals_p75( string $col, string $from, string $to ): ?float {
        global $wpdb;
        $allowed = array( 'lcp_ms', 'cls_score', 'ttfb_ms', 'inp_ms' );
        if ( ! in_array( $col, $allowed, true ) ) {
            return null;
        }
        $table = self::web_vitals_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $col is allowlisted above; dates are prepared.
        $val = $wpdb->get_var( $wpdb->prepare(
            "SELECT v FROM (
                SELECT {$col} AS v,
                       ROW_NUMBER() OVER ( ORDER BY {$col} ) AS rn,
                       COUNT(*)     OVER ()                  AS n
                FROM {$table}
                WHERE recorded_at >= %s
                  AND recorded_at <  DATE_ADD(%s, INTERVAL 1 DAY)
                  AND {$col} IS NOT NULL
            ) ranked
            WHERE rn = CEIL( 0.75 * n )
            LIMIT 1",
            $from . ' 00:00:00',
            $to
        ) );
        return $val === null ? null : (float) $val;
    }

    /**
     * Per-page averages for all CWV metrics, sorted by worst average LCP
     * (NULLs last, so pages without LCP data appear at the bottom).
     *
     * Joins $wpdb->posts for the post title.  Pages with no recorded title
     * (e.g. homepages stored as post_id 0) fall through gracefully.
     *
     * @param string $from  Y-m-d inclusive start
     * @param string $to    Y-m-d inclusive end
     * @param int    $limit Max rows (1-200)
     * @return array        Array of objects.
     */
    public static function get_web_vitals_by_page( string $from, string $to, int $limit = 50 ): array {
        global $wpdb;
        $table = self::web_vitals_table();
        $limit = max( 1, min( 200, $limit ) );

        $has_table = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) );
        if ( ! $has_table ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                w.post_id,
                p.post_title,
                COUNT(w.id)       AS readings,
                AVG(w.lcp_ms)     AS avg_lcp_ms,
                AVG(w.cls_score)  AS avg_cls_score,
                AVG(w.ttfb_ms)    AS avg_ttfb_ms,
                AVG(w.inp_ms)     AS avg_inp_ms
             FROM {$table} w
             LEFT JOIN {$wpdb->posts} p ON p.ID = w.post_id
             WHERE w.recorded_at >= %s
               AND w.recorded_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY w.post_id
             ORDER BY avg_lcp_ms DESC
             LIMIT %d",
            $from . ' 00:00:00',
            $to,
            $limit
        ) );

        return $rows ?: array();
    }


    // ── Entry / Exit / Session queries ──────────────────────────────────

    /**
     * Pages ranked by how often they were the first page of a session.
     * Derived from MIN(id) per session_id — no longer relies on is_entry column.
     */
    public static function get_top_entry_pages( string $from, string $to, int $limit = 10 ): array {
        global $wpdb;
        $visits = self::visits_table();
        $limit  = max( 1, min( 100, $limit ) );

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $cols, true ) ) return array();

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT
                v.post_id,
                v.page_type,
                p.post_title,
                COUNT(*) AS entry_count
             FROM {$visits} v
             INNER JOIN (
                 SELECT MIN(id) AS entry_id
                 FROM   {$visits}
                 WHERE  session_id != ''
                   AND  visited_at >= %s
                   AND  visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
                   AND  visitor_hash != 'migrated'
                 GROUP  BY session_id
             ) e ON v.id = e.entry_id
             LEFT JOIN {$wpdb->posts} p ON p.ID = v.post_id AND v.page_type = 'single'
             GROUP BY v.post_id, v.page_type
             ORDER BY entry_count DESC
             LIMIT %d",
            $from . ' 00:00:00',
            $to,
            $limit
        ) ) ?: array();
    }

    /**
     * Top conversion paths to GOAL completions — the ordered sequence of marketing
     * channels a visitor passed through (across sessions) before completing a goal,
     * aggregated GA-style, e.g. "Organic Search → Email". The non-commerce twin of
     * woo_get_conversion_paths(): anchored on goal conversions instead of orders, so
     * it carries no revenue. Same channel mapping, lookback semantics and privacy
     * caveat (the monthly visitor_hash bounds cookieless paths to the calendar
     * month). One path is counted per goal completion in the period.
     *
     * @param string $from          Y-m-d inclusive start.
     * @param string $to            Y-m-d inclusive end.
     * @param int    $lookback_days Days before each conversion to look back.
     * @param int    $limit         Max distinct paths (1–100).
     * @return array{paths: list<array{path:string,conversions:int,avg_touches:float}>, total_conversions:int, single_touch:int, multi_touch:int}
     */
    public static function get_goal_conversion_paths( string $from, string $to, int $lookback_days = 30, int $limit = 25 ): array {
        global $wpdb;
        $lookback_days = max( 1, min( 365, $lookback_days ) );
        $limit         = max( 1, min( 100, $limit ) );
        $convs     = self::goal_convs_table();
        $sessions  = self::sessions_table();
        $referrers = self::referrers_table();

        // Map each session to a marketing channel. Static SQL (no user input).
        $channel_case =
            "CASE
                WHEN s.utm_medium IN ('email','newsletter')           THEN 'Email'
                WHEN s.utm_medium IN ('cpc','ppc','paid','paidsearch') THEN 'Paid'
                WHEN s.referrer_id IS NULL                            THEN 'Direct'
                WHEN r.referrer_type = 'search'                       THEN 'Organic Search'
                WHEN r.referrer_type = 'social'                       THEN 'Social'
                WHEN r.referrer_type = 'ai'                           THEN 'AI'
                ELSE 'Referral'
             END";

        // A converting visitor with many sessions in the lookback window can build
        // a path longer than the default group_concat_max_len (1024 bytes), which
        // MySQL would silently truncate — corrupting the trailing channel and
        // undercounting touches. Raise it for this connection so realistic paths
        // concatenate in full. Unlike the other GROUP_CONCAT queries (which take
        // only the first element via SUBSTRING_INDEX, and so are immune to the
        // end-of-string truncation), this one needs the whole sequence.
        $wpdb->query( 'SET SESSION group_concat_max_len = 1000000' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- session var, not a data read.

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names + static channel CASE interpolated; every value is bound via prepare().
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT c.id AS conv_id,
                    GROUP_CONCAT( {$channel_case} ORDER BY s.started_at SEPARATOR '>' ) AS path
             FROM {$convs} c
             JOIN {$sessions} s
                  ON  s.visitor_hash = c.visitor_hash
                  AND s.started_at  <= c.occurred_at
                  AND s.started_at  >= DATE_SUB( c.occurred_at, INTERVAL %d DAY )
             LEFT JOIN {$referrers} r ON r.id = s.referrer_id
             WHERE c.occurred_at BETWEEN %s AND %s
               AND c.visitor_hash <> ''
             GROUP BY c.id",
            $lookback_days, $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        /** @var array<string,array{path:string,conversions:int,touches:int}> $paths */
        $paths        = array();
        $total        = 0;
        $single_touch = 0;

        foreach ( $rows ?: array() as $row ) {
            $channels = array_values( array_filter(
                explode( '>', (string) $row->path ),
                static fn( string $c ): bool => $c !== ''
            ) );
            if ( ! $channels ) {
                continue;
            }
            $collapsed = array();
            foreach ( $channels as $c ) {
                if ( end( $collapsed ) !== $c ) {
                    $collapsed[] = $c;
                }
            }
            $key = implode( ' → ', $collapsed );

            if ( ! isset( $paths[ $key ] ) ) {
                $paths[ $key ] = array( 'path' => $key, 'conversions' => 0, 'touches' => 0 );
            }
            ++$paths[ $key ]['conversions'];
            $paths[ $key ]['touches'] += count( $collapsed );

            ++$total;
            if ( count( $collapsed ) === 1 ) {
                ++$single_touch;
            }
        }

        usort( $paths, static function ( array $a, array $b ): int {
            return $b['conversions'] <=> $a['conversions'];
        } );

        $top = array();
        foreach ( array_slice( $paths, 0, $limit ) as $p ) {
            $top[] = array(
                'path'        => (string) $p['path'],
                'conversions' => (int) $p['conversions'],
                'avg_touches' => $p['conversions'] > 0 ? round( $p['touches'] / $p['conversions'], 1 ) : 0.0,
            );
        }

        return array(
            'paths'             => $top,
            'total_conversions' => $total,
            'single_touch'      => $single_touch,
            'multi_touch'       => $total - $single_touch,
        );
    }

    /**
     * Goal-conversion rate by landing page — for each entry page, the share of its
     * sessions whose visitor completed any goal. Ties landing pages to goal
     * conversions (the GA "Landing Pages" conversion view), complementing the
     * WooCommerce landing-page revenue table. A conversion is credited to the
     * entry_url of the session in which it occurred (goal_convs → its visit → that
     * visit's session). Rate = converting sessions ÷ sessions that landed there.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @param int    $limit Max rows (1–100).
     * @return array<int,object> { landing_url, sessions, conversions }
     */
    public static function get_landing_goal_conversion( string $from, string $to, int $limit = 20 ): array {
        global $wpdb;
        $limit    = max( 1, min( 100, $limit ) );
        $sessions = self::sessions_table();
        $convs    = self::goal_convs_table();
        $visits   = self::visits_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names interpolated; every value is bound via prepare().
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                s.entry_url                        AS landing_url,
                COUNT(DISTINCT s.id)               AS sessions,
                COUNT(DISTINCT conv.session_token) AS conversions
             FROM {$sessions} s
             LEFT JOIN (
                 SELECT DISTINCT v.session_id AS session_token
                 FROM {$convs} gc
                 JOIN {$visits} v ON v.id = gc.visit_id
                 WHERE gc.occurred_at BETWEEN %s AND %s
                   AND v.session_id <> ''
             ) conv ON conv.session_token = s.session_token
             WHERE s.started_at BETWEEN %s AND %s
               AND s.entry_url IS NOT NULL
               AND s.entry_url <> ''
             GROUP BY s.entry_url
             ORDER BY conversions DESC, sessions DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59',
            $from . ' 00:00:00', $to . ' 23:59:59',
            $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Stitch an anonymous (pre-consent) visitor identity into a consented UUID.
     *
     * Sessions are keyed on visitor_hash, so when a visitor accepts cookies
     * mid-visit their key changes from the monthly anonymous hash to their UUID —
     * which would start a fresh session and count them as a second unique visitor.
     * This re-keys their most-recent OPEN anonymous session, plus the visits /
     * WooCommerce events / goal conversions belonging to it, from $from_hash to
     * $to_hash, so they continue as one visitor with one unbroken session. Bounded
     * to a single open session inside the cooldown window to limit the (rare)
     * same-IP+UA collision where two people share the anonymous hash.
     *
     * @param string $from_hash Anonymous monthly hash being upgraded.
     * @param string $to_hash   Consented UUID to merge into.
     * @return bool True when a session was migrated.
     */
    public static function merge_visitor_identity( string $from_hash, string $to_hash ): bool {
        global $wpdb;
        if ( $from_hash === '' || $to_hash === '' || $from_hash === $to_hash ) {
            return false;
        }
        $sessions = self::sessions_table();
        $visits   = self::visits_table();

        $session = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, session_token
             FROM {$sessions}
             WHERE visitor_hash = %s
               AND is_closed    = 0
               AND last_seen_at >= DATE_SUB(%s, INTERVAL %d SECOND)
             ORDER BY last_seen_at DESC
             LIMIT 1",
            $from_hash, current_time( 'mysql' ), GREENORB_STATISTICS_COOLDOWN
        ) );
        if ( ! $session ) {
            return false;
        }
        $token = (string) $session->session_token;

        // Session row.
        $wpdb->update( $sessions, array( 'visitor_hash' => $to_hash ), array( 'id' => (int) $session->id ), array( '%s' ), array( '%d' ) );

        // Visits belonging to that session.
        $wpdb->update( $visits, array( 'visitor_hash' => $to_hash ), array( 'session_id' => $token, 'visitor_hash' => $from_hash ), array( '%s' ), array( '%s', '%s' ) );

        if ( $token !== '' ) {
            // WooCommerce funnel events recorded for that session.
            $wpdb->update( self::woo_events_table(), array( 'visitor_hash' => $to_hash ), array( 'session_token' => $token, 'visitor_hash' => $from_hash ), array( '%s' ), array( '%s', '%s' ) );

            // Goal conversions tied to the just-migrated visits.
            $convs = self::goal_convs_table();
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names interpolated; values bound via prepare().
            $wpdb->query( $wpdb->prepare(
                "UPDATE {$convs} SET visitor_hash = %s
                 WHERE visitor_hash = %s
                   AND visit_id IN ( SELECT id FROM {$visits} WHERE session_id = %s )",
                $to_hash, $from_hash, $token
            ) );
        }

        return true;
    }

    /**
     * Total number of sessions that can be attributed to an entry page in range.
     *
     * This is the correct denominator for the entry "% of Entries" column: it
     * counts exactly the sessions whose first page is tallied by
     * get_top_entry_pages() (same session_id != '' / non-migrated filter), so
     * the per-page percentages sum to ~100%. It is intentionally SMALLER than
     * get_session_metrics()->total_sessions, which also counts sessions with an
     * empty session_id that cannot be attributed to any entry page.
     */
    public static function get_total_entry_sessions( string $from, string $to ): int {
        global $wpdb;
        $visits = self::visits_table();

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $cols, true ) ) return 0;

        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id)
             FROM   {$visits}
             WHERE  session_id != ''
               AND  visited_at >= %s
               AND  visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND  visitor_hash != 'migrated'",
            $from . ' 00:00:00',
            $to
        ) );
    }

    /**
     * Pages ranked by how often they were the last page of a session.
     * Also returns total_views and exit_rate_pct per page for exit-rate analysis.
     * Derived from MAX(id) per session_id — no longer relies on is_exit column.
     */
    public static function get_top_exit_pages( string $from, string $to, int $limit = 10 ): array {
        global $wpdb;
        $visits = self::visits_table();
        $limit  = max( 1, min( 100, $limit ) );

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $cols, true ) ) return array();

        // Subquery finds the last visit (MAX id) for every session in range.
        // Outer query tallies exits per page and joins against all views in range
        // to compute exit_rate_pct.
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT
                v.post_id,
                v.page_type,
                p.post_title,
                COUNT(*)                               AS exit_count,
                tot.total_views,
                ROUND(COUNT(*) / tot.total_views * 100, 1) AS exit_rate_pct
             FROM {$visits} v
             INNER JOIN (
                 SELECT MAX(id) AS exit_id
                 FROM   {$visits}
                 WHERE  session_id != ''
                   AND  visited_at >= %s
                   AND  visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
                   AND  visitor_hash != 'migrated'
                 GROUP  BY session_id
             ) x ON v.id = x.exit_id
             LEFT JOIN {$wpdb->posts} p ON p.ID = v.post_id AND v.page_type = 'single'
             INNER JOIN (
                 SELECT post_id, page_type, COUNT(*) AS total_views
                 FROM   {$visits}
                 WHERE  visited_at >= %s
                   AND  visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
                   AND  visitor_hash != 'migrated'
                 GROUP  BY post_id, page_type
             ) tot ON tot.post_id = v.post_id AND tot.page_type = v.page_type
             GROUP BY v.post_id, v.page_type
             ORDER BY exit_count DESC, exit_rate_pct DESC
             LIMIT %d",
            $from . ' 00:00:00', $to,
            $from . ' 00:00:00', $to,
            $limit
        ) ) ?: array();
    }

    /**
     * Session engagement metrics for a date range.
     *
     * Returns total_sessions, bounce_sessions, bounce_rate (%), and
     * avg_views_per_session. Bounce/engagement uses sessions_engagement_sql()
     * (pages OR time OR scroll) so the bounce rate matches the Sessions page
     * filter everywhere this card is shown. Falls back to a visit-level
     * grouping when the sessions table is not yet ready.
     *
     * @return object{total_sessions: int, bounce_sessions: int, bounce_rate: int, avg_views_per_session: float, avg_duration_seconds: int}
     */
    public static function get_session_metrics( string $from, string $to, string $device = '', string $bounce = '' ): object {
        global $wpdb;
        $sessions_tbl = self::sessions_table();

        $defaults = (object) array(
            'total_sessions'        => 0,
            'bounce_sessions'       => 0,
            'bounce_rate'           => 0,
            'avg_views_per_session' => 0.0,
            'avg_duration_seconds'  => 0,
        );

        // Primary path: sessions table, with the engagement joins so a "bounce"
        // means "not engaged" (the inverse of the Sessions page Engaged filter).
        $has_sessions = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl ) );
        if ( $has_sessions ) {
            list( $eng_join, $eng_expr, $eng_secs, $eng_args ) = self::sessions_engagement_sql( $from, $to );
            // Count every session in the range so totals match the sessions list.
            // Average duration uses ENGAGED time — SUM(visits.duration_seconds) per
            // session ({$eng_secs}) — not wall-clock (last_seen_at − started_at).
            // The JS beacon caps per-page dwell, so engaged time is immune to the
            // "stuck tab" outliers (e.g. a single-page visit whose last_seen lands
            // days later) that previously inflated the mean to tens of minutes.
            // Computed only over sessions with real dwell (> 0); AVG() skips NULLs.
            // This matches the Journeys page's per-visit-dwell methodology.
            //
            // Filters (so the Sessions page cards can mirror its filter pills):
            //   $device  — restricts EVERYTHING to that device (WHERE clause).
            //   $bounce  — '0' engaged-only / '1' bounced-only. Applied via a
            //     conditional <match> so count/views/duration reflect the filtered
            //     cohort, while bounce_rate stays measured against the whole
            //     (device-filtered) period — "100% of bounced sessions bounced"
            //     would be useless on the card.
            $where_extra = '';
            $where_args  = array( $from . ' 00:00:00', $to );
            if ( '' !== $device ) {
                $where_extra   = ' AND s.device_type = %s';
                $where_args[]  = $device;
            }
            if ( '0' === $bounce ) {
                $match = $eng_expr;
            } elseif ( '1' === $bounce ) {
                $match = "NOT {$eng_expr}";
            } else {
                $match = '1=1';
            }
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- engagement SQL from allowlisted values; dates are prepared
            $row = $wpdb->get_row( $wpdb->prepare(
                "SELECT
                    SUM( {$match} )           AS total_sessions,
                    SUM( NOT {$eng_expr} )    AS bounce_sessions,
                    COUNT(*)                  AS all_sessions,
                    SUM(CASE WHEN {$match}
                             THEN s.page_count END) AS total_views,
                    AVG(CASE WHEN {$match} AND {$eng_secs} > 0
                             THEN {$eng_secs}
                             END)             AS avg_duration_seconds
                 FROM {$sessions_tbl} s{$eng_join}
                 WHERE s.started_at >= %s
                   AND s.started_at <  DATE_ADD(%s, INTERVAL 1 DAY){$where_extra}",
                ...array_merge( $eng_args, $where_args )
            ) );
        } else {
            // Fallback: derive bounces from visits (page_count = 1 per session).
            $visits = self::visits_table();
            $cols   = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
            if ( ! in_array( 'session_id', $cols, true ) ) {
                return $defaults;
            }
            $row = $wpdb->get_row( $wpdb->prepare(
                "SELECT
                    COUNT(*)                                   AS total_sessions,
                    SUM(page_count = 1)                        AS bounce_sessions,
                    SUM(page_count)                            AS total_views
                 FROM (
                     SELECT session_id, COUNT(*) AS page_count
                     FROM   {$visits}
                     WHERE  session_id != ''
                       AND  visited_at >= %s
                       AND  visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
                       AND  visitor_hash != 'migrated'
                     GROUP  BY session_id
                 ) sessions",
                $from . ' 00:00:00',
                $to
            ) );
        }

        if ( ! $row || (int) $row->total_sessions === 0 ) {
            return $defaults;
        }

        $total   = (int) $row->total_sessions;
        $bounces = (int) $row->bounce_sessions;
        $views   = (int) $row->total_views;
        // Bounce rate over the whole (device-filtered) period — see note above.
        $all     = isset( $row->all_sessions ) ? max( 1, (int) $row->all_sessions ) : max( 1, $total );

        return (object) array(
            'total_sessions'        => $total,
            'bounce_sessions'       => $bounces,
            'bounce_rate'           => (int) round( $bounces / $all * 100 ),
            'avg_views_per_session' => round( $total > 0 ? $views / $total : 0, 2 ),
            'avg_duration_seconds'  => (int) round( (float) ( $row->avg_duration_seconds ?? 0 ) ),
        );
    }

    /**
     * Convenience wrapper — returns only the bounce rate (0-100 integer) for a period.
     * Delegates to get_session_metrics() which selects the optimal data source.
     *
     * @param  string $from  Start date (Y-m-d).
     * @param  string $to    End date (Y-m-d).
     * @return int           Bounce rate as a whole-number percentage (0-100).
     */
    public static function get_bounce_rate( string $from, string $to ): int {
        return (int) self::get_session_metrics( $from, $to )->bounce_rate;
    }

    /**
     * Session stats for a date range — combines session metrics with a
     * comparison period delta so stat cards can show the change indicator.
     *
     * Returns:
     *   total_sessions        int
     *   bounce_rate           int    (0-100)
     *   avg_pages_per_session float
     *   comp_sessions         int    (comparison period total)
     *   comp_bounce_rate      int    (comparison period)
     *   comp_avg_pages        float  (comparison period)
     *
     * @param  string $from       Period start (Y-m-d).
     * @param  string $to         Period end   (Y-m-d).
     * @param  string $comp_from  Comparison period start (Y-m-d).
     * @param  string $comp_to    Comparison period end   (Y-m-d).
     * @return object
     */
    public static function get_session_stats(
        string $from,
        string $to,
        string $comp_from = '',
        string $comp_to   = ''
    ): object {
        $cur  = self::get_session_metrics( $from, $to );
        $comp = ( $comp_from !== '' && $comp_to !== '' )
            ? self::get_session_metrics( $comp_from, $comp_to )
            : null;

        return (object) array(
            'total_sessions'        => (int) $cur->total_sessions,
            'bounce_rate'           => (int) $cur->bounce_rate,
            'avg_pages_per_session' => (float) $cur->avg_views_per_session,
            'comp_sessions'         => $comp ? (int) $comp->total_sessions        : null,
            'comp_bounce_rate'      => $comp ? (int) $comp->bounce_rate           : null,
            'comp_avg_pages'        => $comp ? (float) $comp->avg_views_per_session : null,
        );
    }

    /**
     * Count of currently active sessions (not yet closed, last seen within the
     * GREENORB_STATISTICS_COOLDOWN window).  Used by the Live Visitors panel.
     *
     * @return int
     */
    public static function get_active_session_count(): int {
        global $wpdb;
        $sessions_tbl = self::sessions_table();
        $has = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl ) );
        if ( ! $has ) return 0;
        // Use current_time('mysql') — same clock as session writes — to avoid
        // timezone mismatches with MySQL's NOW() on servers where WP and MySQL
        // are in different timezone configurations.
        $now      = current_time( 'mysql' );
        $cooldown = defined( 'GREENORB_STATISTICS_COOLDOWN' ) ? (int) GREENORB_STATISTICS_COOLDOWN : 1800;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$sessions_tbl}
             WHERE is_closed  = 0
               AND last_seen_at >= DATE_SUB(%s, INTERVAL %d SECOND)",
            $now, $cooldown
        ) );
    }

    /**
     * Session duration bands for a date range.
     *
     * Returns counts and percentages for four bands:
     *   instant   < 30 seconds   (likely bots or immediate exits)
     *   brief     30 s – 1:59
     *   engaged   2:00 – 4:59
     *   deep      ≥ 5 minutes
     *
     * Also returns avg_duration_seconds across all closed sessions.
     *
     * @param  string $from  Start date (Y-m-d).
     * @param  string $to    End date   (Y-m-d).
     * @return object        Keys: instant, brief, engaged, deep (counts), total, avg_duration_seconds.
     */
    public static function get_session_duration_bands( string $from, string $to ): object {
        global $wpdb;
        $sessions_tbl = self::sessions_table();
        $defaults = (object) array(
            'instant'              => 0,
            'brief'                => 0,
            'engaged'              => 0,
            'deep'                 => 0,
            'total'                => 0,
            'avg_duration_seconds' => 0,
        );
        $has = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl ) );
        if ( ! $has ) return $defaults;

        // Use ENGAGED time (sum of per-visit dwell) — the same outlier-immune
        // method as get_session_metrics() — rather than wall-clock
        // (last_seen − started), which a single stuck tab can inflate to hours.
        // Sessions with no measured dwell (engaged_seconds = 0) are excluded, so
        // the distribution and average match the headline Avg Session card.
        list( $eng_join, , $eng_secs, $eng_args ) = self::sessions_engagement_sql( $from, $to );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- engagement SQL from allowlisted values; dates are prepared
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                SUM(dur_s > 0 AND dur_s < 30)            AS instant,
                SUM(dur_s BETWEEN 30  AND 119)           AS brief,
                SUM(dur_s BETWEEN 120 AND 299)           AS engaged,
                SUM(dur_s >= 300)                        AS deep,
                SUM(dur_s > 0)                           AS total,
                AVG(CASE WHEN dur_s > 0 THEN dur_s END)  AS avg_duration_seconds
             FROM (
                 SELECT {$eng_secs} AS dur_s
                 FROM   {$sessions_tbl} s{$eng_join}
                 WHERE  s.started_at >= %s
                   AND  s.started_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             ) bands",
            ...array_merge( $eng_args, array( $from . ' 00:00:00', $to ) )
        ) );

        if ( ! $row || (int) $row->total === 0 ) return $defaults;

        return (object) array(
            'instant'              => (int) $row->instant,
            'brief'                => (int) $row->brief,
            'engaged'              => (int) $row->engaged,
            'deep'                 => (int) $row->deep,
            'total'                => (int) $row->total,
            'avg_duration_seconds' => (int) round( (float) $row->avg_duration_seconds ),
        );
    }

    /**
     * Session depth distribution — how many pages per session.
     *
     * Returns counts (and percentages 0-100) for four bands:
     *   depth_1     bounce sessions (1 page)
     *   depth_2_3   light exploration
     *   depth_4_6   moderate engagement
     *   depth_7plus deep engagement
     *
     * @param  string $from  Start date (Y-m-d).
     * @param  string $to    End date   (Y-m-d).
     * @return object        Keys: depth_1, depth_2_3, depth_4_6, depth_7plus, total, pct_* variants.
     */
    public static function get_session_depth_distribution( string $from, string $to ): object {
        global $wpdb;
        $sessions_tbl = self::sessions_table();
        $defaults = (object) array(
            'depth_1'      => 0, 'pct_1'      => 0,
            'depth_2_3'    => 0, 'pct_2_3'    => 0,
            'depth_4_6'    => 0, 'pct_4_6'    => 0,
            'depth_7plus'  => 0, 'pct_7plus'  => 0,
            'total'        => 0,
        );
        $has = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl ) );
        if ( ! $has ) return $defaults;

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                SUM(page_count = 1)                  AS depth_1,
                SUM(page_count BETWEEN 2 AND 3)      AS depth_2_3,
                SUM(page_count BETWEEN 4 AND 6)      AS depth_4_6,
                SUM(page_count >= 7)                 AS depth_7plus,
                COUNT(*)                             AS total
             FROM {$sessions_tbl}
             WHERE started_at   >= %s
               AND started_at   <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND last_seen_at >  started_at",
            $from . ' 00:00:00',
            $to
        ) );

        if ( ! $row || (int) $row->total === 0 ) return $defaults;

        $total = (int) $row->total;
        $pct   = function( int $n ) use ( $total ): int {
            return (int) round( $n / $total * 100 );
        };

        return (object) array(
            'depth_1'     => (int) $row->depth_1,     'pct_1'     => $pct( (int) $row->depth_1 ),
            'depth_2_3'   => (int) $row->depth_2_3,   'pct_2_3'   => $pct( (int) $row->depth_2_3 ),
            'depth_4_6'   => (int) $row->depth_4_6,   'pct_4_6'   => $pct( (int) $row->depth_4_6 ),
            'depth_7plus' => (int) $row->depth_7plus, 'pct_7plus' => $pct( (int) $row->depth_7plus ),
            'total'       => $total,
        );
    }

    /**
     * Bounce rate per entry page — which landing pages lose visitors immediately.
     *
     * Joins sessions to the first visit in each session (MIN(id) per session_id)
     * so we know which post_id the session started on.  Requires session_id on
     * the visits table and the sessions table to exist.
     *
     * @param  string $from   Start date (Y-m-d).
     * @param  string $to     End date   (Y-m-d).
     * @param  int    $limit  Max rows to return (default 20).
     * @return array          Each row: post_id, page_type, post_title, total_sessions, bounce_sessions, bounce_rate_pct.
     */
    public static function get_entry_page_bounce_rates( string $from, string $to, int $limit = 20 ): array {
        global $wpdb;
        $visits       = self::visits_table();
        $sessions_tbl = self::sessions_table();
        $limit        = max( 1, min( 100, $limit ) );

        $visit_cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $visit_cols, true ) ) return array();
        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl ) ) ) return array();

        // Bounce here means "not engaged" (pages OR time OR scroll), matching
        // the headline Bounce Rate card and the Sessions page filter.
        list( $eng_join, $eng_expr, , $eng_args ) = self::sessions_engagement_sql( $from, $to );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- engagement SQL from allowlisted values; dates are prepared
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT
                v.post_id,
                v.page_type,
                p.post_title,
                COUNT(*)                                       AS total_sessions,
                SUM( NOT {$eng_expr} )                         AS bounce_sessions,
                ROUND(SUM( NOT {$eng_expr} ) / COUNT(*) * 100) AS bounce_rate_pct
             FROM {$visits} v
             INNER JOIN (
                 SELECT session_id, MIN(id) AS entry_id
                 FROM   {$visits}
                 WHERE  session_id != ''
                   AND  visited_at >= %s
                   AND  visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
                   AND  visitor_hash != 'migrated'
                 GROUP  BY session_id
             ) e ON v.id = e.entry_id
             INNER JOIN {$sessions_tbl} s ON s.session_token = v.session_id
                                         AND s.last_seen_at > s.started_at
             {$eng_join}
             LEFT  JOIN {$wpdb->posts} p  ON p.ID = v.post_id AND v.page_type = 'single'
             GROUP BY v.post_id, v.page_type
             ORDER BY total_sessions DESC
             LIMIT %d",
            ...array_merge(
                array( $from . ' 00:00:00', $to ),
                $eng_args,
                array( $limit )
            )
        ) ) ?: array();
    }

    /**
     * Visitor loyalty segments for a date range.
     *
     * For every distinct visitor who had at least one closed session that
     * started in [$from, $to], counts their *total lifetime* closed sessions
     * and bins them:
     *   new       — exactly 1 session ever
     *   returning — 2–4 sessions
     *   loyal     — 5+ sessions
     *
     * @param  string $from  Start date (Y-m-d).
     * @param  string $to    End date   (Y-m-d).
     * @return object        Keys: new_visitors, returning_visitors, loyal_visitors, total_visitors.
     */
    public static function get_visitor_loyalty_segments( string $from, string $to ): object {
        global $wpdb;
        $sessions_tbl = self::sessions_table();
        $defaults = (object) array(
            'new_visitors'       => 0,
            'returning_visitors' => 0,
            'loyal_visitors'     => 0,
            'total_visitors'     => 0,
        );
        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl ) ) ) return $defaults;

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                SUM(CASE WHEN lifetime_sessions = 1            THEN 1 ELSE 0 END) AS new_visitors,
                SUM(CASE WHEN lifetime_sessions BETWEEN 2 AND 4 THEN 1 ELSE 0 END) AS returning_visitors,
                SUM(CASE WHEN lifetime_sessions >= 5           THEN 1 ELSE 0 END) AS loyal_visitors,
                COUNT(*) AS total_visitors
             FROM (
                 SELECT sp.visitor_hash, COUNT(sa.id) AS lifetime_sessions
                 FROM (
                     SELECT DISTINCT visitor_hash
                     FROM   {$sessions_tbl}
                     WHERE  started_at   >= %s
                       AND  started_at   <  DATE_ADD(%s, INTERVAL 1 DAY)
                       AND  last_seen_at >  started_at
                 ) sp
                 INNER JOIN {$sessions_tbl} sa
                        ON  sa.visitor_hash = sp.visitor_hash
                       AND  sa.last_seen_at >  sa.started_at
                 GROUP BY sp.visitor_hash
             ) visitor_counts",
            $from . ' 00:00:00',
            $to
        ) );

        if ( ! $row || (int) $row->total_visitors === 0 ) return $defaults;

        return (object) array(
            'new_visitors'       => (int) $row->new_visitors,
            'returning_visitors' => (int) $row->returning_visitors,
            'loyal_visitors'     => (int) $row->loyal_visitors,
            'total_visitors'     => (int) $row->total_visitors,
        );
    }

    /**
     * Session conversion stats — what percentage of sessions included at least
     * one media event (play or download).
     *
     * Requires the events table to exist with a session_id column.
     *
     * @param  string $from  Start date (Y-m-d).
     * @param  string $to    End date   (Y-m-d).
     * @return object        Keys: total_sessions, sessions_with_play, sessions_with_download,
     *                             play_conv_pct, download_conv_pct, any_conv_pct.
     */
    public static function get_session_conversion_stats( string $from, string $to ): object {
        global $wpdb;
        $sessions_tbl = self::sessions_table();
        $events_tbl   = self::events_table();
        $defaults = (object) array(
            'total_sessions'        => 0,
            'sessions_with_play'    => 0,
            'sessions_with_download'=> 0,
            'play_conv_pct'         => 0,
            'download_conv_pct'     => 0,
            'any_conv_pct'          => 0,
        );
        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl ) ) ) return $defaults;
        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events_tbl ) ) ) return $defaults;

        // Check session_id column exists on events table.
        $ev_cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$events_tbl}`" );
        if ( ! in_array( 'session_id', $ev_cols, true ) ) return $defaults;

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COUNT(DISTINCT s.id)                                                          AS total_sessions,
                COUNT(DISTINCT CASE WHEN e.event_type = 'play'     THEN s.id END)             AS sessions_with_play,
                COUNT(DISTINCT CASE WHEN e.event_type = 'download' THEN s.id END)             AS sessions_with_download,
                COUNT(DISTINCT CASE WHEN e.event_type IN ('play','download') THEN s.id END)   AS sessions_with_any
             FROM {$sessions_tbl} s
             LEFT JOIN {$events_tbl} e
                    ON e.session_id    = s.id
                   AND e.event_type   IN ('play', 'download')
             WHERE s.started_at   >= %s
               AND s.started_at   <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND s.last_seen_at >  s.started_at",
            $from . ' 00:00:00',
            $to
        ) );

        if ( ! $row || (int) $row->total_sessions === 0 ) return $defaults;

        $total = (int) $row->total_sessions;
        $pct   = function( int $n ) use ( $total ): int {
            return (int) round( $n / $total * 100 );
        };

        return (object) array(
            'total_sessions'         => $total,
            'sessions_with_play'     => (int) $row->sessions_with_play,
            'sessions_with_download' => (int) $row->sessions_with_download,
            'play_conv_pct'          => $pct( (int) $row->sessions_with_play ),
            'download_conv_pct'      => $pct( (int) $row->sessions_with_download ),
            'any_conv_pct'           => $pct( (int) $row->sessions_with_any ),
        );
    }

    /**
     * Summary metrics for the Journeys page.
     * Returns total sessions, multi-page session count + %, avg pages, and avg duration
     * (avg pages and avg duration are calculated over multi-page sessions only).
     */
    public static function get_journey_summary( string $from, string $to ): object {
        global $wpdb;
        $visits = self::visits_table();

        $defaults = (object) array(
            'total_sessions'       => 0,
            'multi_page_sessions'  => 0,
            'multi_page_pct'       => 0,
            'avg_pages'            => 0.0,
            'avg_duration_seconds' => 0,
        );

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $cols, true ) ) {
            return $defaults;
        }

        $row = $wpdb->get_row( $wpdb->prepare(
            // page_count counts DISTINCT pages, not raw views: reloading one page
            // is not a journey, and this keeps "multi-page" consistent with the
            // Sessions screen (whose bounce test is distinct-page based) and with
            // get_top_paths(), which collapses consecutive repeats.
            "SELECT
                COUNT(*)                                                   AS total_sessions,
                SUM(page_count >= 2)                                       AS multi_page_sessions,
                AVG(CASE WHEN page_count >= 2 THEN page_count      END)   AS avg_pages,
                AVG(CASE WHEN page_count >= 2 THEN total_duration  END)   AS avg_duration_seconds
             FROM (
                 SELECT
                     session_id,
                     COUNT(DISTINCT CONCAT(post_id, ':', page_type)) AS page_count,
                     SUM(duration_seconds) AS total_duration
                 FROM {$visits}
                 WHERE session_id != ''
                   AND visited_at >= %s
                   AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
                   AND visitor_hash != 'migrated'
                 GROUP BY session_id
             ) sub",
            $from . ' 00:00:00',
            $to
        ) );

        if ( ! $row || (int) $row->total_sessions === 0 ) {
            return $defaults;
        }

        $total = (int) $row->total_sessions;
        $multi = (int) $row->multi_page_sessions;

        return (object) array(
            'total_sessions'       => $total,
            'multi_page_sessions'  => $multi,
            'multi_page_pct'       => (int) round( $multi / $total * 100 ),
            'avg_pages'            => round( (float) $row->avg_pages, 1 ),
            'avg_duration_seconds' => (int) round( (float) $row->avg_duration_seconds ),
        );
    }

    /**
     * Total number of distinct sessions in a date range (for pagination).
     */
    public static function count_sessions( string $from, string $to ): int {
        global $wpdb;
        $visits = self::visits_table();

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $cols, true ) ) return 0;

        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id)
             FROM {$visits}
             WHERE session_id != ''
               AND visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND visitor_hash != 'migrated'",
            $from . ' 00:00:00',
            $to
        ) );
    }

    /**
     * Recent sessions ordered by start time, each row representing one session.
     */
    public static function get_recent_sessions(
        string $from,
        string $to,
        int    $limit   = 50,
        int    $offset  = 0,
        string $orderby = 'started_at',
        string $order   = 'DESC'
    ): array {
        global $wpdb;
        $visits = self::visits_table();
        $limit  = max( 1, min( 200, $limit ) );

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $cols, true ) ) return array();

        // Allowlist — these aggregate aliases may be used in ORDER BY
        $allowed_orderby = array( 'started_at', 'total_duration_seconds', 'page_count', 'device_type', 'country_code' );
        if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
            $orderby = 'started_at';
        }
        $order = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT
                session_id,
                visitor_hash,
                MIN(visited_at)                           AS started_at,
                MAX(visited_at)                           AS last_page_at,
                MAX(COALESCE(last_active_at, visited_at)) AS last_active_at,
                SUM(duration_seconds)                     AS total_duration_seconds,
                COUNT(*)                                  AS page_count,
                MAX(device_type)                          AS device_type,
                MAX(country_code)                         AS country_code
             FROM {$visits}
             WHERE session_id != ''
               AND visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND visitor_hash != 'migrated'
             GROUP BY session_id
             ORDER BY {$orderby} {$order}
             LIMIT %d OFFSET %d",
            $from . ' 00:00:00',
            $to,
            $limit,
            $offset
        ) ) ?: array();
    }

    /**
     * Minimum real (visible) seconds for a single-page session to count as
     * engaged. Filterable so it can be tuned without editing code.
     */
    private static function engaged_min_seconds(): int {
        return max( 0, (int) apply_filters( 'greenorb_statistics_engaged_min_seconds', 15 ) );
    }

    /**
     * Minimum scroll-depth percentage for a single-page session to count as
     * engaged. Filterable.
     */
    private static function engaged_min_scroll(): int {
        return max( 0, (int) apply_filters( 'greenorb_statistics_engaged_min_scroll', 50 ) );
    }

    /**
     * SQL fragments that classify a session as "engaged".
     *
     * A session is engaged when the visitor did ANY of:
     *   • viewed 2 or more pages, OR
     *   • spent at least engaged_min_seconds() of real (visible) time, OR
     *   • scrolled at least engaged_min_scroll()% down a page AND registered
     *     some engaged time (> 0s). The time requirement stops short pages —
     *     which auto-report 100% scroll on load — from counting an instant
     *     bounce (no recorded dwell time) as engaged.
     *
     * Engaged time is summed from per-visit duration_seconds (heartbeat-based
     * visible time) and scroll depth from 'scroll' events — neither of which
     * the sessions table stores, so both are joined here. The aggregate
     * subqueries are bound to [$from,$to] to match the outer query's window.
     *
     * The caller's sessions table must be aliased `s` (uses s.session_token and
     * s.page_count). Placeholders in the returned join run BEFORE the caller's
     * own WHERE placeholders, so prepend $args when assembling the final query.
     *
     * @return array{0:string,1:string,2:string,3:list<string>,4:string}
     *         [ join_sql, engaged_expr, engaged_seconds_expr, args, play_expr ]
     *         play_expr (5th) is the media-play flag, safe when the events table
     *         is absent; callers that don't need it destructure the first four.
     */
    private static function sessions_engagement_sql( string $from, string $to ): array {
        global $wpdb;
        $visits = self::visits_table();
        $events = self::events_table();
        $start  = $from . ' 00:00:00';
        $min_s  = self::engaged_min_seconds();
        $min_sc = self::engaged_min_scroll();

        // Engaged time: sum of per-visit visible seconds for the session.
        // human_input rides along in the same aggregate (no extra join) so the
        // Sessions list can show the input-signal chip; callers that don't need
        // it simply never select eng.human_input.
        $join = " LEFT JOIN (
                SELECT session_id,
                       SUM(duration_seconds) AS engaged_seconds,
                       MAX(human_input)      AS human_input
                FROM {$visits}
                WHERE session_id != ''
                  AND visited_at >= %s AND visited_at < DATE_ADD(%s, INTERVAL 1 DAY)
                GROUP BY session_id
            ) eng ON eng.session_id = s.session_token";
        $args    = array( $start, $to );
        // "Pages" leg = ≥2 DISTINCT pages (is_bounce is distinct-page-based as
        // of DB v22). page_count >= 2 would count a refresh as engagement now
        // that every page load is recorded. Historical rows are equivalent:
        // the old recorder cleared is_bounce exactly when page_count reached 2.
        $clauses = array( 's.is_bounce = 0', "COALESCE(eng.engaged_seconds,0) >= {$min_s}" );

        // Scroll depth — only joinable when the events table is present.
        // Cached per request: this helper is called repeatedly (e.g. 6× on the
        // overview) and the table's existence won't change mid-request.
        static $has_events = null;
        if ( $has_events === null ) {
            $has_events = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        }
        if ( $has_events ) {
            // Widened to 'play' as well so the Sessions list can distinguish a
            // media-only session (listener who never scrolled) from one with no
            // signal at all. max_scroll still reflects ONLY scroll events via the
            // CASE, so engagement scoring is unchanged: a play-only session lands
            // here with max_scroll NULL, which COALESCEs to 0 exactly as before.
            $join     .= " LEFT JOIN (
                SELECT v.session_id,
                       MAX( CASE WHEN e.event_type = 'scroll' THEN e.event_value END ) AS max_scroll,
                       MAX( CASE WHEN e.event_type = 'play'   THEN 1 ELSE 0 END )      AS has_play
                FROM {$visits} v
                INNER JOIN {$events} e ON e.visit_id = v.id AND e.event_type IN ( 'scroll', 'play' )
                WHERE v.session_id != ''
                  AND v.visited_at >= %s AND v.visited_at < DATE_ADD(%s, INTERVAL 1 DAY)
                GROUP BY v.session_id
            ) scr ON scr.session_id = s.session_token";
            $args[]    = $start;
            $args[]    = $to;
            // Scroll only counts toward engagement when paired with some real
            // dwell time, so a short page's automatic on-load 100% can't make an
            // instant bounce (no duration ping) look engaged.
            $clauses[] = "( COALESCE(scr.max_scroll,0) >= {$min_sc} AND COALESCE(eng.engaged_seconds,0) > 0 )";
        }

        $expr = '( ' . implode( ' OR ', $clauses ) . ' )';
        // 5th element: media-play expression, safe when the events table (and so
        // the scr join) is absent. Extra element is ignored by existing callers
        // that destructure only the first four.
        $play_expr = $has_events ? 'COALESCE(scr.has_play,0)' : '0';
        return array( $join, $expr, 'COALESCE(eng.engaged_seconds,0)', $args, $play_expr );
    }

    /**
     * Count sessions in a date range for the Sessions list page.
     *
     * @param  string $from         Start date (Y-m-d).
     * @param  string $to           End date   (Y-m-d).
     * @param  string $device_type  Optional: 'desktop', 'mobile', 'tablet', or ''.
     * @param  string $bounce       Optional: '0' = engaged only, '1' = not engaged
     *                              (bounced) only, '' = all. "Engaged" means the
     *                              visitor met sessions_engagement_sql()'s bar.
     * @return int
     */
    public static function count_sessions_list(
        string $from,
        string $to,
        string $device_type = '',
        string $bounce      = ''
    ): int {
        global $wpdb;
        $t   = self::sessions_table();
        $has = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
        if ( ! $has ) return 0;

        $where      = 's.started_at >= %s AND s.started_at < DATE_ADD(%s, INTERVAL 1 DAY)';
        $where_args = array( $from . ' 00:00:00', $to );

        if ( $device_type ) {
            $where       .= ' AND s.device_type = %s';
            $where_args[] = $device_type;
        }

        // 'Engaged'/'Bounced' mean genuine engagement (pages OR time OR scroll),
        // so they need the engagement joins rather than the raw is_bounce flag.
        $join = '';
        $args = $where_args;
        if ( $bounce === '0' || $bounce === '1' ) {
            list( $eng_join, $eng_expr, , $eng_args ) = self::sessions_engagement_sql( $from, $to );
            $join   = $eng_join;
            $where .= $bounce === '0' ? " AND {$eng_expr}" : " AND NOT {$eng_expr}";
            $args   = array_merge( $eng_args, $where_args );
        }

        $sql = "SELECT COUNT(*) FROM {$t} s{$join} WHERE {$where}";

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL built from allowlisted values + wpdb->prepare for user data
        return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) );
    }

    /**
     * Paginated list of sessions for the Sessions page.
     *
     * Returns one row per session with duration computed on the fly.
     * Joins referrers for the traffic source column.
     *
     * @param  string $from         Start date (Y-m-d).
     * @param  string $to           End date   (Y-m-d).
     * @param  int    $limit        Rows per page.
     * @param  int    $offset       Pagination offset.
     * @param  string $orderby      Column: started_at | page_count | duration_seconds | device_type | country_code | is_bounce.
     * @param  string $order        ASC or DESC.
     * @param  string $device_type  Optional device filter.
     * @param  string $bounce       Optional bounce filter ('1', '0', or '').
     * @return array
     */
    public static function get_sessions_list(
        string $from,
        string $to,
        int    $limit       = 50,
        int    $offset      = 0,
        string $orderby     = 'started_at',
        string $order       = 'DESC',
        string $device_type = '',
        string $bounce      = ''
    ): array {
        global $wpdb;
        $t = self::sessions_table();
        $r = self::referrers_table();

        $has = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
        if ( ! $has ) return array();

        $allowed_orderby = array( 'started_at', 'page_count', 'duration_seconds', 'device_type', 'country_code', 'is_bounce' );
        if ( ! in_array( $orderby, $allowed_orderby, true ) ) $orderby = 'started_at';
        $order = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';
        $limit = max( 1, min( 200, $limit ) );

        list( $eng_join, $eng_expr, $eng_col, $eng_args, $play_expr ) = self::sessions_engagement_sql( $from, $to );

        // 'duration' sorts by real engaged seconds; the 'bounce' column sorts by
        // bounce-ness (NOT engaged) so DESC shows bounced first, matching both
        // the column label and the per-row badge.
        if ( $orderby === 'duration_seconds' ) {
            $order_expr = "{$eng_col} {$order}";
        } elseif ( $orderby === 'is_bounce' ) {
            $order_expr = "( NOT {$eng_expr} ) {$order}";
        } else {
            $order_expr = "s.{$orderby} {$order}";
        }

        $where      = 's.started_at >= %s AND s.started_at < DATE_ADD(%s, INTERVAL 1 DAY)';
        $where_args = array( $from . ' 00:00:00', $to );

        if ( $device_type ) {
            $where       .= ' AND s.device_type = %s';
            $where_args[] = $device_type;
        }
        if ( $bounce === '0' ) {
            $where .= " AND {$eng_expr}";
        } elseif ( $bounce === '1' ) {
            $where .= " AND NOT {$eng_expr}";
        }

        // Join placeholders precede WHERE placeholders, which precede LIMIT/OFFSET.
        $args = array_merge( $eng_args, $where_args, array( $limit, $offset ) );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- ORDER BY uses allowlisted value; WHERE user data is prepared
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT
                s.id,
                s.session_token,
                s.visitor_hash,
                s.started_at,
                s.last_seen_at,
                s.page_count,
                s.entry_url,
                s.is_bounce,
                s.device_type,
                s.browser,
                s.os_name,
                s.country_code,
                {$eng_col} AS engaged_seconds,
                {$eng_expr} AS is_engaged,
                COALESCE(eng.human_input, 0) AS human_input,
                {$play_expr}                 AS has_play,
                r.referrer_host,
                r.referrer_type
             FROM {$t} s{$eng_join}
             LEFT JOIN {$r} r ON s.referrer_id = r.id
             WHERE {$where}
             ORDER BY {$order_expr}
             LIMIT %d OFFSET %d",
            ...$args
        ) ) ?: array();
    }

    /**
     * All page views belonging to a single session, ordered chronologically.
     */
    public static function get_session_flow( string $session_id ): array {
        global $wpdb;
        $visits = self::visits_table();

        if ( ! $session_id ) return array();

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $cols, true ) ) return array();

        $referrers = self::referrers_table();

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT
                v.id,
                v.post_id,
                v.page_type,
                v.visited_at,
                v.duration_seconds,
                v.last_active_at,
                v.visitor_hash,
                v.device_type,
                v.browser,
                v.os_name,
                v.country_code,
                r.referrer_host,
                r.referrer_type,
                p.post_title
             FROM {$visits} v
             LEFT JOIN {$wpdb->posts} p ON p.ID = v.post_id AND v.page_type = 'single'
             LEFT JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.session_id = %s
             ORDER BY v.visited_at ASC",
            $session_id
        ) ) ?: array();
    }

    /**
     * Get the most common page paths across all sessions in a date range.
     *
     * Returns a map of path-key (NUL-byte-separated "post_id:page_type" tokens) →
     * [ 'sessions' => int, 'visitors' => int ], capped at the top 50 paths
     * (paths capped at 5 steps each).
     *
     * @param string $from  Y-m-d start date.
     * @param string $to    Y-m-d end date.
     * @return array<string, array{sessions: int, visitors: int}>
     */
    public static function get_top_paths( string $from, string $to ): array {
        global $wpdb;
        $visits = self::visits_table();

        // Guard: session_id column may not exist on older installs.
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $cols, true ) ) {
            return array();
        }

        // Bound the work by SESSIONS, not by raw rows. A plain row LIMIT cuts the
        // final session in half (producing a truncated, wrong path) and selects an
        // arbitrary slice by session_id order;;this takes the most recent N
        // sessions and then every row belonging to them, so each path is complete.
        $session_cap = (int) apply_filters( 'greenorb_statistics_journey_session_cap', 20000 );
        $session_cap = max( 100, $session_cap );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT v.session_id, v.visitor_hash, v.post_id, v.page_type
               FROM {$visits} v
               INNER JOIN (
                   SELECT session_id
                     FROM {$visits}
                    WHERE session_id != ''
                      AND visited_at BETWEEN %s AND %s
                      AND visitor_hash != 'migrated'
                    GROUP BY session_id
                   HAVING COUNT(DISTINCT CONCAT(post_id, ':', page_type)) >= 2
                    ORDER BY MAX(visited_at) DESC
                    LIMIT %d
               ) recent ON recent.session_id = v.session_id
              WHERE v.visited_at BETWEEN %s AND %s
                AND v.visitor_hash != 'migrated'
              ORDER BY v.session_id, v.visited_at, v.id",
            $from . ' 00:00:00',
            $to . ' 23:59:59',
            $session_cap,
            $from . ' 00:00:00',
            $to . ' 23:59:59'
        ) );

        if ( empty( $rows ) ) {
            return array();
        }

        // Group pages (and visitor hash) by session, preserving chronological order.
        // Consecutive views of the SAME page are reloads, not navigation, so they
        // collapse into one step — otherwise refreshing a page invents an "A → A"
        // journey and inflates the route counts.
        $sessions = array(); // session_id → [ 'pages' => [...], 'visitor' => hash ]
        foreach ( $rows as $row ) {
            if ( ! isset( $sessions[ $row->session_id ] ) ) {
                $sessions[ $row->session_id ] = array(
                    'pages'   => array(),
                    'visitor' => $row->visitor_hash,
                );
            }
            $token = $row->post_id . ':' . $row->page_type;
            $pages = $sessions[ $row->session_id ]['pages'];
            if ( end( $pages ) === $token ) {
                continue; // same page again — a refresh, not a step
            }
            $sessions[ $row->session_id ]['pages'][] = $token;
        }

        // Build path-key → [ sessions, visitors ] map (cap each path at first 20 pages).
        $path_data = array();
        foreach ( $sessions as $sess ) {
            if ( count( $sess['pages'] ) < 2 ) {
                continue;
            }
            $key = implode( "\x00", array_slice( $sess['pages'], 0, 20 ) );
            $path_data[ $key ]['sessions']                        = ( $path_data[ $key ]['sessions'] ?? 0 ) + 1;
            $path_data[ $key ]['visitors'][ $sess['visitor'] ]    = true;
        }

        // Sort by session count descending and normalise visitor sets to counts.
        uasort( $path_data, fn( $a, $b ) => $b['sessions'] <=> $a['sessions'] );
        $result = array();
        foreach ( array_slice( $path_data, 0, 50, true ) as $key => $data ) {
            $result[ $key ] = array(
                'sessions' => $data['sessions'],
                'visitors' => count( $data['visitors'] ),
            );
        }
        return $result;
    }


    /**
     * Aggregate stats for a single journey (route).
     *
     * Given an ordered list of tokens (each "post_id:page_type"), returns:
     *   - total_sessions, unique_visitors, avg_route_dur
     *   - funnel: per-step reached / continued / drop-off counts and avg duration
     *   - devices, countries: count maps for sessions matching the route
     *   - referrer_ids: count map of first-visit referrer_id values
     *   - sample_sessions: up to 10 most-recent matching sessions
     *
     * @param  string[] $route_tokens   Ordered tokens; the route is the first
     *                                  min(20, count) tokens (matches the
     *                                  20-step cap used in get_top_paths()).
     * @param  string   $from           Y-m-d start date.
     * @param  string   $to             Y-m-d end date.
     * @return array|null               null when there is no usable data.
     */
    public static function get_journey_detail( array $route_tokens, string $from, string $to ): ?array {
        global $wpdb;
        $visits = self::visits_table();

        $route_tokens = array_values( array_filter( $route_tokens, fn( $t ) => $t !== '' ) );
        if ( count( $route_tokens ) < 2 ) {
            return null;
        }
        $route_tokens = array_slice( $route_tokens, 0, 20 );
        $route_len    = count( $route_tokens );

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        if ( ! in_array( 'session_id', $cols, true ) ) {
            return null;
        }

        // Session-bounded (not row-bounded) for the same reason as get_top_paths():
        // a raw row LIMIT truncates the last session mid-path and would make this
        // page disagree with the list it was opened from.
        //
        // NOTE: unlike get_top_paths() this deliberately does NOT filter to
        // multi-page sessions. The funnel's first step must count everyone who
        // landed on that page — including single-page visitors who bounced —
        // or the step-1 drop-off is understated.
        $session_cap = (int) apply_filters( 'greenorb_statistics_journey_session_cap', 20000 );
        $session_cap = max( 100, $session_cap );

        // Only sessions whose FIRST page is the route's first step can contribute
        // anything: any other session scores match_len 0 and is ignored by every
        // calculation below. Filtering them out in SQL keeps single-page bouncers
        // (which the funnel needs) while cutting the working set enormously, so
        // the session cap stops competing with them for room.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT v.id, v.session_id, v.visitor_hash, v.post_id, v.page_type,
                    v.visited_at, v.duration_seconds, v.referrer_id, v.device_type, v.country_code
               FROM {$visits} v
               INNER JOIN (
                   SELECT session_id
                     FROM {$visits}
                    WHERE session_id != ''
                      AND visited_at BETWEEN %s AND %s
                      AND visitor_hash != 'migrated'
                    GROUP BY session_id
                   HAVING SUBSTRING_INDEX(
                              GROUP_CONCAT( CONCAT(post_id, ':', page_type)
                                            ORDER BY visited_at, id SEPARATOR '|' ),
                              '|', 1 ) = %s
                    ORDER BY MAX(visited_at) DESC
                    LIMIT %d
               ) recent ON recent.session_id = v.session_id
              WHERE v.visited_at BETWEEN %s AND %s
                AND v.visitor_hash != 'migrated'
              ORDER BY v.session_id, v.visited_at, v.id",
            $from . ' 00:00:00',
            $to . ' 23:59:59',
            $route_tokens[0],
            $session_cap,
            $from . ' 00:00:00',
            $to . ' 23:59:59'
        ) );

        if ( empty( $rows ) ) {
            return null;
        }

        // Group visits by session, collapsing consecutive views of the same page
        // exactly as get_top_paths() does — the route being matched came from that
        // list, so both sides must treat a refresh the same way. Each collapsed
        // step keeps the first row (for context) and the summed dwell time of the
        // whole run, so a reloaded page doesn't lose the time spent on it.
        $by_session = array();
        foreach ( $rows as $r ) {
            $token = $r->post_id . ':' . $r->page_type;
            $sid   = $r->session_id;
            $last  = ! empty( $by_session[ $sid ] ) ? end( $by_session[ $sid ] ) : null;
            if ( $last && $last->greenorb_token === $token ) {
                $last->greenorb_dur += (int) ( $r->duration_seconds ?? 0 );
                continue;
            }
            // Built explicitly rather than cloning the row and tagging dynamic
            // properties on: the values are the row's own, but the shape is
            // declared, so the columns the aggregation below relies on are
            // checked rather than assumed to have survived the SELECT.
            $by_session[ $sid ][] = (object) array(
                'greenorb_token'    => $token,
                'greenorb_dur'      => (int) ( $r->duration_seconds ?? 0 ),
                'visitor_hash' => $r->visitor_hash    ?? null,
                'visited_at'   => $r->visited_at      ?? null,
                'device_type'  => $r->device_type     ?? null,
                'country_code' => $r->country_code    ?? null,
                'referrer_id'  => $r->referrer_id     ?? null,
            );
        }

        // Compute the longest matching prefix for each session — useful for the
        // funnel (how far each session got along this route).
        $step_reached = array_fill( 0, $route_len, 0 );
        $matching     = array();

        foreach ( $by_session as $sid => $vs ) {
            $match_len = 0;
            for ( $i = 0; $i < $route_len; $i++ ) {
                if ( ! isset( $vs[ $i ] ) ) break;
                if ( $vs[ $i ]->greenorb_token !== $route_tokens[ $i ] ) break;
                $match_len++;
            }
            for ( $i = 0; $i < $match_len; $i++ ) {
                $step_reached[ $i ]++;
            }
            if ( $match_len === $route_len ) {
                $matching[ $sid ] = $vs;
            }
        }

        if ( empty( $matching ) ) {
            return null;
        }

        // Aggregate across sessions that walked the FULL route.
        $total_sessions          = count( $matching );
        $visitors_set            = array();
        $route_durations         = array();
        $step_durations          = array_fill( 0, $route_len, array() );
        $device_counts           = array();
        $country_counts          = array();
        $referrer_counts         = array();
        $continued_past_route    = 0;
        $sample_sessions         = array();

        foreach ( $matching as $sid => $vs ) {
            $first = $vs[ 0 ];
            $visitors_set[ $first->visitor_hash ] = true;

            // Per-step durations and full-route duration.
            $route_dur = 0;
            for ( $i = 0; $i < $route_len; $i++ ) {
                // greenorb_dur is the collapsed step's total dwell time (a page viewed
                // twice in a row contributes both visits' seconds to one step).
                $d = (int) ( $vs[ $i ]->greenorb_dur ?? 0 );
                if ( $d > 0 ) {
                    $step_durations[ $i ][] = $d;
                    $route_dur            += $d;
                }
            }
            $route_durations[] = $route_dur;

            // Did the session continue past the last step of the route?
            if ( count( $vs ) > $route_len ) {
                $continued_past_route++;
            }

            // Breakdowns use first-visit context (the session's "starting" state).
            if ( $first->device_type ) {
                $key = strtolower( $first->device_type );
                $device_counts[ $key ] = ( $device_counts[ $key ] ?? 0 ) + 1;
            }
            if ( $first->country_code ) {
                $country_counts[ $first->country_code ] = ( $country_counts[ $first->country_code ] ?? 0 ) + 1;
            }
            $rid = (int) $first->referrer_id;
            $referrer_counts[ $rid ] = ( $referrer_counts[ $rid ] ?? 0 ) + 1;

            $sample_sessions[] = (object) array(
                'session_id'   => $sid,
                'started_at'   => $first->visited_at,
                'visitor_hash' => $first->visitor_hash,
                'country_code' => $first->country_code,
                'device_type'  => $first->device_type,
                'total_pages'  => count( $vs ),
            );
        }

        // Build per-step funnel.
        $funnel = array();
        for ( $i = 0; $i < $route_len; $i++ ) {
            $reached      = $step_reached[ $i ];
            $continued    = ( $i < $route_len - 1 ) ? $step_reached[ $i + 1 ] : $continued_past_route;
            $drop         = max( 0, $reached - $continued );
            $dur_samples  = $step_durations[ $i ];
            $avg_dur      = ! empty( $dur_samples )
                ? (int) round( array_sum( $dur_samples ) / count( $dur_samples ) )
                : 0;
            $funnel[] = array(
                'step'        => $i + 1,
                'token'       => $route_tokens[ $i ],
                'reached'     => $reached,
                'continued'   => $continued,
                'dropoff'     => $drop,
                'dropoff_pct' => $reached > 0 ? round( $drop / $reached * 100, 1 ) : 0.0,
                'avg_dur'     => $avg_dur,
            );
        }

        // Keep only the 10 most-recent sample sessions.
        usort( $sample_sessions, fn( $a, $b ) => strcmp( $b->started_at, $a->started_at ) );
        $sample_sessions = array_slice( $sample_sessions, 0, 10 );

        // Sort breakdowns (largest first).
        arsort( $device_counts );
        arsort( $country_counts );
        arsort( $referrer_counts );

        return array(
            'route_tokens'    => $route_tokens,
            'route_len'       => $route_len,
            'total_sessions'  => $total_sessions,
            // Sessions whose ENTIRE path was this route (no further pages) — the
            // same figure the Journeys list shows. total_sessions is the prefix
            // count (sessions that began with the route); exact_sessions <= it.
            'exact_sessions'  => max( 0, $total_sessions - $continued_past_route ),
            'unique_visitors' => count( $visitors_set ),
            'avg_route_dur'   => $total_sessions > 0
                ? (int) round( array_sum( $route_durations ) / $total_sessions )
                : 0,
            'funnel'          => $funnel,
            'devices'         => $device_counts,
            'countries'       => $country_counts,
            'referrer_ids'    => $referrer_counts,
            'sample_sessions' => $sample_sessions,
        );
    }


}
