<?php
if (!defined('ABSPATH')) exit;

class WPMM_Self_Audit {

    const OPTION_LAST_RESULTS = 'wpmm_self_audit_last_results';
    const OPTION_LAST_RUN = 'wpmm_self_audit_last_run';

    public static function init() {
        add_action('wpmm_self_audit_event', [__CLASS__, 'run']);
        if (!wp_next_scheduled('wpmm_self_audit_event')) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'wpmm_weekly', 'wpmm_self_audit_event');
        }
    }

    protected static function get_includes_dir() {
        return WPMM_PLUGIN_DIR . 'includes';
    }

public static function check_admin_post_handlers() {
        $issues = [];
        $dir = self::get_includes_dir();
        if (!is_dir($dir)) return $issues;

        $handler_pattern = "/add_action\\('(admin_post_|wp_ajax_)(\\w+)',\\s*\\[(?:__CLASS__|'?(\\w+)'?),\\s*'(\\w+)'\\]\\)/";
        $all_handlers = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') continue;
            $content = WPMM_FS::read($file->getPathname());
            if (preg_match_all($handler_pattern, $content, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $all_handlers[] = ['hook_type' => $m[1], 'action' => $m[2], 'method' => $m[4], 'file' => $file->getPathname(), 'content' => $content];
                }
            }
        }

        foreach ($all_handlers as $h) {
            if (!preg_match('/function\s+' . preg_quote($h['method'], '/') . '\s*\([^)]*\)\s*\{/', $h['content'], $fm, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $start = $fm[0][1] + strlen($fm[0][0]);
            $depth = 1;
            $i = $start;
            $len = strlen($h['content']);
            while ($depth > 0 && $i < $len) {
                if ($h['content'][$i] === '{') $depth++;
                elseif ($h['content'][$i] === '}') $depth--;
                $i++;
            }
            $body = substr($h['content'], $start, $i - $start);

            $has_cap = strpos($body, 'current_user_can') !== false;
            $has_nonce = strpos($body, 'check_admin_referer') !== false || strpos($body, 'wp_verify_nonce') !== false || strpos($body, 'check_ajax_referer') !== false;

            if (!$has_cap || !$has_nonce) {
                $missing = [];
                if (!$has_cap) $missing[] = 'capability check';
                if (!$has_nonce) $missing[] = 'nonce check';
                $hook_label = $h['hook_type'] === 'wp_ajax_' ? 'wp_ajax_' : 'admin_post_';
                $issues[] = [
                    'severity' => (!$has_cap && $h['hook_type'] === 'wp_ajax_') ? 'critical' : 'high',
                    'category' => 'admin_post_handler',
                    'message' => "Handler for '{$hook_label}{$h['action']}' ({$h['method']}) is missing: " . implode(' and ', $missing) . ($h['hook_type'] === 'wp_ajax_' && !$has_cap ? ' - a wp_ajax_ handler missing a capability check is reachable by any logged-in user, including a low-privilege subscriber, the exact real-world vulnerability pattern behind several major published WordPress plugin CVEs.' : '.'),
                    'file' => basename($h['file']),
                ];
            }
        }

        return $issues;
    }

public static function check_unescaped_output() {
        $issues = [];
        $dir = self::get_includes_dir();
        if (!is_dir($dir)) return $issues;

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') continue;
            $lines = file($file->getPathname());
            foreach ($lines as $lineno => $line) {
                if (strpos($line, 'echo') === false) continue;
                if (strpos($line, '$_GET') === false && strpos($line, '$_POST') === false && strpos($line, '$_REQUEST') === false) continue;
                if (!preg_match('/echo\s+([^;]*\$_(?:GET|POST|REQUEST)\[[^;]*);/', $line, $m)) continue;
                if (preg_match('/esc_html|esc_attr|esc_url|intval|\(int\)|absint|sanitize_/', $m[1])) continue;

                $issues[] = [
                    'severity' => 'critical',
                    'category' => 'unescaped_output',
                    'message' => 'Unescaped superglobal echo at line ' . ($lineno + 1) . '.',
                    'file' => basename($file->getPathname()),
                ];
            }
        }

        return $issues;
    }

    public static function run() {
        $issues = array_merge(
            self::check_admin_post_handlers(),
            self::check_unescaped_output()
        );

        update_option(self::OPTION_LAST_RESULTS, $issues, false);
        update_option(self::OPTION_LAST_RUN, current_time('mysql', true), false);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('self_audit_ran', 'site', 'Weekly automated self-audit ran - found ' . count($issues) . ' genuine issue(s).');
        }

        if (!empty($issues) && class_exists('WPMM_Notifications')) {
            $critical = array_filter($issues, function ($i) { return $i['severity'] === 'critical'; });
            if (!empty($critical)) {
                WPMM_Notifications::notify('malware_detected', 'Weekly automated self-audit found ' . count($critical) . ' critical issue(s) in this plugin\'s own code. Review the Security Center for details.', 'critical');
            }
        }

        return $issues;
    }

    public static function get_last_results() {
        return get_option(self::OPTION_LAST_RESULTS, []);
    }

    public static function get_last_run() {
        return get_option(self::OPTION_LAST_RUN, null);
    }
}
