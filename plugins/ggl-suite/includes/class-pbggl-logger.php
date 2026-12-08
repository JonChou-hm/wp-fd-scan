<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Logger {
    private const SCHEMA_VERSION = '3';
    private $settings;
    private $table;

    public function __construct(Settings $settings) {
        $this->settings = $settings;
        global $wpdb;
        $this->table = $wpdb->prefix . 'pbggl_events';
    }

    public function table_name(): string {
        return $this->table;
    }

    public function is_enabled(): bool {
        return (int)$this->settings->get('logging_enabled', 0) === 1;
    }

    public function maybe_install(): void {
        if (!is_admin()) {
            return;
        }
        $installed = (string)get_option('pbggl_db_version', '');
        if ($installed === self::SCHEMA_VERSION) {
            return;
        }
        $this->install();
        update_option('pbggl_db_version', self::SCHEMA_VERSION, false);
    }

    public function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $table = $this->table;
        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL,
            level VARCHAR(16) NOT NULL DEFAULT 'info',
            domain VARCHAR(32) NOT NULL DEFAULT 'tracking',
            event_name VARCHAR(100) NOT NULL,
            message TEXT NULL,
            client_id VARCHAR(64) NULL,
            user_id BIGINT(20) UNSIGNED NULL,
            order_id BIGINT(20) UNSIGNED NULL,
            product_id BIGINT(20) UNSIGNED NULL,
            value DECIMAL(18,6) NULL,
            currency VARCHAR(12) NULL,
            payload LONGTEXT NULL,
            PRIMARY KEY (id),
            KEY event_name (event_name),
            KEY level (level),
            KEY domain (domain),
            KEY created_at (created_at),
            KEY order_id (order_id),
            KEY product_id (product_id),
            KEY client_id (client_id)
        ) {$charset};";
        dbDelta($sql);
        $this->migrate_legacy_option_log();
    }

    public function log(string $event_name, array $payload = [], array $ctx = []): void {
        if (!$this->is_enabled()) {
            return;
        }
        $this->ensure_schema();
        global $wpdb;

        $client_id = isset($ctx['client_id']) ? (string)$ctx['client_id'] : $this->get_client_id();
        $user_id = isset($ctx['user_id']) ? absint($ctx['user_id']) : (is_user_logged_in() ? get_current_user_id() : 0);
        $order_id = isset($ctx['order_id']) ? absint($ctx['order_id']) : 0;
        $product_id = isset($ctx['product_id']) ? absint($ctx['product_id']) : 0;
        $value = array_key_exists('value', $ctx) ? (float)$ctx['value'] : null;
        $currency = isset($ctx['currency']) ? (string)$ctx['currency'] : null;

        $wpdb->insert(
            $this->table,
            [
                'created_at' => current_time('mysql'),
                'level' => 'info',
                'domain' => 'tracking',
                'event_name' => $event_name,
                'message' => null,
                'client_id' => $client_id ?: null,
                'user_id' => $user_id ?: null,
                'order_id' => $order_id ?: null,
                'product_id' => $product_id ?: null,
                'value' => $value,
                'currency' => $currency,
                'payload' => !empty($payload) ? wp_json_encode($this->redact($payload)) : null,
            ],
            ['%s','%s','%s','%s','%s','%s','%d','%d','%d','%f','%s','%s']
        );

    }

    public function debug(string $domain, string $message, array $context = []): void {
        $this->write('debug', $domain, $message, $context);
    }

    public function info(string $domain, string $message, array $context = []): void {
        $this->write('info', $domain, $message, $context);
    }

    public function warning(string $domain, string $message, array $context = []): void {
        $this->write('warning', $domain, $message, $context);
    }

    public function error(string $domain, string $message, array $context = []): void {
        $this->write('error', $domain, $message, $context);
    }

    public function critical(string $domain, string $message, array $context = []): void {
        $this->write('critical', $domain, $message, $context);
    }

    public function write(string $level, string $domain, string $message, array $context = []): void {
        if (!$this->is_enabled()) {
            return;
        }
        $this->ensure_schema();
        $levels = ['debug', 'info', 'warning', 'error', 'critical'];
        $domains = ['tracking', 'health', 'feed', 'audience', 'server', 'migration', 'support', 'catalog', 'profit'];
        $level = in_array($level, $levels, true) ? $level : 'info';
        $domain = in_array($domain, $domains, true) ? $domain : 'tracking';
        global $wpdb;
        $wpdb->insert($this->table, [
            'created_at' => current_time('mysql'),
            'level' => $level,
            'domain' => $domain,
            'event_name' => 'pbggl_log',
            'message' => sanitize_textarea_field(substr($message, 0, 1000)),
            'payload' => empty($context) ? null : wp_json_encode($this->redact($context)),
        ], ['%s', '%s', '%s', '%s', '%s', '%s']);
    }

    private function ensure_schema(): void {
        if ((string)get_option('pbggl_db_version', '') === self::SCHEMA_VERSION) {
            return;
        }
        $this->install();
        update_option('pbggl_db_version', self::SCHEMA_VERSION, false);
    }

    public function purge_old(): int {
        global $wpdb;
        $days = max(1, (int)$this->settings->get('logging_retention_days', 15));
        $cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp') - ($days * DAY_IN_SECONDS));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the WordPress database prefix and a fixed plugin suffix during logger construction.
        $wpdb->query($wpdb->prepare("DELETE FROM {$this->table} WHERE created_at < %s", $cutoff));
        return (int)$wpdb->rows_affected;
    }

    private function trim_to_limit(int $limit): void {
        if ($limit < 1) {
            return;
        }
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the WordPress database prefix and a fixed plugin suffix during logger construction.
            "SELECT id FROM {$this->table} ORDER BY id DESC LIMIT 1 OFFSET %d",
            $limit - 1
        ));
        if ($id) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the WordPress database prefix and a fixed plugin suffix during logger construction.
            $wpdb->query($wpdb->prepare("DELETE FROM {$this->table} WHERE id < %d", (int)$id));
        }
    }

    private function get_client_id(): string {
        if (empty($_COOKIE['_ga'])) {
            return '';
        }
        $ga = sanitize_text_field(wp_unslash((string)$_COOKIE['_ga']));
        $parts = explode('.', $ga);
        if (count($parts) >= 4) {
            return $parts[count($parts) - 2] . '.' . $parts[count($parts) - 1];
        }
        return '';
    }

    private function migrate_legacy_option_log(): void {
        $legacy = get_option('pbggl_event_log', []);
        if (!is_array($legacy) || empty($legacy)) {
            return;
        }

        global $wpdb;
        foreach ($legacy as $row) {
            if (!is_array($row) || empty($row['event'])) {
                continue;
            }
            $ctx = isset($row['ctx']) && is_array($row['ctx']) ? $row['ctx'] : [];
            $payload = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : [];
            $wpdb->insert(
                $this->table,
                [
                    'created_at' => !empty($row['ts']) ? gmdate('Y-m-d H:i:s', (int)$row['ts']) : current_time('mysql'),
                    'level' => 'info',
                    'domain' => 'tracking',
                    'event_name' => sanitize_key((string)$row['event']),
                    'message' => null,
                    'client_id' => isset($ctx['client_id']) ? (string)$ctx['client_id'] : null,
                    'user_id' => isset($ctx['user_id']) ? absint($ctx['user_id']) : null,
                    'order_id' => isset($ctx['order_id']) ? absint($ctx['order_id']) : null,
                    'product_id' => isset($ctx['product_id']) ? absint($ctx['product_id']) : null,
                    'value' => array_key_exists('value', $ctx) ? (float)$ctx['value'] : null,
                    'currency' => isset($ctx['currency']) ? (string)$ctx['currency'] : null,
                    'payload' => !empty($payload) ? wp_json_encode($this->redact($payload)) : null,
                ],
                ['%s','%s','%s','%s','%s','%s','%d','%d','%d','%f','%s','%s']
            );
        }
        delete_option('pbggl_event_log');
    }

    private function redact(array $value): array {
        $redacted = [];
        foreach ($value as $key => $item) {
            $key_text = strtolower((string)$key);
            if (preg_match('/token|secret|password|authorization|api[_-]?key|licen[cs]e|cookie/', $key_text)) {
                $redacted[$key] = '[redacted]';
            } elseif (is_array($item)) {
                $redacted[$key] = $this->redact($item);
            } elseif (is_scalar($item) || null === $item) {
                $redacted[$key] = $item;
            }
        }
        return $redacted;
    }
}
