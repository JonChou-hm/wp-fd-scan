<?php
/**
 * GreenOrbStatistics_Events
 *
 * Data access layer for the greenorb_statistics_events table.  Events are engagement
 * actions that happen *inside* a visit — downloads, audio/video plays,
 * outbound link clicks, and scroll-depth milestones.
 *
 * Every event is anchored to a specific visit_id so that:
 *   • bot-filtering that already ran for the visit automatically applies
 *   • contextual columns (device, country, page_type, referrer) can be
 *     pulled via JOIN without being duplicated
 *   • pruning a visit deletes its events (orphan sweep lives in
 *     GreenOrbStatistics_Database::prune_old_visits)
 *
 * Nothing outside this class should INSERT into greenorb_statistics_events directly.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_Events {

    /**
     * Canonical list of event types.  Anything else is rejected at the
     * REST boundary and by record().
     */
    const TYPE_DOWNLOAD  = 'download';
    const TYPE_PLAY      = 'play';
    const TYPE_OUTBOUND  = 'outbound';
    const TYPE_SCROLL    = 'scroll';
    const TYPE_AFFILIATE = 'affiliate';
    const TYPE_CLICK     = 'click';

    /**
     * Whitelist used by is_valid_type() and the REST endpoint.
     *
     * Developers can register their own event types via the
     * `greenorb_statistics_event_types` filter and then fire them from the front end with
     * window.greenorbStatistics.track( type, target, value, meta ) — e.g. to record form
     * submissions:
     *
     *   add_filter( 'greenorb_statistics_event_types', fn( $t ) => array_merge( $t, [ 'form' ] ) );
     *   // JS, on submit:  window.greenorbStatistics.track( 'form', 'contact-form-7' );
     *
     * Custom types are lower-cased, stripped to [a-z0-9_], and capped at 32 chars.
     *
     * @return string[]
     */
    public static function allowed_types(): array {
        $types = array(
            self::TYPE_DOWNLOAD,
            self::TYPE_PLAY,
            self::TYPE_OUTBOUND,
            self::TYPE_SCROLL,
            self::TYPE_AFFILIATE,
            self::TYPE_CLICK,
        );

        $custom = apply_filters( 'greenorb_statistics_event_types', array() );
        if ( is_array( $custom ) ) {
            foreach ( $custom as $t ) {
                $t = strtolower( preg_replace( '/[^a-z0-9_]/i', '', (string) $t ) );
                if ( $t !== '' && strlen( $t ) <= 32 ) {
                    $types[] = $t;
                }
            }
        }

        return array_values( array_unique( $types ) );
    }

    /**
     * @return bool True iff $type is one of the known event types.
     */
    public static function is_valid_type( string $type ): bool {
        return in_array( $type, self::allowed_types(), true );
    }


    // ── Insert ──────────────────────────────────────────────────────────

    /**
     * Record a single event.
     *
     * The caller is responsible for having already verified that:
     *   • $visit_id belongs to a row in greenorb_statistics_visits
     *   • the request carries a valid dur_token for that visit_id
     *   • the event_type is on the whitelist
     *
     * We still perform defensive re-validation here in case the helper is
     * called from places other than the REST handler in future.
     *
     * @param  int         $visit_id      The parent visit row.
     * @param  string      $visitor_hash  Denormalised from the visit row.
     * @param  string      $event_type    One of the TYPE_* constants.
     * @param  string      $event_target  URL, filename, or resource id (max 500).
     * @param  int|null    $event_value   Optional numeric payload (scroll %, play
     *                                    position in seconds, etc.).
     * @param  array|null  $event_meta    Optional associative array, JSON-encoded.
     * @return int|false                  Inserted event id, or false on failure.
     */
    public static function record(
        int $visit_id,
        string $visitor_hash,
        string $event_type,
        string $event_target = '',
        ?int $event_value = null,
        ?array $event_meta = null
    ) {
        if ( $visit_id <= 0 )              return false;
        if ( $visitor_hash === '' )        return false;
        if ( ! self::is_valid_type( $event_type ) ) return false;

        // Cap event_target to the column width to keep the INSERT deterministic
        // — the DB would truncate silently in non-strict mode anyway, but
        // doing it here means the stored value matches what the caller gave us.
        if ( strlen( $event_target ) > 500 ) {
            $event_target = substr( $event_target, 0, 500 );
        }

        // Normalise meta → compact JSON or null.
        $meta_json = null;
        if ( is_array( $event_meta ) && ! empty( $event_meta ) ) {
            $encoded = wp_json_encode( $event_meta );
            // wp_json_encode returns false on failure (e.g. non-UTF-8 bytes).
            if ( is_string( $encoded ) && strlen( $encoded ) <= 65535 ) {
                $meta_json = $encoded;
            }
        }

        global $wpdb;

        // Resolve the sessions table row id — stored for future session-level
        // event aggregation. Gracefully skipped if the sessions table isn't ready.
        $session_row_id = null;
        $sessions_tbl   = GreenOrbStatistics_Database::sessions_table();
        $visits_tbl     = GreenOrbStatistics_Database::visits_table();
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sessions_tbl ) ) ) {
            $session_token = $wpdb->get_var( $wpdb->prepare(
                "SELECT session_id FROM {$visits_tbl} WHERE id = %d LIMIT 1",
                $visit_id
            ) );
            if ( $session_token ) {
                $session_row_id = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM {$sessions_tbl} WHERE session_token = %s LIMIT 1",
                    $session_token
                ) ) ?: null;
            }
        }

        $data = array(
            'visit_id'     => $visit_id,
            'session_id'   => $session_row_id,
            'visitor_hash' => $visitor_hash,
            'event_type'   => $event_type,
            'event_target' => $event_target,
            'event_value'  => $event_value,
            'event_meta'   => $meta_json,
            'occurred_at'  => current_time( 'mysql' ),
        );
        $formats = array(
            '%d',          // visit_id
            $session_row_id === null ? null : '%d',  // session_id
            '%s',          // visitor_hash
            '%s',          // event_type
            '%s',          // event_target
            $event_value === null ? null : '%d',
            $meta_json   === null ? null : '%s',
            '%s',          // occurred_at
        );

        $result = $wpdb->insert( GreenOrbStatistics_Database::events_table(), $data, $formats );
        if ( $result === false ) {
            GreenOrbStatistics_Error_Store::log( 'event_insert', $wpdb->last_error );
            return false;
        }
        return (int) $wpdb->insert_id;
    }


    // ── Read helpers ────────────────────────────────────────────────────

    /**
     * Look up a visit's visitor_hash without loading the whole row.  Used by
     * the REST endpoint to avoid a round trip.
     */
    public static function get_visitor_hash_for_visit( int $visit_id ): ?string {
        if ( $visit_id <= 0 ) return null;
        global $wpdb;
        $hash = $wpdb->get_var( $wpdb->prepare(
            "SELECT visitor_hash FROM " . GreenOrbStatistics_Database::visits_table() . "
             WHERE id = %d LIMIT 1",
            $visit_id
        ) );
        return $hash ? (string) $hash : null;
    }

    /**
     * Top N event targets of a given type inside a date range.
     * Used by reports for "Top Downloads", "Top Outbound", etc.
     *
     * @param  string $event_type  One of the TYPE_* constants.
     * @param  string $from        Y-m-d date (inclusive).
     * @param  string $to          Y-m-d date (inclusive).
     * @param  int    $limit       Max rows to return.
     * @return array               [ { event_target, count } … ]
     */
    public static function get_top_targets(
        string $event_type,
        string $from,
        string $to,
        int $limit = 10
    ): array {
        if ( ! self::is_valid_type( $event_type ) ) return array();
        $limit = max( 1, min( 500, $limit ) );

        global $wpdb;
        $events = GreenOrbStatistics_Database::events_table();
        $visits = GreenOrbStatistics_Database::visits_table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT e.event_target,
                    COUNT(*)                        AS count,
                    COUNT(DISTINCT v.visitor_hash)  AS unique_visitors
             FROM {$events} e
             LEFT JOIN {$visits} v ON v.id = e.visit_id
             WHERE e.event_type = %s
               AND e.occurred_at >= %s
               AND e.occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY e.event_target
             ORDER BY count DESC, unique_visitors DESC
             LIMIT %d",
            $event_type, $from, $to, $limit
        ) );
        return $rows ?: array();
    }

    /**
     * Map media targets to the permalink of the page they were played/downloaded
     * from most often (the track's "home" page), for the given range.
     *
     * Wraps GreenOrbStatistics_Database::get_media_top_pages_for_targets() and turns the
     * winning post_id into a public permalink, skipping targets whose top page is
     * missing or not publicly viewable.  Used by the Top-Tracks tables to link a
     * track to where it lives rather than to the raw media URL.
     *
     * @param  string[] $targets  event_target values.
     * @param  string   $from     Y-m-d date (inclusive).
     * @param  string   $to       Y-m-d date (inclusive).
     * @return array<string,string>  event_target => permalink, only where resolvable.
     */
    public static function get_source_pages( array $targets, string $from, string $to ): array {
        $post_map = GreenOrbStatistics_Database::get_media_top_pages_for_targets( $targets, $from, $to );
        if ( empty( $post_map ) ) return array();

        $urls = array();
        foreach ( $post_map as $target => $post_id ) {
            $post = get_post( $post_id );
            if ( ! $post || ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) continue;
            $link = get_permalink( $post );
            if ( $link ) $urls[ (string) $target ] = $link;
        }
        return $urls;
    }

    /**
     * Click events of a given type grouped by target link or by visitor
     * country, with an optional country filter.  Powers the AI assistant's
     * `tracked-clicks` ability — the country dimension comes from the parent
     * visit row (visits.country_code), so bot-filtering and geo detection
     * that already ran for the visit apply automatically.
     *
     * @param  string $event_type  One of the TYPE_* constants.
     * @param  string $from        Y-m-d date (inclusive).
     * @param  string $to          Y-m-d date (inclusive).
     * @param  string $group_by    'target' (per link) or 'country'.
     * @param  string $country     Optional ISO 3166-1 alpha-2 filter (e.g. 'GB').
     * @param  int    $limit       Max rows to return (1-200).
     * @return stdClass[]          Grouped by target:  [ { event_target, clicks, unique_visitors } … ]
     *                             Grouped by country: [ { country_code, clicks, unique_visitors } … ]
     */
    public static function get_clicks_breakdown(
        string $event_type,
        string $from,
        string $to,
        string $group_by = 'target',
        string $country = '',
        int $limit = 15
    ): array {
        if ( ! self::is_valid_type( $event_type ) ) return array();
        $limit = max( 1, min( 200, $limit ) );

        global $wpdb;
        $events = GreenOrbStatistics_Database::events_table();
        $visits = GreenOrbStatistics_Database::visits_table();

        $select = $group_by === 'country'
            ? "COALESCE(v.country_code, '') AS country_code"
            : 'e.event_target';
        $group  = $group_by === 'country' ? 'v.country_code' : 'e.event_target';

        $where  = 'e.event_type = %s
               AND e.occurred_at >= %s
               AND e.occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)';
        $args   = array( $event_type, $from, $to );
        if ( $country !== '' ) {
            $where .= ' AND v.country_code = %s';
            $args[] = $country;
        }
        $args[] = $limit;

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT {$select},
                    COUNT(*)                        AS clicks,
                    COUNT(DISTINCT e.visitor_hash)  AS unique_visitors
             FROM {$events} e
             INNER JOIN {$visits} v ON v.id = e.visit_id
             WHERE {$where}
             GROUP BY {$group}
             ORDER BY clicks DESC, unique_visitors DESC
             LIMIT %d",
            ...$args
        ) );
        return $rows ?: array();
    }

    /**
     * All events for a specific visit, ordered by time.
     * Used by the visitor-detail timeline.
     */
    public static function get_by_visit( int $visit_id ): array {
        if ( $visit_id <= 0 ) return array();
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, event_type, event_target, event_value, event_meta, occurred_at
             FROM " . GreenOrbStatistics_Database::events_table() . "
             WHERE visit_id = %d
             ORDER BY occurred_at ASC, id ASC",
            $visit_id
        ) );
        return $rows ?: array();
    }

    /**
     * Scroll-depth distribution for a given post over a date range.
     * Returns counts per milestone: [ 25 => 40, 50 => 25, 75 => 15, 100 => 5 ].
     */
    public static function get_scroll_distribution(
        int $post_id,
        string $from,
        string $to
    ): array {
        if ( $post_id <= 0 ) return array();
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT e.event_value AS milestone, COUNT(*) AS count
             FROM " . GreenOrbStatistics_Database::events_table() . " e
             INNER JOIN " . GreenOrbStatistics_Database::visits_table() . " v
                     ON v.id = e.visit_id
             WHERE e.event_type = %s
               AND v.post_id    = %d
               AND e.occurred_at >= %s
               AND e.occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY e.event_value",
            self::TYPE_SCROLL, $post_id, $from, $to
        ), ARRAY_A );

        $dist = array( 25 => 0, 50 => 0, 75 => 0, 100 => 0 );
        foreach ( $rows as $row ) {
            $m = (int) $row['milestone'];
            if ( isset( $dist[ $m ] ) ) {
                $dist[ $m ] = (int) $row['count'];
            }
        }
        return $dist;
    }

    /**
     * Scroll-depth distribution for a specific archive page type.
     */
    public static function get_scroll_distribution_for_archive(
        string $page_type,
        string $from,
        string $to
    ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT e.event_value AS milestone, COUNT(*) AS count
             FROM " . GreenOrbStatistics_Database::events_table() . " e
             INNER JOIN " . GreenOrbStatistics_Database::visits_table() . " v
                     ON v.id = e.visit_id
             WHERE e.event_type = %s
               AND v.page_type  = %s
               AND e.occurred_at >= %s
               AND e.occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY e.event_value",
            self::TYPE_SCROLL, $page_type, $from, $to
        ), ARRAY_A );

        $dist = array( 25 => 0, 50 => 0, 75 => 0, 100 => 0 );
        foreach ( $rows as $row ) {
            $m = (int) $row['milestone'];
            if ( isset( $dist[ $m ] ) ) {
                $dist[ $m ] = (int) $row['count'];
            }
        }
        return $dist;
    }

    /**
     * Site-wide scroll-depth distribution over a date range.
     *
     * Aggregates scroll milestone events across ALL posts so the Reports
     * dashboard can show a site-level engagement funnel.
     *
     * Returns counts per milestone: [ 25 => 400, 50 => 250, 75 => 150, 100 => 50 ].
     * A milestone with 0 means no visitor reached that depth (or the events
     * table is empty / the schema upgrade hasn't run yet).
     *
     * @param string $from  Y-m-d inclusive
     * @param string $to    Y-m-d inclusive
     * @return array        [ milestone(int) => count(int) ]
     */
    public static function get_scroll_distribution_sitewide(
        string $from,
        string $to
    ): array {
        global $wpdb;
        $events = GreenOrbStatistics_Database::events_table();

        // Resilience: if the table doesn't exist yet return empty silently.
        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array( 25 => 0, 50 => 0, 75 => 0, 100 => 0 );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT event_value AS milestone, COUNT(*) AS count
             FROM {$events}
             WHERE event_type = %s
               AND event_value IN (25, 50, 75, 100)
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY event_value",
            self::TYPE_SCROLL, $from, $to
        ), ARRAY_A );

        $dist = array( 25 => 0, 50 => 0, 75 => 0, 100 => 0 );
        foreach ( $rows as $row ) {
            $m = (int) $row['milestone'];
            if ( isset( $dist[ $m ] ) ) {
                $dist[ $m ] = (int) $row['count'];
            }
        }
        return $dist;
    }

    /**
     * Top N event targets of a given type that occurred during visits to a
     * specific post.  Joins with the visits table to filter by post_id.
     *
     * Used by the per-post detail page to show "Top Downloads on this post"
     * and "Top Plays on this post" without mixing in site-wide data.
     *
     * @param string $event_type  One of the TYPE_* constants.
     * @param int    $post_id     WordPress post ID.
     * @param string $from        Y-m-d inclusive.
     * @param string $to          Y-m-d inclusive.
     * @param int    $limit       Max rows (1-500).
     * @return array              [ { event_target, count } … ]
     */
    public static function get_top_targets_for_post(
        string $event_type,
        int $post_id,
        string $from,
        string $to,
        int $limit = 10
    ): array {
        if ( ! self::is_valid_type( $event_type ) ) return array();
        if ( $post_id <= 0 ) return array();
        $limit = max( 1, min( 500, $limit ) );

        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT e.event_target, COUNT(*) AS count
             FROM " . GreenOrbStatistics_Database::events_table() . " e
             INNER JOIN " . GreenOrbStatistics_Database::visits_table() . " v ON v.id = e.visit_id
             WHERE e.event_type = %s
               AND v.post_id    = %d
               AND e.occurred_at >= %s
               AND e.occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY e.event_target
             ORDER BY count DESC
             LIMIT %d",
            $event_type, $post_id, $from, $to, $limit
        ) );
        return $rows ?: array();
    }

    /**
     * Fetch all events for a set of visit IDs in one query, keyed by visit_id.
     *
     * Used by the visitor detail and session detail timelines to annotate each
     * visit row with its events — avoids N+1 queries when a visitor has many
     * page views.
     *
     * event_meta is selected because tracked-click chips show the clicked
     * element's href in their tooltip; it is the only caller that needs it.
     *
     * @param  int[]  $visit_ids  Array of visit primary keys.
     * @return array              [ visit_id(int) => [ event_row, … ] ]
     */
    public static function get_events_for_visits( array $visit_ids ): array {
        if ( empty( $visit_ids ) ) return array();

        global $wpdb;
        $events = GreenOrbStatistics_Database::events_table();

        // Resilience: skip silently if the table doesn't exist yet.
        $has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events ) );
        if ( ! $has_events ) return array();

        $visit_ids    = array_map( 'intval', $visit_ids );
        $placeholders = implode( ',', array_fill( 0, count( $visit_ids ), '%d' ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, visit_id, event_type, event_target, event_value, event_meta, occurred_at
             FROM {$events}
             WHERE visit_id IN ({$placeholders})
             ORDER BY visit_id ASC, occurred_at ASC, id ASC",
            ...$visit_ids
        ) );

        // Group rows by visit_id so callers can do a simple array lookup.
        $by_visit = array();
        foreach ( $rows ?: array() as $row ) {
            $vid = (int) $row->visit_id;
            $by_visit[ $vid ][] = $row;
        }
        return $by_visit;
    }

    /**
     * Total events of a given type in a range.  Used by dashboard tiles.
     */
    public static function count_in_range( string $event_type, string $from, string $to ): int {
        if ( ! self::is_valid_type( $event_type ) ) return 0;
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*)
             FROM " . GreenOrbStatistics_Database::events_table() . "
             WHERE event_type = %s
               AND occurred_at >= %s
               AND occurred_at <  DATE_ADD(%s, INTERVAL 1 DAY)",
            $event_type, $from, $to
        ) );
    }
}
