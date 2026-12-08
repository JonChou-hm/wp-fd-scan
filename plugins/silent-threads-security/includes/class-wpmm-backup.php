<?php
if (!defined('ABSPATH')) exit;

class WPMM_Backup {

    const TABLE = 'wpmm_backups';

const HALT_COMPILER_HEADER = "<?php exit('Access denied'); __halt_compiler(); ?>\n";

    public static function strip_halt_compiler_header($raw) {
        if (strpos($raw, self::HALT_COMPILER_HEADER) === 0) {
            return substr($raw, strlen(self::HALT_COMPILER_HEADER));
        }
        return $raw;
    }

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . self::TABLE;

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            type VARCHAR(20) NOT NULL,
            label VARCHAR(255) NOT NULL,
            filename VARCHAR(255) NOT NULL,
            file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            file_hash VARCHAR(64) NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id)
        ) $charset_collate;";

        dbDelta($sql);
    }

    public static function init() {
        add_action('admin_post_wpmm_create_backup', [__CLASS__, 'handle_create_backup']);
        add_action('admin_post_wpmm_download_backup', [__CLASS__, 'handle_download_backup']);
        add_action('admin_post_wpmm_delete_backup', [__CLASS__, 'handle_delete_backup']);
        add_action('admin_post_wpmm_restore_db_backup', [__CLASS__, 'handle_restore_db_backup']);

        add_action('wpmm_backup_retention_event', [__CLASS__, 'apply_retention_policy']);
        if (!wp_next_scheduled('wpmm_backup_retention_event')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'wpmm_backup_retention_event');
        }
    }

    public static function backup_dir() {
        $dir = WP_CONTENT_DIR . '/wpmm-backups';
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
            WPMM_FS::write($dir . '/.htaccess', "Order deny,allow\nDeny from all\n"); // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- writes a deny-all guard file into this plugin's own data folder under wp-content (not the plugin folder); the folder location is kept so existing data stays reachable.
            WPMM_FS::write($dir . '/index.php', "<?php // Silence is golden.\n"); // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- writes a deny-all guard file into this plugin's own data folder under wp-content (not the plugin folder); the folder location is kept so existing data stays reachable.
        }
        return $dir;
    }

public static function create_database_backup($label = 'Manual database backup') {
        global $wpdb;
        $all_tables = $wpdb->get_col('SHOW TABLES');

$tables = array_filter($all_tables, function ($t) use ($wpdb) {
            return strpos($t, $wpdb->prefix . 'wpmm_') !== 0;
        });

        $sql_dump = "-- Silent Threads Security database backup\n-- Created: " . current_time('mysql', true) . " UTC\n";
        $sql_dump .= "-- Note: this plugin's own tables (scan history, firewall logs, etc.) are intentionally excluded.\n\n";
        $sql_dump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $table) {
            $create = $wpdb->get_row("SHOW CREATE TABLE `$table`", ARRAY_N);
            if (!$create) continue;
            $sql_dump .= "DROP TABLE IF EXISTS `$table`;\n" . $create[1] . ";\n\n";

            $rows = $wpdb->get_results("SELECT * FROM `$table`", ARRAY_A);
            foreach ($rows as $row) {
                $values = array_map(function ($v) use ($wpdb) {
                    if ($v === null) return 'NULL';
                    return "'" . $wpdb->_escape($v) . "'";
                }, array_values($row));
                $sql_dump .= "INSERT INTO `$table` (`" . implode('`,`', array_keys($row)) . "`) VALUES (" . implode(',', $values) . ");\n";
            }
            $sql_dump .= "\n";
        }
        $sql_dump .= "SET FOREIGN_KEY_CHECKS=1;\n";

$filename = 'db-backup-' . gmdate('Y-m-d-His') . '-' . wp_generate_password(12, false, false) . '.php';
        $path = self::backup_dir() . '/' . $filename;

        $compressed = gzencode($sql_dump, 6);
        $to_store = class_exists('WPMM_Backup_Encryption') ? WPMM_Backup_Encryption::encrypt($compressed) : $compressed;
        if (WPMM_FS::write($path, self::HALT_COMPILER_HEADER . $to_store) === false) {
            return ['ok' => false, 'error' => 'Could not write backup file to disk.'];
        }

$hash = hash('sha256', $to_store);

        $saved = self::record_backup('database', $label, $filename, strlen($compressed), $hash);
        if (!$saved) {
            return ['ok' => false, 'error' => 'The backup file was created, but could not be saved to the database record (the plugin\'s tables may need to be re-created - try deactivating and reactivating the plugin).'];
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('backup_created', 'database', $label);
        }

        return ['ok' => true, 'filename' => $filename];
    }

    public static function restore_database_backup($backup_id) {
        global $wpdb;
        $row = self::get_backup($backup_id);
        if (!$row || $row['type'] !== 'database') {
            return ['ok' => false, 'error' => 'Backup not found.'];
        }

        $path = self::backup_dir() . '/' . $row['filename'];
        if (!is_file($path)) {
            return ['ok' => false, 'error' => 'Backup file is missing on disk.'];
        }

        $compressed = self::strip_halt_compiler_header(WPMM_FS::read($path));

if (!empty($row['file_hash'])) {
            $actual_hash = hash('sha256', $compressed);
            if (!hash_equals($row['file_hash'], $actual_hash)) {
                return ['ok' => false, 'error' => 'This backup file does not match its recorded checksum - it may have been altered or corrupted since it was created. Restore has been blocked for safety.'];
            }
        }

        if (class_exists('WPMM_Backup_Encryption') && WPMM_Backup_Encryption::is_encrypted($compressed)) {
            $compressed = WPMM_Backup_Encryption::decrypt($compressed);
            if ($compressed === false) {
                return ['ok' => false, 'error' => 'This backup could not be decrypted - it may have been created on a different site, or this site\'s secret keys have changed since it was made.'];
            }
        }

        $sql = gzdecode($compressed);
        if ($sql === false) {
            return ['ok' => false, 'error' => 'Could not decompress the backup file.'];
        }

self::create_database_backup('Automatic pre-restore snapshot');

        $statements = array_filter(array_map('trim', explode(";\n", $sql)));
        $errors = 0;
        foreach ($statements as $statement) {
            if ($statement === '' || strpos($statement, '--') === 0) continue;
            $result = $wpdb->query($statement); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- restoring this site's own SQL backup, written by this plugin; statements cannot be parameterised.
            if ($result === false) $errors++;
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('backup_restored', 'database', "Restored from {$row['filename']} ($errors statement errors)");
        }

        return ['ok' => true, 'errors' => $errors];
    }

public static function create_file_backup($label = 'Manual file backup', $incremental = false) {
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'error' => 'The PHP ZipArchive extension is not available on this server, so file backups cannot be created.'];
        }

$filename = ($incremental ? 'files-incremental-' : 'files-full-') . gmdate('Y-m-d-His') . '-' . wp_generate_password(12, false, false) . '.zip';
        $path = self::backup_dir() . '/' . $filename;

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE) !== true) {
            return ['ok' => false, 'error' => 'Could not create the zip archive.'];
        }

        $skip_dirs = ['node_modules', '.git', 'cache', basename(WPMM_PLUGIN_DIR), 'wpmm-backups', 'wpmm-quarantine'];
        $since = null;

        if ($incremental) {
            $last = get_option('wpmm_last_file_backup_time', null);
            $since = $last ? strtotime($last) : (time() - 7 * DAY_IN_SECONDS);
        }

        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(WP_CONTENT_DIR, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) continue;
            $pathname = $file->getPathname();

            $skip = false;
            foreach ($skip_dirs as $skipDir) {
                if (strpos($pathname, DIRECTORY_SEPARATOR . $skipDir . DIRECTORY_SEPARATOR) !== false) { $skip = true; break; }
            }
            if ($skip) continue;

            if ($incremental && $file->getMTime() < $since) continue;

            $relative = 'wp-content/' . str_replace(WP_CONTENT_DIR . '/', '', $pathname);
            $zip->addFile($pathname, $relative);
            $count++;
        }

        $zip->close();
        update_option('wpmm_last_file_backup_time', current_time('mysql', true));

        if ($count === 0) {
            wp_delete_file($path);
            return ['ok' => false, 'error' => 'No files matched (nothing changed since the last backup, for an incremental backup).'];
        }

        $size = filesize($path);
        $saved = self::record_backup($incremental ? 'files_incremental' : 'files_full', $label, $filename, $size);
        if (!$saved) {
            return ['ok' => false, 'error' => 'The backup file was created, but could not be saved to the database record (the plugin\'s tables may need to be re-created - try deactivating and reactivating the plugin).'];
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('backup_created', $incremental ? 'files_incremental' : 'files_full', "$label ($count files)");
        }

        return ['ok' => true, 'filename' => $filename, 'file_count' => $count];
    }

public static function create_pre_cleanup_snapshot($context) {
        self::create_database_backup("Automatic pre-cleanup snapshot ($context)");
    }

protected static function record_backup($type, $label, $filename, $size, $hash = null) {
        global $wpdb;
        $result = $wpdb->insert($wpdb->prefix . self::TABLE, [
            'type'       => $type,
            'label'      => $label,
            'filename'   => $filename,
            'file_size'  => $size,
            'file_hash'  => $hash,
            'created_at' => current_time('mysql', true),
        ]);

return $result !== false;
    }

    public static function get_backups() {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY id DESC", $wpdb->prefix . self::TABLE), ARRAY_A);
    }

    public static function get_backup($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $wpdb->prefix . self::TABLE, $id), ARRAY_A);
    }

public static function apply_retention_policy($keep = 10) {
        global $wpdb;
        $types = ['database', 'files_full', 'files_incremental'];
        foreach ($types as $type) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM %i WHERE type = %s ORDER BY id DESC", $wpdb->prefix . self::TABLE, $type
            ));
            $to_delete = array_slice($ids, $keep);
            foreach ($to_delete as $id) {
                self::delete_backup($id);
            }
        }
    }

    public static function delete_backup($id) {
        $row = self::get_backup($id);
        if (!$row) return false;
        wp_delete_file(self::backup_dir() . '/' . $row['filename']);
        global $wpdb;
        $wpdb->delete($wpdb->prefix . self::TABLE, ['id' => $id]);
        return true;
    }

public static function handle_create_backup() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_create_backup');

        $type = isset($_POST['backup_type']) ? sanitize_key($_POST['backup_type']) : 'database';

        if ($type === 'database') {
            $result = self::create_database_backup('Manual database backup');
        } elseif ($type === 'files_full') {
            $result = self::create_file_backup('Manual full file backup', false);
        } else {
            $result = self::create_file_backup('Manual incremental file backup', true);
        }

        $redirect = admin_url('admin.php?page=wpmm-settings-hub&tab=backups');
        $redirect = $result['ok'] ? add_query_arg('created', '1', $redirect) : add_query_arg('wpmm_error', rawurlencode($result['error']), $redirect);
        wp_safe_redirect($redirect);
        exit;
    }

    public static function handle_download_backup() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_download_backup');

        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $row = self::get_backup($id);
        if (!$row) wp_die('Backup not found.');

        $path = self::backup_dir() . '/' . $row['filename'];
        if (!is_file($path)) wp_die('Backup file is missing on disk.');

        $content = self::strip_halt_compiler_header(WPMM_FS::read($path));
        $download_name = preg_replace('/\.php$/', '', $row['filename']);
        if ($row['type'] === 'database' && substr($download_name, -7) !== '.sql.gz') $download_name .= '.sql.gz';

        nocache_headers();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $download_name . '"');
        header('Content-Length: ' . strlen($content));
        echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw backup file streamed as a download, not HTML.
        exit;
    }

    public static function handle_delete_backup() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_delete_backup');

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        self::delete_backup($id);

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=backups'));
        exit;
    }

    public static function handle_restore_db_backup() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_restore_db_backup');

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $result = self::restore_database_backup($id);

        $redirect = admin_url('admin.php?page=wpmm-settings-hub&tab=backups');
        $redirect = $result['ok'] ? add_query_arg('restored', '1', $redirect) : add_query_arg('wpmm_error', rawurlencode($result['error']), $redirect);
        wp_safe_redirect($redirect);
        exit;
    }
}
