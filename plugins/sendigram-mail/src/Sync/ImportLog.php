<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Sync;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- repository over the plugin's own custom table; rows are import control state polled for freshness, so caching would serve stale statuses.

/**
 * Repository over the {prefix}sendigram_mail_import_log table: the durable log
 * and control subsystem for async contact-import batches. One row per dispatched
 * batch, keyed by the EMS import_id, carrying a per-batch token hash for webhook
 * authentication. All methods are static and operate on the global $wpdb.
 */
class ImportLog
{
    public static function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'sendigram_mail_import_log';
    }

    /** Creates (or migrates) the table via dbDelta. Idempotent. */
    public static function createTable(): void
    {
        global $wpdb;

        $table   = self::tableName();
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            import_id varchar(36) NOT NULL,
            run_id varchar(36) NOT NULL,
            token_hash char(64) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            queued int unsigned NOT NULL DEFAULT 0,
            created int unsigned NOT NULL DEFAULT 0,
            updated int unsigned NOT NULL DEFAULT 0,
            skipped int unsigned NOT NULL DEFAULT 0,
            failed int unsigned NOT NULL DEFAULT 0,
            errors longtext NULL,
            created_at datetime NOT NULL,
            confirmed_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY import_id (import_id),
            KEY run_id (run_id),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function dropTable(): void
    {
        global $wpdb;

        // Uninstall-time cleanup of the plugin's own table.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', self::tableName()));
    }

    /** Inserts a pending row for a freshly dispatched batch. */
    public static function record(string $runId, string $importId, string $tokenHash, int $queued): void
    {
        global $wpdb;

        $wpdb->insert(self::tableName(), [
            'import_id'  => $importId,
            'run_id'     => $runId,
            'token_hash' => $tokenHash,
            'status'     => 'pending',
            'queued'     => $queued,
            'created_at' => current_time('mysql', true),
        ]);
    }

    /** @return object|null */
    public static function findByImportId(string $importId)
    {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE import_id = %s', self::tableName(), $importId)
        );
    }

    /**
     * Oldest rows still pending after $seconds, capped at $limit — the pull
     * fallback's work queue. Ordered oldest-first so the batches whose webhook
     * is most overdue get confirmed first.
     *
     * @return array<int,object>
     */
    public static function pendingOlderThan(int $seconds, int $limit)
    {
        global $wpdb;

        $cutoff = gmdate('Y-m-d H:i:s', time() - $seconds);

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT import_id, created_at FROM %i
                 WHERE status = 'pending' AND created_at < %s
                 ORDER BY created_at ASC
                 LIMIT %d",
                self::tableName(),
                $cutoff,
                $limit
            )
        );
    }

    /**
     * Confirms a pending row with the real outcome. Only rows still `pending`
     * are updated, which makes repeated callbacks idempotent.
     *
     * @param array{created:int,updated:int,skipped:int,failed:int,errors:string} $payload
     */
    public static function confirm(string $importId, array $payload): void
    {
        global $wpdb;

        $wpdb->update(
            self::tableName(),
            [
                'status'       => 'confirmed',
                'created'      => (int) $payload['created'],
                'updated'      => (int) $payload['updated'],
                'skipped'      => (int) $payload['skipped'],
                'failed'       => (int) $payload['failed'],
                'errors'       => (string) $payload['errors'],
                'confirmed_at' => current_time('mysql', true),
            ],
            ['import_id' => $importId, 'status' => 'pending']
        );
    }

    /**
     * Marks one batch stale right away — used when the EMS reports the import
     * job failed terminally, so no summary will ever arrive. Only a row still
     * `pending` is touched, mirroring confirm()'s idempotency.
     */
    public static function markStaleByImportId(string $importId): void
    {
        global $wpdb;

        $wpdb->update(
            self::tableName(),
            [
                'status'       => 'stale',
                'confirmed_at' => current_time('mysql', true),
            ],
            ['import_id' => $importId, 'status' => 'pending']
        );
    }

    /**
     * Marks pending rows older than the threshold as stale. Returns affected rows.
     */
    public static function markStale(int $thresholdSeconds): int
    {
        global $wpdb;

        $cutoff = gmdate('Y-m-d H:i:s', time() - $thresholdSeconds);
        $now    = current_time('mysql', true);

        return (int) $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = 'stale', confirmed_at = %s
                 WHERE status = 'pending' AND created_at < %s",
                self::tableName(),
                $now,
                $cutoff
            )
        );
    }

    /** Deletes rows older than $days. Returns affected rows. */
    public static function prune(int $days): int
    {
        global $wpdb;

        $cutoff = gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS));

        return (int) $wpdb->query(
            $wpdb->prepare('DELETE FROM %i WHERE created_at < %s', self::tableName(), $cutoff)
        );
    }

    /**
     * Aggregates one run's batches for the status endpoint.
     *
     * @return array<string,int>
     */
    public static function runSummary(string $runId): array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    COUNT(*) AS total,
                    COALESCE(SUM(status = 'confirmed'), 0) AS confirmed,
                    COALESCE(SUM(status = 'pending'), 0) AS pending,
                    COALESCE(SUM(status = 'stale'), 0) AS stale,
                    COALESCE(SUM(created), 0) AS created,
                    COALESCE(SUM(updated), 0) AS updated,
                    COALESCE(SUM(skipped), 0) AS skipped,
                    COALESCE(SUM(failed), 0) AS failed
                 FROM %i WHERE run_id = %s",
                self::tableName(),
                $runId
            ),
            ARRAY_A
        );

        $row = is_array($row) ? $row : [];

        return [
            'total'     => (int) ($row['total'] ?? 0),
            'confirmed' => (int) ($row['confirmed'] ?? 0),
            'pending'   => (int) ($row['pending'] ?? 0),
            'stale'     => (int) ($row['stale'] ?? 0),
            'created'   => (int) ($row['created'] ?? 0),
            'updated'   => (int) ($row['updated'] ?? 0),
            'skipped'   => (int) ($row['skipped'] ?? 0),
            'failed'    => (int) ($row['failed'] ?? 0),
        ];
    }
}
