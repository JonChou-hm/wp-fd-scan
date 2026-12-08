<?php

namespace EAEE\Logging;

if (!defined('ABSPATH')) exit;

class Logger
{
    public static function init()
    {
        add_action('prepare_logger', [self::class, 'log']);
    }
    /**
     * Dev log açık mı?
     */
    public static function isEnabled(): bool
    {
        return get_option('eaee_log_tracking_enabled', 'no') === 'yes';
    }

    /**
     * Genel loglayıcı
     * @param 'error'|'warning'|'info' $level
     * @param string $message
     * @param array<string,mixed> $context
     */
    public static function log(string $level, string $message, array $context = []): void
    {
        if (! self::isEnabled()) {
            return;
        }

        // Seviye normalizasyonu
        $level = strtolower($level);
        if (!in_array($level, ['error', 'warning', 'info'], true)) {
            $level = 'info';
        }

        // Maskeleme
        array_walk_recursive($context, function (&$v, $k) {
            $k = strtolower((string) $k);
            if (strpos($k, 'license') !== false || strpos($k, 'secret') !== false || strpos($k, 'token') !== false || strpos($k, 'pass') !== false) {
                $v = self::mask((string) $v);
            }
            if (strpos($k, 'email') !== false) {
                $v = self::maskEmail((string) $v);
            }
        });

        // Context JSON (kırpma)
        $ctx_json = wp_json_encode($context, JSON_UNESCAPED_UNICODE);
        if (!is_string($ctx_json)) {
            $ctx_json = '{}';
        } elseif (strlen($ctx_json) > 60000) {
            $ctx_json = substr($ctx_json, 0, 60000) . '…';
        }

        $endpoint = isset($context['endpoint']) ? (string) $context['endpoint'] : null;

        $row = [
            'created_at' => current_time('mysql'),
            'level'      => $level,
            'endpoint'   => $endpoint,
            'message'    => sanitize_text_field($message),
            'context'    => $ctx_json,
            'site_ver'   => get_bloginfo('version'),
            'plugin_ver' => defined('EAEE_VER') ? EAEE_VER : null,
            'wp_ver'     => get_bloginfo('version'),
            'wc_ver'     => defined('WC_VERSION') ? WC_VERSION : null,
        ];

        // Tablo var mı?
        global $wpdb;
        $table = $wpdb->prefix . 'eaee_logs';

        // Tablo hazır mı? (aktivasyonda/helpers.php içinde 'eaee_log_tracking_enabled' = 'yes' olarak set edilmeli)
        if ('yes' !== get_option('eaee_log_tracking_enabled')) {
            // Tablo yoksa fallback: PHP error_log
            // error_log(sprintf('[EAEE][%s] %s | %s', strtoupper($level), $row['message'], $ctx_json));
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Intentional insert via $wpdb; not cacheable.
        $ok = $wpdb->insert(
            $table,
            $row,
            ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        if ($ok === false) {
            // DB insert başarısız → fallback
            //    error_log(sprintf('[EAEE][%s][DB-FAIL] %s | %s', strtoupper($level), $row['message'], $ctx_json));
            return;
        }
        // Invalidate cached count to keep trim() accurate
        wp_cache_delete('eaee_logs_count', 'eaee');

        self::trim();
    }

    /**
     * Kayıt sayısını makul sınırda tut
     */
    private static function trim(int $max = 800): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'eaee_logs';
        $cache_key = 'eaee_logs_count';
        $count = wp_cache_get($cache_key, 'eaee');
        if (false === $count) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Aggregation query; minimal cost and cached below; $table is a trusted internal table name.
            $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
            wp_cache_set($cache_key, $count, 'eaee', 60); // cache for 60 seconds
        }
        if ($count > $max) {
            $toDelete = $count - $max;
            // En eski kayıtları sil
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Maintenance delete; not cacheable; $table is a trusted internal table name.
            $wpdb->query($wpdb->prepare("DELETE FROM {$table} ORDER BY id ASC LIMIT %d", $toDelete));
            wp_cache_delete($cache_key, 'eaee');
        }
    }

    private static function mask(string $s): string
    {
        if ($s === '') return $s;
        $len = strlen($s);
        if ($len <= 6) return str_repeat('*', $len);
        return substr($s, 0, 2) . str_repeat('*', $len - 6) . substr($s, -4);
    }

    private static function maskEmail(string $s): string
    {
        if (!is_email($s)) return $s;
        [$u, $d] = explode('@', $s, 2);
        $u = self::mask($u);
        return $u . '@' . $d;
    }
}
