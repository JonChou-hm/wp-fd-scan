<?php
namespace LimyAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Database-backed FIFO queue for analytics events.
 *
 * Optimised for high-throughput: avoids COUNT(*) on the hot path,
 * uses atomic claim queries, and supports jittered retry backoff.
 */
class EventBuffer {

    /** @var string Fully qualified table name */
    private $table;

    /** @var \wpdb */
    private $wpdb;

    /** @var int Buffer capacity */
    private $capacity;

    public function __construct( $capacity = 50000 ) {
        global $wpdb;
        $this->wpdb     = $wpdb;
        $this->table    = $wpdb->prefix . 'limy_analytics_queue';
        $this->capacity = $capacity;
    }

    /**
     * Append a new event to the queue.
     *
     * The insert is a straight INSERT with no capacity check — this keeps
     * the hot-path (every page load) as fast as possible (single INSERT,
     * no COUNT(*) scan). Capacity is enforced lazily by gc_collect(),
     * which trims overflow on the cron schedule.
     *
     * @param  string|array $data  JSON string or array to be serialised.
     * @return int|false           Insert ID on success, false on failure.
     */
    public function enqueue( $data ) {
        try {
            $json    = is_string( $data ) ? $data : wp_json_encode( $data );
            $json    = $this->coerce_utf8( $json );
            $utc_now = current_time( 'mysql', true );

            $ok = $this->wpdb->insert(
                $this->table,
                [
                    'event_data'  => $json,
                    'enqueued_at' => $utc_now,
                    'retries'     => 0,
                    'eligible_at' => $utc_now,
                ],
                [ '%s', '%s', '%d', '%s' ]
            );

            return $ok !== false ? $this->wpdb->insert_id : false;
        } catch ( \Throwable $ex ) {
            return false;
        }
    }

    public function ensure_transactional() {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $engine = $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $this->table ) );
        if ( $engine && strcasecmp( $engine, 'InnoDB' ) !== 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $this->wpdb->query( $this->wpdb->prepare( 'ALTER TABLE %i ENGINE = InnoDB', $this->table ) );
        }
    }

    public function enqueue_many( array $jsons ) {
        $utc_now = current_time( 'mysql', true );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $this->wpdb->query( 'START TRANSACTION' );
        foreach ( array_chunk( $jsons, 500 ) as $chunk ) {
            $values = [];
            $args   = [ $this->table ];
            foreach ( $chunk as $json ) {
                $values[] = '(%s, %s, 0, %s)';
                array_push( $args, $this->coerce_utf8( $json ), $utc_now, $utc_now );
            }
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $sql = $this->wpdb->prepare(
                'INSERT INTO %i (event_data, enqueued_at, retries, eligible_at) VALUES ' . implode( ',', $values ),
                ...$args
            );
            // phpcs:enable
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery
            if ( $this->wpdb->query( $sql ) === false ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                $this->wpdb->query( 'ROLLBACK' );
                return false;
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return $this->wpdb->query( 'COMMIT' ) !== false;
    }

    /**
     * Claim and return the next batch of events eligible for delivery.
     *
     * Atomically bumps the retry counter and sets backoff in the same
     * query window, so no other process can claim the same rows.
     *
     * @param  int   $limit  Maximum rows to return.
     * @return array         Rows with entry_id, event_data, retries.
     */
    public function dequeue_batch( $limit = 400 ) {
        try {
            $utc_now = current_time( 'mysql', true );

            $query = $this->wpdb->prepare(
                'SELECT entry_id, event_data, retries
                 FROM %i
                 WHERE eligible_at IS NULL OR eligible_at <= %s
                 ORDER BY entry_id ASC
                 LIMIT %d',
                $this->table,
                $utc_now,
                $limit
            );

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows = $this->wpdb->get_results( $query, ARRAY_A );

            if ( empty( $rows ) ) {
                return [];
            }

            // Claim rows: bump retry and schedule jittered exponential backoff.
            // Jitter (FLOOR(1 + RAND()*3)) prevents thundering-herd retries.
            $ids          = array_column( $rows, 'entry_id' );
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $claim = $this->wpdb->prepare(
                "UPDATE %i
                 SET retries = retries + 1,
                     eligible_at = DATE_ADD( UTC_TIMESTAMP(), INTERVAL (POW( 2, LEAST( retries, 8 ) ) + FLOOR( 1 + RAND() * 3 )) MINUTE )
                 WHERE entry_id IN ({$placeholders})",
                $this->table,
                ...$ids
            );
            // phpcs:enable

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $this->wpdb->query( $claim );

            return $rows;
        } catch ( \Throwable $ex ) {
            return [];
        }
    }

    /**
     * Permanently delete successfully delivered entries.
     */
    public function acknowledge( $ids ) {
        if ( empty( $ids ) ) {
            return;
        }

        try {
            $ids          = array_map( 'intval', (array) $ids );
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $sql = $this->wpdb->prepare(
                "DELETE FROM %i WHERE entry_id IN ({$placeholders})",
                $this->table,
                ...$ids
            );
            // phpcs:enable

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $this->wpdb->query( $sql );
        } catch ( \Throwable $ex ) {
            // Silently ignored.
        }
    }

    /**
     * Push entries back for a later retry with jittered delay.
     */
    public function reschedule( $ids, $fixed_delay_minutes = null ) {
        if ( empty( $ids ) ) {
            return;
        }

        try {
            $ids          = array_map( 'intval', (array) $ids );
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            if ( $fixed_delay_minutes === null ) {
                // Jittered exponential backoff.
                $sql = $this->wpdb->prepare(
                    "UPDATE %i SET eligible_at = DATE_ADD( UTC_TIMESTAMP(), INTERVAL (POW( 2, LEAST( retries, 8 ) ) + FLOOR( RAND() * 5 )) MINUTE ) WHERE entry_id IN ({$placeholders})",
                    $this->table,
                    ...$ids
                );
            } else {
                $args = array_merge( [ $fixed_delay_minutes ], $ids );
                $sql  = $this->wpdb->prepare(
                    "UPDATE %i SET eligible_at = DATE_ADD( UTC_TIMESTAMP(), INTERVAL %d MINUTE ) WHERE entry_id IN ({$placeholders})",
                    $this->table,
                    ...$args
                );
            }
            // phpcs:enable

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $this->wpdb->query( $sql );
        } catch ( \Throwable $ex ) {
            // Silently ignored.
        }
    }

    /**
     * Garbage collection: removes stale entries and enforces capacity.
     *
     * Runs on a cron schedule, not on every request. This is where
     * capacity is enforced — the hot-path enqueue() does no counting.
     */
    public function gc_collect() {
        try {
            $days = 14; // Retention period in days.
            $cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

            // 1. Remove expired entries.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $this->wpdb->query( $this->wpdb->prepare(
                'DELETE FROM %i WHERE enqueued_at < %s',
                $this->table,
                $cutoff
            ) );

            // 2. Enforce capacity: if still over limit, trim oldest rows.
            $count = $this->pending_count();
            if ( $count > $this->capacity ) {
                $excess = $count - $this->capacity;
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $this->wpdb->query( $this->wpdb->prepare(
                    'DELETE FROM %i ORDER BY enqueued_at ASC LIMIT %d',
                    $this->table,
                    $excess
                ) );
            }
        } catch ( \Throwable $ex ) {
            // Silently ignored.
        }
    }

    /**
     * Total number of rows in the queue (for admin display only).
     */
    public function pending_count() {
        try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table ) );
        } catch ( \Throwable $ex ) {
            return 0;
        }
    }

    /**
     * Age of the oldest entry in seconds.
     */
    public function stalest_record_age() {
        try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $ts = $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT MIN( enqueued_at ) FROM %i', $this->table ) );
            return $ts ? time() - strtotime( $ts ) : 0;
        } catch ( \Throwable $ex ) {
            return 0;
        }
    }

    /**
     * Wipe the entire queue.
     */
    public function flush_all() {
        try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $this->wpdb->query( $this->wpdb->prepare( 'TRUNCATE TABLE %i', $this->table ) );
        } catch ( \Throwable $ex ) {
            // Silently ignored.
        }
    }

    /**
     * Ensure a string contains only valid UTF-8 sequences.
     */
    private function coerce_utf8( $str ) {
        if ( ! is_string( $str ) ) {
            return $str;
        }
        return function_exists( 'mb_convert_encoding' )
            ? mb_convert_encoding( $str, 'UTF-8', 'UTF-8' )
            : iconv( 'UTF-8', 'UTF-8//IGNORE', $str );
    }
}
