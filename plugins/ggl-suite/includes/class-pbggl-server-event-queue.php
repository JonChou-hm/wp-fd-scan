<?php
namespace PBGGL;

defined('ABSPATH') || exit;

/** Indexed, bounded persistence for Pro server-delivery work. */
final class Server_Event_Queue {
    /** @var Database */
    private $database;

    public function __construct(Database $database) {
        $this->database = $database;
        $this->migrate_legacy_option();
    }

    public function enqueue(array $event): bool {
        global $wpdb;
        $event_id = sanitize_text_field((string)($event['event_id'] ?? ''));
        $payload = isset($event['payload']) && is_array($event['payload']) ? $event['payload'] : [];
        if ($event_id === '' || empty($payload)) {
            return false;
        }
        $now = current_time('mysql', true);
        $result = $wpdb->query($wpdb->prepare(
            'INSERT IGNORE INTO ' . $this->database->table('server_events') . ' (event_id,event_name,order_id,payload,sent_destinations,attempts,next_attempt,status,last_http_status,last_error,created_at,updated_at) VALUES (%s,%s,%d,%s,%s,0,%s,%s,0,%s,%s,%s)',
            $event_id,
            sanitize_key((string)($event['event_name'] ?? 'purchase')),
            absint($event['order_id'] ?? 0),
            wp_json_encode($payload),
            wp_json_encode($this->legacy_destination_ids($event)),
            gmdate('Y-m-d H:i:s', max(time(), (int)($event['next_attempt'] ?? time()))),
            'queued',
            '',
            $now,
            $now
        ));
        if ($result === 1) {
            $this->schedule_processing();
            return true;
        }
        return false;
    }

    public function due(int $limit = 50): array {
        global $wpdb;
        $limit = max(1, min(100, $limit));
        $table = $this->database->table('server_events');
        $now = current_time('mysql', true);
        $stale = gmdate('Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS);
        // A crashed worker's lease is recoverable. Destination checkpoints make
        // a reclaimed delivery skip endpoints that already returned success.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated internal table name.
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET status='retry', claim_token=NULL, claimed_at=NULL, next_attempt=%s, updated_at=%s WHERE status='processing' AND claimed_at < %s", $now, $now, $stale));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated internal table name.
        $ids = (array)$wpdb->get_col($wpdb->prepare("SELECT id FROM {$table} WHERE status IN ('queued','retry') AND next_attempt <= %s ORDER BY next_attempt ASC, id ASC LIMIT %d", $now, $limit));
        $ids = array_values(array_filter(array_map('absint', $ids)));
        if (empty($ids)) {
            return [];
        }
        $claim = wp_generate_uuid4();
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $sql = $wpdb->prepare(
            "UPDATE {$table} SET status='processing', claim_token=%s, claimed_at=%s, updated_at=%s WHERE id IN ({$placeholders}) AND status IN ('queued','retry') AND next_attempt <= %s",
            array_merge([$claim, $now, $now], $ids, [$now])
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IDs and all values are prepared above.
        $wpdb->query($sql);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated internal table name and prepared token.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE claim_token=%s AND status='processing' ORDER BY next_attempt ASC, id ASC", $claim), ARRAY_A);
        return array_values(array_filter(array_map([$this, 'decode'], (array)$rows)));
    }

    public function checkpoint(array $item): void {
        global $wpdb;
        $wpdb->update($this->database->table('server_events'), [
            'sent_destinations' => wp_json_encode(array_values(array_unique(array_map('sanitize_key', (array)($item['sent_destinations'] ?? []))))),
            'last_http_status' => max(0, (int)($item['last_http_status'] ?? 0)),
            'last_error' => sanitize_text_field((string)($item['last_error'] ?? '')),
            'updated_at' => current_time('mysql', true),
        ], [
            'id' => absint($item['id'] ?? 0),
            'claim_token' => sanitize_text_field((string)($item['claim_token'] ?? '')),
            'status' => 'processing',
        ]);
    }

    public function retry(array $item, int $attempts, int $next_attempt, string $error = '', int $http_status = 0): void {
        global $wpdb;
        $wpdb->update($this->database->table('server_events'), [
            'attempts' => max(0, $attempts),
            'next_attempt' => gmdate('Y-m-d H:i:s', $next_attempt),
            'status' => 'retry',
            'claim_token' => null,
            'claimed_at' => null,
            'sent_destinations' => wp_json_encode(array_values(array_unique(array_map('sanitize_key', (array)($item['sent_destinations'] ?? []))))),
            'last_http_status' => max(0, $http_status),
            'last_error' => sanitize_text_field($error),
            'updated_at' => current_time('mysql', true),
        ], ['id' => absint($item['id'] ?? 0), 'claim_token' => sanitize_text_field((string)($item['claim_token'] ?? ''))]);
    }

    public function complete(array $item): void {
        global $wpdb;
        $wpdb->delete($this->database->table('server_events'), [
            'id' => absint($item['id'] ?? 0),
            'claim_token' => sanitize_text_field((string)($item['claim_token'] ?? '')),
        ], ['%d', '%s']);
    }

    public function fail(array $item, int $attempts, string $error = '', int $http_status = 0): void {
        global $wpdb;
        $wpdb->update($this->database->table('server_events'), [
            'attempts' => max(0, $attempts),
            'status' => 'failed',
            'claim_token' => null,
            'claimed_at' => null,
            'sent_destinations' => wp_json_encode(array_values(array_unique(array_map('sanitize_key', (array)($item['sent_destinations'] ?? []))))),
            'last_http_status' => max(0, $http_status),
            'last_error' => sanitize_text_field($error),
            'updated_at' => current_time('mysql', true),
        ], ['id' => absint($item['id'] ?? 0), 'claim_token' => sanitize_text_field((string)($item['claim_token'] ?? ''))]);
    }

    public function summary(): array {
        global $wpdb;
        $table = $this->database->table('server_events');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated internal table name.
        $row = $wpdb->get_row("SELECT SUM(CASE WHEN status IN ('queued','retry','processing') THEN 1 ELSE 0 END) AS queued, SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed, MIN(CASE WHEN status IN ('queued','retry','processing') THEN created_at ELSE NULL END) AS oldest FROM {$table}", ARRAY_A);
        $oldest = !empty($row['oldest']) ? strtotime((string)$row['oldest'] . ' UTC') : 0;
        return ['queued' => (int)($row['queued'] ?? 0), 'failed' => (int)($row['failed'] ?? 0), 'oldest' => $oldest ?: 0];
    }

    public function requeue_failed(int $limit = 100): int {
        global $wpdb;
        $limit = max(1, min(500, $limit));
        $table = $this->database->table('server_events');
        $now = current_time('mysql', true);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated internal table name and prepared values.
        $updated = (int)$wpdb->query($wpdb->prepare("UPDATE {$table} SET status='retry', attempts=0, next_attempt=%s, last_error='', last_http_status=0, updated_at=%s WHERE status='failed' ORDER BY updated_at ASC LIMIT %d", $now, $now, $limit));
        if ($updated > 0) {
            $this->schedule_processing();
        }
        return max(0, $updated);
    }

    public function purge(int $days = 30): int {
        global $wpdb;
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(7, min(365, $days)) * DAY_IN_SECONDS);
        $table = $this->database->table('server_events');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated internal table name.
        return max(0, (int)$wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE status = 'failed' AND updated_at < %s", $cutoff)));
    }

    private function decode(array $row): array {
        $payload = json_decode((string)($row['payload'] ?? ''), true);
        if (!is_array($payload)) {
            return [];
        }
        $destinations = json_decode((string)($row['sent_destinations'] ?? ''), true);
        $row['payload'] = $payload;
        $row['sent_destinations'] = is_array($destinations) ? $destinations : [];
        $row['next_attempt'] = strtotime((string)$row['next_attempt'] . ' UTC') ?: 0;
        $row['created_at'] = strtotime((string)$row['created_at'] . ' UTC') ?: 0;
        return $row;
    }

    private function migrate_legacy_option(): void {
        $legacy = get_option('pbggl_server_event_queue', null);
        if (!is_array($legacy)) {
            return;
        }
        foreach ($legacy as $event) {
            if (is_array($event)) {
                $this->enqueue($event);
            }
        }
        delete_option('pbggl_server_event_queue');
    }

    private function legacy_destination_ids(array $event): array {
        // Old versions persisted full URLs that could contain the API secret.
        // Migrate only a non-sensitive indication of which destinations succeeded.
        $ids = (array)($event['sent_destinations'] ?? []);
        foreach ((array)($event['sent_urls'] ?? []) as $url) {
            $ids[] = strpos((string)$url, 'google-analytics.com') !== false ? 'ga4' : 'server';
        }
        return array_values(array_unique(array_filter(array_map('sanitize_key', $ids))));
    }

    private function schedule_processing(): void {
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action('pbggl_server_event_retry', [], 'ggl-suite', true);
        } elseif (!wp_next_scheduled('pbggl_server_event_retry_now')) {
            wp_schedule_single_event(time() + 60, 'pbggl_server_event_retry_now');
        }
    }
}
