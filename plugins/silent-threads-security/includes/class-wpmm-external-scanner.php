<?php
if (!defined('ABSPATH')) exit;

class WPMM_External_Scanner {

    protected static function known_backdoor_paths() {
        return [
            'wp-content/db.php',
            'wp-content/uploads/shell.php',
            'wp-content/uploads/wso.php',
            'wp-content/uploads/c99.php',
            'wp-content/uploads/r57.php',
            'wp-content/uploads/x.php',
            'wp-content/uploads/1.php',
            'wp-content/uploads/up.php',
            'wp-content/uploads/alfa.php',
            'wp-content/wp-vcd.php',
            'wp-content/class-wp-locale-data.php',
        ];
    }

    protected static function sensitive_file_paths() {
        return [
            'wp-config.php.bak',
            'wp-config.bak',
            'wp-config.txt',
            'wp-config.php~',
            '.env',
            '.env.bak',
            'wp-content/debug.log',
            'error_log',
            '.git/config',
        ];
    }

public static function scan($url) {
        $base = trailingslashit($url);

        $home = wp_remote_get($base, ['timeout' => 15, 'redirection' => 3]);
        if (is_wp_error($home)) {
            return ['ok' => false, 'error' => $home->get_error_message()];
        }

        $home_code = wp_remote_retrieve_response_code($home);
        if ($home_code >= 400) {
            return ['ok' => false, 'error' => "Homepage returned HTTP $home_code"];
        }

        $findings = [];
        $findings = array_merge($findings, self::scan_homepage_html(wp_remote_retrieve_body($home)));

        foreach (self::known_backdoor_paths() as $path) {
            $found = self::probe_backdoor_path($base, $path);
            if ($found) $findings[] = $found;
        }

        foreach (self::sensitive_file_paths() as $path) {
            $found = self::probe_sensitive_path($base, $path);
            if ($found) $findings[] = $found;
        }

        $critical = 0;
        foreach ($findings as $f) {
            if ($f['severity'] === 'critical') $critical++;
        }

        return [
            'ok' => true,
            'data' => [
                'site_url'        => $base,
                'last_scan'       => current_time('mysql', true),
                'active_issues'   => count($findings),
                'critical_issues' => $critical,
                'findings'        => $findings,
                'scan_mode'       => 'external',
            ],
        ];
    }

    protected static function scan_homepage_html($html) {
        $findings = [];

        $rules = [
            '/eval\s*\(\s*(atob|unescape)\s*\(/i'
                => ['high', 'An encoded/obfuscated inline script was found (eval + atob/unescape) - a common client-side injection pattern'],
            '/<iframe[^>]*(width\s*=\s*["\']?0|height\s*=\s*["\']?0|display\s*:\s*none)[^>]*>/i'
                => ['medium', 'A hidden iframe was found on the homepage - this can be used to load malicious content invisibly'],
            '/<meta[^>]*http-equiv\s*=\s*["\']refresh["\'][^>]*url\s*=\s*https?:\/\//i'
                => ['medium', 'A meta-refresh redirect to another domain was found on the homepage'],
            '/FilesMan|c99shell|r57shell|b374k|wso[_\s-]*shell/i'
                => ['critical', 'Text matching a known webshell signature was found directly on the public page'],
        ];

        foreach ($rules as $pattern => $meta) {
            if (preg_match($pattern, $html, $m, PREG_OFFSET_CAPTURE)) {
                $findings[] = [
                    'file_path'  => '(homepage HTML)',
                    'severity'   => $meta[0],
                    'reason'     => $meta[1],
                    'snippet'    => WPMM_Detector::extract_snippet($html, $m[0][1]),
                    'first_seen' => current_time('mysql', true),
                    'last_seen'  => current_time('mysql', true),
                    'status'     => 'new',
                ];
            }
        }

        return $findings;
    }

    protected static function probe_backdoor_path($base, $path) {
        $response = wp_remote_get($base . $path, ['timeout' => 8, 'redirection' => 0]);
        if (is_wp_error($response)) return null;

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) return null;

        $body = wp_remote_retrieve_body($response);
        $is_known_shell = (bool) preg_match('/FilesMan|c99shell|r57shell|b374k|wso[_\s-]*shell/i', $body);

        return [
            'file_path'  => $path,
            'severity'   => $is_known_shell ? 'critical' : 'high',
            'reason'     => $is_known_shell
                ? 'A file matching a known webshell signature is publicly accessible at this path'
                : 'A file at a known backdoor/malware file path is publicly accessible (HTTP 200) - review manually',
            'snippet'    => '',
            'first_seen' => current_time('mysql', true),
            'last_seen'  => current_time('mysql', true),
            'status'     => 'new',
        ];
    }

    protected static function probe_sensitive_path($base, $path) {
        $response = wp_remote_get($base . $path, ['timeout' => 8, 'redirection' => 0]);
        if (is_wp_error($response)) return null;

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) return null;

        $body = wp_remote_retrieve_body($response);
        if (trim($body) === '') return null; 

        return [
            'file_path'  => $path,
            'severity'   => 'high',
            'reason'     => 'A sensitive file (backup/config/log) is publicly accessible - it should be removed or blocked',
            'snippet'    => '',
            'first_seen' => current_time('mysql', true),
            'last_seen'  => current_time('mysql', true),
            'status'     => 'new',
        ];
    }
}
