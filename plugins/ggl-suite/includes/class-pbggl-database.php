<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Database {
    public const SCHEMA_VERSION = '6';
    public const OPTION = 'pbggl_schema_version';

    public function table(string $name): string {
        global $wpdb;
        $allowed = ['observations', 'catalog_health', 'migration_snapshots', 'audience_rows', 'server_events'];
        if (!in_array($name, $allowed, true)) {
            throw new \InvalidArgumentException('Unknown GGL Suite table.');
        }
        return $wpdb->prefix . 'pbggl_' . $name;
    }

    public function maybe_upgrade(): void {
        if ((string)get_option(self::OPTION, '') === self::SCHEMA_VERSION) {
            return;
        }
        $this->install();
    }

    public function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $observations = $this->table('observations');
        $catalog = $this->table('catalog_health');
        $snapshots = $this->table('migration_snapshots');
        $audience_rows = $this->table('audience_rows');
        $server_events = $this->table('server_events');

        dbDelta("CREATE TABLE {$observations} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id VARCHAR(100) NOT NULL,
            event_name VARCHAR(64) NOT NULL,
            source VARCHAR(32) NOT NULL,
            status VARCHAR(32) NOT NULL,
            order_id BIGINT(20) UNSIGNED NULL,
            product_id BIGINT(20) UNSIGNED NULL,
            context LONGTEXT NULL,
            occurred_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY event_id (event_id),
            KEY event_name (event_name),
            KEY order_id (order_id),
            KEY status (status),
            KEY occurred_at (occurred_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$catalog} (
            product_id BIGINT(20) UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL,
            issue_codes TEXT NULL,
            score SMALLINT(5) UNSIGNED NOT NULL DEFAULT 100,
            checked_at DATETIME NOT NULL,
            PRIMARY KEY (product_id),
            KEY status (status),
            KEY score (score),
            KEY checked_at (checked_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$snapshots} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL,
            provider VARCHAR(64) NOT NULL,
            settings LONGTEXT NOT NULL,
            imported_keys TEXT NULL,
            PRIMARY KEY (id),
            KEY created_at (created_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$audience_rows} (
            customer_hash CHAR(64) NOT NULL,
            email_hash CHAR(64) NULL,
            phone_hash CHAR(64) NULL,
            first_name_hash CHAR(64) NULL,
            last_name_hash CHAR(64) NULL,
            country VARCHAR(2) NULL,
            postal_code VARCHAR(20) NULL,
            source_order_id BIGINT(20) UNSIGNED NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (customer_hash),
            KEY source_order_id (source_order_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$server_events} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id VARCHAR(100) NOT NULL,
            event_name VARCHAR(64) NOT NULL,
            order_id BIGINT(20) UNSIGNED NULL,
            payload LONGTEXT NOT NULL,
            sent_destinations TEXT NULL,
            attempts SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
            next_attempt DATETIME NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'queued',
            claim_token VARCHAR(64) NULL,
            claimed_at DATETIME NULL,
            last_http_status SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
            last_error TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY event_id (event_id),
            KEY due_events (status, next_attempt),
            KEY stale_claims (status, claimed_at),
            KEY order_id (order_id),
            KEY event_name (event_name),
            KEY created_at (created_at)
        ) {$charset};");

        update_option(self::OPTION, self::SCHEMA_VERSION, false);
    }

    /**
     * Apply bounded retention without touching user configuration or the
     * current Customer Match working set.
     */
    public function purge_operational_data(int $observation_days = 90, int $catalog_days = 90, int $snapshot_days = 30): array {
        global $wpdb;
        $observation_days = max(7, min(365, $observation_days));
        $catalog_days = max(30, min(365, $catalog_days));
        $snapshot_days = max(7, min(365, $snapshot_days));
        $observation_cutoff = gmdate('Y-m-d H:i:s', time() - $observation_days * DAY_IN_SECONDS);
        $catalog_cutoff = gmdate('Y-m-d H:i:s', time() - $catalog_days * DAY_IN_SECONDS);
        $snapshot_cutoff = gmdate('Y-m-d H:i:s', time() - $snapshot_days * DAY_IN_SECONDS);
        $observations = $this->table('observations');
        $catalog = $this->table('catalog_health');
        $snapshots = $this->table('migration_snapshots');
        $current_snapshot = absint(get_option('pbggl_last_migration_snapshot', 0));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated table name; cutoff is prepared.
        $observations_deleted = (int)$wpdb->query($wpdb->prepare("DELETE FROM {$observations} WHERE updated_at < %s", $observation_cutoff));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated table name; cutoff is prepared.
        $catalog_deleted = (int)$wpdb->query($wpdb->prepare("DELETE FROM {$catalog} WHERE checked_at < %s", $catalog_cutoff));
        // Preserve the snapshot currently offered as the rollback point.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated table name; values are prepared.
        $snapshots_deleted = (int)$wpdb->query($wpdb->prepare(
            "DELETE FROM {$snapshots} WHERE created_at < %s AND id != %d",
            $snapshot_cutoff,
            $current_snapshot
        ));

        return [
            'observations' => max(0, $observations_deleted),
            'catalog_health' => max(0, $catalog_deleted),
            'migration_snapshots' => max(0, $snapshots_deleted),
        ];
    }
}
