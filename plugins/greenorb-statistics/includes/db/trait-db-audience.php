<?php
/**
 * GreenOrbStatistics_DB_Audience — Geography & visitor queries.
 * Extracted from class-database.php for maintainability; composed into
 * GreenOrbStatistics_Database via `use`. Public API (GreenOrbStatistics_Database::*) unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait GreenOrbStatistics_DB_Audience {

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DateTime.RestrictedFunctions.date_date -- Analytics DB layer: direct, uncached queries over the plugin's custom tables are intentional (live time-series aggregates are not object-cacheable and must hit the DB). All table names come from $wpdb->prefix via self::*_table() helpers (never user input); every dynamic value is bound through $wpdb->prepare() with %s/%d. The PreparedSQL / UnescapedDBParameter flags are false positives on that safe table-name interpolation, and the placeholder-count flags are false positives on prepare() calls whose argument lists are assembled conditionally at runtime. date() calls are intentional site-local date arithmetic (gmdate would shift the day-buckets used for stored visits).
    // ── Geography query methods ─────────────────────────────────────────────

    /**
     * Country breakdown for a date range.
     * Returns rows with country_code, view_count, and unique_visitors,
     * ordered by view_count descending. Country name is resolved at render
     * time via GreenOrbStatistics_Geo_Detector::get_country_name().
     *
     * @param  string $from    'Y-m-d'
     * @param  string $to      'Y-m-d'
     * @param  int    $limit   Max rows to return
     */
    public static function get_country_breakdown( string $from, string $to, int $limit = 50 ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                country_code,
                COUNT(id)                AS view_count,
                COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
               AND country_code IS NOT NULL
             GROUP BY country_code
             ORDER BY view_count DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );
        return $rows ?: array();
    }

    /**
     * Daily view counts broken down by the top N countries in the period.
     *
     * Queries the visits table directly (summary table has no country data).
     * Returns rows with: summary_date, country_code, view_count.
     * Rows are sorted by date ASC then view_count DESC.
     *
     * @param  string $from   Start date (Y-m-d).
     * @param  string $to     End date (Y-m-d).
     * @param  int    $limit  Number of top countries to include (default 5).
     * @return array
     */
    public static function get_daily_views_by_country( string $from, string $to, int $limit = 5 ): array {
        global $wpdb;
        $visits = self::visits_table();
        // Note: LIMIT inside an IN() subquery is not supported on MySQL 5.x.
        // Wrapping it in a derived table (subquery in FROM) works on all versions.
        $rows   = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                DATE(v.visited_at)   AS summary_date,
                v.country_code,
                COUNT(v.id)          AS view_count
             FROM {$visits} v
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
               AND v.country_code IS NOT NULL
               AND v.country_code IN (
                   SELECT country_code FROM (
                       SELECT country_code
                       FROM   {$visits}
                       WHERE  visited_at BETWEEN %s AND %s
                         AND  visitor_hash != 'migrated'
                         AND  country_code IS NOT NULL
                       GROUP  BY country_code
                       ORDER  BY COUNT(id) DESC
                       LIMIT  %d
                   ) AS top_countries
               )
             GROUP BY summary_date, v.country_code
             ORDER BY summary_date ASC, view_count DESC",
            $from . ' 00:00:00', $to . ' 23:59:59',
            $from . ' 00:00:00', $to . ' 23:59:59',
            $limit
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly view counts broken down by the top N countries for a single day.
     *
     * Returns rows with: hour_of_day, country_code, view_count.
     * Rows are sorted by hour ASC then view_count DESC.
     *
     * @param  string $date   Date to query (Y-m-d).
     * @param  int    $limit  Number of top countries to include (default 5).
     * @return array
     */
    public static function get_hourly_views_by_country( string $date, int $limit = 5 ): array {
        global $wpdb;
        $visits = self::visits_table();
        // Note: LIMIT inside an IN() subquery is not supported on MySQL 5.x.
        // Wrapping it in a derived table (subquery in FROM) works on all versions.
        $rows   = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                HOUR(v.visited_at)   AS hour_of_day,
                v.country_code,
                COUNT(v.id)          AS view_count
             FROM {$visits} v
             WHERE DATE(v.visited_at) = %s
               AND v.visitor_hash != 'migrated'
               AND v.country_code IS NOT NULL
               AND v.country_code IN (
                   SELECT country_code FROM (
                       SELECT country_code
                       FROM   {$visits}
                       WHERE  DATE(visited_at) = %s
                         AND  visitor_hash != 'migrated'
                         AND  country_code IS NOT NULL
                       GROUP  BY country_code
                       ORDER  BY COUNT(id) DESC
                       LIMIT  %d
                   ) AS top_countries
               )
             GROUP BY hour_of_day, v.country_code
             ORDER BY hour_of_day ASC, view_count DESC",
            $date, $date, $limit
        ) );
        return $rows ?: array();
    }

    /**
     * Continent breakdown for a date range.
     *
     * Fetches all countries with geo data, maps each to a continent using
     * GreenOrbStatistics_Geo_Detector::get_continent(), then aggregates in PHP.
     * Returns array of stdClass objects: continent, view_count, unique_visitors.
     */
    public static function get_continent_breakdown( string $from, string $to ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                country_code,
                COUNT(id)                    AS view_count,
                COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
               AND country_code IS NOT NULL
             GROUP BY country_code",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        if ( empty( $rows ) ) return array();

        $continents = array();
        foreach ( $rows as $row ) {
            $continent = class_exists( 'GreenOrbStatistics_Geo_Detector' )
                ? GreenOrbStatistics_Geo_Detector::get_continent( $row->country_code )
                : 'Unknown';

            if ( ! isset( $continents[ $continent ] ) ) {
                $continents[ $continent ] = array( 'view_count' => 0, 'unique_visitors' => 0 );
            }
            $continents[ $continent ]['view_count']      += (int) $row->view_count;
            $continents[ $continent ]['unique_visitors'] += (int) $row->unique_visitors;
        }

        uasort( $continents, fn( $a, $b ) => $b['view_count'] <=> $a['view_count'] );

        $result = array();
        foreach ( $continents as $name => $data ) {
            $result[] = (object) array(
                'continent'       => $name,
                'view_count'      => $data['view_count'],
                'unique_visitors' => $data['unique_visitors'],
            );
        }
        return $result;
    }

    /**
     * Daily view count per country — for a specific country's trend chart.
     *
     * @param  string $country_code  ISO 3166-1 alpha-2 code e.g. 'GB'
     * @param  string $from
     * @param  string $to
     */
    public static function get_country_daily_trend( string $country_code, string $from, string $to ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(visited_at) AS summary_date,
                    COUNT(id) AS total_views,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM " . self::visits_table() . "
             WHERE country_code = %s
               AND visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
             GROUP BY DATE(visited_at)
             ORDER BY summary_date ASC",
            $country_code, $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return $rows ?: array();
    }

    /**
     * Daily visit counts for a specific referrer domain.
     * Returns rows with summary_date and total_views.
     */
    public static function get_referrer_host_daily_trend( string $referrer_host, string $from, string $to ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(v.visited_at) AS summary_date,
                    COUNT(v.id) AS total_views,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM " . self::visits_table() . " v
             JOIN " . self::referrers_table() . " r ON v.referrer_id = r.id
             WHERE r.referrer_host = %s
               AND v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
             GROUP BY DATE(v.visited_at)
             ORDER BY summary_date ASC",
            $referrer_host,
            $from . ' 00:00:00',
            $to   . ' 23:59:59'
        ) );
        return $rows ?: array();
    }

    /**
     * Daily event counts for a specific event type + target (e.g. plays of one track).
     * Returns rows with summary_date and total_views.
     */
    public static function get_event_daily_trend( string $event_type, string $event_target, string $from, string $to ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(occurred_at) AS summary_date,
                    COUNT(id) AS total_views,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM " . self::events_table() . "
             WHERE event_type = %s
               AND event_target = %s
               AND occurred_at BETWEEN %s AND %s
             GROUP BY DATE(occurred_at)
             ORDER BY summary_date ASC",
            $event_type,
            $event_target,
            $from . ' 00:00:00',
            $to   . ' 23:59:59'
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly visit counts for a specific country on a single day.
     * Returns rows with hour_of_day and total_views (compatible with line_chart_hourly).
     */
    public static function get_country_hourly_trend( string $country_code, string $date ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(visited_at) AS hour_of_day, COUNT(id) AS total_views
             FROM " . self::visits_table() . "
             WHERE country_code = %s
               AND DATE(visited_at) = %s
               AND visitor_hash != 'migrated'
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $country_code, $date
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly visit counts for a specific referrer domain on a single day.
     * Returns rows with hour_of_day and total_views (compatible with line_chart_hourly).
     */
    public static function get_referrer_host_hourly_trend( string $referrer_host, string $date ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(v.visited_at) AS hour_of_day, COUNT(v.id) AS total_views
             FROM " . self::visits_table() . " v
             JOIN " . self::referrers_table() . " r ON v.referrer_id = r.id
             WHERE r.referrer_host = %s
               AND DATE(v.visited_at) = %s
               AND v.visitor_hash != 'migrated'
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $referrer_host, $date
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly event counts for a specific event type + target on a single day.
     * Returns rows with hour_of_day and total_views (compatible with line_chart_hourly).
     */
    public static function get_event_hourly_trend( string $event_type, string $event_target, string $date ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(occurred_at) AS hour_of_day, COUNT(id) AS total_views
             FROM " . self::events_table() . "
             WHERE event_type = %s
               AND event_target = %s
               AND DATE(occurred_at) = %s
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $event_type, $event_target, $date
        ) );
        return $rows ?: array();
    }

    /**
     * Daily visit counts for all posts of a given WordPress post type.
     * Returns rows with summary_date and total_views (compatible with line_chart).
     */
    public static function get_post_type_daily_trend( string $post_type, string $from, string $to ): array {
        global $wpdb;
        $visits = self::visits_table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(v.visited_at) AS summary_date,
                    COUNT(v.id) AS total_views,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             JOIN {$wpdb->posts} p ON p.ID = v.post_id
             WHERE p.post_type = %s
               AND p.post_status IN ('publish','private')
               AND v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
             GROUP BY DATE(v.visited_at)
             ORDER BY summary_date ASC",
            $post_type,
            $from . ' 00:00:00',
            $to   . ' 23:59:59'
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly visit counts for all posts of a given WordPress post type on a single day.
     * Returns rows with hour_of_day and total_views (compatible with line_chart_hourly).
     */
    public static function get_post_type_hourly_trend( string $post_type, string $date ): array {
        global $wpdb;
        $visits = self::visits_table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(v.visited_at) AS hour_of_day, COUNT(v.id) AS total_views
             FROM {$visits} v
             JOIN {$wpdb->posts} p ON p.ID = v.post_id
             WHERE p.post_type = %s
               AND p.post_status IN ('publish','private')
               AND DATE(v.visited_at) = %s
               AND v.visitor_hash != 'migrated'
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $post_type, $date
        ) );
        return $rows ?: array();
    }

    /**
     * Daily visit counts for posts belonging to a specific taxonomy term.
     * Returns rows with summary_date and total_views (compatible with line_chart).
     */
    public static function get_term_daily_trend( int $term_id, string $taxonomy, string $from, string $to ): array {
        global $wpdb;
        $visits = self::visits_table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(v.visited_at) AS summary_date,
                    COUNT(v.id) AS total_views,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
               AND v.post_id IN (
                   SELECT tr.object_id
                   FROM {$wpdb->term_relationships} tr
                   INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                   WHERE tt.term_id = %d AND tt.taxonomy = %s
               )
             GROUP BY DATE(v.visited_at)
             ORDER BY summary_date ASC",
            $from . ' 00:00:00',
            $to   . ' 23:59:59',
            $term_id,
            $taxonomy
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly visit counts for posts belonging to a specific taxonomy term on a single day.
     * Returns rows with hour_of_day and total_views (compatible with line_chart_hourly).
     */
    public static function get_term_hourly_trend( int $term_id, string $taxonomy, string $date ): array {
        global $wpdb;
        $visits = self::visits_table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(v.visited_at) AS hour_of_day, COUNT(v.id) AS total_views
             FROM {$visits} v
             WHERE DATE(v.visited_at) = %s
               AND v.visitor_hash != 'migrated'
               AND v.post_id IN (
                   SELECT tr.object_id
                   FROM {$wpdb->term_relationships} tr
                   INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                   WHERE tt.term_id = %d AND tt.taxonomy = %s
               )
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $date,
            $term_id,
            $taxonomy
        ) );
        return $rows ?: array();
    }

    /**
     * Daily counts of visits containing an outbound click to a specific host.
     * Returns rows with summary_date and total_views (compatible with line_chart).
     */
    public static function get_outbound_host_daily_trend( string $outbound_host, string $from, string $to ): array {
        global $wpdb;
        $visits = self::visits_table();
        $events = self::events_table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(v.visited_at) AS summary_date,
                    COUNT(v.id) AS total_views,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
               AND v.id IN (
                   SELECT visit_id FROM {$events}
                   WHERE event_type = 'outbound'
                   AND SUBSTRING_INDEX(SUBSTRING_INDEX(event_target,'/',3),'//',-1) = %s
               )
             GROUP BY DATE(v.visited_at)
             ORDER BY summary_date ASC",
            $from . ' 00:00:00',
            $to   . ' 23:59:59',
            $outbound_host
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly counts of visits containing an outbound click to a specific host on a single day.
     * Returns rows with hour_of_day and total_views (compatible with line_chart_hourly).
     */
    public static function get_outbound_host_hourly_trend( string $outbound_host, string $date ): array {
        global $wpdb;
        $visits = self::visits_table();
        $events = self::events_table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(v.visited_at) AS hour_of_day, COUNT(v.id) AS total_views
             FROM {$visits} v
             WHERE DATE(v.visited_at) = %s
               AND v.visitor_hash != 'migrated'
               AND v.id IN (
                   SELECT visit_id FROM {$events}
                   WHERE event_type = 'outbound'
                   AND SUBSTRING_INDEX(SUBSTRING_INDEX(event_target,'/',3),'//',-1) = %s
               )
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $date,
            $outbound_host
        ) );
        return $rows ?: array();
    }

    /**
     * City breakdown for a date range.
     * Returns rows with city_name, region_name, country_code, view_count, unique_visitors.
     * Only includes rows where city_name is populated (requires GeoLite2-City database).
     *
     * @param  string $from
     * @param  string $to
     * @param  int    $limit
     */
    public static function get_city_breakdown( string $from, string $to, int $limit = 50 ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                city_name,
                region_name,
                country_code,
                COUNT(id)                    AS view_count,
                COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
               AND city_name IS NOT NULL
             GROUP BY city_name, region_name, country_code
             ORDER BY view_count DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );
        return $rows ?: array();
    }

    /**
     * Whether any city-level data exists in the given date range.
     */
    public static function has_city_data( string $from, string $to ): bool {
        global $wpdb;
        $count = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(id) FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
               AND city_name IS NOT NULL
             LIMIT 1",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return (int) $count > 0;
    }

    /**
     * Total number of countries seen in a date range.
     */
    public static function get_country_count( string $from, string $to ): int {
        global $wpdb;
        $count = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT country_code)
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
               AND country_code IS NOT NULL",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return (int) $count;
    }

    /**
     * Percentage of visits that have a known country (i.e. geo db is working).
     */
    public static function get_geo_coverage( string $from, string $to ): int {
        global $wpdb;
        $total = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(id) FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s AND visitor_hash != 'migrated'",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        if ( ! $total ) return 0;
        $with_geo = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(id) FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
               AND country_code IS NOT NULL",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return (int) round( $with_geo / $total * 100 );
    }

    // ── Visitors list ────────────────────────────────────────────────────────

    /**
     * Paginated list of unique visitors active within a date range.
     *
     * Each row represents one visitor_hash that had at least one visit during
     * [from, to]. The columns provide everything needed for the Visitors list
     * page without a second query:
     *
     *   - visitor_hash           — identifier (UUID or monthly hash)
     *   - is_uuid                — 1 if the hash looks like a UUID v4 (cookie path)
     *   - visit_count            — number of page views within the period
     *   - total_views            — lifetime view count (from visitors table)
     *   - first_seen_ever        — when we first ever saw this visitor
     *   - first_in_period        — earliest visit timestamp within the period
     *   - last_in_period         — latest visit timestamp within the period
     *   - total_duration         — sum of all recorded durations within the period (nullable)
     *   - country_code / name    — from the most recent visit in the period
     *   - city_name / region     — from the most recent visit in the period
     *   - device_type / browser  — from the most recent visit in the period
     *
     * Sorted by last_in_period DESC so the most recently active visitors
     * appear first — mirrors how a "who's been on the site lately?" list works.
     *
     * @param  string $from      Start date Y-m-d
     * @param  string $to        End date Y-m-d
     * @param  int    $limit     Rows per page
     * @param  int    $offset    Pagination offset
     * @return array             Array of stdClass row objects
     */
    public static function get_visitors_list(
        string $from,
        string $to,
        int $limit       = 50,
        int $offset      = 0,
        string $orderby  = 'last_in_period',
        string $order    = 'DESC',
        string $visitor_type = '',
        string $ref_host = ''
    ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $visitors  = self::visitors_table();
        $referrers = self::referrers_table();

        // Whitelist of allowed sort columns (must match SELECT aliases)
        $allowed_orderby = array(
            'last_in_period',
            'first_in_period',
            'visit_count',
            'session_count',
            'total_views',
            'total_duration',
            'country_code',
            'device_type',
        );
        if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
            $orderby = 'last_in_period';
        }
        $order = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';

        // Optional new/returning filter — applied as HAVING on the computed is_new flag
        $having_clause = '';
        if ( $visitor_type === 'new' ) {
            $having_clause = 'HAVING is_new = 1';
        } elseif ( $visitor_type === 'returning' ) {
            $having_clause = 'HAVING is_new = 0';
        }

        // Optional referrer host filter — join referrers table and restrict to
        // visitors who arrived via the specified domain at least once in the period.
        $ref_join  = '';
        $ref_where = '';
        $ref_args  = array();
        if ( $ref_host !== '' ) {
            $ref_join  = "INNER JOIN {$referrers} r ON v.referrer_id = r.id";
            $ref_where = 'AND r.referrer_host = %s';
            $ref_args  = array( $ref_host );
        }

        // Build args in the exact order their %s/%d placeholders appear in the SQL:
        // 1. CASE WHEN vis.first_seen < %s
        // 2. WHERE visited_at BETWEEN %s AND %s
        // 3. AND r.referrer_host = %s  (only when ref_host is set)
        // 4. LIMIT %d OFFSET %d
        $args = array(
            $from . ' 00:00:00',   // (1) is_new CASE comparison
            $from . ' 00:00:00',   // (2a) BETWEEN start
            $to   . ' 23:59:59',   // (2b) BETWEEN end
        );
        if ( $ref_host !== '' ) {
            $args[] = $ref_host;   // (3) referrer host
        }
        $args[] = $limit;          // (4a) LIMIT
        $args[] = $offset;         // (4b) OFFSET

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                v.visitor_hash,
                vis.id                          AS visitor_id,
                (v.visitor_hash REGEXP '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$') AS is_uuid,
                COUNT(v.id)                                    AS visit_count,
                COUNT(DISTINCT NULLIF(v.session_id, ''))       AS session_count,
                (SELECT COUNT(*) FROM {$visits} vt WHERE vt.visitor_hash = v.visitor_hash AND vt.visitor_hash != 'migrated') AS total_views,
                vis.first_seen                  AS first_seen_ever,
                vis.suspected_bot               AS suspected_bot,
                vis.bot_reason                  AS bot_reason,
                MIN(v.visited_at)               AS first_in_period,
                MAX(v.visited_at)               AS last_in_period,
                SUM(v.duration_seconds)         AS total_duration,
                CASE
                    WHEN vis.first_seen < %s THEN 0
                    WHEN COUNT(DISTINCT DATE(v.visited_at)) > 1 THEN 0
                    ELSE 1
                END                             AS is_new,
                SUBSTRING_INDEX(GROUP_CONCAT(v.country_code ORDER BY v.visited_at DESC), ',', 1) AS country_code,
                SUBSTRING_INDEX(GROUP_CONCAT(v.city_name    ORDER BY v.visited_at DESC), ',', 1) AS city_name,
                SUBSTRING_INDEX(GROUP_CONCAT(v.region_name  ORDER BY v.visited_at DESC), ',', 1) AS region_name,
                SUBSTRING_INDEX(GROUP_CONCAT(v.device_type  ORDER BY v.visited_at DESC), ',', 1) AS device_type,
                SUBSTRING_INDEX(GROUP_CONCAT(v.browser      ORDER BY v.visited_at DESC), ',', 1) AS browser
             FROM {$visits} v
             LEFT JOIN {$visitors} vis ON v.visitor_hash = vis.visitor_hash
             {$ref_join}
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
               {$ref_where}
             GROUP BY v.visitor_hash
             {$having_clause}
             ORDER BY {$orderby} {$order}
             LIMIT %d OFFSET %d",
            ...$args
        ) );

        return $rows ?: array();
    }

    /**
     * Visitors the behavioural scan currently flags as suspected bots
     * (suspected_bot = STATE_FLAGGED). All-time state, newest activity first,
     * with lifetime view/session counts and the most recent country. Powers the
     * flagged-visitor list on the Bot Filtering report.
     *
     * @param  int $limit  Max rows (1-500).
     * @return array<int, object{
     *     visitor_hash: string, first_seen: string, last_seen: string,
     *     bot_reason: string|null, is_uuid: int|string,
     *     view_count: int|string, session_count: int|string,
     *     country_code: string|null
     * }>
     */
    public static function get_flagged_visitors( int $limit = 100 ): array {
        global $wpdb;
        $visits   = self::visits_table();
        $visitors = self::visitors_table();
        $limit    = max( 1, min( 500, $limit ) );
        $flagged  = class_exists( 'GreenOrbStatistics_Bot_Scanner' ) ? GreenOrbStatistics_Bot_Scanner::STATE_FLAGGED : 1;

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                vis.visitor_hash,
                vis.first_seen,
                vis.last_seen,
                vis.bot_reason,
                (vis.visitor_hash REGEXP '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$') AS is_uuid,
                COUNT(v.id)                                AS view_count,
                COUNT(DISTINCT NULLIF(v.session_id, ''))   AS session_count,
                SUBSTRING_INDEX(GROUP_CONCAT(v.country_code ORDER BY v.visited_at DESC), ',', 1) AS country_code
             FROM {$visitors} vis
             LEFT JOIN {$visits} v
                    ON v.visitor_hash = vis.visitor_hash AND v.visitor_hash != 'migrated'
             WHERE vis.suspected_bot = %d
             GROUP BY vis.visitor_hash
             ORDER BY vis.last_seen DESC
             LIMIT %d",
            $flagged, $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Visitor hashes starting with the given chip prefix (as shown throughout
     * the admin UI). Callers decide what to do with 0 / 1 / many matches.
     *
     * @param  string $prefix  Lowercase hex/uuid prefix.
     * @param  int    $limit   Max matches to return (1-10).
     * @return string[]
     */
    public static function find_visitor_hashes_by_prefix( string $prefix, int $limit = 3 ): array {
        global $wpdb;
        $limit   = max( 1, min( 10, $limit ) );
        $matches = $wpdb->get_col( $wpdb->prepare(
            'SELECT visitor_hash FROM ' . self::visitors_table() . ' WHERE visitor_hash LIKE %s LIMIT %d',
            $wpdb->esc_like( $prefix ) . '%',
            $limit
        ) );
        return is_array( $matches ) ? array_map( 'strval', $matches ) : array();
    }

    /**
     * Resolve a visitor ID chip (hash prefix, as shown throughout the admin UI)
     * to a compact profile summary. Powers the AI assistant's opt-in
     * `visitor-detail` ability.
     *
     * Returns:
     *   null                       — no visitor matches the prefix
     *   array{ambiguous:true, matches:string[]}
     *                              — several match; chips of the candidates
     *   array{...profile keys...}  — exactly one match (see body)
     *
     * @param  string $prefix  Lowercase hex/uuid prefix, ≥6 chars (validated by caller).
     * @return array<string,mixed>|null
     */
    public static function get_visitor_profile_summary( string $prefix ) {
        global $wpdb;
        $visits   = self::visits_table();
        $visitors = self::visitors_table();
        $sessions = self::sessions_table();
        $events   = self::events_table();

        $matches = self::find_visitor_hashes_by_prefix( $prefix, 3 );
        if ( empty( $matches ) ) {
            return null;
        }
        if ( count( $matches ) > 1 ) {
            return array(
                'ambiguous' => true,
                'matches'   => array_map( static fn( $h ) => substr( (string) $h, 0, 12 ), $matches ),
            );
        }
        $hash = (string) $matches[0];

        $vis = $wpdb->get_row( $wpdb->prepare(
            "SELECT first_seen, last_seen, suspected_bot, bot_reason FROM {$visitors} WHERE visitor_hash = %s",
            $hash
        ) );

        $totals = $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*)                                  AS page_views,
                    COUNT(DISTINCT NULLIF(session_id, ''))    AS sessions,
                    COUNT(DISTINCT CONCAT(post_id,'#',page_type)) AS unique_pages,
                    SUM(duration_seconds)                     AS engaged_seconds,
                    SUBSTRING_INDEX(GROUP_CONCAT(country_code ORDER BY visited_at DESC), ',', 1) AS country_code,
                    SUBSTRING_INDEX(GROUP_CONCAT(device_type  ORDER BY visited_at DESC), ',', 1) AS device_type,
                    SUBSTRING_INDEX(GROUP_CONCAT(browser      ORDER BY visited_at DESC), ',', 1) AS browser
             FROM {$visits}
             WHERE visitor_hash = %s",
            $hash
        ) );

        $recent_sessions = $wpdb->get_results( $wpdb->prepare(
            "SELECT started_at, page_count, is_bounce, entry_url
             FROM {$sessions}
             WHERE visitor_hash = %s
             ORDER BY started_at DESC
             LIMIT 10",
            $hash
        ) );

        $event_counts = $wpdb->get_results( $wpdb->prepare(
            "SELECT event_type, COUNT(*) AS count
             FROM {$events}
             WHERE visitor_hash = %s
             GROUP BY event_type
             ORDER BY count DESC",
            $hash
        ) );

        return array(
            'visitor'         => substr( $hash, 0, 8 ),
            'first_seen'      => $vis->first_seen ?? null,
            'last_seen'       => $vis->last_seen ?? null,
            'suspected_bot'   => (int) ( $vis->suspected_bot ?? 0 ) === 1,
            'bot_reason'      => (int) ( $vis->suspected_bot ?? 0 ) === 1 && class_exists( 'GreenOrbStatistics_Bot_Scanner' )
                                    ? GreenOrbStatistics_Bot_Scanner::reason_label( $vis->bot_reason ?? null )
                                    : null,
            'page_views'      => (int) ( $totals->page_views ?? 0 ),
            'sessions'        => (int) ( $totals->sessions ?? 0 ),
            'unique_pages'    => (int) ( $totals->unique_pages ?? 0 ),
            'engaged_seconds' => (int) ( $totals->engaged_seconds ?? 0 ),
            'country_code'    => (string) ( $totals->country_code ?? '' ),
            'device_type'     => (string) ( $totals->device_type ?? '' ),
            'browser'         => (string) ( $totals->browser ?? '' ),
            'recent_sessions' => array_map( static function ( $s ) {
                return array(
                    'started_at' => (string) $s->started_at,
                    'pages'      => (int) $s->page_count,
                    'bounced'    => (bool) $s->is_bounce,
                    'entry_url'  => (string) ( $s->entry_url ?? '' ),
                );
            }, $recent_sessions ?: array() ),
            'event_counts'    => array_map( static function ( $e ) {
                return array( 'type' => (string) $e->event_type, 'count' => (int) $e->count );
            }, $event_counts ?: array() ),
        );
    }

    /**
     * Count distinct visitors active within the date range.
     * Matches the filter in get_visitors_list() for accurate pagination.
     *
     * @param  string $from  Start date Y-m-d
     * @param  string $to    End date Y-m-d
     * @return int
     */
    public static function count_visitors_list( string $from, string $to, string $visitor_type = '', string $ref_host = '' ): int {
        global $wpdb;
        $visits    = self::visits_table();
        $visitors  = self::visitors_table();
        $referrers = self::referrers_table();

        // Build JOIN and WHERE fragment for referrer filter.
        // Use a plain %s placeholder — the value is passed in the args array below,
        // never via a nested $wpdb->prepare() call (which would double-escape).
        $ref_join  = '';
        $ref_where = '';
        if ( $ref_host !== '' ) {
            $ref_join  = "INNER JOIN {$referrers} r ON v.referrer_id = r.id";
            $ref_where = 'AND r.referrer_host = %s';
        }

        if ( $visitor_type === 'new' || $visitor_type === 'returning' ) {
            // LEFT JOIN below can leave vis.first_seen NULL for visitors that have
            // visit rows but no visitors-table row (orphans). The list classifies
            // those as "new" via its is_new ELSE branch, so the count must match:
            // treat NULL first_seen the same as "first seen within the period".
            $having = $visitor_type === 'new'
                ? 'HAVING ( vis.first_seen >= %s OR vis.first_seen IS NULL ) AND COUNT(DISTINCT DATE(v.visited_at)) = 1'
                : 'HAVING vis.first_seen < %s OR COUNT(DISTINCT DATE(v.visited_at)) > 1';

            // Arg order must match placeholder positions in the SQL:
            // 1. BETWEEN %s AND %s  (from, to)
            // 2. AND r.referrer_host = %s  (ref_host — only if set)
            // 3. HAVING vis.first_seen </>= %s  (from)
            $args = array( $from . ' 00:00:00', $to . ' 23:59:59' );
            if ( $ref_host !== '' ) {
                $args[] = $ref_host;
            }
            $args[] = $from . ' 00:00:00';

            return (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT v.visitor_hash, vis.first_seen
                    FROM {$visits} v
                    LEFT JOIN {$visitors} vis ON v.visitor_hash = vis.visitor_hash
                    {$ref_join}
                    WHERE v.visited_at BETWEEN %s AND %s
                      AND v.visitor_hash != 'migrated'
                      {$ref_where}
                    GROUP BY v.visitor_hash
                    {$having}
                 ) sub",
                ...$args
            ) );
        }

        if ( $ref_host !== '' ) {
            return (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT v.visitor_hash)
                 FROM {$visits} v
                 {$ref_join}
                 WHERE v.visited_at BETWEEN %s AND %s
                   AND v.visitor_hash != 'migrated'
                   {$ref_where}",
                $from . ' 00:00:00',
                $to   . ' 23:59:59',
                $ref_host
            ) );
        }

        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT visitor_hash)
             FROM {$visits}
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'",
            $from . ' 00:00:00',
            $to   . ' 23:59:59'
        ) );
    }

    /**
     * Fetch everything we know about a single visitor for their detail page.
     *
     * Returns an object with:
     *   - All columns from the visitors table (first_seen, last_seen)
     *   - is_uuid flag
     * Plus an indexed array of their individual visit rows (most recent first),
     * each enriched with post title, permalink, and referrer domain.
     *
     * @param  string $hash    visitor_hash to look up
     * @param  string $from    Limit visits to this start date (Y-m-d) — empty = all time
     * @param  string $to      Limit visits to this end date (Y-m-d)   — empty = all time
     * @return array{
     *   visitor: object|null,
     *   visits:  array
     * }
     */
    public static function get_visitor_detail(
        string $hash,
        string $from = '',
        string $to   = ''
    ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $visitors  = self::visitors_table();
        $referrers = self::referrers_table();
        $events    = self::events_table();

        // ── Visitor summary row ───────────────────────────────────────────
        $visitor = $wpdb->get_row( $wpdb->prepare(
            "SELECT *,
                (visitor_hash REGEXP '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$') AS is_uuid
             FROM {$visitors}
             WHERE visitor_hash = %s
             LIMIT 1",
            $hash
        ) );

        // All-time page-view count for this visitor. The visitors table stores
        // only first/last-seen, so derive the count from the visits table
        // (render_visitor_detail reads $visitor->view_count for "All-Time Views").
        if ( $visitor ) {
            $visitor->view_count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$visits} WHERE visitor_hash = %s AND visitor_hash != 'migrated'",
                $hash
            ) );
        }

        // ── Individual visits ─────────────────────────────────────────────
        $date_clause = '';
        $params      = array( $hash );

        if ( $from && $to ) {
            $date_clause = 'AND v.visited_at BETWEEN %s AND %s';
            $params[]    = $from . ' 00:00:00';
            $params[]    = $to   . ' 23:59:59';
        } elseif ( $from ) {
            $date_clause = 'AND v.visited_at >= %s';
            $params[]    = $from . ' 00:00:00';
        }

        $visit_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                v.id,
                v.post_id,
                v.page_type,
                v.visited_at,
                v.duration_seconds,
                v.session_id,
                v.device_type,
                v.browser,
                v.country_code,
                v.city_name,
                v.region_name,
                v.human_input,
                EXISTS(
                    SELECT 1 FROM {$events} e
                    WHERE e.visit_id = v.id AND e.event_type = 'play'
                ) AS has_play,
                r.referrer_host,
                r.referrer_type
             FROM {$visits} v
             LEFT JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.visitor_hash = %s
               {$date_clause}
             ORDER BY v.visited_at DESC",
            ...$params
        ) );

        return array(
            'visitor' => $visitor,
            'visits'  => $visit_rows ?: array(),
        );
    }

    // ── Individual visit log ─────────────────────────────────────────────────

    /**
     * Fetch a paginated list of individual visit rows for the Visits Log page.
     *
     * Joins with the referrers table to get domain + type in one query.
     * Excludes synthetic 'migrated' rows imported from post meta.
     *
     * @param  string $from     Start date (Y-m-d)
     * @param  string $to       End date (Y-m-d)
     * @param  int    $post_id  Filter to a single post (0 = all posts)
     * @param  int    $limit    Rows per page
     * @param  int    $offset   Pagination offset
     * @return array            Array of row objects
     */
    public static function get_individual_visits(
        string $from,
        string $to,
        int $post_id            = 0,
        int $limit              = 50,
        int $offset             = 0,
        string $orderby         = 'visited_at',
        string $order           = 'DESC',
        string $post_type       = '',
        string $title_search    = '',
        string $referrer_host   = '',
        string $country_code    = '',
        string $event_type      = '',
        string $event_target    = '',
        string $archive_page_type = '',
        int $term_id            = 0,
        string $taxonomy        = '',
        string $outbound_host   = '',
        string $city_name       = ''
    ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        // Allowlist — maps public sort key → qualified SQL expression
        $orderby_map = array(
            'visited_at'       => 'v.visited_at',
            'visitor_hash'     => 'v.visitor_hash',
            'duration_seconds' => 'v.duration_seconds',
            'device_type'      => 'v.device_type',
            'browser'          => 'v.browser',
            'country_code'     => 'v.country_code',
            'referrer_host'    => 'r.referrer_host',
        );
        if ( ! array_key_exists( $orderby, $orderby_map ) ) {
            $orderby = 'visited_at';
        }
        $order_expr  = $orderby_map[ $orderby ];
        $order       = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';

        $where = $wpdb->prepare(
            "WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'",
            $from . ' 00:00:00',
            $to   . ' 23:59:59'
        );

        if ( $post_id > 0 ) {
            $where .= $wpdb->prepare( ' AND v.post_id = %d', $post_id );
        }

        // Filter by WordPress post type — subquery against wp_posts so the
        // visits table itself needs no schema change.
        if ( $post_type !== '' ) {
            $where .= $wpdb->prepare(
                " AND v.post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','private'))",
                $post_type
            );
        }

        // Filter by partial post title — LIKE search against wp_posts.
        if ( $title_search !== '' ) {
            $where .= $wpdb->prepare(
                " AND v.post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE %s AND post_status IN ('publish','private'))",
                '%' . $wpdb->esc_like( $title_search ) . '%'
            );
        }

        // Filter by referrer host — already JOINed as r.
        if ( $referrer_host !== '' ) {
            $where .= $wpdb->prepare( ' AND r.referrer_host = %s', $referrer_host );
        }

        // Filter by country code.
        if ( $country_code !== '' ) {
            $where .= $wpdb->prepare( ' AND v.country_code = %s', strtoupper( $country_code ) );
        }

        // Filter to visits that contain a specific event (e.g. plays of one track).
        if ( $event_type !== '' && $event_target !== '' ) {
            $events = self::events_table();
            $where .= $wpdb->prepare(
                " AND v.id IN (SELECT visit_id FROM {$events} WHERE event_type = %s AND event_target = %s)",
                $event_type,
                $event_target
            );
        }

        // Filter to a specific archive page type (e.g. 'home', 'archive_posttype_track').
        if ( $archive_page_type !== '' ) {
            $where .= $wpdb->prepare( ' AND v.page_type = %s', $archive_page_type );
        }

        // Filter to posts belonging to a specific taxonomy term (e.g. category or tag).
        if ( $term_id > 0 && $taxonomy !== '' ) {
            $where .= $wpdb->prepare(
                " AND v.post_id IN (
                    SELECT tr.object_id
                    FROM {$wpdb->term_relationships} tr
                    INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                    WHERE tt.term_id = %d AND tt.taxonomy = %s
                )",
                $term_id,
                $taxonomy
            );
        }

        // Filter to visits where the visitor clicked an outbound link to a specific host.
        if ( $outbound_host !== '' ) {
            $events = self::events_table();
            $where .= $wpdb->prepare(
                " AND v.id IN (
                    SELECT visit_id FROM {$events}
                    WHERE event_type = 'outbound'
                    AND SUBSTRING_INDEX(SUBSTRING_INDEX(event_target,'/',3),'//',-1) = %s
                )",
                $outbound_host
            );
        }

        // Filter by city name.
        if ( $city_name !== '' ) {
            $where .= $wpdb->prepare( ' AND v.city_name = %s', $city_name );
        }

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                v.id,
                v.post_id,
                v.page_type,
                v.session_id,
                v.visited_at,
                v.visitor_hash,
                v.duration_seconds,
                v.device_type,
                v.browser,
                v.country_code,
                v.city_name,
                v.region_name,
                r.referrer_host,
                r.referrer_type,
                (SELECT COUNT(*) FROM {$visits} vt WHERE vt.visitor_hash = v.visitor_hash AND vt.visitor_hash != 'migrated') AS view_count
             FROM {$visits} v
             LEFT JOIN {$referrers} r ON v.referrer_id = r.id
             {$where}
             ORDER BY {$order_expr} {$order}
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        ) );

        return $rows ?: array();
    }

    /**
     * Count individual visits matching the same filters as get_individual_visits().
     * Used to calculate pagination totals.
     *
     * @param  string $from     Start date (Y-m-d)
     * @param  string $to       End date (Y-m-d)
     * @param  int    $post_id  Filter to a single post (0 = all posts)
     * @return int              Total matching row count
     */
    public static function count_individual_visits(
        string $from,
        string $to,
        int $post_id              = 0,
        string $post_type         = '',
        string $title_search      = '',
        string $referrer_host     = '',
        string $country_code      = '',
        string $event_type        = '',
        string $event_target      = '',
        string $archive_page_type = '',
        int $term_id              = 0,
        string $taxonomy          = '',
        string $outbound_host     = '',
        string $city_name         = ''
    ): int {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        // When filtering by referrer_host we need a JOIN; otherwise a plain
        // COUNT on the visits table is sufficient and faster.
        $use_join = $referrer_host !== '';
        $v        = $use_join ? 'v.' : '';

        if ( $use_join ) {
            $from_clause = "{$visits} v LEFT JOIN {$referrers} r ON v.referrer_id = r.id";
            $where = $wpdb->prepare(
                "WHERE v.visited_at BETWEEN %s AND %s
                   AND v.visitor_hash != 'migrated'",
                $from . ' 00:00:00',
                $to   . ' 23:59:59'
            );
        } else {
            $from_clause = $visits;
            $where = $wpdb->prepare(
                "WHERE visited_at BETWEEN %s AND %s
                   AND visitor_hash != 'migrated'",
                $from . ' 00:00:00',
                $to   . ' 23:59:59'
            );
        }

        if ( $post_id > 0 ) {
            $where .= $wpdb->prepare( " AND {$v}post_id = %d", $post_id );
        }

        if ( $post_type !== '' ) {
            $where .= $wpdb->prepare(
                " AND {$v}post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','private'))",
                $post_type
            );
        }

        if ( $title_search !== '' ) {
            $where .= $wpdb->prepare(
                " AND {$v}post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE %s AND post_status IN ('publish','private'))",
                '%' . $wpdb->esc_like( $title_search ) . '%'
            );
        }

        if ( $referrer_host !== '' ) {
            $where .= $wpdb->prepare( ' AND r.referrer_host = %s', $referrer_host );
        }

        if ( $country_code !== '' ) {
            $where .= $wpdb->prepare( " AND {$v}country_code = %s", strtoupper( $country_code ) );
        }

        // Filter to visits containing a specific event type + target.
        if ( $event_type !== '' && $event_target !== '' ) {
            $events_tbl = self::events_table();
            $id_ref     = $use_join ? 'v.id' : 'id';
            $where .= $wpdb->prepare(
                " AND {$id_ref} IN (SELECT visit_id FROM {$events_tbl} WHERE event_type = %s AND event_target = %s)",
                $event_type,
                $event_target
            );
        }

        // Filter to a specific archive page type.
        if ( $archive_page_type !== '' ) {
            $pt_col = $use_join ? 'v.page_type' : 'page_type';
            $where .= $wpdb->prepare( " AND {$pt_col} = %s", $archive_page_type );
        }

        // Filter to posts belonging to a specific taxonomy term (e.g. category or tag).
        if ( $term_id > 0 && $taxonomy !== '' ) {
            $post_id_col = $use_join ? 'v.post_id' : 'post_id';
            $where .= $wpdb->prepare(
                " AND {$post_id_col} IN (
                    SELECT tr.object_id
                    FROM {$wpdb->term_relationships} tr
                    INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                    WHERE tt.term_id = %d AND tt.taxonomy = %s
                )",
                $term_id,
                $taxonomy
            );
        }

        // Filter to visits where the visitor clicked an outbound link to a specific host.
        if ( $outbound_host !== '' ) {
            $events_tbl  = self::events_table();
            $id_ref      = $use_join ? 'v.id' : 'id';
            $where .= $wpdb->prepare(
                " AND {$id_ref} IN (
                    SELECT visit_id FROM {$events_tbl}
                    WHERE event_type = 'outbound'
                    AND SUBSTRING_INDEX(SUBSTRING_INDEX(event_target,'/',3),'//',-1) = %s
                )",
                $outbound_host
            );
        }

        // Filter by city name.
        if ( $city_name !== '' ) {
            $city_col = $use_join ? 'v.city_name' : 'city_name';
            $where .= $wpdb->prepare( " AND {$city_col} = %s", $city_name );
        }

        $id_col = $use_join ? 'v.id' : 'id';
        return (int) $wpdb->get_var( "SELECT COUNT({$id_col}) FROM {$from_clause} {$where}" );
    }

    /**
     * Count unique visitors matching the same filters as count_individual_visits().
     * Returns COUNT(DISTINCT visitor_hash) so the result matches the "Visitors"
     * figure shown in the Overview tables.
     */
    public static function count_unique_visitors(
        string $from,
        string $to,
        int $post_id              = 0,
        string $post_type         = '',
        string $title_search      = '',
        string $referrer_host     = '',
        string $country_code      = '',
        string $event_type        = '',
        string $event_target      = '',
        string $archive_page_type = '',
        int $term_id              = 0,
        string $taxonomy          = '',
        string $outbound_host     = ''
    ): int {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        $use_join = $referrer_host !== '';
        $v        = $use_join ? 'v.' : '';

        if ( $use_join ) {
            $from_clause = "{$visits} v LEFT JOIN {$referrers} r ON v.referrer_id = r.id";
            $where = $wpdb->prepare(
                "WHERE v.visited_at BETWEEN %s AND %s
                   AND v.visitor_hash != 'migrated'",
                $from . ' 00:00:00',
                $to   . ' 23:59:59'
            );
        } else {
            $from_clause = $visits;
            $where = $wpdb->prepare(
                "WHERE visited_at BETWEEN %s AND %s
                   AND visitor_hash != 'migrated'",
                $from . ' 00:00:00',
                $to   . ' 23:59:59'
            );
        }

        if ( $post_id > 0 ) {
            $where .= $wpdb->prepare( " AND {$v}post_id = %d", $post_id );
        }

        if ( $post_type !== '' ) {
            $where .= $wpdb->prepare(
                " AND {$v}post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','private'))",
                $post_type
            );
        }

        if ( $title_search !== '' ) {
            $where .= $wpdb->prepare(
                " AND {$v}post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE %s AND post_status IN ('publish','private'))",
                '%' . $wpdb->esc_like( $title_search ) . '%'
            );
        }

        if ( $referrer_host !== '' ) {
            $where .= $wpdb->prepare( ' AND r.referrer_host = %s', $referrer_host );
        }

        if ( $country_code !== '' ) {
            $where .= $wpdb->prepare( " AND {$v}country_code = %s", strtoupper( $country_code ) );
        }

        if ( $event_type !== '' && $event_target !== '' ) {
            $events_tbl = self::events_table();
            $id_ref     = $use_join ? 'v.id' : 'id';
            $where .= $wpdb->prepare(
                " AND {$id_ref} IN (SELECT visit_id FROM {$events_tbl} WHERE event_type = %s AND event_target = %s)",
                $event_type,
                $event_target
            );
        }

        if ( $archive_page_type !== '' ) {
            $pt_col = $use_join ? 'v.page_type' : 'page_type';
            $where .= $wpdb->prepare( " AND {$pt_col} = %s", $archive_page_type );
        }

        if ( $term_id > 0 && $taxonomy !== '' ) {
            $post_id_col = $use_join ? 'v.post_id' : 'post_id';
            $where .= $wpdb->prepare(
                " AND {$post_id_col} IN (
                    SELECT tr.object_id
                    FROM {$wpdb->term_relationships} tr
                    INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                    WHERE tt.term_id = %d AND tt.taxonomy = %s
                )",
                $term_id,
                $taxonomy
            );
        }

        if ( $outbound_host !== '' ) {
            $events_tbl  = self::events_table();
            $id_ref      = $use_join ? 'v.id' : 'id';
            $where .= $wpdb->prepare(
                " AND {$id_ref} IN (
                    SELECT visit_id FROM {$events_tbl}
                    WHERE event_type = 'outbound'
                    AND SUBSTRING_INDEX(SUBSTRING_INDEX(event_target,'/',3),'//',-1) = %s
                )",
                $outbound_host
            );
        }

        $hash_col = $use_join ? 'v.visitor_hash' : 'visitor_hash';
        return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT {$hash_col}) FROM {$from_clause} {$where}" );
    }

    /**
     * Update the duration_seconds for a single visit row.
     *
     * Called by the REST duration endpoint when the JS heartbeat sends a ping.
     * Two server-side caps protect against runaway values from misbehaving or
     * suspended clients:
     *   1. a hard 3600-second (1 hour) ceiling, and
     *   2. the visit's own wall-clock age — a page can't have been read for
     *      longer than the visit row has existed.
     * Only updates if the new (capped) value is GREATER than the stored value,
     * so out-of-order pings never overwrite a longer recorded duration.
     *
     * @param  int  $visit_id         Primary key of the visit row to update
     * @param  int  $duration_seconds Reported visible time in seconds
     * @param  bool $human_input      True when the tracker saw a real input-device
     *                                signal this visit (sticky; set once, never cleared).
     * @return bool                   True if a row was updated
     */
    public static function update_visit_duration( int $visit_id, int $duration_seconds, bool $human_input = false ): bool {
        global $wpdb;

        // Hard ceiling — prevents runaway values from misbehaving clients
        $duration_seconds = min( $duration_seconds, 3600 );

        // Stamp the human-input marker independently of the duration guard below:
        // the flag can arrive on a heartbeat that added no new visible time (the
        // duration UPDATE would then skip the row), and the WHERE human_input = 0
        // makes this a one-time no-op write once the flag is set. Column is added
        // in DB v28; guarded so a pre-migration row never errors.
        if ( $human_input ) {
            $vt = self::visits_table();
            static $has_human_col = null;
            if ( $has_human_col === null ) {
                $has_human_col = in_array( 'human_input', (array) $wpdb->get_col( "SHOW COLUMNS FROM {$vt}", 0 ), true );
            }
            if ( $has_human_col ) {
                $wpdb->query( $wpdb->prepare(
                    "UPDATE {$vt} SET human_input = 1 WHERE id = %d AND human_input = 0",
                    $visit_id
                ) );
            }
        }

        $now = current_time( 'mysql' );
        $updated = $wpdb->query( $wpdb->prepare(
            "UPDATE " . self::visits_table() . "
             SET duration_seconds = LEAST( %d, GREATEST( 1, TIMESTAMPDIFF( SECOND, visited_at, %s ) ) ),
                 last_active_at   = %s
             WHERE id = %d
               AND visitor_hash != 'migrated'
               AND ( duration_seconds IS NULL
                     OR duration_seconds < LEAST( %d, TIMESTAMPDIFF( SECOND, visited_at, %s ) ) )",
            $duration_seconds,
            $now,
            $now,
            $visit_id,
            $duration_seconds,
            $now
        ) );

        // Also advance the parent session's last_seen_at.
        //
        // The JS tracker already fires navigator.sendBeacon() on pagehide and
        // sends a heartbeat every 30 s via the duration endpoint.  Bots that
        // fetch pages without executing JavaScript never trigger this endpoint,
        // so their sessions keep last_seen_at = started_at.  Real human
        // visitors always trigger at least the final pagehide beacon.
        //
        // This distinction lets session quality queries filter out bot-like
        // sessions using: AND last_seen_at > started_at
        //
        // Only advance last_seen_at (never go backwards) to prevent a stale
        // delayed beacon from overwriting a fresher value set by a later page.
        $sessions_tbl = self::sessions_table();
        $visits_tbl   = self::visits_table();
        // Cache the table-existence check for the lifetime of this request
        // so repeated heartbeats (every 30 s) don't repeat the SHOW TABLES query.
        static $sessions_exist = null;
        if ( $sessions_exist === null ) {
            $sessions_exist = (bool) $wpdb->get_var(
                $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl )
            );
        }
        if ( $sessions_exist ) {
            $wpdb->query( $wpdb->prepare(
                "UPDATE {$sessions_tbl} s
                 INNER JOIN {$visits_tbl} v ON v.session_id = s.session_token
                 SET   s.last_seen_at = %s
                 WHERE v.id          = %d
                   AND %s            > s.last_seen_at",
                $now, $visit_id, $now
            ) );
        }

        return $updated > 0;
    }

    /**
     * Lightweight count of unique visitors active within the window — a single
     * COUNT(DISTINCT) rather than the full row fetch get_live_visitors() does.
     * Used by the dashboard widget's "online now" indicator; self-contained, so
     * it works regardless of whether the optional admin-bar module is enabled.
     */
    public static function count_live_visitors( int $minutes = 5 ): int {
        global $wpdb;
        $table  = self::visits_table();
        $cols   = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // last_active_at (a later heartbeat) is always >= visited_at when set, so
        // this OR matches the same rows as COALESCE(last_active_at, visited_at) >= cutoff
        // — but stays sargable: MySQL index-merges idx_last_active + idx_visited_at
        // where the COALESCE() form full-scans the table.
        $has_active = in_array( 'last_active_at', $cols, true );
        $active     = $has_active
            ? '(last_active_at >= %s OR visited_at >= %s)'
            : 'visited_at >= %s';
        $cutoff = date( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - ( $minutes * 60 ) );
        $params = $has_active ? array( $cutoff, $cutoff ) : array( $cutoff );
        return (int) $wpdb->get_var( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT COUNT(DISTINCT visitor_hash) FROM {$table}
             WHERE {$active} AND visitor_hash != 'migrated'",
            $params
        ) );
    }

    /**
     * Get visitors currently active on the site.
     *
     * A visitor is "live" if their last_active_at (set on each duration heartbeat)
     * or visited_at (for brand-new visits that haven't heartbeated yet) is within
     * the specified threshold.
     *
     * Returns one row per unique visitor showing the page they are currently
     * viewing (most recent visit), plus a pages_viewed count of how many
     * pages they have visited within the active window.
     *
     * @param  int $minutes  How many minutes to look back (default 5).
     * @return array         Array of objects.
     */
    public static function get_live_visitors( int $minutes = 5 ): array {
        global $wpdb;
        $table = self::visits_table();

        // Check if last_active_at column exists (schema upgrade may not have run)
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
        $has_last_active = in_array( 'last_active_at', $cols, true );
        $has_page_type   = in_array( 'page_type', $cols, true );

        $cutoff = date( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $minutes * 60 ) );

        // Expression that determines when a visit was last active.
        // Outer ORDER BY may use COALESCE (it sorts <=50 joined rows, no index
        // needed); the subquery WHERE must stay sargable — last_active_at is
        // always >= visited_at when set, so the OR selects the same rows as
        // COALESCE(...) >= cutoff while letting MySQL index-merge instead of
        // full-scanning the visits table.
        $active_expr = $has_last_active
            ? "COALESCE(v.last_active_at, v.visited_at)"
            : "v.visited_at";
        $active_where = $has_last_active
            ? "(last_active_at >= %s OR visited_at >= %s)"
            : "visited_at >= %s";

        $page_type_col   = $has_page_type ? 'v.page_type' : "'single' AS page_type";
        $last_active_col = $has_last_active ? 'v.last_active_at' : 'v.visited_at AS last_active_at';

        // Subquery: for each visitor_hash active in the window, find the
        // visit id of their most recent page view and count total pages.
        $params = $has_last_active ? array( $cutoff, $cutoff ) : array( $cutoff );
        $sql    = $wpdb->prepare(
            "SELECT v.id, v.post_id, {$page_type_col}, v.visited_at, v.visitor_hash,
                    v.device_type, v.browser, v.country_code,
                    v.duration_seconds,
                    {$last_active_col},
                    r.referrer_host,
                    latest.pages_viewed
             FROM {$table} v
             INNER JOIN (
                 SELECT visitor_hash,
                        MAX(id) AS max_id,
                        COUNT(*) AS pages_viewed
                 FROM {$table}
                 WHERE {$active_where}
                 GROUP BY visitor_hash
             ) latest ON v.id = latest.max_id
             LEFT JOIN " . self::referrers_table() . " r ON v.referrer_id = r.id
             ORDER BY {$active_expr} DESC
             LIMIT 50",
            $params
        );

        return $wpdb->get_results( $sql );
    }


}
