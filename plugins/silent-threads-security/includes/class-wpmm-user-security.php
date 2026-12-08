<?php
if (!defined('ABSPATH')) exit;

class WPMM_User_Security {

    const TABLE_LOGIN_ACTIVITY = 'wpmm_login_activity';
    const TABLE_EVENTS = 'wpmm_user_security_events';

    const WEAK_USERNAMES = ['admin', 'administrator', 'root', 'test', 'demo', 'user', 'wp', 'wordpress'];
    const DORMANT_DAYS = 90;

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();

        $login_table = $wpdb->prefix . self::TABLE_LOGIN_ACTIVITY;
        $sql1 = "CREATE TABLE $login_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_login VARCHAR(60) NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            country VARCHAR(100) NULL,
            country_code VARCHAR(5) NULL,
            browser VARCHAR(50) NULL,
            os VARCHAR(50) NULL,
            status VARCHAR(20) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY user_idx (user_login),
            KEY created_idx (created_at)
        ) $charset_collate;";

        $events_table = $wpdb->prefix . self::TABLE_EVENTS;
        $sql2 = "CREATE TABLE $events_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_type VARCHAR(50) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            user_login VARCHAR(60) NOT NULL DEFAULT '',
            details TEXT NULL,
            severity VARCHAR(20) NOT NULL DEFAULT 'medium',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY event_type_idx (event_type)
        ) $charset_collate;";

        dbDelta($sql1);
        dbDelta($sql2);
    }

    public static function init() {
        add_action('wp_login', [__CLASS__, 'on_login_success'], 10, 2);
        add_action('wp_login_failed', [__CLASS__, 'on_login_failed']);
        add_action('user_register', [__CLASS__, 'on_user_register']);

add_action('user_register', [__CLASS__, 'maybe_quarantine_new_user'], 5);

add_filter('wp_pre_insert_user_data', [__CLASS__, 'maybe_block_suspicious_username'], 10, 4);
        add_action('admin_post_wpmm_save_username_block_setting', [__CLASS__, 'handle_save_username_block_setting']);
        add_action('set_user_role', [__CLASS__, 'on_role_change'], 10, 3);
        add_action('profile_update', [__CLASS__, 'on_profile_update'], 10, 2);
        add_action('admin_post_wpmm_destroy_sessions', [__CLASS__, 'handle_destroy_sessions']);
        add_action('admin_post_wpmm_user_event_reviewed', [__CLASS__, 'handle_mark_reviewed']);
        add_action('admin_post_wpmm_save_password_policy', [__CLASS__, 'handle_save_password_policy']);

add_filter('user_profile_update_errors', [__CLASS__, 'enforce_password_policy_on_profile'], 10, 3);
        add_action('validate_password_reset', [__CLASS__, 'enforce_password_policy_on_reset'], 10, 2);

add_action('wp_create_application_password', [__CLASS__, 'on_application_password_created'], 10, 3);
        add_action('init', [__CLASS__, 'check_current_user_privilege_realtime']);

add_action('set_user_role', [__CLASS__, 'on_legitimate_role_change'], 10, 3);

add_filter('authenticate', [__CLASS__, 'maybe_require_new_device_approval'], 35, 1);
        add_action('login_form_wpmm_approve_login', [__CLASS__, 'handle_login_approval_link']);
        add_action('admin_post_wpmm_save_device_approval_setting', [__CLASS__, 'handle_save_device_approval_setting']);

add_filter('authenticate', [__CLASS__, 'block_suspended_login'], 30, 1);
        add_action('admin_post_wpmm_restore_suspended_account', [__CLASS__, 'handle_restore_suspended_account']);
        add_action('admin_post_wpmm_save_auto_suspend_setting', [__CLASS__, 'handle_save_auto_suspend_setting']);

add_filter('illegal_user_logins', [__CLASS__, 'block_weak_usernames']);
    }

    public static function block_weak_usernames($illegal_logins) {
        return array_unique(array_merge($illegal_logins, self::WEAK_USERNAMES));
    }

protected static function parse_user_agent() {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

        $browser = 'Unknown';
        if (preg_match('/Edg\//i', $ua)) $browser = 'Edge';
        elseif (preg_match('/OPR\//i', $ua)) $browser = 'Opera';
        elseif (preg_match('/Chrome\//i', $ua)) $browser = 'Chrome';
        elseif (preg_match('/Firefox\//i', $ua)) $browser = 'Firefox';
        elseif (preg_match('/Safari\//i', $ua) && strpos($ua, 'Chrome') === false) $browser = 'Safari';

        $os = 'Unknown';
        if (preg_match('/Windows/i', $ua)) $os = 'Windows';
        elseif (preg_match('/Mac OS X/i', $ua)) $os = 'macOS';
        elseif (preg_match('/Android/i', $ua)) $os = 'Android';
        elseif (preg_match('/iPhone|iPad/i', $ua)) $os = 'iOS';
        elseif (preg_match('/Linux/i', $ua)) $os = 'Linux';

        return [$browser, $os];
    }

    public static function on_login_success($user_login, $user) {
        [$browser, $os] = self::parse_user_agent();
        $ip = WPMM_Firewall::get_client_ip();
        $geo = class_exists('WPMM_GeoIP') ? WPMM_GeoIP::lookup($ip) : ['country' => '', 'country_code' => ''];

        global $wpdb;
        $wpdb->insert($wpdb->prefix . self::TABLE_LOGIN_ACTIVITY, [
            'user_login'   => $user_login,
            'ip_address'   => $ip,
            'country'      => $geo['country'],
            'country_code' => $geo['country_code'],
            'browser'      => $browser,
            'os'           => $os,
            'status'       => 'success',
            'created_at'   => current_time('mysql', true),
        ]);

        update_user_meta($user->ID, 'wpmm_last_login', current_time('mysql', true));

$known_countries = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT country_code FROM %i
             WHERE user_login = %s AND status = 'success' AND id != %d",
            $wpdb->prefix . self::TABLE_LOGIN_ACTIVITY, $user_login, $wpdb->insert_id
        ));

        if (!empty($known_countries) && $geo['country_code'] && !in_array($geo['country_code'], $known_countries, true)) {
            self::log_event('login_new_country', $user->ID, $user_login,
                "Login from a new country ($geo[country]) not seen before for this account", 'medium');
        }

        $unusual = self::detect_unusual_login($user_login, $wpdb->insert_id);
        if (!empty($unusual)) {
            self::log_event('unusual_login_pattern', $user->ID, $user_login, implode('; ', $unusual), 'high');
        }
    }

    public static function on_login_failed($username) {
        [$browser, $os] = self::parse_user_agent();
        $ip = WPMM_Firewall::get_client_ip();
        $geo = class_exists('WPMM_GeoIP') ? WPMM_GeoIP::lookup($ip) : ['country' => '', 'country_code' => ''];

        global $wpdb;
        $wpdb->insert($wpdb->prefix . self::TABLE_LOGIN_ACTIVITY, [
            'user_login'   => sanitize_user($username),
            'ip_address'   => $ip,
            'country'      => $geo['country'],
            'country_code' => $geo['country_code'],
            'browser'      => $browser,
            'os'           => $os,
            'status'       => 'failed',
            'created_at'   => current_time('mysql', true),
        ]);
    }

    public static function get_login_activity($limit = 100) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i ORDER BY id DESC LIMIT %d", $wpdb->prefix . self::TABLE_LOGIN_ACTIVITY, $limit
        ), ARRAY_A);
    }

public static function log_event($type, $user_id, $user_login, $details, $severity = 'medium') {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . self::TABLE_EVENTS, [
            'event_type' => $type,
            'user_id'    => $user_id,
            'user_login' => $user_login,
            'details'    => $details,
            'severity'   => $severity,
            'created_at' => current_time('mysql', true),
        ]);
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('user_security_' . $type, $user_login, $details);
        }
    }

const OPTION_BLOCK_SUSPICIOUS_USERNAMES = 'wpmm_block_suspicious_usernames';

    public static function is_username_block_enabled() {
        return (bool) get_option(self::OPTION_BLOCK_SUSPICIOUS_USERNAMES, false);
    }

public static function maybe_block_suspicious_username($data, $update, $id, $userdata) {
        if ($update) return $data; 

if (apply_filters('wpmm_bypass_username_check', false)) return $data;
        if (!self::is_username_block_enabled()) return $data;

        $username = isset($data['user_login']) ? $data['user_login'] : '';
        if ($username === '') return $data;

        if (self::username_looks_auto_generated($username)) {
            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('suspicious_username_blocked', $username, "Account creation blocked - username \"{$username}\" matches a known auto-generated/malware-style pattern (generic prefix + meaningless random suffix)");
            }
            if (class_exists('WPMM_Notifications')) {
                WPMM_Notifications::notify('malware_detected', "A new-account creation was automatically blocked because the requested username (\"{$username}\") matches a known suspicious auto-generated pattern - review Activity Log for details.", 'high');
            }
            return new WP_Error(
                'wpmm_suspicious_username',
                __('This username is not allowed. Please choose a different username.', 'silent-threads-security')
            );
        }

        return $data;
    }

public static function username_looks_auto_generated($username) {
        $username = strtolower(trim($username));

        $generic_prefixes = 'wp|admin|administrator|support|backup|service|system|staff|manager|user|test|demo|temp|master|root|super';

if (preg_match('/^(' . $generic_prefixes . ')[-_]?[0-9]{4,}$/i', $username)) {
            return true;
        }

if (preg_match('/^(' . $generic_prefixes . ')[-_]?([a-z0-9]{4,12})$/i', $username, $m)) {
            $tail = $m[2];
            $has_digit = (bool) preg_match('/[0-9]/', $tail);
            $has_letter = (bool) preg_match('/[a-z]/i', $tail);
            $early_vowel = (bool) preg_match('/^.{0,2}[aeiou]/i', $tail);
            if ($has_digit && $has_letter && !$early_vowel) {
                return true;
            }
        }

        return false;
    }

    public static function handle_save_username_block_setting() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_username_block_setting');

        update_option(self::OPTION_BLOCK_SUSPICIOUS_USERNAMES, isset($_POST['block_usernames']) ? '1' : '0');

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('username_block_setting_changed', 'site', 'Suspicious auto-generated username blocking turned ' . (isset($_POST['block_usernames']) ? 'ON' : 'OFF') . '.');
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=user-security&username_block_saved=1'));
        exit;
    }

    public static function on_user_register($user_id) {

if (apply_filters('wpmm_bypass_admin_creation_alert', false)) return;

        $user = get_userdata($user_id);
        if (!$user) return;
        if (in_array('administrator', (array) $user->roles, true)) {
            self::log_event('new_admin_created', $user_id, $user->user_login,
                'A new administrator account was created: ' . $user->user_login, 'critical');
            if (class_exists('WPMM_Notifications')) {
                WPMM_Notifications::notify('admin_user_created', "New administrator account created: {$user->user_login} ({$user->user_email})", 'critical');
            }

}
    }

    public static function on_role_change($user_id, $new_role, $old_roles) {
        if ($new_role === 'administrator' && !empty($old_roles) && !in_array('administrator', (array) $old_roles, true)) {
            $user = get_userdata($user_id);
            self::log_event('privilege_escalation', $user_id, $user ? $user->user_login : "#$user_id",
                'A user was promoted to Administrator (previous role(s): ' . implode(', ', $old_roles) . ')', 'critical');
        }
    }

public static function on_application_password_created($user_id, $new_item, $new_password) {
        $user = get_userdata($user_id);
        $name = isset($new_item['name']) ? $new_item['name'] : 'unnamed';
        self::log_event('application_password_created', $user_id, $user ? $user->user_login : "#$user_id",
            "A new Application Password (\"$name\") was created for this account - this grants full REST API access without the account's real password", 'high');

        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected',
                "New Application Password created for user '" . ($user ? $user->user_login : "#$user_id") . "' (\"$name\") - verify this was intentional", 'high');
        }
    }

    public static function on_profile_update($user_id, $old_user_data) {
        $new_user = get_userdata($user_id);
        if (!$new_user) return;
        if ($old_user_data->user_email !== $new_user->user_email) {
            $is_admin = in_array('administrator', (array) $new_user->roles, true);
            self::log_event('email_changed', $user_id, $new_user->user_login,
                'Email changed from ' . $old_user_data->user_email . ' to ' . $new_user->user_email,
                $is_admin ? 'high' : 'medium');
        }
    }

    public static function get_events($limit = 100) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i ORDER BY id DESC LIMIT %d", $wpdb->prefix . self::TABLE_EVENTS, $limit
        ), ARRAY_A);
    }

public static function scan_admin_accounts() {
        $admins = get_users(['role' => 'administrator']);
        $results = [];

        foreach ($admins as $user) {
            $flags = [];

            $created_ts = strtotime($user->user_registered);
            if ((time() - $created_ts) < 7 * DAY_IN_SECONDS) {
                $flags[] = 'Recently created (' . human_time_diff($created_ts) . ' ago)';
            }

            $last_login = get_user_meta($user->ID, 'wpmm_last_login', true);
            if (!$last_login) {
                $flags[] = 'No tracked logins yet';
            } elseif ((time() - strtotime($last_login)) > (self::DORMANT_DAYS * DAY_IN_SECONDS)) {
                $flags[] = 'Dormant (no login in ' . self::DORMANT_DAYS . '+ days)';
            }

            if (in_array(strtolower($user->user_login), self::WEAK_USERNAMES, true)) {
                $flags[] = 'Uses a common/guessable username';
            }

            $results[] = [
                'user'       => $user,
                'flags'      => $flags,
                'last_login' => $last_login,
            ];
        }

        return $results;
    }

public static function calculate_admin_risk($user_id) {
        global $wpdb;
        $user = get_userdata($user_id);
        if (!$user) return ['level' => 'low', 'reasons' => []];

        $reasons = [];
        $table = $wpdb->prefix . self::TABLE_LOGIN_ACTIVITY;

        $logins = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE user_login = %s AND status = 'success' ORDER BY id DESC LIMIT 20",
            $user->user_login
        ), ARRAY_A);

        if (count($logins) >= 2) {
            $latest = $logins[0];
            $historical = array_slice($logins, 1);
            $known_ips = array_unique(array_column($historical, 'ip_address'));
            $known_countries = array_unique(array_filter(array_column($historical, 'country_code')));
            $known_devices = array_unique(array_map(function ($l) { return $l['browser'] . '/' . $l['os']; }, $historical));

            if (!in_array($latest['ip_address'], $known_ips, true)) $reasons[] = 'New IP address';
            if ($latest['country_code'] && !empty($known_countries) && !in_array($latest['country_code'], $known_countries, true)) $reasons[] = 'New country';
            $latest_device = $latest['browser'] . '/' . $latest['os'];
            if (!in_array($latest_device, $known_devices, true) && $latest['browser'] !== 'Unknown') $reasons[] = 'New device/browser';
        }

        $recent_fails = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE user_login = %s AND status = 'failed' AND created_at >= %s",
            $user->user_login, gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)
        ));
        if ($recent_fails >= 3) $reasons[] = "$recent_fails failed login attempt(s) in the last 24 hours";

        $created_ts = strtotime($user->user_registered);
        if ((time() - $created_ts) < 7 * DAY_IN_SECONDS) $reasons[] = 'Account created recently';

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_activity_log'")) {
            $recent_settings_changes = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}wpmm_activity_log WHERE action IN ('hardening_applied','2fa_settings_changed','login_url_changed') AND created_at >= %s",
                gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)
            ));
            if ($recent_settings_changes > 0) $reasons[] = 'Security settings changed in the last 24 hours';
        }

        $level = 'low';
        if (count($reasons) >= 3) $level = 'high';
        elseif (count($reasons) >= 1) $level = 'medium';

        return ['level' => $level, 'reasons' => $reasons];
    }

public static function detect_unusual_login($user_login, $new_login_id) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_LOGIN_ACTIVITY;
        $reasons = [];

        $current = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $new_login_id), ARRAY_A);
        if (!$current) return [];

$recent_fails = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE user_login = %s AND status = 'failed' AND created_at >= %s AND id < %d",
            $user_login, gmdate('Y-m-d H:i:s', strtotime($current['created_at']) - 900), $new_login_id
        ));
        if ($recent_fails >= 3) $reasons[] = "$recent_fails failed attempt(s) immediately before this successful login";

$previous = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE user_login = %s AND status = 'success' AND id < %d ORDER BY id DESC LIMIT 1",
            $user_login, $new_login_id
        ), ARRAY_A);
        if ($previous && $previous['country_code'] && $current['country_code'] && $previous['country_code'] !== $current['country_code']) {
            $minutes_apart = (strtotime($current['created_at']) - strtotime($previous['created_at'])) / 60;
            if ($minutes_apart >= 0 && $minutes_apart < 120) {
                $reasons[] = "Logged in from {$current['country']} only " . round($minutes_apart) . " minute(s) after a login from {$previous['country']} - geographically implausible";
            }
        }

        if (!empty($reasons) && class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', "Unusual login pattern for '$user_login': " . implode('; ', $reasons), 'medium');
        }

        return $reasons;
    }

public static function get_session_overview() {
        $users = get_users(['fields' => ['ID', 'user_login']]);
        $overview = [];
        foreach ($users as $u) {
            $sessions = get_user_meta($u->ID, 'session_tokens', true);
            $count = is_array($sessions) ? count($sessions) : 0;
            if ($count > 0) {
                $overview[] = ['user_id' => $u->ID, 'user_login' => $u->user_login, 'session_count' => $count];
            }
        }
        return $overview;
    }

    public static function destroy_all_sessions($user_id) {
        $manager = WP_Session_Tokens::get_instance($user_id);
        $manager->destroy_all();
        if (class_exists('WPMM_Activity_Log')) {
            $user = get_userdata($user_id);
            WPMM_Activity_Log::log('sessions_destroyed', $user ? $user->user_login : "#$user_id", 'All login sessions for this user were terminated');
        }
    }

    public static function handle_destroy_sessions() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_destroy_sessions');

        $user_id = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        if ($user_id && current_user_can('edit_user', $user_id)) {
            self::destroy_all_sessions($user_id);
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=user-security'));
        exit;
    }

    public static function handle_mark_reviewed() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_user_event_reviewed');

        global $wpdb;
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id) {
            $wpdb->delete($wpdb->prefix . self::TABLE_EVENTS, ['id' => $id]);
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=user-security'));
        exit;
    }

const OPTION_PASSWORD_POLICY_ROLES = 'wpmm_password_policy_roles';

    public static function get_password_policy_roles() {
        $roles = get_option(self::OPTION_PASSWORD_POLICY_ROLES, ['administrator']);
        return is_array($roles) ? $roles : [];
    }

public static function check_password_strength($password) {
        if (strlen($password) < 12) {
            return 'Password must be at least 12 characters long.';
        }
        $variety = 0;
        if (preg_match('/[a-z]/', $password)) $variety++;
        if (preg_match('/[A-Z]/', $password)) $variety++;
        if (preg_match('/[0-9]/', $password)) $variety++;
        if (preg_match('/[^a-zA-Z0-9]/', $password)) $variety++;
        if ($variety < 3) {
            return 'Password must include at least 3 of: lowercase letters, uppercase letters, numbers, symbols.';
        }
        $common = ['password', '12345678', 'qwerty', 'letmein', 'welcome', 'administrator', 'iloveyou'];
        foreach ($common as $bad) {
            if (stripos($password, $bad) !== false) {
                return 'This password contains a commonly-used, easily-guessed word or pattern - please choose something less predictable.';
            }
        }

        if (self::is_password_leaked($password)) {
            return 'This password has appeared in known data breaches (checked via HaveIBeenPwned) - please choose a different one, since attackers already have lists containing it.';
        }

        return true;
    }

public static function is_password_leaked($password) {
        $hash = strtoupper(sha1($password));
        $prefix = substr($hash, 0, 5);
        $suffix = substr($hash, 5);

        $response = wp_remote_get("https://api.pwnedpasswords.com/range/$prefix", [
            'timeout' => 5,
            'headers' => ['Add-Padding' => 'true'], 
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        foreach (explode("\n", $body) as $line) {
            [$line_suffix] = explode(':', trim($line));
            if (strcasecmp($line_suffix, $suffix) === 0) {
                return true;
            }
        }
        return false;
    }

    protected static function user_subject_to_policy($user) {
        if (!$user instanceof WP_User) return false;
        $policy_roles = self::get_password_policy_roles();
        if (empty($policy_roles)) return false;
        return (bool) array_intersect($policy_roles, (array) $user->roles);
    }

    public static function enforce_password_policy_on_profile($errors, $update, $user) {
        if (empty($_POST['pass1'])) return $errors;  // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- runs inside WordPress core's own profile/reset-password handlers, which verify their nonce; the password is only measured, never stored.

if ($update && !self::user_subject_to_policy($user)) return $errors;
        if (!$update) return $errors;

        $result = self::check_password_strength(wp_unslash($_POST['pass1'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- runs inside WordPress core's own profile/reset-password handlers, which verify their nonce; the password is only measured, never stored.
        if ($result !== true) {
            $errors->add('wpmm_weak_password', '<strong>Error:</strong> ' . esc_html($result));
        }
        return $errors;
    }

    public static function enforce_password_policy_on_reset($errors, $user) {
        if (!isset($_POST['pass1']) || $_POST['pass1'] === '') return; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- runs inside WordPress core's own profile/reset-password handlers, which verify their nonce; the password is only measured, never stored.
        if (!self::user_subject_to_policy($user)) return;

        $result = self::check_password_strength(wp_unslash($_POST['pass1'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- runs inside WordPress core's own profile/reset-password handlers, which verify their nonce; the password is only measured, never stored.
        if ($result !== true) {
            $errors->add('wpmm_weak_password', '<strong>Error:</strong> ' . esc_html($result));
        }
    }

    public static function handle_save_password_policy() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_password_policy');

        $roles = isset($_POST['policy_roles']) && is_array($_POST['policy_roles'])
            ? array_map('sanitize_key', $_POST['policy_roles'])
            : [];
        update_option(self::OPTION_PASSWORD_POLICY_ROLES, $roles);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('password_policy_updated', 'site', 'Strong-password enforcement now applies to: ' . (empty($roles) ? 'no roles (disabled)' : implode(', ', $roles)));
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=user-security&policy_saved=1'));
        exit;
    }

const OPTION_AUTO_SUSPEND = 'wpmm_auto_suspend_rogue_admins';
    const META_SUSPENDED = 'wpmm_suspended';
    const META_SUSPENDED_REASON = 'wpmm_suspended_reason';
    const META_SUSPENDED_AT = 'wpmm_suspended_at';

    public static function is_auto_suspend_enabled() {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_User_Security') && WPMM_Plans::allows('auto_suspend_rogue_admins')) return WPMM_Pro_User_Security::is_auto_suspend_enabled();
        return false;
    }

public static function on_legitimate_role_change($user_id, $role, $old_roles) {

if (is_wp_error($user_id)) return;
        if ($role !== 'administrator') return;
        $known = get_option('wpmm_known_admin_ids', []);
        if (!is_array($known)) $known = [];

$known = array_values(array_filter($known, function ($id) {
            return !is_wp_error($id) && is_numeric($id);
        }));
        $user_id = (int) $user_id;
        if ($user_id <= 0) return;
        if (!in_array($user_id, array_map('intval', $known), true)) {
            $known[] = $user_id;
            update_option('wpmm_known_admin_ids', $known);
        }
    }

    public static function check_current_user_privilege_realtime() {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_User_Security') && WPMM_Plans::allows('auto_suspend_rogue_admins')) return WPMM_Pro_User_Security::check_current_user_privilege_realtime();
        return;
    }

const OPTION_DEVICE_APPROVAL = 'wpmm_require_device_approval';

    public static function is_device_approval_enabled() {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_User_Security') && WPMM_Plans::allows('device_approval')) return WPMM_Pro_User_Security::is_device_approval_enabled();
        return false;
    }

    public static function maybe_require_new_device_approval($user) {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_User_Security') && WPMM_Plans::allows('device_approval')) return WPMM_Pro_User_Security::maybe_require_new_device_approval($user);
        return $user;
    }

    public static function handle_login_approval_link() {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_User_Security') && WPMM_Plans::allows('device_approval')) return WPMM_Pro_User_Security::handle_login_approval_link();
        return;
    }

    public static function handle_save_device_approval_setting() {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_User_Security') && WPMM_Plans::allows('device_approval')) return WPMM_Pro_User_Security::handle_save_device_approval_setting();
        wp_die(esc_html__('This feature needs the Silent Threads Security Pro add-on and a plan that includes it.', 'silent-threads-security'), '', ['response' => 403, 'back_link' => true]);
    }

    protected static function get_client_ip() {
        if (class_exists('WPMM_Firewall') && method_exists('WPMM_Firewall', 'get_client_ip')) {
            return WPMM_Firewall::get_client_ip();
        }
        return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    }

    public static function suspend_account($user_id, $reason, $allow_self = false) {
        $user_id = (int) $user_id;
        if (!self::is_auto_suspend_enabled()) return false;
        if (!$user_id) return false;

if (!$allow_self && get_current_user_id() === $user_id) return false;

if (get_user_meta($user_id, self::META_SUSPENDED, true)) return false;

        $user = get_userdata($user_id);
        if (!$user) return false;

        update_user_meta($user_id, self::META_SUSPENDED, 1);
        update_user_meta($user_id, self::META_SUSPENDED_REASON, $reason);
        update_user_meta($user_id, self::META_SUSPENDED_AT, current_time('mysql', true));

$sessions = WP_Session_Tokens::get_instance($user_id);
        $sessions->destroy_all();

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('account_auto_suspended', $user->user_login, 'Login automatically suspended - ' . $reason . '. Any active session was also ended immediately. Restore access from User Security if this was a mistake.');
        }
        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('account_auto_suspended', "This site automatically suspended the login for \"{$user->user_login}\" ({$user->user_email}) - {$reason}. If this was a mistake, restore it from User Security.", 'critical');
        }

        return true;
    }

public static function block_suspended_login($user) {
        if (!($user instanceof WP_User)) return $user;
        if (!get_user_meta($user->ID, self::META_SUSPENDED, true)) return $user;

        return new WP_Error('wpmm_account_suspended', __('<strong>Error:</strong> This account has been automatically suspended by Silent Threads Security pending review. Contact another site administrator.', 'silent-threads-security'));
    }

const OPTION_NEW_USER_APPROVAL = 'wpmm_new_user_approval_required';

    public static function is_new_user_approval_enabled() {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_User_Security') && WPMM_Plans::allows('new_user_approval')) return WPMM_Pro_User_Security::is_new_user_approval_enabled();
        return false;
    }

    public static function maybe_quarantine_new_user($user_id) {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_User_Security') && WPMM_Plans::allows('new_user_approval')) return WPMM_Pro_User_Security::maybe_quarantine_new_user($user_id);
        return;
    }

    public static function get_suspended_accounts() {
        $users = get_users(['meta_key' => self::META_SUSPENDED, 'meta_value' => 1]);
        return array_map(function ($u) {
            return [
                'id'       => $u->ID,
                'login'    => $u->user_login,
                'email'    => $u->user_email,
                'reason'   => get_user_meta($u->ID, self::META_SUSPENDED_REASON, true),
                'when'     => get_user_meta($u->ID, self::META_SUSPENDED_AT, true),
            ];
        }, $users);
    }

    public static function handle_restore_suspended_account() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_restore_suspended_account');

        $user_id = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $user = $user_id ? get_userdata($user_id) : null;
        if ($user) {
            delete_user_meta($user_id, self::META_SUSPENDED);
            delete_user_meta($user_id, self::META_SUSPENDED_REASON);
            delete_user_meta($user_id, self::META_SUSPENDED_AT);

            $log_message = 'Login access manually restored by an administrator after review.';

if (!empty($_POST['force_2fa']) && class_exists('WPMM_Two_Factor')) {
                update_user_meta($user_id, WPMM_Two_Factor::META_FORCE_2FA, '1');
                $log_message .= ' Two-factor verification was required for this account\'s next login.';
            }

            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('account_restored', $user->user_login, $log_message);
            }
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=user-security&restored=1'));
        exit;
    }

    public static function handle_save_auto_suspend_setting() {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_User_Security') && WPMM_Plans::allows('auto_suspend_rogue_admins')) return WPMM_Pro_User_Security::handle_save_auto_suspend_setting();
        wp_die(esc_html__('This feature needs the Silent Threads Security Pro add-on and a plan that includes it.', 'silent-threads-security'), '', ['response' => 403, 'back_link' => true]);
    }
}
