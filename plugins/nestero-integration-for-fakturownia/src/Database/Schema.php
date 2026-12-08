<?php

/**
 * Database schema management.
 *
 * @package Nestero\Fakturownia\Database
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Database;

/**
 * Creates and updates custom database tables.
 */
final class Schema
{
    /**
     * Install or update custom tables using dbDelta.
     */
    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $prefix          = $wpdb->prefix;

        $invoices_table = $prefix . 'nestero_fakt_invoices';
        $logs_table     = $prefix . 'nestero_fakt_logs';

        $sql = "CREATE TABLE {$invoices_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            refund_id bigint(20) unsigned NOT NULL DEFAULT 0,
            parent_invoice_row_id bigint(20) unsigned DEFAULT NULL,
            provider varchar(32) NOT NULL DEFAULT 'fakturownia',
            document_kind varchar(20) NOT NULL DEFAULT 'vat',
            remote_id bigint(20) unsigned DEFAULT NULL,
            document_number varchar(64) DEFAULT NULL,
            idempotency_key varchar(64) NOT NULL,
            state varchar(20) NOT NULL DEFAULT 'queued',
            forced tinyint(1) unsigned NOT NULL DEFAULT 0,
            candidate_remote_id bigint(20) unsigned DEFAULT NULL,
            review_code varchar(50) DEFAULT NULL,
            review_note text DEFAULT NULL,
            emailed_at datetime DEFAULT NULL,
            email_skipped varchar(30) DEFAULT NULL,
            issue_date date DEFAULT NULL,
            attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
            last_attempt_at datetime DEFAULT NULL,
            next_retry_at datetime DEFAULT NULL,
            source varchar(20) NOT NULL DEFAULT 'plugin',
            remote_status varchar(20) DEFAULT NULL,
            gov_status varchar(30) DEFAULT NULL,
            gov_id varchar(64) DEFAULT NULL,
            pdf_token varchar(64) DEFAULT NULL,
            currency char(3) DEFAULT NULL,
            total_gross decimal(19,4) DEFAULT NULL,
            last_error_code varchar(50) DEFAULT NULL,
            last_error_message text DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_order_kind (order_id, document_kind, refund_id),
            UNIQUE KEY uq_idempotency (provider, idempotency_key),
            UNIQUE KEY uq_remote (provider, remote_id),
            KEY idx_state_retry (state, next_retry_at),
            KEY idx_created (created_at),
            KEY idx_gov (gov_status),
            KEY idx_review (review_code),
            KEY idx_issue_date (issue_date)
        ) {$charset_collate};";

        dbDelta( $sql );

        // `idx_order` powielał pierwszą kolumnę `uq_order_kind` i kosztował tylko
        // zapis. dbDelta indeksów nie usuwa, więc robimy to wprost — raz.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $duplicate_index = $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $invoices_table, 'idx_order' ) );

        if ( $duplicate_index !== null ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX idx_order', $invoices_table ) );
        }

        $sql = "CREATE TABLE {$logs_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            created_at datetime NOT NULL,
            level varchar(10) NOT NULL DEFAULT 'info',
            channel varchar(30) NOT NULL DEFAULT 'api',
            operation varchar(50) NOT NULL,
            order_id bigint(20) unsigned DEFAULT NULL,
            invoice_row_id bigint(20) unsigned DEFAULT NULL,
            remote_id bigint(20) unsigned DEFAULT NULL,
            state varchar(20) DEFAULT NULL,
            http_code smallint(3) unsigned DEFAULT NULL,
            duration_ms int(10) unsigned DEFAULT NULL,
            attempt tinyint(3) unsigned NOT NULL DEFAULT 1,
            error_code varchar(50) DEFAULT NULL,
            message text DEFAULT NULL,
            context longtext DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_created (created_at),
            KEY idx_order (order_id),
            KEY idx_level_op (level, operation),
            KEY idx_level_created (level, created_at),
            KEY idx_invoice (invoice_row_id)
        ) {$charset_collate};";

        dbDelta( $sql );

        update_option( 'nestero_fakt_db_version', NESTERO_FAKT_DB_VERSION, false );
    }

    /**
     * Uninstall routine: drops custom tables.
     */
    public static function uninstall(): void
    {
        global $wpdb;

        $prefix = $wpdb->prefix;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( "DROP TABLE IF EXISTS {$prefix}nestero_fakt_logs" );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( "DROP TABLE IF EXISTS {$prefix}nestero_fakt_invoices" );
    }
}
