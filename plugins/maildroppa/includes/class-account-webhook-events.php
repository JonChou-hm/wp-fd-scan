<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The replay ledger is a plugin-owned table requiring atomic reservations; object caching would violate delivery semantics.

final class Account_Webhook_Events
{
    private const COMPLETED_RETENTION_DAYS = 90;

    private const ABANDONED_DELIVERY_MINUTES = 15;

    public const RETENTION_CRON_HOOK = 'maildroppa_prune_account_webhook_events';

    private const SCHEMA_VERSION = '4';

    private const SCHEMA_VERSION_KEY = 'maildroppa_account_webhook_event_schema';

    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $tableName = $wpdb->prefix . 'maildroppa_webhook_events';
        $charsetCollate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$tableName} (
            event_id varchar(191) NOT NULL,
            delivery_id char(36) NOT NULL,
            event_type varchar(100) NOT NULL,
            payload_sha256 char(64) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL,
            received_at_utc datetime NOT NULL,
            updated_at_utc datetime NOT NULL,
            PRIMARY KEY  (event_id),
            UNIQUE KEY delivery_id (delivery_id),
            KEY retention (status, updated_at_utc)
        ) {$charsetCollate};";

        dbDelta($sql);
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($tableName))) !== $tableName) {
            throw new \RuntimeException('Maildroppa storage could not be installed.');
        }
        update_option(self::SCHEMA_VERSION_KEY, self::SCHEMA_VERSION);
        self::schedule_retention();
    }

    public static function ensure_installed(): void
    {
        self::schedule_retention();
        if (get_option(self::SCHEMA_VERSION_KEY) !== self::SCHEMA_VERSION) {
            self::install();
        }
    }

    public function reserve(string $eventId, string $deliveryId, string $eventType, string $payloadSha256): string
    {
        global $wpdb;

        $nowUtc = gmdate('Y-m-d H:i:s');
        $this->prune();
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i
                (event_id, delivery_id, event_type, payload_sha256, status, received_at_utc, updated_at_utc)
             VALUES (%s, %s, %s, %s, 'delivering', %s, %s)",
            $this->table_name(),
            $eventId,
            $deliveryId,
            $eventType,
            $payloadSha256,
            $nowUtc,
            $nowUtc
        ));

        if ($inserted === false) {
            throw new \RuntimeException('Maildroppa webhook event reservation failed.');
        }

        if ($inserted === 1) {
            return 'reserved';
        }

        $existing = $wpdb->get_row($wpdb->prepare(
            'SELECT event_type, payload_sha256, status FROM %i WHERE event_id = %s',
            $this->table_name(),
            $eventId
        ), ARRAY_A);

        // Maildroppa keeps the delivery ID for automatic retries but assigns a new one to a manual replay,
        // but the event type and original payload must remain unchanged.
        // Older ledger rows have no payload digest and cannot prove that identity.
        if (! is_array($existing) || $existing['event_type'] !== $eventType || $existing['payload_sha256'] !== $payloadSha256) {
            return 'conflict';
        }

        return $existing['status'] === 'completed' ? 'duplicate' : 'in_progress';
    }

    public function complete(string $eventId): void
    {
        global $wpdb;

        $updated = $wpdb->update(
            $this->table_name(),
            [
                'status'         => 'completed',
                'updated_at_utc' => gmdate('Y-m-d H:i:s'),
            ],
            [
                'event_id' => $eventId,
                'status'   => 'delivering',
            ],
            ['%s', '%s'],
            ['%s', '%s']
        );

        if ($updated !== 1) {
            throw new \RuntimeException('Maildroppa webhook event completion failed.');
        }
    }

    public function release(string $eventId): void
    {
        global $wpdb;

        $wpdb->delete(
            $this->table_name(),
            [
                'event_id' => $eventId,
                'status'   => 'delivering',
            ],
            ['%s', '%s']
        );
    }

    private static function schedule_retention(): void
    {
        if (! wp_next_scheduled(self::RETENTION_CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::RETENTION_CRON_HOOK);
        }
    }

    public function prune(): void
    {
        global $wpdb;
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM %i
             WHERE (status = 'completed' AND updated_at_utc < %s)
                OR (status = 'delivering' AND updated_at_utc < %s)",
            $this->table_name(),
            gmdate('Y-m-d H:i:s', time() - (DAY_IN_SECONDS * self::COMPLETED_RETENTION_DAYS)),
            gmdate('Y-m-d H:i:s', time() - (MINUTE_IN_SECONDS * self::ABANDONED_DELIVERY_MINUTES))
        ));
        if ($deleted === false) {
            throw new \RuntimeException('Expired webhook events could not be pruned.');
        }
    }

    private function table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'maildroppa_webhook_events';
    }
}
