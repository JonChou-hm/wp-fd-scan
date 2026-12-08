<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Check_404s {

    public $id = '404s';

    // ─── Called on plugin activation ──────────────────────────────────────────
    public static function create_table() {
        global $wpdb;
        $table           = $wpdb->prefix . 'fixseal_404_log'; // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id          bigint(20)   NOT NULL AUTO_INCREMENT,
            url         varchar(500) NOT NULL,
            referrer    varchar(500) NOT NULL DEFAULT '',
            last_hit    datetime     NOT NULL,
            hit_count   int(11)      NOT NULL DEFAULT 1,
            PRIMARY KEY (id),
            UNIQUE KEY url (url(255)),
            KEY last_hit (last_hit)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    // ─── Hooked to template_redirect — logs real broken links only ───────────
    public static function log_404() {
        if ( ! is_404() ) {
            return;
        }

        $parsed = wp_parse_url( home_url( add_query_arg( null, null ) ) );
        $scheme = $parsed['scheme'] ?? 'https';
        $host   = $parsed['host']   ?? '';
        $path   = $parsed['path']   ?? '/';

        // ── Skip the plugin's own private CPT URLs ────────────────────────────
        if ( strpos( $path, '/fixseal_lead/' ) !== false ) {
            return;
        }

        // ── Skip security probe / bot scanner paths (not real broken links) ──
        $probe_patterns = [
            '.git/',        // Git config/objects exposure probe
            '/.env',        // Environment file probe
            '.sql',         // Database dump probe
            '.bak',         // Backup file probe
            'wp-plain.php', // WordPress backdoor probe
            'xmlrpc.php',   // XML-RPC brute-force probe
            '/.well-known/acme', // ACME challenge noise
            '/up.php',      // Malware shell upload probe
            '/shell.php', '/r57.php', '/c99.php', '/b374k.php',
            'wp-config.php.bak', 'wp-config.php.old',
        ];
        foreach ( $probe_patterns as $pattern ) {
            if ( stripos( $path, $pattern ) !== false ) {
                return;
            }
        }

        // ── Skip .php files with query strings — malware probe pattern ────────
        if ( ! empty( $parsed['query'] ) && preg_match( '/\.php$/i', $path ) ) {
            return;
        }

        // ── Log the URL without query string (avoids cache-buster duplicates) ─
        $url      = $scheme . '://' . $host . $path;
        $referrer = sanitize_text_field( wp_get_referer() ?: '' );

        global $wpdb;
        $table = $wpdb->prefix . 'fixseal_404_log'; // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( $wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "INSERT INTO {$table} (url, referrer, last_hit, hit_count)
             VALUES (%s, %s, NOW(), 1)
             ON DUPLICATE KEY UPDATE hit_count = hit_count + 1, last_hit = NOW()",
            $url,
            $referrer
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    // ─── Called by daily cron — purge entries older than 30 days ──────────────
    public static function purge_old_logs() {
        global $wpdb;
        $table = $wpdb->prefix . 'fixseal_404_log'; // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( "DELETE FROM {$table} WHERE last_hit < DATE_SUB(NOW(), INTERVAL 30 DAY)" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    // ─── Health check ─────────────────────────────────────────────────────────
    public function run() {
        global $wpdb;
        $table = $wpdb->prefix . 'fixseal_404_log'; // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        // Bail if table doesn't exist yet
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            return [
                'check'    => $this->id,
                'status'   => 'skip',
                'score'    => 100,
                'message'  => '404 log not yet initialized — will start tracking on next page load',
                'detail'   => [],
                'fixed_at' => null,
            ];
        }

        // Remove log entries that already have a redirect configured — they're resolved.
        $redirects = get_option( 'fixseal_redirects', [] );
        foreach ( $redirects as $r ) {
            $path = $r['from'] ?? '';
            if ( $path ) {
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                    "DELETE FROM {$table} WHERE url LIKE %s",
                    '%' . $wpdb->esc_like( $path ) . '%'
                ) );
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
        }

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $unique_404s = (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT COUNT(*) FROM {$table} WHERE last_hit >= DATE_SUB(NOW(), INTERVAL 24 HOUR)"
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $top_404s = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT url, hit_count FROM {$table}
             WHERE last_hit >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
             ORDER BY hit_count DESC LIMIT 5",
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        // Check if homepage itself is 404ing
        $home_url     = get_home_url();
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $homepage_404 = (bool) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            "SELECT id FROM {$table} WHERE url = %s AND last_hit >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            $home_url
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ( $homepage_404 ) {
            $status = 'critical'; $score = 0;
            $msg    = 'Homepage is returning a 404 error — site may be down';
        } elseif ( $unique_404s >= 11 ) {
            $status = 'critical'; $score = 10;
            $msg    = "{$unique_404s} unique 404 URLs in the last 24 hours";
        } elseif ( $unique_404s >= 3 ) {
            $status = 'warning'; $score = 60;
            $msg    = "{$unique_404s} unique 404 URLs in the last 24 hours";
        } else {
            $status = 'ok'; $score = 100;
            $msg    = $unique_404s === 0
                ? 'No 404 errors in the last 24 hours'
                : "{$unique_404s} 404 URL(s) in last 24h — within normal range";
        }

        return [
            'check'    => $this->id,
            'status'   => $status,
            'score'    => $score,
            'message'  => $msg,
            'detail'   => [
                'unique_404s'   => $unique_404s,
                'top_urls'      => $top_404s,
                'homepage_404'  => $homepage_404,
            ],
            'fixed_at' => null,
        ];
    }
}
