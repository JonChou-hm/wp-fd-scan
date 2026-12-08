<?php
/**
 * IOTC – HealthLoop Bridge
 *
 * Registers this plugin as a data provider on HealthLoop's public
 * `healthloop_data_providers` filter (see HealthLoop_Data_Providers in the
 * HealthLoop plugin for the integration contract). Registering the filter
 * is harmless when HealthLoop isn't installed — apply_filters() for it is
 * then simply never called.
 */

// Security: Prevent direct access to plugin files.
defined( 'ABSPATH' ) || exit;

class IOTC_HealthLoop_Bridge {

    public function __construct() {
        add_filter( 'healthloop_data_providers', array( $this, 'register_provider' ) );
    }

    /**
     * @param  array $providers Providers registered so far.
     * @return array
     */
    public function register_provider( $providers ) {
        $providers[] = array(
            'id'       => 'iotc',
            'label'    => __( 'Orphan Table Cleaner', 'intouch-orphan-table-cleaner' ),
            'callback' => array( __CLASS__, 'get_summary' ),
        );

        return $providers;
    }

    /**
     * HealthLoop provider callback: summarizes orphan-table cleanup
     * activity logged in the given period.
     *
     * @param  DateTime $since Period start.
     * @param  DateTime $until Period end.
     * @return array|null
     */
    public static function get_summary( DateTime $since, DateTime $until ) {
        global $wpdb;

        $table = IOTC_Event_Logger::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT event_type, table_name, size_mb, created_at FROM %i WHERE created_at BETWEEN %s AND %s ORDER BY created_at ASC",
                $table,
                $since->format( 'Y-m-d H:i:s' ),
                $until->format( 'Y-m-d H:i:s' )
            ),
            ARRAY_A
        );

        $earliest_raw = IOTC_Event_Logger::get_earliest_event_date();

        // True when part (or all) of the requested period falls before the
        // event log's coverage started — including an empty log, where
        // every period trivially predates it. An empty result set is only
        // a trustworthy "nothing happened" when the log's coverage fully
        // contains the requested period.
        $tracking_incomplete = ( null === $earliest_raw ) || ( $since < new DateTime( $earliest_raw ) );

        if ( empty( $rows ) && ! $tracking_incomplete ) {
            return null;
        }

        $counts = array(
            'trash'        => 0,
            'restore'      => 0,
            'force_delete' => 0,
            'optimize'     => 0,
            'auto_cleanup' => 0,
        );
        $space_freed = 0.0;
        $items       = array();

        foreach ( $rows as $row ) {
            $type = $row['event_type'];
            if ( isset( $counts[ $type ] ) ) {
                ++$counts[ $type ];
            }

            if ( in_array( $type, array( 'force_delete', 'auto_cleanup' ), true ) ) {
                $space_freed += (float) $row['size_mb'];
            }

            if ( 'force_delete' === $type && '' !== $row['table_name'] ) {
                $items[] = array(
                    'label' => $row['table_name'],
                    /* translators: %s: space freed, formatted */
                    'to'    => sprintf( __( '%s MB freed', 'intouch-orphan-table-cleaner' ), number_format_i18n( (float) $row['size_mb'], 2 ) ),
                );
            }
        }

        $summary_parts = array();

        if ( $counts['force_delete'] > 0 ) {
            $summary_parts[] = sprintf(
                /* translators: %d: number of tables */
                _n( '%d orphan table permanently deleted.', '%d orphan tables permanently deleted.', $counts['force_delete'], 'intouch-orphan-table-cleaner' ),
                $counts['force_delete']
            );
        }
        if ( $counts['trash'] > 0 ) {
            $summary_parts[] = sprintf(
                /* translators: %d: number of tables */
                _n( '%d orphan table suspended (dry run).', '%d orphan tables suspended (dry run).', $counts['trash'], 'intouch-orphan-table-cleaner' ),
                $counts['trash']
            );
        }
        if ( $counts['restore'] > 0 ) {
            $summary_parts[] = sprintf(
                /* translators: %d: number of tables */
                _n( '%d table restored.', '%d tables restored.', $counts['restore'], 'intouch-orphan-table-cleaner' ),
                $counts['restore']
            );
        }

        $optimize_runs = $counts['optimize'] + $counts['auto_cleanup'];
        if ( $optimize_runs > 0 ) {
            $summary_parts[] = sprintf(
                /* translators: %d: number of optimization runs */
                _n( '%d database optimization run.', '%d database optimization runs.', $optimize_runs, 'intouch-orphan-table-cleaner' ),
                $optimize_runs
            );
        }
        if ( $space_freed > 0 ) {
            $summary_parts[] = sprintf(
                /* translators: %s: space freed, formatted */
                __( '%s MB reclaimed.', 'intouch-orphan-table-cleaner' ),
                number_format_i18n( $space_freed, 2 )
            );
        }

        if ( $tracking_incomplete ) {
            $summary_parts[] = $earliest_raw
                ? sprintf(
                    /* translators: %s: date per-period tracking started */
                    __( 'Note: per-period tracking for this plugin starts on %s; any cleanup activity before that date is not reflected above. Lifetime totals remain available in the plugin settings but cannot be broken down by date.', 'intouch-orphan-table-cleaner' ),
                    wp_date( get_option( 'date_format' ), strtotime( $earliest_raw ) )
                )
                : __( 'Note: this plugin has not logged any per-period activity yet; any cleanup performed before this tracking was added is not reflected above. Lifetime totals remain available in the plugin settings but cannot be broken down by date.', 'intouch-orphan-table-cleaner' );
        }

        if ( empty( $summary_parts ) ) {
            return null;
        }

        return array(
            'summary' => implode( ' ', $summary_parts ),
            'metrics' => array(
                'orphan_tables_deleted'  => $counts['force_delete'],
                'orphan_tables_trashed'  => $counts['trash'],
                'orphan_tables_restored' => $counts['restore'],
                'optimization_runs'      => $optimize_runs,
                'space_freed_mb'         => round( $space_freed, 2 ),
                'items'                  => $items,
            ),
        );
    }
}
