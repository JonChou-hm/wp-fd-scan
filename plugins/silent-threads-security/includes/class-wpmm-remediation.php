<?php
if (!defined('ABSPATH')) exit;

class WPMM_Remediation {

    const TABLE = 'wpmm_quarantine';

    public static function init() {
        add_action('admin_post_wpmm_quarantine_file', [__CLASS__, 'handle_quarantine']);
        add_action('admin_post_wpmm_delete_no_backup', [__CLASS__, 'handle_delete_no_backup']);
        add_action('admin_post_wpmm_restore_file', [__CLASS__, 'handle_restore']);
        add_action('admin_post_wpmm_erase_backup', [__CLASS__, 'handle_erase_backup']);
        add_action('admin_post_wpmm_repair_snippet', [__CLASS__, 'handle_repair_snippet']);
        add_action('admin_post_wpmm_bulk_delete_all', [__CLASS__, 'handle_bulk_delete_all']);
        add_action('admin_post_wpmm_bulk_repair_all', [__CLASS__, 'handle_bulk_repair_all']);
    }

public static function bulk_quarantine_all() {
        if (class_exists('WPMM_Backup')) {
            WPMM_Backup::create_pre_cleanup_snapshot('Delete All Deletable Files');
        }

        $findings = WPMM_Scanner::get_findings('new');
        $done = 0;
        $skipped = 0;
        $seen_paths = [];

        foreach ($findings as $f) {
            if (class_exists('WPMM_Signature_Feed') && WPMM_Signature_Feed::is_review_finding($f['reason'] ?? '')) { $skipped++; continue; }
            $path = $f['file_path'];
            if (isset($seen_paths[$path])) continue;
            $seen_paths[$path] = true;

            $result = self::quarantine_file($path);
            if ($result['ok']) {
                $done++;
            } else {
                $skipped++;
            }
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

public static function bulk_repair_all() {
        if (class_exists('WPMM_Backup')) {
            WPMM_Backup::create_pre_cleanup_snapshot('Repair All Repairable Files');
        }

        $findings = WPMM_Scanner::get_findings('new');
        $done = 0;
        $skipped = 0;

        foreach ($findings as $f) {
            if (empty($f['matched_text'])) {
                $skipped++;
                continue;
            }
            $result = self::repair_snippet($f['file_path'], $f['matched_text']);
            if ($result['ok']) {
                $done++;
            } else {
                $skipped++;
            }
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    public static function handle_bulk_delete_all() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_bulk_delete_all');

        $result = self::bulk_quarantine_all();
        $redirect_base = !empty($_POST['redirect_base']) ? esc_url_raw(wp_unslash($_POST['redirect_base'])) : admin_url('admin.php?page=wpmm-findings');
        wp_safe_redirect(add_query_arg(['bulk_deleted' => $result['done'], 'bulk_skipped' => $result['skipped']], $redirect_base));
        exit;
    }

    public static function handle_bulk_repair_all() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_bulk_repair_all');

        $result = self::bulk_repair_all();
        $redirect_base = !empty($_POST['redirect_base']) ? esc_url_raw(wp_unslash($_POST['redirect_base'])) : admin_url('admin.php?page=wpmm-findings');
        wp_safe_redirect(add_query_arg(['bulk_repaired' => $result['done'], 'bulk_skipped' => $result['skipped']], $redirect_base));
        exit;
    }

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = $wpdb->prefix . self::TABLE;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            original_path TEXT NOT NULL,
            backup_filename VARCHAR(255) NOT NULL,
            file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            sha256 VARCHAR(64) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'quarantined',
            quarantined_at DATETIME NOT NULL,
            restored_at DATETIME NULL,
            PRIMARY KEY (id)
        ) $charset_collate;";

        dbDelta($sql);
    }

    public static function quarantine_dir() {
        $dir = WP_CONTENT_DIR . '/wpmm-quarantine';
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);

WPMM_FS::write($dir . '/.htaccess', "Order deny,allow\nDeny from all\n"); // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- writes a deny-all guard file into this plugin's own data folder under wp-content (not the plugin folder); the folder location is kept so existing data stays reachable.
            WPMM_FS::write($dir . '/index.php', "<?php // Silence is golden.\n"); // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- writes a deny-all guard file into this plugin's own data folder under wp-content (not the plugin folder); the folder location is kept so existing data stays reachable.
        }
        return $dir;
    }

    protected static function is_protected_path($relative_path) {
        $relative_path = ltrim($relative_path, '/\\');
        return (
            stripos($relative_path, 'wp-admin' . DIRECTORY_SEPARATOR) === 0 ||
            stripos($relative_path, 'wp-includes' . DIRECTORY_SEPARATOR) === 0 ||
            stripos($relative_path, 'wp-admin/') === 0 ||
            stripos($relative_path, 'wp-includes/') === 0 ||
            strtolower(basename($relative_path)) === 'wp-config.php'
        );
    }

public static function quarantine_file($relative_path) {
        if (self::is_protected_path($relative_path)) {
            return ['ok' => false, 'error' => 'Core WordPress files and wp-config.php are protected and cannot be quarantined automatically. Use "Check Core Integrity" instead.'];
        }

        $full_path = ABSPATH . ltrim($relative_path, '/\\');
        $real_abspath = realpath(ABSPATH);
        $real_target = realpath($full_path);

if ($real_target === false || strpos($real_target, $real_abspath) !== 0) {
            return ['ok' => false, 'error' => 'Invalid file path.'];
        }

        if (!is_file($real_target)) {
            return ['ok' => false, 'error' => 'File does not exist (it may have already been removed).'];
        }

        $content = WPMM_FS::read($real_target);
        if ($content === false) {
            return ['ok' => false, 'error' => 'Could not read the file.'];
        }

        global $wpdb;
        $backup_filename = 'q_' . time() . '_' . wp_generate_password(8, false) . '.bak';
        $backup_path = self::quarantine_dir() . '/' . $backup_filename;

        $to_store = class_exists('WPMM_Backup') ? WPMM_Backup::HALT_COMPILER_HEADER . $content : $content;
        if (WPMM_FS::write($backup_path, $to_store) === false) {
            return ['ok' => false, 'error' => 'Could not write the backup copy - aborting for safety.'];
        }

        $wpdb->insert($wpdb->prefix . self::TABLE, [
            'original_path'   => $relative_path,
            'backup_filename' => $backup_filename,
            'file_size'       => strlen($content),
            'sha256'          => hash('sha256', $content),
            'status'          => 'quarantined',
            'quarantined_at'  => current_time('mysql', true),
        ]);
        $quarantine_id = $wpdb->insert_id;

wp_delete_file($real_target);

        WPMM_Activity_Log::log('file_quarantined', $relative_path, "Backed up as $backup_filename and removed from the live site");

        return ['ok' => true, 'quarantine_id' => $quarantine_id];
    }

    public static function restore_file($quarantine_id) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $quarantine_id));

        if (!$row) return ['ok' => false, 'error' => 'Backup record not found.'];
        if ($row->status !== 'quarantined') return ['ok' => false, 'error' => 'This backup is not currently quarantined (it may have already been restored or erased).'];

        $backup_path = self::quarantine_dir() . '/' . $row->backup_filename;
        if (!is_file($backup_path)) return ['ok' => false, 'error' => 'Backup file is missing on disk.'];

        $rel = ltrim($row->original_path, '/\\');
        $target_path = ABSPATH . $rel;

        // Never restore into WordPress core directories; that is a core reinstall job.
        if (preg_match('#^(wp-admin|wp-includes)/#', $rel)) {
            return ['ok' => false, 'error' => 'This file belongs to WordPress core. Restore it by reinstalling WordPress from Dashboard > Updates, or with the Pro add-on - not from here.'];
        }
        if (file_exists($target_path)) {
            return ['ok' => false, 'error' => 'A file already exists at the original location - remove or rename it first, then restore.'];
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        if (!function_exists('WP_Filesystem') || !WP_Filesystem()) {
            return ['ok' => false, 'error' => 'Could not initialize the WordPress filesystem.'];
        }
        global $wp_filesystem;
        wp_mkdir_p(dirname($target_path));
        $backup_content = $wp_filesystem->get_contents($backup_path);
        if ($backup_content === false) {
            return ['ok' => false, 'error' => 'Could not read the backup file.'];
        }
        $original_content = class_exists('WPMM_Backup') ? WPMM_Backup::strip_halt_compiler_header($backup_content) : $backup_content;
        if (!$wpdb || !$wp_filesystem->put_contents($target_path, $original_content, FS_CHMOD_FILE)) {
            return ['ok' => false, 'error' => 'Could not write the file back to its original location.'];
        }

        $wpdb->update($table, [
            'status'      => 'restored',
            'restored_at' => current_time('mysql', true),
        ], ['id' => $quarantine_id]);

        WPMM_Activity_Log::log('file_restored', $row->original_path, 'Restored from quarantine backup');

        return ['ok' => true];
    }

public static function delete_file_no_backup($relative_path) {
        if (self::is_protected_path($relative_path)) {
            return ['ok' => false, 'error' => 'Core WordPress files and wp-config.php are protected and cannot be deleted through this feature.'];
        }

        $full_path = ABSPATH . ltrim($relative_path, '/\\');
        $real_abspath = realpath(ABSPATH);
        $real_target = realpath($full_path);

        if ($real_target === false || strpos($real_target, $real_abspath) !== 0) {
            return ['ok' => false, 'error' => 'Invalid file path.'];
        }

        if (!is_file($real_target)) {
            return ['ok' => false, 'error' => 'File does not exist (it may have already been removed).'];
        }

        wp_delete_file($real_target);
        if (file_exists($real_target)) {
            return ['ok' => false, 'error' => 'Could not delete the file (check file permissions).'];
        }

        WPMM_Activity_Log::log('file_deleted_no_backup', $relative_path, 'Permanently deleted with no backup, at the user\'s request');

        return ['ok' => true];
    }

    public static function erase_backup($quarantine_id) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $quarantine_id));
        if (!$row) return ['ok' => false, 'error' => 'Backup record not found.'];

        $backup_path = self::quarantine_dir() . '/' . $row->backup_filename;
        wp_delete_file($backup_path);

        $wpdb->update($table, ['status' => 'erased'], ['id' => $quarantine_id]);
        WPMM_Activity_Log::log('backup_erased', $row->original_path, 'Backup copy permanently erased - this file can no longer be restored through this plugin');

        return ['ok' => true];
    }

    public static function get_quarantine_list() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        return $wpdb->get_results("SELECT * FROM $table ORDER BY id DESC", ARRAY_A);
    }

public static function repair_snippet($relative_path, $snippet) {
        if (self::is_protected_path($relative_path)) {
            return ['ok' => false, 'error' => 'Core WordPress files and wp-config.php are protected. Use "Check Core Integrity" instead.'];
        }

        if (trim($snippet) === '') {
            return ['ok' => false, 'error' => 'No snippet text was recorded for this finding, so an automatic repair is not possible - please review the file manually.'];
        }

        $full_path = ABSPATH . ltrim($relative_path, '/\\');
        $real_abspath = realpath(ABSPATH);
        $real_target = realpath($full_path);

        if ($real_target === false || strpos($real_target, $real_abspath) !== 0 || !is_file($real_target)) {
            return ['ok' => false, 'error' => 'File not found.'];
        }

        $content = WPMM_FS::read($real_target);
        if ($content === false) {
            return ['ok' => false, 'error' => 'Could not read the file.'];
        }

        $count = substr_count($content, $snippet);
        if ($count !== 1) {
            return ['ok' => false, 'error' => "The recorded snippet was found $count time(s) in this file - automatic repair only proceeds when it matches exactly once, to avoid corrupting the file. Please review and edit it manually."];
        }

        $new_content = str_replace($snippet, '', $content);

$balance_before = [substr_count($content, '('), substr_count($content, ')'), substr_count($content, '{'), substr_count($content, '}')];
        $balance_after = [substr_count($new_content, '('), substr_count($new_content, ')'), substr_count($new_content, '{'), substr_count($new_content, '}')];
        $delta_before = $balance_before[0] - $balance_before[1];
        $delta_after = $balance_after[0] - $balance_after[1];
        if ($delta_before !== $delta_after) {
            return ['ok' => false, 'error' => 'Automatic repair was aborted for safety: removing this text would change the balance of parentheses in the file, which likely means it would leave broken code behind. Please review and edit this file manually instead.'];
        }

global $wpdb;
        $backup_filename = 'r_' . time() . '_' . wp_generate_password(8, false) . '.bak';
        $backup_path = self::quarantine_dir() . '/' . $backup_filename;
        if (WPMM_FS::write($backup_path, class_exists('WPMM_Backup') ? WPMM_Backup::HALT_COMPILER_HEADER . $content : $content) === false) {
            return ['ok' => false, 'error' => 'Could not write a safety backup - aborting before making any change.'];
        }
        $wpdb->insert($wpdb->prefix . self::TABLE, [
            'original_path'   => $relative_path,
            'backup_filename' => $backup_filename,
            'file_size'       => strlen($content),
            'sha256'          => hash('sha256', $content),
            'status'          => 'quarantined', 
            'quarantined_at'  => current_time('mysql', true),
        ]);

        if (WPMM_FS::write($real_target, $new_content) === false) {
            return ['ok' => false, 'error' => 'Could not write the repaired file (a backup of the original was still saved).'];
        }

        WPMM_Activity_Log::log('file_repaired', $relative_path, "Removed the detected malicious snippet; original backed up as $backup_filename");

        return ['ok' => true];
    }

public static function handle_quarantine() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_quarantine_file');

        $path = isset($_POST['file_path']) ? sanitize_text_field(wp_unslash($_POST['file_path'])) : '';
        $result = self::quarantine_file($path);

        $redirect = isset($_POST['redirect']) ? esc_url_raw(wp_unslash($_POST['redirect'])) : admin_url('admin.php?page=wpmm-findings');
        wp_safe_redirect(add_query_arg($result['ok'] ? 'quarantined' : 'wpmm_error', $result['ok'] ? '1' : rawurlencode($result['error']), $redirect));
        exit;
    }

    public static function handle_restore() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_restore_file');

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        self::restore_file($id);

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=backups'));
        exit;
    }

    public static function handle_delete_no_backup() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_delete_no_backup');

        $path = isset($_POST['file_path']) ? sanitize_text_field(wp_unslash($_POST['file_path'])) : '';
        $result = self::delete_file_no_backup($path);

        $redirect = isset($_POST['redirect']) ? esc_url_raw(wp_unslash($_POST['redirect'])) : admin_url('admin.php?page=wpmm-findings');
        wp_safe_redirect(add_query_arg($result['ok'] ? 'deleted' : 'wpmm_error', $result['ok'] ? '1' : rawurlencode($result['error']), $redirect));
        exit;
    }

    public static function handle_erase_backup() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_erase_backup');

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        self::erase_backup($id);

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=backups'));
        exit;
    }

    public static function handle_repair_snippet() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_repair_snippet');

        $path = isset($_POST['file_path']) ? sanitize_text_field(wp_unslash($_POST['file_path'])) : '';
        $snippet = isset($_POST['snippet']) ? sanitize_textarea_field(wp_unslash($_POST['snippet'])) : '';
        self::repair_snippet($path, $snippet);

        $redirect = isset($_POST['redirect']) ? esc_url_raw(wp_unslash($_POST['redirect'])) : admin_url('admin.php?page=wpmm-findings');
        wp_safe_redirect($redirect);
        exit;
    }
}
