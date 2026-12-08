<?php
namespace PBGGL;

defined('ABSPATH') || exit;

/**
 * Minimal operational observations used for health and reconciliation.
 * No contact data, IP address, cookies or complete payloads are stored here.
 */
final class Observations {
    private $database;
    private $table;

    public function __construct(Database $database) {
        $this->database = $database;
        $this->table = $database->table('observations');
    }

    public function record(
        string $event_name,
        string $event_id,
        string $source,
        string $status = 'observed',
        int $order_id = 0,
        int $product_id = 0,
        array $context = []
    ): bool {
        global $wpdb;
        $event_id = sanitize_key($event_id);
        if ($event_id === '') {
            return false;
        }
        $safe_context = array_intersect_key($context, array_flip([
            'currency', 'value', 'http_status', 'attempt', 'reason', 'refund_id',
        ]));
        $now = current_time('mysql', true);
        $sql = $wpdb->prepare(
            "INSERT INTO {$this->table}
                (event_id,event_name,source,status,order_id,product_id,context,occurred_at,updated_at)
             VALUES (%s,%s,%s,%s,%d,%d,%s,%s,%s)
             ON DUPLICATE KEY UPDATE status=VALUES(status), source=VALUES(source),
                context=VALUES(context), updated_at=VALUES(updated_at)",
            $event_id,
            sanitize_key($event_name),
            sanitize_key($source),
            sanitize_key($status),
            $order_id,
            $product_id,
            empty($safe_context) ? null : wp_json_encode($safe_context),
            $now,
            $now
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fully prepared query; table is derived from $wpdb->prefix.
        return false !== $wpdb->query($sql);
    }

    public function update_status(string $event_id, string $status, array $context = []): bool {
        global $wpdb;
        $data = [
            'status' => sanitize_key($status),
            'updated_at' => current_time('mysql', true),
        ];
        $format = ['%s', '%s'];
        if (!empty($context)) {
            $data['context'] = wp_json_encode(array_intersect_key($context, array_flip([
                'currency', 'value', 'http_status', 'attempt', 'reason', 'refund_id',
            ])));
            $format[] = '%s';
        }
        return false !== $wpdb->update($this->table, $data, ['event_id' => sanitize_key($event_id)], $format, ['%s']);
    }

    public function count_recent(string $event_name, int $days = 30, array $statuses = []): int {
        global $wpdb;
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(1, $days) * DAY_IN_SECONDS);
        $sql = $wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE event_name=%s AND occurred_at >= %s",
            sanitize_key($event_name),
            $cutoff
        );
        if (!empty($statuses)) {
            $statuses = array_values(array_filter(array_map('sanitize_key', $statuses)));
            if (!empty($statuses)) {
                $placeholders = implode(',', array_fill(0, count($statuses), '%s'));
                $sql .= $wpdb->prepare(" AND status IN ({$placeholders})", $statuses);
            }
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic status placeholders are prepared above.
        return (int)$wpdb->get_var($sql);
    }

    public function observed_order_ids(int $days = 30): array {
        global $wpdb;
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(1, $days) * DAY_IN_SECONDS);
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT order_id FROM {$this->table}
             WHERE event_name='purchase' AND order_id > 0 AND occurred_at >= %s",
            $cutoff
        ));
        return array_values(array_unique(array_map('absint', is_array($rows) ? $rows : [])));
    }

    public function observed_order_ids_for(array $order_ids): array {
        global $wpdb;
        $order_ids = array_slice(array_values(array_unique(array_filter(array_map('absint', $order_ids)))), 0, 500);
        if (empty($order_ids)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($order_ids), '%d'));
        $sql = $wpdb->prepare(
            "SELECT DISTINCT order_id FROM {$this->table}
             WHERE event_name='purchase' AND order_id IN ({$placeholders})",
            $order_ids
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Every dynamic ID uses a prepared placeholder.
        $rows = $wpdb->get_col($sql);
        return array_values(array_unique(array_map('absint', is_array($rows) ? $rows : [])));
    }

    public function recent(int $limit = 25): array {
        global $wpdb;
        $limit = max(1, min(100, $limit));
        return (array)$wpdb->get_results(
            $wpdb->prepare(
                "SELECT event_name,source,status,order_id,occurred_at,updated_at
                 FROM {$this->table} ORDER BY occurred_at DESC LIMIT %d",
                $limit
            ),
            ARRAY_A
        );
    }

    public function duplicate_order_observations(string $event_name = 'purchase', int $days = 30): int {
        global $wpdb;
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(1, min(365, $days)) * DAY_IN_SECONDS);
        $sql = $wpdb->prepare(
            "SELECT COUNT(*) FROM (
                SELECT order_id FROM {$this->table}
                WHERE event_name=%s AND order_id > 0 AND occurred_at >= %s
                GROUP BY order_id HAVING COUNT(DISTINCT event_id) > 1
            ) duplicate_orders",
            sanitize_key($event_name),
            $cutoff
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Values are prepared; table is derived from the WordPress prefix.
        return (int)$wpdb->get_var($sql);
    }

    public function purge(int $days = 90): int {
        global $wpdb;
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(7, $days) * DAY_IN_SECONDS);
        $wpdb->query($wpdb->prepare("DELETE FROM {$this->table} WHERE occurred_at < %s", $cutoff));
        return (int)$wpdb->rows_affected;
    }
}
