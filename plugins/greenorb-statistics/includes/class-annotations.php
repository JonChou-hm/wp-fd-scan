<?php
/**
 * GreenOrbStatistics_Annotations
 *
 * CRUD layer for chart annotations — user-defined events marked on date-based
 * charts so traffic changes can be correlated with real-world events
 * (e.g. "Published new album", "Price changed", "Google update").
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_Annotations {

    public static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'greenorb_statistics_annotations';
    }

    /**
     * Fetch all annotations whose date falls within [from, to].
     * Returns stdClass rows ordered by annotation_date ASC.
     */
    public static function get_for_range( string $from, string $to ): array {
        global $wpdb;
        return (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM " . self::table() . "
             WHERE annotation_date BETWEEN %s AND %s
             ORDER BY annotation_date ASC",
            $from,
            $to
        ) );
    }

    /**
     * Fetch every annotation, most recent first.
     */
    public static function get_all(): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        return (array) $wpdb->get_results(
            "SELECT * FROM " . self::table() . " ORDER BY annotation_date DESC, id DESC"
        );
    }

    /**
     * Insert a new annotation.
     *
     * @return int|false  New row ID on success, false on failure.
     */
    public static function save( string $date, string $label, string $color = '#e87200' ) {
        global $wpdb;

        $safe_color = sanitize_hex_color( $color );
        if ( ! $safe_color ) {
            $safe_color = '#e87200';
        }

        $ok = $wpdb->insert(
            self::table(),
            array(
                'annotation_date' => $date,
                'label'           => wp_strip_all_tags( $label ),
                'color'           => $safe_color,
                'created_by'      => get_current_user_id(),
                'created_at'      => current_time( 'mysql' ),
            ),
            array( '%s', '%s', '%s', '%d', '%s' )
        );

        return $ok ? (int) $wpdb->insert_id : false;
    }

    /**
     * Delete an annotation by its ID.
     */
    public static function delete( int $id ): bool {
        global $wpdb;
        return (bool) $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
    }
}
