<?php
/**
 * GreenOrbStatistics_DB_Reports — Reporting & attribution queries.
 * Extracted from class-database.php for maintainability; composed into
 * GreenOrbStatistics_Database via `use`. Public API (GreenOrbStatistics_Database::*) unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait GreenOrbStatistics_DB_Reports {

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DateTime.RestrictedFunctions.date_date -- Analytics DB layer: direct, uncached queries over the plugin's custom tables are intentional (live time-series aggregates are not object-cacheable and must hit the DB). All table names come from $wpdb->prefix via self::*_table() helpers (never user input); every dynamic value is bound through $wpdb->prepare() with %s/%d. The PreparedSQL / UnescapedDBParameter flags are false positives on that safe table-name interpolation, and the placeholder-count flags are false positives on prepare() calls whose argument lists are assembled conditionally at runtime. date() calls are intentional site-local date arithmetic (gmdate would shift the day-buckets used for stored visits).

    // ── Query helpers ───────────────────────────────────────────────────

    /**
     * Total views for a single post (all time).
     *
     * Combines two sources so today's live visits are never missing:
     *   1. Summary table  — all completed days (summary_date < today, populated by nightly cron)
     *   2. Visits table   — today's raw rows that haven't been aggregated yet
     */
    public static function get_total_views( int $post_id ): int {
        global $wpdb;
        $today = current_time( 'Y-m-d' );

        $historical = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE( SUM(total_views), 0 )
             FROM " . self::summary_table() . "
             WHERE post_id = %d
               AND summary_date < %s",
            $post_id, $today
        ) );

        $live = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(id)
             FROM " . self::visits_table() . "
             WHERE post_id = %d
               AND DATE(visited_at) = %s
               AND visitor_hash != 'migrated'",
            $post_id, $today
        ) );

        return $historical + $live;
    }

    /**
     * Total views for a post within a date range.
     * $from and $to are 'Y-m-d' strings.
     *
     * Uses summary table for completed days and falls back to the raw visits
     * table for today, so the result is never missing the current day's data.
     */
    public static function get_views_for_range( int $post_id, string $from, string $to ): int {
        global $wpdb;
        $today = current_time( 'Y-m-d' );

        // Historical: summary rows that are fully aggregated (before today)
        $hist_to    = min( $to, date( 'Y-m-d', strtotime( $today . ' -1 day' ) ) );
        $historical = 0;
        if ( $from <= $hist_to ) {
            $historical = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE( SUM(total_views), 0 )
                 FROM " . self::summary_table() . "
                 WHERE post_id = %d
                   AND summary_date BETWEEN %s AND %s",
                $post_id, $from, $hist_to
            ) );
        }

        // Live: today's raw visits (only if today falls within the requested range)
        $live = 0;
        if ( $today >= $from && $today <= $to ) {
            $live = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(id)
                 FROM " . self::visits_table() . "
                 WHERE post_id = %d
                   AND DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'",
                $post_id, $today
            ) );
        }

        return $historical + $live;
    }

    /**
     * Unique visitor count for a single post within a date range.
     * Queries the raw visits table directly so visitors are truly de-duped
     * across the whole range (summary-table unique_visitors can't be summed).
     *
     * @param  int    $post_id  Post ID
     * @param  string $from     Start date (Y-m-d)
     * @param  string $to       End date (Y-m-d)
     * @return int
     */
    public static function get_unique_visitors_for_range( int $post_id, string $from, string $to ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT visitor_hash)
             FROM " . self::visits_table() . "
             WHERE post_id = %d
               AND visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'",
            $post_id,
            $from . ' 00:00:00',
            $to   . ' 23:59:59'
        ) );
    }

    /**
     * Unique visitor count for an archive/non-singular page type within a date range.
     *
     * @param  string $page_type  e.g. 'home', 'archive_posttype_track'
     * @param  string $from       Start date (Y-m-d)
     * @param  string $to         End date (Y-m-d)
     * @return int
     */
    public static function get_unique_visitors_for_range_archive( string $page_type, string $from, string $to ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT visitor_hash)
             FROM " . self::visits_table() . "
             WHERE page_type = %s
               AND post_id = 0
               AND visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'",
            $page_type,
            $from . ' 00:00:00',
            $to   . ' 23:59:59'
        ) );
    }

    /**
     * Top N posts by total views, optionally within a date range.
     *
     * Combines the summary table (completed days) with today's live visit counts
     * so that posts with views today appear in the correct ranked order.
     *
     * Rows carry post_id, page_type and total_views. Deliberately NOT given a
     * closed object{...} shape: the Content and Authors reports tag their own
     * sort_* properties onto these rows in place, which a closed shape forbids.
     */
    public static function get_top_posts( int $limit = 10, string $from = '', string $to = '', bool $include_archives = false ): array {
        global $wpdb;
        $summary = self::summary_table();
        $visits  = self::visits_table();
        $today   = current_time( 'Y-m-d' );

        // Check whether the page_type column exists yet.
        $visit_cols = $wpdb->get_col( "SHOW COLUMNS FROM {$visits}", 0 );
        $has_pt     = in_array( 'page_type', $visit_cols, true );

        $pt_select_s = $has_pt ? 'page_type,' : "'single' AS page_type,";
        $pt_select_v = $has_pt ? 'page_type,' : "'single' AS page_type,";
        $pt_group_s  = $has_pt ? 'post_id, page_type' : 'post_id';
        $pt_group_v  = $has_pt ? 'post_id, page_type' : 'post_id';
        $pt_filter_s = ( ! $include_archives && $has_pt ) ? "AND page_type = 'single'" : '';
        $pt_filter_v = ( ! $include_archives && $has_pt ) ? "AND page_type = 'single'" : '';

        if ( $from && $to ) {
            $hist_to = min( $to, date( 'Y-m-d', strtotime( $today . ' -1 day' ) ) );
            $hist_rows = array();
            if ( $from <= $hist_to ) {
                $hist_rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT post_id, {$pt_select_s} SUM(total_views) AS total_views
                     FROM {$summary}
                     WHERE summary_date BETWEEN %s AND %s {$pt_filter_s}
                     GROUP BY {$pt_group_s}",
                    $from, $hist_to
                ) ) ?: array();
            }

            $live_rows = array();
            if ( $today >= $from && $today <= $to ) {
                $live_rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT post_id, {$pt_select_v} COUNT(id) AS total_views
                     FROM {$visits}
                     WHERE DATE(visited_at) = %s
                       AND visitor_hash != 'migrated' {$pt_filter_v}
                     GROUP BY {$pt_group_v}",
                    $today
                ) ) ?: array();
            }

        } else {
            $hist_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT post_id, {$pt_select_s} SUM(total_views) AS total_views
                 FROM {$summary}
                 WHERE summary_date < %s {$pt_filter_s}
                 GROUP BY {$pt_group_s}",
                $today
            ) ) ?: array();

            $live_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT post_id, {$pt_select_v} COUNT(id) AS total_views
                 FROM {$visits}
                 WHERE DATE(visited_at) = %s
                   AND visitor_hash != 'migrated' {$pt_filter_v}
                 GROUP BY {$pt_group_v}",
                $today
            ) ) ?: array();
        }

        // Merge: composite key so archives with post_id=0 don't collide.
        $merged    = array();
        $type_map  = array();
        foreach ( $hist_rows as $row ) {
            $key = $row->post_id . '|' . $row->page_type;
            $merged[ $key ]  = (int) $row->total_views;
            $type_map[ $key ] = $row->page_type;
        }
        foreach ( $live_rows as $row ) {
            $key = $row->post_id . '|' . $row->page_type;
            $merged[ $key ]  = ( $merged[ $key ] ?? 0 ) + (int) $row->total_views;
            $type_map[ $key ] = $row->page_type;
        }

        arsort( $merged );
        $merged = array_slice( $merged, 0, $limit, true );
        $rows = array();
        foreach ( $merged as $key => $total_views ) {
            $parts = explode( '|', $key, 2 );
            $rows[] = (object) array(
                'post_id'     => (int) $parts[0],
                'page_type'   => $type_map[ $key ],
                'total_views' => $total_views,
            );
        }
        return $rows;
    }


    // ── Author analytics helpers ─────────────────────────────────────────

    /**
     * Aggregate page views and tracked post count grouped by WordPress post author.
     *
     * Uses the same hybrid strategy as get_top_posts(): historical data from the
     * summary table merged with live (today's) data from the visits table.
     * The JOIN to wp_posts is the only change — no schema migration needed.
     *
     * @param  string $from      Y-m-d start of range (empty = all time).
     * @param  string $to        Y-m-d end of range   (empty = all time).
     * @param  int    $limit     Maximum number of authors to return (1–500).
     * @param  int    $author_id When > 0, restrict to that WP user only.
     * @return array  Objects with: author_id (int), total_views (int), post_count (int).
     */
    public static function get_views_by_author(
        string $from      = '',
        string $to        = '',
        int    $limit     = 100,
        int    $author_id = 0
    ): array {
        global $wpdb;
        $summary = self::summary_table();
        $visits  = self::visits_table();
        $posts   = $wpdb->posts;
        $today   = current_time( 'Y-m-d' );
        $limit   = max( 1, min( 500, $limit ) );

        // Optional single-author restriction — safe: value is cast to int above.
        $author_sql = $author_id > 0 ? $wpdb->prepare( 'AND p.post_author = %d', $author_id ) : '';

        if ( $from && $to ) {
            $hist_to   = min( $to, gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) ) );
            $hist_rows = array();
            if ( $from <= $hist_to ) {
                $hist_rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.post_author,
                            COUNT(DISTINCT s.post_id) AS post_count,
                            SUM(s.total_views)        AS total_views
                     FROM {$summary} s
                     INNER JOIN {$posts} p
                         ON p.ID = s.post_id
                        AND p.post_status = 'publish'
                        AND p.post_type NOT IN ('revision','attachment','nav_menu_item')
                     WHERE s.summary_date BETWEEN %s AND %s {$author_sql}
                     GROUP BY p.post_author",
                    $from, $hist_to
                ) ) ?: array();
            }

            $live_rows = array();
            if ( $today >= $from && $today <= $to ) {
                $live_rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.post_author,
                            COUNT(DISTINCT v.post_id) AS post_count,
                            COUNT(v.id)               AS total_views
                     FROM {$visits} v
                     INNER JOIN {$posts} p
                         ON p.ID = v.post_id
                        AND p.post_status = 'publish'
                        AND p.post_type NOT IN ('revision','attachment','nav_menu_item')
                     WHERE DATE(v.visited_at) = %s
                       AND v.visitor_hash != 'migrated' {$author_sql}
                     GROUP BY p.post_author",
                    $today
                ) ) ?: array();
            }

        } else {
            $hist_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT p.post_author,
                        COUNT(DISTINCT s.post_id) AS post_count,
                        SUM(s.total_views)        AS total_views
                 FROM {$summary} s
                 INNER JOIN {$posts} p
                     ON p.ID = s.post_id
                    AND p.post_status = 'publish'
                    AND p.post_type NOT IN ('revision','attachment','nav_menu_item')
                 WHERE s.summary_date < %s {$author_sql}
                 GROUP BY p.post_author",
                $today
            ) ) ?: array();

            $live_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT p.post_author,
                        COUNT(DISTINCT v.post_id) AS post_count,
                        COUNT(v.id)               AS total_views
                 FROM {$visits} v
                 INNER JOIN {$posts} p
                     ON p.ID = v.post_id
                    AND p.post_status = 'publish'
                    AND p.post_type NOT IN ('revision','attachment','nav_menu_item')
                 WHERE DATE(v.visited_at) = %s
                   AND v.visitor_hash != 'migrated' {$author_sql}
                 GROUP BY p.post_author",
                $today
            ) ) ?: array();
        }

        // Merge hist + live, keeping the higher post_count (a post appearing in
        // both tables isn't double-tracked — just pick the max distinct count).
        $views_map = array();
        $posts_map = array();
        foreach ( $hist_rows as $row ) {
            $aid               = (int) $row->post_author;
            $views_map[ $aid ] = (int) $row->total_views;
            $posts_map[ $aid ] = (int) $row->post_count;
        }
        foreach ( $live_rows as $row ) {
            $aid               = (int) $row->post_author;
            $views_map[ $aid ] = ( $views_map[ $aid ] ?? 0 ) + (int) $row->total_views;
            $posts_map[ $aid ] = max( $posts_map[ $aid ] ?? 0, (int) $row->post_count );
        }

        arsort( $views_map );

        $results = array();
        $i       = 0;
        foreach ( $views_map as $aid => $total_views ) {
            if ( $i >= $limit ) break;
            $results[] = (object) array(
                'author_id'   => $aid,
                'total_views' => $total_views,
                'post_count'  => $posts_map[ $aid ] ?? 0,
            );
            $i++;
        }
        return $results;
    }

    /**
     * Count unique visitors (distinct visitor_hash) per post author for a date range.
     *
     * Because unique visitor deduplication requires the raw visitor_hash — which
     * is only stored in the visits table — this query always uses visits directly.
     *
     * @param  string $from      Y-m-d start (empty = all time; note: visits table may not
     *                           retain very old rows if your host prunes large tables).
     * @param  string $to        Y-m-d end (empty = all time).
     * @param  int    $author_id When > 0, restrict to that WP user only.
     * @return array  Associative: [ author_id (int) => unique_visitors (int) ]
     */
    public static function get_unique_visitors_by_author(
        string $from      = '',
        string $to        = '',
        int    $author_id = 0
    ): array {
        global $wpdb;
        $visits = self::visits_table();
        $posts  = $wpdb->posts;

        $author_sql = $author_id > 0 ? $wpdb->prepare( 'AND p.post_author = %d', $author_id ) : '';

        if ( $from && $to ) {
            $date_sql  = $wpdb->prepare( 'AND DATE(v.visited_at) BETWEEN %s AND %s', $from, $to );
        } else {
            $date_sql  = '';
        }

        $rows = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT p.post_author,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             INNER JOIN {$posts} p
                 ON p.ID = v.post_id
                AND p.post_status = 'publish'
                AND p.post_type NOT IN ('revision','attachment','nav_menu_item')
             WHERE v.visitor_hash != 'migrated'
               {$date_sql}
               {$author_sql}
             GROUP BY p.post_author"
        ) ?: array();

        $result = array();
        foreach ( $rows as $row ) {
            $result[ (int) $row->post_author ] = (int) $row->unique_visitors;
        }
        return $result;
    }

    /**
     * Average session duration (seconds) per post author for a date range.
     *
     * Only visits with a non-null duration_seconds are included so that
     * single-page sessions (duration = 0) don't artificially pull the mean down.
     *
     * @param  string $from      Y-m-d start (empty = all time).
     * @param  string $to        Y-m-d end   (empty = all time).
     * @param  int    $author_id When > 0, restrict to that WP user only.
     * @return array  Associative: [ author_id (int) => avg_seconds (float) ]
     */
    public static function get_avg_duration_by_author(
        string $from      = '',
        string $to        = '',
        int    $author_id = 0
    ): array {
        global $wpdb;
        $visits = self::visits_table();
        $posts  = $wpdb->posts;

        $author_sql = $author_id > 0 ? $wpdb->prepare( 'AND p.post_author = %d', $author_id ) : '';

        if ( $from && $to ) {
            $date_sql = $wpdb->prepare( 'AND DATE(v.visited_at) BETWEEN %s AND %s', $from, $to );
        } else {
            $date_sql = '';
        }

        $rows = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT p.post_author,
                    AVG(v.duration_seconds) AS avg_duration
             FROM {$visits} v
             INNER JOIN {$posts} p
                 ON p.ID = v.post_id
                AND p.post_status = 'publish'
                AND p.post_type NOT IN ('revision','attachment','nav_menu_item')
             WHERE v.visitor_hash != 'migrated'
               AND v.duration_seconds IS NOT NULL
               {$date_sql}
               {$author_sql}
             GROUP BY p.post_author"
        ) ?: array();

        $result = array();
        foreach ( $rows as $row ) {
            $result[ (int) $row->post_author ] = (float) $row->avg_duration;
        }
        return $result;
    }

    /**
     * Count the number of distinct post authors with at least one tracked view (all time).
     *
     * Used to decide whether the Top Authors panel should be shown on the Reports page —
     * the panel is only meaningful on multi-author sites.
     *
     * @return int Number of distinct WP user IDs that have published posts with tracked views.
     */
    public static function get_distinct_author_count(): int {
        global $wpdb;
        $summary = self::summary_table();
        $posts   = $wpdb->posts;
        return (int) $wpdb->get_var(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT COUNT(DISTINCT p.post_author)
             FROM {$summary} s
             INNER JOIN {$posts} p
                 ON p.ID = s.post_id
                AND p.post_status = 'publish'
                AND p.post_type NOT IN ('revision','attachment','nav_menu_item')"
        );
    }


    // ── Campaign attribution (UTM) + search-term helpers ────────────────

    /**
     * Top values for a given UTM column within a date range.
     *
     * Used by the Reports page to render "Top Sources / Mediums / Campaigns"
     * panels.  Only rows where the column is populated are counted — visits
     * with no campaign parameters don't pollute the "direct" slot.
     *
     * Returns rows shaped like { value, views }.
     *
     * @param string $column One of utm_source|utm_medium|utm_campaign|utm_term|utm_content
     * @param string $from   Y-m-d inclusive
     * @param string $to     Y-m-d inclusive
     * @param int    $limit  Max rows (1-100)
     */
    public static function get_top_utm( string $column, string $from, string $to, int $limit = 10 ): array {
        // Whitelist column to avoid injection — we can't parameterise column names.
        $allowed = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' );
        if ( ! in_array( $column, $allowed, true ) ) return array();
        $limit = max( 1, min( 100, $limit ) );

        global $wpdb;
        $visits = self::visits_table();

        // Resilience: if the column doesn't exist yet (upgrade hasn't run),
        // return empty rather than a SQL error.
        static $cols_cache = null;
        if ( $cols_cache === null ) {
            $cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( $column, $cols_cache, true ) ) return array();

        // Column name is whitelisted above so direct interpolation is safe.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT `{$column}` AS value, COUNT(*) AS views
             FROM {$visits}
             WHERE visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND `{$column}` IS NOT NULL
               AND `{$column}` <> ''
             GROUP BY `{$column}`
             ORDER BY views DESC
             LIMIT %d",
            $from, $to, $limit
        ) );
        return $rows ?: array();
    }

    /**
     * All unique utm_source + utm_medium + utm_campaign combinations seen in the
     * range, ordered by visit count. Used by the combined Campaign Attribution table.
     *
     * Returns rows shaped like { utm_source, utm_medium, utm_campaign, visit_count, unique_visitors }.
     */
    public static function get_utm_combinations( string $from, string $to, int $limit = 20 ): array {
        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache = null;
        if ( $cols_cache === null ) {
            $cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'utm_source', $cols_cache, true ) ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                COALESCE(utm_source,   '') AS utm_source,
                COALESCE(utm_medium,   '') AS utm_medium,
                COALESCE(utm_campaign, '') AS utm_campaign,
                COUNT(*)                   AS visit_count,
                COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM {$visits}
             WHERE visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND visitor_hash != 'migrated'
               AND (
                   (utm_source   IS NOT NULL AND utm_source   <> '')
                OR (utm_medium   IS NOT NULL AND utm_medium   <> '')
                OR (utm_campaign IS NOT NULL AND utm_campaign <> '')
               )
             GROUP BY COALESCE(utm_source,''), COALESCE(utm_medium,''), COALESCE(utm_campaign,'')
             ORDER BY visit_count DESC
             LIMIT %d",
            $from, $to, $limit
        ) );
        return $rows ?: array();
    }

    /**
     * Daily visit counts for one specific utm_source + utm_medium + utm_campaign
     * combination. Used to build the chart on the UTM detail page.
     *
     * Empty string means "match rows where the column is NULL or empty".
     * Returns rows shaped like { day (Y-m-d), views }.
     */
    public static function get_utm_daily_chart( string $from, string $to, string $utm_source, string $utm_medium, string $utm_campaign ): array {
        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache = null;
        if ( $cols_cache === null ) {
            $cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'utm_source', $cols_cache, true ) ) return array();

        $where = $wpdb->prepare(
            "WHERE visited_at >= %s AND visited_at < DATE_ADD(%s, INTERVAL 1 DAY) AND visitor_hash != 'migrated'",
            $from, $to
        );
        $where .= $utm_source   !== '' ? $wpdb->prepare( ' AND utm_source = %s',   $utm_source )   : " AND (utm_source IS NULL OR utm_source = '')";
        $where .= $utm_medium   !== '' ? $wpdb->prepare( ' AND utm_medium = %s',   $utm_medium )   : " AND (utm_medium IS NULL OR utm_medium = '')";
        $where .= $utm_campaign !== '' ? $wpdb->prepare( ' AND utm_campaign = %s', $utm_campaign ) : " AND (utm_campaign IS NULL OR utm_campaign = '')";

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( "SELECT DATE(visited_at) AS summary_date, COUNT(*) AS total_views, COUNT(DISTINCT visitor_hash) AS unique_visitors FROM {$visits} {$where} GROUP BY summary_date ORDER BY summary_date ASC" );
        return $rows ?: array();
    }

    /**
     * Hourly views/visitors for one UTM combination on a single day — the
     * single-day counterpart of get_utm_daily_chart(), feeding the "Visits by
     * Hour" chart on the UTM campaign detail page.
     *
     * @return \stdClass[] Rows with hour_of_day, total_views, unique_visitors.
     */
    public static function get_utm_hourly_chart( string $date, string $utm_source, string $utm_medium, string $utm_campaign ): array {
        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache_utm_h = null;
        if ( $cols_cache_utm_h === null ) {
            $cols_cache_utm_h = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'utm_source', $cols_cache_utm_h, true ) ) return array();

        $where = $wpdb->prepare(
            "WHERE visited_at >= %s AND visited_at < DATE_ADD(%s, INTERVAL 1 DAY) AND visitor_hash != 'migrated'",
            $date, $date
        );
        $where .= $utm_source   !== '' ? $wpdb->prepare( ' AND utm_source = %s',   $utm_source )   : " AND (utm_source IS NULL OR utm_source = '')";
        $where .= $utm_medium   !== '' ? $wpdb->prepare( ' AND utm_medium = %s',   $utm_medium )   : " AND (utm_medium IS NULL OR utm_medium = '')";
        $where .= $utm_campaign !== '' ? $wpdb->prepare( ' AND utm_campaign = %s', $utm_campaign ) : " AND (utm_campaign IS NULL OR utm_campaign = '')";

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( "SELECT HOUR(visited_at) AS hour_of_day, COUNT(*) AS total_views, COUNT(DISTINCT visitor_hash) AS unique_visitors FROM {$visits} {$where} GROUP BY hour_of_day ORDER BY hour_of_day ASC" );
        return $rows ?: array();
    }

    /**
     * Paginated individual visits filtered to one UTM combination.
     * Empty string for a dimension means "match NULL or empty".
     */
    public static function get_utm_visitor_list( string $from, string $to, string $utm_source, string $utm_medium, string $utm_campaign, int $limit = 25, int $offset = 0, string $orderby = 'visited_at', string $order = 'DESC' ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        static $cols_cache = null;
        if ( $cols_cache === null ) {
            $cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'utm_source', $cols_cache, true ) ) return array();

        // Allowlist — maps public sort key → qualified SQL expression. Mirrors
        // get_individual_visits() so the UTM-detail visit table sorts identically.
        $orderby_map = array(
            'visited_at'       => 'v.visited_at',
            'visitor_hash'     => 'v.visitor_hash',
            'duration_seconds' => 'v.duration_seconds',
            'device_type'      => 'v.device_type',
            'browser'          => 'v.browser',
            'country_code'     => 'v.country_code',
            'referrer_host'    => 'r.referrer_host',
        );
        if ( ! array_key_exists( $orderby, $orderby_map ) ) $orderby = 'visited_at';
        $order_expr = $orderby_map[ $orderby ];
        $order      = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';

        $where = $wpdb->prepare(
            "WHERE v.visited_at >= %s AND v.visited_at < DATE_ADD(%s, INTERVAL 1 DAY) AND v.visitor_hash != 'migrated'",
            $from, $to
        );
        $where .= $utm_source   !== '' ? $wpdb->prepare( ' AND v.utm_source = %s',   $utm_source )   : " AND (v.utm_source IS NULL OR v.utm_source = '')";
        $where .= $utm_medium   !== '' ? $wpdb->prepare( ' AND v.utm_medium = %s',   $utm_medium )   : " AND (v.utm_medium IS NULL OR v.utm_medium = '')";
        $where .= $utm_campaign !== '' ? $wpdb->prepare( ' AND v.utm_campaign = %s', $utm_campaign ) : " AND (v.utm_campaign IS NULL OR v.utm_campaign = '')";

        $rows = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT v.id, v.session_id, v.visited_at, v.visitor_hash, v.duration_seconds,
                    v.device_type, v.browser, v.country_code, v.city_name, v.region_name,
                    r.referrer_host, r.referrer_type,
                    (SELECT COUNT(*) FROM {$visits} vt WHERE vt.visitor_hash = v.visitor_hash AND vt.visitor_hash != 'migrated') AS view_count
             FROM {$visits} v
             LEFT JOIN {$referrers} r ON v.referrer_id = r.id
             {$where}
             ORDER BY {$order_expr} {$order}
             LIMIT %d OFFSET %d",
            $limit, $offset
        ) );
        return $rows ?: array();
    }

    /**
     * Row count matching the same UTM combination — used for pagination on the detail page.
     */
    public static function count_utm_visitor_list( string $from, string $to, string $utm_source, string $utm_medium, string $utm_campaign ): int {
        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache = null;
        if ( $cols_cache === null ) {
            $cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'utm_source', $cols_cache, true ) ) return 0;

        $where = $wpdb->prepare(
            "WHERE visited_at >= %s AND visited_at < DATE_ADD(%s, INTERVAL 1 DAY) AND visitor_hash != 'migrated'",
            $from, $to
        );
        $where .= $utm_source   !== '' ? $wpdb->prepare( ' AND utm_source = %s',   $utm_source )   : " AND (utm_source IS NULL OR utm_source = '')";
        $where .= $utm_medium   !== '' ? $wpdb->prepare( ' AND utm_medium = %s',   $utm_medium )   : " AND (utm_medium IS NULL OR utm_medium = '')";
        $where .= $utm_campaign !== '' ? $wpdb->prepare( ' AND utm_campaign = %s', $utm_campaign ) : " AND (utm_campaign IS NULL OR utm_campaign = '')";

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$visits} {$where}" );
    }

    /**
     * Total visits that carried ANY UTM parameter in the range.  Used to
     * label "X% of traffic was campaign-attributed" on the reports page.
     */
    public static function count_utm_visits( string $from, string $to ): int {
        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache = null;
        if ( $cols_cache === null ) {
            $cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'utm_source', $cols_cache, true ) ) return 0;

        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$visits}
             WHERE visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND (
                    utm_source   IS NOT NULL AND utm_source   <> ''
                 OR utm_medium   IS NOT NULL AND utm_medium   <> ''
                 OR utm_campaign IS NOT NULL AND utm_campaign <> ''
                 OR utm_term     IS NOT NULL AND utm_term     <> ''
                 OR utm_content  IS NOT NULL AND utm_content  <> ''
               )",
            $from, $to
        ) );
    }

    /**
     * Top on-site search terms within a date range.
     *
     * Rows come from visits with page_type = 'search' and search_query
     * populated. Returns objects { value, views }.
     */
    public static function get_top_search_terms( string $from, string $to, int $limit = 10 ): array {
        $limit = max( 1, min( 100, $limit ) );

        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache = null;
        if ( $cols_cache === null ) {
            $cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'search_query', $cols_cache, true ) ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT search_query AS value, COUNT(*) AS views
             FROM {$visits}
             WHERE visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND search_query IS NOT NULL
               AND search_query <> ''
             GROUP BY search_query
             ORDER BY views DESC
             LIMIT %d",
            $from, $to, $limit
        ) );
        return $rows ?: array();
    }


    /**
     * Top 404 URLs within a date range.
     *
     * Returns the most-hit broken URLs along with total hits, unique visitors,
     * and referrer information so the Broken Pages report can surface which
     * URLs are losing the most traffic.
     *
     * Rows shaped like { requested_url, hits, unique_visitors }.
     *
     * @param string $from   Y-m-d inclusive
     * @param string $to     Y-m-d inclusive
     * @param int    $limit  Max rows (1-500)
     */
    public static function get_top_404_urls( string $from, string $to, int $limit = 50 ): array {
        $limit = max( 1, min( 500, $limit ) );
        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache_404 = null;
        if ( $cols_cache_404 === null ) {
            $cols_cache_404 = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'requested_url', $cols_cache_404, true ) ) return array();
        if ( ! in_array( 'page_type', $cols_cache_404, true ) ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                requested_url,
                COUNT(id)                    AS hits,
                COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM {$visits}
             WHERE page_type = '404'
               AND visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND visitor_hash != 'migrated'
               AND requested_url IS NOT NULL
               AND requested_url != ''
             GROUP BY requested_url
             ORDER BY hits DESC
             LIMIT %d",
            $from, $to, $limit
        ) );
        return $rows ?: array();
    }

    /**
     * Total 404 hits and unique visitors within a date range.
     * Returns object with hits and unique_visitors.
     */
    public static function get_404_totals( string $from, string $to ): object {
        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache_404t = null;
        if ( $cols_cache_404t === null ) {
            $cols_cache_404t = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'page_type', $cols_cache_404t, true ) ) {
            return (object) array( 'hits' => 0, 'unique_visitors' => 0 );
        }

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COUNT(id)                    AS hits,
                COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM {$visits}
             WHERE page_type = '404'
               AND visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND visitor_hash != 'migrated'",
            $from, $to
        ) );
        return $row ?: (object) array( 'hits' => 0, 'unique_visitors' => 0 );
    }

    /**
     * Daily 404 hit counts for the chart on the Broken Pages report.
     * Returns array of objects with summary_date and hits.
     */
    public static function get_404_daily_chart( string $from, string $to ): array {
        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache_404c = null;
        if ( $cols_cache_404c === null ) {
            $cols_cache_404c = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'page_type', $cols_cache_404c, true ) ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(visited_at) AS summary_date,
                    COUNT(id) AS total_views,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM {$visits}
             WHERE page_type = '404'
               AND visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND visitor_hash != 'migrated'
             GROUP BY DATE(visited_at)
             ORDER BY summary_date ASC",
            $from, $to
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly 404 hits/visitors for a single day — the single-day counterpart
     * of get_404_daily_chart(), so the Broken Pages trend chart can switch to
     * hour-by-hour like every other trend chart.
     *
     * @return \stdClass[] Rows with hour_of_day, total_views, unique_visitors.
     */
    public static function get_404_hourly_chart( string $date ): array {
        global $wpdb;
        $visits = self::visits_table();

        static $cols_cache_404h = null;
        if ( $cols_cache_404h === null ) {
            $cols_cache_404h = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'page_type', $cols_cache_404h, true ) ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(visited_at) AS hour_of_day,
                    COUNT(id) AS total_views,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM {$visits}
             WHERE page_type = '404'
               AND visited_at >= %s
               AND visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND visitor_hash != 'migrated'
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $date, $date
        ) );
        return $rows ?: array();
    }

    /**
     * Referrer breakdown for visits that hit 404 pages.
     * Returns top referrer hosts sending traffic to broken URLs.
     */
    public static function get_404_referrer_breakdown( string $from, string $to, int $limit = 10 ): array {
        $limit = max( 1, min( 100, $limit ) );
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        static $cols_cache_404r = null;
        if ( $cols_cache_404r === null ) {
            $cols_cache_404r = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`" );
        }
        if ( ! in_array( 'page_type', $cols_cache_404r, true ) ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT r.referrer_host, r.referrer_type, COUNT(v.id) AS hits
             FROM {$visits} v
             INNER JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.page_type = '404'
               AND v.visited_at >= %s
               AND v.visited_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND v.visitor_hash != 'migrated'
             GROUP BY r.id
             ORDER BY hits DESC
             LIMIT %d",
            $from, $to, $limit
        ) );
        return $rows ?: array();
    }


    /**
     * Top N outbound destinations, grouped by hostname extracted from the full URL.
     *
     * Uses SUBSTRING_INDEX to strip the scheme and path so that multiple clicks
     * to different pages on the same domain are counted together.
     *
     * Returns rows shaped like { host, count }.
     *
     * @param string $from   Y-m-d inclusive
     * @param string $to     Y-m-d inclusive
     * @param int    $limit  Max rows (1-100)
     */
    public static function get_top_outbound_hosts( string $from, string $to, int $limit = 10 ): array {
        $limit = max( 1, min( 100, $limit ) );

        global $wpdb;
        $events = self::events_table();

        // Resilience: if the events table doesn't exist yet (schema upgrade hasn't
        // run), return empty rather than letting MySQL throw an unknown-table error.
        $has_events = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $events ) );
        if ( ! $has_events ) return array();

        // Two-step SUBSTRING_INDEX:
        //   1. SUBSTRING_INDEX( url, '/', 3 )  → 'https://example.com'
        //   2. SUBSTRING_INDEX( …, '//', -1 )  → 'example.com'
        // This works for http://, https://, and protocol-relative //example.com URLs.
        $visits = self::visits_table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                 SUBSTRING_INDEX(
                     SUBSTRING_INDEX( e.event_target, '/', 3 ),
                     '//', -1
                 ) AS host,
                 COUNT(*)                       AS count,
                 COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$events} e
             LEFT JOIN {$visits} v ON v.id = e.visit_id
             WHERE e.event_type = 'outbound'
               AND e.occurred_at >= %s
               AND e.occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
               AND e.event_target <> ''
             GROUP BY host
             ORDER BY count DESC
             LIMIT %d",
            $from, $to, $limit
        ) );
        return $rows ?: array();
    }


    /**
     * Site-wide totals for a given date range.
     * Returns object with total_views, unique_visitors, referrer_views, mobile_views.
     *
     * Two fixes applied here:
     *
     * 1. TODAY GAP — The nightly cron only aggregates completed days, so today's
     *    raw visits are not yet in the summary table. We query both tables and
     *    combine: summary for completed days, visits table for today.
     *
     * 2. UNIQUE VISITOR DOUBLE-COUNT — SUM(unique_visitors) from the summary table
     *    adds per-post-per-day distinct counts, so a visitor who reads five posts
     *    in one day is counted five times. We instead count DISTINCT visitor_hash
     *    directly from the visits table across the whole range, which is accurate.
     *
     * @return object{total_views: int, unique_visitors: int, referrer_views: int, mobile_views: int, direct_views: int}
     */
    public static function get_site_totals( string $from, string $to ): object {
        global $wpdb;
        $today    = current_time( 'Y-m-d' );
        $summary  = self::summary_table();
        $visits   = self::visits_table();
        $all_time = ( $from === '' || $to === '' );

        // ── Historical totals from summary (completed days only) ──────────
        $yesterday       = date( 'Y-m-d', strtotime( $today . ' -1 day' ) );
        $hist_views      = $hist_referrer = $hist_mobile = 0;
        $include_history = $all_time || $from <= $yesterday;

        if ( $include_history ) {
            if ( $all_time ) {
                // All-time: sum every completed day up to and including yesterday.
                $hist = $wpdb->get_row( $wpdb->prepare(
                    "SELECT
                        COALESCE( SUM(total_views),    0 ) AS total_views,
                        COALESCE( SUM(referrer_views), 0 ) AS referrer_views,
                        COALESCE( SUM(mobile_views),   0 ) AS mobile_views
                     FROM {$summary}
                     WHERE summary_date <= %s",
                    $yesterday
                ) );
            } else {
                $hist_to = min( $to, $yesterday );
                $hist = $wpdb->get_row( $wpdb->prepare(
                    "SELECT
                        COALESCE( SUM(total_views),    0 ) AS total_views,
                        COALESCE( SUM(referrer_views), 0 ) AS referrer_views,
                        COALESCE( SUM(mobile_views),   0 ) AS mobile_views
                     FROM {$summary}
                     WHERE summary_date BETWEEN %s AND %s",
                    $from, $hist_to
                ) );
            }
            if ( $hist ) {
                $hist_views    = (int) $hist->total_views;
                $hist_referrer = (int) $hist->referrer_views;
                $hist_mobile   = (int) $hist->mobile_views;
            }
        }

        // ── Live totals from visits table for today ───────────────────────
        // Always include today for all-time; otherwise only if today falls in range.
        $live_views = $live_referrer = $live_mobile = $live_direct = 0;
        if ( $all_time || ( $today >= $from && $today <= $to ) ) {
            $live_from = $today . ' 00:00:00';
            $live_to   = $today . ' 23:59:59';

            $live_row = $wpdb->get_row( $wpdb->prepare(
                "SELECT
                    COUNT(id)                                          AS total_views,
                    SUM(referrer_id IS NOT NULL)                      AS referrer_views,
                    SUM(device_type = 'mobile')                       AS mobile_views,
                    SUM(referrer_id IS NULL)                          AS direct_views
                 FROM {$visits}
                 WHERE visited_at BETWEEN %s AND %s
                   AND visitor_hash != 'migrated'",
                $live_from, $live_to
            ) );
            if ( $live_row ) {
                $live_views    = (int) $live_row->total_views;
                $live_referrer = (int) $live_row->referrer_views;
                $live_mobile   = (int) $live_row->mobile_views;
                $live_direct   = (int) $live_row->direct_views;
            }
        }

        // ── Accurate unique visitors: COUNT DISTINCT across full range ─────
        // Queried directly from visits, NOT summed from summary, to avoid
        // counting the same visitor multiple times across posts/days.
        if ( $all_time ) {
            $unique_visitors = (int) $wpdb->get_var(
                "SELECT COUNT( DISTINCT visitor_hash )
                 FROM {$visits}
                 WHERE visitor_hash != 'migrated'"
            );
        } else {
            $unique_visitors = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT( DISTINCT visitor_hash )
                 FROM {$visits}
                 WHERE visited_at BETWEEN %s AND %s
                   AND visitor_hash != 'migrated'",
                $from . ' 00:00:00', $to . ' 23:59:59'
            ) );
        }

        // Direct = total − referrer (summary table only stores referrer_views, so derive)
        $hist_direct = max( 0, $hist_views - $hist_referrer );

        return (object) array(
            'total_views'     => $hist_views    + $live_views,
            'unique_visitors' => $unique_visitors,
            'referrer_views'  => $hist_referrer + $live_referrer,
            'mobile_views'    => $hist_mobile   + $live_mobile,
            'direct_views'    => $hist_direct   + $live_direct,
        );
    }

    // ── Monthly unique-visitor rollup (greenorb_statistics_visitor_summary) ────────────

    /**
     * Rebuild the monthly unique-visitor rollup for the months overlapping a
     * date range, from raw visits. unique_visitors / new_visitors are exact
     * COUNT(DISTINCT) per calendar month — unique counts are NOT additive across
     * days, so this is the only way to keep them accurate long-term. Upserts each
     * month with visits, then drops rollup rows in the window whose month no
     * longer has any. Self-guards when the tables are missing.
     *
     * @param string $from_date Y-m-d inside the first month to rebuild.
     * @param string $to_date   Y-m-d inside the last month to rebuild.
     */
    public static function rebuild_visitor_summary_for_range( string $from_date, string $to_date ): void {
        global $wpdb;
        $visits = self::visits_table();
        $vsum   = self::visitor_summary_table();
        if ( $from_date > $to_date || ! self::tbl_exists( $visits ) || ! self::tbl_exists( $vsum ) ) {
            return;
        }

        // Expand to whole-month bounds: 1st of from's month … last day of to's month.
        $from     = gmdate( 'Y-m-01 00:00:00', (int) strtotime( $from_date ) );
        $to       = gmdate( 'Y-m-t 23:59:59',  (int) strtotime( $to_date ) );
        $month_lo = gmdate( 'Y-m-01', (int) strtotime( $from_date ) );
        $month_hi = gmdate( 'Y-m-01', (int) strtotime( $to_date ) );

        // First-of-month expression (DATE arithmetic, not DATE_FORMAT, so there
        // are no literal % chars to escape inside $wpdb->prepare()).
        $month_v = 'DATE_SUB( DATE(v.visited_at), INTERVAL ( DAY(v.visited_at) - 1 ) DAY )';

        if ( self::tbl_exists( self::visitors_table() ) ) {
            $visitors = self::visitors_table();
            $rows = $wpdb->get_results( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT {$month_v} AS m,
                        COUNT( DISTINCT v.visitor_hash ) AS uniques,
                        COUNT( DISTINCT CASE
                            WHEN YEAR(vi.first_seen)  = YEAR(v.visited_at)
                             AND MONTH(vi.first_seen) = MONTH(v.visited_at)
                            THEN v.visitor_hash END ) AS news
                 FROM {$visits} v
                 LEFT JOIN {$visitors} vi ON vi.visitor_hash = v.visitor_hash
                 WHERE v.visited_at BETWEEN %s AND %s
                   AND v.visitor_hash != 'migrated'
                 GROUP BY {$month_v}",
                $from, $to
            ) );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT {$month_v} AS m,
                        COUNT( DISTINCT v.visitor_hash ) AS uniques,
                        0 AS news
                 FROM {$visits} v
                 WHERE v.visited_at BETWEEN %s AND %s
                   AND v.visitor_hash != 'migrated'
                 GROUP BY {$month_v}",
                $from, $to
            ) );
        }

        foreach ( $rows as $r ) {
            $wpdb->query( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "INSERT INTO {$vsum} (summary_month, unique_visitors, new_visitors)
                 VALUES (%s, %d, %d)
                 ON DUPLICATE KEY UPDATE
                    unique_visitors = VALUES(unique_visitors),
                    new_visitors    = VALUES(new_visitors)",
                $r->m, (int) $r->uniques, (int) $r->news
            ) );
        }

        // Drop rollup rows for months in the window that no longer have visits.
        $month_d = 'DATE_SUB( DATE(visited_at), INTERVAL ( DAY(visited_at) - 1 ) DAY )';
        $wpdb->query( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "DELETE FROM {$vsum}
             WHERE summary_month BETWEEN %s AND %s
               AND summary_month NOT IN (
                   SELECT m FROM (
                       SELECT DISTINCT {$month_d} AS m
                       FROM {$visits}
                       WHERE visited_at BETWEEN %s AND %s
                         AND visitor_hash != 'migrated'
                   ) AS present_months
               )",
            $month_lo, $month_hi, $from, $to
        ) );
    }

    /**
     * Incrementally backfill the monthly unique-visitor rollup from existing raw
     * visits, one month at a time, newest → oldest.
     *
     * Shared-hosting safe: each call processes whole months only until a soft
     * time budget is reached, then persists a cursor and returns; the next call
     * (the nightly cron) resumes where it left off. A 'done' flag is set once the
     * oldest retained month has been processed, after which this is a no-op.
     * Idempotent — the per-month rebuild upserts.
     */
    public static function backfill_visitor_summary(): void {
        if ( get_option( 'greenorb_statistics_visitor_backfill_done' ) ) {
            return;
        }
        global $wpdb;
        $visits = self::visits_table();
        $vsum   = self::visitor_summary_table();
        if ( ! self::tbl_exists( $visits ) || ! self::tbl_exists( $vsum ) ) {
            return;
        }

        $oldest = $wpdb->get_var( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT DATE( MIN(visited_at) ) FROM {$visits} WHERE visitor_hash != 'migrated'"
        );
        if ( empty( $oldest ) ) {
            update_option( 'greenorb_statistics_visitor_backfill_done', '1', false );
            return;
        }
        $oldest_month = gmdate( 'Y-m-01', (int) strtotime( (string) $oldest ) );

        // Resume from the cursor (oldest month done so far), else start at the
        // current month and walk backward.
        $cursor = (string) get_option( 'greenorb_statistics_visitor_backfill_cursor', '' );
        $month  = $cursor !== ''
            ? gmdate( 'Y-m-01', (int) strtotime( $cursor . ' -1 month' ) )
            : gmdate( 'Y-m-01', (int) strtotime( current_time( 'Y-m-d' ) ) );

        $deadline = microtime( true ) + 12.0; // soft per-request budget (seconds)
        while ( $month >= $oldest_month && microtime( true ) < $deadline ) {
            self::rebuild_visitor_summary_for_range( $month, $month );
            update_option( 'greenorb_statistics_visitor_backfill_cursor', $month, false );
            $month = gmdate( 'Y-m-01', (int) strtotime( $month . ' -1 month' ) );
        }

        if ( $month < $oldest_month ) {
            update_option( 'greenorb_statistics_visitor_backfill_done', '1', false );
        }
    }

    /**
     * Monthly unique/new visitor series for the Year-on-Year report. Completed
     * months come from the permanent rollup; the current (incomplete) month is
     * computed live from raw visits so it's always fresh.
     *
     * @param  string $from_month First-of-month Y-m-d.
     * @param  string $to_month   First-of-month Y-m-d.
     * @return array<string, array{unique_visitors: int, new_visitors: int}> Keyed by 'Y-m-01'.
     */
    public static function get_visitor_monthly_series( string $from_month, string $to_month ): array {
        global $wpdb;
        $vsum   = self::visitor_summary_table();
        $visits = self::visits_table();

        $cur_month = gmdate( 'Y-m-01', (int) strtotime( current_time( 'Y-m-d' ) ) );
        $out = array();

        if ( self::tbl_exists( $vsum ) ) {
            $rows = $wpdb->get_results( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT summary_month, unique_visitors, new_visitors
                 FROM {$vsum}
                 WHERE summary_month BETWEEN %s AND %s",
                $from_month, $to_month
            ) );
            foreach ( $rows as $r ) {
                $out[ (string) $r->summary_month ] = array(
                    'unique_visitors' => (int) $r->unique_visitors,
                    'new_visitors'    => (int) $r->new_visitors,
                );
            }
        }

        // Current (incomplete) month live from raw visits, overriding any rollup row.
        if ( $cur_month >= $from_month && $cur_month <= $to_month && self::tbl_exists( $visits ) ) {
            $month_end = gmdate( 'Y-m-t 23:59:59', (int) strtotime( $cur_month ) );
            $uniq = (int) $wpdb->get_var( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT COUNT(DISTINCT visitor_hash) FROM {$visits}
                 WHERE visited_at BETWEEN %s AND %s AND visitor_hash != 'migrated'",
                $cur_month . ' 00:00:00', $month_end
            ) );
            $new = 0;
            if ( self::tbl_exists( self::visitors_table() ) ) {
                $visitors = self::visitors_table();
                $new = (int) $wpdb->get_var( $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT COUNT(DISTINCT v.visitor_hash) FROM {$visits} v
                     LEFT JOIN {$visitors} vi ON vi.visitor_hash = v.visitor_hash
                     WHERE v.visited_at BETWEEN %s AND %s
                       AND v.visitor_hash != 'migrated'
                       AND YEAR(vi.first_seen)  = YEAR(v.visited_at)
                       AND MONTH(vi.first_seen) = MONTH(v.visited_at)",
                    $cur_month . ' 00:00:00', $month_end
                ) );
            }
            $out[ $cur_month ] = array( 'unique_visitors' => $uniq, 'new_visitors' => $new );
        }

        return $out;
    }

    /**
     * Unique visitor count keyed by "post_id|page_type" for a date range.
     * Returns array<string,int> e.g. ['42|single' => 310, '0|home' => 55]
     */
    public static function get_unique_visitors_by_post_keys( string $from, string $to ): array {
        global $wpdb;
        $visits = self::visits_table();

        $cols   = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`", 0 );
        $has_pt = in_array( 'page_type', $cols, true );
        $pt_select = $has_pt ? 'page_type,' : "'single' AS page_type,";
        $pt_group  = $has_pt ? 'post_id, page_type' : 'post_id';

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT post_id, {$pt_select} COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM {$visits}
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
             GROUP BY {$pt_group}",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        $result = array();
        foreach ( $rows ?: array() as $row ) {
            $result[ $row->post_id . '|' . $row->page_type ] = (int) $row->unique_visitors;
        }
        return $result;
    }

    /**
     * Average time-on-page (seconds) keyed by "post_id|page_type" for a date range.
     * Only rows with a recorded duration are included (NULL / 0 excluded).
     * Returns an empty array if the duration_seconds column does not exist yet.
     *
     * @param  string $from  Start date Y-m-d.
     * @param  string $to    End date Y-m-d.
     * @return array<string,int>  e.g. ['42|single' => 87, '0|home' => 34]
     */
    public static function get_avg_duration_by_post_keys( string $from, string $to ): array {
        global $wpdb;
        $visits = self::visits_table();

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$visits}`", 0 );
        if ( ! in_array( 'duration_seconds', $cols, true ) ) return array();

        $has_pt    = in_array( 'page_type', $cols, true );
        $pt_select = $has_pt ? 'page_type,' : "'single' AS page_type,";
        $pt_group  = $has_pt ? 'post_id, page_type' : 'post_id';

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT post_id, {$pt_select} AVG(duration_seconds) AS avg_duration
             FROM {$visits}
             WHERE visited_at BETWEEN %s AND %s
               AND duration_seconds IS NOT NULL
               AND duration_seconds > 0
               AND visitor_hash != 'migrated'
             GROUP BY {$pt_group}",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        $result = array();
        foreach ( $rows ?: array() as $row ) {
            $result[ $row->post_id . '|' . $row->page_type ] = (int) round( (float) $row->avg_duration );
        }
        return $result;
    }

    /**
     * Daily view totals for a date range — used for chart data.
     * Returns array of objects with summary_date and total_views.
     *
     * Today's data is not yet in the summary table (the cron runs at 1am for
     * the previous day), so we append a live row for today from the visits table
     * if today falls within the requested range.
     */
    public static function get_daily_chart_data( string $from, string $to, string $ref_host = '' ): array {
        global $wpdb;
        $today   = current_time( 'Y-m-d' );
        $summary = self::summary_table();
        $visits  = self::visits_table();

        // When filtering by a referrer host the summary table can't be used
        // (it aggregates across all sources). Query visits directly instead.
        if ( $ref_host !== '' ) {
            $referrers = self::referrers_table();
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT DATE(v.visited_at)             AS summary_date,
                        COUNT(v.id)                    AS total_views,
                        COUNT(DISTINCT v.visitor_hash) AS unique_visitors
                 FROM {$visits} v
                 INNER JOIN {$referrers} r ON v.referrer_id = r.id
                 WHERE v.visited_at BETWEEN %s AND %s
                   AND v.visitor_hash != 'migrated'
                   AND r.referrer_host = %s
                 GROUP BY summary_date
                 ORDER BY summary_date ASC",
                $from . ' 00:00:00',
                $to   . ' 23:59:59',
                $ref_host
            ) );
            return $rows ?: array();
        }

        // Historical rows from the summary table (all completed days)
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT summary_date,
                    SUM(total_views)      AS total_views,
                    SUM(unique_visitors)  AS unique_visitors
             FROM {$summary}
             WHERE summary_date BETWEEN %s AND %s
               AND summary_date < %s
             GROUP BY summary_date
             ORDER BY summary_date ASC",
            $from, $to, $today
        ) ) ?: array();

        // The summary table stores unique_visitors per post, so SUM()ing it across
        // a day double-counts visitors who viewed multiple posts that day. Replace
        // each historical day with an accurate site-wide distinct count from the
        // visits table; days whose raw visits were pruned keep the summary figure.
        if ( $rows ) {
            $uniq_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT DATE(visited_at) AS d, COUNT(DISTINCT visitor_hash) AS uniq
                 FROM {$visits}
                 WHERE visited_at >= %s AND visited_at <= %s AND visited_at < %s
                   AND visitor_hash != 'migrated'
                 GROUP BY DATE(visited_at)",
                $from . ' 00:00:00', $to . ' 23:59:59', $today . ' 00:00:00'
            ) );
            $uniq_map = array();
            foreach ( $uniq_rows as $u ) {
                $uniq_map[ $u->d ] = (int) $u->uniq;
            }
            foreach ( $rows as $r ) {
                if ( isset( $uniq_map[ $r->summary_date ] ) ) {
                    $r->unique_visitors = $uniq_map[ $r->summary_date ];
                }
            }
        }

        // Append today's live count if today is within the range
        if ( $today >= $from && $today <= $to ) {
            $live_views = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(id) FROM {$visits}
                 WHERE DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'",
                $today
            ) );
            $live_unique = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT visitor_hash) FROM {$visits}
                 WHERE DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'",
                $today
            ) );
            // Always add today's row so the chart shows it, even if count is 0
            $rows[] = (object) array(
                'summary_date'    => $today,
                'total_views'     => $live_views,
                'unique_visitors' => $live_unique,
            );
        }

        return $rows;
    }

    /**
     * Daily chart data filtered to a specific set of post IDs.
     * Used by greenorb-all-posts to show traffic for a single post type rather than
     * site-wide totals.
     *
     * @param  string $from      Y-m-d start date.
     * @param  string $to        Y-m-d end date.
     * @param  array  $post_ids  Integer post IDs to include.
     * @return array
     */
    public static function get_daily_chart_data_for_posts( string $from, string $to, array $post_ids ): array {
        if ( empty( $post_ids ) ) return array();
        global $wpdb;
        $today   = current_time( 'Y-m-d' );
        $summary = self::summary_table();
        $visits  = self::visits_table();
        $ids     = implode( ',', array_map( 'intval', $post_ids ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT summary_date,
                    SUM(total_views)     AS total_views,
                    SUM(unique_visitors) AS unique_visitors
             FROM {$summary}
             WHERE summary_date BETWEEN %s AND %s
               AND summary_date < %s
               AND post_id IN ({$ids})
             GROUP BY summary_date
             ORDER BY summary_date ASC",
            $from, $to, $today
        ) ) ?: array();

        // Same per-post over-count fix as get_daily_chart_data(): replace the
        // summed per-post unique_visitors with an accurate distinct count from the
        // visits table, scoped to these posts.
        if ( $rows ) {
            $uniq_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT DATE(visited_at) AS d, COUNT(DISTINCT visitor_hash) AS uniq
                 FROM {$visits}
                 WHERE visited_at >= %s AND visited_at <= %s AND visited_at < %s
                   AND visitor_hash != 'migrated'
                   AND post_id IN ({$ids})
                 GROUP BY DATE(visited_at)",
                $from . ' 00:00:00', $to . ' 23:59:59', $today . ' 00:00:00'
            ) );
            $uniq_map = array();
            foreach ( $uniq_rows as $u ) {
                $uniq_map[ $u->d ] = (int) $u->uniq;
            }
            foreach ( $rows as $r ) {
                if ( isset( $uniq_map[ $r->summary_date ] ) ) {
                    $r->unique_visitors = $uniq_map[ $r->summary_date ];
                }
            }
        }

        if ( $today >= $from && $today <= $to ) {
            $live_views  = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(id) FROM {$visits}
                 WHERE DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'
                   AND post_id IN ({$ids})",
                $today
            ) );
            $live_unique = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT visitor_hash) FROM {$visits}
                 WHERE DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'
                   AND post_id IN ({$ids})",
                $today
            ) );
            $rows[] = (object) array(
                'summary_date'    => $today,
                'total_views'     => $live_views,
                'unique_visitors' => $live_unique,
            );
        }

        return $rows;
    }

    /**
     * Hourly chart data for a single day, filtered to a specific set of post IDs.
     * Used by greenorb-all-posts when the selected period is a single day.
     *
     * @param  string $date      Y-m-d date to query.
     * @param  array  $post_ids  Integer post IDs to include.
     * @return array
     */
    public static function get_hourly_chart_data_for_posts( string $date, array $post_ids ): array {
        if ( empty( $post_ids ) ) return array();
        global $wpdb;
        $visits = self::visits_table();
        $ids    = implode( ',', array_map( 'intval', $post_ids ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(visited_at)             AS hour_of_day,
                    COUNT(id)                    AS total_views,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM {$visits}
             WHERE DATE(visited_at) = %s
               AND visitor_hash != 'migrated'
               AND post_id IN ({$ids})
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $date
        ) );
        return $rows ?: array();
    }

    /**
     * Daily unique visitor counts for the Visitors page chart, filtered by
     * visitor type.  Returns rows with `summary_date` and `total_views`
     * (named so they work directly with GreenOrbStatistics_Chart_Helper::line_chart()).
     *
     * For 'new'       — visitors whose first-ever site visit was on that day.
     * For 'returning' — visitors who had visited the site before that day.
     * For ''          — all unique visitors (no join needed).
     *
     * @param  string $from          Y-m-d start date.
     * @param  string $to            Y-m-d end date.
     * @param  string $visitor_type  'new', 'returning', or '' (all).
     * @return array
     */
    public static function get_daily_visitors_chart( string $from, string $to, string $visitor_type = '', string $ref_host = '' ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $visitors  = self::visitors_table();
        $referrers = self::referrers_table();

        $joins = array();
        if ( $visitor_type === 'new' ) {
            $joins[] = "INNER JOIN {$visitors} vis
                            ON v.visitor_hash = vis.visitor_hash
                           AND DATE(vis.first_seen) = DATE(v.visited_at)";
        } elseif ( $visitor_type === 'returning' ) {
            $joins[] = "INNER JOIN {$visitors} vis
                            ON v.visitor_hash = vis.visitor_hash
                           AND DATE(vis.first_seen) < DATE(v.visited_at)";
        }

        $extra_where = '';
        $args        = array( $from . ' 00:00:00', $to . ' 23:59:59' );
        if ( $ref_host !== '' ) {
            $joins[]    = "INNER JOIN {$referrers} r ON v.referrer_id = r.id";
            $extra_where = ' AND r.referrer_host = %s';
            $args[]      = $ref_host;
        }
        $join_sql = implode( "\n             ", $joins );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(v.visited_at)            AS summary_date,
                    COUNT(DISTINCT v.visitor_hash) AS total_views
             FROM {$visits} v
             {$join_sql}
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
               {$extra_where}
             GROUP BY summary_date
             ORDER BY summary_date ASC",
            ...$args
        ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- JOIN/WHERE built from internal whitelisted branches

        return $rows ?: array();
    }

    /**
     * Referrer breakdown for a date range.
     * Returns top referrer hosts with their view counts.
     */
    public static function get_referrer_breakdown( string $from, string $to, int $limit = 10 ): array {
        global $wpdb;
        $visits   = self::visits_table();
        $referrers = self::referrers_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT r.referrer_host, r.referrer_type,
                    COUNT(v.id)                    AS view_count,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             INNER JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
             GROUP BY r.id
             ORDER BY view_count DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Top external referring PAGES (host + path) for a date range — powers the
     * opt-in "Top Referring Pages" panel. referrer_url stores the path only
     * (query stripped at capture); the host comes from the referrers lookup.
     * Returns objects with referrer_host, referrer_path, view_count.
     *
     * @return \stdClass[]
     */
    public static function get_top_referring_pages( string $from, string $to, int $limit = 25 ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();
        // Column only exists from DB v25; bail cleanly if the upgrade hasn't run.
        if ( ! self::col_exists( $visits, 'referrer_url' ) ) {
            return array();
        }
        $limit = max( 1, min( 200, $limit ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT r.referrer_host          AS referrer_host,
                    v.referrer_url           AS referrer_path,
                    COUNT(v.id)              AS view_count,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             INNER JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
               AND v.referrer_url IS NOT NULL
               AND v.referrer_url <> ''
             GROUP BY v.referrer_id, v.referrer_url
             ORDER BY view_count DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Device breakdown for a date range — read the same way as get_site_totals():
     * the daily summary for completed days, live visit rows for today.
     *
     * It used to count raw visit rows only. Raw rows are pruned after the
     * retention period (as short as 7 days) while the summary is kept forever,
     * so for any range reaching back past retention the views total and the
     * device split disagreed: a monthly email on a short-retention site could
     * report real views alongside 0% / 0% / 0% devices, and the Devices page's
     * doughnut (raw) could contradict its own mobile-share card (summary).
     *
     * The summary stores desktop_views and mobile_views; tablet is the
     * remainder. That is exact, because every real visit row carries one of
     * the three device types (Device_Detector never returns anything else) and
     * the summary counts the same rows (visitor_hash != 'migrated').
     *
     * @return list<object{device_type: string, view_count: int}> Largest first;
     *         device types with no views are left out, as before.
     */
    public static function get_device_breakdown( string $from, string $to ): array {
        global $wpdb;
        $today     = current_time( 'Y-m-d' );
        $yesterday = ( new DateTimeImmutable( $today ) )->modify( '-1 day' )->format( 'Y-m-d' );
        $counts    = array( 'desktop' => 0, 'mobile' => 0, 'tablet' => 0 );

        // ── Completed days: the daily summary ─────────────────────────────
        if ( $from <= $yesterday ) {
            $hist = $wpdb->get_row( $wpdb->prepare(
                "SELECT
                    COALESCE( SUM(total_views),   0 ) AS total_views,
                    COALESCE( SUM(desktop_views), 0 ) AS desktop_views,
                    COALESCE( SUM(mobile_views),  0 ) AS mobile_views
                 FROM " . self::summary_table() . "
                 WHERE summary_date BETWEEN %s AND %s",
                $from, min( $to, $yesterday )
            ) );
            if ( $hist ) {
                $counts['desktop'] += (int) $hist->desktop_views;
                $counts['mobile']  += (int) $hist->mobile_views;
                $counts['tablet']  += max( 0, (int) $hist->total_views - (int) $hist->desktop_views - (int) $hist->mobile_views );
            }
        }

        // ── Today: live visit rows ────────────────────────────────────────
        if ( $today >= $from && $today <= $to ) {
            $live = $wpdb->get_results( $wpdb->prepare(
                "SELECT device_type, COUNT(id) AS view_count
                 FROM " . self::visits_table() . "
                 WHERE visited_at BETWEEN %s AND %s
                   AND visitor_hash != 'migrated'
                 GROUP BY device_type",
                $today . ' 00:00:00', $today . ' 23:59:59'
            ) );
            foreach ( (array) $live as $row ) {
                $type            = (string) $row->device_type;
                $counts[ $type ] = ( $counts[ $type ] ?? 0 ) + (int) $row->view_count;
            }
        }

        $counts = array_filter( $counts );
        arsort( $counts );
        $rows = array();
        foreach ( $counts as $type => $views ) {
            $rows[] = (object) array( 'device_type' => (string) $type, 'view_count' => (int) $views );
        }
        return $rows;
    }

    /**
     * Rebuild the summary table for a given date.
     * Called by the daily cron — aggregates yesterday's raw visits.
     */
    public static function rebuild_summary_for_date( string $date ) {
        global $wpdb;
        $visits   = self::visits_table();
        $visitors = self::visitors_table();
        $summary  = self::summary_table();

        $from = $date . ' 00:00:00';
        $to   = $date . ' 23:59:59';

        // Detect which optional columns exist so the query degrades gracefully
        // on sites that haven't run the v18 migration yet.
        $visit_cols    = $wpdb->get_col( "SHOW COLUMNS FROM {$visits}", 0 );
        $summary_cols  = $wpdb->get_col( "SHOW COLUMNS FROM {$summary}", 0 );
        $has_page_type = in_array( 'page_type',    $visit_cols,   true );
        $has_new_vis   = in_array( 'new_visitors',  $summary_cols, true );
        $has_direct    = in_array( 'direct_views',  $summary_cols, true );
        $has_desktop   = in_array( 'desktop_views', $summary_cols, true );

        $group_col  = $has_page_type ? 'v.post_id, v.page_type' : 'v.post_id';
        $select_col = $has_page_type ? "v.page_type," : "'single' AS page_type,";

        // Build optional SELECT expressions
        $new_vis_sel  = $has_new_vis
            ? "COUNT(DISTINCT CASE WHEN vi.first_seen BETWEEN %s AND %s THEN v.visitor_hash END) AS new_visitors,"
            : "0 AS new_visitors,";
        $direct_sel   = $has_direct
            ? "SUM(CASE WHEN v.referrer_id IS NULL THEN 1 ELSE 0 END) AS direct_views,"
            : "0 AS direct_views,";
        $desktop_sel  = $has_desktop
            ? "SUM(CASE WHEN v.device_type = 'desktop' THEN 1 ELSE 0 END) AS desktop_views,"
            : "0 AS desktop_views,";

        // Prepare args — new_visitors expr needs $from/$to dates if used
        $args = $has_new_vis ? array( $from, $to, $from, $to ) : array( $from, $to );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                v.post_id,
                {$select_col}
                COUNT(v.id)                                               AS total_views,
                COUNT(DISTINCT v.visitor_hash)                            AS unique_visitors,
                {$new_vis_sel}
                SUM(CASE WHEN v.referrer_id IS NOT NULL THEN 1 ELSE 0 END) AS referrer_views,
                {$direct_sel}
                SUM(CASE WHEN v.device_type = 'mobile'  THEN 1 ELSE 0 END) AS mobile_views,
                {$desktop_sel}
                0 AS _pad
             FROM {$visits} v
             LEFT JOIN {$visitors} vi ON vi.visitor_hash = v.visitor_hash
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
             GROUP BY {$group_col}",
            ...$args
        ) );

        $summary_has_pt = in_array( 'page_type', $summary_cols, true );

        foreach ( $rows as $row ) {
            $cols_list = $summary_has_pt
                ? '(post_id, page_type, summary_date, total_views, unique_visitors, new_visitors, referrer_views, direct_views, mobile_views, desktop_views)'
                : '(post_id, summary_date, total_views, unique_visitors, new_visitors, referrer_views, direct_views, mobile_views, desktop_views)';
            $placeholders = $summary_has_pt
                ? '(%d, %s, %s, %d, %d, %d, %d, %d, %d, %d)'
                : '(%d, %s, %d, %d, %d, %d, %d, %d, %d)';
            $update_clause = "total_views     = VALUES(total_views),
                        unique_visitors = VALUES(unique_visitors),
                        new_visitors    = VALUES(new_visitors),
                        referrer_views  = VALUES(referrer_views),
                        direct_views    = VALUES(direct_views),
                        mobile_views    = VALUES(mobile_views),
                        desktop_views   = VALUES(desktop_views)";

            if ( $summary_has_pt ) {
                $wpdb->query( $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "INSERT INTO {$summary} {$cols_list} VALUES {$placeholders}
                     ON DUPLICATE KEY UPDATE {$update_clause}",
                    $row->post_id, $row->page_type, $date,
                    $row->total_views, $row->unique_visitors, $row->new_visitors,
                    $row->referrer_views, $row->direct_views,
                    $row->mobile_views, $row->desktop_views
                ) );
            } else {
                $wpdb->query( $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "INSERT INTO {$summary} {$cols_list} VALUES {$placeholders}
                     ON DUPLICATE KEY UPDATE {$update_clause}",
                    $row->post_id, $date,
                    $row->total_views, $row->unique_visitors, $row->new_visitors,
                    $row->referrer_views, $row->direct_views,
                    $row->mobile_views, $row->desktop_views
                ) );
            }
        }
    }

    /**
     * Backfill the sessions table from existing visit data.
     *
     * Runs once on upgrade (guarded by the greenorb_statistics_sessions_backfilled option).
     * Groups existing visit rows by visitor + 30-minute idle gaps, then writes
     * one session row per group.  Processes visitors in batches of 200 to keep
     * peak memory low on sites with large visit histories.
     *
     * Historical sessions are all marked is_closed = 1, ended_at = last_seen_at.
     * is_bounce is set correctly based on page_count.
     *
     * Safe to re-run — uses INSERT IGNORE against the UNIQUE KEY uq_token.
     */
    public static function backfill_sessions(): void {
        global $wpdb;

        if ( get_option( 'greenorb_statistics_sessions_backfilled' ) ) {
            return;
        }

        $sessions_tbl = self::sessions_table();
        $visits_tbl   = self::visits_table();

        // Bail early if sessions table doesn't exist yet.
        if ( ! $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $sessions_tbl ) ) ) {
            return;
        }

        $cooldown = defined( 'GREENORB_STATISTICS_COOLDOWN' ) ? (int) GREENORB_STATISTICS_COOLDOWN : 1800;
        $batch    = 200;
        $offset   = 0;

        do {
            $hashes = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT visitor_hash
                 FROM {$visits_tbl}
                 WHERE visitor_hash != 'migrated'
                 ORDER BY visitor_hash
                 LIMIT %d OFFSET %d",
                $batch, $offset
            ) );

            foreach ( $hashes as $hash ) {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT id, session_id, visited_at, requested_url,
                            referrer_id, device_type, browser, os_name,
                            country_code, utm_source, utm_medium, utm_campaign
                     FROM {$visits_tbl}
                     WHERE visitor_hash = %s
                       AND visitor_hash != 'migrated'
                     ORDER BY visited_at ASC",
                    $hash
                ) );

                if ( empty( $rows ) ) {
                    continue;
                }

                // Group visits into sessions by 30-min idle gaps.
                $groups  = array();
                $current = null;

                foreach ( $rows as $row ) {
                    $ts = strtotime( $row->visited_at );

                    if ( $current === null || ( $ts - $current['last_ts'] ) > $cooldown ) {
                        if ( $current !== null ) {
                            $groups[] = $current;
                        }
                        // Prefer the existing session_id token; generate one if empty.
                        $token = ( ! empty( $row->session_id ) )
                            ? $row->session_id
                            : substr( md5( $hash . $row->visited_at . wp_rand() ), 0, 32 );

                        $current = array(
                            'token'        => $token,
                            'visit_ids'    => array( (int) $row->id ),
                            'started_at'   => $row->visited_at,
                            'last_ts'      => $ts,
                            'last_time'    => $row->visited_at,
                            'page_count'   => 1,
                            'entry_url'    => $row->requested_url,
                            'exit_url'     => $row->requested_url,
                            'referrer_id'  => $row->referrer_id,
                            'device_type'  => $row->device_type,
                            'browser'      => $row->browser,
                            'os_name'      => $row->os_name,
                            'country_code' => $row->country_code,
                            'utm_source'   => $row->utm_source,
                            'utm_medium'   => $row->utm_medium,
                            'utm_campaign' => $row->utm_campaign,
                        );
                    } else {
                        $current['last_ts']    = $ts;
                        $current['last_time']  = $row->visited_at;
                        $current['exit_url']   = $row->requested_url;
                        $current['page_count'] += 1;
                        $current['visit_ids'][] = (int) $row->id;
                    }
                }
                if ( $current !== null ) {
                    $groups[] = $current;
                }

                // INSERT each session group — IGNORE prevents duplicate-token errors
                // if the migration is run more than once.
                foreach ( $groups as $g ) {
                    $wpdb->query( $wpdb->prepare(
                        "INSERT IGNORE INTO {$sessions_tbl}
                            (session_token, visitor_hash, started_at, last_seen_at,
                             ended_at, page_count, entry_url, exit_url, referrer_id,
                             device_type, browser, os_name, country_code,
                             utm_source, utm_medium, utm_campaign, is_bounce, is_closed)
                         VALUES (%s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %d, 1)",
                        $g['token'],
                        $hash,
                        $g['started_at'],
                        $g['last_time'],
                        $g['last_time'],  // ended_at = last_seen_at for historical sessions
                        $g['page_count'],
                        $g['entry_url'],
                        $g['exit_url'],
                        $g['referrer_id'],
                        $g['device_type'],
                        $g['browser'],
                        $g['os_name'],
                        $g['country_code'],
                        $g['utm_source'],
                        $g['utm_medium'],
                        $g['utm_campaign'],
                        $g['page_count'] === 1 ? 1 : 0
                    ) );

                    // Link any session-less visits in this group back to the
                    // session token so the sessions table reconciles with the
                    // visit-derived reports (Journeys, Entry/Exit, drill-downs).
                    // Only fills empty session_id — never overwrites a live token.
                    // visit_ids are cast to int, so the IN() list is injection-safe.
                    if ( ! empty( $g['visit_ids'] ) ) {
                        $ids_in = implode( ',', array_map( 'intval', $g['visit_ids'] ) );
                        $wpdb->query( $wpdb->prepare(
                            "UPDATE {$visits_tbl}
                                SET session_id = %s
                              WHERE id IN ({$ids_in})
                                AND ( session_id = '' OR session_id IS NULL )",
                            $g['token']
                        ) );
                    }
                }
            }

            $offset += $batch;
        } while ( count( $hashes ) === $batch );

        update_option( 'greenorb_statistics_sessions_backfilled', GREENORB_STATISTICS_DB_VERSION );

        // Also propagate beacon data from visits up to sessions so that
        // single-page human bounces get last_seen_at > started_at.
        self::backfill_session_last_seen();
    }

    /**
     * Propagate visits.last_active_at up to sessions.last_seen_at.
     *
     * visits.last_active_at is written by the JS duration beacon (sendBeacon on
     * pagehide + 30-s heartbeat).  backfill_sessions() sets last_seen_at from
     * visited_at timestamps, so backfilled single-page sessions (all bounces)
     * start with last_seen_at = started_at and get incorrectly stripped by the
     * "AND last_seen_at > started_at" bot filter.
     *
     * This fix copies MAX(last_active_at) from the visits of each session into
     * sessions.last_seen_at so the bot filter works correctly on historical data:
     *
     *   Human bounce (beacon fired)  → last_active_at > visited_at
     *                                → sessions.last_seen_at > started_at  ✓
     *   Bot session (no JS executed) → last_active_at IS NULL
     *                                → excluded from JOIN, unchanged         ✓
     *
     * Idempotent — only ever advances last_seen_at, never goes back.
     */
    public static function backfill_session_last_seen(): void {
        global $wpdb;
        $sessions_tbl = self::sessions_table();
        $visits_tbl   = self::visits_table();

        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl ) ) ) {
            return;
        }

        $wpdb->query(
            "UPDATE {$sessions_tbl} s
             INNER JOIN (
                 SELECT   session_id,
                          MAX(last_active_at) AS max_active
                 FROM     {$visits_tbl}
                 WHERE    last_active_at IS NOT NULL
                 GROUP BY session_id
             ) v ON v.session_id = s.session_token
             SET   s.last_seen_at = v.max_active
             WHERE v.max_active > s.last_seen_at"
        );
    }

    /**
     * Prune raw visits older than $days days and clean up all dependent tables.
     *
     * MAINTENANCE CHECKLIST — every table that references visit_id or stores
     * time-series data must appear here.  Current coverage:
     *
     *   greenorb_statistics_visits           ← primary prune (raw log)
     *   greenorb_statistics_visitors         ← prune stale visitor hash records
     *   greenorb_statistics_sessions         ← prune closed sessions older than retention window
     *   greenorb_statistics_events           ← orphan sweep (parent visit pruned)
     *   greenorb_statistics_goal_conversions ← orphan sweep (parent visit pruned)
     *   greenorb_statistics_web_vitals       ← orphan sweep (parent visit pruned)
     *
     * Not pruned (by design):
     *   greenorb_statistics_summary      — kept indefinitely; this IS the long-term record
     *   greenorb_statistics_woo_summary  — daily revenue rollup; kept indefinitely so
     *                             year-on-year sales survive raw-order pruning
     *   greenorb_statistics_visitor_summary — monthly unique-visitor rollup; kept
     *                             indefinitely so year-on-year visitor counts
     *                             survive raw-visit pruning
     *   greenorb_statistics_exclusions   — filtered-traffic daily counts; aggregate
     *                             only (no PII), one row per day per reason
     *   greenorb_statistics_referrers    — low-volume permanent lookup table
     *   greenorb_statistics_goals        — goal definitions, not data rows
     *   greenorb_statistics_annotations  — user-created markers, intentionally permanent
     */
    public static function prune_old_visits( int $days = 365 ) {
        global $wpdb;
        $visits = self::visits_table();

        // All deletes run in capped batches (see delete_in_batches) so a large
        // backlog — e.g. the first prune after lowering retention, or a busy site
        // whose cron lapsed — can't lock the table or blow past a shared host's
        // query-timeout / InnoDB undo-log limits. Any remainder is cleaned up on
        // the next scheduled prune.

        // ── 1. Prune raw visit rows ──────────────────────────────────────
        self::delete_in_batches(
            $visits,
            "visited_at < DATE_SUB(%s, INTERVAL %d DAY) AND visitor_hash != 'migrated'",
            array( current_time( 'mysql' ), $days )
        );

        // ── 2. Prune stale visitor hash records ──────────────────────────
        // Visitors not seen within the retention window serve no purpose and
        // accumulate indefinitely without this sweep.
        $visitors = self::visitors_table();
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $visitors ) ) ) {
            self::delete_in_batches(
                $visitors,
                "last_seen < DATE_SUB(%s, INTERVAL %d DAY)",
                array( current_time( 'mysql' ), $days )
            );
        }

        // ── 3. Prune old sessions ────────────────────────────────────────
        // Only closed sessions are pruned; open sessions are never touched here.
        $sessions_tbl = self::sessions_table();
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $sessions_tbl ) ) ) {
            self::delete_in_batches(
                $sessions_tbl,
                "is_closed = 1 AND started_at < DATE_SUB(%s, INTERVAL %d DAY)",
                array( current_time( 'mysql' ), $days )
            );
        }

        // ── Helper: orphan sweep via LEFT JOIN ───────────────────────────
        // MySQL doesn't support ON DELETE CASCADE reliably across all WordPress
        // hosts, so we sweep child-table rows whose parent visit no longer exists.

        // ── 4. Events (orphan sweep: parent visit pruned) ────────────────
        // Single-table NOT EXISTS so it can take a LIMIT and run in batches
        // (multi-table DELETE … LEFT JOIN does not support LIMIT).
        $events = self::events_table();
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $events ) ) ) {
            self::delete_in_batches(
                $events,
                "NOT EXISTS (SELECT 1 FROM {$visits} v WHERE v.id = {$events}.visit_id)"
            );
        }

        // ── 5. Goal conversions (orphan sweep) ───────────────────────────
        // Orphaned conversion rows (parent visit pruned) are swept. Conversion
        // records whose visit still exists are kept regardless of age — goal
        // completion history is intentionally long-lived.
        $goal_convs = self::goal_convs_table();
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $goal_convs ) ) ) {
            self::delete_in_batches(
                $goal_convs,
                "NOT EXISTS (SELECT 1 FROM {$visits} v WHERE v.id = {$goal_convs}.visit_id)"
            );
        }

        // ── 6. Web Vitals (orphan sweep) ─────────────────────────────────
        $web_vitals = self::web_vitals_table();
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $web_vitals ) ) ) {
            self::delete_in_batches(
                $web_vitals,
                "NOT EXISTS (SELECT 1 FROM {$visits} v WHERE v.id = {$web_vitals}.visit_id)"
            );
        }

        // ── 7. WooCommerce funnel events ─────────────────────────────────
        // Cart / checkout events are time-series data; prune with the same
        // retention window as visits so the funnel report stays consistent.
        $woo_events_tbl = self::woo_events_table();
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $woo_events_tbl ) ) ) {
            self::delete_in_batches(
                $woo_events_tbl,
                "occurred_at < DATE_SUB(%s, INTERVAL %d DAY)",
                array( current_time( 'mysql' ), $days )
            );
        }

        // ── 8. WooCommerce orders + line items ───────────────────────────
        // Order snapshots pruned by ordered_at; items orphan-swept afterward.
        // Orders are kept deliberately — revenue history is valuable — but the
        // window is the same as visits so attribution data stays in sync.
        $woo_orders_tbl = self::woo_orders_table();
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $woo_orders_tbl ) ) ) {
            self::delete_in_batches(
                $woo_orders_tbl,
                "ordered_at < DATE_SUB(%s, INTERVAL %d DAY)",
                array( current_time( 'mysql' ), $days )
            );

            $woo_items_tbl = self::woo_order_items_table();
            if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $woo_items_tbl ) ) ) {
                self::delete_in_batches(
                    $woo_items_tbl,
                    "NOT EXISTS (SELECT 1 FROM {$woo_orders_tbl} o WHERE o.order_id = {$woo_items_tbl}.order_id)"
                );
            }
        }
    }

    /**
     * Delete rows matching a WHERE clause in capped batches, so pruning a large
     * backlog can't lock the table or exceed a shared host's query timeout /
     * InnoDB undo-log limits. Stops at the last (partial) batch, a soft per-table
     * time budget, or a hard pass cap — any remainder is cleaned up next prune.
     *
     * @param  string $table      Table name from an internal *_table() accessor.
     * @param  string $where_sql  WHERE condition (may contain %d/%s placeholders).
     * @param  array  $where_args Values for those placeholders (LIMIT appended internally).
     * @param  int    $batch      Rows per pass.
     * @return int                Total rows deleted.
     */
    private static function delete_in_batches( string $table, string $where_sql, array $where_args = array(), int $batch = 5000 ): int {
        global $wpdb;
        $total    = 0;
        $passes   = 0;
        $deadline = microtime( true ) + 20.0; // soft per-table time budget (seconds)
        do {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table/$where_sql are internal fixed templates; user values are prepared
            $deleted = $wpdb->query( $wpdb->prepare(
                "DELETE FROM {$table} WHERE {$where_sql} LIMIT %d",
                ...array_merge( $where_args, array( $batch ) )
            ) );
            if ( $deleted === false ) {
                break;
            }
            $total += (int) $deleted;
            $passes++;
        } while ( (int) $deleted === $batch && $passes < 100 && microtime( true ) < $deadline );
        return $total;
    }

    /**
     * Delete ALL plugin data — called on uninstall.
     *
     * MAINTENANCE CHECKLIST — when adding a new table, add it here too:
     *   1. install()          — CREATE TABLE
     *   2. prune_old_visits() — prune / orphan-sweep
     *   3. uninstall()        — DROP TABLE  ← you are here
     *
     * Current table list (17 tables, drop in reverse-dependency order):
     *   greenorb_statistics_exclusions        — filtered-traffic daily counts (standalone)
     *   greenorb_statistics_visitor_summary   — monthly unique-visitor rollup (standalone)
     *   greenorb_statistics_woo_summary       — daily revenue rollup (standalone, no children)
     *   greenorb_statistics_woo_order_items   — child of woo_orders
     *   greenorb_statistics_woo_order_coupons — child of woo_orders
     *   greenorb_statistics_woo_orders        — WooCommerce order attribution snapshots
     *   greenorb_statistics_woo_events        — WooCommerce funnel events
     *   greenorb_statistics_web_vitals        — child of visits
     *   greenorb_statistics_annotations       — standalone markers (drop last of children)
     *   greenorb_statistics_goal_conversions  — child of goals + visits
     *   greenorb_statistics_goals             — parent of goal_conversions
     *   greenorb_statistics_events            — child of visits
     *   greenorb_statistics_sessions          — child of visits (session groups)
     *   greenorb_statistics_summary           — aggregated from visits
     *   greenorb_statistics_visits            — core fact table
     *   greenorb_statistics_visitors          — parent of visits
     *   greenorb_statistics_referrers         — lookup table
     */
    public static function uninstall() {
        global $wpdb;
        // Drop in reverse-dependency order so FK-adjacent engines don't complain.
        foreach ( array(
            self::exclusions_table(),
            self::visitor_summary_table(),
            self::woo_summary_table(),
            self::woo_order_items_table(),
            self::woo_order_coupons_table(),
            self::woo_orders_table(),
            self::woo_events_table(),
            self::web_vitals_table(),
            self::annotations_table(),
            self::goal_convs_table(),
            self::goals_table(),
            self::events_table(),
            self::sessions_table(),
            self::summary_table(),
            self::visits_table(),
            self::visitors_table(),
            self::referrers_table(),
        ) as $table ) {
            $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
        }
        // Remove all plugin options
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'greenorb_statistics_%'" );
    }

    // ── Phase 2 query methods ───────────────────────────────────────────────

    /**
     * Browser breakdown for a date range.
     */
    public static function get_browser_breakdown( string $from, string $to ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT browser, COUNT(id) AS view_count
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
             GROUP BY browser
             ORDER BY view_count DESC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return $rows ?: array();
    }

    /**
     * OS breakdown for a date range.
     */
    public static function get_os_breakdown( string $from, string $to ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT os_name, COUNT(id) AS view_count
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
               AND os_name IS NOT NULL
             GROUP BY os_name
             ORDER BY view_count DESC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return $rows ?: array();
    }

    /**
     * Daily referrer view counts for the referrers trend chart.
     *
     * Appends today's live referrer count from the visits table so the trend
     * chart is never missing the current day (the summary cron runs at 1am).
     */
    public static function get_referrer_trend( string $from, string $to ): array {
        global $wpdb;
        $today   = current_time( 'Y-m-d' );
        $summary = self::summary_table();
        $visits  = self::visits_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT summary_date, SUM(referrer_views) AS referrer_views
             FROM {$summary}
             WHERE summary_date BETWEEN %s AND %s
               AND summary_date < %s
             GROUP BY summary_date
             ORDER BY summary_date ASC",
            $from, $to, $today
        ) ) ?: array();

        // Append today's live referrer count if today is within the range
        if ( $today >= $from && $today <= $to ) {
            $live = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(id) FROM {$visits}
                 WHERE DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'
                   AND referrer_id IS NOT NULL",
                $today
            ) );
            $rows[] = (object) array(
                'summary_date'  => $today,
                'referrer_views' => $live,
            );
        }

        return $rows;
    }

    /**
     * Daily referral views broken down by referrer type (search / ai / social / other).
     * Returns one row per (date, type) combination, suitable for building a multi-series
     * stacked area chart. Queries the visits table directly so today's live data is
     * always included without a separate live-count step.
     *
     * @return array  Objects with: summary_date (Y-m-d), referrer_type, view_count
     */
    public static function get_daily_referrer_type_data( string $from, string $to ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(v.visited_at)  AS summary_date,
                    r.referrer_type,
                    COUNT(v.id)         AS view_count
             FROM {$visits} v
             INNER JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
             GROUP BY DATE(v.visited_at), r.referrer_type
             ORDER BY summary_date ASC, r.referrer_type ASC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        return $rows ?: array();
    }

    /**
     * Referral views per hour and channel type for one day. The hourly
     * counterpart of get_daily_referrer_type_data(), used when the report
     * covers a single day.
     *
     * @return object[]  Objects with: hour_of_day, referrer_type, view_count
     */
    public static function get_hourly_referrer_type_data( string $date ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(v.visited_at)  AS hour_of_day,
                    r.referrer_type,
                    COUNT(v.id)         AS view_count
             FROM {$visits} v
             INNER JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
             GROUP BY hour_of_day, r.referrer_type
             ORDER BY hour_of_day ASC, r.referrer_type ASC",
            $date . ' 00:00:00', $date . ' 23:59:59'
        ) );

        return $rows ?: array();
    }

    /**
     * Search engine breakdown — views per named engine for a date range.
     * Only returns rows with a non-empty search_engine_name.
     * Results are sorted by view count descending.
     *
     * @return array  Objects with: search_engine_name, view_count, unique_visitors
     */
    public static function get_search_engine_breakdown( string $from, string $to ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        // Guard: return empty if the column hasn't been added yet.
        // The upgrade runs at plugins_loaded priority 5; queries run later,
        // so this should never fire in normal operation — but is a safety net
        // for edge cases where the ALTER TABLE hasn't completed yet.
        static $col_checked = null;
        if ( $col_checked === null ) {
            $cols        = $wpdb->get_col( "SHOW COLUMNS FROM `{$referrers}`" ); // phpcs:ignore
            $col_checked = in_array( 'search_engine_name', $cols, true );
        }
        if ( ! $col_checked ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT r.search_engine_name,
                    COUNT(v.id)                    AS view_count,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             INNER JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
               AND r.referrer_type = 'search'
               AND r.search_engine_name != ''
             GROUP BY r.search_engine_name
             ORDER BY view_count DESC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        return $rows ?: array();
    }

    /**
     * Referrer views grouped by type (search / social / other).
     */
    public static function get_referrer_by_type( string $from, string $to ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT r.referrer_type, COUNT(v.id) AS view_count
             FROM {$visits} v
             INNER JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
             GROUP BY r.referrer_type
             ORDER BY view_count DESC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return $rows ?: array();
    }

    /**
     * Daily view totals for a specific post — for the per-post detail chart.
     *
     * Appends today's live counts from the visits table so the chart is never
     * missing the current day (the summary cron runs at 1am).
     */
    public static function get_post_daily_chart( int $post_id, string $from, string $to ): array {
        global $wpdb;
        $today   = current_time( 'Y-m-d' );
        $summary = self::summary_table();
        $visits  = self::visits_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT summary_date, total_views, unique_visitors
             FROM {$summary}
             WHERE post_id = %d
               AND summary_date BETWEEN %s AND %s
               AND summary_date < %s
             ORDER BY summary_date ASC",
            $post_id, $from, $to, $today
        ) ) ?: array();

        // Append today's live counts if today is within the requested range
        if ( $today >= $from && $today <= $to ) {
            $live_views = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(id) FROM {$visits}
                 WHERE post_id = %d
                   AND DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'",
                $post_id, $today
            ) );
            $live_unique = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT visitor_hash) FROM {$visits}
                 WHERE post_id = %d
                   AND DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'",
                $post_id, $today
            ) );
            $rows[] = (object) array(
                'summary_date'    => $today,
                'total_views'     => $live_views,
                'unique_visitors' => $live_unique,
            );
        }

        return $rows;
    }

    /**
     * All-time total views for a specific non-singular page_type.
     * Used by the archive detail page so it doesn't accidentally sum all post_id=0 rows.
     */
    public static function get_total_views_for_archive( string $page_type ): int {
        global $wpdb;
        $today = current_time( 'Y-m-d' );

        $historical = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE( SUM(total_views), 0 )
             FROM " . self::summary_table() . "
             WHERE post_id = 0
               AND page_type = %s
               AND summary_date < %s",
            $page_type, $today
        ) );

        $live = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(id)
             FROM " . self::visits_table() . "
             WHERE page_type = %s
               AND DATE(visited_at) = %s
               AND visitor_hash != 'migrated'",
            $page_type, $today
        ) );

        return $historical + $live;
    }

    /**
     * Views for a specific non-singular page_type within a date range.
     */
    public static function get_views_for_range_archive( string $page_type, string $from, string $to ): int {
        global $wpdb;
        $today   = current_time( 'Y-m-d' );
        $hist_to = min( $to, gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) ) );

        $historical = 0;
        if ( $from <= $hist_to ) {
            $historical = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE( SUM(total_views), 0 )
                 FROM " . self::summary_table() . "
                 WHERE post_id = 0
                   AND page_type = %s
                   AND summary_date BETWEEN %s AND %s",
                $page_type, $from, $hist_to
            ) );
        }

        $live = 0;
        if ( $today >= $from && $today <= $to ) {
            $live = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(id)
                 FROM " . self::visits_table() . "
                 WHERE page_type = %s
                   AND DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'",
                $page_type, $today
            ) );
        }

        return $historical + $live;
    }

    /**
     * Daily chart data for a specific non-singular page type (archive, home, etc.).
     *
     * Unlike get_post_daily_chart() which filters by post_id, this method filters
     * by page_type so CPT archive and taxonomy archive detail pages show only their
     * own traffic instead of the blurred aggregate of all post_id=0 rows.
     *
     * @param  string $page_type  e.g. 'archive_posttype_track', 'home', 'search'
     * @param  string $from       Y-m-d inclusive start
     * @param  string $to         Y-m-d inclusive end
     * @return array  Rows with summary_date, total_views, unique_visitors
     */
    public static function get_archive_daily_chart( string $page_type, string $from, string $to ): array {
        global $wpdb;
        $today   = current_time( 'Y-m-d' );
        $summary = self::summary_table();
        $visits  = self::visits_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT summary_date, total_views, unique_visitors
             FROM {$summary}
             WHERE post_id = 0
               AND page_type = %s
               AND summary_date BETWEEN %s AND %s
               AND summary_date < %s
             ORDER BY summary_date ASC",
            $page_type, $from, $to, $today
        ) ) ?: array();

        // Append today's live counts if today is within the requested range
        if ( $today >= $from && $today <= $to ) {
            $live_views = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(id) FROM {$visits}
                 WHERE page_type = %s
                   AND DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'",
                $page_type, $today
            ) );
            $live_unique = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT visitor_hash) FROM {$visits}
                 WHERE page_type = %s
                   AND DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'",
                $page_type, $today
            ) );
            $rows[] = (object) array(
                'summary_date'    => $today,
                'total_views'     => $live_views,
                'unique_visitors' => $live_unique,
            );
        }

        return $rows;
    }

    /**
     * Site-wide unique visitor count for a date range.
     */
    public static function get_total_unique_visitors( string $from, string $to ): int {
        global $wpdb;
        $count = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT visitor_hash)
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return (int) $count;
    }

    /**
     * New vs returning visitor split for a date range.
     *
     * Counts DISTINCT visitors (not visit rows) to avoid inflating the numbers
     * when a single person views multiple pages in one session.
     *
     * HOW NEW vs RETURNING WORKS:
     * A visitor is "returning" if EITHER:
     *   1. Their first_seen predates the range start (they existed before), OR
     *   2. They visited on more than one distinct day within the range (they came back).
     * A visitor is "new" only if their first_seen is within the range AND they
     * visited on just one day. This ensures that repeat visitors are always
     * recognised as returning, even within a wide date range.
     */
    public static function get_new_vs_returning( string $from, string $to ): object {
        global $wpdb;
        $visits   = self::visits_table();
        $visitors = self::visitors_table();

        // Sub-query computes per-visitor stats, outer query classifies.
        $row = $wpdb->get_row( $wpdb->prepare(
            // LEFT JOIN + (first_seen IS NULL) handling keeps this consistent with
            // get_visitors_list()/count_visitors_list(): a visitor with visit rows
            // but no visitors-table row (orphan) has NULL first_seen and is treated
            // as "new". This guarantees new + returning == the distinct-visitor total.
            "SELECT
                SUM( CASE WHEN ( first_seen >= %s OR first_seen IS NULL ) AND days_active = 1 THEN 1 ELSE 0 END ) AS new_visitors,
                SUM( CASE WHEN first_seen <  %s OR  days_active > 1 THEN 1 ELSE 0 END ) AS returning_visitors
             FROM (
                SELECT
                    v.visitor_hash,
                    vis.first_seen,
                    COUNT( DISTINCT DATE(v.visited_at) ) AS days_active
                FROM {$visits} v
                LEFT JOIN {$visitors} vis ON v.visitor_hash = vis.visitor_hash
                WHERE v.visited_at BETWEEN %s AND %s
                  AND v.visitor_hash != 'migrated'
                GROUP BY v.visitor_hash
             ) sub",
            $from . ' 00:00:00', $from . ' 00:00:00',
            $from . ' 00:00:00', $to   . ' 23:59:59'
        ) );
        return $row ?: (object) array( 'new_visitors' => 0, 'returning_visitors' => 0 );
    }

    /**
     * Views grouped by hour of day (0–23).
     */
    /**
     * Hourly views AND unique visitors for a single calendar day.
     *
     * Used by the "Today" mode of the main line chart so the x-axis shows
     * hours (0–23) instead of calendar dates. Returns 0–24 rows; missing hours
     * are filled in by the chart builder.
     *
     * @param  string $date  'Y-m-d' — the day to query (typically today).
     * @return array  Rows with hour_of_day (int), total_views (int), unique_visitors (int).
     */
    public static function get_hourly_chart_data( string $date, string $ref_host = '' ): array {
        global $wpdb;
        $visits = self::visits_table();

        if ( $ref_host !== '' ) {
            $referrers = self::referrers_table();
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT HOUR(v.visited_at)             AS hour_of_day,
                        COUNT(v.id)                    AS total_views,
                        COUNT(DISTINCT v.visitor_hash) AS unique_visitors
                 FROM {$visits} v
                 INNER JOIN {$referrers} r ON v.referrer_id = r.id
                 WHERE DATE(v.visited_at) = %s
                   AND v.visitor_hash != 'migrated'
                   AND r.referrer_host = %s
                 GROUP BY hour_of_day
                 ORDER BY hour_of_day ASC",
                $date, $ref_host
            ) );
            return $rows ?: array();
        }

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(visited_at)          AS hour_of_day,
                    COUNT(id)                 AS total_views,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM {$visits}
             WHERE DATE(visited_at) = %s
               AND visitor_hash != 'migrated'
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $date
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly unique visitor counts for a single day, optionally filtered by
     * visitor type.  Returns rows with `hour_of_day` and `unique_visitors`.
     *
     * For 'new'       — visitors whose first-ever visit was on this date.
     * For 'returning' — visitors who had visited the site before this date.
     * For ''          — all unique visitors (equivalent to get_hourly_chart_data).
     *
     * @param  string $date          Y-m-d date to query.
     * @param  string $visitor_type  'new', 'returning', or ''.
     * @return array
     */
    public static function get_hourly_visitors_chart( string $date, string $visitor_type = '', string $ref_host = '' ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $visitors  = self::visitors_table();
        $referrers = self::referrers_table();

        $joins = array();
        $args  = array();

        if ( $visitor_type === 'new' ) {
            $joins[] = "INNER JOIN {$visitors} vis
                            ON v.visitor_hash = vis.visitor_hash
                           AND DATE(vis.first_seen) = %s";
            $args[]  = $date;
        } elseif ( $visitor_type === 'returning' ) {
            $joins[] = "INNER JOIN {$visitors} vis
                            ON v.visitor_hash = vis.visitor_hash
                           AND DATE(vis.first_seen) < %s";
            $args[]  = $date;
        }

        $extra_where = '';
        if ( $ref_host !== '' ) {
            $joins[]     = "INNER JOIN {$referrers} r ON v.referrer_id = r.id";
            $extra_where = ' AND r.referrer_host = %s';
        }

        $args[] = $date;
        if ( $ref_host !== '' ) {
            $args[] = $ref_host;
        }

        $join_sql = implode( "\n                ", $joins );

        $sql = "SELECT HOUR(v.visited_at)             AS hour_of_day,
                       COUNT(DISTINCT v.visitor_hash)  AS unique_visitors
                FROM {$visits} v
                {$join_sql}
                WHERE DATE(v.visited_at) = %s
                  AND v.visitor_hash != 'migrated'
                  {$extra_where}
                GROUP BY hour_of_day
                ORDER BY hour_of_day ASC";

        $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- JOIN/WHERE built from internal whitelisted branches

        return $rows ?: array();
    }

    public static function get_hourly_breakdown( string $from, string $to ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(visited_at) AS hour_of_day, COUNT(id) AS view_count
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly view breakdown for a single post on a specific date.
     * Used by the post-detail page when the selected range is a single day.
     *
     * @param  int    $post_id  Post ID
     * @param  string $date     'Y-m-d'
     * @return array  Rows with hour_of_day, total_views, unique_visitors
     */
    public static function get_post_hourly_chart( int $post_id, string $date ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(visited_at)             AS hour_of_day,
                    COUNT(id)                    AS total_views,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors
               FROM " . self::visits_table() . "
              WHERE post_id  = %d
                AND page_type = 'single'
                AND DATE(visited_at) = %s
                AND visitor_hash    != 'migrated'
              GROUP BY hour_of_day
              ORDER BY hour_of_day ASC",
            $post_id,
            $date
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly view breakdown for an archive page type on a specific date.
     * Used by the post-detail page when the selected range is a single day.
     *
     * @param  string $page_type  e.g. 'home', 'category', 'search'
     * @param  string $date       'Y-m-d'
     * @return array  Rows with hour_of_day, total_views, unique_visitors
     */
    public static function get_archive_hourly_chart( string $page_type, string $date ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(visited_at)             AS hour_of_day,
                    COUNT(id)                    AS total_views,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors
               FROM " . self::visits_table() . "
              WHERE page_type = %s
                AND DATE(visited_at) = %s
                AND visitor_hash    != 'migrated'
              GROUP BY hour_of_day
              ORDER BY hour_of_day ASC",
            $page_type,
            $date
        ) );
        return $rows ?: array();
    }

    /**
     * Full dataset for CSV export — daily summary joined with post titles.
     */
    public static function get_summary_for_export( string $from, string $to ): array {
        global $wpdb;
        $summary = self::summary_table();
        $posts   = $wpdb->posts;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT s.summary_date, s.post_id, s.page_type, p.post_title, p.post_type,
                    s.total_views, s.unique_visitors, s.referrer_views, s.mobile_views
             FROM {$summary} s
             LEFT JOIN {$posts} p ON s.post_id = p.ID
             WHERE s.summary_date BETWEEN %s AND %s
             ORDER BY s.summary_date DESC, s.total_views DESC",
            $from, $to
        ) );
        return $rows ?: array();
    }

}
