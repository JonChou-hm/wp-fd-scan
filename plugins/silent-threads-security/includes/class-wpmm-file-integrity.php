<?php
if (!defined('ABSPATH')) exit;

class WPMM_File_Integrity {

    const TABLE_BASELINE = 'wpmm_fim_baseline';
    const TABLE_EVENTS = 'wpmm_fim_events';
    const TABLE_EXPECTED = 'wpmm_fim_expected';

    const CONTENT_MAX_SIZE = 300000; 
    const CODE_EXTENSIONS = ['php', 'phtml', 'js', 'json', 'htaccess', 'ini', 'css', 'txt'];

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();

        $baseline = $wpdb->prefix . self::TABLE_BASELINE;
        $sql1 = "CREATE TABLE $baseline (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            file_path TEXT NOT NULL,
            file_path_hash CHAR(40) NOT NULL,
            file_hash CHAR(64) NOT NULL,
            file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            file_perms VARCHAR(10) NOT NULL DEFAULT '',
            content LONGTEXT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY path_hash_idx (file_path_hash)
        ) $charset_collate;";

        $events = $wpdb->prefix . self::TABLE_EVENTS;
        $sql2 = "CREATE TABLE $events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            file_path TEXT NOT NULL,
            event_type VARCHAR(20) NOT NULL,
            old_hash CHAR(64) NULL,
            new_hash CHAR(64) NULL,
            old_perms VARCHAR(10) NULL,
            new_perms VARCHAR(10) NULL,
            file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            old_content LONGTEXT NULL,
            new_content LONGTEXT NULL,
            diff_summary LONGTEXT NULL,
            attribution VARCHAR(255) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'unattributed',
            detected_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY event_type_idx (event_type),
            KEY status_idx (status)
        ) $charset_collate;";

        $expected = $wpdb->prefix . self::TABLE_EXPECTED;
        $sql3 = "CREATE TABLE $expected (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            action VARCHAR(100) NOT NULL,
            performed_by VARCHAR(100) NOT NULL,
            started_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY expires_idx (expires_at)
        ) $charset_collate;";

        dbDelta($sql1);
        dbDelta($sql2);
        dbDelta($sql3);
    }

    public static function init() {
        add_action('wpmm_fim_check_event', [__CLASS__, 'run_scheduled_check']);
        add_action('admin_post_wpmm_create_baseline', [__CLASS__, 'handle_create_baseline']);
        add_action('admin_post_wpmm_fim_mark_reviewed', [__CLASS__, 'handle_mark_reviewed']);

        if (!wp_next_scheduled('wpmm_fim_check_event')) {
            wp_schedule_event(time() + 900, 'wpmm_15min', 'wpmm_fim_check_event');
        }

add_action('upgrader_process_complete', function () {
            self::mark_expected_window('Plugin/theme/core update');
        });
        add_action('activated_plugin', function ($plugin) {
            self::mark_expected_window('Plugin activated: ' . $plugin);
        });
        add_action('switch_theme', function ($name) {
            self::mark_expected_window('Theme switched to: ' . $name);
        });
    }

    protected static function mark_expected_window($action, $minutes = 3) {
        global $wpdb;
        $user = wp_get_current_user();
        $wpdb->insert($wpdb->prefix . self::TABLE_EXPECTED, [
            'action'       => $action,
            'performed_by' => ($user && $user->exists()) ? $user->user_login : 'system',
            'started_at'   => current_time('mysql', true),
            'expires_at'   => gmdate('Y-m-d H:i:s', time() + ($minutes * 60)),
        ]);
    }

    protected static function is_within_expected_window() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EXPECTED;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT action, performed_by FROM $table WHERE expires_at >= %s ORDER BY id DESC LIMIT 1",
            current_time('mysql', true)
        ), ARRAY_A);
        return $row ?: null;
    }

protected static function priority_dirs() {
        $dirs = [];
        $uploads = wp_upload_dir();
        if (is_array($uploads) && !empty($uploads['basedir'])) $dirs[] = $uploads['basedir'];
        $dirs[] = get_theme_root();
        if (defined('WP_PLUGIN_DIR')) $dirs[] = WP_PLUGIN_DIR;
        return array_values(array_unique(array_filter($dirs, 'is_dir')));
    }

    protected static function should_track_file($pathname) {
        $ext = strtolower(pathinfo($pathname, PATHINFO_EXTENSION));
        $basename = basename($pathname);
        
        if ($basename === '.htaccess') return true;
        return in_array($ext, self::CODE_EXTENSIONS, true);
    }

    protected static function iterate_files($base_dirs) {
        $skip_dirs = ['node_modules', '.git', 'cache', basename(WPMM_PLUGIN_DIR)];
        foreach ($base_dirs as $dir) {
            if (!is_dir($dir)) continue;
            try {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
                );
            } catch (Exception $e) {
                continue;
            }
            foreach ($iterator as $file) {
                if (!$file->isFile()) continue;
                $pathname = $file->getPathname();
                $skip = false;
                foreach ($skip_dirs as $skipDir) {
                    if (strpos($pathname, DIRECTORY_SEPARATOR . $skipDir . DIRECTORY_SEPARATOR) !== false) {
                        $skip = true;
                        break;
                    }
                }
                if ($skip) continue;
                if (!self::should_track_file($pathname)) continue;
                yield $pathname;
            }
        }
    }

public static function create_baseline($scope = 'priority') {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_BASELINE;

        $dirs = ($scope === 'full') ? [ABSPATH] : self::priority_dirs();
        $count = 0;
        $now = current_time('mysql', true);

        foreach (self::iterate_files($dirs) as $pathname) {
            $relative = str_replace(ABSPATH, '', $pathname);
            $content = WPMM_FS::read($pathname);
            if ($content === false) continue;

            $hash = hash('sha256', $content);
            $size = strlen($content);
            $perms = substr(sprintf('%o', @fileperms($pathname)), -4);
            $store_content = ($size <= self::CONTENT_MAX_SIZE) ? $content : null;
            $path_hash = sha1($relative);

            $wpdb->query($wpdb->prepare(
                "INSERT INTO $table (file_path, file_path_hash, file_hash, file_size, file_perms, content, updated_at)
                 VALUES (%s, %s, %s, %d, %s, %s, %s)
                 ON DUPLICATE KEY UPDATE file_hash = VALUES(file_hash), file_size = VALUES(file_size),
                    file_perms = VALUES(file_perms), content = VALUES(content), updated_at = VALUES(updated_at)",
                $relative, $path_hash, $hash, $size, $perms, $store_content, $now
            ));
            $count++;
        }

        update_option('wpmm_fim_baseline_created_at', $now);
        update_option('wpmm_fim_baseline_scope', $scope);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('fim_baseline_created', $scope, "Baseline created/updated for $count files");
        }

        return $count;
    }

    public static function has_baseline() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_BASELINE;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM $table") > 0;
    }

const SCHED_BATCH = 400; // files per 15-min cron run, so a large site is never scanned all at once.

    // Cron entry point: scan only a slice each run so the scheduled check never blocks a page load.
    public static function run_scheduled_check() {
        if (!self::has_baseline()) return;
        if (get_transient('wpmm_fim_running')) return;
        set_transient('wpmm_fim_running', 1, 10 * MINUTE_IN_SECONDS);
        $offset = (int) get_option('wpmm_fim_sched_offset', 0);
        $processed = self::run_check('priority', $offset, self::SCHED_BATCH);
        if (!is_int($processed) || $processed < self::SCHED_BATCH) {
            update_option('wpmm_fim_sched_offset', 0, false);   // reached the end; restart next cycle
        } else {
            update_option('wpmm_fim_sched_offset', $offset + $processed, false);
        }
        delete_transient('wpmm_fim_running');
    }

    public static function run_check($scope = 'priority', $offset = 0, $limit = 0) {
        global $wpdb;
        $baseline_table = $wpdb->prefix . self::TABLE_BASELINE;

        if (!self::has_baseline()) {
            return ['ok' => false, 'error' => 'No baseline exists yet. Create one first from the File Integrity page.'];
        }

        $dirs = ($scope === 'full') ? [ABSPATH] : self::priority_dirs();
        $seen_paths = [];
        $new_count = 0;
        $modified_count = 0;
        $perm_count = 0;

        $i = -1; $processed = 0;
        foreach (self::iterate_files($dirs) as $pathname) {
            $i++;
            if ($limit > 0) { if ($i < $offset) continue; if ($processed >= $limit) break; }
            $processed++;
            $relative = str_replace(ABSPATH, '', $pathname);
            $path_hash = sha1($relative);
            $seen_paths[$path_hash] = true;

            $content = WPMM_FS::read($pathname);
            if ($content === false) continue;

            $hash = hash('sha256', $content);
            $perms = substr(sprintf('%o', @fileperms($pathname)), -4);

            $baseline_row = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $baseline_table WHERE file_path_hash = %s", $path_hash
            ), ARRAY_A);

            if (!$baseline_row) {
                self::record_event($relative, 'new', null, $hash, null, $perms, null, null, $content, strlen($content));
                $new_count++;
                continue;
            }

            if ($baseline_row['file_hash'] !== $hash) {
                $diff = self::build_diff($baseline_row['content'], $content);
                self::record_event($relative, 'modified', $baseline_row['file_hash'], $hash, $baseline_row['file_perms'], $perms, $diff, $baseline_row['content'], $content, strlen($content));
                $modified_count++;
            } elseif ($baseline_row['file_perms'] !== $perms) {
                self::record_event($relative, 'permission_changed', $hash, $hash, $baseline_row['file_perms'], $perms, null);
                $perm_count++;
            }
        }

$all_baseline = ($limit > 0) ? [] : $wpdb->get_results("SELECT file_path, file_path_hash, file_hash FROM $baseline_table", ARRAY_A);
        $deleted_count = 0;
        foreach ($all_baseline as $row) {
            if (isset($seen_paths[$row['file_path_hash']])) continue;
            
            $full_path = ABSPATH . $row['file_path'];
            $in_scope = false;
            foreach ($dirs as $d) {
                if (strpos($full_path, rtrim($d, '/') . '/') === 0) { $in_scope = true; break; }
            }
            if (!$in_scope) continue;

            self::record_event($row['file_path'], 'deleted', $row['file_hash'], null, null, null, null);
            $deleted_count++;
        }

        update_option('wpmm_fim_last_check', current_time('mysql', true));

        if ($limit > 0) { return $processed; }
        return [
            'ok' => true,
            'new' => $new_count,
            'modified' => $modified_count,
            'deleted' => $deleted_count,
            'permission_changed' => $perm_count,
        ];
    }

protected static function build_diff($old_content, $new_content) {
        if ($old_content === null) return null;

        $old_lines = explode("\n", $old_content);
        $new_lines = explode("\n", $new_content);

        $old_set = array_count_values($old_lines);
        $new_set = array_count_values($new_lines);

        $removed = [];
        $added = [];

        foreach ($old_lines as $i => $line) {
            if (!isset($new_set[$line]) || $new_set[$line] === 0) {
                $removed[] = ($i + 1) . ': ' . $line;
            } else {
                $new_set[$line]--;
            }
        }
        foreach ($new_lines as $i => $line) {
            if (!isset($old_set[$line]) || $old_set[$line] === 0) {
                $added[] = ($i + 1) . ': ' . $line;
            } else {
                $old_set[$line]--;
            }
        }

$removed = array_slice($removed, 0, 60);
        $added = array_slice($added, 0, 60);

        return wp_json_encode(['removed' => $removed, 'added' => $added]);
    }

    protected static function record_event($relative_path, $type, $old_hash, $new_hash, $old_perms, $new_perms, $diff, $old_content = null, $new_content = null, $file_size = 0) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;

        $expected = self::is_within_expected_window();
        $status = $expected ? 'expected' : 'unattributed';
        $attribution = $expected ? ($expected['action'] . ' (by ' . $expected['performed_by'] . ')') : null;

        $cap = self::CONTENT_MAX_SIZE;
        $wpdb->insert($table, [
            'file_path'    => $relative_path,
            'event_type'   => $type,
            'old_hash'     => $old_hash,
            'new_hash'     => $new_hash,
            'old_perms'    => $old_perms,
            'new_perms'    => $new_perms,
            'file_size'    => $file_size,
            'old_content'  => ($old_content !== null && strlen($old_content) <= $cap) ? $old_content : null,
            'new_content'  => ($new_content !== null && strlen($new_content) <= $cap) ? $new_content : null,
            'diff_summary' => $diff,
            'attribution'  => $attribution,
            'status'       => $status,
            'detected_at'  => current_time('mysql', true),
        ]);

if ($type !== 'deleted' && $new_hash) {
            $content = WPMM_FS::read(ABSPATH . $relative_path);
            $store_content = ($content !== false && strlen($content) <= self::CONTENT_MAX_SIZE) ? $content : null;
            $baseline_table = $wpdb->prefix . self::TABLE_BASELINE;
            $wpdb->query($wpdb->prepare(
                "INSERT INTO $baseline_table (file_path, file_path_hash, file_hash, file_size, file_perms, content, updated_at)
                 VALUES (%s, %s, %s, %d, %s, %s, %s)
                 ON DUPLICATE KEY UPDATE file_hash = VALUES(file_hash), file_size = VALUES(file_size),
                    file_perms = VALUES(file_perms), content = VALUES(content), updated_at = VALUES(updated_at)",
                $relative_path, sha1($relative_path), $new_hash, $content !== false ? strlen($content) : 0, $new_perms ?: '', $store_content, current_time('mysql', true)
            ));
        } elseif ($type === 'deleted') {
            $baseline_table = $wpdb->prefix . self::TABLE_BASELINE;
            $wpdb->delete($baseline_table, ['file_path_hash' => sha1($relative_path)]);
        }

        if (class_exists('WPMM_Activity_Log') && $status === 'unattributed') {
            WPMM_Activity_Log::log('fim_' . $type, $relative_path, 'Unattributed file system change detected');
        }

        if ($status === 'unattributed' && class_exists('WPMM_Notifications')) {
            $is_core = (strpos($relative_path, 'wp-admin/') === 0 || strpos($relative_path, 'wp-includes/') === 0);
            $is_plugin_theme = (strpos($relative_path, 'wp-content/themes/') === 0 || strpos($relative_path, 'wp-content/plugins/') === 0);

            if ($type === 'new' && !$is_core) {
                WPMM_Notifications::notify('new_php_file', "A new file was created: $relative_path", 'high');
            } elseif ($type === 'modified' && $is_core) {
                WPMM_Notifications::notify('core_file_modified', "A WordPress core file was modified unexpectedly: $relative_path", 'critical');
            } elseif ($type === 'modified' && $is_plugin_theme) {
                WPMM_Notifications::notify('plugin_theme_modified', "A plugin/theme file was modified unexpectedly: $relative_path", 'high');
            }
        }
    }

    public static function get_events($status = null, $limit = 100) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;
        if ($status) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE status = %s ORDER BY id DESC LIMIT %d", $status, $limit
            ), ARRAY_A);
        }
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table ORDER BY id DESC LIMIT %d", $limit), ARRAY_A);
    }

    public static function get_event($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $wpdb->prefix . self::TABLE_EVENTS, $id), ARRAY_A);
    }

public static function get_related_context($file_path, $detected_at) {
        global $wpdb;
        $context = ['malware_finding' => null, 'nearby_logins' => [], 'nearby_firewall_events' => []];

        if (class_exists('WPMM_Scanner')) {
            $findings_table = $wpdb->prefix . WPMM_TABLE_FINDINGS;
            $context['malware_finding'] = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $findings_table WHERE file_path = %s ORDER BY id DESC LIMIT 1", $file_path
            ), ARRAY_A);
        }

        $window_start = gmdate('Y-m-d H:i:s', strtotime($detected_at) - 600);
        $window_end = gmdate('Y-m-d H:i:s', strtotime($detected_at) + 600);

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_login_activity'")) {
            $context['nearby_logins'] = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_login_activity WHERE created_at BETWEEN %s AND %s ORDER BY created_at DESC LIMIT 10",
                $window_start, $window_end
            ), ARRAY_A);
        }

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_firewall_events'")) {
            $context['nearby_firewall_events'] = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_firewall_events WHERE created_at BETWEEN %s AND %s ORDER BY created_at DESC LIMIT 10",
                $window_start, $window_end
            ), ARRAY_A);
        }

        return $context;
    }

    public static function update_event_status($id, $status) {
        global $wpdb;
        $allowed = ['unattributed', 'expected', 'reviewed'];
        if (!in_array($status, $allowed, true)) return false;
        return $wpdb->update($wpdb->prefix . self::TABLE_EVENTS, ['status' => $status], ['id' => (int) $id]);
    }

    public static function handle_create_baseline() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_create_baseline');

        $scope = (isset($_POST['scope']) && $_POST['scope'] === 'full') ? 'full' : 'priority';
        $count = self::create_baseline($scope);

        wp_safe_redirect(add_query_arg('baseline_created', $count, admin_url('admin.php?page=wpmm-security-hub&tab=security-baseline')));
        exit;
    }

    public static function handle_mark_reviewed() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_fim_mark_reviewed');

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id) self::update_event_status($id, 'reviewed');

        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=security-baseline'));
        exit;
    }
}
