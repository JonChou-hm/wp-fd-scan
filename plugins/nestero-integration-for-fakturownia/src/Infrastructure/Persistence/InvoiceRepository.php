<?php

/**
 * Invoice repository.
 *
 * @package Nestero\Fakturownia\Infrastructure\Persistence
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Persistence;

use RuntimeException;

/**
 * Data access for invoice records.
 */
final class InvoiceRepository
{
    /**
     * Cached result of `noticeSummary()`.
     */
    private const NOTICE_SUMMARY_TRANSIENT = 'nestero_fakt_notice_summary';

    /**
     * Find a record by order/kind/refund.
     *
     * @return array<string, mixed>|null
     */
    public function findByOrder( int $order_id, string $document_kind = 'vat', int $refund_id = 0 ): ?array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices
                 WHERE order_id = %d AND document_kind = %s AND refund_id = %d
                 LIMIT 1",
                $order_id,
                $document_kind,
                $refund_id
            ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * Find a record by idempotency key.
     *
     * @return array<string, mixed>|null
     */
    public function findByIdempotencyKey( string $key ): ?array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices
                 WHERE idempotency_key = %s
                 LIMIT 1",
                $key
            ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * Find a record by primary key.
     *
     * @return array<string, mixed>|null
     */
    public function findById( int $id ): ?array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices WHERE id = %d LIMIT 1",
                $id
            ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * Find a record by remote Fakturownia id.
     *
     * @return array<string, mixed>|null
     */
    public function findByRemoteId( int $remote_id ): ?array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices
                 WHERE remote_id = %d AND provider = 'fakturownia'
                 LIMIT 1",
                $remote_id
            ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * Insert a new record.
     *
     * @param array<string, mixed> $data
     * @return int Insert ID.
     */
    public function insert( array $data ): int
    {
        global $wpdb;

        $data['created_at'] = $data['created_at'] ?? gmdate( 'Y-m-d H:i:s' );
        $data['updated_at'] = $data['updated_at'] ?? gmdate( 'Y-m-d H:i:s' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->insert(
            $wpdb->prefix . 'nestero_fakt_invoices',
            $data,
            $this->getFormats( $data )
        );

        if ( $result === false ) {
            throw new RuntimeException( esc_html__( 'Could not save the invoice to the database.', 'nestero-integration-for-fakturownia' ) );
        }

        $this->forgetNoticeSummary();

        return (int) $wpdb->insert_id;
    }

    /**
     * Update a record by ID.
     *
     * @param array<string, mixed> $data
     */
    public function update( int $id, array $data ): void
    {
        global $wpdb;

        $data['updated_at'] = gmdate( 'Y-m-d H:i:s' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->update(
            $wpdb->prefix . 'nestero_fakt_invoices',
            $data,
            array( 'id' => $id ),
            $this->getFormats( $data ),
            array( '%d' )
        );

        if ( $result === false ) {
            throw new RuntimeException( esc_html__( 'Could not update the invoice.', 'nestero-integration-for-fakturownia' ) );
        }

        $this->forgetNoticeSummary();
    }

    /**
     * Delete a local record (unlink).
     *
     * Usuwa wyłącznie lokalne powiązanie — dokument w Fakturowni zostaje.
     */
    public function delete( int $id ): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(
            $wpdb->prefix . 'nestero_fakt_invoices',
            array( 'id' => $id ),
            array( '%d' )
        );

        $this->forgetNoticeSummary();
    }

    /**
     * Count invoices grouped by state.
     *
     * @return array<string, int>
     */
    public function countByState(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            "SELECT state, COUNT(*) AS cnt FROM {$wpdb->prefix}nestero_fakt_invoices GROUP BY state",
            ARRAY_A
        );

        $result = array(
            'queued'       => 0,
            'creating'     => 0,
            'created'      => 0,
            'sent'         => 0,
            'paid'         => 0,
            'failed'       => 0,
            'needs_review' => 0,
            'cancelled'    => 0,
        );

        if ( is_array( $rows ) ) {
            foreach ( $rows as $row ) {
                $state            = sanitize_text_field( (string) $row['state'] );
                $result[ $state ] = (int) $row['cnt'];
            }
        }

        return $result;
    }

    /**
     * Count documents that actually exist in Fakturownia.
     */
    public function countIssued(): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}nestero_fakt_invoices WHERE state IN ('created', 'sent', 'paid')"
        );

        return is_numeric( $count ) ? (int) $count : 0;
    }

    /**
     * Count documents issued since a given date.
     *
     * Liczy dokumenty, które faktycznie powstały w Fakturowni — stany przed
     * wystawieniem (queued/creating) i błędy nie są wolumenem sprzedaży.
     *
     * @param string $since Data w formacie MySQL (Y-m-d H:i:s), w UTC — jak `created_at`.
     */
    public function countIssuedSince( string $since ): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}nestero_fakt_invoices
                 WHERE state IN ('created', 'sent', 'paid') AND created_at >= %s",
                $since
            )
        );

        return (int) $count;
    }

    /**
     * Timestamp of the newest KSeF status update, or null when none.
     */
    public function findLastKsefSyncAt(): ?string
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $value = $wpdb->get_var(
            "SELECT MAX(updated_at) FROM {$wpdb->prefix}nestero_fakt_invoices WHERE gov_status IS NOT NULL"
        );

        return $value !== null && $value !== '' ? (string) $value : null;
    }

    /**
     * Count invoices pending KSeF processing.
     */
    public function countPendingKsef(): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}nestero_fakt_invoices
             WHERE state IN ('created', 'sent')
               AND (gov_status IS NULL OR gov_status IN ('processing', 'send_error', 'offline'))"
        );

        return is_numeric( $count ) ? (int) $count : 0;
    }

    /**
     * Count invoices detected from external sources.
     */
    public function countExternal(): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}nestero_fakt_invoices WHERE source = 'external'"
        );

        return is_numeric( $count ) ? (int) $count : 0;
    }

    /**
     * Count failed invoices due to KSeF validation errors.
     */
    public function countValidationErrors(): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}nestero_fakt_invoices WHERE state = 'failed' AND last_error_code = 'validation_failed'"
        );

        return is_numeric( $count ) ? (int) $count : 0;
    }

    /**
     * Everything the admin notices need, in one query.
     *
     * Komunikaty stoją na każdym ekranie wtyczki i na liście zamówień. Trzy
     * osobne zapytania przy każdym przeładowaniu to koszt samego pytania
     * „czy jest coś do powiedzenia", zanim cokolwiek się wyświetli.
     *
     * @return array{external: int, validation: int, last_failed_code: string, failed: int, needs_review: int, flagged: int, site_blocked: int}
     */
    public function noticeSummary(): array
    {
        global $wpdb;

        // Dwa pełne przebiegi po tabeli przy każdej liście zamówień — wynik
        // zmienia się tylko wtedy, gdy zmienia się tabela, więc każdy zapis
        // niżej kasuje ten transient.
        $cached = get_transient( self::NOTICE_SUMMARY_TRANSIENT );

        if ( is_array( $cached ) && isset( $cached['external'], $cached['validation'], $cached['last_failed_code'], $cached['failed'], $cached['needs_review'], $cached['flagged'], $cached['site_blocked'] ) ) {
            return $cached;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            "SELECT
                SUM( source = 'external' ) AS external_count,
                SUM( state = 'failed' AND last_error_code = 'validation_failed' ) AS validation_count,
                SUM( state = 'failed' ) AS failed_count,
                SUM( state = 'needs_review' ) AS review_count,
                SUM( review_code IS NOT NULL AND state IN ('created', 'sent', 'paid') ) AS flagged_count,
                SUM( state = 'failed' AND last_error_code IN ('site_moved', 'non_production') ) AS blocked_count,
                ( SELECT last_error_code FROM {$wpdb->prefix}nestero_fakt_invoices WHERE state = 'failed' ORDER BY updated_at DESC LIMIT 1 ) AS last_failed_code
             FROM {$wpdb->prefix}nestero_fakt_invoices",
            ARRAY_A
        );

        $summary = array(
            'external'         => is_array( $row ) ? (int) $row['external_count'] : 0,
            'validation'       => is_array( $row ) ? (int) $row['validation_count'] : 0,
            'last_failed_code' => is_array( $row ) ? (string) $row['last_failed_code'] : '',
            'failed'           => is_array( $row ) ? (int) $row['failed_count'] : 0,
            'needs_review'     => is_array( $row ) ? (int) $row['review_count'] : 0,
            'flagged'          => is_array( $row ) ? (int) $row['flagged_count'] : 0,
            'site_blocked'     => is_array( $row ) ? (int) $row['blocked_count'] : 0,
        );

        set_transient( self::NOTICE_SUMMARY_TRANSIENT, $summary, 5 * MINUTE_IN_SECONDS );

        return $summary;
    }

    /**
     * Forget the cached notice summary after any write.
     */
    private function forgetNoticeSummary(): void
    {
        delete_transient( self::NOTICE_SUMMARY_TRANSIENT );
    }

    /**
     * Documents waiting without progress for longer than the given age.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findStuck( int $older_than_seconds, int $limit = 100 ): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices
                 WHERE remote_id IS NULL
                   AND state IN ('queued', 'creating')
                   AND updated_at < %s
                   AND ( next_retry_at IS NULL OR next_retry_at < %s )
                 ORDER BY updated_at ASC
                 LIMIT %d",
                gmdate( 'Y-m-d H:i:s', time() - $older_than_seconds ),
                gmdate( 'Y-m-d H:i:s', time() - $older_than_seconds ),
                $limit
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Records that need a person: failures, documents to review, flagged documents.
     *
     * @param string $group `failed`, `needs_review`, `flagged` albo `stuck`.
     * @return array<int, array<string, mixed>>
     */
    public function findForAttention( string $group, int $limit = 50, int $offset = 0 ): array
    {
        global $wpdb;

        $where = $this->attentionWhere( $group );

        if ( $where === '' ) {
            return array();
        }

        // Warunek pochodzi z zamkniętej listy w `attentionWhere()`.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices WHERE {$where} ORDER BY updated_at DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Count records of an attention group.
     */
    public function countForAttention( string $group ): int
    {
        global $wpdb;

        $where = $this->attentionWhere( $group );

        if ( $where === '' ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}nestero_fakt_invoices WHERE {$where}" );

        return is_numeric( $count ) ? (int) $count : 0;
    }

    /**
     * WHERE clause of an attention group (fixed SQL, no user input).
     */
    private function attentionWhere( string $group ): string
    {
        $stuck_before = gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS );
        $ksef_before  = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );

        return match ( $group ) {
            'failed'       => "state = 'failed'",
            'needs_review' => "state = 'needs_review'",
            'flagged'      => "review_code IS NOT NULL AND state IN ('created', 'sent', 'paid')",
            'stuck'        => "state IN ('queued', 'creating') AND remote_id IS NULL AND updated_at < '{$stuck_before}' AND ( next_retry_at IS NULL OR next_retry_at < '{$stuck_before}' )",
            'ksef'         => "state IN ('created', 'sent', 'paid') AND gov_status IN ('processing', 'send_error', 'server_error', 'status_check_error', 'offline_error', 'duplicate_error', 'blocked_403_error') AND updated_at < '{$ksef_before}'",
            default        => '',
        };
    }

    /**
     * Paid orders from the last days that have no sales document record at all.
     *
     * Najcichsza awaria integracji: zamówienie, dla którego nic się nie wydarzyło
     * — ani dokumentu, ani błędu. Szukamy ich bezpośrednio w tabeli zamówień
     * (HPOS albo wpisy), jednym zapytaniem z LEFT JOIN.
     *
     * @param array<int, string> $statuses Statusy bez prefiksu `wc-`.
     * @param array<int, string> $kinds    Rodzaje dokumentów sprzedaży.
     * @return array{ids: array<int, int>, total: int}
     */
    public function findOrdersWithoutDocument( array $statuses, array $kinds, int $days, int $limit = 50, int $offset = 0 ): array
    {
        global $wpdb;

        $statuses = array_values( array_filter( array_map( static fn ( $s ): string => 'wc-' . sanitize_key( (string) $s ), $statuses ), static fn ( string $s ): bool => $s !== 'wc-' ) );
        $kinds    = array_values( array_filter( array_map( 'sanitize_key', $kinds ) ) );

        if ( count( $statuses ) === 0 || count( $kinds ) === 0 ) {
            return array(
                'ids'   => array(),
                'total' => 0,
            );
        }

        $since        = gmdate( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS );
        $status_marks = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
        $kind_marks   = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
        $invoices     = $wpdb->prefix . 'nestero_fakt_invoices';
        $hpos         = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

        if ( $hpos ) {
            $from = "{$wpdb->prefix}wc_orders o LEFT JOIN {$invoices} i ON i.order_id = o.id AND i.refund_id = 0 AND i.document_kind IN ({$kind_marks})
                     WHERE o.type = 'shop_order' AND o.status IN ({$status_marks}) AND o.date_created_gmt >= %s AND o.total_amount > 0 AND i.id IS NULL";
            $id   = 'o.id';
        } else {
            $from = "{$wpdb->posts} o LEFT JOIN {$invoices} i ON i.order_id = o.ID AND i.refund_id = 0 AND i.document_kind IN ({$kind_marks})
                     LEFT JOIN {$wpdb->postmeta} t ON t.post_id = o.ID AND t.meta_key = '_order_total'
                     WHERE o.post_type = 'shop_order' AND o.post_status IN ({$status_marks}) AND o.post_date_gmt >= %s AND CAST( t.meta_value AS DECIMAL(19,4) ) > 0 AND i.id IS NULL";
            $id   = 'o.ID';
        }

        $args = array_merge( $kinds, $statuses, array( $since ) );

        // Identyfikatory tabel i kolumn są stałe; wartości idą przez prepare() —
        // placeholdery stoją we fragmencie `$from`, którego sniff nie widzi.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$from}", $args ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT {$id} FROM {$from} ORDER BY {$id} DESC LIMIT %d OFFSET %d", array_merge( $args, array( $limit, $offset ) ) ) );

        return array(
            'ids'   => array_map( 'intval', is_array( $ids ) ? $ids : array() ),
            'total' => $total,
        );
    }

    /**
     * Put failed documents with the given error codes back in the queue.
     *
     * @param array<int, string> $codes
     * @return int Ile dokumentów wróciło do kolejki.
     */
    public function requeueByErrorCode( array $codes ): int
    {
        global $wpdb;

        $codes = array_values( array_filter( array_map( 'sanitize_key', $codes ) ) );

        if ( count( $codes ) === 0 || ! function_exists( 'as_enqueue_async_action' ) ) {
            return 0;
        }

        $marks = implode( ',', array_fill( 0, count( $codes ), '%s' ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices WHERE state = 'failed' AND remote_id IS NULL AND last_error_code IN ($marks) LIMIT 1000", $codes ), ARRAY_A );

        $count = 0;

        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            $this->update(
                (int) $row['id'],
                array(
                    'state'              => 'queued',
                    'last_error_code'    => null,
                    'last_error_message' => null,
                )
            );

            as_enqueue_async_action( 'nestero_fakt_create_invoice', array( (int) $row['order_id'], (string) $row['document_kind'], (int) $row['refund_id'], ! empty( $row['forced'] ) ), 'nestero_fakt', true );
            ++$count;
        }

        return $count;
    }

    /**
     * Find recent failed invoices.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findRecentFailed( int $limit = 10 ): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices
                 WHERE state = 'failed'
                 ORDER BY updated_at DESC
                 LIMIT %d",
                $limit
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Find all invoice/correction records for an order.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAllByOrder( int $order_id ): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices
                 WHERE order_id = %d
                 ORDER BY created_at ASC",
                $order_id
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Records for many orders at once, grouped by order ID.
     *
     * Lista zamówień pyta o dokumenty każdego wiersza. Jedno zapytanie na
     * stronę zamiast jednego na zamówienie.
     *
     * @param array<int, int> $order_ids
     * @return array<int, array<int, array<string, mixed>>> Każde przekazane zamówienie ma wpis, także puste.
     */
    public function findAllByOrders( array $order_ids ): array
    {
        global $wpdb;

        $order_ids = array_values( array_unique( array_filter( array_map( 'intval', $order_ids ) ) ) );
        $grouped   = array_fill_keys( $order_ids, array() );

        if ( count( $order_ids ) === 0 ) {
            return $grouped;
        }

        $placeholders = implode( ',', array_fill( 0, count( $order_ids ), '%d' ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices WHERE order_id IN ($placeholders) ORDER BY created_at ASC", $order_ids ), ARRAY_A );

        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            $grouped[ (int) $row['order_id'] ][] = $row;
        }

        return $grouped;
    }

    /**
     * Find records issued against a parent document.
     *
     * Korekty do jednego zamówienia tworzą łańcuch: każda kolejna odnosi się do
     * stanu po poprzedniej, nie do faktury pierwotnej. Rozszerzenie Pro liczy
     * ten stan właśnie z tej listy.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByParent( int $parent_invoice_row_id ): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices
                 WHERE parent_invoice_row_id = %d
                 ORDER BY created_at ASC",
                $parent_invoice_row_id
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Find invoices with optional filters and pagination.
     *
     * Supported filters:
     *   state, gov_status, document_kind, source, order_id, search (document_number),
     *   date_from, date_to.
     * Special gov_status value 'pending' matches documents waiting for KSeF.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function findPaginated(
        array $filters = array(),
        string $orderby = 'created_at',
        string $order = 'DESC',
        int $per_page = 20,
        int $offset = 0
    ): array {
        global $wpdb;

        list( $where, $args ) = $this->buildInvoiceFilters( $filters );

        $orderby = $this->sanitizeOrderBy( $orderby );
        $order   = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';

        $args[] = $per_page;
        $args[] = $offset;

        // Kolumna sortowania i kierunek pochodzą z zamkniętych list, więc wchodzą
        // do zapytania wprost. Każda wartość od użytkownika jest placeholderem.
        $sql = "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices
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
     * Find a stable batch after a `(created_at, id)` cursor.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function findAfterCursor( array $filters = array(), ?string $created_at = null, int $id = 0, int $limit = 500 ): array
    {
        global $wpdb;

        list( $where, $args ) = $this->buildInvoiceFilters( $filters );

        if ( $created_at !== null ) {
            $where .= ' AND (created_at > %s OR (created_at = %s AND id > %d))';
            $args[] = $created_at;
            $args[] = $created_at;
            $args[] = $id;
        }

        $args[] = max( 1, min( 1000, $limit ) );
        $sql    = "SELECT * FROM {$wpdb->prefix}nestero_fakt_invoices
                   WHERE {$where}
                   ORDER BY created_at ASC, id ASC LIMIT %d";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Count invoices matching the given filters.
     *
     * @param array<string, mixed> $filters
     */
    public function countFiltered( array $filters = array() ): int
    {
        global $wpdb;

        list( $where, $args ) = $this->buildInvoiceFilters( $filters );

        $sql = "SELECT COUNT(*) FROM {$wpdb->prefix}nestero_fakt_invoices WHERE {$where}";

        // Bez filtrów nie ma czego podstawiać, a prepare() bez placeholderów
        // wywołuje w WordPressie ostrzeżenie _doing_it_wrong.
        // Identyfikatory (tabela, kolumna sortowania, kierunek) pochodzą z
        // zamkniętych list w tej klasie, a każda wartość od użytkownika jest
        // placeholderem podstawianym przez prepare() tuż niżej.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $count = count( $args ) > 0 ? $wpdb->get_var( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_var( $sql );

        return is_numeric( $count ) ? (int) $count : 0;
    }

    /**
     * Build the WHERE clause together with its bound values.
     *
     * Wartości wracają osobno, żeby całe zapytanie przeszło przez jedno
     * `$wpdb->prepare()`. Sklejanie gotowych, przygotowanych fragmentów było
     * bezpieczne, ale dla narzędzi (i dla czytelnika) nie do odróżnienia od
     * budowania SQL-a ze stringów.
     *
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function buildInvoiceFilters( array $filters ): array
    {
        global $wpdb;

        $where = array( '1=1' );
        $args  = array();

        if ( ! empty( $filters['state'] ) ) {
            $state = sanitize_text_field( (string) $filters['state'] );

            // „issued" to grupa: dokumenty, które faktycznie są w Fakturowni.
            if ( $state === 'issued' ) {
                $where[] = "state IN ('created', 'sent', 'paid')";
            } else {
                $where[] = 'state = %s';
                $args[]  = $state;
            }
        }

        if ( ! empty( $filters['review'] ) ) {
            $where[] = "review_code IS NOT NULL AND state IN ('created', 'sent', 'paid')";
        }

        if ( ! empty( $filters['gov_status'] ) ) {
            $gov_status = sanitize_text_field( (string) $filters['gov_status'] );

            if ( $gov_status === 'pending' ) {
                $where[] = "state IN ('created', 'sent') AND (gov_status IS NULL OR gov_status IN ('processing', 'send_error', 'offline'))";
            } else {
                $where[] = 'gov_status = %s';
                $args[]  = $gov_status;
            }
        }

        if ( ! empty( $filters['document_kind'] ) ) {
            $where[] = 'document_kind = %s';
            $args[]  = sanitize_text_field( (string) $filters['document_kind'] );
        }

        if ( ! empty( $filters['source'] ) ) {
            $where[] = 'source = %s';
            $args[]  = sanitize_text_field( (string) $filters['source'] );
        }

        if ( ! empty( $filters['order_id'] ) ) {
            $where[] = 'order_id = %d';
            $args[]  = (int) $filters['order_id'];
        }

        if ( ! empty( $filters['search'] ) ) {
            $search = sanitize_text_field( (string) $filters['search'] );

            // Jedno pole wyszukiwania: operator wpisuje to, co ma pod ręką — numer
            // faktury albo numer zamówienia („#1234" z maila od klienta).
            if ( preg_match( '/^#?(\d+)$/', $search, $matches ) === 1 ) {
                $where[] = '( document_number LIKE %s OR order_id = %d )';
                $args[]  = '%' . $wpdb->esc_like( $matches[1] ) . '%';
                $args[]  = (int) $matches[1];
            } else {
                $where[] = 'document_number LIKE %s';
                $args[]  = '%' . $wpdb->esc_like( $search ) . '%';
            }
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

        // Data wystawienia dokumentu (z Fakturowni), nie zakolejkowania. Raport
        // miesięczny po `created_at` liczył do sierpnia fakturę wystawioną
        // 1 września po nocnych ponowieniach. Starsze wiersze bez daty
        // wystawienia liczą się po dniu zakolejkowania.
        $issue_bounds = array(
            'issue_date_from' => '>=',
            'issue_date_to'   => '<=',
        );

        foreach ( $issue_bounds as $key => $operator ) {
            if ( empty( $filters[ $key ] ) || preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $filters[ $key ] ) !== 1 ) {
                continue;
            }

            $where[] = "COALESCE( issue_date, DATE( created_at ) ) {$operator} %s";
            $args[]  = (string) $filters[ $key ];
        }

        return array( implode( ' AND ', $where ), $args );
    }

    /**
     * Sanitize order-by column.
     */
    private function sanitizeOrderBy( string $orderby ): string
    {
        $allowed = array(
            'id',
            'order_id',
            'document_number',
            'document_kind',
            'state',
            'gov_status',
            'created_at',
            'updated_at',
        );

        return in_array( $orderby, $allowed, true ) ? $orderby : 'created_at';
    }

    /**
     * Generate an idempotency key.
     *
     * Klucz opisuje dokument, nie wydanie wtyczki — wcześniej wchodziła w niego
     * wersja schematu bazy, więc jej podbicie zmieniało klucze istniejących
     * wierszy: wtyczka przestawała je rozpoznawać, próbowała wstawić drugi
     * wiersz dla tego samego zamówienia i rozbijała się o UNIQUE.
     */
    public static function makeIdempotencyKey( int $order_id, string $document_kind, int $refund_id = 0 ): string
    {
        return sha1( implode( '|', array( 'fakturownia', (string) $order_id, $document_kind, (string) $refund_id ) ) );
    }

    /**
     * Determine $wpdb format placeholders for data.
     *
     * @param array<string, mixed> $data
     * @return array<int, string>
     */
    private function getFormats( array $data ): array
    {
        $formats = array();

        foreach ( $data as $value ) {
            $formats[] = $this->getFormat( $value );
        }

        return $formats;
    }

    /**
     * Single value format.
     */
    private function getFormat( mixed $value ): string
    {
        return match ( true ) {
            is_int( $value ) => '%d',
            is_float( $value ) => '%f',
            default => '%s',
        };
    }
}
