<?php
if (!defined('ABSPATH')) exit;

class WPMM_Integrity {

    const MANIFEST      = 'integrity.json';
    const OPTION_STATE  = 'wpmm_integrity_state';
    const RECHECK_EVERY = HOUR_IN_SECONDS;

    public static function init() {
        add_action('admin_notices', [__CLASS__, 'render_notice']);
    }

    public static function canonical_message($version, array $files) {
        ksort($files, SORT_STRING);
        $lines = ['wpmm-integrity|' . $version];
        foreach ($files as $path => $hash) $lines[] = $path . ':' . strtolower($hash);
        return implode("\n", $lines);
    }

    public static function file_hash($absolute_path) {
        $content = WPMM_FS::read($absolute_path);
        if ($content === false) return null;
        return hash('sha256', str_replace("\r\n", "\n", $content));
    }

    public static function fingerprint() {
        $dir = trailingslashit(WPMM_PLUGIN_DIR); $parts = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $parts[] = substr($f->getPathname(), strlen($dir)) . '|' . $f->getMTime() . '|' . $f->getSize();
        sort($parts, SORT_STRING);
        return md5(implode("\n", $parts));
    }

    public static function status($force = false) {
        static $memo = null;
        if (!$force && $memo !== null) return $memo;
        $state = get_option(self::OPTION_STATE, []);
        $fp = self::fingerprint();
        $fresh = is_array($state) && ($state['version'] ?? '') === WPMM_VERSION
            && ($state['fingerprint'] ?? '') === $fp
            && (time() - (int) ($state['checked_at'] ?? 0)) < self::RECHECK_EVERY;
        if (!$force && $fresh) return $memo = $state;
        $state = self::compute() + ['version' => WPMM_VERSION, 'checked_at' => time(), 'fingerprint' => $fp];
        update_option(self::OPTION_STATE, $state, false);
        if (!empty($state['tampered'])) self::report($state['reason']);
        return $memo = $state;
    }

    public static function is_tampered() {
        $s = self::status();
        return !empty($s['tampered']);
    }

    protected static function compute() {
        if (!class_exists('WPMM_License') || !WPMM_License::public_key_configured()) {
            return ['tampered' => false, 'verified' => false, 'reason' => 'Release signing key not configured yet.'];
        }
        $dir = trailingslashit(WPMM_PLUGIN_DIR);
        $raw = WPMM_FS::read($dir . self::MANIFEST);
        $m = $raw ? json_decode($raw, true) : null;
        if (!is_array($m) || empty($m['files']) || !is_array($m['files']) || empty($m['signature']) || empty($m['version'])) {
            return ['tampered' => true, 'verified' => false, 'reason' => 'The signed file manifest is missing or unreadable.'];
        }
        if ((string) $m['version'] !== WPMM_VERSION) {
            return ['tampered' => true, 'verified' => false, 'reason' => 'The file manifest belongs to a different version.'];
        }
        if (!WPMM_License::verify_release_signature(self::canonical_message($m['version'], $m['files']), $m['signature'])) {
            return ['tampered' => true, 'verified' => false, 'reason' => 'The file manifest is not signed by the official release key.'];
        }
        foreach ($m['files'] as $rel => $expected) {
            $rel = (string) $rel;
            if ($rel === '' || strpos($rel, '..') !== false || $rel[0] === '/' || $rel === self::MANIFEST) {
                return ['tampered' => true, 'verified' => false, 'reason' => 'The file manifest contains an invalid path.'];
            }
            $actual = self::file_hash($dir . $rel);
            if ($actual === null) return ['tampered' => true, 'verified' => true, 'reason' => 'A plugin file is missing: ' . $rel];
            if (!hash_equals(strtolower((string) $expected), $actual)) return ['tampered' => true, 'verified' => true, 'reason' => 'A plugin file was modified: ' . $rel];
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile() || strtolower($f->getExtension()) !== 'php') continue;
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir)));
            if (!isset($m['files'][$rel])) return ['tampered' => true, 'verified' => true, 'reason' => 'An unexpected PHP file was added: ' . $rel];
        }
        return ['tampered' => false, 'verified' => true, 'reason' => ''];
    }

    protected static function report($reason) {
        if (get_transient('wpmm_integrity_reported')) return;
        set_transient('wpmm_integrity_reported', 1, DAY_IN_SECONDS);
        if (class_exists('WPMM_Activity_Log')) WPMM_Activity_Log::log('integrity_failed', 'wp-malware-monitor', 'Plugin stopped: ' . $reason);
    }

    public static function render_notice() {
        if (!current_user_can('manage_options')) return;
        $s = get_option(self::OPTION_STATE, []);
        if (empty($s['tampered'])) return;
        echo '<div class="notice notice-error"><p><strong>Silent Threads Security has stopped protecting this site:</strong> ' . esc_html($s['reason']) . ' Reinstall the plugin from your account to restore protection.</p></div>';
    }
}
