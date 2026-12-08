<?php
if (!defined('ABSPATH')) exit;

class WPMM_DB_Scanner {

    const TABLE = 'wpmm_db_findings';

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . self::TABLE;

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            table_name VARCHAR(100) NOT NULL,
            row_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            column_name VARCHAR(100) NOT NULL,
            identifier VARCHAR(255) NOT NULL,
            severity VARCHAR(20) NOT NULL,
            reason TEXT NOT NULL,
            snippet TEXT NULL,
            matched_text TEXT NULL,
            is_serialized TINYINT(1) NOT NULL DEFAULT 0,
            first_seen DATETIME NOT NULL,
            last_seen DATETIME NOT NULL,
            last_scan_id BIGINT UNSIGNED NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'new',
            PRIMARY KEY (id),
            KEY status_idx (status)
        ) $charset_collate;";

        dbDelta($sql);
    }

protected static function own_host_pattern() {
        $host = function_exists('home_url') ? wp_parse_url(home_url(), PHP_URL_HOST) : null;
        return preg_quote($host ?: 'wpmm-no-site-context.invalid', '/');
    }

protected static function db_specific_rules() {
        return [
            '/eval\s*\(\s*(atob|unescape)\s*\(/i'
                => ['high', 'An encoded/obfuscated inline script was found (eval + atob/unescape) - a common client-side injection pattern', false],

'/String\.fromCharCode\s*\([^)]{20,}\)/i'
                => ['medium', 'A String.fromCharCode() sequence was found - a common way to hide a URL, script tag, or redirect from simple text-based scanning by spelling it out as character codes instead of plain text', false],
            '/document\.write(ln)?\s*\(\s*(unescape|atob|String\.fromCharCode)/i'
                => ['high', 'document.write() is being called with a decoded/obfuscated argument - a technique for injecting hidden content (a malicious script, invisible iframe, or spam link) that only appears once the browser actually renders the page, not when the raw HTML/database content is read', false],
            '/<link[^>]*rel\s*=\s*[\'"]canonical[\'"][^>]*href\s*=\s*[\'"]https?:\/\/(?!' . self::own_host_pattern() . ')[^\'"]+[\'"][^>]*>/i'
                => ['medium', 'A canonical URL pointing to a DIFFERENT domain was found - a common SEO-spam technique where a compromised page tells search engines its "real" content lives on the spammer\'s site, redirecting search ranking/traffic there', true],

'/<script[^>]*src\s*=\s*[\'"]https?:\/\/(?!(?:www\.)?(?:google|googleapis|gstatic|jquery|cloudflare|jsdelivr|unpkg|wp\.com|wordpress\.org|gravatar)\.[a-z.]+)[^\'"]+[\'"][^>]*>.*?<\/script>/is'
                => ['medium', 'A <script> tag loading code from an unfamiliar external domain was found', true],
            '/<iframe[^>]*(width\s*=\s*["\']?0|height\s*=\s*["\']?0|style\s*=\s*["\'][^"\']*display\s*:\s*none)[^>]*>.*?<\/iframe>/is'
                => ['high', 'A hidden <iframe> was found - commonly used to load malicious content invisibly', true],
            '/window\.location(\.href)?\s*=\s*[\'"]https?:\/\//i'
                => ['medium', 'A forced browser redirect to an external URL was found', false],
            '/<meta[^>]*http-equiv\s*=\s*["\']refresh["\'][^>]*url\s*=\s*https?:\/\/[^>]*>/i'
                => ['medium', 'A meta-refresh redirect to another domain was found', true],
        ];
    }

    protected static function scan_text($text, $table_name, $row_id, $column_name, $identifier, $scan_id) {
        if ($text === '' || $text === null) return 0;

$unserialized = @unserialize($text, ['allowed_classes' => false]);
        $is_serialized = ($unserialized !== false || $text === 'b:0;');
        $haystack = $text;
        if ($unserialized !== false) {
            $haystack .= ' ' . wp_json_encode($unserialized);
        }

        $found = 0;

        foreach (WPMM_Detector::scan_content($haystack, false) as $f) {
            self::upsert_finding($scan_id, $table_name, $row_id, $column_name, $identifier, $f['severity'], $f['reason'], $f['snippet'], $f['matched'] ?? '', $is_serialized);
            $found++;
        }

        foreach (self::db_specific_rules() as $pattern => $meta) {
            [$severity, $reason, $safe_to_capture] = $meta;
            if (preg_match($pattern, $haystack, $m, PREG_OFFSET_CAPTURE)) {
                $snippet = WPMM_Detector::extract_snippet($haystack, $m[0][1]);

self::upsert_finding($scan_id, $table_name, $row_id, $column_name, $identifier, $severity, $reason, $snippet, $safe_to_capture ? $m[0][0] : '', $is_serialized);
                $found++;
            }
        }

        return $found;
    }

    protected static function upsert_finding($scan_id, $table_name, $row_id, $column_name, $identifier, $severity, $reason, $snippet, $matched_text = '', $is_serialized = false) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $now = current_time('mysql', true);
        $snippet = function_exists('mb_substr') ? mb_substr($snippet, 0, 250) : substr($snippet, 0, 250);
        $matched_text = function_exists('mb_substr') ? mb_substr($matched_text, 0, 500) : substr($matched_text, 0, 500);

        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status FROM $table WHERE table_name = %s AND row_id = %d AND column_name = %s AND reason = %s",
            $table_name, $row_id, $column_name, $reason
        ));

        if ($existing) {
            $new_status = ($existing->status === 'resolved') ? 'new' : $existing->status;
            $wpdb->update($table, [
                'last_scan_id' => $scan_id, 'severity' => $severity, 'snippet' => $snippet,
                'matched_text' => $matched_text, 'is_serialized' => $is_serialized ? 1 : 0,
                'last_seen' => $now, 'status' => $new_status, 'identifier' => $identifier,
            ], ['id' => $existing->id]);
        } else {
            $wpdb->insert($table, [
                'table_name' => $table_name, 'row_id' => $row_id, 'column_name' => $column_name,
                'identifier' => $identifier, 'severity' => $severity, 'reason' => $reason, 'snippet' => $snippet,
                'matched_text' => $matched_text, 'is_serialized' => $is_serialized ? 1 : 0,
                'first_seen' => $now, 'last_seen' => $now, 'last_scan_id' => $scan_id, 'status' => 'new',
            ]);
        }
    }

public static function run_scan($depth = 'deep') {
        global $wpdb;
        $scan_id = time(); 
        $counts = ['options' => 0, 'posts' => 0, 'postmeta' => 0, 'usermeta' => 0, 'user_accounts' => 0, 'users' => 0];

$options = $wpdb->get_results(
            "SELECT option_id, option_name, option_value FROM {$wpdb->options}
             WHERE autoload NOT IN ('no', 'off') OR option_name IN ('active_plugins','template','stylesheet','siteurl','home')",
            ARRAY_A
        );
        foreach ($options as $row) {
            $counts['options'] += self::scan_text($row['option_value'], 'options', (int) $row['option_id'], 'option_value', $row['option_name'], $scan_id);
        }

$posts = $wpdb->get_results(
            "SELECT ID, post_title, post_content, post_content_filtered, post_type FROM {$wpdb->posts}
             WHERE post_status != 'trash'",
            ARRAY_A
        );
        foreach ($posts as $row) {
            $identifier = trim($row['post_title']) !== '' ? $row['post_title'] : ('#' . $row['ID']);
            $counts['posts'] += self::scan_text($row['post_content'], 'posts', (int) $row['ID'], 'post_content', $identifier, $scan_id);
            if (!empty($row['post_content_filtered'])) {
                $counts['posts'] += self::scan_text($row['post_content_filtered'], 'posts', (int) $row['ID'], 'post_content_filtered', $identifier, $scan_id);
            }
        }

$postmeta = $wpdb->get_results("SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta}", ARRAY_A);
        foreach ($postmeta as $row) {
            $counts['postmeta'] += self::scan_text($row['meta_value'], 'postmeta', (int) $row['post_id'], $row['meta_key'], $row['meta_key'], $scan_id);
        }

$usermeta = $wpdb->get_results("SELECT umeta_id, user_id, meta_key, meta_value FROM {$wpdb->usermeta}", ARRAY_A);
        $known_admin_ids = get_option('wpmm_known_admin_ids', null);

$known_admin_ids_int = is_array($known_admin_ids) ? array_map('intval', $known_admin_ids) : null;
        foreach ($usermeta as $row) {
            $counts['usermeta'] += self::scan_text($row['meta_value'], 'usermeta', (int) $row['user_id'], $row['meta_key'], $row['meta_key'], $scan_id);

if ($row['meta_key'] === $wpdb->get_blog_prefix() . 'capabilities' && is_array($known_admin_ids_int)
                && strpos($row['meta_value'], 'administrator') !== false && !in_array((int) $row['user_id'], $known_admin_ids_int, true)) {
                self::upsert_finding($scan_id, 'usermeta', (int) $row['user_id'], 'wp_capabilities', $row['meta_key'], 'critical',
                    'This user was granted Administrator via a direct database change - not via WordPress\'s own role-change process - and was not an administrator at the last security baseline',
                    substr($row['meta_value'], 0, 200));

if (class_exists('WPMM_User_Security')) {
                    WPMM_User_Security::suspend_account((int) $row['user_id'], 'Administrator access was granted via a direct database change, bypassing WordPress\'s own role-change process entirely');
                }
            }
        }

$users_rows = $wpdb->get_results("SELECT ID, user_login, display_name, user_url FROM {$wpdb->users}", ARRAY_A);
        foreach ($users_rows as $row) {
            $counts['user_accounts'] += self::scan_text($row['display_name'], 'users', (int) $row['ID'], 'display_name', $row['user_login'], $scan_id);
            $counts['user_accounts'] += self::scan_text($row['user_url'], 'users', (int) $row['ID'], 'user_url', $row['user_login'], $scan_id);
        }

$counts['users'] = self::check_admin_users($scan_id);

        update_option('wpmm_db_last_scan', current_time('mysql', true));
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('db_scan_completed', $depth, 'Options: ' . $counts['options'] . ', Posts: ' . $counts['posts'] . ', Users: ' . $counts['users']);
        }

        return $counts;
    }

protected static function check_admin_users($scan_id) {
        $known = get_option('wpmm_known_admin_ids', null);
        $admins = get_users(['role' => 'administrator', 'fields' => ['ID', 'user_login', 'user_registered']]);
        $current_ids = wp_list_pluck($admins, 'ID');

        if ($known === null) {
            
            update_option('wpmm_known_admin_ids', $current_ids);
            return 0;
        }

        $new_admin_ids = array_diff($current_ids, $known);
        $found = 0;
        foreach ($admins as $admin) {
            if (!in_array($admin->ID, $new_admin_ids, true)) continue;
            self::upsert_finding(
                $scan_id, 'users', $admin->ID, 'role', $admin->user_login,
                'critical',
                'A new administrator account was created that was not present in the last known-good user list',
                'Username: ' . $admin->user_login . ', registered: ' . $admin->user_registered
            );
            $found++;
        }

        update_option('wpmm_known_admin_ids', $current_ids);
        return $found;
    }

    public static function get_findings($status = null) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        if ($status) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE status = %s ORDER BY (severity='critical') DESC, last_seen DESC", $status
            ), ARRAY_A);
        }
        return $wpdb->get_results(
            "SELECT * FROM $table ORDER BY (status='resolved'), (severity='critical') DESC, last_seen DESC", ARRAY_A
        );
    }

    public static function update_finding_status($id, $status) {
        global $wpdb;
        $allowed = ['new', 'reviewed', 'ignored', 'resolved'];
        if (!in_array($status, $allowed, true)) return false;
        return $wpdb->update($wpdb->prefix . self::TABLE, ['status' => $status], ['id' => (int) $id]);
    }

    public static function init() {
        add_action('admin_post_wpmm_db_scan_now', [__CLASS__, 'handle_scan_now']);
        add_action('admin_post_wpmm_db_update_finding', [__CLASS__, 'handle_update_finding']);
        add_action('admin_post_wpmm_db_fix_finding', [__CLASS__, 'handle_fix_finding']);
    }

    public static function handle_scan_now() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_db_scan_now');
        self::run_scan('deep');
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=database&scanned=1'));
        exit;
    }

    public static function handle_update_finding() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_db_update_finding');
        $id = isset($_POST['finding_id']) ? (int) $_POST['finding_id'] : 0;
        $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';
        if ($id && $status) self::update_finding_status($id, $status);
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=database'));
        exit;
    }

public static function fix_finding($id, $action = 'strip') {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $finding = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id), ARRAY_A);
        if (!$finding) return ['ok' => false, 'error' => 'Finding not found.'];

        if ($finding['table_name'] === 'users') {
            $user_id = (int) $finding['row_id'];
            $user = get_userdata($user_id);
            if (!$user) return ['ok' => false, 'error' => 'User no longer exists.'];

            if ($action === 'delete_user') {
                if (!function_exists('wp_delete_user')) require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($user_id);
                if (class_exists('WPMM_Activity_Log')) {
                    WPMM_Activity_Log::log('db_finding_fixed', $user->user_login, 'Deleted user account flagged as an unexpected administrator');
                }
            } elseif ($action === 'demote_user') {
                $user->set_role('subscriber');
                if (class_exists('WPMM_Activity_Log')) {
                    WPMM_Activity_Log::log('db_finding_fixed', $user->user_login, 'Demoted unexpected administrator account to Subscriber');
                }
            } else {
                return ['ok' => false, 'error' => 'Unknown action for a user finding.'];
            }

            self::update_finding_status($id, 'resolved');
            return ['ok' => true];
        }

if ((int) $finding['is_serialized'] === 1) {
            return ['ok' => false, 'error' => 'This value is PHP-serialized data - editing it directly risks corrupting the record. Please review and edit it manually (e.g. via Database Scanner\'s identifier/column reference), or resolve by restoring from a pre-cleanup backup.'];
        }
        if (empty($finding['matched_text'])) {
            return ['ok' => false, 'error' => 'No exact, safely-removable match was recorded for this finding - please review it manually.'];
        }

        $column = $finding['column_name'];
        $row_id = (int) $finding['row_id'];
        $matched = $finding['matched_text'];
        $table_name = $finding['table_name'];

        $map = [
            'options'  => [$wpdb->options, 'option_id', $column],
            'posts'    => [$wpdb->posts, 'ID', $column],
            'postmeta' => [$wpdb->postmeta, 'meta_id', 'meta_value'],
            'usermeta' => [$wpdb->usermeta, 'umeta_id', 'meta_value'],
            'users'    => [$wpdb->users, 'ID', $column],
        ];
        if (!isset($map[$table_name])) return ['ok' => false, 'error' => 'Unsupported table for automatic fix.'];
        [$sql_table, $id_col, $value_col] = $map[$table_name];

if ($table_name === 'postmeta') {
            $current = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $row_id, $column));
        } elseif ($table_name === 'usermeta') {
            $current = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s", $row_id, $column));
        } else {
            $current = $wpdb->get_var($wpdb->prepare('SELECT %i FROM %i WHERE %i = %d', $value_col, $sql_table, $id_col, $row_id));
        }

        if ($current === null) return ['ok' => false, 'error' => 'Could not read the current value - it may have already been changed.'];
        if (strpos($current, $matched) === false) {
            return ['ok' => false, 'error' => 'The exact malicious snippet was not found in the current value (it may have already been fixed or changed) - re-scan to refresh this finding.'];
        }

        $cleaned = str_replace($matched, '', $current);

        if ($table_name === 'postmeta') {
            update_post_meta($row_id, $column, $cleaned);
        } elseif ($table_name === 'usermeta') {
            update_user_meta($row_id, $column, $cleaned);
        } elseif ($table_name === 'options') {
            update_option($finding['identifier'], $cleaned);
        } elseif ($table_name === 'posts') {
            wp_update_post(['ID' => $row_id, $column => $cleaned]);
        }

        self::update_finding_status($id, 'resolved');
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('db_finding_fixed', "$table_name.$column (row $row_id)", 'Removed the exact malicious snippet from this database value');
        }

        return ['ok' => true];
    }

    public static function handle_fix_finding() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_db_fix_finding');

        $id = isset($_POST['finding_id']) ? (int) $_POST['finding_id'] : 0;
        $action = isset($_POST['fix_action']) ? sanitize_key($_POST['fix_action']) : 'strip';
        $result = $id ? self::fix_finding($id, $action) : ['ok' => false, 'error' => 'Missing finding.'];

        $redirect = admin_url('admin.php?page=wpmm-security-hub&tab=database');
        $redirect = $result['ok'] ? add_query_arg('fixed', '1', $redirect) : add_query_arg('wpmm_error', rawurlencode($result['error']), $redirect);
        wp_safe_redirect($redirect);
        exit;
    }
}
