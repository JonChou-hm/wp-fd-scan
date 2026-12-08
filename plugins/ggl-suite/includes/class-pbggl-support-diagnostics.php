<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Support_Diagnostics {
    public static function build(Settings $settings, string $edition): string {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $theme = wp_get_theme();
        $active_plugins = (array)get_option('active_plugins', []);
        if (is_multisite()) {
            $active_plugins = array_values(array_unique(array_merge(
                $active_plugins,
                array_keys((array)get_site_option('active_sitewide_plugins', []))
            )));
        }
        $plugins = get_plugins();
        $plugin_rows = [];
        foreach ($active_plugins as $plugin_file) {
            if (empty($plugins[$plugin_file])) {
                continue;
            }
            $plugin_rows[] = sprintf(
                '- %s %s',
                sanitize_text_field($plugins[$plugin_file]['Name'] ?? $plugin_file),
                sanitize_text_field($plugins[$plugin_file]['Version'] ?? '')
            );
        }
        natcasesort($plugin_rows);

        $gtm_id = strtoupper(trim((string)$settings->get('gtm_id', '')));
        $conflict = get_option('pbggl_conflict_report', []);
        $last_purchase = (int)get_option('pbggl_last_purchase_seen_ts', 0);
        $lines = [
            'GGL Suite diagnostic report',
            '',
            'Site',
            '- Site URL: ' . home_url('/'),
            '- WordPress: ' . get_bloginfo('version'),
            '- PHP: ' . PHP_VERSION,
            '- WooCommerce: ' . (defined('WC_VERSION') ? WC_VERSION : 'not active'),
            '- Multisite: ' . (is_multisite() ? 'yes' : 'no'),
            '- Locale: ' . get_locale(),
            '- Timezone: ' . wp_timezone_string(),
            '- Permalink structure: ' . ((string)get_option('permalink_structure', '') !== '' ? 'custom' : 'plain'),
            '- Theme: ' . sanitize_text_field($theme->get('Name')) . ' ' . sanitize_text_field($theme->get('Version')),
            '',
            'GGL Suite',
            '- Version: ' . PBGGL_VERSION,
            '- Edition: ' . sanitize_key($edition),
            '- GTM injection: ' . ((int)$settings->get('enabled', 0) === 1 ? 'enabled' : 'disabled'),
            '- GTM ID: ' . ($gtm_id === '' ? 'not configured' : (preg_match('/^GTM-[A-Z0-9]+$/', $gtm_id) ? 'configured and valid' : 'configured but invalid')),
            '- DataLayer: ' . ((int)$settings->get('data_layer_enabled', 0) === 1 ? 'enabled' : 'disabled'),
            '- External GTM/dataLayer-only mode: ' . ((int)$settings->get('data_layer_without_gtm_enabled', 0) === 1 ? 'enabled' : 'disabled'),
            '- Consent Mode: ' . ((int)$settings->get('consent_mode_enabled', 0) === 1 ? 'enabled' : 'disabled'),
            '- Legal basis confirmed: ' . ((int)$settings->get('legal_basis_confirmed', 0) === 1 ? 'yes' : 'no'),
            '- Attribution: ' . ((int)$settings->get('attribution_enabled', 0) === 1 ? 'enabled' : 'disabled'),
            '- Event logging: ' . ((int)$settings->get('logging_enabled', 0) === 1 ? 'enabled' : 'disabled'),
            '- Health monitoring: ' . ((int)$settings->get('health_monitor_enabled', 0) === 1 ? 'enabled' : 'disabled'),
            '- Server container URL: ' . (trim((string)$settings->get('server_container_url', '')) !== '' ? 'configured' : 'not configured'),
            '- Last purchase event: ' . ($last_purchase > 0 ? gmdate('Y-m-d H:i:s', $last_purchase) . ' UTC' : 'not recorded'),
            '- Conflict flags: ' . (is_array($conflict) ? count((array)($conflict['flags'] ?? [])) : 0),
            '',
            'Active plugins',
        ];
        $lines = array_merge($lines, $plugin_rows ?: ['- None reported']);

        return self::redact(implode("\n", $lines));
    }

    public static function hash(string $report): string {
        return hash_hmac('sha256', $report, wp_salt('nonce'));
    }

    public static function matches_hash(string $report, string $hash): bool {
        return $hash !== '' && hash_equals(self::hash($report), $hash);
    }

    private static function redact(string $report): string {
        $patterns = [
            '/\b(pbsb_[ar]_[A-Za-z0-9_-]+)\b/i',
            '/\b(authorization|password|secret|token|license(?:_key)?)\s*[:=]\s*[^\s]+/i',
            '/\bAKIA[0-9A-Z]{16}\b/',
            '/\b[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}\b/',
        ];
        $report = preg_replace($patterns, '[redacted]', $report);
        return is_string($report) ? substr($report, 0, 50000) : '';
    }
}
