<?php
if (!defined('ABSPATH')) exit;

class WPMM_Secret_Rotation {

    const KEYS = [
        'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY',
        'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT',
    ];

    public static function init() {
        add_action('admin_post_wpmm_rotate_secret_keys', [__CLASS__, 'handle_rotate']);
    }

    public static function get_wp_config_path() {

$path = null;
        if (is_file(ABSPATH . 'wp-config.php')) $path = ABSPATH . 'wp-config.php';
        elseif (is_file(dirname(ABSPATH) . '/wp-config.php')) $path = dirname(ABSPATH) . '/wp-config.php';

return apply_filters('wpmm_secret_rotation_config_path', $path);
    }

protected static function generate_key_value($length = 64) {
        $charset = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%^&*()-_=+[]{}|;:,.<>?';
        $value = '';
        for ($i = 0; $i < $length; $i++) {
            $value .= $charset[wp_rand(0, strlen($charset) - 1)];
        }
        return $value;
    }

    public static function backup_dir() {
        $uploads = wp_upload_dir();
        $base = (is_array($uploads) && empty($uploads['error']) && !empty($uploads['basedir'])) ? $uploads['basedir'] : WP_CONTENT_DIR;
        $dir = $base . '/silent-threads-security/secret-backups';
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);

WPMM_FS::write($dir . '/.htaccess', "Require all denied\n"); // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- writes a deny-all guard file into this plugin's own data folder under wp-content (not the plugin folder); the folder location is kept so existing data stays reachable.
            WPMM_FS::write($dir . '/index.php', "<?php // Silence is golden.\n"); // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- writes a deny-all guard file into this plugin's own data folder under wp-content (not the plugin folder); the folder location is kept so existing data stays reachable.
        }
        return $dir;
    }

public static function rotate_keys() {
        $config_path = self::get_wp_config_path();
        if (!$config_path) {
            return ['success' => false, 'error' => 'wp-config.php could not be located.'];
        }
        if (!wp_is_writable($config_path)) {
            return ['success' => false, 'error' => 'wp-config.php is not writable by the web server. Rotate the keys manually, or fix file permissions and try again.'];
        }

        $original_content = WPMM_FS::read($config_path);
        if ($original_content === false) {
            return ['success' => false, 'error' => 'wp-config.php could not be read.'];
        }

        // Safety backup of wp-config.php, but with the authentication keys and salts REDACTED.
        // These secrets must never be written to a second file on disk. Rollback below uses the
        // in-memory original, not this backup, so redacting here is safe.
        $backup_content = $original_content;
        foreach (self::KEYS as $key) {
            $pattern = '/(define\s*\(\s*[\'"]' . preg_quote($key, '/') . '[\'"]\s*,\s*[\'"]).*?([\'"]\s*\)\s*;)/';
            $backup_content = preg_replace($pattern, '$1[REDACTED BY SILENT THREADS - original key not stored]$2', $backup_content, 1);
        }
        $backup_path = self::backup_dir() . '/wp-config-' . gmdate('Y-m-d-His') . '-' . wp_generate_password(8, false) . '.php';
        $to_store = class_exists('WPMM_Backup') ? WPMM_Backup::HALT_COMPILER_HEADER . $backup_content : $backup_content;
        if (WPMM_FS::write($backup_path, $to_store) === false) {
            return ['success' => false, 'error' => 'Could not create a safety backup of wp-config.php before making changes - aborting without modifying anything.'];
        }

        $new_content = $original_content;
        $replaced_count = 0;
        foreach (self::KEYS as $key) {
            $new_value = self::generate_key_value();

$pattern = '/define\s*\(\s*[\'"]' . preg_quote($key, '/') . '[\'"]\s*,\s*[\'"].*?[\'"]\s*\)\s*;/';
            $replacement = "define( '{$key}', '{$new_value}' );";
            $count_this_key = 0;
            $new_content = preg_replace($pattern, $replacement, $new_content, 1, $count_this_key);
            $replaced_count += $count_this_key;
        }

        if ($replaced_count < count(self::KEYS)) {

return ['success' => false, 'error' => "Only {$replaced_count} of " . count(self::KEYS) . " key definitions could be found and safely replaced - wp-config.php was NOT modified, to avoid leaving it in a partially-rotated state. This can happen if the file has been heavily customized. No changes were made."];
        }

        if (WPMM_FS::write($config_path, $new_content) === false) {
            return ['success' => false, 'error' => 'Failed to write the updated wp-config.php. No changes were made to the live file (the backup at ' . basename($backup_path) . ' can be safely ignored).'];
        }

if (!self::validate_php_syntax($config_path)) {
            WPMM_FS::write($config_path, $original_content);
            return ['success' => false, 'error' => 'The updated wp-config.php failed a syntax check after being written - it has been automatically restored to its original, working state. No keys were changed.'];
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('secret_keys_rotated', 'site', 'All 8 WordPress authentication salts (AUTH_KEY, SECURE_AUTH_KEY, LOGGED_IN_KEY, NONCE_KEY + their _SALT counterparts) were rotated - every existing login session across the site has been invalidated.');
        }
        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', 'WordPress authentication keys were rotated - every active login session on this site has been invalidated. Anyone currently logged in (including legitimate users) will need to log in again.', 'high');
        }

        return ['success' => true, 'message' => 'All 8 authentication keys were rotated. Every existing session has been invalidated - you will need to log in again.'];
    }

protected static function validate_php_syntax($path) {
        if (function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', ini_get('disable_functions'))), true)) {
            $escaped = escapeshellarg($path);
            $output = @shell_exec("php -l {$escaped} 2>&1");
            if ($output !== null) {
                return strpos($output, 'No syntax errors detected') !== false;
            }
        }

        $content = WPMM_FS::read($path);
        if ($content === false || strpos(ltrim($content), '<?php') !== 0) return false;
        foreach (self::KEYS as $key) {
            if (!preg_match('/define\s*\(\s*[\'"]' . preg_quote($key, '/') . '[\'"]\s*,\s*[\'"][^\'"]*[\'"]\s*\)\s*;/', $content)) {
                return false;
            }
        }
        return true;
    }

    public static function get_last_rotation_time() {
        $dir = self::backup_dir();
        $files = glob($dir . '/wp-config-*.php.bak');
        if (empty($files)) return null;
        rsort($files);
        $latest = basename($files[0]);
        if (preg_match('/wp-config-(\d{4}-\d{2}-\d{2}-\d{6})\.php\.bak/', $latest, $m)) {
            $timestamp = DateTime::createFromFormat('Y-m-d-His', $m[1], new DateTimeZone('UTC'));
            return $timestamp ? $timestamp->format('Y-m-d H:i:s') : null;
        }
        return null;
    }

    public static function handle_rotate() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_rotate_secret_keys');

        $result = self::rotate_keys();

        if ($result['success']) {

wp_logout();
            wp_safe_redirect(wp_login_url() . '?wpmm_keys_rotated=1');
        } else {
            wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=login-security&rotation_error=' . urlencode($result['error'])));
        }
        exit;
    }
}
