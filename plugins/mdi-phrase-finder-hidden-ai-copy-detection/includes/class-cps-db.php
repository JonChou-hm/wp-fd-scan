<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FPFHACD_DB {

    /**
     * Object-cache group for all cached reads from the results table.
     */
    const CACHE_GROUP = 'fpfhacd_results';

    public static function create_table() {
        global $wpdb;
        $table   = $wpdb->prefix . FPFHACD_TABLE;
        $charset = $wpdb->get_charset_collate();

        // dbDelta() is a WP schema helper, not a $wpdb query method — PreparedSQL sniffs don't apply.
        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id     BIGINT(20) UNSIGNED NOT NULL,
            post_type   VARCHAR(50)  NOT NULL DEFAULT '',
            post_status VARCHAR(20)  NOT NULL DEFAULT '',
            post_title  TEXT         NOT NULL,
            post_url    TEXT         NOT NULL,
            phrase      VARCHAR(500) NOT NULL DEFAULT '',
            match_count INT(11)      NOT NULL DEFAULT 0,
            source      VARCHAR(100) NOT NULL DEFAULT '',
            scanned_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY post_id (post_id),
            KEY phrase  (phrase(100))
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        self::maybe_upgrade_table();
    }

    /**
     * Add any columns missing from older installs.
     *
     * Gated by a stored version check so the SHOW TABLES / SHOW COLUMNS /
     * ALTER TABLE queries only run once per version bump — not on every load.
     */
    public static function maybe_upgrade_table() {
        global $wpdb;

        if ( get_option( 'fpfhacd_db_version' ) === FPFHACD_VERSION ) {
            return;
        }

        $table = $wpdb->prefix . FPFHACD_TABLE;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SHOW TABLES schema check; runs only on a version bump; no wpdb API equivalent; caching table existence is not meaningful.
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return; // Table doesn't exist yet; create_table() handles that path.
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- SHOW COLUMNS schema introspection; runs only on version bump; no wpdb API; $table = $wpdb->prefix + plugin constant, no user input.
        $columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}", 0 );

        if ( ! in_array( 'post_url', $columns, true ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- ALTER TABLE schema migration; no wpdb API; $table = $wpdb->prefix + plugin constant, no user input.
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN post_url TEXT NOT NULL AFTER post_title" );
        }

        update_option( 'fpfhacd_db_version', FPFHACD_VERSION );
    }

    public static function clear_results() {
        global $wpdb;
        $table = $wpdb->prefix . FPFHACD_TABLE;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- TRUNCATE has no wpdb API equivalent; $table = $wpdb->prefix + plugin constant, no user input; cache is invalidated by bump_last_changed() immediately after.
        $wpdb->query( "TRUNCATE TABLE {$table}" );
        self::bump_last_changed();
    }

    public static function insert_result( $data ) {
        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . FPFHACD_TABLE,
            array(
                'post_id'     => absint( $data['post_id'] ),
                'post_type'   => sanitize_text_field( $data['post_type'] ),
                'post_status' => sanitize_text_field( $data['post_status'] ),
                'post_title'  => sanitize_text_field( $data['post_title'] ),
                'post_url'    => esc_url_raw( $data['post_url'] ?? '' ),
                'phrase'      => sanitize_text_field( $data['phrase'] ),
                'match_count' => absint( $data['match_count'] ),
                'source'      => sanitize_text_field( $data['source'] ),
                'scanned_at'  => current_time( 'mysql' ),
            ),
            array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
        );
        self::bump_last_changed();
    }

    public static function get_results( $args = array() ) {
        global $wpdb;
        $table = $wpdb->prefix . FPFHACD_TABLE;

        $defaults = array(
            'per_page'  => 50,
            'page'      => 1,
            'phrase'    => '',
            'post_type' => '',
            'orderby'   => 'scanned_at',
            'order'     => 'DESC',
        );
        $args = wp_parse_args( $args, $defaults );

        $cache_key = 'results_' . md5( wp_json_encode( $args ) ) . '_' . self::get_last_changed();
        $cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
        if ( false !== $cached ) {
            return $cached;
        }

        $where  = array( '1=1' );
        $params = array();

        if ( $args['phrase'] ) {
            $where[]  = 'phrase LIKE %s';
            $params[] = '%' . $wpdb->esc_like( $args['phrase'] ) . '%';
        }
        if ( $args['post_type'] ) {
            $where[]  = 'post_type = %s';
            $params[] = $args['post_type'];
        }

        $where_sql = implode( ' AND ', $where );
        $offset    = ( $args['page'] - 1 ) * $args['per_page'];
        $orderby   = sanitize_sql_orderby( $args['orderby'] . ' ' . $args['order'] ) ?: 'scanned_at DESC';

        /*
         * The sniff codes below are suppressed for this entire query block because:
         *   - Queries target the plugin's own custom table only.
         *   - $table     = $wpdb->prefix + plugin constant; contains no user input.
         *   - $where_sql is built exclusively from hardcoded SQL fragments ('1=1',
         *     'phrase LIKE %s', 'post_type = %s'). User-supplied values ($phrase,
         *     $post_type) are in $params, always passed through $wpdb->prepare().
         *   - $orderby   is sanitized via sanitize_sql_orderby() before use.
         *   - The no-$params ternary branch passes a plain string where WHERE = '1=1'
         *     and there are no values to prepare; the data branch always uses prepare().
         *   - Result-level caching is handled by wp_cache_get/set in this method.
         *
         * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
         */
        $total = $wpdb->get_var( $params
            ? $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params )
            : "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}"
        );

        $rows = $wpdb->get_results( $params
            ? $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} LIMIT %d OFFSET %d", array_merge( $params, array( $args['per_page'], $offset ) ) )
            : $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} LIMIT %d OFFSET %d", $args['per_page'], $offset )
        );
        // phpcs:enable

        $result = array( 'total' => (int) $total, 'rows' => $rows );
        wp_cache_set( $cache_key, $result, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS );

        return $result;
    }

    public static function delete_results_for_post( $post_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->delete() on the plugin's own custom table; cache is invalidated by bump_last_changed() immediately after.
        $wpdb->delete( $wpdb->prefix . FPFHACD_TABLE, array( 'post_id' => absint( $post_id ) ), array( '%d' ) );
        self::bump_last_changed();
    }

    /**
     * Grouped by page: one row per post, all phrases combined.
     */
    public static function get_results_by_page( $args = array() ) {
        global $wpdb;
        $table = $wpdb->prefix . FPFHACD_TABLE;

        $defaults = array( 'per_page' => 50, 'page' => 1, 'phrase' => '', 'post_type' => '' );
        $args = wp_parse_args( $args, $defaults );

        $cache_key = 'by_page_' . md5( wp_json_encode( $args ) ) . '_' . self::get_last_changed();
        $cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
        if ( false !== $cached ) {
            return $cached;
        }

        $where = array( '1=1' ); $params = array();
        if ( $args['phrase'] ) { $where[] = 'phrase LIKE %s'; $params[] = '%' . $wpdb->esc_like( $args['phrase'] ) . '%'; }
        if ( $args['post_type'] ) { $where[] = 'post_type = %s'; $params[] = $args['post_type']; }
        $where_sql = implode( ' AND ', $where );
        $offset    = ( $args['page'] - 1 ) * $args['per_page'];

        // When a phrase filter is active, only matching phrases are concatenated
        // (so the "Phrases Found" cell reflects the filter rather than every phrase).
        $sql = "SELECT post_id, post_title, post_type, post_status, post_url,
                       GROUP_CONCAT(DISTINCT phrase ORDER BY phrase SEPARATOR '||') AS phrases,
                       SUM(match_count) AS total_matches,
                       COUNT(DISTINCT phrase) AS phrase_count,
                       MAX(scanned_at) AS scanned_at
                FROM {$table}
                WHERE {$where_sql}
                GROUP BY post_id, post_title, post_type, post_status, post_url
                ORDER BY total_matches DESC
                LIMIT %d OFFSET %d";

        /*
         * Same security justification as get_results(): plugin's own table; $table and
         * $where_sql contain no user input; user values are in $params via prepare();
         * $sql is a hardcoded template string with %d LIMIT/OFFSET placeholders;
         * result-level caching wraps this entire method.
         *
         * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
         */
        $total = (int) $wpdb->get_var( $params
            ? $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$table} WHERE {$where_sql}", $params )
            : "SELECT COUNT(DISTINCT post_id) FROM {$table} WHERE {$where_sql}"
        );

        $rows = $wpdb->get_results( $params
            ? $wpdb->prepare( $sql, array_merge( $params, array( $args['per_page'], $offset ) ) )
            : $wpdb->prepare( $sql, $args['per_page'], $offset )
        );
        // phpcs:enable

        $result = array( 'total' => $total, 'rows' => $rows );
        wp_cache_set( $cache_key, $result, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS );

        return $result;
    }

    /**
     * Grouped by phrase: one row per phrase, count + affected pages.
     */
    public static function get_results_by_phrase( $args = array() ) {
        global $wpdb;
        $table = $wpdb->prefix . FPFHACD_TABLE;

        $defaults = array( 'per_page' => 100, 'page' => 1, 'phrase' => '', 'post_type' => '' );
        $args = wp_parse_args( $args, $defaults );
        $offset = ( $args['page'] - 1 ) * $args['per_page'];

        $cache_key = 'by_phrase_' . md5( wp_json_encode( $args ) ) . '_' . self::get_last_changed();
        $cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
        if ( false !== $cached ) {
            return $cached;
        }

        $where = array( '1=1' ); $params = array();
        if ( $args['phrase'] ) { $where[] = 'phrase LIKE %s'; $params[] = '%' . $wpdb->esc_like( $args['phrase'] ) . '%'; }
        if ( $args['post_type'] ) { $where[] = 'post_type = %s'; $params[] = $args['post_type']; }
        $where_sql = implode( ' AND ', $where );

        $sql = "SELECT phrase,
                       COUNT(DISTINCT post_id) AS page_count,
                       SUM(match_count) AS total_matches
                FROM {$table}
                WHERE {$where_sql}
                GROUP BY phrase
                ORDER BY total_matches DESC
                LIMIT %d OFFSET %d";

        /*
         * Same security justification as get_results(): plugin's own table; $table and
         * $where_sql contain no user input; user values are in $params via prepare();
         * $sql is a hardcoded template string with %d LIMIT/OFFSET placeholders;
         * result-level caching wraps this entire method.
         *
         * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
         */
        $total = (int) $wpdb->get_var( $params
            ? $wpdb->prepare( "SELECT COUNT(DISTINCT phrase) FROM {$table} WHERE {$where_sql}", $params )
            : "SELECT COUNT(DISTINCT phrase) FROM {$table} WHERE {$where_sql}"
        );

        $rows = $wpdb->get_results( $params
            ? $wpdb->prepare( $sql, array_merge( $params, array( $args['per_page'], $offset ) ) )
            : $wpdb->prepare( $sql, $args['per_page'], $offset )
        );
        // phpcs:enable

        $result = array( 'total' => $total, 'rows' => $rows );
        wp_cache_set( $cache_key, $result, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS );

        return $result;
    }

    public static function get_summary() {
        global $wpdb;
        $table = $wpdb->prefix . FPFHACD_TABLE;

        $cache_key = 'summary_' . self::get_last_changed();
        $cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
        if ( false !== $cached ) {
            return $cached;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- aggregate COUNT on plugin's own custom table; $table = $wpdb->prefix + plugin constant, no user input; result caching wraps this method.
        $total_flags = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- same justification as above.
        $total_posts = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$table}" );

        $summary = array(
            'total_flags'  => $total_flags,
            'total_posts'  => $total_posts,
            'last_scanned' => (int) get_option( 'fpfhacd_last_scan_ts', 0 ),
        );

        wp_cache_set( $cache_key, $summary, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS );

        return $summary;
    }

    /**
     * Returns a token that changes whenever the results table is written to.
     * Folding this into every cache key gives us automatic, group-wide
     * invalidation without having to flush the whole cache group by hand.
     */
    private static function get_last_changed() {
        $last_changed = wp_cache_get( 'last_changed', self::CACHE_GROUP );
        if ( false === $last_changed ) {
            $last_changed = (string) microtime( true );
            wp_cache_set( 'last_changed', $last_changed, self::CACHE_GROUP );
        }
        return $last_changed;
    }

    private static function bump_last_changed() {
        wp_cache_set( 'last_changed', (string) microtime( true ), self::CACHE_GROUP );
    }
}