<?php
if (!defined('ABSPATH')) exit;

class WPMM_Hardening {

    const OPTION_PREFIX = 'wpmm_harden_';

    public static function init() {
        
        add_action('init', [__CLASS__, 'apply_runtime_hardening'], 5);
        self::enforce_file_based_hardening();
        add_action('_core_updated_successfully', [__CLASS__, 'enforce_file_based_hardening']);
        add_action('admin_post_wpmm_apply_hardening', [__CLASS__, 'handle_apply_fix']);
        add_action('admin_post_wpmm_allow_install_temporarily', [__CLASS__, 'handle_allow_install_temporarily']);
        add_action('admin_post_wpmm_revoke_install_override', [__CLASS__, 'handle_revoke_install_override']);

}


    const OPTION_PRIVATE_LOG_NAME = 'wpmm_private_debug_log_name';

    public static function version_disclosure_files() {
        return ['readme.html', 'license.txt'];
    }

    public static function remove_version_disclosure_files() {
        $failed = [];
        foreach (self::version_disclosure_files() as $file) {
            $path = ABSPATH . $file;
            if (is_file($path)) { wp_delete_file($path); if (file_exists($path)) $failed[] = $file; }
        }
        if ($failed) {
            return ['ok' => false, 'error' => 'Could not remove ' . implode(', ', $failed) . ' (file permissions). Ask your host to allow WordPress to delete files in the site root, or delete them manually.'];
        }
        return ['ok' => true];
    }

    public static function private_debug_log_path() {
        $name = get_option(self::OPTION_PRIVATE_LOG_NAME);
        if (!$name) {
            $name = 'debug-' . bin2hex(random_bytes(12)) . '.log';
            update_option(self::OPTION_PRIVATE_LOG_NAME, $name, false);
        }
        $uploads = wp_upload_dir();
        $base = (is_array($uploads) && empty($uploads['error']) && !empty($uploads['basedir'])) ? $uploads['basedir'] : WP_CONTENT_DIR;
        $dir = $base . '/silent-threads-security/private-logs';
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
            WPMM_FS::write($dir . '/index.php', "<?php // Silence is golden.\n");
            WPMM_FS::write($dir . '/.htaccess', "Require all denied\n");
        }
        return $dir . '/' . $name;
    }

    public static function debug_log_uses_public_default() {
        if (!defined('WP_DEBUG_LOG') || !WP_DEBUG_LOG) return false;
        if (is_string(WP_DEBUG_LOG) && !in_array(strtolower(WP_DEBUG_LOG), ['1', 'true'], true)) {
            return wp_normalize_path(WP_DEBUG_LOG) === wp_normalize_path(WP_CONTENT_DIR . '/debug.log');
        }
        return true;
    }

    public static function relocate_public_debug_log() {
        $public = WP_CONTENT_DIR . '/debug.log';
        if (!is_file($public)) return ['ok' => true];
        $private = self::private_debug_log_path();
        $contents = WPMM_FS::read($public);
        if ($contents === false) return ['ok' => false, 'error' => 'Could not read wp-content/debug.log (file permissions).'];
        if ($contents !== '') {
            $existing = is_file($private) ? (WPMM_FS::read($private) ?: '') : '';
            if (WPMM_FS::write($private, $existing . $contents) === false) {
                return ['ok' => false, 'error' => 'Could not write the private log file in wp-content/wpmm-private-logs (file permissions).'];
            }
        }
        wp_delete_file($public);
        if (file_exists($public)) return ['ok' => false, 'error' => 'Could not remove the public wp-content/debug.log (file permissions).'];
        return ['ok' => true];
    }

    public static function enforce_file_based_hardening() {
        if (self::is_enabled('block_debug_log_access')) {
            // Move any existing public debug.log out of reach and deny direct web access.
            // We intentionally do NOT call ini_set('error_log', ...) on every request:
            // changing a global PHP setting site-wide is discouraged, and relocating plus
            // blocking the file achieves the goal (the public debug.log is not readable).
            if (is_file(WP_CONTENT_DIR . '/debug.log')) self::relocate_public_debug_log();
        }
        if (self::is_enabled('remove_readme_license_files')) {
            foreach (self::version_disclosure_files() as $file) {
                if (is_file(ABSPATH . $file)) { self::remove_version_disclosure_files(); break; }
            }
        }
    }

    public static function get_checks() {
        return [
            'disable_xmlrpc' => [
                'label'       => 'Disable XML-RPC',
                'description' => 'XML-RPC is rarely needed today and is a common target for brute-force and DDoS amplification attacks.',
                'can_auto_fix' => true,
            ],
            'disable_xmlrpc_pingback' => [
                'label'       => 'Disable XML-RPC Pingback Only',
                'description' => "Removes just the pingback.ping method (and the X-Pingback response header that advertises it) while leaving the rest of XML-RPC working - specifically closes the well-known DDoS-amplification/SSRF vector where an attacker calls pingback.ping with a third-party target URL and this site sends the outbound request on their behalf. Use this instead of disabling XML-RPC entirely if something else on this site (Jetpack, a mobile app) still needs it.",
                'can_auto_fix' => true,
            ],
            'disable_file_editor' => [
                'label'       => 'Disable File Editor',
                'description' => 'Prevents editing theme/plugin files from wp-admin - a common step attackers take after gaining admin access.',
                'can_auto_fix' => true,
            ],
            'disable_plugin_theme_install' => [
                'label'       => 'Disable New Plugin/Theme Installation',
                'description' => 'Removes the ability to install or upload NEW plugins/themes from wp-admin entirely (existing ones can still be activated/deactivated/updated) - this is exactly the step an attacker takes right after gaining admin access to plant a malicious plugin or theme. Turn this off temporarily whenever you need to install something new.',
                'can_auto_fix' => true,
            ],
            'protect_wp_config' => [
                'label'       => 'Protect wp-config.php',
                'description' => 'Blocks direct web access to wp-config.php, which contains your database credentials and secret keys.',
                'can_auto_fix' => true,
            ],
            'disable_uploads_php' => [
                'label'       => 'Disable PHP Execution in Uploads',
                'description' => "Stops any PHP file from running inside wp-content/uploads/ - the most common location for planted backdoors.",
                'can_auto_fix' => true,
            ],
            'hide_version' => [
                'label'       => 'Hide WordPress Version',
                'description' => 'Removes the WordPress version number from your site\'s HTML source, making it harder to target known vulnerabilities.',
                'can_auto_fix' => true,
            ],
            'disable_user_enumeration' => [
                'label'       => 'Disable User Enumeration',
                'description' => 'Stops attackers from discovering valid usernames via ?author=1 style URLs or the REST API users list.',
                'can_auto_fix' => true,
            ],
            'protect_rest_api' => [
                'label'       => 'Protect REST API',
                'description' => 'Requires authentication to list user accounts via the REST API, without disabling the REST API itself (which many plugins rely on).',
                'can_auto_fix' => true,
            ],
            'block_sensitive_file_exposure' => [
                'label'       => 'Block Sensitive File Exposure',
                'description' => 'Blocks direct requests for files that commonly leak sensitive information if left exposed - .env, .git/config, composer.json/lock, wp-config.php.bak-style backup files, and similar. WordPress core never legitimately serves these itself.',
                'can_auto_fix' => true,
            ],
            'block_debug_log_access' => [
                'label'       => 'Block Public Debug Log Access',
                'description' => "When WP_DEBUG_LOG is enabled, WordPress writes every PHP warning, notice, and error - including file paths, database details, and sometimes plugin-specific secrets - to a plain-text file at wp-content/debug.log, at a predictable, guessable URL. This moves the log to a randomly-named private file (wp-content/wpmm-private-logs/) and keeps it there on every request, so nothing is ever served at the guessable URL - on any web server, without turning debug logging itself off.",
                'can_auto_fix' => true,
            ],
            'remove_readme_license_files' => [
                'label'       => 'Block WordPress readme.html / license.txt',
                'description' => "WordPress ships readme.html and license.txt at the site root by default, and readme.html states the exact installed WordPress version in plain text - a direct, unauthenticated way for an attacker to identify version-specific vulnerabilities, even with the 'Hide WordPress Version' check enabled elsewhere. Removes both files (they contain nothing WordPress needs to run) and removes them again automatically after every WordPress update, which restores them. Works on any web server.",
                'can_auto_fix' => true,
            ],
            'lockdown_new_registrations' => [
                'label'       => 'Lock Down New User Registration',
                'description' => 'Sends an immediate alert for EVERY newly-created account regardless of role (not just administrators), and can optionally disable public self-registration entirely if this site does not need it.',
                'can_auto_fix' => true,
            ],
            'disable_directory_listing' => [
                'label'       => 'Disable Directory Listing',
                'description' => "Prevents visitors from browsing a folder's file list when it has no index file.",
                'can_auto_fix' => true,
            ],
            'secure_cookies' => [
                'label'       => 'Secure Admin Cookies',
                'description' => 'Marks login cookies as HTTPS-only, so they can never be sent over an unencrypted connection.',
                'can_auto_fix' => null, 
            ],
            'force_https' => [
                'label'       => 'Force HTTPS',
                'description' => 'Requires wp-admin and login to always use HTTPS.',
                'can_auto_fix' => null, 
            ],
        ];
    }

    public static function is_enabled($key) {
        return (bool) get_option(self::OPTION_PREFIX . $key, false);
    }

const OPTION_INSTALL_OVERRIDE_UNTIL = 'wpmm_install_override_until';

public static function is_install_temporarily_allowed() {
        $until = (int) get_option(self::OPTION_INSTALL_OVERRIDE_UNTIL, 0);
        return $until > time();
    }

    public static function get_install_override_until() {
        $until = (int) get_option(self::OPTION_INSTALL_OVERRIDE_UNTIL, 0);
        return $until > time() ? $until : null;
    }

    public static function handle_allow_install_temporarily() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_allow_install_temporarily');

        $minutes = isset($_POST['minutes']) ? max(5, min(180, (int) $_POST['minutes'])) : 30;
        update_option(self::OPTION_INSTALL_OVERRIDE_UNTIL, time() + ($minutes * MINUTE_IN_SECONDS));

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('install_temporarily_allowed', 'site', "Plugin/theme installation temporarily allowed for {$minutes} minutes.");
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-hardening&install_override_set=1'));
        exit;
    }

    public static function handle_revoke_install_override() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_revoke_install_override');

        delete_option(self::OPTION_INSTALL_OVERRIDE_UNTIL);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('install_override_revoked', 'site', 'The temporary plugin/theme installation window was ended early.');
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-hardening&install_override_revoked=1'));
        exit;
    }

    public static function site_has_https() {
        return is_ssl() || strpos(home_url(), 'https://') === 0;
    }

public static function can_auto_fix($key) {
        $checks = self::get_checks();
        if (!isset($checks[$key])) return false;
        if ($checks[$key]['can_auto_fix'] !== null) return $checks[$key]['can_auto_fix'];
        
        return self::site_has_https();
    }

    public static function get_score() {
        $checks = self::get_checks();
        $on = 0;
        foreach ($checks as $key => $meta) {
            if (self::is_enabled($key)) $on++;
        }
        $result = ['on' => $on, 'total' => count($checks), 'percent' => round(($on / max(1, count($checks))) * 100)];

        $previous = get_option('wpmm_hardening_last_score', null);
        if ($previous !== null && $result['percent'] < $previous && class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('security_score_dropped', "Hardening score dropped from {$previous}% to {$result['percent']}%", 'medium');
        }
        update_option('wpmm_hardening_last_score', $result['percent']);

        return $result;
    }

public static function apply_runtime_hardening() {
        if (self::is_enabled('disable_xmlrpc')) {
            add_filter('xmlrpc_enabled', '__return_false');

if (strpos(isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '', 'xmlrpc.php') !== false) {
                status_header(403);
                nocache_headers();
                wp_die('XML-RPC services are disabled on this site.', 'Forbidden', ['response' => 403]);
            }
        }

        if (self::is_enabled('disable_xmlrpc_pingback')) {
            add_filter('xmlrpc_methods', function ($methods) {
                unset($methods['pingback.ping'], $methods['pingback.extensions.getPingbacks']);
                return $methods;
            });
            add_filter('wp_headers', function ($headers) {
                unset($headers['X-Pingback']);
                return $headers;
            });
            remove_action('do_pingbacks', 'do_all_pings');
        }

        if (self::is_enabled('disable_file_editor')) {
            add_filter('user_has_cap', function ($allcaps) {
                unset($allcaps['edit_themes'], $allcaps['edit_plugins'], $allcaps['edit_files']);
                return $allcaps;
            });
        }

        if (self::is_enabled('disable_plugin_theme_install') && !self::is_install_temporarily_allowed()) {
            add_filter('user_has_cap', function ($allcaps) {

unset($allcaps['install_plugins'], $allcaps['install_themes'], $allcaps['upload_plugins'], $allcaps['upload_themes']);
                return $allcaps;
            });
        }

        if (self::is_enabled('hide_version')) {
            remove_action('wp_head', 'wp_generator');
            add_filter('the_generator', '__return_empty_string');

if (!is_admin()) {
                add_filter('style_loader_src', [__CLASS__, 'strip_version_query'], 9999, 2);
                add_filter('script_loader_src', [__CLASS__, 'strip_version_query'], 9999, 2);
            }
        }

        if (self::is_enabled('disable_user_enumeration')) {
            add_action('template_redirect', function () {
                if (isset($_GET['author']) && !is_admin()) {
                    wp_die('Not Found', 'Not Found', ['response' => 404]);
                }
            });
        }

        if (self::is_enabled('protect_rest_api')) {
            add_filter('rest_endpoints', function ($endpoints) {
                foreach (['/wp/v2/users', '/wp/v2/users/(?P<id>[\d]+)'] as $route) {
                    if (isset($endpoints[$route]) && is_array($endpoints[$route])) {
                        foreach ($endpoints[$route] as &$handler) {

if (!is_array($handler)) continue;
                            $handler['permission_callback'] = function () {
                                return current_user_can('list_users');
                            };
                        }
                        unset($handler);
                    }
                }
                return $endpoints;
            });
            // WordPress 7.2+: the core/users-query ability (REST /wp-abilities/v1/..., MCP, AI clients) lists user
            // names and slugs to any logged-in user. With this hardening on it needs list_users too, like the
            // routes above. The ability's own permission check still runs as well.
            add_filter('wp_register_ability_args', function ($args, $name) {
                if ($name !== 'core/users-query' || !is_array($args)) return $args;
                $original = $args['permission_callback'] ?? null;
                $args['permission_callback'] = function ($input = []) use ($original) {
                    if (!current_user_can('list_users')) return false;
                    return is_callable($original) ? call_user_func($original, $input) : true;
                };
                return $args;
            }, 10, 2);
        }

        if (self::is_enabled('secure_cookies') && self::site_has_https()) {
            add_filter('secure_auth_cookie', '__return_true');
            add_filter('secure_logged_in_cookie', '__return_true');
        }

        if (self::is_enabled('lockdown_new_registrations')) {
            add_action('user_register', [__CLASS__, 'alert_on_any_new_registration']);
            if (get_option('wpmm_disable_public_registration', false)) {
                add_filter('option_users_can_register', '__return_zero');
            }
        }
    }

public static function alert_on_any_new_registration($user_id) {
        $user = get_userdata($user_id);
        if (!$user) return;

if (in_array('administrator', (array) $user->roles, true)) return;

        $message = "A new user account was created: \"{$user->user_login}\" (role: " . implode(', ', $user->roles ?: ['none']) . ", email: {$user->user_email}). This alert fires for every new account on this site, not just administrators.";
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('new_user_registered', $user->user_login, $message);
        }
        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('admin_user_created', $message, 'medium');
        }
    }

    public static function strip_version_query($src, $handle = '') {

if (strpos($handle, 'wpmm-') === 0) {
            return $src;
        }
        if (strpos($src, 'ver=')) {
            $src = remove_query_arg('ver', $src);
        }
        return $src;
    }

public static function apply_fix($key) {
        if (!self::can_auto_fix($key)) {
            return ['ok' => false, 'error' => 'This fix requires a manual step first (see the notes on this page).'];
        }

        switch ($key) {
            case 'protect_wp_config':
                $result = self::write_htaccess_rule(ABSPATH, self::wp_config_htaccess_rule());
                if (!$result['ok']) return $result;
                break;

            case 'disable_uploads_php':
                $wpmm_up = wp_upload_dir(); $uploads_dir = (is_array($wpmm_up) && !empty($wpmm_up['basedir'])) ? $wpmm_up['basedir'] : WP_CONTENT_DIR . '/uploads';
                if (!is_dir($uploads_dir)) wp_mkdir_p($uploads_dir);
                $result = self::write_htaccess_rule($uploads_dir, self::disable_php_htaccess_rule());
                if (!$result['ok']) return $result;
                break;

            case 'disable_directory_listing':
                $result = self::write_htaccess_rule(ABSPATH, "\n# Silent Threads Security - disable directory listing\nOptions -Indexes\n");
                if (!$result['ok']) return $result;
                break;

            case 'block_sensitive_file_exposure':

$result = self::write_htaccess_rule(ABSPATH, "\n# Silent Threads Security - block sensitive file exposure\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule ^(\\.env|\\.git/|composer\\.(json|lock)|package(-lock)?\\.json|wp-config\\.php\\.(bak|save|swp|old|orig|txt)|\\.htpasswd|\\.htaccess\\.(bak|save|old)|\\.DS_Store|error_log|debug\\.log) - [F,L]\n</IfModule>\n");
                if (!$result['ok']) return $result;
                break;

            case 'block_debug_log_access':
                $moved = self::relocate_public_debug_log();
                if (!$moved['ok']) return $moved;
                self::write_htaccess_rule(ABSPATH, "\n# Silent Threads Security - block public debug.log access\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule ^wp-content/debug\\.log$ - [F,L]\n</IfModule>\n");
                break;

            case 'remove_readme_license_files':
                $removed = self::remove_version_disclosure_files();
                if (!$removed['ok']) {
                    $fallback = self::write_htaccess_rule(ABSPATH, "\n# Silent Threads Security - block readme.html and license.txt\n<FilesMatch \"^(readme\\.html|license\\.txt)$\">\n" . self::deny_all_directives() . "</FilesMatch>\n");
                    if (!$fallback['ok']) return ['ok' => false, 'error' => $removed['error'] . ' The .htaccess fallback also failed: ' . $fallback['error']];
                }
                break;
        }

        update_option(self::OPTION_PREFIX . $key, true);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('hardening_applied', $key, 'Hardening check enabled: ' . $key);
        }

        return ['ok' => true];
    }

    // "Deny everyone" that works on every Apache: 2.4 reads Require (mod_authz_core); 2.2 reads
    // Order/Deny. Apache skips the contents of an <IfModule> whose module is absent, so neither
    // line can be an "invalid command" (which would return HTTP 500 for the whole folder).
    protected static function deny_all_directives() {
        return "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
    }

    protected static function wp_config_htaccess_rule() {
        return "\n# Silent Threads Security - protect wp-config.php\n<Files wp-config.php>\n" . self::deny_all_directives() . "</Files>\n";
    }

    protected static function disable_php_htaccess_rule() {
        return "\n# Silent Threads Security - disable PHP execution in this folder\n<FilesMatch \"\\.(php|phtml|phar)\$\">\n" . self::deny_all_directives() . "</FilesMatch>\n";
    }

    // A URL inside $dir, used to check the folder still answers after a rule is added. Null if unknown.
    protected static function probe_url_for_dir($dir) {
        $dir = wp_normalize_path(untrailingslashit($dir));
        if ($dir === wp_normalize_path(untrailingslashit(ABSPATH))) return trailingslashit(site_url()) . 'wpmm-htaccess-check.txt';
        $up = wp_upload_dir(null, false);
        if (!empty($up['basedir']) && $dir === wp_normalize_path(untrailingslashit($up['basedir']))) return trailingslashit($up['baseurl']) . 'wpmm-htaccess-check.txt';
        return null;
    }

    // HTTP status of a loopback request, or 0 if the check could not run (loopback blocked, timeout).
    protected static function probe_status($url) {
        if (!$url) return 0;
        $res = wp_remote_get(add_query_arg('wpmm', wp_rand(), $url), ['timeout' => 8, 'redirection' => 0, 'sslverify' => false, 'blocking' => true]);
        return is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
    }

protected static function write_htaccess_rule($dir, $rule_block) {
        $server_software = strtolower(isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : '');
        $is_nginx = strpos($server_software, 'nginx') !== false;
        $is_litespeed_no_apache_compat = strpos($server_software, 'litespeed') !== false && !function_exists('apache_get_modules');

        if ($is_nginx) {
            return ['ok' => false, 'error' => 'This server runs Nginx, which never reads .htaccess files - Apache-style rules have no effect here regardless of whether the file is written. Add the equivalent rule directly to your Nginx server block instead - see the snippet on this page.'];
        }

        $htaccess_path = rtrim($dir, '/') . '/.htaccess';
        $marker = '# Silent Threads Security';

        $existing = is_file($htaccess_path) ? (WPMM_FS::read($htaccess_path) ?: '') : '';
        if ($existing !== false && strpos($existing, trim($rule_block)) !== false) {
            return ['ok' => true]; 
        }

        if ($existing === false) $existing = '';

        if (!wp_is_writable($dir) && !is_file($htaccess_path)) {
            return ['ok' => false, 'error' => "Could not write to $htaccess_path (directory is not writable). Add the rule manually - see the snippet on this page."];
        }
        if (is_file($htaccess_path) && !wp_is_writable($htaccess_path)) {
            return ['ok' => false, 'error' => "$htaccess_path exists but is not writable. Add the rule manually - see the snippet on this page."];
        }

        $new_content = $existing . $rule_block;
        $had_file = is_file($htaccess_path);

        // Safety net: note how the folder answers now, so a rule the server rejects can be undone.
        $probe = self::probe_url_for_dir($dir);
        $status_before = self::probe_status($probe);

add_filter('wpmm_file_guard_allow_write', '__return_true');
        $write_result = WPMM_FS::write($htaccess_path, $new_content);
        remove_filter('wpmm_file_guard_allow_write', '__return_true');

        if ($write_result === false) {
            return ['ok' => false, 'error' => "Could not write to $htaccess_path."];
        }

        // Some servers reject .htaccess directives they don't allow (for example "Options" when
        // AllowOverride excludes it) and then answer HTTP 500 for the whole folder, which would take
        // the site down. If the folder answered before and now returns 500, restore the old file.
        if ($status_before && $status_before !== 500 && self::probe_status($probe) === 500) {
            add_filter('wpmm_file_guard_allow_write', '__return_true');
            if ($had_file) WPMM_FS::write($htaccess_path, $existing);
            else wp_delete_file($htaccess_path);
            remove_filter('wpmm_file_guard_allow_write', '__return_true');
            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('hardening_htaccess_rolled_back', $htaccess_path, 'The web server returned HTTP 500 after a .htaccess rule was added, so the rule was removed automatically.');
            }
            return ['ok' => false, 'error' => 'Your web server rejected this .htaccess rule (it answered HTTP 500 after it was added), so it was removed again automatically and the site is unaffected. Your host may not allow this setting in .htaccess; ask them to apply it in the server configuration, or use the manual snippet on this page.'];
        }

        if ($is_litespeed_no_apache_compat) {
            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('hardening_htaccess_litespeed_note', $htaccess_path, 'A .htaccess rule was written, but this server reports LiteSpeed without Apache-compatibility mode - confirm the rule takes effect (some LiteSpeed configurations require it enabled, or the rule added directly to the LiteSpeed config instead).');
            }
        }

        return ['ok' => true];
    }

    public static function handle_apply_fix() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_apply_hardening');

        $key = isset($_POST['check_key']) ? sanitize_key($_POST['check_key']) : '';
        $checks = self::get_checks();

        if (!isset($checks[$key])) {
            wp_safe_redirect(admin_url('admin.php?page=wpmm-hardening'));
            exit;
        }

        $result = self::apply_fix($key);

        $redirect = admin_url('admin.php?page=wpmm-hardening');
        $redirect = $result['ok'] ? add_query_arg('fixed', $key, $redirect) : add_query_arg('wpmm_error', rawurlencode($result['error']), $redirect);
        wp_safe_redirect($redirect);
        exit;
    }
}
