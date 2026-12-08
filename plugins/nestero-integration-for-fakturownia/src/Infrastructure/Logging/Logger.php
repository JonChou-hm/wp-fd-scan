<?php

/**
 * Operations logger.
 *
 * @package Nestero\Fakturownia\Infrastructure\Logging
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Logging;

use Nestero\Fakturownia\Infrastructure\Persistence\DateFilter;

/**
 * Persists operational logs to the database.
 */
final class Logger
{
    /**
     * Default log retention, in days.
     *
     * Dwa tygodnie nie wystarczały: pytanie „czemu faktura z zeszłego miesiąca
     * nie poszła" trafiało na pustą tabelę. Wartość była też wpisana w pięciu
     * miejscach — z czego jedno zapisywało 30 zamiast 14.
     */
    public const DEFAULT_RETENTION_DAYS = 90;

    /**
     * Rows read per query by `each()`.
     */
    private const BATCH = 500;

    private Redactor $redactor;

    public function __construct()
    {
        $this->redactor = new Redactor();
    }

    /**
     * Log an operation.
     *
     * @param array<string, mixed> $context
     */
    public function log(
        string $operation,
        array $context = array(),
        ?int $order_id = null,
        ?int $invoice_row_id = null,
        ?int $remote_id = null,
        ?string $state = null,
        ?int $http_code = null,
        ?int $duration_ms = null,
        int $attempt = 1,
        ?string $error_code = null,
        ?string $message = null,
        ?string $level = null
    ): void {
        global $wpdb;

        $level = $level ?? ( $error_code !== null ? 'error' : 'info' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(
            $wpdb->prefix . 'nestero_fakt_logs',
            array(
                'created_at'     => gmdate( 'Y-m-d H:i:s' ),
                'level'          => $level,
                'channel'        => 'api',
                'operation'      => sanitize_text_field( $operation ),
                'order_id'       => $order_id,
                'invoice_row_id' => $invoice_row_id,
                'remote_id'      => $remote_id,
                'state'          => $state !== null ? sanitize_text_field( $state ) : null,
                'http_code'      => $http_code,
                'duration_ms'    => $duration_ms,
                'attempt'        => $attempt,
                'error_code'     => $error_code !== null ? sanitize_text_field( $error_code ) : null,
                'message'        => $message !== null ? sanitize_text_field( Redactor::scrubEmails( Redactor::scrubText( wp_specialchars_decode( $message, ENT_QUOTES ) ) ) ) : null,
                'context'        => wp_json_encode( $this->redactor->redact( $context ) ),
            ),
            array(
                '%s',
                '%s',
                '%s',
                '%s',
                '%d',
                '%d',
                '%d',
                '%s',
                '%d',
                '%d',
                '%d',
                '%s',
                '%s',
                '%s',
            )
        );
    }

    /**
     * Log something the shop owner should look at, without it being a failure.
     *
     * Rozjazd kwot czy faktura po terminie to nie błąd wystawienia — dokument
     * powstał — ale w historii ma się wyróżniać spośród zwykłych wpisów.
     *
     * @param array<string, mixed> $context
     */
    public function warning( string $operation, array $context, ?int $order_id, ?int $invoice_row_id, string $message ): void
    {
        $this->log( $operation, $context, $order_id, $invoice_row_id, null, null, null, null, 1, null, $message, 'warning' );
    }

    /**
     * Last reason each order was skipped for, by order ID.
     *
     * @param array<int, int> $order_ids
     * @return array<int, string> Zamówienie => kod powodu.
     */
    public function lastSkipReasons( array $order_ids ): array
    {
        global $wpdb;

        $order_ids = array_values( array_unique( array_filter( array_map( 'intval', $order_ids ) ) ) );

        if ( count( $order_ids ) === 0 ) {
            return array();
        }

        $marks = implode( ',', array_fill( 0, count( $order_ids ), '%d' ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT order_id, context FROM {$wpdb->prefix}nestero_fakt_logs WHERE operation = 'invoice_skipped' AND order_id IN ($marks) ORDER BY id ASC", $order_ids ), ARRAY_A );

        $reasons = array();

        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            $context = json_decode( (string) $row['context'], true );

            if ( is_array( $context ) && isset( $context['reason'] ) ) {
                $reasons[ (int) $row['order_id'] ] = sanitize_key( (string) $context['reason'] );
            }
        }

        return $reasons;
    }

    /**
     * Find recent log entries.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findRecent( int $limit = 20, ?string $level = null ): array
    {
        global $wpdb;

        if ( $level !== null ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}nestero_fakt_logs WHERE level = %s ORDER BY created_at DESC LIMIT %d",
                    $level,
                    $limit
                ),
                ARRAY_A
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}nestero_fakt_logs ORDER BY created_at DESC LIMIT %d",
                    $limit
                ),
                ARRAY_A
            );
        }

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Find recent log entries for a single order (metabox mini-log, FR-O-08).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findRecentForOrder( int $order_id, int $limit = 10 ): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}nestero_fakt_logs WHERE order_id = %d ORDER BY created_at DESC LIMIT %d",
                $order_id,
                $limit
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Find log entries with optional filters and pagination.
     *
     * Supported filters: level, operation, order_id, date_from, date_to.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function findFiltered(
        array $filters = array(),
        string $orderby = 'created_at',
        string $order = 'DESC',
        int $limit = 20,
        int $offset = 0
    ): array {
        global $wpdb;

        list( $where, $args ) = $this->buildLogFilters( $filters );

        $orderby = $this->sanitizeLogOrderBy( $orderby );
        $order   = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';

        $args[] = $limit;
        $args[] = $offset;

        $sql = "SELECT * FROM {$wpdb->prefix}nestero_fakt_logs
                WHERE {$where}
                ORDER BY {$orderby} {$order}
                LIMIT %d OFFSET %d";

        // Identyfikatory (tabela, kolumna sortowania, kierunek) pochodzą z
        // zamkniętych list w tej klasie, a każda wartość od użytkownika jest
        // placeholderem podstawianym przez prepare() tuż niżej.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Count log entries matching the given filters.
     *
     * @param array<string, mixed> $filters
     */
    public function countFiltered( array $filters = array() ): int
    {
        global $wpdb;

        list( $where, $args ) = $this->buildLogFilters( $filters );

        $sql = "SELECT COUNT(*) FROM {$wpdb->prefix}nestero_fakt_logs WHERE {$where}";

        // Identyfikatory (tabela, kolumna sortowania, kierunek) pochodzą z
        // zamkniętych list w tej klasie, a każda wartość od użytkownika jest
        // placeholderem podstawianym przez prepare() tuż niżej.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $count = count( $args ) > 0 ? $wpdb->get_var( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_var( $sql );

        return is_numeric( $count ) ? (int) $count : 0;
    }

    /**
     * Every log entry matching the filters, oldest first, read in batches.
     *
     * Kursor po `id`, nie OFFSET: w trakcie eksportu sklep dalej pisze do logu,
     * a przesunięcie liczone od góry tabeli gubiłoby albo dublowało wiersze.
     * Pamięć nie rośnie z liczbą wpisów — w pamięci jest jedna paczka.
     *
     * @param array<string, mixed> $filters Te same filtry co `findFiltered()`.
     * @return \Generator<int, array<string, mixed>>
     */
    public function each( array $filters = array() ): \Generator
    {
        global $wpdb;

        list( $where, $args ) = $this->buildLogFilters( $filters );

        $sql     = "SELECT * FROM {$wpdb->prefix}nestero_fakt_logs
                WHERE {$where} AND id > %d
                ORDER BY id ASC
                LIMIT %d";
        $last_id = 0;

        do {
            // Warunki WHERE i nazwa tabeli pochodzą z tej klasy; wartości od
            // użytkownika są placeholderami podstawianymi przez prepare().
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $rows    = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $last_id, self::BATCH ) ) ), ARRAY_A );
            $rows    = is_array( $rows ) ? $rows : array();
            $fetched = count( $rows );

            foreach ( $rows as $row ) {
                $last_id = (int) $row['id'];

                yield $row;
            }
        } while ( $fetched === self::BATCH );
    }

    /**
     * Build the WHERE clause together with its bound values.
     *
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function buildLogFilters( array $filters ): array
    {
        $where = array( '1=1' );
        $args  = array();

        if ( ! empty( $filters['level'] ) ) {
            $where[] = 'level = %s';
            $args[]  = sanitize_text_field( (string) $filters['level'] );
        }

        if ( ! empty( $filters['operation'] ) ) {
            $where[] = 'operation = %s';
            $args[]  = sanitize_text_field( (string) $filters['operation'] );
        }

        if ( ! empty( $filters['order_id'] ) ) {
            $where[] = 'order_id = %d';
            $args[]  = (int) $filters['order_id'];
        }

        $date_from = ! empty( $filters['date_from'] ) ? DateFilter::utcBoundary( (string) $filters['date_from'], false ) : null;
        $date_to   = ! empty( $filters['date_to'] ) ? DateFilter::utcBoundary( (string) $filters['date_to'], true ) : null;

        if ( $date_from !== null ) {
            $where[] = 'created_at >= %s';
            $args[]  = $date_from;
        }

        if ( $date_to !== null ) {
            $where[] = 'created_at <= %s';
            $args[]  = $date_to;
        }

        return array( implode( ' AND ', $where ), $args );
    }

    /**
     * Sanitize order-by column for logs.
     */
    private function sanitizeLogOrderBy( string $orderby ): string
    {
        $allowed = array( 'id', 'created_at', 'level', 'operation' );

        return in_array( $orderby, $allowed, true ) ? $orderby : 'created_at';
    }

    /**
     * Return distinct operation names present in the logs.
     *
     * @return array<int, string>
     */
    public function findOperations(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_col(
            "SELECT DISTINCT operation FROM {$wpdb->prefix}nestero_fakt_logs ORDER BY operation ASC"
        );

        return is_array( $rows ) ? array_map( 'sanitize_text_field', $rows ) : array();
    }

    /**
     * Remove logs older than retention setting.
     */
    public function prune(): void
    {
        global $wpdb;

        $settings  = get_option( 'nestero_fakt_settings', array() );
        $retention = (int) ( $settings['logs']['retention_days'] ?? self::DEFAULT_RETENTION_DAYS );

        if ( $retention <= 0 ) {
            return;
        }

        $cutoff = gmdate( 'Y-m-d H:i:s', time() - $retention * DAY_IN_SECONDS );

        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->prefix}nestero_fakt_logs WHERE created_at < %s LIMIT 5000",
                    $cutoff
                )
            );
        } while ( $deleted > 0 );
    }
}
