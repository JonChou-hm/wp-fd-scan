<?php
if (!defined('ABSPATH')) exit;

class WPMM_Scanner {

    public static function init() {
        add_action('wpmm_weekly_scan_event', function () {
            // Weekly scheduled scans run for every licensed site (free included).
            if (class_exists('WPMM_Plans') && !WPMM_Plans::allows_scheduled_scan()) return;
            self::run_full_scan(get_option('wpmm_default_scan_profile', 'standard'));
            self::send_auto_scan_summary_alert();
        });
        add_action('admin_post_wpmm_scan_now', [__CLASS__, 'handle_scan_now']);
        add_action('admin_post_wpmm_update_finding', [__CLASS__, 'handle_update_finding']);
        add_action('admin_post_wpmm_mark_trusted', [__CLASS__, 'handle_mark_trusted']);
    }

protected static function send_auto_scan_summary_alert() {
        if (!class_exists('WPMM_Notifications')) return;

        $sources = [
            'Malware'          => ['WPMM_Scanner', 'get_findings'],
            'Attack Surface'   => ['WPMM_Attack_Surface', 'get_findings'],
            'Persistence'      => ['WPMM_Persistence_Scanner', 'get_findings'],
            'Database'         => ['WPMM_DB_Scanner', 'get_findings'],
            'Configuration'    => ['WPMM_Configuration_Security', 'get_findings'],
            'Secrets'          => ['WPMM_Secret_Scanner', 'get_findings'],
            'JavaScript/Skimmer' => ['WPMM_JS_Scanner', 'get_findings'],
            'Media/Steganography' => ['WPMM_Steganography_Scanner', 'get_findings'],
        ];

        $critical_count = 0;
        $high_count = 0;
        $lines = [];

        foreach ($sources as $label => $callable) {
            if (!class_exists($callable[0]) || !method_exists($callable[0], $callable[1])) continue;
            $findings = call_user_func([$callable[0], $callable[1]], 'new');
            if (empty($findings)) continue;

            $this_critical = count(array_filter($findings, function ($f) { return ($f['severity'] ?? '') === 'critical'; }));
            $this_high = count(array_filter($findings, function ($f) { return ($f['severity'] ?? '') === 'high'; }));
            $critical_count += $this_critical;
            $high_count += $this_high;

            if ($this_critical > 0 || $this_high > 0) {
                $lines[] = sprintf('%s: %d critical, %d high (of %d new total)', $label, $this_critical, $this_high, count($findings));
            }
        }

        if (empty($lines)) return; 

        $severity = $critical_count > 0 ? 'critical' : 'high';
        $message = sprintf(
            "Automatic weekly scan completed and found new issues requiring attention:\n\n%s\n\nLog in to the Security Dashboard to review and take action.",
            implode("\n", $lines)
        );
        WPMM_Notifications::notify('malware_detected', $message, $severity);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('auto_scan_alert_sent', 'site', sprintf('Automatic scan alert sent: %d critical, %d high severity new finding(s) across all scanners.', $critical_count, $high_count));
        }
    }

    public static function on_activate() {
        self::create_tables();

if (!wp_next_scheduled('wpmm_weekly_scan_event')) {

$interval_key = get_option('wpmm_scan_schedule_interval', 'wpmm_7hours');
            wp_schedule_event(time() + HOUR_IN_SECONDS, $interval_key, 'wpmm_weekly_scan_event');
        }
    }

    public static function on_deactivate() {
        $timestamp = wp_next_scheduled('wpmm_weekly_scan_event');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'wpmm_weekly_scan_event');
        }
    }

public static function set_scan_schedule($interval_key) {
        $allowed = ['wpmm_7hours', 'wpmm_daily', 'wpmm_3days', 'wpmm_weekly'];
        if (!in_array($interval_key, $allowed, true)) return false;

        $timestamp = wp_next_scheduled('wpmm_weekly_scan_event');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'wpmm_weekly_scan_event');
        }
        wp_schedule_event(time() + HOUR_IN_SECONDS, $interval_key, 'wpmm_weekly_scan_event');
        update_option('wpmm_scan_schedule_interval', $interval_key);
        return true;
    }

    public static function get_scan_schedule() {
        return get_option('wpmm_scan_schedule_interval', 'wpmm_7hours');
    }

    public static function create_tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $findings_table = $wpdb->prefix . WPMM_TABLE_FINDINGS;
        $scans_table = $wpdb->prefix . WPMM_TABLE_SCANS;

        $sql1 = "CREATE TABLE $scans_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            started_at DATETIME NOT NULL,
            finished_at DATETIME NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'running',
            files_scanned INT UNSIGNED NOT NULL DEFAULT 0,
            issues_found INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id)
        ) $charset_collate;";

        $sql2 = "CREATE TABLE $findings_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            last_scan_id BIGINT UNSIGNED NULL,
            file_path TEXT NOT NULL,
            severity VARCHAR(20) NOT NULL,
            reason TEXT NOT NULL,
            snippet TEXT NULL,
            matched_text TEXT NULL,
            risk_score INT UNSIGNED NOT NULL DEFAULT 0,
            risk_band VARCHAR(20) NOT NULL DEFAULT '',
            content_hash VARCHAR(64) NULL,
            first_seen DATETIME NOT NULL,
            last_seen DATETIME NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'new',
            PRIMARY KEY (id),
            KEY status_idx (status)
        ) $charset_collate;";

        $trusted_table = $wpdb->prefix . 'wpmm_trusted_findings';
        $sql3 = "CREATE TABLE $trusted_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            file_path TEXT NOT NULL,
            reason TEXT NOT NULL,
            content_hash VARCHAR(64) NOT NULL,
            created_by VARCHAR(60) NOT NULL,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY hash_idx (content_hash)
        ) $charset_collate;";

        dbDelta($sql1);
        dbDelta($sql2);
        dbDelta($sql3);
    }

public static function custom_scan_choices() {
        // The folder picker for Custom scans is provided by the Pro add-on.
        return (array) apply_filters('wpmm_custom_scan_choices', []);
    }

    public static function get_scan_scope($profile, $custom_targets = []) {
        $wp_content = WP_CONTENT_DIR;

        // Deep, Full and Custom scan scopes are provided by the Pro add-on.
        if ($profile !== 'quick' && $profile !== 'standard') {
            $scope = apply_filters('wpmm_scan_scope', null, $profile, (array) $custom_targets);
            if (is_array($scope)) return $scope;
            $profile = 'standard';
        }

        switch ($profile) {
            case 'quick':

return ['dirs' => [$wp_content], 'priority_dirs' => [$wp_content . '/uploads', $wp_content . '/mu-plugins'], 'recent_only_elsewhere_days' => 7, 'include_core' => false, 'include_outside' => false];
            case 'standard':
            default:
                return ['dirs' => [$wp_content], 'priority_dirs' => [$wp_content], 'recent_only_elsewhere_days' => null, 'include_core' => false, 'include_outside' => false];
        }
    }

public static function run_full_scan($profile = 'deep') {
        $results = [];
        $allows = function ($feature) { return class_exists('WPMM_Premium_Gate') && WPMM_Premium_Gate::has_access($feature); };

        if (in_array($profile, ['deep', 'full'], true) && !$allows('scan_deep')) $profile = 'standard';
        $results['malware'] = self::run_scan($profile);

        $scanners = [
            'attack_surface'  => ['WPMM_Attack_Surface', 'scan_attack_surface'],
            'vulnerabilities' => ['WPMM_Vulnerability_Scanner', 'scan_vulnerabilities'],
            'persistence'     => ['WPMM_Persistence_Scanner', 'scan_persistence'],
            'database'        => ['WPMM_DB_Scanner', 'scan_database'],
            'configuration'   => ['WPMM_Configuration_Security', 'scan_configuration'],
            'secrets'         => ['WPMM_Secret_Scanner', 'scan_secrets'],
            'js_malware'      => ['WPMM_JS_Scanner', 'scan_js_skimmer'],
        ];
        $ran = ['malware (' . $profile . ')'];
        foreach ($scanners as $key => [$class, $feature]) {
            if (!class_exists($class) || !$allows($feature)) continue;
            $class::run_scan();
            $results[$key] = true;
            $ran[] = str_replace('_', ' ', $key);
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('full_scan_completed', 'site', 'Full scan ran: ' . implode(', ', $ran) . '.');
        }

        return $results;
    }

    public static function run_scan($profile = 'standard', $custom_targets = []) {
        // Only quick/standard ship in this plugin. Deep/full/custom are added by the
        // Pro add-on through the 'wpmm_scan_scope' filter; without it they fall back here.
        if (!in_array($profile, ['quick', 'standard'], true) && !has_filter('wpmm_scan_scope')) $profile = 'standard';
        if (!class_exists('WPMM_License') || !WPMM_License::is_valid()) {
            return ['ok' => false, 'error' => 'This plugin requires an active license to scan.'];
        }

        global $wpdb;

        $findings_table = $wpdb->prefix . WPMM_TABLE_FINDINGS;
        $scans_table = $wpdb->prefix . WPMM_TABLE_SCANS;

        $scope = self::get_scan_scope($profile, $custom_targets);

        $now = current_time('mysql', true);
        $wpdb->insert($scans_table, [
            'started_at' => $now,
            'status'     => 'running',
        ]);
        $scan_id = $wpdb->insert_id;

        $filesScanned = 0;
        $issuesFound = 0;
        $pluginFunctionsThisScan = [];

        $skip_dirs = ['node_modules', '.git', 'cache', basename(WPMM_PLUGIN_DIR)];

$wp_content_norm = str_replace('\\', '/', defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : ABSPATH . 'wp-content');
        $skip_themes = !get_option('wpmm_scan_themes', true);
        $skip_plugins = !get_option('wpmm_scan_plugins', true);
        $skip_uploads = !get_option('wpmm_scan_uploads', true);

        $scan_dirs = $scope['dirs'];
        if ($scope['include_core']) {
            $scan_dirs[] = rtrim(ABSPATH, '/') . '/wp-admin';
            $scan_dirs[] = rtrim(ABSPATH, '/') . '/wp-includes';
            
            foreach (glob(rtrim(ABSPATH, '/') . '/*.php') as $loose) {
                $scan_dirs[] = $loose;
            }
        }
        if ($scope['include_outside']) {
            $outside = dirname(rtrim(ABSPATH, '/'));
            if (is_dir($outside) && is_readable($outside)) {
                $scan_dirs[] = $outside;
            }
        }

        try {
            foreach ($scan_dirs as $target) {
                $files_iter = is_file($target) ? [new SplFileInfo($target)] : self::walk_directory($target);

                foreach ($files_iter as $file) {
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

$pathname_norm = str_replace('\\', '/', $pathname);
                    if ($skip_themes && strpos($pathname_norm, $wp_content_norm . '/themes/') === 0) continue;
                    if ($skip_plugins && strpos($pathname_norm, $wp_content_norm . '/plugins/') === 0) continue;
                    if ($skip_uploads && strpos($pathname_norm, $wp_content_norm . '/uploads/') === 0) continue;

                    $ext = strtolower($file->getExtension());
                    if (!in_array($ext, ['php', 'phtml', 'php5', 'php7', 'phar'], true)) continue;

                    if ($scope['recent_only_elsewhere_days'] !== null) {
                        $is_in_priority_dir = false;
                        foreach ($scope['priority_dirs'] as $d) {
                            if (strpos($pathname, rtrim($d, '/') . '/') === 0) { $is_in_priority_dir = true; break; }
                        }
                        if (!$is_in_priority_dir) {
                            $age_days = (time() - $file->getMTime()) / DAY_IN_SECONDS;
                            if ($age_days > $scope['recent_only_elsewhere_days']) continue;
                        }
                    }

                    $filesScanned++;
                    $fileFindings = [];

                    $pathCheck = WPMM_Detector::check_suspicious_path($pathname);
                    if ($pathCheck) {
                        $fileFindings[] = ['severity' => $pathCheck[0], 'reason' => $pathCheck[1], 'snippet' => ''];
                    }

                    $content = WPMM_FS::read($pathname);
                    $relativePath = str_replace(ABSPATH, '', $pathname);
                    $is_core = (strpos($relativePath, 'wp-admin' . DIRECTORY_SEPARATOR) === 0
                        || strpos($relativePath, 'wp-includes' . DIRECTORY_SEPARATOR) === 0);

                    if ($content !== false && $content !== '') {
                        $fileFindings = array_merge($fileFindings, WPMM_Detector::scan_content($content, $is_core, true));

if (!$is_core && class_exists('WPMM_Function_Guard') && preg_match('#wp-content/plugins/([^/]+)/#', str_replace('\\', '/', $relativePath), $slug_match)) {
                            $plugin_slug = $slug_match[1];
                            $functions_found = WPMM_Function_Guard::detect_functions_in_content($content);
                            if (!empty($functions_found)) {
                                $baseline_alert = WPMM_Function_Guard::check_against_baseline($plugin_slug, $relativePath, $functions_found);
                                if ($baseline_alert) {
                                    $fileFindings[] = ['severity' => 'high', 'reason' => $baseline_alert, 'snippet' => ''];
                                }
                                $pluginFunctionsThisScan[$plugin_slug] = array_unique(array_merge(
                                    $pluginFunctionsThisScan[$plugin_slug] ?? [], $functions_found
                                ));
                            }
                        }

if (!$is_core) {
                            $fileFindings = array_merge($fileFindings, WPMM_Detector::scan_function_chains($content));

$fileFindings = array_merge($fileFindings, WPMM_Detector::scan_entropy($content));

if (class_exists('WPMM_FuzzyHash') && !empty(WPMM_FuzzyHash::get_signatures())) {
                                $fuzzy_match = WPMM_FuzzyHash::match_against_known_families($content);
                                if ($fuzzy_match) {
                                    $fileFindings[] = [
                                        'severity' => 'critical',
                                        'reason'   => "Fuzzy-hash match: this file is {$fuzzy_match['similarity']}% similar to the known '{$fuzzy_match['family']}' webshell family - likely a modified copy rather than an exact match",
                                        'snippet'  => WPMM_Detector::extract_snippet($content, 0),
                                    ];
                                }
                            }
                        }
                    }

                    $risk = ['score' => 0, 'band' => ''];
                    if (!empty($fileFindings) && $content !== false) {
                        $is_outside_wp = (strpos($pathname, WP_CONTENT_DIR) !== 0 && strpos($pathname, ABSPATH . 'wp-admin') !== 0 && strpos($pathname, ABSPATH . 'wp-includes') !== 0);

$is_high_risk_location = (bool) preg_match('#/wp-content/(tmp|upgrade|languages)/#i', $pathname);

$basename_lower = strtolower(basename($pathname));
                        $is_evasive_filename = (bool) preg_match('/^(\.\d+\.php|.+\.php\.swp|image\.php|.+\.(jpg|png|gif)\.php|index\d\.php|wp-cache\.php|class\.wp\.php|license\.php)$/i', $basename_lower);
                        $is_recent = (time() - $file->getMTime()) < (7 * DAY_IN_SECONDS);

$is_mtime_anomaly = self::is_mtime_anomalous($pathname);
                        $has_known_match = (bool) array_filter($fileFindings, function ($f) { return $f['severity'] === 'critical' && empty($f['report_only']); });
                        $risk = WPMM_Detector::compute_risk_score($content, [
                            'outside_wp_dir'      => $is_outside_wp,
                            'recently_created'    => $is_recent,
                            'mtime_anomaly'        => $is_mtime_anomaly,
                            'high_risk_location'  => $is_high_risk_location,
                            'evasive_filename'    => $is_evasive_filename,
                            'known_malware_match' => $has_known_match,
                        ]);
                    }

                    foreach ($fileFindings as $f) {
                        $issuesFound++;
                        self::upsert_finding($scan_id, $relativePath, $f['severity'], $f['reason'], $f['snippet'], $f['matched'] ?? '', $risk['score'], $risk['band'], $content !== false ? hash('sha256', $content) : '');

                        if ($f['severity'] === 'critical' && empty($f['report_only']) && class_exists('WPMM_Notifications')) {
                            WPMM_Notifications::notify('malware_detected', "$relativePath - {$f['reason']}", 'critical');
                        }
                    }

if (count($fileFindings) >= 2) {
                        $all_reasons = array_column($fileFindings, 'reason');
                        $attack_types = WPMM_Detector::classify_attack_type($all_reasons);
                        $confidence = WPMM_Detector::cross_engine_confidence($all_reasons);

                        if (!empty($attack_types) || $confidence['level'] >= 2) {
                            $verdict = !empty($attack_types)
                                ? 'Likely: ' . implode(' / ', $attack_types) . '. Confidence: ' . $confidence['label']
                                : 'Confidence: ' . $confidence['label'] . ' (multiple detection methods agree, but doesn\'t match a specific named pattern)';
                            $issuesFound++;
                            self::upsert_finding($scan_id, $relativePath, 'critical', "Overall assessment - $verdict", '', '', $risk['score'], $risk['band'], $content !== false ? hash('sha256', $content) : '');
                        }
                    }
                }
            }

$wpdb->query($wpdb->prepare(
                "UPDATE $findings_table SET status = 'resolved'
                 WHERE (last_scan_id IS NULL OR last_scan_id != %d) AND status NOT IN ('resolved', 'ignored')",
                $scan_id
            ));

            $wpdb->update($scans_table, [
                'finished_at'   => current_time('mysql', true),
                'status'        => 'completed',
                'files_scanned' => $filesScanned,
                'issues_found'  => $issuesFound,
            ], ['id' => $scan_id]);

        } catch (Exception $e) {
            $wpdb->update($scans_table, [
                'finished_at' => current_time('mysql', true),
                'status'      => 'error',
            ], ['id' => $scan_id]);
        }

        update_option('wpmm_last_scan_time', current_time('mysql', true));

        if (class_exists('WPMM_Function_Guard')) {
            foreach ($pluginFunctionsThisScan as $slug => $functions) {
                WPMM_Function_Guard::update_baseline($slug, $functions);
            }
        }

        return ['files_scanned' => $filesScanned, 'issues_found' => $issuesFound, 'scan_id' => $scan_id];
    }

    protected static function walk_directory($dir) {
        if (!is_dir($dir)) return [];
        try {
            return new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
        } catch (Exception $e) {
            return [];
        }
    }

protected static function is_mtime_anomalous($pathname) {
        $dir = dirname($pathname);
        $file_mtime = @filemtime($pathname);
        if (!$file_mtime) return false;

        $sibling_mtimes = [];
        $handle = @opendir($dir);
        if (!$handle) return false;
        while (($entry = readdir($handle)) !== false) {
            if ($entry === '.' || $entry === '..') continue;
            $entry_path = $dir . DIRECTORY_SEPARATOR . $entry;
            if ($entry_path === $pathname || !is_file($entry_path)) continue;
            $mtime = @filemtime($entry_path);
            if ($mtime) $sibling_mtimes[] = $mtime;
        }
        closedir($handle);

if (count($sibling_mtimes) < 5) return false;

        sort($sibling_mtimes);
        $median = $sibling_mtimes[(int) floor(count($sibling_mtimes) / 2)];

$ninety_days = 90 * DAY_IN_SECONDS;
        $thirty_days = 30 * DAY_IN_SECONDS;
        return ($file_mtime - $median) > $ninety_days && (time() - $median) > $thirty_days;
    }

    protected static function upsert_finding($scan_id, $file_path, $severity, $reason, $snippet, $matched_text = '', $risk_score = 0, $risk_band = '', $content_hash = '') {
        global $wpdb;
        $table = $wpdb->prefix . WPMM_TABLE_FINDINGS;
        $now = current_time('mysql', true);
        $snippet = function_exists('mb_substr') ? mb_substr($snippet, 0, 250) : substr($snippet, 0, 250);
        $matched_text = function_exists('mb_substr') ? mb_substr($matched_text, 0, 500) : substr($matched_text, 0, 500);

$status = 'new';
        if ($content_hash && self::is_trusted($file_path, $reason, $content_hash)) {
            $status = 'trusted';
        }

        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status FROM $table WHERE file_path = %s AND reason = %s",
            $file_path, $reason
        ));

        if ($existing) {
            $newStatus = ($existing->status === 'resolved') ? $status : $existing->status;
            if ($existing->status === 'trusted' && $status !== 'trusted') {
                
                $newStatus = $status;
            }
            $wpdb->update($table, [
                'last_scan_id' => $scan_id,
                'severity'     => $severity,
                'snippet'      => $snippet,
                'matched_text' => $matched_text,
                'risk_score'   => $risk_score,
                'risk_band'    => $risk_band,
                'content_hash' => $content_hash,
                'last_seen'    => $now,
                'status'       => $newStatus,
            ], ['id' => $existing->id]);
        } else {
            $wpdb->insert($table, [
                'last_scan_id' => $scan_id,
                'file_path'    => $file_path,
                'severity'     => $severity,
                'reason'       => $reason,
                'snippet'      => $snippet,
                'matched_text' => $matched_text,
                'risk_score'   => $risk_score,
                'risk_band'    => $risk_band,
                'content_hash' => $content_hash,
                'first_seen'   => $now,
                'last_seen'    => $now,
                'status'       => $status,
            ]);
        }
    }

public static function is_trusted($file_path, $reason, $content_hash) {
        global $wpdb;
        $table = $wpdb->prefix . 'wpmm_trusted_findings';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $table WHERE file_path = %s AND reason = %s AND content_hash = %s AND (expires_at IS NULL OR expires_at > %s)",
            $file_path, $reason, $content_hash, current_time('mysql', true)
        ));
        return (bool) $row;
    }

    public static function mark_trusted($finding_id, $duration = '30days') {
        global $wpdb;
        $table = $wpdb->prefix . WPMM_TABLE_FINDINGS;
        $finding = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $finding_id), ARRAY_A);
        if (!$finding || empty($finding['content_hash'])) {
            return ['ok' => false, 'error' => 'This finding has no content hash recorded (from before this feature existed) - re-scan first, then try again.'];
        }

        $expires_at = null;
        if ($duration === '7days') $expires_at = gmdate('Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS);
        elseif ($duration === '30days') $expires_at = gmdate('Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS);

$user = wp_get_current_user();
        $wpdb->insert($wpdb->prefix . 'wpmm_trusted_findings', [
            'file_path'    => $finding['file_path'],
            'reason'       => $finding['reason'],
            'content_hash' => $finding['content_hash'],
            'created_by'   => $user && $user->exists() ? $user->user_login : 'system',
            'created_at'   => current_time('mysql', true),
            'expires_at'   => $expires_at,
        ]);

        $wpdb->update($table, ['status' => 'trusted'], ['id' => $finding_id]);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('finding_marked_trusted', $finding['file_path'],
                "Marked as trusted ($duration): {$finding['reason']}");
        }

        return ['ok' => true];
    }

    public static function get_findings($status = null) {
        global $wpdb;
        $table = $wpdb->prefix . WPMM_TABLE_FINDINGS;

        if ($status) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE status = %s ORDER BY (severity='critical') DESC, last_seen DESC",
                $status
            ), ARRAY_A);
        }
        return $wpdb->get_results(
            "SELECT * FROM $table ORDER BY (status='resolved'), (severity='critical') DESC, last_seen DESC",
            ARRAY_A
        );
    }

    public static function get_summary() {
        global $wpdb;
        $table = $wpdb->prefix . WPMM_TABLE_FINDINGS;
        $scans_table = $wpdb->prefix . WPMM_TABLE_SCANS;

        $active = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status IN ('new','reviewed')");
        $critical = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status IN ('new','reviewed') AND severity = 'critical'");

        $last_scan = get_option('wpmm_last_scan_time', null);
        $last_scan_id = (int) $wpdb->get_var("SELECT id FROM $scans_table ORDER BY id DESC LIMIT 1");

        return [
            'site_url'        => home_url(),
            'last_scan'       => $last_scan,
            'last_scan_id'    => $last_scan_id ?: null,
            'active_issues'   => $active,
            'critical_issues' => $critical,
        ];
    }

    public static function update_finding_status($id, $status) {
        global $wpdb;
        $allowed = ['new', 'reviewed', 'ignored', 'resolved'];
        if (!in_array($status, $allowed, true)) return false;

        $table = $wpdb->prefix . WPMM_TABLE_FINDINGS;
        return $wpdb->update($table, ['status' => $status], ['id' => (int) $id]);
    }

    public static function handle_scan_now() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'silent-threads-security'));
        }
        check_admin_referer('wpmm_scan_now');
        $profile = isset($_POST['profile']) ? sanitize_key($_POST['profile']) : get_option('wpmm_default_scan_profile', 'standard');
        if (!in_array($profile, ['quick', 'standard', 'deep', 'full', 'custom'], true)) $profile = 'standard';
        $targets = $profile === 'custom' ? array_map('sanitize_text_field', (array) wp_unslash($_POST['custom_targets'] ?? [])) : [];
        self::run_scan($profile, $targets);
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&scanned=1'));
        exit;
    }

    public static function handle_update_finding() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'silent-threads-security'));
        }
        check_admin_referer('wpmm_update_finding');

        $id = isset($_POST['finding_id']) ? (int) $_POST['finding_id'] : 0;
        $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';

        if ($id && $status) {
            self::update_finding_status($id, $status);
        }

        $redirect_base = !empty($_POST['redirect_base']) ? esc_url_raw(wp_unslash($_POST['redirect_base'])) : admin_url('admin.php?page=wpmm-findings');
        wp_safe_redirect($redirect_base);
        exit;
    }

    public static function handle_mark_trusted() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'silent-threads-security'));
        }
        check_admin_referer('wpmm_mark_trusted');

        $id = isset($_POST['finding_id']) ? (int) $_POST['finding_id'] : 0;
        $duration = isset($_POST['duration']) ? sanitize_key($_POST['duration']) : '30days';
        $result = $id ? self::mark_trusted($id, $duration) : ['ok' => false, 'error' => 'Missing finding.'];

        $redirect = !empty($_POST['redirect_base']) ? esc_url_raw(wp_unslash($_POST['redirect_base'])) : admin_url('admin.php?page=wpmm-findings');
        $redirect = $result['ok'] ? add_query_arg('trusted', '1', $redirect) : add_query_arg('wpmm_error', rawurlencode($result['error']), $redirect);
        wp_safe_redirect($redirect);
        exit;
    }
}
