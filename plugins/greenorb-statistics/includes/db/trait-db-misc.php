<?php
/**
 * GreenOrbStatistics_DB_Misc — Geo backfill & media report queries.
 * Extracted from class-database.php for maintainability; composed into
 * GreenOrbStatistics_Database via `use`. Public API (GreenOrbStatistics_Database::*) unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait GreenOrbStatistics_DB_Misc {

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics DB layer: direct, uncached queries over the plugin's custom tables are intentional (live time-series aggregates are not object-cacheable and must hit the DB). All table names come from $wpdb->prefix via self::*_table() helpers (never user input); every dynamic value is bound through $wpdb->prepare() with %s/%d. The PreparedSQL / UnescapedDBParameter flags are false positives on that safe table-name interpolation, and the placeholder-count flags are false positives on prepare() calls whose argument lists are assembled conditionally at runtime.

    // ── Geo Backfill ─────────────────────────────────────────────────────────

    /**
     * Count visit rows that have no country_code.
     *
     * @return int
     */
    public static function count_visits_without_geo(): int {
        global $wpdb;
        $table = self::visits_table();
        // Exclude legacy 'migrated' placeholder rows — they are not real visits.
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE country_code IS NULL AND visitor_hash != 'migrated'" );
    }

    /**
     * The finer-than-country location columns present on the visits table:
     * town, region, postcode and map position. The country is not among them.
     *
     * @return string[]
     */
    private static function city_detail_columns(): array {
        global $wpdb;
        $cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM `" . self::visits_table() . "`" );
        return array_values( array_intersect( array( 'city_name', 'region_name', 'postal_code', 'latitude', 'longitude' ), $cols ) );
    }

    /**
     * SQL condition: the row holds any finer-than-country location detail.
     *
     * @param string[] $cols From city_detail_columns() — fixed names, never input.
     */
    private static function city_detail_where( array $cols ): string {
        return implode( ' OR ', array_map( static function ( $c ) { return "`{$c}` IS NOT NULL"; }, $cols ) );
    }

    /**
     * Number of stored visits that hold any finer-than-country location detail.
     */
    public static function count_city_detail(): int {
        global $wpdb;
        $cols = self::city_detail_columns();
        if ( ! $cols ) {
            return 0;
        }
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `" . self::visits_table() . "` WHERE " . self::city_detail_where( $cols ) );
    }

    /**
     * Remove the town, region, postcode and map position from stored visits,
     * keeping the country — the "Clear stored city data" button, for owners who
     * switch to country-only and want their history to match. Irreversible.
     *
     * Batched, and bounded by a time budget so a large table can't run a
     * request into a host's execution limit; the return value says how many
     * rows were cleared, and count_city_detail() afterwards says whether any
     * remain (pressing the button again finishes the job).
     *
     * @param  float $budget Seconds to keep going before stopping.
     * @return int           Visit rows cleared.
     */
    public static function clear_city_detail( float $budget = 20.0 ): int {
        global $wpdb;
        $cols = self::city_detail_columns();
        if ( ! $cols ) {
            return 0;
        }
        $table    = self::visits_table();
        $set      = implode( ', ', array_map( static function ( $c ) { return "`{$c}` = NULL"; }, $cols ) );
        $where    = self::city_detail_where( $cols );
        $deadline = microtime( true ) + $budget;
        $total    = 0;
        do {
            $changed = (int) $wpdb->query( "UPDATE `{$table}` SET {$set} WHERE {$where} LIMIT 5000" );
            $total  += max( 0, $changed );
        } while ( $changed > 0 && microtime( true ) < $deadline );
        return $total;
    }

    /**
     * Count visit rows that have no country_code but belong to a visitor_hash
     * that has at least one other visit WITH a country_code.
     *
     * These are the rows that the backfill can fill in — same visitor visited
     * both before and after the geo database was installed.
     *
     * @return int
     */
    public static function count_backfillable_visits(): int {
        global $wpdb;
        $table = self::visits_table();

        return (int) $wpdb->get_var(
            "SELECT COUNT(*)
               FROM {$table}
              WHERE country_code IS NULL
                AND visitor_hash IN (
                    SELECT DISTINCT visitor_hash
                      FROM {$table}
                     WHERE country_code IS NOT NULL
                )"
        );
    }

    /**
     * Retroactively fill geo data for visits where country_code IS NULL,
     * using the most recent known geo data from the same visitor.
     *
     * WHY THIS WORKS
     * ──────────────
     * GreenOrbStatistics never stores raw IP addresses (GDPR by design). Raw IPs are
     * used transiently at visit-record time and immediately discarded. This
     * means the standard "re-lookup every IP in the new database" approach is
     * not possible here.
     *
     * What IS possible: the visitor_hash identifies the same person across
     * multiple visits. If a visitor has some visits with known geo data (made
     * after the database was installed) and some without (made before), we can
     * copy the known data to the blank rows. Same person = same country is a
     * safe and accurate assumption for the vast majority of visitors.
     *
     * WHAT GETS FILLED IN
     * ───────────────────
     * country_code, city_name, region_name, latitude, longitude,
     * postal_code — all copied from the most recent visit that has a country_code.
     * In country-only mode (Geo_Detector::country_only()) just country_code.
     *
     * WHAT STAYS BLANK
     * ────────────────
     * Visits where ALL records for that visitor_hash have no geo data cannot be
     * backfilled — there is simply no known location to copy from. These are
     * typically one-time visitors who never returned after the database was set up.
     *
     * @param  int $batch_size  Number of distinct visitor_hashes to process per call.
     *                          Keep this ≤ 500 for shared hosting safety.
     * @return int              Number of visit rows updated.
     */
    public static function run_geo_backfill( int $batch_size = 500 ): int {
        global $wpdb;
        $table = self::visits_table();

        // Detect whether the extended geo columns exist (added in DB version 13).
        static $extra_cols = null;
        if ( $extra_cols === null ) {
            $all_cols   = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
            $extra_cols = array(
                'city'    => in_array( 'city_name',    $all_cols, true ),
                'region'  => in_array( 'region_name',  $all_cols, true ),
                'lat'     => in_array( 'latitude',     $all_cols, true ),
                'lng'     => in_array( 'longitude',    $all_cols, true ),
                'postal'  => in_array( 'postal_code',  $all_cols, true ),
            );
        }

        // Which finer-than-country columns to copy. None in country-only mode:
        // a donor visit recorded before that mode was switched on may still
        // carry a town, and copying it would put city detail back onto rows
        // the owner asked to keep at country level.
        $copy = GreenOrbStatistics_Geo_Detector::country_only()
            ? array_fill_keys( array_keys( $extra_cols ), false )
            : $extra_cols;

        // ── Step 1: find a batch of visitor_hashes that have both NULL and
        //    non-NULL country rows ─────────────────────────────────────────────
        $candidates = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT v1.visitor_hash
               FROM {$table} v1
              WHERE v1.country_code IS NULL
                AND EXISTS (
                    SELECT 1
                      FROM {$table} v2
                     WHERE v2.visitor_hash = v1.visitor_hash
                       AND v2.country_code IS NOT NULL
                )
              LIMIT %d",
            $batch_size
        ) );

        if ( empty( $candidates ) ) {
            return 0;
        }

        // ── Step 2: for each candidate, look up the most recent geo data and
        //    UPDATE all their NULL-country rows ────────────────────────────────
        $total_updated = 0;

        // Build the geo SELECT column list dynamically
        $geo_select_cols = 'country_code';
        if ( $copy['city']   ) $geo_select_cols .= ', city_name';
        if ( $copy['region'] ) $geo_select_cols .= ', region_name';
        if ( $copy['lat']    ) $geo_select_cols .= ', latitude';
        if ( $copy['lng']    ) $geo_select_cols .= ', longitude';
        if ( $copy['postal'] ) $geo_select_cols .= ', postal_code';

        foreach ( $candidates as $hash ) {
            // Most recent visit with known geo for this visitor
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $geo = $wpdb->get_row( $wpdb->prepare(
                "SELECT {$geo_select_cols}
                   FROM {$table}
                  WHERE visitor_hash = %s
                    AND country_code IS NOT NULL
                  ORDER BY visited_at DESC
                  LIMIT 1",
                $hash
            ) );

            if ( ! $geo || empty( $geo->country_code ) ) {
                continue;
            }

            // Build SET clause dynamically
            $set_parts = array(
                'country_code = %s',
            );
            $set_values = array( $geo->country_code );

            if ( $copy['city'] ) {
                $set_parts[] = 'city_name = %s';
                $set_values[] = $geo->city_name ?? null;
            }
            if ( $copy['region'] ) {
                $set_parts[] = 'region_name = %s';
                $set_values[] = $geo->region_name ?? null;
            }
            if ( $copy['lat'] ) {
                $set_parts[] = 'latitude = %s';
                $set_values[] = $geo->latitude ?? null;
            }
            if ( $copy['lng'] ) {
                $set_parts[] = 'longitude = %s';
                $set_values[] = $geo->longitude ?? null;
            }
            if ( $copy['postal'] ) {
                $set_parts[] = 'postal_code = %s';
                $set_values[] = $geo->postal_code ?? null;
            }

            $set_clause = implode( ', ', $set_parts );
            $set_values[] = $hash; // for the WHERE clause

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $rows = (int) $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table}
                        SET {$set_clause}
                      WHERE visitor_hash = %s
                        AND country_code IS NULL",
                    $set_values
                )
            );

            $total_updated += $rows;
        }

        return $total_updated;
    }


    // ── Media Report queries ─────────────────────────────────────────────────

    /**
     * Daily plays and downloads for the media report trend chart.
     * Returns one row per calendar day with play_count and download_count.
     */
    public static function get_media_daily_chart( string $from, string $to, string $event_type = '', string $event_target = '' ): array {
        global $wpdb;
        $events = self::events_table();

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array();

        $type_clause = self::media_type_clause( $event_type );
        $target_sql  = $event_target !== '' ? ' AND event_target = %s' : '';
        $args        = $event_target !== '' ? array( $from, $to, $event_target ) : array( $from, $to );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(occurred_at)              AS event_date,
                    SUM(event_type = 'play')        AS play_count,
                    SUM(event_type = 'download')    AS download_count
             FROM {$events}
             WHERE {$type_clause}
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY){$target_sql}
             GROUP BY DATE(occurred_at)
             ORDER BY event_date ASC",
            $args
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly plays and downloads for the media report "today" trend chart
     * and the peak-hours chart (all non-today ranges).
     * Returns one row per hour (0-23) with play_count and download_count.
     */
    public static function get_media_hourly_chart( string $from, string $to, string $event_type = '', string $event_target = '' ): array {
        global $wpdb;
        $events = self::events_table();

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array();

        $type_clause = self::media_type_clause( $event_type );
        $target_sql  = $event_target !== '' ? ' AND event_target = %s' : '';
        $args        = $event_target !== '' ? array( $from, $to, $event_target ) : array( $from, $to );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(occurred_at)               AS hour_of_day,
                    SUM(event_type = 'play')         AS play_count,
                    SUM(event_type = 'download')     AS download_count
             FROM {$events}
             WHERE {$type_clause}
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY){$target_sql}
             GROUP BY HOUR(occurred_at)
             ORDER BY hour_of_day ASC",
            $args
        ) );
        return $rows ?: array();
    }

    /**
     * Summary totals for the media report stat tiles.
     */
    public static function get_media_summary( string $from, string $to, string $event_type = '', string $event_target = '' ): object {
        global $wpdb;
        $events = self::events_table();

        $empty = (object) array(
            'total_plays'     => 0,
            'total_downloads' => 0,
            'unique_visitors' => 0,
        );

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return $empty;

        $type_clause = self::media_type_clause( $event_type );
        $target_sql  = $event_target !== '' ? ' AND event_target = %s' : '';
        $args        = $event_target !== '' ? array( $from, $to, $event_target ) : array( $from, $to );

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                SUM(event_type = 'play')                       AS total_plays,
                SUM(event_type = 'download')                   AS total_downloads,
                COUNT(DISTINCT visitor_hash)                   AS unique_visitors
             FROM {$events}
             WHERE {$type_clause}
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY){$target_sql}",
            $args
        ) );

        return $row ?? $empty;
    }

    /**
     * Top media tracks/files, with separate play and download counts.
     * Ordered by total_events DESC by default; caller can pass a whitelisted column.
     */
    public static function get_media_top_tracks(
        string $from,
        string $to,
        int    $limit      = 20,
        string $orderby    = 'total_events',
        string $event_type = ''
    ): array {
        global $wpdb;
        $events = self::events_table();

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array();

        $allowed = array( 'total_events', 'play_count', 'download_count', 'unique_visitors' );
        if ( ! in_array( $orderby, $allowed, true ) ) $orderby = 'total_events';
        $limit       = max( 1, min( 100, $limit ) );
        $type_clause = self::media_type_clause( $event_type );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                event_target,
                SUM(event_type = 'play')         AS play_count,
                SUM(event_type = 'download')     AS download_count,
                COUNT(*)                         AS total_events,
                COUNT(DISTINCT visitor_hash)     AS unique_visitors
             FROM {$events}
             WHERE {$type_clause}
               AND event_target != ''
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY event_target
             ORDER BY {$orderby} DESC, unique_visitors DESC
             LIMIT %d",
            $from, $to, $limit
        ) );
        return $rows ?: array();
    }

    /**
     * For each media target, resolve the page it was played/downloaded from
     * most often in the range — the track's "home" page.
     *
     * The Top-Tracks tables aggregate one row per event_target, but a track can
     * be played across several pages; this picks the single post_id that accounts
     * for the most events per target so the row can link to where the track lives
     * rather than to the raw media URL.  Anchored to the parent visit (events have
     * no page column of their own), so bot-filtering already applied to the visit
     * carries through.
     *
     * @param  string[] $targets  event_target values to resolve (deduped internally).
     * @param  string   $from     Y-m-d date (inclusive).
     * @param  string   $to       Y-m-d date (inclusive).
     * @return array<string,int>  event_target => post_id, only for targets with a match.
     */
    public static function get_media_top_pages_for_targets( array $targets, string $from, string $to ): array {
        global $wpdb;

        // strlen as a filter callback keeps '0' (which a bare truthiness filter
        // would drop) — spelled out so the string-only contract is explicit.
        $targets = array_values( array_unique( array_filter(
            array_map( 'strval', $targets ),
            static fn( string $t ): bool => $t !== ''
        ) ) );
        if ( empty( $targets ) ) return array();

        $events = self::events_table();
        $visits = self::visits_table();

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array();

        $placeholders = implode( ',', array_fill( 0, count( $targets ), '%s' ) );
        $args         = array_merge( $targets, array( $from, $to ) );

        // ORDER BY count DESC means the first row seen per target (below) is its
        // most-played page; ties break arbitrarily but deterministically enough.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT e.event_target AS event_target, v.post_id AS post_id, COUNT(*) AS c
             FROM {$events} e
             INNER JOIN {$visits} v ON v.id = e.visit_id
             WHERE e.event_target IN ({$placeholders})
               AND v.post_id > 0
               AND e.occurred_at >= %s
               AND e.occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY e.event_target, v.post_id
             ORDER BY c DESC",
            $args
        ) );

        $map = array();
        foreach ( (array) $rows as $r ) {
            $target = (string) $r->event_target;
            if ( ! isset( $map[ $target ] ) ) {
                $map[ $target ] = (int) $r->post_id;
            }
        }
        return $map;
    }

    /**
     * Visitors who triggered at least one play or download in the range.
     * Joined to visits via event visit_id for accurate device / geo context.
     */
    public static function get_media_visitors_list(
        string $from,
        string $to,
        int    $limit      = 50,
        int    $offset     = 0,
        string $orderby    = 'last_event',
        string $order      = 'DESC',
        string $event_type = '',
        string $event_target = ''
    ): array {
        global $wpdb;
        $events   = self::events_table();
        $visits   = self::visits_table();

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array();

        $allowed = array(
            'last_event', 'first_event',
            'play_count', 'download_count', 'total_events',
            'unique_tracks', 'country_code', 'device_type',
        );
        if ( ! in_array( $orderby, $allowed, true ) ) $orderby = 'last_event';
        $order       = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';
        $limit       = max( 1, min( 200, $limit ) );
        $offset      = max( 0, $offset );
        $type_clause = self::media_type_clause( $event_type );
        $target_sql  = $event_target !== '' ? ' AND e.event_target = %s' : '';
        $args        = $event_target !== ''
            ? array( $from, $to, $event_target, $limit, $offset )
            : array( $from, $to, $limit, $offset );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                e.visitor_hash,
                SUM(e.event_type = 'play')                                             AS play_count,
                SUM(e.event_type = 'download')                                         AS download_count,
                COUNT(*)                                                               AS total_events,
                COUNT(DISTINCT e.event_target)                                         AS unique_tracks,
                MIN(e.occurred_at)                                                     AS first_event,
                MAX(e.occurred_at)                                                     AS last_event,
                SUBSTRING_INDEX(GROUP_CONCAT(v.country_code ORDER BY e.occurred_at DESC SEPARATOR ','), ',', 1) AS country_code,
                SUBSTRING_INDEX(GROUP_CONCAT(v.device_type  ORDER BY e.occurred_at DESC SEPARATOR ','), ',', 1) AS device_type,
                (SELECT COUNT(*) FROM {$visits} vt WHERE vt.visitor_hash = e.visitor_hash AND vt.visitor_hash != 'migrated') AS total_site_views
             FROM {$events} e
             INNER JOIN {$visits} v ON v.id = e.visit_id
             WHERE {$type_clause}
               AND e.occurred_at >= %s
               AND e.occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY){$target_sql}
               AND e.visitor_hash != 'migrated'
             GROUP BY e.visitor_hash
             ORDER BY {$orderby} {$order}
             LIMIT %d OFFSET %d",
            $args
        ) );
        return $rows ?: array();
    }

    /**
     * Count of distinct visitors who triggered at least one play or download.
     */
    public static function count_media_visitors( string $from, string $to, string $event_type = '', string $event_target = '' ): int {
        global $wpdb;
        $events = self::events_table();

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return 0;

        $type_clause = self::media_type_clause( $event_type );
        $target_sql  = $event_target !== '' ? ' AND event_target = %s' : '';
        $args        = $event_target !== '' ? array( $from, $to, $event_target ) : array( $from, $to );

        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT visitor_hash)
             FROM {$events}
             WHERE {$type_clause}
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY){$target_sql}
               AND visitor_hash != 'migrated'",
            $args
        ) );
    }

    /**
     * Build a safe SQL fragment for filtering by media event type.
     * Uses hardcoded strings only — no user input reaches the query.
     */
    private static function media_type_clause( string $event_type ): string {
        if ( $event_type === 'play' )     return "event_type = 'play'";
        if ( $event_type === 'download' ) return "event_type = 'download'";
        return "event_type IN ('play', 'download')";
    }

    // ── Form submissions (event_type = 'form') ───────────────────────────────

    /**
     * Summary totals for form-submission events in a date range.
     *
     * @return object  total_submissions, unique_visitors, unique_forms (all int).
     */
    public static function get_form_summary( string $from, string $to ): object {
        global $wpdb;
        $events = self::events_table();

        $empty = (object) array(
            'total_submissions' => 0,
            'unique_visitors'   => 0,
            'unique_forms'      => 0,
        );

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return $empty;

        $row = $wpdb->get_row( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT COUNT(*)                     AS total_submissions,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors,
                    COUNT(DISTINCT event_target) AS unique_forms
             FROM {$events}
             WHERE event_type = 'form'
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)",
            $from, $to
        ) );

        return $row ?? $empty;
    }

    /**
     * Submissions grouped by form name, most-submitted first. meta_sample
     * carries one row's event_meta so the provider can be derived in PHP
     * (every submission of a given form shares the same provider).
     *
     * @param  int $limit  Max forms to return (1-500).
     * @return array<int, object{event_target: string, submissions: string, unique_visitors: string, last_submitted: string|null, meta_sample: string|null}>
     */
    public static function get_form_top_forms( string $from, string $to, int $limit = 100 ): array {
        global $wpdb;
        $events = self::events_table();

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array();

        $limit = max( 1, min( 500, $limit ) );
        $rows  = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT event_target,
                    COUNT(*)                     AS submissions,
                    COUNT(DISTINCT visitor_hash) AS unique_visitors,
                    MAX(occurred_at)             AS last_submitted,
                    MAX(event_meta)              AS meta_sample
             FROM {$events}
             WHERE event_type = 'form'
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY event_target
             ORDER BY submissions DESC, last_submitted DESC
             LIMIT %d",
            $from, $to, $limit
        ) );
        return $rows ?: array();
    }

    /**
     * Daily submission counts for the trend chart. Aliased to summary_date /
     * total_views so the result plugs straight into Chart_Helper::line_chart().
     *
     * @return \stdClass[]  Rows with summary_date (Y-m-d) and total_views (int).
     */
    public static function get_form_daily_chart( string $from, string $to ): array {
        global $wpdb;
        $events = self::events_table();

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT DATE(occurred_at) AS summary_date,
                    COUNT(*)          AS total_views
             FROM {$events}
             WHERE event_type = 'form'
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY DATE(occurred_at)
             ORDER BY summary_date ASC",
            $from, $to
        ) );
        return $rows ?: array();
    }

    /**
     * Hourly form submissions for a single day — the single-day counterpart
     * of get_form_daily_chart(), so the Forms trend chart can switch to
     * hour-by-hour like every other trend chart.
     *
     * @return \stdClass[] Rows with hour_of_day, total_views.
     */
    public static function get_form_hourly_chart( string $date ): array {
        global $wpdb;
        $events = self::events_table();

        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT HOUR(occurred_at) AS hour_of_day,
                    COUNT(*)          AS total_views
             FROM {$events}
             WHERE event_type = 'form'
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY hour_of_day
             ORDER BY hour_of_day ASC",
            $date, $date
        ) );
        return $rows ?: array();
    }

    // ── Filtered-traffic log (greenorb_statistics_exclusions) ─────────────────────────

    /**
     * Count one rejected hit. Aggregate only — one row per day per reason,
     * incremented in place; no PII, no URLs. Self-guards (no-op) while the
     * table doesn't exist yet (upgrade pending), with the existence check
     * cached for the request since this sits on the hit-recording hot path.
     */
    public static function record_exclusion( string $reason ): void {
        global $wpdb;
        $table = self::exclusions_table();

        static $table_exists = null;
        if ( $table_exists === null ) {
            $table_exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        }
        if ( ! $table_exists ) {
            return;
        }

        $reason = substr( sanitize_key( $reason ), 0, 32 );
        if ( $reason === '' ) {
            return;
        }

        $wpdb->query( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "INSERT INTO {$table} (exclusion_date, reason, count)
             VALUES (%s, %s, 1)
             ON DUPLICATE KEY UPDATE count = count + 1",
            current_time( 'Y-m-d' ), $reason
        ) );
    }

    /**
     * Filtered-traffic totals by reason for the settings panel.
     *
     * @param  int $days  Window size in days, today inclusive (1-90).
     * @return array<string, array{today: int, window: int}>  Keyed by reason,
     *                     ordered by window count descending.
     */
    public static function get_exclusion_summary( int $days = 7 ): array {
        global $wpdb;
        $table = self::exclusions_table();

        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
            return array();
        }

        $days  = max( 1, min( 90, $days ) );
        $today = current_time( 'Y-m-d' );
        $from  = gmdate( 'Y-m-d', (int) strtotime( $today . ' -' . ( $days - 1 ) . ' days' ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT reason,
                    SUM(count)                                   AS window_count,
                    SUM(CASE WHEN exclusion_date = %s THEN count ELSE 0 END) AS today_count
             FROM {$table}
             WHERE exclusion_date BETWEEN %s AND %s
             GROUP BY reason
             ORDER BY window_count DESC",
            $today, $from, $today
        ) );

        $out = array();
        foreach ( $rows as $r ) {
            $out[ (string) $r->reason ] = array(
                'today'  => (int) $r->today_count,
                'window' => (int) $r->window_count,
            );
        }
        return $out;
    }

    /**
     * Exclusion reasons that mean "automated traffic was blocked", as opposed
     * to the owner's own privacy/housekeeping choices (dnt, gpc, no_consent,
     * excluded_role/ip/country/cookie, data_centre, invalid_token). The Overview receipt line and
     * the email report's filtered line both read this list — keep it the
     * single source of truth so the two receipts can never disagree.
     *
     * @return string[]
     */
    public static function bot_exclusion_reasons(): array {
        return array(
            'bot_pattern', 'headless_ua', 'empty_ua', 'suspicious_ua', 'bad_engine',
            'client_hints', 'bot_signals', 'rate_limited', 'daily_limit', 'blocked_visitor',
            'referrer_spam', 'cross_site', 'custom_bot',
        );
    }

    /**
     * Human-readable labels for every exclusion reason, keyed by reason code.
     * Single source of truth for the Settings → Bot Filtering panel and the
     * Overview "Bot activity" panel, so the two never drift apart.
     *
     * @return array<string, string>
     */
    public static function exclusion_reason_labels(): array {
        return array(
            'bot_pattern'     => '🤖 Known bots (signature list)',
            'headless_ua'     => '👻 Headless browsers',
            'empty_ua'        => '⬜ Empty user agent',
            'suspicious_ua'   => '⚠️ Suspicious user agent',
            'bad_engine'      => '⚙️ No browser engine',
            'client_hints'    => '🔎 Missing client hints',
            'bot_signals'     => '📡 Headless JS signals',
            'rate_limited'    => '⏱ Rate limited',
            'daily_limit'     => '📅 Daily hit cap',
            'blocked_visitor' => '🚷 Blocked visitor',
            'referrer_spam'   => '🗑 Referrer spam',
            'cross_site'      => '🔗 Sent from another website',
            'custom_bot'      => '✍️ Your bot keywords',
            'invalid_token'   => '🎫 Invalid/stale page token (page cache)',
            'excluded_ip'     => '🚫 Excluded IPs (your settings)',
            'excluded_country' => '🌍 Excluded countries (your settings)',
            'data_centre'     => '🏢 Data-centre networks (your settings)',
            'excluded_role'   => '👤 Excluded roles (your settings)',
            'excluded_cookie' => '🍪 Excluded browsers (exclude-me cookie)',
            'dnt'             => '🛡 Do Not Track honoured',
            'gpc'             => '🛡 Global Privacy Control honoured',
            'no_consent'      => '🛡 No tracking consent',
        );
    }

    /**
     * Total hits rejected as automated traffic in a date range (inclusive).
     *
     * @param  string $from  Start date (Y-m-d)
     * @param  string $to    End date (Y-m-d)
     * @return int
     */
    public static function get_bot_filtered_count( string $from, string $to ): int {
        global $wpdb;
        $table = self::exclusions_table();

        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
            return 0;
        }

        $reasons      = self::bot_exclusion_reasons();
        $placeholders = implode( ',', array_fill( 0, count( $reasons ), '%s' ) );

        return (int) $wpdb->get_var( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT COALESCE(SUM(count), 0)
             FROM {$table}
             WHERE exclusion_date BETWEEN %s AND %s
               AND reason IN ({$placeholders})",
            $from, $to, ...$reasons
        ) );
    }

    /**
     * Filtered-traffic breakdown for an arbitrary date range, split into bot
     * rejections vs the owner's own privacy/housekeeping exclusions. Powers the
     * Ask-AI "filtered traffic" ability (get_exclusion_summary is fixed-window).
     *
     * @param  string $from  Start date (Y-m-d)
     * @param  string $to    End date (Y-m-d)
     * @return array{from:string,to:string,total_bot_filtered:int,total_excluded:int,bot_reasons:array<int,array{reason:string,label:string,count:int}>,privacy_reasons:array<int,array{reason:string,label:string,count:int}>}
     */
    public static function get_exclusion_breakdown( string $from, string $to ): array {
        global $wpdb;
        $table   = self::exclusions_table();
        $labels  = self::exclusion_reason_labels();
        $bot_set = self::bot_exclusion_reasons();

        $out = array(
            'from'               => $from,
            'to'                 => $to,
            'total_bot_filtered' => 0,
            'total_excluded'     => 0,
            'bot_reasons'        => array(),
            'privacy_reasons'    => array(),
        );

        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
            return $out;
        }

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT reason, SUM(count) AS total
             FROM {$table}
             WHERE exclusion_date BETWEEN %s AND %s
             GROUP BY reason
             ORDER BY total DESC",
            $from, $to
        ) );

        foreach ( (array) $rows as $r ) {
            $reason = (string) $r->reason;
            $count  = (int) $r->total;
            $entry  = array(
                'reason' => $reason,
                'label'  => $labels[ $reason ] ?? $reason,
                'count'  => $count,
            );
            $out['total_excluded'] += $count;
            if ( in_array( $reason, $bot_set, true ) ) {
                $out['total_bot_filtered'] += $count;
                $out['bot_reasons'][]       = $entry;
            } else {
                $out['privacy_reasons'][] = $entry;
            }
        }

        return $out;
    }

    /**
     * Daily bot-filtered hit counts across a date range, for the Bot Filtering
     * report's trend chart. Bot reasons only (privacy/housekeeping exclusions
     * excluded). Rows are sparse — only dates that had rejections appear.
     *
     * @param  string $from  Start date (Y-m-d)
     * @param  string $to    End date (Y-m-d)
     * @return array<int, object{exclusion_date: string, total: int|string}>
     */
    public static function get_daily_bot_filtered( string $from, string $to ): array {
        global $wpdb;
        $table = self::exclusions_table();

        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
            return array();
        }

        $reasons      = self::bot_exclusion_reasons();
        $placeholders = implode( ',', array_fill( 0, count( $reasons ), '%s' ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT exclusion_date, SUM(count) AS total
             FROM {$table}
             WHERE exclusion_date BETWEEN %s AND %s
               AND reason IN ({$placeholders})
             GROUP BY exclusion_date
             ORDER BY exclusion_date ASC",
            $from, $to, ...$reasons
        ) );

        return $rows ?: array();
    }

    /**
     * View count grouped by day of week for a date range.
     * MySQL DAYOFWEEK: 1 = Sunday … 7 = Saturday.
     *
     * @return array  Rows with day_of_week (int 1-7) and view_count (int).
     */
    public static function get_dow_distribution( string $from, string $to ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DAYOFWEEK(visited_at) AS day_of_week, COUNT(id) AS view_count
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
             GROUP BY day_of_week
             ORDER BY day_of_week ASC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );
        return $rows ?: array();
    }

    /**
     * Most recent individual page view rows — used by the Overview activity feed.
     *
     * @param  int   $limit  Max rows to return (capped at 100).
     * @return array         Rows with id, post_id, page_type, visited_at,
     *                       country_code, device_type, browser.
     */
    public static function get_recent_page_views( int $limit = 20 ): array {
        global $wpdb;
        $limit = max( 1, min( 100, $limit ) );
        $visits    = self::visits_table();
        $referrers = self::referrers_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are internal.
        $rows  = $wpdb->get_results( $wpdb->prepare(
            "SELECT v.id, v.post_id, v.page_type, v.search_query, v.visited_at,
                    v.visitor_hash, v.country_code, v.device_type, v.browser,
                    r.referrer_host, r.referrer_type
             FROM {$visits} v
             LEFT JOIN {$referrers} r ON r.id = v.referrer_id
             WHERE v.visitor_hash != 'migrated'
             ORDER BY v.visited_at DESC, v.id DESC
             LIMIT %d",
            $limit
        ) );
        return $rows ?: array();
    }

}
