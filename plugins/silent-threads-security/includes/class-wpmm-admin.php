<?php
if (!defined('ABSPATH')) exit;

class WPMM_Admin {

    /**
     * Shown in place of a screen/action whose code ships in the Pro add-on.
     * Renders the upgrade card, or stops an admin-post request cleanly.
     */
    /**
     * An inline Pro section on a free screen. Shows the Pro add-on's section when this site's
     * licence includes the feature; otherwise a compact locked row (so an unlicensed site never
     * sees working-looking controls). Display only: the section's own save handler keeps every
     * licence and capability check it already had.
     */
    protected static function pro_section($feature, $method) {
        if (class_exists('WPMM_Pro_Admin') && method_exists('WPMM_Pro_Admin', $method) && class_exists('WPMM_Plans') && WPMM_Plans::allows($feature)) {
            call_user_func(['WPMM_Pro_Admin', $method]);
            return;
        }
        self::render_locked_inline($feature);
    }

    protected static function render_locked_inline($feature) {
        $name = class_exists('WPMM_Plans') ? WPMM_Plans::feature_label($feature) : ucwords(str_replace('_', ' ', $feature));
        // The tier that includes this feature, from the Pro add-on's own plan table when it is installed.
        $plan = 'Pro';
        if (defined('WPMM_Pro::PLAN_FEATURES')) {
            foreach (WPMM_Pro::PLAN_FEATURES as $tier => $features) {
                if (in_array($feature, (array) $features, true)) { $plan = ucfirst($tier); break; }
            }
        }
        $pro_installed = class_exists('WPMM_Plans') && WPMM_Plans::pro_loaded();
        $licensed = class_exists('WPMM_Plans') && WPMM_Plans::is_paid();
        if ($pro_installed && !$licensed) {
            $cta = ['Activate licence', admin_url('admin.php?page=wpmm-dashboard&view=license'), false];
        } else {
            // Licensed but the add-on is not installed: the fix is installing it, not a plan change.
            $label = !$pro_installed ? ($licensed ? 'Get the Pro add-on' : 'Compare plans') : 'Change plan';
            $cta = [$label, class_exists('WPMM_Plans') ? WPMM_Plans::pricing_url() : 'https://silenthreads.com/pricing', true];
        }
        ?>
        <div class="stc-locked-inline">
            <div>
                <strong><?php echo esc_html($name); ?></strong><span class="stc-plan"><?php echo esc_html($plan); ?></span><br>
                <span><?php echo esc_html(self::pro_feature_desc($feature)); ?></span>
            </div>
            <a class="wpmm2-btn wpmm2-btn-sm" href="<?php echo esc_url($cta[1]); ?>"<?php echo $cta[2] ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html($cta[0]); ?></a>
        </div>
        <?php
    }

    // A screen or action whose code ships only in the Pro add-on. Without the add-on the
    // feature is simply absent; stop admin-post requests cleanly and show nothing elsewhere.
    protected static function pro_unavailable($feature, $die = false) {
        if ($die) {
            wp_die(esc_html__('This feature needs the Silent Threads Security Pro add-on.', 'silent-threads-security'), '', ['response' => 403, 'back_link' => true]);
        }
        // Show the informational upgrade card (feature name + description + Upgrade link).
        if (class_exists('WPMM_Premium_Gate')) {
            $name = class_exists('WPMM_Plans') ? WPMM_Plans::feature_label($feature) : ucwords(str_replace('_', ' ', $feature));
            $desc = self::pro_feature_desc($feature);
            WPMM_Premium_Gate::render_locked($name, $desc, $feature);
        }
    }

    public static function pro_feature_desc_public($feature) { return self::pro_feature_desc($feature); }

    protected static function pro_feature_desc($feature) {
        $d = [
            'waf_rules_manager' => 'Turn individual firewall rules on or off and test them safely before enabling.',
            'outbound_monitor'  => 'See every outside server your site connects to, and block suspicious ones.',
            'security_baseline' => 'Snapshot your secure configuration and get alerted when anything drifts from it.',
            'scan_secrets'      => 'Find API keys, passwords and private keys accidentally left in your files.',
            'scan_media'        => 'Detect malware and code hidden inside images and other media uploads.',
            'scan_js_skimmer'   => 'Detect malicious JavaScript and payment-card skimmers on your pages.',
            'vendor_drift'      => 'Spot unexpected changes inside premium plugins you installed from vendors.',
            'multisite_hub'     => 'Manage and scan all your client sites from one dashboard.',
            'soar_playbooks'    => 'Run automatic response steps the moment an incident is detected.',
            'custom_login_url'  => 'Move wp-login.php to a private address only you know.',
            'login_recaptcha'   => 'Add a CAPTCHA to the login form to stop automated attacks.',
        ];
        return $d[$feature] ?? 'This feature is part of the Silent Threads Security Pro add-on.';
    }

    public static function init() {
        add_action('admin_init', [__CLASS__, 'maybe_redirect_legacy_security_hub']);
        add_action('admin_menu', [__CLASS__, 'register_menu']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_console'], 999);
        add_action('admin_head', [__CLASS__, 'menu_icon_style']);
        add_action('admin_post_wpmm_save_settings', [__CLASS__, 'handle_save_settings']);
        add_action('admin_post_wpmm_download_forensic_bundle', [__CLASS__, 'handle_download_forensic_bundle']);
        add_action('admin_post_wpmm_regenerate_key', [__CLASS__, 'handle_regenerate_key']);
        add_action('admin_post_wpmm_save_registration_lockdown', [__CLASS__, 'handle_save_registration_lockdown']);
        add_action('admin_post_wpmm_toggle_waf_rule', [__CLASS__, 'handle_toggle_waf_rule']);
        add_action('admin_post_wpmm_toggle_waf_engine', [__CLASS__, 'handle_toggle_waf_engine']);
        add_action('admin_post_wpmm_save_new_user_approval', [__CLASS__, 'handle_save_new_user_approval']);
        add_action('admin_post_wpmm_save_registration_guard', [__CLASS__, 'handle_save_registration_guard']);
        add_action('admin_post_wpmm_save_fingerprint_settings', [__CLASS__, 'handle_save_fingerprint_settings']);
        add_action('admin_post_wpmm_scan_all_sites', [__CLASS__, 'handle_scan_all_sites']);
        add_action('wp_ajax_wpmm_scan_step', [__CLASS__, 'handle_scan_step']);
        add_action('wp_ajax_wpmm_refresh_attack_stream', [__CLASS__, 'handle_refresh_attack_stream']);
        add_action('admin_post_wpmm_save_playbook', [__CLASS__, 'handle_save_playbook']);
        add_action('admin_post_wpmm_save_community_blocklist', [__CLASS__, 'handle_save_community_blocklist']);
        if (class_exists('WPMM_WAF_Sandbox')) add_action('wp_ajax_wpmm_test_waf_rule', ['WPMM_WAF_Sandbox', 'handle_test_rule']);
        add_action('admin_post_wpmm_delete_playbook', [__CLASS__, 'handle_delete_playbook']);
        add_action('admin_post_wpmm_stego_scan_now', [__CLASS__, 'handle_stego_scan_now']);
        add_action('admin_post_wpmm_js_scan_now', [__CLASS__, 'handle_js_scan_now']);
        add_action('admin_post_wpmm_js_update_status', [__CLASS__, 'handle_js_update_status']);
        add_action('admin_post_wpmm_add_trusted_ip', [__CLASS__, 'handle_add_trusted_ip']);
        add_action('admin_post_wpmm_save_trusted_proxies', [__CLASS__, 'handle_save_trusted_proxies']);
        add_action('admin_post_wpmm_save_country_blocking', [__CLASS__, 'handle_save_country_blocking']);
        add_action('admin_post_wpmm_save_rate_limits', [__CLASS__, 'handle_save_rate_limits']);
        add_action('admin_post_wpmm_remove_trusted_ip', [__CLASS__, 'handle_remove_trusted_ip']);
        add_action('admin_post_wpmm_stego_update_status', [__CLASS__, 'handle_stego_update_status']);
        add_action('admin_post_wpmm_register_vendor_baseline', [__CLASS__, 'handle_register_vendor_baseline']);
        add_action('admin_post_wpmm_remove_vendor_baseline', [__CLASS__, 'handle_remove_vendor_baseline']);
        add_action('admin_post_wpmm_check_vendor_drift', [__CLASS__, 'handle_check_vendor_drift']);
    }

public static function handle_save_community_blocklist() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_community_blocklist');

        if (class_exists('WPMM_Community_Blocklist')) {
            WPMM_Community_Blocklist::set_enabled(!empty($_POST['enabled']));
            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('community_blocklist_setting_changed', 'site', 'Community blocklist ' . (!empty($_POST['enabled']) ? 'enabled' : 'disabled') . ' by an administrator.');
            }
        }

        wp_safe_redirect(add_query_arg(['view' => 'security-center', 'subtab' => 'overview', 'blocklist_saved' => 1], admin_url('admin.php?page=wpmm-dashboard')));
        exit;
    }

    public static function handle_save_playbook() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('soar_playbooks')) return WPMM_Pro_Admin::handle_save_playbook();
        self::pro_unavailable('soar_playbooks', true);
    }

    public static function handle_delete_playbook() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('soar_playbooks')) return WPMM_Pro_Admin::handle_delete_playbook();
        self::pro_unavailable('soar_playbooks', true);
    }

    public static function handle_refresh_attack_stream() {
        if (!current_user_can('manage_options')) wp_send_json_error('Forbidden', 403);
        check_ajax_referer('wpmm_refresh_attack_stream', 'nonce');

        if (!class_exists('WPMM_Attack_Stream')) wp_send_json_error('Not available');

        $stream = WPMM_Attack_Stream::get_recent_attacks(15);
        ob_start();
        if (empty($stream)) {
            echo '<tr><td colspan="7" class="wpmm-all-clean">No attack activity recorded yet across the WAF, Firewall, or Honeypot.</td></tr>';
        } else {
            foreach ($stream as $evt) {
                echo '<tr>';
                echo '<td class="wpmm-s-8b68521">' . esc_html($evt['time']) . '</td>';
                echo '<td class="wpmm-mono wpmm-s-8b68521">' . esc_html($evt['ip'] ?: '—') . '</td>';
                echo '<td class="wpmm-s-8b68521">' . esc_html($evt['country'] ?: '—') . '</td>';
                echo '<td class="wpmm-s-6b9c179">' . esc_html($evt['attack_type']) . '</td>';
                echo '<td class="wpmm-s-885e49b">' . esc_html($evt['endpoint'] ?: '—') . '</td>';
                echo '<td><span class="wpmm-badge ' . ($evt['action'] === 'block' ? 'wpmm-badge-critical' : 'wpmm-badge-offline') . '">' . esc_html(ucfirst($evt['action'])) . '</span></td>';
                echo '<td class="wpmm-s-885e49b">' . esc_html($evt['source']) . '</td>';
                echo '</tr>';
            }
        }
        $html = ob_get_clean();

        wp_send_json_success(['html' => $html, 'count' => count($stream), 'refreshed_at' => current_time('mysql', true)]);
    }

    public static function handle_scan_step() {
        check_ajax_referer('wpmm_scan_step', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Permission denied'], 403);

        $step = isset($_POST['step']) ? sanitize_key($_POST['step']) : '';
        if (!class_exists('WPMM_Plans') || !WPMM_Plans::step_allowed($step)) {
            wp_send_json_error(['message' => 'Not included in your current plan', 'locked' => true], 403);
        }

        switch ($step) {
            case 'malware':
                $requested = isset($_POST['profile']) ? sanitize_key($_POST['profile']) : '';
                $profile = in_array($requested, ['standard', 'deep'], true) ? $requested : WPMM_Plans::malware_profile_for_full_scan();
                if ($profile === 'deep' && !WPMM_Plans::allows('scan_deep')) $profile = 'standard';
                $result = WPMM_Scanner::run_scan($profile);
                wp_send_json_success(['message' => $result['files_scanned'] . ' files scanned, ' . $result['issues_found'] . ' issue(s) found']);
                break;

            case 'database':
                $result = WPMM_DB_Scanner::run_scan('deep');
                $total = array_sum($result);
                wp_send_json_success(['message' => $total . ' issue(s) found across all tables']);
                break;

            case 'attack_surface':
                WPMM_Attack_Surface::run_scan();
                $score = WPMM_Attack_Surface::get_score();
                wp_send_json_success(['message' => 'Score: ' . $score['score'] . '/100']);
                break;

            case 'vulnerabilities':
                WPMM_Vulnerability_Scanner::run_scan();
                $summary = WPMM_Vulnerability_Scanner::get_summary();
                wp_send_json_success(['message' => $summary['outdated'] . ' outdated of ' . $summary['total']]);
                break;

            case 'persistence':
                WPMM_Persistence_Scanner::run_scan();
                $findings = WPMM_Persistence_Scanner::get_findings('open');
                wp_send_json_success(['message' => count($findings) . ' finding(s)']);
                break;

            case 'configuration':
                if (class_exists('WPMM_Configuration_Security')) {
                    WPMM_Configuration_Security::run_scan();
                    $findings = WPMM_Configuration_Security::get_findings('open');
                    wp_send_json_success(['message' => count($findings) . ' issue(s) found']);
                } else {
                    wp_send_json_success(['message' => 'skipped']);
                }
                break;

            case 'secrets':
                if (class_exists('WPMM_Secret_Scanner')) {
                    WPMM_Secret_Scanner::run_scan();
                    $findings = WPMM_Secret_Scanner::get_findings('open');
                    wp_send_json_success(['message' => count($findings) . ' finding(s)']);
                } else {
                    wp_send_json_success(['message' => 'skipped']);
                }
                break;

            case 'steganography':
                if (class_exists('WPMM_Steganography_Scanner')) {
                    $result = WPMM_Steganography_Scanner::run_scan();
                    wp_send_json_success(['message' => $result['scanned'] . ' image(s) checked, ' . $result['flagged'] . ' flagged']);
                } else {
                    wp_send_json_success(['message' => 'skipped']);
                }
                break;

            case 'js_malware':
                if (class_exists('WPMM_JS_Scanner')) {
                    $result = WPMM_JS_Scanner::run_scan();
                    wp_send_json_success(['message' => $result['scanned'] . ' script(s) checked, ' . $result['flagged'] . ' flagged']);
                } else {
                    wp_send_json_success(['message' => 'skipped']);
                }
                break;

            case 'correlation':
                if (class_exists('WPMM_Incident')) {
                    $result = WPMM_Incident::run_correlation();
                    wp_send_json_success(['message' => $result['created'] . ' new incident(s), ' . $result['updated'] . ' updated']);
                } else {
                    wp_send_json_success(['message' => 'skipped']);
                }
                break;

            default:
                wp_send_json_error(['message' => 'Unknown scan step']);
        }
    }

    public static function handle_scan_all_sites() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('multisite_hub')) return WPMM_Pro_Admin::handle_scan_all_sites();
        self::pro_unavailable('multisite_hub', true);
    }

    // The menu shows on every admin screen: size the logo icon to WordPress's 20px slot at full colour.
    public static function menu_icon_style() {
        // Our own menu item only (the rest of the WordPress menu keeps the user's admin colour scheme):
        // when it is the open section, Deep Burgundy with a gold edge instead of the scheme's blue.
        echo '<style id="wpmm-menu-icon">'
            . '#adminmenu #toplevel_page_wpmm-dashboard .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;opacity:1;object-fit:contain;box-sizing:content-box}'
            . '#adminmenu li#toplevel_page_wpmm-dashboard.wp-has-current-submenu>a.menu-top,#adminmenu li#toplevel_page_wpmm-dashboard.current>a.menu-top{background:#702B38;color:#fff;box-shadow:inset 3px 0 0 #B58A45}'
            . '#adminmenu li#toplevel_page_wpmm-dashboard.wp-has-current-submenu div.wp-menu-name{color:#fff}'
            . '#adminmenu li#toplevel_page_wpmm-dashboard.wp-has-current-submenu .wp-submenu .current a,#adminmenu li#toplevel_page_wpmm-dashboard .wp-submenu a:hover,#adminmenu li#toplevel_page_wpmm-dashboard .wp-submenu a:focus{color:#D9B26F}'
            . '#adminmenu li#toplevel_page_wpmm-dashboard:not(.wp-has-current-submenu)>a.menu-top:hover{color:#D9B26F}'
            . '</style>' . "\n";
    }

    public static function register_menu() {
        add_menu_page(
            'Silent Threads Security',
            'Silent Threads',
            'manage_options',
            'wpmm-dashboard',
            [__CLASS__, 'render_dashboard'],
            WPMM_PLUGIN_URL . 'assets/brand/menu-icon.png',
            80
        );

        add_submenu_page('wpmm-dashboard', 'Dashboard', 'Dashboard', 'manage_options', 'wpmm-dashboard', [__CLASS__, 'render_dashboard']);

add_submenu_page('', 'This Site\'s Findings', 'This Site\'s Findings', 'manage_options', 'wpmm-findings', function () { self::standalone('render_findings'); });

add_submenu_page('', 'Settings', 'Settings', 'manage_options', 'wpmm-settings-hub', function () { self::standalone('render_settings_hub'); });
        if (class_exists('WPMM_Step_Up_Auth')) add_submenu_page('', 'Verify Action', 'Verify Action', 'read', 'wpmm-step-up-verify', ['WPMM_Step_Up_Auth', 'render_verify_page']);
        add_submenu_page('wpmm-dashboard', 'Security Scanners', 'Security Scanners', 'manage_options', 'wpmm-security-hub', function () { self::standalone('render_security_hub'); });
        add_submenu_page('wpmm-dashboard', 'Hardening Center', 'Hardening Center', 'manage_options', 'wpmm-hardening', function () { self::standalone('render_hardening'); });
        add_submenu_page('wpmm-dashboard', 'Settings', 'Settings', 'manage_options', 'wpmm-settings-redirect', '__return_null');
        
        add_submenu_page('', 'Investigate Change', 'Investigate Change', 'manage_options', 'wpmm-investigate', function () { self::standalone('render_investigate'); });
        add_submenu_page('', 'IP Detail', 'IP Detail', 'manage_options', 'wpmm-ip-detail', function () { self::standalone('render_ip_detail'); });
        add_submenu_page('', 'Site Detail', 'Site Detail', 'manage_options', 'wpmm-site-detail', function () { self::standalone('render_site_detail'); });
    }

    public static function enqueue_assets($hook) {
        if (strpos($hook, 'wpmm-') === false) return;

$css_path = WPMM_PLUGIN_DIR . 'assets/admin.css';
        $mtime = file_exists($css_path) ? filemtime($css_path) : 0;
        $version = WPMM_VERSION . '.' . $mtime;
        wp_enqueue_style('wpmm-brand-tokens', WPMM_PLUGIN_URL . 'assets/brand-tokens.css', [], WPMM_VERSION);
        wp_enqueue_style('wpmm-admin', WPMM_PLUGIN_URL . 'assets/admin.css', ['wpmm-brand-tokens'], $version);
        $page = sanitize_key(wp_unslash($_GET['page'] ?? ''));
        if ($page !== 'wpmm-dashboard' && strpos($page, 'wpmm-v2-preview') === false) {
            wp_enqueue_style('wpmm-v2-design-system', WPMM_PLUGIN_URL . 'assets/v2-design-system.css', [], WPMM_VERSION);
            wp_enqueue_style('wpmm-v3-shared', WPMM_PLUGIN_URL . 'assets/v3-shared.css', ['wpmm-v2-design-system', 'wpmm-admin'], WPMM_VERSION);
            wp_enqueue_style('wpmm-v3-components', WPMM_PLUGIN_URL . 'assets/v3-components.css', ['wpmm-v3-shared'], WPMM_VERSION);
            wp_enqueue_style('wpmm-v3-dark', WPMM_PLUGIN_URL . 'assets/v3-dark-theme.css', ['wpmm-v3-components'], WPMM_VERSION);
            wp_enqueue_style('wpmm-console', WPMM_PLUGIN_URL . 'assets/console.css', ['wpmm-v3-dark', 'wpmm-brand-tokens'], WPMM_VERSION);
        }
        if ($page === 'wpmm-license' || $page === 'wpmm-privacy') wp_enqueue_style('wpmm-license-modal', WPMM_PLUGIN_URL . 'assets/license-modal.css', [], WPMM_VERSION);
    }

    /**
     * The security-console skin (assets/st-console.css): the plugin's one visual layer. Runs last
     * (priority 999) on the plugin's own screens and depends on every plugin stylesheet already
     * queued, so it always prints after them. Styling only; no behaviour is attached here except
     * the "reveal" button for masked secrets, which only changes what is shown on screen.
     */
    public static function enqueue_console($hook) {
        $page = sanitize_key(wp_unslash($_GET['page'] ?? ''));
        if (strpos($page, 'wpmm-') !== 0 && strpos((string) $hook, 'wpmm-') === false) return;
        $deps = array_values(array_filter(wp_styles()->queue, function ($h) { return strpos($h, 'wpmm-') === 0; }));
        $path = WPMM_PLUGIN_DIR . 'assets/st-console.css';
        $ver = WPMM_VERSION . '.' . (file_exists($path) ? filemtime($path) : 0);
        wp_enqueue_style('wpmm-st-console', WPMM_PLUGIN_URL . 'assets/st-console.css', $deps, $ver);
        wp_register_script('wpmm-st-console', false, [], $ver, true);
        wp_enqueue_script('wpmm-st-console');
        wp_add_inline_script('wpmm-st-console', "document.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('[data-stc-reveal]');if(!b)return;var t=document.getElementById(b.getAttribute('data-stc-reveal'));if(!t)return;if(t.tagName==='INPUT'){var show=t.type==='password';t.type=show?'text':'password';b.textContent=show?'Hide':'Show';}else{var on=t.hasAttribute('data-stc-masked');if(on){t.textContent=t.getAttribute('data-stc-value');t.removeAttribute('data-stc-masked');b.textContent='Hide';}else{t.setAttribute('data-stc-masked','1');t.textContent=t.getAttribute('data-stc-mask');b.textContent='Show';}}});");
    }

    public static function standalone($method) {
        echo '<div class="wpmm-v2 wpmm-standalone">';
        call_user_func([__CLASS__, $method]);
        echo '</div>';
    }

    public static function severity_badge($severity) {
        $map = [
            'critical' => ['Critical', 'wpmm-badge-critical'],
            'high'     => ['High', 'wpmm-badge-high'],
            'medium'   => ['Medium', 'wpmm-badge-medium'],
            'low'      => ['Low', 'wpmm-badge-low'],
        ];
        [$label, $class] = $map[$severity] ?? [esc_html($severity), 'wpmm-badge-low'];
        return '<span class="wpmm-badge ' . esc_attr($class) . '">' . esc_html($label) . '</span>';
    }

protected static function render_expandable_table($render_callback, $total_rows, $collapsed_rows = 10) {
        if ($total_rows <= $collapsed_rows) {

$render_callback();
            return;
        }
        static $wpmm_expandable_instance = 0;
        $wpmm_expandable_instance++;
        $id = 'wpmm-expandable-' . $wpmm_expandable_instance;
        ?>
        <div class="wpmm-expandable" id="<?php echo esc_attr($id); ?>" data-collapsed-rows="<?php echo (int) $collapsed_rows; ?>">
            <?php $render_callback(); ?>
        </div>
        <button type="button" class="wpmm-show-more-toggle" data-target="<?php echo esc_attr($id); ?>" data-count="<?php echo (int) $total_rows; ?>" data-collapsed="<?php echo (int) $collapsed_rows; ?>">
            <span class="wpmm-toggle-label">Show All <?php echo (int) $total_rows; ?></span>
            <span class="wpmm-chevron"><?php echo wp_kses(WPMM_Icons::render('chevron-down', 14), WPMM_Kses::allowed()); ?></span>
        </button>
        <?php
    }

protected static function render_show_more_script() {
        static $printed = false;
        if ($printed) return;
        $printed = true;
        ?>
        <?php ob_start(); ?>
        (function() {
            document.addEventListener('click', function(e) {
                var btn = e.target.closest('.wpmm-show-more-toggle');
                if (!btn) return;
                var target = document.getElementById(btn.dataset.target);
                if (!target) return;
                var expanded = target.classList.toggle('is-expanded');
                btn.classList.toggle('is-expanded', expanded);
                btn.querySelector('.wpmm-toggle-label').textContent = expanded
                    ? 'Show Fewer (' + btn.dataset.collapsed + ')'
                    : 'Show All ' + btn.dataset.count;
            });
        })();
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }

protected static function render_wpmm2_show_more_script() {
        static $printed = false;
        if ($printed) return;
        $printed = true;
        ?>
        <?php ob_start(); ?>
        (function() {
            document.addEventListener('click', function(e) {
                var btn = e.target.closest('.wpmm2-show-more-toggle');
                if (!btn) return;
                var target = document.getElementById(btn.dataset.target);
                if (!target) return;
                var expanded = target.classList.toggle('is-expanded');
                btn.classList.toggle('is-expanded', expanded);
                btn.querySelector('.wpmm-toggle-label').textContent = expanded
                    ? 'Show Fewer (' + btn.dataset.collapsed + ')'
                    : 'Show All ' + btn.dataset.count;
            });
        })();
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }

    protected static function render_hero($icon, $title, $subtitle = '') {
        ?>
        <div class="wpmm-hero">
            <h1><?php echo esc_html($title); ?></h1>
            <?php if ($subtitle): ?><p><?php echo esc_html($subtitle); ?></p><?php endif; ?>
        </div>
        <?php
    }

protected static function is_core_path($relative_path) {
        $relative_path = ltrim($relative_path, '/\\');
        return (stripos($relative_path, 'wp-admin/') === 0 || stripos($relative_path, 'wp-includes/') === 0
            || strtolower(basename($relative_path)) === 'wp-config.php');
    }

    protected static function group_findings_by_folder($findings) {
        $groups = [];
        foreach ($findings as $f) {
            $path = isset($f['file_path']) ? $f['file_path'] : '(unknown)';
            $folder = trim(dirname($path), '/\\');
            if ($folder === '' || $folder === '.') $folder = '(root folder)';
            $groups[$folder][] = $f;
        }
        ksort($groups);
        return $groups;
    }

public static function render_findings_grouped($findings, $with_actions = false) {
        if (empty($findings)) {
            echo '<p class="wpmm-all-clean">No findings here. Nothing to worry about.</p>';
            return;
        }

        $groups = self::group_findings_by_folder($findings);

        foreach ($groups as $folder => $items) {
            $critical_count = count(array_filter($items, function ($i) { return $i['severity'] === 'critical'; }));
            $open = $critical_count > 0 ? ' open' : '';
            ?>
            <details class="wpmm-folder-group"<?php echo esc_html($open); ?>>
                <summary class="wpmm-folder-summary">
                    <span class="dashicons dashicons-category"></span>
                    <span class="wpmm-folder-name"><?php echo esc_html($folder); ?></span>
                    <span class="wpmm-folder-count"><?php echo count($items); ?> finding<?php echo count($items) > 1 ? 's' : ''; ?></span>
                    <?php if ($critical_count > 0): ?>
                        <span class="wpmm-badge wpmm-badge-critical"><?php echo esc_html($critical_count); ?> critical</span>
                    <?php endif; ?>
                </summary>
                <?php foreach ($items as $f): ?>
                    <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($f['severity']); ?>">
                        <div class="wpmm-finding-header">
                            <?php echo wp_kses(self::severity_badge($f['severity']), WPMM_Kses::allowed()); ?>
                            <?php if (!empty($f['risk_band'])): ?>
                                <?php $risk_color = class_exists('WPMM_Detector') ? WPMM_Detector::risk_band((int) $f['risk_score'])['color'] : '#A39C90'; ?>
                                <span class="wpmm-badge" style="background:<?php echo esc_attr($risk_color); ?>22;color:<?php echo esc_attr($risk_color); ?>;border-color:<?php echo esc_attr($risk_color); ?>55;">Risk: <?php echo (int) $f['risk_score']; ?>/100 (<?php echo esc_html($f['risk_band']); ?>)</span>
                            <?php endif; ?>
                            <?php if (isset($f['status'])): ?>
                                <span>Status: <strong><?php echo esc_html($f['status']); ?></strong></span>
                            <?php endif; ?>
                        </div>
                        <div class="wpmm-finding-path"><?php echo esc_html(basename($f['file_path'])); ?></div>
                        <div class="wpmm-finding-reason"><?php echo esc_html($f['reason']); ?></div>
                        <?php if (!empty($f['snippet'])): ?>
                            <pre class="wpmm-finding-snippet"><?php echo esc_html($f['snippet']); ?></pre>
                        <?php endif; ?>
                        <?php if (isset($f['first_seen'])): ?>
                            <div class="wpmm-finding-meta">
                                First seen: <?php echo esc_html($f['first_seen']); ?> &nbsp;|&nbsp;
                                Last seen: <?php echo esc_html($f['last_seen']); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($with_actions && isset($f['id'])): ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form">
                                <?php wp_nonce_field('wpmm_update_finding'); ?>
                                <input type="hidden" name="action" value="wpmm_update_finding">
                                <input type="hidden" name="finding_id" value="<?php echo (int) $f['id']; ?>">
                                <button type="submit" name="status" value="reviewed" class="button">Mark Reviewed</button>
                                <button type="submit" name="status" value="ignored" class="button">Ignore (False Positive)</button>
                                <button type="submit" name="status" value="new" class="button">Reopen</button>
                            </form>

                            <?php if (!empty($f['content_hash']) && $f['status'] !== 'trusted'): ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('Trust this EXACT file + signature + content combination? A change to this file later will be re-flagged normally.');">
                                    <?php wp_nonce_field('wpmm_mark_trusted'); ?>
                                    <input type="hidden" name="action" value="wpmm_mark_trusted">
                                    <input type="hidden" name="finding_id" value="<?php echo (int) $f['id']; ?>">
                                    <select class="wpmm-s-6b9c179" name="duration">
                                        <option value="7days">Trust for 7 Days</option>
                                        <option value="30days" selected>Trust for 30 Days</option>
                                        <option value="permanent">Trust Permanently</option>
                                    </select>
                                    <button type="submit" class="button">Mark as Trusted</button>
                                </form>
                            <?php elseif ($f['status'] === 'trusted'): ?>
                                <span class="wpmm-badge wpmm-badge-ok">Trusted - not being re-flagged</span>
                            <?php endif; ?>

                            <?php if (self::is_core_path($f['file_path'])): ?>
                                <p class="wpmm-core-protected-note">This is a WordPress core file - use <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=core-integrity')); ?>">Core Integrity</a> to verify/repair it instead of quarantine/delete.</p>
                            <?php else: ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('This will back up the file and then remove it from the live site. You can restore it later from Quarantine & Backups if needed. Continue?');">
                                    <?php wp_nonce_field('wpmm_quarantine_file'); ?>
                                    <input type="hidden" name="action" value="wpmm_quarantine_file">
                                    <input type="hidden" name="file_path" value="<?php echo esc_attr($f['file_path']); ?>">
                                    <input type="hidden" name="redirect" value="<?php echo esc_url(admin_url('admin.php?page=wpmm-findings')); ?>">
                                    <button type="submit" class="button button-link-delete">Quarantine &amp; Remove File</button>
                                </form>

                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('This PERMANENTLY deletes the file with NO backup kept. This cannot be undone. Are you sure?');">
                                    <?php wp_nonce_field('wpmm_delete_no_backup'); ?>
                                    <input type="hidden" name="action" value="wpmm_delete_no_backup">
                                    <input type="hidden" name="file_path" value="<?php echo esc_attr($f['file_path']); ?>">
                                    <input type="hidden" name="redirect" value="<?php echo esc_url(admin_url('admin.php?page=wpmm-findings')); ?>">
                                    <button type="submit" class="button button-link-delete">Delete Permanently (No Backup)</button>
                                </form>

                                <?php if (!empty($f['matched_text'])): ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('This will back up the file, then remove only the exact detected malicious text from it. It only proceeds if that text appears exactly once. Continue?');">
                                        <?php wp_nonce_field('wpmm_repair_snippet'); ?>
                                        <input type="hidden" name="action" value="wpmm_repair_snippet">
                                        <input type="hidden" name="file_path" value="<?php echo esc_attr($f['file_path']); ?>">
                                        <input type="hidden" name="snippet" value="<?php echo esc_attr($f['matched_text']); ?>">
                                        <button type="submit" class="button">Remove Just This (Repair File)</button>
                                    </form>
                                <?php else: ?>
                                    <p class="wpmm-core-protected-note">Automatic repair isn't available for this finding (it's based on multiple signals rather than one exact snippet) - please review the file manually.</p>
                                <?php endif; ?>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </details>
            <?php
        }
    }

protected static function render_hub_tabs($page_slug, $tabs, $current_tab, $groups = null) {
        echo '<div class="wpmm-wrap wpmm-s-1145095">';

        if ($groups === null) {

echo '<div class="wpmm-hub-tabs">';
            foreach ($tabs as $key => $label) {
                $active = ($key === $current_tab) ? ' active' : '';
                $url = esc_url(admin_url('admin.php?page=' . $page_slug . '&tab=' . $key));
                echo wp_kses('<a class="wpmm-hub-tab' . $active . '" href="' . $url . '">' . esc_html($label) . '</a>', WPMM_Kses::allowed());
            }
            echo '</div>';
        } else {

$current_group_key = null;
            foreach ($groups as $group_key => $group) {
                if (array_key_exists($current_tab, $group['tabs'])) {
                    $current_group_key = $group_key;
                    break;
                }
            }
            if ($current_group_key === null) {
                $current_group_key = array_key_first($groups);
            }

            echo '<div class="wpmm-hub-group-tabs">';
            foreach ($groups as $group_key => $group) {
                $active = ($group_key === $current_group_key) ? ' active' : '';
                $first_tab_in_group = array_key_first($group['tabs']);
                $url = esc_url(admin_url('admin.php?page=' . $page_slug . '&tab=' . $first_tab_in_group));
                echo wp_kses('<a class="wpmm-hub-group-tab' . $active . '" href="' . $url . '">' . esc_html($group['label']) . '</a>', WPMM_Kses::allowed());
            }
            echo '</div>';

            echo '<div class="wpmm-hub-tabs wpmm-hub-subtabs">';
            foreach ($groups[$current_group_key]['tabs'] as $key => $label) {
                $active = ($key === $current_tab) ? ' active' : '';
                $url = esc_url(admin_url('admin.php?page=' . $page_slug . '&tab=' . $key));
                echo wp_kses('<a class="wpmm-hub-tab' . $active . '" href="' . $url . '">' . esc_html($label) . '</a>', WPMM_Kses::allowed());
            }
            echo '</div>';
        }

        echo '</div>';
    }

public static function maybe_redirect_legacy_security_hub() {
        if (!isset($_GET['page'])) return;
        if (!current_user_can('manage_options')) return;

        if ($_GET['page'] === 'wpmm-settings-redirect') {
            wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=settings'));
            exit;
        }

        if ($_GET['page'] === 'wpmm-findings') {
            $extra_params = $_GET;
            unset($extra_params['page']);
            $extra_params = array_map('sanitize_text_field', wp_unslash($extra_params));
            wp_safe_redirect(add_query_arg(array_merge(['page' => 'wpmm-dashboard', 'view' => 'malware-scanner'], $extra_params), admin_url('admin.php')));
            exit;
        }

        if ($_GET['page'] === 'wpmm-settings-hub') {
            $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'user-security';
            $view_map = ['user-security' => 'login-security', 'activity-log' => 'activity-log', 'backups' => 'backups', 'reports' => 'reports', 'general' => 'settings'];
            $view = $view_map[$tab] ?? 'settings';

            $extra_params = $_GET;
            unset($extra_params['page'], $extra_params['tab']);
            $extra_params = array_map('sanitize_text_field', wp_unslash($extra_params));

            wp_safe_redirect(add_query_arg(array_merge(['page' => 'wpmm-dashboard', 'view' => $view], $extra_params), admin_url('admin.php')));
            exit;
        }

        if ($_GET['page'] !== 'wpmm-security-hub') return;

        $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'security-center';
        $renamed = ['core-integrity' => 'file-integrity'];
        $view = $renamed[$tab] ?? $tab;

$extra_params = $_GET;
        unset($extra_params['page'], $extra_params['tab']);
        $extra_params = array_map('sanitize_text_field', wp_unslash($extra_params));

        $target = add_query_arg(array_merge(['page' => 'wpmm-dashboard', 'view' => $view], $extra_params), admin_url('admin.php'));

        wp_safe_redirect($target);
        exit;
    }

    public static function render_security_hub() {

if (!current_user_can('manage_options')) return;
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard'));
        exit;
    }

    public static function render_security_hub_legacy() {
        if (!current_user_can('manage_options')) return;

        $tabs = [
            'security-center'  => 'Security Center',
            'firewall'         => 'Firewall / IP Blocks',
            'attack-surface'   => 'Attack Surface',
            'vulnerabilities'  => 'Vulnerabilities',
            'persistence'      => 'Persistence Scanner',
            'database'         => 'Database Scanner',
            'core-integrity'   => 'Core Integrity',
            'security-baseline'=> 'Security Baseline',
            'configuration'    => 'Configuration Security',
            'secrets'          => 'Secret Scanner',
            'steganography'    => 'Media File Scanner',
            'vendor-drift'     => 'Premium Plugin Drift',
            'outbound'         => 'Outbound Connections',
            'hub'              => 'Remote Sites (Hub)',
        ];
        $callbacks = [
            'security-center'   => 'render_security_center',
            'firewall'          => 'render_firewall',
            'attack-surface'    => 'render_attack_surface',
            'vulnerabilities'   => 'render_vulnerabilities',
            'persistence'       => 'render_persistence',
            'database'          => 'render_db_scanner',
            'core-integrity'    => 'render_core_integrity',
            'security-baseline' => 'render_security_baseline',
            'configuration'     => 'render_configuration',
            'secrets'           => 'render_secrets',
            'steganography'     => 'render_steganography',
            'vendor-drift'      => 'render_vendor_drift',
            'outbound'          => 'render_outbound',
            'hub'               => 'render_hub',
        ];

        $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'security-center';
        if (!isset($tabs[$tab])) $tab = 'security-center';

$groups = [
            'overview' => [
                'label' => 'Overview',
                'tabs'  => ['security-center' => 'Security Center'],
            ],
            'firewall-network' => [
                'label' => 'Firewall & Network',
                'tabs'  => ['firewall' => 'Firewall / IP Blocks', 'outbound' => 'Outbound Connections'],
            ],
            'malware-scans' => [
                'label' => 'Malware & File Scans',
                'tabs'  => [
                    'attack-surface' => 'Attack Surface', 'persistence' => 'Persistence Scanner',
                    'database' => 'Database Scanner', 'core-integrity' => 'Core Integrity',
                    'steganography' => 'Media File Scanner', 'vendor-drift' => 'Premium Plugin Drift',
                ],
            ],
            'code-security' => [
                'label' => 'Code & Config Security',
                'tabs'  => ['vulnerabilities' => 'Vulnerabilities', 'configuration' => 'Configuration Security', 'secrets' => 'Secret Scanner'],
            ],
            'baseline' => [
                'label' => 'Baseline',
                'tabs'  => ['security-baseline' => 'Security Baseline'],
            ],
            'remote' => [
                'label' => 'Remote Sites',
                'tabs'  => ['hub' => 'Remote Sites (Hub)'],
            ],
        ];

        self::render_hub_tabs('wpmm-security-hub', $tabs, $tab, $groups);
        call_user_func([__CLASS__, $callbacks[$tab]]);
    }

public static function render_security_center() {
        if (!current_user_can('manage_options')) return;

        $subtabs = ['overview' => 'Overview', 'incidents' => 'Incidents', 'forensics' => 'Forensics'];
        $subtab = isset($_GET['subtab']) ? sanitize_key($_GET['subtab']) : 'overview';
        if (!isset($subtabs[$subtab])) $subtab = 'overview';
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('shield', 'Security Center', 'Correlated security intelligence - connects events from every scanner into incidents.'); ?>

            <?php if (isset($_GET['lockdown_done'])): ?><div class="notice notice-success is-dismissible"><p>Emergency Lockdown completed. Check the Activity Log for the full step-by-step result.</p></div><?php endif; ?>

            <div class="wpmm-security-status-banner is-at-risk wpmm-s-8e86974">
                <div class="wpmm-security-status-icon"><?php echo wp_kses(WPMM_Icons::render('shield-alert', 28), WPMM_Kses::allowed()); ?></div>
                <div class="wpmm-security-status-text">
                    <strong>Emergency Lockdown</strong>
                    <span>If you believe this site is currently compromised, this immediately rotates all authentication keys (signing everyone out), suspends every OTHER administrator account pending your review, blocks new registrations, enables the plugin/theme install lockdown, and takes a database backup - all of this plugin's individual response tools run in the correct order, in one click.</span>
                </div>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('This will sign out every user on this site (including you - you\'ll need to log back in), and suspend every other administrator account pending your review. Continue?');">
                    <?php wp_nonce_field('wpmm_emergency_lockdown'); ?>
                    <input type="hidden" name="action" value="wpmm_emergency_lockdown">
                    <button type="submit" class="wpmm-security-status-badge wpmm-s-1572207">Lock Down Now</button>
                </form>
            </div>

            <div class="wpmm-filter-tabs">
                <?php foreach ($subtabs as $key => $label): ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=' . $key)); ?>" class="<?php echo $subtab === $key ? 'active' : ''; ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </div>

            <?php
            if ($subtab === 'incidents') self::render_security_center_incidents();
            elseif ($subtab === 'forensics') self::render_security_center_forensics();
            else self::render_security_center_overview();
            ?>
        </div>
        <?php
    }

    protected static function render_security_center_overview() {
        $incident_summary = class_exists('WPMM_Incident') ? WPMM_Incident::get_summary() : ['active' => 0, 'critical' => 0];
        $persistence_open = 0;
        $vuln_summary = ['outdated' => 0];
        $config_open = 0;
        $admin_flags = 0;

        if (class_exists('WPMM_Persistence_Scanner')) $persistence_open = count(WPMM_Persistence_Scanner::get_findings('open'));
        if (class_exists('WPMM_Vulnerability_Scanner')) $vuln_summary = WPMM_Vulnerability_Scanner::get_summary();
        if (class_exists('WPMM_Configuration_Security')) $config_open = count(WPMM_Configuration_Security::get_findings('open'));
        if (class_exists('WPMM_User_Security')) {
            foreach (WPMM_User_Security::scan_admin_accounts() as $row) {
                if (!empty($row['flags'])) $admin_flags++;
            }
        }
        ?>
        <?php $wpmm_site_risk = class_exists('WPMM_Risk_Engine') ? WPMM_Risk_Engine::get_site_risk_score() : ['score' => 0]; ?>
        <div class="wpmm-stat-cards">
            <div class="wpmm-stat-card <?php echo $wpmm_site_risk['score'] >= 50 ? 'wpmm-critical' : ($wpmm_site_risk['score'] >= 20 ? 'wpmm-warn' : 'wpmm-ok'); ?>"><div class="wpmm-stat-number"><?php echo (int) $wpmm_site_risk['score']; ?></div><div class="wpmm-stat-label">Site Risk Score</div></div>
            <div class="wpmm-stat-card <?php echo $incident_summary['critical'] > 0 ? 'wpmm-critical' : 'wpmm-ok'; ?>"><div class="wpmm-stat-number"><?php echo (int) $incident_summary['active']; ?></div><div class="wpmm-stat-label">Active Incidents</div></div>
            <div class="wpmm-stat-card <?php echo $incident_summary['critical'] > 0 ? 'wpmm-critical' : 'wpmm-ok'; ?>"><div class="wpmm-stat-number"><?php echo (int) $incident_summary['critical']; ?></div><div class="wpmm-stat-label">Critical Incidents</div></div>
        </div>

        <?php
        
        global $wpdb;
        $incidents_table = $wpdb->prefix . 'wpmm_incidents';
        $all_open_incidents = class_exists('WPMM_Incident') ? WPMM_Incident::get_incidents(null, 200) : [];

        $priority_counts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        $source_ip_counts = [];
        foreach ($all_open_incidents as $inc) {
            if (isset($priority_counts[$inc['severity']])) $priority_counts[$inc['severity']]++;
            $ips = json_decode($inc['source_ips'], true) ?: [];
            foreach ($ips as $ip) {
                if (!isset($source_ip_counts[$ip])) $source_ip_counts[$ip] = 0;
                $source_ip_counts[$ip]++;
            }
        }
        arsort($source_ip_counts);
        $max_priority = max(1, max($priority_counts));

        $trend_labels = [];
        $trend_by_severity = ['critical' => [], 'high' => [], 'medium' => [], 'low' => []];
        for ($i = 6; $i >= 0; $i--) {
            $day = gmdate('Y-m-d', strtotime("-$i days"));
            $trend_labels[] = gmdate('M j', strtotime($day));
            foreach (array_keys($trend_by_severity) as $sev) {
                $trend_by_severity[$sev][] = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM $incidents_table WHERE DATE(first_seen) = %s AND severity = %s", $day, $sev
                ));
            }
        }
        ?>

        <div class="wpmm2-grid-3-legacy wpmm-s-e3e11f8">
            <div>
                <h3 class="wpmm-s-0998cfa">Incident Priority</h3>
                <?php foreach (['critical' => '#dc2626', 'high' => '#ea580c', 'medium' => '#d97706', 'low' => '#16a34a'] as $sev => $color): ?>
                    <div class="wpmm-s-d51702b">
                        <div class="wpmm-s-d552456">
                            <span class="wpmm-s-aab31f8"><?php echo esc_html($sev); ?></span>
                            <strong><?php echo (int) $priority_counts[$sev]; ?></strong>
                        </div>
                        <div class="wpmm-s-3c991c6">
                            <div style="width:<?php echo (int) ($priority_counts[$sev] / $max_priority * 100); ?>%; background:<?php echo esc_attr($color); ?>; height:100%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div>
                <h3 class="wpmm-s-0998cfa">Top Attack Sources</h3>
                <?php if (empty($source_ip_counts)): ?>
                    <p class="wpmm-all-clean wpmm-s-6b9c179">No source IPs recorded in current incidents.</p>
                <?php else: ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead><tr><th>IP</th><th>Incidents</th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($source_ip_counts, 0, 5, true) as $ip => $count): ?>
                            <tr>
                                <td class="wpmm-mono wpmm-s-8b68521"><?php echo esc_html($ip); ?></td>
                                <td><?php echo (int) $count; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div>
                <h3 class="wpmm-s-0998cfa">Incident Trend (7 days)</h3>
                <div class="wpmm-s-7b450f2"><canvas id="wpmm-incident-trend-chart"></canvas></div>
            </div>
        </div>
        <?php ob_start(); ?>
        (function() {
            function initIncidentTrendChart() {
                if (typeof Chart === 'undefined') { setTimeout(initIncidentTrendChart, 100); return; }
                var el = document.getElementById('wpmm-incident-trend-chart');
                if (!el) return;
                new Chart(el, {
                    type: 'line',
                    data: {
                        labels: <?php echo wp_json_encode($trend_labels); ?>,
                        datasets: [
                            { label: 'Critical', data: <?php echo wp_json_encode($trend_by_severity['critical']); ?>, borderColor: '#dc2626', tension: 0.3, pointRadius: 2 },
                            { label: 'High', data: <?php echo wp_json_encode($trend_by_severity['high']); ?>, borderColor: '#ea580c', tension: 0.3, pointRadius: 2 },
                            { label: 'Medium', data: <?php echo wp_json_encode($trend_by_severity['medium']); ?>, borderColor: '#d97706', tension: 0.3, pointRadius: 2 },
                            { label: 'Low', data: <?php echo wp_json_encode($trend_by_severity['low']); ?>, borderColor: '#16a34a', tension: 0.3, pointRadius: 2 }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { font: { size: 10 }, boxWidth: 10 } } },
                        scales: { y: { beginAtZero: true, ticks: { precision: 0, font: { size: 10 } } }, x: { ticks: { font: { size: 10 } } } }
                    }
                });
            }
            initIncidentTrendChart();
        })();
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>

        <?php if (class_exists('WPMM_Attack_Stream')): ?>
            <h3>Real-Time Attack Stream <span class="wpmm-s-d373e3b" id="wpmm-live-dot"></span> <span class="wpmm-s-163cfd9">Live - refreshes every 10s</span></h3>
            <?php $wpmm_stream = WPMM_Attack_Stream::get_recent_attacks(15); ?>
            <?php if (empty($wpmm_stream)): ?>
                <p class="wpmm-all-clean" id="wpmm-stream-empty">No attack activity recorded yet across the WAF, Firewall, or Honeypot.</p>
            <?php endif; ?>
                <table class="wp-list-table widefat fixed striped" id="wpmm-attack-stream-table" <?php echo empty($wpmm_stream) ? 'style="display:none;"' : ''; ?>>
                    <thead><tr><th>Time</th><th>IP</th><th>Country</th><th>Attack Type</th><th>Endpoint</th><th>Action</th><th>Source</th></tr></thead>
                    <tbody id="wpmm-attack-stream-body">
                    <?php foreach ($wpmm_stream as $wpmm_evt): ?>
                        <tr>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($wpmm_evt['time']); ?></td>
                            <td class="wpmm-mono wpmm-s-8b68521"><?php echo esc_html($wpmm_evt['ip'] ?: '—'); ?></td>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($wpmm_evt['country'] ?: '—'); ?></td>
                            <td class="wpmm-s-6b9c179"><?php echo esc_html($wpmm_evt['attack_type']); ?></td>
                            <td class="wpmm-s-885e49b"><?php echo esc_html($wpmm_evt['endpoint'] ?: '—'); ?></td>
                            <td><span class="wpmm-badge <?php echo $wpmm_evt['action'] === 'block' ? 'wpmm-badge-critical' : 'wpmm-badge-offline'; ?>"><?php echo esc_html(ucfirst($wpmm_evt['action'])); ?></span></td>
                            <td class="wpmm-s-885e49b"><?php echo esc_html($wpmm_evt['source']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
        <?php ob_start(); ?>
            (function() {
                var body = document.getElementById('wpmm-attack-stream-body');
                var table = document.getElementById('wpmm-attack-stream-table');
                var empty = document.getElementById('wpmm-stream-empty');
                if (!body) return;
                function refresh() {
                    var xhr = new XMLHttpRequest();
                    xhr.open('POST', ajaxurl, true);
                    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                    xhr.onload = function() {
                        if (xhr.status !== 200) return;
                        try {
                            var resp = JSON.parse(xhr.responseText);
                            if (resp.success && resp.data && typeof resp.data.html === 'string') {
                                body.innerHTML = resp.data.html;
                                if (resp.data.count > 0) {
                                    if (table) table.style.display = 'table';
                                    if (empty) empty.style.display = 'none';
                                }
                            }
                        } catch (e) {}
                    };
                    xhr.send('action=wpmm_refresh_attack_stream&nonce=<?php echo esc_js(wp_create_nonce('wpmm_refresh_attack_stream')); ?>');
                }
                setInterval(function(){ if (document.visibilityState === 'visible') refresh(); }, 30000);
            })();
            <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>

            <h3 class="wpmm-s-062d4a8">Top Threats</h3>
            <?php $wpmm_top = WPMM_Attack_Stream::get_top_threats(10); ?>
            <div class="wpmm-s-cf36033">
                <div>
                    <strong class="wpmm-s-6b9c179">Top Attacking IPs</strong>
                    <?php if (empty($wpmm_top['top_ips'])): ?>
                        <p class="wpmm-all-clean wpmm-s-6b9c179">None recorded.</p>
                    <?php else: ?>
                        <table class="wp-list-table widefat fixed striped"><tbody>
                        <?php foreach ($wpmm_top['top_ips'] as $wpmm_ip => $wpmm_count): ?>
                            <tr><td class="wpmm-mono wpmm-s-8b68521"><?php echo esc_html($wpmm_ip); ?></td><td class="wpmm-s-f6e3d7f"><?php echo (int) $wpmm_count; ?></td></tr>
                        <?php endforeach; ?>
                        </tbody></table>
                    <?php endif; ?>
                </div>
                <div>
                    <strong class="wpmm-s-6b9c179">Top Attack Types</strong>
                    <?php if (empty($wpmm_top['top_types'])): ?>
                        <p class="wpmm-all-clean wpmm-s-6b9c179">None recorded.</p>
                    <?php else: ?>
                        <table class="wp-list-table widefat fixed striped"><tbody>
                        <?php foreach ($wpmm_top['top_types'] as $wpmm_type => $wpmm_count): ?>
                            <tr><td class="wpmm-s-8b68521"><?php echo esc_html($wpmm_type); ?></td><td class="wpmm-s-f6e3d7f"><?php echo (int) $wpmm_count; ?></td></tr>
                        <?php endforeach; ?>
                        </tbody></table>
                    <?php endif; ?>
                </div>
                <div>
                    <strong class="wpmm-s-6b9c179">Top Countries by Attacks</strong>
                    <?php if (empty($wpmm_top['top_countries'])): ?>
                        <p class="wpmm-all-clean wpmm-s-6b9c179">None recorded.</p>
                    <?php else: ?>
                        <table class="wp-list-table widefat fixed striped"><tbody>
                        <?php foreach ($wpmm_top['top_countries'] as $wpmm_country => $wpmm_count): ?>
                            <tr><td class="wpmm-s-8b68521"><?php echo esc_html($wpmm_country); ?></td><td class="wpmm-s-f6e3d7f"><?php echo (int) $wpmm_count; ?></td></tr>
                        <?php endforeach; ?>
                        </tbody></table>
                    <?php endif; ?>
                </div>
                <div>
                    <strong class="wpmm-s-6b9c179">Top Targeted Endpoints</strong>
                    <?php if (empty($wpmm_top['top_endpoints'])): ?>
                        <p class="wpmm-all-clean wpmm-s-6b9c179">None recorded.</p>
                    <?php else: ?>
                        <table class="wp-list-table widefat fixed striped"><tbody>
                        <?php foreach ($wpmm_top['top_endpoints'] as $wpmm_endpoint => $wpmm_count): ?>
                            <tr><td class="wpmm-s-8b68521"><?php echo esc_html($wpmm_endpoint); ?></td><td class="wpmm-s-f6e3d7f"><?php echo (int) $wpmm_count; ?></td></tr>
                        <?php endforeach; ?>
                        </tbody></table>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <h3>Recent Incidents</h3>
        <?php $recent_incidents_list = array_slice($all_open_incidents, 0, 5); ?>
        <?php if (empty($recent_incidents_list)): ?>
            <p class="wpmm-all-clean">No incidents recorded yet.</p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>Incident</th><th>Severity</th><th>Status</th><th>Date</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($recent_incidents_list as $inc): ?>
                    <tr>
                        <td><?php echo esc_html($inc['title']); ?></td>
                        <td><?php echo wp_kses(self::severity_badge($inc['severity']), WPMM_Kses::allowed()); ?></td>
                        <td><?php echo esc_html(ucfirst($inc['status'])); ?></td>
                        <td class="wpmm-s-8b68521"><?php echo esc_html($inc['first_seen']); ?></td>
                        <td><a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=incidents&incident_id=' . (int) $inc['id'])); ?>">View Incident &rarr;</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="wpmm-stat-cards">
            <div class="wpmm-stat-card <?php echo $persistence_open > 0 ? 'wpmm-warn' : 'wpmm-ok'; ?>"><div class="wpmm-stat-number"><?php echo (int) $persistence_open; ?></div><div class="wpmm-stat-label">Persistence Findings</div></div>
            <div class="wpmm-stat-card <?php echo $vuln_summary['outdated'] > 0 ? 'wpmm-warn' : 'wpmm-ok'; ?>"><div class="wpmm-stat-number"><?php echo (int) $vuln_summary['outdated']; ?></div><div class="wpmm-stat-label">Outdated Components</div></div>
            <div class="wpmm-stat-card <?php echo $config_open > 0 ? 'wpmm-warn' : 'wpmm-ok'; ?>"><div class="wpmm-stat-number"><?php echo (int) $config_open; ?></div><div class="wpmm-stat-label">Configuration Issues</div></div>
            <div class="wpmm-stat-card <?php echo $admin_flags > 0 ? 'wpmm-warn' : 'wpmm-ok'; ?>"><div class="wpmm-stat-number"><?php echo (int) $admin_flags; ?></div><div class="wpmm-stat-label">Flagged Admin Accounts</div></div>
        </div>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:16px 0;">
            <?php wp_nonce_field('wpmm_run_correlation'); ?>
            <input type="hidden" name="action" value="wpmm_run_correlation">
            <button type="submit" class="button button-primary">Run Correlation Now</button>
        </form>
        <?php if (isset($_GET['correlated'])): ?>
            <div class="notice notice-success"><p>Correlation complete - <?php echo isset($_GET['created']) ? absint(wp_unslash($_GET['created'])) : 0; ?> new incident(s) created from existing evidence.</p></div>
        <?php endif; ?>
        <?php if (isset($_GET['saved'])): ?>
            <div class="notice notice-success"><p>Setting saved.</p></div>
        <?php endif; ?>

        <div class="wpmm-info-box">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_auto_block_setting'); ?>
                <input type="hidden" name="action" value="wpmm_save_auto_block_setting">
                <label>
                    <input type="checkbox" name="enabled" value="1" <?php checked(get_option('wpmm_incident_auto_block_critical', true)); ?> onchange="this.form.submit()">
                    <strong>Automated Response Policy:</strong> automatically block every source IP involved in a <strong>Critical</strong> incident (Low/Medium/High incidents are never auto-blocked - only logged/notified). Skips private/reserved IPs and IPs already blocked. Every automatic block is logged to the Activity Log.
                </label>
            </form>
        </div>

        <?php if (class_exists('WPMM_Security_Control_Watchdog')): ?>
            <?php $wpmm_disable_events = WPMM_Security_Control_Watchdog::get_recent_disable_events(10); ?>
            <div class="wpmm-info-box" style="<?php echo empty($wpmm_disable_events) ? '' : 'border-color:var(--wpmm-danger,#dc2626);'; ?>">
                <p><strong>Security Control Tamper Watchdog</strong> - watches this plugin's own critical protections (WAF, 2FA, containment, and others) in real time and immediately logs and alerts if one is ever turned off unexpectedly. Turning a protection ON is never flagged - only OFF transitions are.</p>
                <?php if (empty($wpmm_disable_events)): ?>
                    <p class="wpmm-all-clean">No security controls have been disabled - nothing to review.</p>
                <?php else: ?>
                    <table class="wp-list-table widefat fixed striped wpmm-s-5371db1">
                        <thead><tr><th>Control</th><th>Disabled By</th><th>When</th></tr></thead>
                        <tbody>
                        <?php foreach ($wpmm_disable_events as $ev): ?>
                            <tr>
                                <td><?php echo esc_html($ev['label']); ?></td>
                                <td><?php echo esc_html($ev['actor']); ?></td>
                                <td class="wpmm-s-8b68521"><?php echo esc_html($ev['time']); ?> UTC</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (class_exists('WPMM_WPCLI_Guard')): ?>
            <?php $wpmm_wpcli_actions = WPMM_WPCLI_Guard::get_recent_actions(10); ?>
            <div class="wpmm-info-box">
                <p><strong>WP-CLI Persistence Guard</strong> - this plugin's own WAF and rate-limiting only ever see HTTP requests; an attacker with shell access (via a webshell, compromised SSH key, etc.) could bypass them entirely using WP-CLI. This surfaces privileged changes (new users, role changes, plugin/theme changes, cron modifications) made specifically through WP-CLI, distinct from the same changes made via a normal web request.</p>
                <?php if (empty($wpmm_wpcli_actions)): ?>
                    <p class="wpmm-all-clean">No privileged changes made via WP-CLI recorded yet.</p>
                <?php else: ?>
                    <table class="wp-list-table widefat fixed striped wpmm-s-5371db1">
                        <thead><tr><th>Category</th><th>Description</th><th>When</th></tr></thead>
                        <tbody>
                        <?php foreach ($wpmm_wpcli_actions as $a): ?>
                            <tr>
                                <td><?php echo esc_html(str_replace('_', ' ', ucfirst($a['category']))); ?></td>
                                <td class="wpmm-s-ea8bbc8"><?php echo esc_html($a['description']); ?></td>
                                <td class="wpmm-s-8b68521"><?php echo esc_html(gmdate('Y-m-d H:i:s', $a['time'])); ?> UTC</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (class_exists('WPMM_Self_Audit')): ?>
            <div class="wpmm-info-box">
                <p><strong>Automated Self-Audit</strong> - scans this plugin's own installed code weekly for the same vulnerability classes checked during development (admin-post handlers missing capability/nonce checks, unescaped output of user input). This never modifies or blocks anything - it exists to catch a genuine future regression automatically.</p>
            </div>
            <?php $wpmm_audit_last_run = WPMM_Self_Audit::get_last_run(); ?>
            <?php $wpmm_audit_results = WPMM_Self_Audit::get_last_results(); ?>
            <?php if (!$wpmm_audit_last_run): ?>
                <p class="wpmm-all-clean">Self-audit has not run yet - it will run automatically within the next 24 hours, or check back after the weekly schedule.</p>
            <?php elseif (empty($wpmm_audit_results)): ?>
                <p class="wpmm-all-clean">Last run: <?php echo esc_html($wpmm_audit_last_run); ?> UTC - no issues found.</p>
            <?php else: ?>
                <p class="wpmm-s-5d1cb28">Last run: <?php echo esc_html($wpmm_audit_last_run); ?> UTC</p>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Severity</th><th>Category</th><th>Details</th><th>File</th></tr></thead>
                    <tbody>
                    <?php foreach ($wpmm_audit_results as $wpmm_ai): ?>
                        <tr>
                            <td><span class="wpmm-badge <?php echo $wpmm_ai['severity'] === 'critical' ? 'wpmm-badge-critical' : 'wpmm-badge-high'; ?>"><?php echo esc_html(ucfirst($wpmm_ai['severity'])); ?></span></td>
                            <td class="wpmm-s-c73c410"><?php echo esc_html(str_replace('_', ' ', $wpmm_ai['category'])); ?></td>
                            <td class="wpmm-s-6b9c179"><?php echo esc_html($wpmm_ai['message']); ?></td>
                            <td class="wpmm-s-8b68521"><code><?php echo esc_html($wpmm_ai['file']); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (class_exists('WPMM_CVE_Correlation')): ?>
            <div class="wpmm-info-box">
                <p><strong>Live CVE Correlation</strong> - checks every active plugin and theme's genuine installed version against the free, community WPVulnerability.net database for a specific, matching, named CVE - not just "an update is available". This is deliberately distinct from the outdated-software check elsewhere: a plugin can be fully up to date and still have zero CVE matches here, or be one version behind and have a serious one.</p>
            </div>
            <?php $wpmm_cve_last_scan = WPMM_CVE_Correlation::get_last_scan(); ?>
            <?php $wpmm_cve_findings = WPMM_CVE_Correlation::get_findings(); ?>
            <?php if (!$wpmm_cve_last_scan): ?>
                <p class="wpmm-all-clean">CVE correlation has not run yet - it will run automatically within the next few hours.</p>
            <?php elseif (empty($wpmm_cve_findings)): ?>
                <p class="wpmm-all-clean">Last checked: <?php echo esc_html($wpmm_cve_last_scan); ?> UTC - no installed component's exact version matched a known CVE.</p>
            <?php else: ?>
                <p class="wpmm-s-5d1cb28">Last checked: <?php echo esc_html($wpmm_cve_last_scan); ?> UTC</p>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Severity</th><th>Component</th><th>Installed</th><th>CVE</th><th>Description</th></tr></thead>
                    <tbody>
                    <?php foreach ($wpmm_cve_findings as $wpmm_cf): ?>
                        <tr>
                            <td><span class="wpmm-badge <?php echo $wpmm_cf['severity'] === 'critical' ? 'wpmm-badge-critical' : ($wpmm_cf['severity'] === 'high' ? 'wpmm-badge-high' : 'wpmm-badge-offline'); ?>"><?php echo esc_html(ucfirst($wpmm_cf['severity'])); ?></span></td>
                            <td class="wpmm-s-6b9c179"><?php echo esc_html($wpmm_cf['component_name']); ?> <span class="wpmm-s-a4a3441">(<?php echo esc_html($wpmm_cf['component_type']); ?>)</span></td>
                            <td class="wpmm-s-c73c410"><code><?php echo esc_html($wpmm_cf['installed_version']); ?></code></td>
                            <td class="wpmm-s-c73c410">
                                <?php if (!empty($wpmm_cf['cve_link'])): ?>
                                    <a href="<?php echo esc_url($wpmm_cf['cve_link']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($wpmm_cf['cve_id']); ?></a>
                                <?php else: ?>
                                    <?php echo esc_html($wpmm_cf['cve_id']); ?>
                                <?php endif; ?>
                            </td>
                            <td class="wpmm-s-c73c410"><?php echo esc_html($wpmm_cf['cve_title']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (class_exists('WPMM_Bundled_Dependency_Scanner')): ?>
            <?php self::pro_section('bundled_js_scan', 'section_bundled_js_scan'); ?>
        <?php endif; ?>

        <?php if (class_exists('WPMM_Playbook_Engine')): ?>
            <?php self::pro_section('soar_playbooks', 'section_soar_playbooks'); ?>
        <?php endif; ?>

        <?php if (class_exists('WPMM_Community_Blocklist')): ?>
            <?php self::pro_section('community_blocklist', 'section_community_blocklist'); ?>
        <?php endif; ?>

        <?php if (class_exists('WPMM_Retention_Policy')): ?>
            <?php if (isset($_GET['retention_saved'])): ?><div class="notice notice-success is-dismissible"><p>Retention policy saved.</p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p><strong>Data Retention</strong> - keeps this plugin's own raw event-log tables (firewall events, login attempts, file-integrity events, honeypot hits, WAF events, and similar) from growing without bound, by removing entries older than the configured period. This deliberately never touches findings, incidents, baselines, or the immutable Activity Log - only raw, high-volume event history that has no ongoing evidentiary value once its window passes.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_save_retention_policy'); ?>
                    <input type="hidden" name="action" value="wpmm_save_retention_policy">
                    <label>Keep event-log data for:
                        <select name="days">
                            <?php foreach (WPMM_Retention_Policy::ALLOWED_DAYS as $d): ?>
                                <option value="<?php echo (int) $d; ?>" <?php selected(WPMM_Retention_Policy::get_retention_days(), $d); ?>><?php echo (int) $d; ?> days</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="button button-primary wpmm-s-610601b">Save</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['containment_saved'])): ?><div class="notice notice-success is-dismissible"><p>Containment policy saved.</p></div><?php endif; ?>
        <div class="wpmm-info-box">
            <p><strong>Automatic Attack Containment</strong> - a stronger response than IP-blocking alone, for High and Critical incidents specifically: revoking involved users' sessions, triggering a full scan, and - at Critical severity only - suspending involved accounts outright and running a core-integrity scan. Deliberately opt-in and off by default: this takes real, disruptive action (logging out a user, suspending a login) automatically, so a site owner should decide to enable it rather than have it silently active.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_containment_policy'); ?>
                <input type="hidden" name="action" value="wpmm_save_containment_policy">
                <div class="wpmm-toggle-row">
                    <label class="wpmm-toggle-switch">
                        <input type="checkbox" name="enabled" value="1" <?php checked(class_exists('WPMM_Incident_Containment') && WPMM_Incident_Containment::is_enabled()); ?>>
                        <span class="wpmm-toggle-slider"></span>
                    </label>
                    <div class="wpmm-toggle-label">
                        <strong>Enable automatic attack containment</strong>
                        <span>High: block IPs + revoke sessions + full scan. Critical: also suspend involved accounts + core-integrity scan + immediate notification.</span>
                    </div>
                </div>
                <label class="wpmm-s-9917abf">Policy:
                    <select name="policy">
                        <option value="log_only" <?php selected(class_exists('WPMM_Incident_Containment') ? WPMM_Incident_Containment::get_policy() : 'standard', 'log_only'); ?>>Log only (no automatic actions)</option>
                        <option value="standard" <?php selected(class_exists('WPMM_Incident_Containment') ? WPMM_Incident_Containment::get_policy() : 'standard', 'standard'); ?>>Standard (as described above)</option>
                        <option value="aggressive" <?php selected(class_exists('WPMM_Incident_Containment') ? WPMM_Incident_Containment::get_policy() : 'standard', 'aggressive'); ?>>Aggressive (reserved for future finer-grained levels)</option>
                    </select>
                </label>
                <button type="submit" class="button button-primary wpmm-s-5371db1">Save Settings</button>
            </form>
        </div>

<p class="description">Recommendations below are based only on findings this plugin has actually detected on this site.</p>
        <h2>Security Recommendations</h2>
        <?php
        $recs = [];
        if ($vuln_summary['outdated'] > 0) $recs[] = ['high', $vuln_summary['outdated'] . ' outdated component(s) - update from the Vulnerabilities tab.'];
        if ($persistence_open > 0) $recs[] = ['critical', $persistence_open . ' unreviewed persistence finding(s) - review on the Persistence Scanner tab.'];
        if ($config_open > 0) $recs[] = ['medium', $config_open . ' configuration issue(s) - review on the Configuration Security tab.'];
        if ($admin_flags > 0) $recs[] = ['medium', "$admin_flags administrator account(s) flagged for review - see User Security."];
        if (empty($recs)) : ?>
            <p class="wpmm-all-clean">No open recommendations right now.</p>
        <?php else: foreach ($recs as [$sev, $text]): ?>
            <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($sev); ?>">
                <?php echo wp_kses(self::severity_badge($sev), WPMM_Kses::allowed()); ?>
                <p class="wpmm-s-d431697"><?php echo esc_html($text); ?></p>
            </div>
        <?php endforeach; endif;

$lockdown_active = class_exists('WPMM_Lockdown') && WPMM_Lockdown::is_active();
        $planned = class_exists('WPMM_Lockdown') ? WPMM_Lockdown::get_planned_changes() : [];
        ?>
        <h2 class="wpmm-s-47c857f">Emergency Lockdown</h2>
        <?php if (isset($_GET['lockdown_activated'])): ?><div class="notice notice-success"><p>Emergency Lockdown activated.</p></div><?php endif; ?>
        <?php if (isset($_GET['lockdown_rolled_back'])): ?><div class="notice notice-success"><p>Lockdown rolled back - settings restored.</p></div><?php endif; ?>

        <?php if ($lockdown_active): ?>
            <div class="wpmm-finding-card wpmm-severity-critical">
                <div class="wpmm-finding-header"><span class="wpmm-badge wpmm-badge-critical">LOCKDOWN ACTIVE</span></div>
                <p class="wpmm-s-d431697">Emergency Lockdown is currently active on this site. All changes are reversible.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Roll back Emergency Lockdown and restore the previous settings?');">
                    <?php wp_nonce_field('wpmm_rollback_lockdown'); ?>
                    <input type="hidden" name="action" value="wpmm_rollback_lockdown">
                    <button type="submit" class="button button-primary">Rollback Lockdown</button>
                </form>
            </div>
        <?php else: ?>
            <div class="wpmm-info-box">
                <p>For when this site is actively under attack or suspected compromised. This is a manual, deliberate action - nothing here happens automatically. Every change is reversible with one click.</p>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Activate Emergency Lockdown with the selected changes? You can roll this back at any time.');">
                <?php wp_nonce_field('wpmm_activate_lockdown'); ?>
                <input type="hidden" name="action" value="wpmm_activate_lockdown">
                <p><strong>Exactly what will change:</strong></p>
                <?php foreach ($planned as $key => $item): ?>
                    <label class="wpmm-s-1b539b9">
                        <input type="checkbox" name="changes[]" value="<?php echo esc_attr($key); ?>" <?php checked(!$item['currently_on']); ?> <?php disabled($item['currently_on']); ?>>
                        <?php echo esc_html($item['label']); ?>
                        <?php if ($item['currently_on']): ?><span class="wpmm-badge wpmm-badge-ok">Already on</span><?php endif; ?>
                    </label>
                <?php endforeach; ?>
                <button type="submit" class="button button-link-delete wpmm-s-5371db1">Activate Emergency Lockdown</button>
            </form>
        <?php endif; ?>
        <?php
    }

    protected static function render_security_center_threat_intel() {
        $indicators = class_exists('WPMM_Threat_Intel') ? WPMM_Threat_Intel::get_indicators() : [];
        $last_check = get_option('wpmm_threat_intel_last_check', '');
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:16px 0;">
            <?php wp_nonce_field('wpmm_check_campaigns'); ?>
            <input type="hidden" name="action" value="wpmm_check_campaigns">
            <button type="submit" class="button button-primary">Check for Attack Campaigns</button>
        </form>
        <p class="description">Last checked: <?php echo $last_check ? esc_html($last_check) . ' UTC' : 'Never'; ?>. Cross-site checks only work for sites monitored in agent mode (this plugin installed on them too).</p>

        <table class="wp-list-table widefat fixed striped">
            <thead><tr><th>Indicator</th><th>Type</th><th>Status</th><th>Threat Score</th><th>Affected Sites</th><th>Events</th><th>First Seen</th><th>Last Seen</th></tr></thead>
            <tbody>
            <?php if (empty($indicators)): ?><tr><td colspan="8">No threat indicators recorded yet.</td></tr><?php endif; ?>
            <?php foreach ($indicators as $ind): ?>
                <tr>
                    <td><code><?php echo esc_html($ind['indicator_value']); ?></code></td>
                    <td><?php echo esc_html(strtoupper($ind['indicator_type'])); ?></td>
                    <td><?php echo $ind['status'] === 'confirmed_malicious' ? '<span class="wpmm-badge wpmm-badge-critical">Confirmed</span>' : '<span class="wpmm-badge wpmm-badge-medium">' . esc_html(ucfirst($ind['status'])) . '</span>'; ?></td>
                    <td><?php echo (int) $ind['threat_score']; ?></td>
                    <td><?php echo (int) $ind['affected_websites']; ?><?php echo (int) $ind['affected_websites'] >= 2 ? ' &#9888;' : ''; ?></td>
                    <td><?php echo (int) $ind['event_count']; ?></td>
                    <td class="wpmm-s-8b68521"><?php echo esc_html($ind['first_seen']); ?></td>
                    <td class="wpmm-s-8b68521"><?php echo esc_html($ind['last_seen']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    protected static function render_security_center_incidents() {
        $incident_id = isset($_GET['incident_id']) ? (int) $_GET['incident_id'] : 0;
        if ($incident_id) {
            self::render_incident_detail($incident_id);
            return;
        }

        $status_filter = isset($_GET['status']) ? sanitize_key($_GET['status']) : 'open';
        $incidents = class_exists('WPMM_Incident') ? WPMM_Incident::get_incidents($status_filter === 'all' ? null : $status_filter) : [];
        ?>
        <div class="wpmm-filter-tabs">
            <a href="?page=wpmm-security-hub&tab=security-center&subtab=incidents&status=open" class="<?php echo $status_filter === 'open' ? 'active' : ''; ?>">Open</a>
            <a href="?page=wpmm-security-hub&tab=security-center&subtab=incidents&status=all" class="<?php echo $status_filter === 'all' ? 'active' : ''; ?>">All</a>
            <a href="?page=wpmm-security-hub&tab=security-center&subtab=incidents&status=investigating" class="<?php echo $status_filter === 'investigating' ? 'active' : ''; ?>">Investigating</a>
            <a href="?page=wpmm-security-hub&tab=security-center&subtab=incidents&status=contained" class="<?php echo $status_filter === 'contained' ? 'active' : ''; ?>">Contained</a>
            <a href="?page=wpmm-security-hub&tab=security-center&subtab=incidents&status=resolved" class="<?php echo $status_filter === 'resolved' ? 'active' : ''; ?>">Resolved</a>
        </div>
        <?php if ($status_filter === 'open'): ?>
            <p class="description">Showing only open incidents - marking one Investigating, Contained, Resolved, or a False Positive moves it out of this view. Use the "All" tab to see everything.</p>
        <?php endif; ?>

        <?php if (empty($incidents)): ?>
            <p class="wpmm-all-clean">No incidents<?php echo $status_filter ? ' in this filter' : ' - run correlation from the Overview tab to check for any based on current evidence'; ?>.</p>
        <?php endif; ?>

        <?php foreach ($incidents as $inc):
            $ips = json_decode($inc['source_ips'], true) ?: [];
            $types = json_decode($inc['signal_types'], true) ?: [];
        ?>
            <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($inc['severity']); ?>">
                <div class="wpmm-finding-header">
                    <?php echo wp_kses(self::severity_badge($inc['severity']), WPMM_Kses::allowed()); ?>
                    <span class="wpmm-s-885e49b">Risk <?php echo (int) $inc['risk_score']; ?>/100 &middot; Confidence: <?php echo esc_html(ucfirst($inc['confidence'])); ?> &middot; Status: <?php echo esc_html(ucfirst($inc['status'])); ?></span>
                </div>
                <div class="wpmm-finding-path"><?php echo esc_html($inc['title']); ?></div>
                <div class="wpmm-finding-reason">Signals: <?php echo esc_html(implode(', ', $types)); ?></div>
                <?php if (!empty($ips)): ?><div class="wpmm-finding-meta">Source IP(s): <?php echo esc_html(implode(', ', $ips)); ?></div><?php endif; ?>
                <div class="wpmm-finding-meta">First seen: <?php echo esc_html($inc['first_seen']); ?> | Last seen: <?php echo esc_html($inc['last_seen']); ?> UTC</div>
                <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=incidents&incident_id=' . (int) $inc['id'])); ?>">Investigate &rarr;</a>
            </div>
        <?php endforeach;
    }

    protected static function render_incident_detail($incident_id) {
        $inc = WPMM_Incident::get_incident($incident_id);
        if (!$inc) { echo '<p>Incident not found.</p>'; return; }

        $evidence = WPMM_Incident::get_evidence($incident_id);
        $attack_path = WPMM_Incident::get_attack_path($incident_id);
        $timeline = WPMM_Incident::get_incident_timeline($incident_id);
        $snapshots = WPMM_Incident::get_snapshots($incident_id);
        ?>
        <p><a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=incidents')); ?>">&larr; Back to Incidents</a></p>

        <?php if (isset($_GET['action_done'])): ?><div class="notice notice-success"><p>Action completed and logged to the Activity Log.</p></div><?php endif; ?>
        <?php if (isset($_GET['report_sent'])): ?><div class="notice notice-success"><p>Incident report emailed.</p></div><?php endif; ?>
        <?php if (class_exists('WPMM_Notifications')): ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:10px;">
                <?php wp_nonce_field('wpmm_send_incident_report'); ?>
                <input type="hidden" name="action" value="wpmm_send_incident_report">
                <input type="hidden" name="incident_id" value="<?php echo (int) $incident_id; ?>">
                <button type="submit" class="button">Email This Incident Report</button>
            </form>
        <?php endif; ?>

        <?php if (class_exists('WPMM_Incident') && WPMM_Plans::allows('forensic_bundle')): ?>
            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=wpmm_download_forensic_bundle&incident_id=' . (int) $incident_id), 'wpmm_download_forensic_bundle')); ?>" class="button" style="margin-bottom:10px;">Download Forensic Evidence Bundle (.json)</a>
        <?php endif; ?>

        <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($inc['severity']); ?>">
            <div class="wpmm-finding-header">
                <?php echo wp_kses(self::severity_badge($inc['severity']), WPMM_Kses::allowed()); ?>
                <span class="wpmm-s-885e49b">Confidence: <?php echo esc_html(ucfirst($inc['confidence'])); ?></span>
            </div>
            <div class="wpmm-finding-path wpmm-s-2592cc7"><?php echo esc_html($inc['title']); ?></div>
        </div>

        <div class="wpmm-stat-cards">
            <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo (int) $inc['risk_score']; ?></div><div class="wpmm-stat-label">Risk Score</div></div>
            <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-2592cc7"><?php echo esc_html(ucfirst($inc['status'])); ?></div><div class="wpmm-stat-label">Status</div></div>
            <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-3044b60"><?php echo esc_html($inc['first_seen']); ?></div><div class="wpmm-stat-label">First Seen</div></div>
            <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-3044b60"><?php echo esc_html($inc['last_seen']); ?></div><div class="wpmm-stat-label">Last Seen</div></div>
        </div>

        <?php $wpmm_kill_chain_stages = json_decode($inc['kill_chain_stages'] ?? '[]', true) ?: []; ?>
        <?php if (!empty($wpmm_kill_chain_stages)): ?>
            <h2>Attack Kill Chain</h2>
            <p class="description">Which stages of a genuine attack progression this incident's own signals have been observed in - mapped from this plugin's existing detections, not a separate detection system.</p>
            <div class="wpmm-s-7a64c0e">
                <?php foreach (WPMM_Incident::KILL_CHAIN_STAGES as $wpmm_stage):
                    $wpmm_hit = in_array($wpmm_stage, $wpmm_kill_chain_stages, true);
                ?>
                    <div style="padding:8px 14px; border-radius:20px; font-size:12px; font-weight:600; <?php echo $wpmm_hit ? 'background:var(--wpmm-danger-light,#fee2e2); color:var(--wpmm-danger,#dc2626); border:1px solid var(--wpmm-danger,#dc2626);' : 'background:var(--wpmm-bg-soft,#f8fafc); color:var(--wpmm-muted,#94a3b8); border:1px solid var(--wpmm-border,#e2e8f0);'; ?>">
                        <?php echo $wpmm_hit ? '&#9679; ' : '&#9675; '; ?><?php echo esc_html($wpmm_stage); ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h2>Attack Timeline</h2>
        <?php foreach ($timeline as $ev): ?>
            <div class="wpmm-s-8025b81">
                <code class="wpmm-s-8b68521"><?php echo esc_html($ev['event_time']); ?></code> &mdash; <?php echo esc_html($ev['description']); ?>
                <span class="wpmm-s-a4a3441">(<?php echo esc_html($ev['event_source']); ?>)</span>
                <?php if ($ev['ip_address']): ?><code class="wpmm-s-8b68521"><?php echo esc_html($ev['ip_address']); ?></code><?php endif; ?>
            </div>
        <?php endforeach; ?>

        <h2>Evidence</h2>
        <table class="wp-list-table widefat fixed striped">
            <tbody>
                <tr><th class="wpmm-s-9578226">Source IP(s)</th><td><?php echo !empty($evidence['ips']) ? esc_html(implode(', ', $evidence['ips'])) : '&mdash;'; ?></td></tr>
                <tr><th>Files Mentioned</th><td><?php echo !empty($evidence['files']) ? esc_html(implode(', ', $evidence['files'])) : '&mdash;'; ?></td></tr>
                <tr><th>Users Mentioned</th><td><?php echo !empty($evidence['users']) ? esc_html(implode(', ', $evidence['users'])) : '&mdash;'; ?></td></tr>
                <tr><th>Domains Mentioned</th><td><?php echo !empty($evidence['domains']) ? esc_html(implode(', ', $evidence['domains'])) : '&mdash;'; ?></td></tr>
            </tbody>
        </table>
        <p class="description">Evidence above is extracted only from this incident's own recorded timeline - nothing here is inferred beyond what those events actually mention.</p>

        <h2>Attack Path</h2>
        <?php if (empty($attack_path)): ?>
            <p>Not enough distinct steps to chart a path.</p>
        <?php else: ?>
            <div class="wpmm-s-7b2788c">
                <?php foreach ($attack_path as $i => $step): ?>
                    <div class="wpmm-s-863ddae">
                        <strong><?php echo esc_html($step['label']); ?></strong><br>
                        <span class="wpmm-s-885e49b"><?php echo esc_html($step['time']); ?></span>
                    </div>
                    <?php if ($i < count($attack_path) - 1): ?><span class="wpmm-s-a4a3441">&rarr;</span><?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h2>Actions</h2>
        <div class="wpmm-inline-form">
            <?php if (!empty($evidence['ips'])): foreach ($evidence['ips'] as $ip): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Block IP <?php echo esc_js($ip); ?>?');">
                    <?php wp_nonce_field('wpmm_incident_action'); ?>
                    <input type="hidden" name="action" value="wpmm_incident_action">
                    <input type="hidden" name="incident_id" value="<?php echo (int) $incident_id; ?>">
                    <input type="hidden" name="incident_action" value="block_ip">
                    <input type="hidden" name="target" value="<?php echo esc_attr($ip); ?>">
                    <button type="submit" class="button button-link-delete">Block IP <?php echo esc_html($ip); ?></button>
                </form>
            <?php endforeach; endif; ?>

            <?php if (!empty($evidence['files'])): foreach ($evidence['files'] as $file): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Quarantine <?php echo esc_js($file); ?>?');">
                    <?php wp_nonce_field('wpmm_incident_action'); ?>
                    <input type="hidden" name="action" value="wpmm_incident_action">
                    <input type="hidden" name="incident_id" value="<?php echo (int) $incident_id; ?>">
                    <input type="hidden" name="incident_action" value="quarantine_file">
                    <input type="hidden" name="target" value="<?php echo esc_attr($file); ?>">
                    <button type="submit" class="button button-link-delete">Quarantine <?php echo esc_html($file); ?></button>
                </form>
            <?php endforeach; endif; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_incident_action'); ?>
                <input type="hidden" name="action" value="wpmm_incident_action">
                <input type="hidden" name="incident_id" value="<?php echo (int) $incident_id; ?>">
                <input type="hidden" name="incident_action" value="create_backup">
                <button type="submit" class="button">Create Backup</button>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_incident_action'); ?>
                <input type="hidden" name="action" value="wpmm_incident_action">
                <input type="hidden" name="incident_id" value="<?php echo (int) $incident_id; ?>">
                <input type="hidden" name="incident_action" value="create_snapshot">
                <button type="submit" class="button button-primary">Create Incident Snapshot</button>
            </form>
        </div>

        <?php if (!empty($snapshots)): ?>
            <h3 class="wpmm-s-3ae1f62">Snapshots for This Incident</h3>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>Severity</th><th>Created</th></tr></thead>
                <tbody>
                <?php foreach ($snapshots as $s): ?>
                    <tr><td><?php echo wp_kses(self::severity_badge($s['severity']), WPMM_Kses::allowed()); ?></td><td><?php echo esc_html($s['created_at']); ?> UTC</td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2 class="wpmm-s-062d4a8">Status</h2>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form">
            <?php wp_nonce_field('wpmm_update_incident_status'); ?>
            <input type="hidden" name="action" value="wpmm_update_incident_status">
            <input type="hidden" name="incident_id" value="<?php echo (int) $inc['id']; ?>">
            <button type="submit" name="status" value="investigating" class="button">Mark Investigating</button>
            <button type="submit" name="status" value="contained" class="button">Mark Contained</button>
            <button type="submit" name="status" value="resolved" class="button">Mark Resolved</button>
            <button type="submit" name="status" value="false_positive" class="button">False Positive</button>
        </form>
        <?php
    }

    protected static function render_security_center_forensics() {
        $snapshots = class_exists('WPMM_Incident') ? WPMM_Incident::get_snapshots() : [];
        ?>
        <div class="wpmm-info-box">
            <p>File-level forensics (before/after diffs for a specific change) live on the <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=security-baseline')); ?>">Security Baseline</a> tab. This page covers point-in-time security-state snapshots instead - useful for preserving evidence before you clean up a compromised site.</p>
        </div>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:16px 0;">
            <?php wp_nonce_field('wpmm_incident_action'); ?>
            <input type="hidden" name="action" value="wpmm_incident_action">
            <input type="hidden" name="incident_id" value="0">
            <input type="hidden" name="incident_action" value="create_snapshot">
            <button type="submit" class="button button-primary">Create Incident Snapshot Now</button>
        </form>

        <h2>Snapshots</h2>
        <?php if (empty($snapshots)): ?>
            <p>No snapshots yet.</p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>Incident</th><th>Severity</th><th>Created</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($snapshots as $s): ?>
                    <tr>
                        <td><?php echo $s['incident_id'] ? '#' . (int) $s['incident_id'] : 'Standalone'; ?></td>
                        <td><?php echo wp_kses(self::severity_badge($s['severity']), WPMM_Kses::allowed()); ?></td>
                        <td><?php echo esc_html($s['created_at']); ?> UTC</td>
                        <td><a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=forensics&snapshot_id=' . (int) $s['id'])); ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if (isset($_GET['snapshot_id'])):
            $snap = WPMM_Incident::get_snapshot((int) $_GET['snapshot_id']);
            if ($snap): ?>
                <h2>Snapshot #<?php echo (int) $snap['id']; ?> Detail</h2>
                <p class="description">This snapshot is a read-only historical record - it does not change as your site's live state changes.</p>
                <pre class="wpmm-code-block wpmm-s-305c57e"><?php echo esc_html(wp_json_encode($snap['data'], JSON_PRETTY_PRINT)); ?></pre>
            <?php endif;
        endif;
    }

    public static function render_settings_hub() {
        if (!current_user_can('manage_options')) return;

        $tabs = [
            'user-security' => 'User Security',
            'activity-log'  => 'Activity Log',
            'backups'       => 'Backups',
            'reports'       => 'Reports',
            'general'       => 'Settings',
        ];
        $callbacks = [
            'user-security' => 'render_user_security',
            'activity-log'  => 'render_activity_log',
            'backups'       => 'render_backups',
            'reports'       => 'render_reports',
            'general'       => 'render_settings_all',
        ];

        $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'user-security';
        if (!isset($tabs[$tab])) $tab = 'user-security';

        self::render_hub_tabs('wpmm-settings-hub', $tabs, $tab);
        call_user_func([__CLASS__, $callbacks[$tab]]);
    }

    public static function render_multisite_overview() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('multisite_hub')) return WPMM_Pro_Admin::render_multisite_overview();
        self::pro_unavailable('multisite_hub', false);
    }

public static function render_dashboard() {
        if (class_exists('WPMM_V2_Dashboard')) {
            WPMM_V2_Dashboard::render();
        }
    }

    public static function render_dashboard_legacy() {
        if (!current_user_can('manage_options')) return;

        $summary = WPMM_Scanner::get_summary();
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('shield', 'Silent Threads Security', 'Scan, monitor, and protect this WordPress site.'); ?>

            <?php if (class_exists('WPMM_Hub') && WPMM_Hub::is_enabled()): self::render_multisite_overview(); endif; ?>

            <?php
            $active_ips = count(WPMM_Firewall::get_blocked_ips());
            $security_features = 1; 
            if (get_option('wpmm_2fa_enabled')) $security_features++;
            if (class_exists('WPMM_Login_URL') && WPMM_Login_URL::is_enabled()) $security_features++;
            if ($summary['last_scan']) $security_features++;
            $firewall_score = round(($security_features / 4) * 100);
            $scan_score = $summary['active_issues'] === 0 ? 100 : max(20, 100 - ($summary['critical_issues'] * 30) - ($summary['active_issues'] * 10));
            $attack_surface_data = class_exists('WPMM_Attack_Surface') ? WPMM_Attack_Surface::get_score() : null;
            $attack_surface_score = $attack_surface_data['score'] ?? null;
            $hardening_score = class_exists('WPMM_Hardening') ? WPMM_Hardening::get_score() : ['percent' => 0, 'on' => 0, 'total' => 0];
            ?>
            <div class="wpmm-gauge-row">
                <?php WPMM_Charts::render_gauge($firewall_score, 'Firewall', 'Security features active', '#B58A45'); ?>
                <?php WPMM_Charts::render_gauge($scan_score, 'Scan', $summary['active_issues'] === 0 ? 'No active issues' : $summary['active_issues'] . ' active issue(s)', $scan_score < 60 ? '#dc2626' : '#16a34a'); ?>
                <?php if ($attack_surface_score !== null): ?>
                    <?php WPMM_Charts::render_gauge((int) $attack_surface_score, 'Attack Surface', 'Exposure score', $attack_surface_score < 60 ? '#dc2626' : '#16a34a'); ?>
                <?php endif; ?>
                <?php WPMM_Charts::render_gauge((int) $hardening_score['percent'], 'Hardening Score', $hardening_score['on'] . ' of ' . $hardening_score['total'] . ' checks enabled', $hardening_score['percent'] < 60 ? '#dc2626' : '#16a34a'); ?>
            </div>

            <h2>This Website (<?php echo esc_html($summary['site_url']); ?>)</h2>
            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card <?php echo $summary['active_issues'] > 0 ? 'wpmm-warn' : 'wpmm-ok'; ?>">
                    <div class="wpmm-stat-number"><?php echo (int) $summary['active_issues']; ?></div>
                    <div class="wpmm-stat-label">Active Issues</div>
                </div>
                <div class="wpmm-stat-card <?php echo $summary['critical_issues'] > 0 ? 'wpmm-critical' : 'wpmm-ok'; ?>">
                    <div class="wpmm-stat-number"><?php echo (int) $summary['critical_issues']; ?></div>
                    <div class="wpmm-stat-label">Critical Issues</div>
                </div>
                <div class="wpmm-stat-card">
                    <div class="wpmm-stat-number wpmm-s-2592cc7">
                        <?php echo $summary['last_scan'] ? esc_html($summary['last_scan']) . ' UTC' : 'Never'; ?>
                    </div>
                    <div class="wpmm-stat-label">Last Scan</div>
                </div>
            </div>

            <div class="wpmm-s-47100cf" id="wpmm-scan-all-wrap">
                <button type="button" id="wpmm-scan-all-btn" class="button button-primary">Scan All Website</button>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-findings')); ?>" class="button">View Findings</a>

                <div id="wpmm-scan-progress" class="wpmm-scan-progress-panel wpmm-s-cb45893">
                    <div class="wpmm-scan-progress-header">
                        <span class="wpmm-scan-progress-title">Scanning your website</span>
                        <span class="wpmm-scan-progress-count" id="wpmm-scan-count">0 / <?php echo 0; ?></span>
                    </div>
                    <div class="wpmm-scan-circles-row" id="wpmm-scan-circles"></div>
                    <div class="wpmm-scan-current-label" id="wpmm-scan-current-label">Preparing scan...</div>
                </div>
            </div>
        <?php ob_start(); ?>
            (function() {
                var steps = [
                    { key: 'malware',        label: 'Malware Scan',           icon: 'bug' },
                    { key: 'js_malware',     label: 'JS & Skimmer',           icon: 'terminal' },
                    { key: 'database',       label: 'Database Scan',         icon: 'database' },
                    { key: 'attack_surface', label: 'Attack Surface',        icon: 'radar' },
                    { key: 'vulnerabilities', label: 'Vulnerabilities',      icon: 'alert-triangle' },
                    { key: 'persistence',    label: 'Persistence',           icon: 'folder-lock' },
                    { key: 'configuration',  label: 'Configuration',         icon: 'settings' },
                    { key: 'secrets',        label: 'Secret Scanner',        icon: 'key-round' },
                    { key: 'steganography',  label: 'Media Files',           icon: 'files' },
                    { key: 'correlation',    label: 'Security Intelligence', icon: 'activity' }
                ];
                var iconSvg = {
                    'bug': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('bug', 20)), WPMM_Kses::allowed()); ?>',
                    'terminal': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('terminal', 20)), WPMM_Kses::allowed()); ?>',
                    'database': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('database', 20)), WPMM_Kses::allowed()); ?>',
                    'radar': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('radar', 20)), WPMM_Kses::allowed()); ?>',
                    'alert-triangle': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('alert-triangle', 20)), WPMM_Kses::allowed()); ?>',
                    'folder-lock': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('folder-lock', 20)), WPMM_Kses::allowed()); ?>',
                    'settings': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('settings', 20)), WPMM_Kses::allowed()); ?>',
                    'key-round': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('key-round', 20)), WPMM_Kses::allowed()); ?>',
                    'files': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('files', 20)), WPMM_Kses::allowed()); ?>',
                    'activity': '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('activity', 20)), WPMM_Kses::allowed()); ?>'
                };
                var checkSvg = '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('shield-check', 12)), WPMM_Kses::allowed()); ?>';
                var xSvg = '<?php echo wp_kses(str_replace("\n", '', WPMM_Icons::get('x', 12)), WPMM_Kses::allowed()); ?>';

                var btn = document.getElementById('wpmm-scan-all-btn');
                var progressWrap = document.getElementById('wpmm-scan-progress');
                var circlesRow = document.getElementById('wpmm-scan-circles');
                var currentLabel = document.getElementById('wpmm-scan-current-label');
                var countLabel = document.getElementById('wpmm-scan-count');

                btn.addEventListener('click', function() {
                    btn.disabled = true;
                    btn.textContent = 'Scanning...';
                    progressWrap.style.display = 'block';
                    circlesRow.innerHTML = '';
                    countLabel.textContent = '0 / ' + steps.length;

                    steps.forEach(function(s) {
                        var circle = document.createElement('div');
                        circle.className = 'wpmm-scan-circle';
                        circle.id = 'wpmm-circle-' + s.key;
                        circle.title = s.label;
                        circle.innerHTML = '<div class="wpmm-scan-circle-icon">' + iconSvg[s.icon] + '</div>'
                            + '<div class="wpmm-scan-circle-badge"></div>'
                            + '<div class="wpmm-scan-circle-label">' + s.label + '</div>';
                        circlesRow.appendChild(circle);
                    });

                    function runStep(i) {
                        if (i >= steps.length) {
                            currentLabel.textContent = 'Scan complete - reloading...';
                            btn.textContent = 'Scan Complete';
                            setTimeout(function() { window.location.reload(); }, 900);
                            return;
                        }
                        var s = steps[i];
                        var circle = document.getElementById('wpmm-circle-' + s.key);
                        circle.className = 'wpmm-scan-circle is-running';
                        currentLabel.textContent = 'Running: ' + s.label + '...';
                        countLabel.textContent = i + ' / ' + steps.length;

                        var body = new URLSearchParams();
                        body.append('action', 'wpmm_scan_step');
                        body.append('step', s.key);
                        body.append('nonce', '<?php echo esc_js(wp_create_nonce('wpmm_scan_step')); ?>');

                        fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
                            .then(function(r) { return r.json(); })
                            .then(function(data) {
                                var ok = data && data.success;
                                var msg = ok ? data.data.message : 'Failed';
                                circle.className = ok ? 'wpmm-scan-circle is-success' : 'wpmm-scan-circle is-error';
                                circle.querySelector('.wpmm-scan-circle-badge').innerHTML = ok ? checkSvg : xSvg;
                                circle.title = s.label + ' - ' + msg;
                                countLabel.textContent = (i + 1) + ' / ' + steps.length;
                                runStep(i + 1);
                            })
                            .catch(function() {
                                circle.className = 'wpmm-scan-circle is-error';
                                circle.querySelector('.wpmm-scan-circle-badge').innerHTML = xSvg;
                                circle.title = s.label + ' - request failed';
                                runStep(i + 1);
                            });
                    }
                    runStep(0);
                });
            })();
            <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>

            <h2>Attacks Blocked (Last 30 Days)</h2>
            <?php WPMM_Charts::render_line_chart(WPMM_Firewall::get_event_series('30days'), '#B58A45'); ?>

            <h2>Firewall Summary</h2>
            <?php $fw_summary = WPMM_Firewall::get_attack_summary(); ?>
            <table class="wp-list-table widefat fixed striped wpmm-summary-table">
                <thead><tr><th></th><th>Complex Attacks</th><th>Brute Force</th><th>XML-RPC Abuse</th><th>WAF Blocks</th><th>Rate Limited</th><th>Total</th></tr></thead>
                <tbody>
                    <?php foreach (['today' => 'Today', 'week' => 'This Week', 'month' => 'This Month'] as $key => $label): $row = $fw_summary[$key]; ?>
                    <tr>
                        <th><?php echo esc_html($label); ?></th>
                        <td><?php echo (int) $row['complex']; ?></td>
                        <td><?php echo (int) $row['brute_force']; ?></td>
                        <td><?php echo (int) $row['xmlrpc_abuse']; ?></td>
                        <td><?php echo (int) ($row['waf'] + $row['waf_suspicious']); ?></td>
                        <td><?php echo (int) $row['rate_limit']; ?></td>
                        <td><strong><?php echo (int) $row['total']; ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <h2>Findings Over Time (Last 30 Days)</h2>
            <?php WPMM_Charts::render_line_chart(self::get_findings_series('30days'), '#dc2626'); ?>

            <h2>User Security</h2>
            <?php
            $admin_scan = class_exists('WPMM_User_Security') ? WPMM_User_Security::scan_admin_accounts() : [];
            $flagged_admins = count(array_filter($admin_scan, function ($a) { return !empty($a['flags']); }));
            $active_sessions = 0;
            foreach (get_users(['fields' => ['ID']]) as $u) {
                $tokens = get_user_meta($u->ID, 'session_tokens', true);
                $active_sessions += is_array($tokens) ? count($tokens) : 0;
            }
            ?>
            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo count($admin_scan); ?></div><div class="wpmm-stat-label">Administrator Accounts</div></div>
                <div class="wpmm-stat-card <?php echo esc_attr($flagged_admins > 0 ? 'wpmm-warn' : 'wpmm-ok'); ?>"><div class="wpmm-stat-number"><?php echo esc_html($flagged_admins); ?></div><div class="wpmm-stat-label">Flagged for Review</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo esc_html($active_sessions); ?></div><div class="wpmm-stat-label">Active Sessions</div></div>
            </div>
            <p><a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-settings-hub&tab=user-security')); ?>" class="button">Manage User Security &rarr;</a></p>

            <h2>Recently Blocked IPs</h2>
            <?php $recent_blocked_ips = array_slice(WPMM_Firewall::get_blocked_ips(), 0, 5); ?>
            <?php if (empty($recent_blocked_ips)): ?>
                <p class="wpmm-all-clean">No IPs currently blocked.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>IP Address</th><th>Country</th><th>Reason</th><th>Since</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent_blocked_ips as $ip):
                        $ip_geo = WPMM_GeoIP::lookup($ip['ip_address']);
                    ?>
                        <tr>
                            <td><code><?php echo esc_html($ip['ip_address']); ?></code></td>
                            <td><?php echo wp_kses(WPMM_GeoIP::flag_img_html($ip_geo['country_code']), WPMM_Kses::allowed()); ?> <?php echo esc_html($ip_geo['country'] ?: 'Unknown'); ?></td>
                            <td class="wpmm-s-6b9c179"><?php echo esc_html($ip['reason']); ?></td>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($ip['created_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <p><a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=firewall')); ?>">View all &amp; manage firewall &rarr;</a></p>

            <h2>This Site At a Glance</h2>
            <?php
            global $wpdb;
            $total_quarantined = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wpmm_quarantine WHERE status = 'quarantined'");
            $total_blocked_ips = count(WPMM_Firewall::get_blocked_ips());
            $open_incidents = class_exists('WPMM_Incident') ? count(WPMM_Incident::get_incidents('open', 100)) : 0;
            ?>
            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card <?php echo $summary['active_issues'] > 0 ? 'wpmm-warn' : 'wpmm-ok'; ?>"><div class="wpmm-stat-number"><?php echo (int) $summary['active_issues']; ?></div><div class="wpmm-stat-label">Malware Findings</div></div>
                <div class="wpmm-stat-card <?php echo esc_attr($open_incidents > 0 ? 'wpmm-critical' : 'wpmm-ok'); ?>"><div class="wpmm-stat-number"><?php echo esc_html($open_incidents); ?></div><div class="wpmm-stat-label">Open Incidents</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo esc_html($total_blocked_ips); ?></div><div class="wpmm-stat-label">IPs Blocked</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo esc_html($total_quarantined); ?></div><div class="wpmm-stat-label">Files Quarantined</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo (int) $hardening_score['percent']; ?>%</div><div class="wpmm-stat-label">Hardening Score</div></div>
            </div>
        </div>
        <?php
    }

protected static function get_findings_series($range = '30days') {
        global $wpdb;
        $days = $range === '30days' ? 30 : 7;
        $table = $wpdb->prefix . WPMM_TABLE_FINDINGS;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(first_seen) AS d, COUNT(*) AS c FROM $table WHERE first_seen >= DATE_SUB(CURDATE(), INTERVAL %d DAY) GROUP BY d ORDER BY d",
            $days
        ), ARRAY_A);
        $by_day = [];
        foreach ($rows as $r) { $by_day[$r['d']] = (int) $r['c']; }

        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = gmdate('Y-m-d', strtotime("-$i days"));
            $series[$day] = $by_day[$day] ?? 0;
        }
        return $series;
    }

public static function render_findings() {
        if (!current_user_can('manage_options')) return;

        $statusFilter = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : 'new';
        $findings = WPMM_Scanner::get_findings($statusFilter === 'all' ? null : $statusFilter);
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('search', "This Site's Findings", 'Everything the scanner has flagged, grouped by folder.'); ?>

            <?php if (isset($_GET['quarantined'])): ?>
                <div class="notice notice-success"><p>File backed up and removed. You can restore it from Quarantine &amp; Backups if needed.</p></div>
            <?php endif; ?>
            <?php if (isset($_GET['trusted'])): ?>
                <div class="notice notice-success"><p>Marked as trusted - this exact file+signature+content combination won't be re-flagged until the trust period expires (or the file changes).</p></div>
            <?php endif; ?>
            <?php if (isset($_GET['wpmm_error'])): ?>
                <div class="notice notice-error"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['wpmm_error']))); ?></p></div>
            <?php endif; ?>
            <?php if (isset($_GET['deleted'])): ?>
                <div class="notice notice-success"><p>File permanently deleted (no backup was kept).</p></div>
            <?php endif; ?>
            <?php if (isset($_GET['bulk_deleted'])): ?>
                <div class="notice notice-success"><p><?php echo isset($_GET['bulk_deleted']) ? absint(wp_unslash($_GET['bulk_deleted'])) : 0; ?> file(s) quarantined and removed. <?php echo (int) ($_GET['bulk_skipped'] ?? 0); ?> skipped (protected core files or already gone).</p></div>
            <?php endif; ?>
            <?php if (isset($_GET['bulk_repaired'])): ?>
                <div class="notice notice-success"><p><?php echo isset($_GET['bulk_repaired']) ? absint(wp_unslash($_GET['bulk_repaired'])) : 0; ?> file(s) repaired. <?php echo (int) ($_GET['bulk_skipped'] ?? 0); ?> skipped (no safely-removable match recorded).</p></div>
            <?php endif; ?>
            <?php if (isset($_GET['wpmm_error'])): ?>
                <div class="notice notice-error"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['wpmm_error']))); ?></p></div>
            <?php endif; ?>

            <div class="wpmm-checklist-row">
                <?php
                $checklist = [
                    ['Malware Scan', true],
                    ['File Changes', true],
                    ['Public Files', true],
                    ['Firewall', true],
                    ['Core Integrity', true],
                    ['Attack Surface', true],
                    ['Persistence Scan', true],
                    ['Vulnerability Database', true],
                    ['Spam/Blocklist Check', false],
                ];
                foreach ($checklist as [$label, $implemented]):
                ?>
                    <div class="wpmm-check-item">
                        <span class="dashicons dashicons-<?php echo $implemented ? 'yes-alt wpmm-check-yes' : 'lock wpmm-check-no'; ?>"></span>
                        <span><?php echo esc_html($label); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="description">Greyed-out items aren't implemented in this plugin yet - shown here for transparency about what is and isn't actually being checked.</p>

            <div class="wpmm-inline-form wpmm-s-47100cf">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('This backs up and removes every file with an active finding (core files are always skipped). Continue?');">
                    <?php wp_nonce_field('wpmm_bulk_delete_all'); ?>
                    <input type="hidden" name="action" value="wpmm_bulk_delete_all">
                    <button type="submit" class="button button-primary">Delete All Deletable Files</button>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('This repairs every finding that can be safely and completely auto-repaired. Others are left for manual review. Continue?');">
                    <?php wp_nonce_field('wpmm_bulk_repair_all'); ?>
                    <input type="hidden" name="action" value="wpmm_bulk_repair_all">
                    <button type="submit" class="button">Repair All Repairable Files</button>
                </form>
            </div>

            <div class="wpmm-filter-tabs">
                <a href="?page=wpmm-findings&status=new" class="<?php echo $statusFilter === 'new' ? 'active' : ''; ?>">New</a>
                <a href="?page=wpmm-findings&status=all" class="<?php echo $statusFilter === 'all' ? 'active' : ''; ?>">All</a>
                <a href="?page=wpmm-findings&status=reviewed" class="<?php echo $statusFilter === 'reviewed' ? 'active' : ''; ?>">Reviewed</a>
                <a href="?page=wpmm-findings&status=ignored" class="<?php echo $statusFilter === 'ignored' ? 'active' : ''; ?>">Ignored</a>
                <a href="?page=wpmm-findings&status=resolved" class="<?php echo $statusFilter === 'resolved' ? 'active' : ''; ?>">Resolved</a>
                <a href="?page=wpmm-findings&status=trusted" class="<?php echo $statusFilter === 'trusted' ? 'active' : ''; ?>">Trusted</a>
            </div>

            <?php if ($statusFilter === 'new'): ?>
                <p class="description">Showing only unreviewed findings - once you mark something Reviewed, Ignored, Resolved, or Trusted, it moves out of this view. Use the "All" tab to see everything.</p>
            <?php endif; ?>

            <?php if (empty($findings)): ?>
                <p>No findings here. Nothing to worry about.</p>
            <?php endif; ?>

            <?php self::render_findings_grouped($findings, true); ?>
        </div>
        <?php
    }

    public static function render_sites() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('multisite_hub')) return WPMM_Pro_Admin::render_sites();
        self::pro_unavailable('multisite_hub', false);
    }

public static function render_file_integrity() {
        if (!current_user_can('manage_options')) return;

        $has_baseline = WPMM_File_Integrity::has_baseline();
        $baseline_created = get_option('wpmm_fim_baseline_created_at', '');
        $last_check = get_option('wpmm_fim_last_check', '');
        $status_filter = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : null;
        $events = WPMM_File_Integrity::get_events($status_filter, 100);
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('media-code', 'File Integrity Monitoring', 'Detects new, modified, deleted, or permission-changed files against a known-good baseline.'); ?>

            <?php if (isset($_GET['baseline_created'])): ?>
                <div class="notice notice-success"><p>Baseline created/updated for <?php echo (int) $_GET['baseline_created']; ?> files.</p></div>
            <?php endif; ?>

            <div class="notice notice-info">
                <p><strong>How this works:</strong> checks run automatically every 15 minutes for <code>uploads</code>, <code>themes</code>, and <code>plugins</code> (the priority areas requested). This isn't truly instant - PHP has no OS-level file-watch API on typical hosting - but 15 minutes is far tighter than the weekly full malware scan. Changes made through WordPress itself (an update, activating a plugin, saving a theme file) are automatically marked "expected" and shown separately from unexplained changes.</p>
            </div>

            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card <?php echo $has_baseline ? 'wpmm-ok' : 'wpmm-warn'; ?>">
                    <div class="wpmm-stat-number wpmm-s-2592cc7"><?php echo $has_baseline ? 'Active' : 'Not Created'; ?></div>
                    <div class="wpmm-stat-label">Baseline Status</div>
                </div>
                <div class="wpmm-stat-card">
                    <div class="wpmm-stat-number wpmm-s-2592cc7"><?php echo $baseline_created ? esc_html($baseline_created) . ' UTC' : 'Never'; ?></div>
                    <div class="wpmm-stat-label">Baseline Created</div>
                </div>
                <div class="wpmm-stat-card">
                    <div class="wpmm-stat-number wpmm-s-2592cc7"><?php echo $last_check ? esc_html($last_check) . ' UTC' : 'Never'; ?></div>
                    <div class="wpmm-stat-label">Last Check</div>
                </div>
            </div>

            <div class="wpmm-inline-form wpmm-s-3019698">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('This accepts the CURRENT state of your files as known-good. Only do this if you are sure the site is clean right now. Continue?');">
                    <?php wp_nonce_field('wpmm_create_baseline'); ?>
                    <input type="hidden" name="action" value="wpmm_create_baseline">
                    <input type="hidden" name="scope" value="priority">
                    <button type="submit" class="button button-primary"><?php echo $has_baseline ? 'Update Baseline (Priority Dirs)' : 'Create Baseline (Priority Dirs)'; ?></button>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('This accepts the CURRENT state of ALL WordPress files (including core) as known-good. Continue?');">
                    <?php wp_nonce_field('wpmm_create_baseline'); ?>
                    <input type="hidden" name="action" value="wpmm_create_baseline">
                    <input type="hidden" name="scope" value="full">
                    <button type="submit" class="button">Create Full Baseline (Everything)</button>
                </form>
            </div>

            <h2>Detected Changes</h2>
            <div class="wpmm-filter-tabs">
                <a href="?page=wpmm-file-integrity" class="<?php echo !$status_filter ? 'active' : ''; ?>">All</a>
                <a href="?page=wpmm-file-integrity&status=unattributed" class="<?php echo $status_filter === 'unattributed' ? 'active' : ''; ?>">Unattributed (needs review)</a>
                <a href="?page=wpmm-file-integrity&status=expected" class="<?php echo $status_filter === 'expected' ? 'active' : ''; ?>">Expected (via WordPress)</a>
                <a href="?page=wpmm-file-integrity&status=reviewed" class="<?php echo $status_filter === 'reviewed' ? 'active' : ''; ?>">Reviewed</a>
            </div>

            <?php if (empty($events)): ?>
                <p class="wpmm-all-clean">No file changes detected<?php echo $status_filter ? ' in this filter' : ''; ?>.</p>
            <?php endif; ?>

            <?php foreach ($events as $e): ?>
                <?php
                $type_labels = ['new' => 'New File', 'modified' => 'Modified', 'deleted' => 'Deleted', 'permission_changed' => 'Permission Changed'];
                $type_badge = $e['status'] === 'unattributed' ? 'wpmm-badge-critical' : ($e['status'] === 'expected' ? 'wpmm-badge-ok' : 'wpmm-badge-low');
                ?>
                <div class="wpmm-finding-card wpmm-severity-<?php echo $e['status'] === 'unattributed' ? 'critical' : 'low'; ?>">
                    <div class="wpmm-finding-header">
                        <span class="wpmm-badge <?php echo esc_attr($type_badge); ?>"><?php echo esc_html($type_labels[$e['event_type']] ?? $e['event_type']); ?></span>
                        <span>Status: <strong><?php echo esc_html($e['status']); ?></strong></span>
                    </div>
                    <div class="wpmm-finding-path"><?php echo esc_html($e['file_path']); ?></div>
                    <?php if ($e['attribution']): ?>
                        <div class="wpmm-finding-reason">Attributed to: <?php echo esc_html($e['attribution']); ?></div>
                    <?php endif; ?>
                    <?php if ($e['old_perms'] && $e['new_perms'] && $e['old_perms'] !== $e['new_perms']): ?>
                        <div class="wpmm-finding-reason">Permissions changed: <code><?php echo esc_html($e['old_perms']); ?></code> &rarr; <code><?php echo esc_html($e['new_perms']); ?></code></div>
                    <?php endif; ?>
                    <?php if ($e['diff_summary']):
                        $diff = json_decode($e['diff_summary'], true);
                        if ($diff): ?>
                        <div class="wpmm-finding-reason">Diff (up to 60 lines each side):</div>
                        <?php if (!empty($diff['removed'])): ?>
                            <pre class="wpmm-finding-snippet wpmm-s-d904be5">- <?php echo esc_html(implode("\n- ", $diff['removed'])); ?></pre>
                        <?php endif; ?>
                        <?php if (!empty($diff['added'])): ?>
                            <pre class="wpmm-finding-snippet wpmm-s-72a81e4">+ <?php echo esc_html(implode("\n+ ", $diff['added'])); ?></pre>
                        <?php endif; ?>
                    <?php endif; endif; ?>
                    <div class="wpmm-finding-meta">Detected: <?php echo esc_html($e['detected_at']); ?> UTC</div>
                    <div class="wpmm-inline-form">
                        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-investigate&id=' . (int) $e['id'])); ?>">Investigate</a>
                        <?php if ($e['status'] !== 'reviewed'): ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <?php wp_nonce_field('wpmm_fim_mark_reviewed'); ?>
                                <input type="hidden" name="action" value="wpmm_fim_mark_reviewed">
                                <input type="hidden" name="id" value="<?php echo (int) $e['id']; ?>">
                                <button type="submit" class="button">Mark Reviewed</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

public static function render_db_scanner() {
        if (!current_user_can('manage_options')) return;

        $status_filter = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : 'new';
        $findings = WPMM_DB_Scanner::get_findings($status_filter);
        $last_scan = get_option('wpmm_db_last_scan', '');
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('database', 'Database Scanner', 'Checks wp_options, wp_posts, wp_postmeta, wp_usermeta, and admin accounts for injected malicious content.'); ?>

            <?php if (isset($_GET['fixed'])): ?>
                <div class="notice notice-success"><p>Fixed successfully.</p></div>
            <?php endif; ?>
            <?php if (isset($_GET['wpmm_error'])): ?>
                <div class="notice notice-error"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['wpmm_error']))); ?></p></div>
            <?php endif; ?>

            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card">
                    <div class="wpmm-stat-number wpmm-s-2592cc7"><?php echo $last_scan ? esc_html($last_scan) . ' UTC' : 'Never'; ?></div>
                    <div class="wpmm-stat-label">Last Scan</div>
                </div>
            </div>

            <div class="wpmm-inline-form wpmm-s-47100cf">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_db_scan_now'); ?>
                    <input type="hidden" name="action" value="wpmm_db_scan_now">
                    <input type="hidden" name="depth" value="deep">
                    <button type="submit" class="button button-primary">Scan Database Now (every table, including users)</button>
                </form>
            </div>
            <p class="description">Checks wp_options, wp_posts, wp_postmeta, wp_usermeta, and wp_users (display name / website URL fields), plus flags any new administrator account.</p>

            <div class="wpmm-filter-tabs">
                <a href="?page=wpmm-security-hub&tab=database&status=new" class="<?php echo $status_filter === 'new' ? 'active' : ''; ?>">New</a>
                <a href="?page=wpmm-security-hub&tab=database&status=reviewed" class="<?php echo $status_filter === 'reviewed' ? 'active' : ''; ?>">Reviewed</a>
                <a href="?page=wpmm-security-hub&tab=database&status=ignored" class="<?php echo $status_filter === 'ignored' ? 'active' : ''; ?>">Ignored</a>
                <a href="?page=wpmm-security-hub&tab=database&status=resolved" class="<?php echo $status_filter === 'resolved' ? 'active' : ''; ?>">Resolved</a>
            </div>

            <?php if (empty($findings)): ?>
                <p class="wpmm-all-clean">No database findings<?php echo $status_filter ? ' in this filter' : ''; ?>.</p>
            <?php endif; ?>

            <?php foreach ($findings as $f): ?>
                <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($f['severity']); ?>">
                    <div class="wpmm-finding-header">
                        <?php echo wp_kses(self::severity_badge($f['severity']), WPMM_Kses::allowed()); ?>
                        <span>Status: <strong><?php echo esc_html($f['status']); ?></strong></span>
                    </div>
                    <div class="wpmm-finding-path"><?php echo esc_html($f['table_name']); ?>.<?php echo esc_html($f['column_name']); ?> (<?php echo esc_html($f['identifier']); ?>, row <?php echo (int) $f['row_id']; ?>)</div>
                    <div class="wpmm-finding-reason"><?php echo esc_html($f['reason']); ?></div>
                    <?php if (!empty($f['snippet'])): ?>
                        <pre class="wpmm-finding-snippet"><?php echo esc_html($f['snippet']); ?></pre>
                    <?php endif; ?>
                    <div class="wpmm-finding-meta">First seen: <?php echo esc_html($f['first_seen']); ?> | Last seen: <?php echo esc_html($f['last_seen']); ?></div>

                    <?php if ($f['table_name'] === 'users' && $f['status'] !== 'resolved'): ?>
                        <div class="wpmm-inline-form">
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Demote this account to Subscriber, removing its administrator access?');">
                                <?php wp_nonce_field('wpmm_db_fix_finding'); ?>
                                <input type="hidden" name="action" value="wpmm_db_fix_finding">
                                <input type="hidden" name="finding_id" value="<?php echo (int) $f['id']; ?>">
                                <input type="hidden" name="fix_action" value="demote_user">
                                <button type="submit" class="button button-primary">Demote to Subscriber</button>
                            </form>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Permanently delete this user account? This cannot be undone.');">
                                <?php wp_nonce_field('wpmm_db_fix_finding'); ?>
                                <input type="hidden" name="action" value="wpmm_db_fix_finding">
                                <input type="hidden" name="finding_id" value="<?php echo (int) $f['id']; ?>">
                                <input type="hidden" name="fix_action" value="delete_user">
                                <button type="submit" class="button button-link-delete">Delete User</button>
                            </form>
                        </div>
                    <?php elseif ((int) $f['is_serialized'] === 0 && !empty($f['matched_text']) && $f['status'] !== 'resolved'): ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('Remove just this malicious snippet from the value and save? A copy of the exact matched text is shown above for review first.');">
                            <?php wp_nonce_field('wpmm_db_fix_finding'); ?>
                            <input type="hidden" name="action" value="wpmm_db_fix_finding">
                            <input type="hidden" name="finding_id" value="<?php echo (int) $f['id']; ?>">
                            <input type="hidden" name="fix_action" value="strip">
                            <button type="submit" class="button button-primary">Fix Now (Remove This Snippet)</button>
                        </form>
                    <?php elseif ((int) $f['is_serialized'] === 1 && $f['status'] !== 'resolved'): ?>
                        <p class="wpmm-error-text">This value is PHP-serialized - editing it directly here risks corrupting the record, so no automatic fix is offered. Please review <?php echo esc_html($f['table_name']); ?>.<?php echo esc_html($f['column_name']); ?> manually.</p>
                    <?php endif; ?>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form">
                        <?php wp_nonce_field('wpmm_db_update_finding'); ?>
                        <input type="hidden" name="action" value="wpmm_db_update_finding">
                        <input type="hidden" name="finding_id" value="<?php echo (int) $f['id']; ?>">
                        <button type="submit" name="status" value="reviewed" class="button">Mark Reviewed</button>
                        <button type="submit" name="status" value="ignored" class="button">Ignore (False Positive)</button>
                        <button type="submit" name="status" value="new" class="button">Reopen</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <h2>Write Activity (Behavioral Anomaly Detection)</h2>
            <p class="description">Tracks how often each core table is written to, and compares each hour against that table's own historical average for that hour - flags a genuine spike (20x+ normal, with at least 25 writes) rather than just static content. Runs via WordPress's own query hook, so it needs no special server access.</p>
            <?php $recent_stats = WPMM_DB_Anomaly::get_recent_stats(24); ?>
            <?php if (empty($recent_stats)): ?>
                <p class="wpmm-all-clean">No write activity recorded yet in the last 24 hours.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Table</th><th>Date</th><th>Hour</th><th>Writes</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($recent_stats, 0, 20) as $s): ?>
                        <tr>
                            <td><code><?php echo esc_html($s['table_name']); ?></code></td>
                            <td><?php echo esc_html($s['stat_date']); ?></td>
                            <td><?php echo esc_html($s['stat_hour']); ?>:00</td>
                            <td><?php echo (int) $s['write_count']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php if (class_exists('WPMM_Database_Write_Guard')): ?>
                <h2 class="wpmm-s-4b015fc">Sensitive Database Write Monitoring</h2>
                <div class="wpmm-info-box">
                    <p>Watches security-critical database writes directly - not through any WAF request-level rule, since a direct database write (e.g. from a webshell) never involves an HTTP request to inspect. Currently covers: the <code>active_plugins</code> option (catches a plugin silently activated by manipulating the database directly, bypassing the normal admin screen entirely) and new Application Password creation (a standing credential an attacker with brief access might create to persist).</p>
                </div>
                <?php $wpmm_dbw_events = WPMM_Database_Write_Guard::get_recent_events(null, 20); ?>
                <?php if (empty($wpmm_dbw_events)): ?>
                    <p class="wpmm-all-clean">No sensitive database writes recorded yet.</p>
                <?php else: ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead><tr><th>Category</th><th>Classification</th><th>Details</th><th>When</th></tr></thead>
                        <tbody>
                        <?php foreach ($wpmm_dbw_events as $e):
                            $wpmm_badge_class = ['critical' => 'wpmm-badge-critical', 'high_risk' => 'wpmm-badge-high', 'suspicious' => 'wpmm-badge-high', 'legitimate' => 'wpmm-badge-ok'][$e['classification']] ?? 'wpmm-badge-offline';
                        ?>
                            <tr>
                                <td><?php echo esc_html(str_replace('_', ' ', ucfirst($e['category']))); ?></td>
                                <td><span class="wpmm-badge <?php echo esc_attr($wpmm_badge_class); ?>"><?php echo esc_html(str_replace('_', ' ', ucfirst($e['classification']))); ?></span></td>
                                <td class="wpmm-s-ea8bbc8"><?php echo esc_html($e['details']); ?></td>
                                <td class="wpmm-s-8b68521"><?php echo esc_html($e['created_at']); ?> UTC</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }

public static function render_attack_surface() {
        if (!current_user_can('manage_options')) return;

        $score = WPMM_Attack_Surface::get_score();
        $findings = WPMM_Attack_Surface::get_findings('open');
        $last_scan = get_option('wpmm_attack_surface_last_scan', '');
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('visibility', 'Attack Surface', 'Things an attacker could probe or exploit before any compromise happens - exposed files, outdated software, unused accounts.'); ?>

            <?php if (isset($_GET['fixed'])): ?><div class="notice notice-success"><p>Fixed successfully.</p></div><?php endif; ?>
            <?php if (isset($_GET['wpmm_error'])): ?><div class="notice notice-error"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['wpmm_error']))); ?></p></div><?php endif; ?>

            <div class="wpmm-gauge-row">
                <?php WPMM_Charts::render_gauge($score['score'], 'Attack Surface Score', $last_scan ? 'Last scan: ' . esc_html($last_scan) . ' UTC' : 'Never scanned', $score['score'] >= 80 ? '#16a34a' : ($score['score'] >= 50 ? '#d97706' : '#dc2626')); ?>
                <div class="wpmm-gauge-callout">
                    <div class="wpmm-severity-mini-row">
                        <div class="wpmm-severity-mini wpmm-severity-mini-critical"><span class="wpmm-severity-mini-count"><?php echo (int) $score['critical']; ?></span><span class="wpmm-severity-mini-label">Critical</span></div>
                        <div class="wpmm-severity-mini wpmm-severity-mini-high"><span class="wpmm-severity-mini-count"><?php echo (int) $score['high']; ?></span><span class="wpmm-severity-mini-label">High</span></div>
                        <div class="wpmm-severity-mini wpmm-severity-mini-medium"><span class="wpmm-severity-mini-count"><?php echo (int) $score['medium']; ?></span><span class="wpmm-severity-mini-label">Medium</span></div>
                        <div class="wpmm-severity-mini wpmm-severity-mini-low"><span class="wpmm-severity-mini-count"><?php echo (int) $score['low']; ?></span><span class="wpmm-severity-mini-label">Low</span></div>
                    </div>
                    <div class="wpmm-stat-label wpmm-s-d431697">Open Findings by Severity</div>
                </div>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_scan_attack_surface'); ?>
                <input type="hidden" name="action" value="wpmm_scan_attack_surface">
                <button type="submit" class="button button-primary">Scan Attack Surface Now</button>
            </form>

            <h2>SEO Cloaking Check</h2>
            <p class="description">Fetches your homepage twice - once as an ordinary visitor, once as Googlebot - and compares them. A large difference can mean the site is showing search engines different content than real visitors (a technique used to inject SEO spam without visitors noticing).</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_check_cloaking'); ?>
                <input type="hidden" name="action" value="wpmm_check_cloaking">
                <button type="submit" class="button">Check for Cloaking</button>
            </form>
            <?php if (isset($_GET['cloaking_checked'])):
                $cloaking_result = get_transient('wpmm_cloaking_result'); ?>
                <?php if (!$cloaking_result): ?>
                    <div class="notice notice-error"><p>Could not complete the check.</p></div>
                <?php elseif (!$cloaking_result['ok']): ?>
                    <div class="notice notice-error"><p><?php echo esc_html($cloaking_result['error']); ?></p></div>
                <?php elseif ($cloaking_result['cloaking_detected']): ?>
                    <div class="wpmm-finding-card wpmm-severity-high">
                        <div class="wpmm-finding-header"><?php echo wp_kses(self::severity_badge('high'), WPMM_Kses::allowed()); ?><span>Possible Cloaking</span></div>
                        <div class="wpmm-finding-reason">The page shown to Googlebot is only <?php echo esc_html($cloaking_result['similarity']); ?>% similar to what an ordinary visitor sees - review the homepage source for hidden content or user-agent-conditional code.</div>
                    </div>
                <?php else: ?>
                    <p class="wpmm-all-clean">No cloaking detected - content shown to Googlebot and ordinary visitors is <?php echo esc_html($cloaking_result['similarity'] ?? 100); ?>% similar.</p>
                <?php endif;
            endif; ?>

            <h2>Findings (<?php echo count($findings); ?>)</h2>
            <?php if (empty($findings)): ?>
                <p class="wpmm-all-clean">No open attack surface findings.</p>
            <?php endif; ?>
            <?php foreach ($findings as $f): ?>
                <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($f['severity']); ?>">
                    <div class="wpmm-finding-header">
                        <?php echo wp_kses(self::severity_badge($f['severity']), WPMM_Kses::allowed()); ?>
                        <span class="wpmm-s-885e49b"><?php echo esc_html(ucwords(str_replace('_', ' ', $f['category']))); ?></span>
                    </div>
                    <div class="wpmm-finding-reason"><?php echo esc_html($f['description']); ?></div>
                    <?php if ($f['evidence']): ?><div class="wpmm-finding-meta">Evidence: <?php echo esc_html($f['evidence']); ?></div><?php endif; ?>
                    <div class="wpmm-finding-reason"><strong>Recommendation:</strong> <?php echo esc_html($f['recommendation']); ?></div>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form">
                        <?php wp_nonce_field('wpmm_attack_surface_status'); ?>
                        <input type="hidden" name="action" value="wpmm_attack_surface_status">
                        <input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
                        <button type="submit" name="status" value="resolved" class="button">Mark Resolved</button>
                        <button type="submit" name="status" value="ignored" class="button">Ignore</button>
                    </form>
                    <?php if ((int) $f['can_auto_fix'] === 1): ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('Apply this fix now?');">
                            <?php wp_nonce_field('wpmm_attack_surface_fix'); ?>
                            <input type="hidden" name="action" value="wpmm_attack_surface_fix">
                            <input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
                            <button type="submit" class="button button-primary">Fix Now</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

public static function render_vulnerabilities() {
        if (!current_user_can('manage_options')) return;

        $findings = WPMM_Vulnerability_Scanner::get_findings();
        $summary = WPMM_Vulnerability_Scanner::get_summary();
        $last_scan = get_option('wpmm_vulnerability_last_scan', '');
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('warning', 'Vulnerabilities', 'Outdated WordPress core, plugins, and themes - the single biggest real-world compromise risk.'); ?>

            <div class="wpmm-info-box">
                <p><strong>What this checks:</strong> whether core/plugins/themes are up to date, using WordPress's own official update-check data. <strong>This is not a CVE database</strong> - matching against a specific named vulnerability requires a paid third-party API (WPScan/Patchstack), which isn't configured here. Staying up to date is still the single most effective thing you can do, since most real-world compromises exploit already-patched, publicly known bugs in outdated software.</p>
            </div>

            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo (int) $summary['total']; ?></div><div class="wpmm-stat-label">Components Checked</div></div>
                <div class="wpmm-stat-card <?php echo $summary['outdated'] > 0 ? 'wpmm-warn' : 'wpmm-ok'; ?>"><div class="wpmm-stat-number"><?php echo (int) $summary['outdated']; ?></div><div class="wpmm-stat-label">Outdated</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-0cf08eb"><?php echo $last_scan ? esc_html($last_scan) . ' UTC' : 'Never'; ?></div><div class="wpmm-stat-label">Last Checked</div></div>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_scan_vulnerabilities'); ?>
                <input type="hidden" name="action" value="wpmm_scan_vulnerabilities">
                <button type="submit" class="button button-primary">Check for Updates Now</button>
            </form>

            <table class="wp-list-table widefat fixed striped wpmm-s-b0043ef">
                <thead><tr><th>Component</th><th>Type</th><th>Installed</th><th>Latest</th><th>Status</th></tr></thead>
                <tbody>
                <?php if (empty($findings)): ?><tr><td colspan="5">No data yet - run a check.</td></tr><?php endif; ?>
                <?php foreach ($findings as $f): ?>
                    <tr>
                        <td><?php echo esc_html($f['component_name']); ?></td>
                        <td><?php echo esc_html(ucfirst($f['component_type'])); ?></td>
                        <td><code><?php echo esc_html($f['installed_version']); ?></code></td>
                        <td><code><?php echo esc_html($f['latest_version']); ?></code></td>
                        <td><?php echo $f['status'] === 'outdated' ? '<span class="wpmm-badge wpmm-badge-high">Outdated</span>' : '<span class="wpmm-badge wpmm-badge-ok">Current</span>'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

public static function render_persistence() {
        if (!current_user_can('manage_options')) return;

        $findings = WPMM_Persistence_Scanner::get_findings('open');
        $dropins = WPMM_Persistence_Scanner::get_dropin_baseline();
        $last_scan = get_option('wpmm_persistence_last_scan', '');
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('admin-tools', 'Persistence Scanner', 'Looks for mechanisms that let malicious code survive a normal cleanup - MU-plugins, drop-ins, suspicious cron events, and autoloaded options.'); ?>

            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo count($findings); ?></div><div class="wpmm-stat-label">Open Findings</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo count($dropins); ?></div><div class="wpmm-stat-label">Tracked MU-Plugins/Drop-ins</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-0cf08eb"><?php echo $last_scan ? esc_html($last_scan) . ' UTC' : 'Never'; ?></div><div class="wpmm-stat-label">Last Scan</div></div>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_scan_persistence'); ?>
                <input type="hidden" name="action" value="wpmm_scan_persistence">
                <button type="submit" class="button button-primary">Scan for Persistence Mechanisms</button>
            </form>

            <h2>Findings</h2>
            <?php if (empty($findings)): ?>
                <p class="wpmm-all-clean">No persistence mechanisms found.</p>
            <?php endif; ?>
            <?php foreach ($findings as $f): ?>
                <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($f['risk']); ?>">
                    <div class="wpmm-finding-header">
                        <?php echo wp_kses(self::severity_badge($f['risk']), WPMM_Kses::allowed()); ?>
                        <span class="wpmm-s-885e49b"><?php echo esc_html(ucwords(str_replace('_', ' ', $f['category']))); ?> &middot; Confidence: <?php echo esc_html(ucfirst($f['confidence'])); ?></span>
                    </div>
                    <div class="wpmm-finding-path"><?php echo esc_html($f['item']); ?></div>
                    <div class="wpmm-finding-reason"><?php echo esc_html($f['evidence']); ?></div>
                    <?php if ($f['recommendation']): ?><div class="wpmm-finding-reason"><strong>Recommendation:</strong> <?php echo esc_html($f['recommendation']); ?></div><?php endif; ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form">
                        <?php wp_nonce_field('wpmm_persistence_status'); ?>
                        <input type="hidden" name="action" value="wpmm_persistence_status">
                        <input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
                        <button type="submit" name="status" value="resolved" class="button">Mark Resolved</button>
                        <button type="submit" name="status" value="ignored" class="button">Ignore</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <h2>Tracked MU-Plugins &amp; Drop-ins</h2>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>File</th><th>First Seen</th><th>Last Modified</th></tr></thead>
                <tbody>
                <?php if (empty($dropins)): ?><tr><td colspan="3">None found on this site.</td></tr><?php endif; ?>
                <?php foreach ($dropins as $d): ?>
                    <tr><td><code><?php echo esc_html($d['file_path']); ?></code></td><td><?php echo esc_html($d['first_seen']); ?></td><td><?php echo esc_html($d['last_modified']); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function render_hardening() {
        if (!current_user_can('manage_options')) return;

        $checks = WPMM_Hardening::get_checks();
        $score = WPMM_Hardening::get_score();
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('shield-alt', 'Security Hardening Center', 'Common WordPress hardening steps, with one-click fixes where it is safe to apply them automatically.'); ?>

            <?php if (isset($_GET['fixed'])): ?>
                <?php $wpmm_fixed = sanitize_key(wp_unslash($_GET['fixed'])); ?><div class="notice notice-success"><p>Applied: <?php echo esc_html($checks[$wpmm_fixed]['label'] ?? $wpmm_fixed); ?></p></div>
            <?php endif; ?>
            <?php if (isset($_GET['wpmm_error'])): ?>
                <div class="notice notice-error"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['wpmm_error']))); ?></p></div>
            <?php endif; ?>
            <?php if (isset($_GET['install_override_set'])): ?>
                <div class="notice notice-success"><p>Plugin/theme installation temporarily allowed - it will turn back off automatically when the window ends.</p></div>
            <?php endif; ?>
            <?php if (isset($_GET['install_override_revoked'])): ?>
                <div class="notice notice-success"><p>Installation lockdown re-enabled.</p></div>
            <?php endif; ?>

            <div class="wpmm-gauge-row">
                <?php WPMM_Charts::render_gauge($score['percent'], 'Hardening Score', $score['on'] . ' of ' . $score['total'] . ' checks enabled', $score['percent'] >= 80 ? '#16a34a' : ($score['percent'] >= 50 ? '#d97706' : '#dc2626')); ?>
            </div>

            <?php if (!WPMM_Hardening::site_has_https()): ?>
                <div class="notice notice-warning">
                    <p><strong>This site does not appear to be using HTTPS.</strong> "Secure Admin Cookies" and "Force HTTPS" cannot be safely auto-enabled until HTTPS is working - enabling them without a valid SSL certificate could lock you out of wp-admin. Set up HTTPS first, then return here.</p>
                </div>
            <?php endif; ?>

            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>Security Check</th><th>Description</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($checks as $key => $meta): ?>
                    <?php $enabled = WPMM_Hardening::is_enabled($key); $can_fix = WPMM_Hardening::can_auto_fix($key); ?>
                    <tr>
                        <td><strong><?php echo esc_html($meta['label']); ?></strong></td>
                        <td class="wpmm-s-ea8bbc8"><?php echo esc_html($meta['description']); ?></td>
                        <td>
                            <?php if ($enabled): ?>
                                <span class="wpmm-badge wpmm-badge-ok">ON</span>
                            <?php else: ?>
                                <span class="wpmm-badge wpmm-badge-critical">OFF</span>
                            <?php endif; ?>
                            <?php if ($key === 'disable_plugin_theme_install' && $enabled && WPMM_Hardening::is_install_temporarily_allowed()): ?>
                                <br><span class="wpmm-badge wpmm-badge-medium wpmm-s-a18ac80">Temporarily allowed until <?php echo esc_html(date_i18n('g:i a', WPMM_Hardening::get_install_override_until())); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($key === 'disable_plugin_theme_install' && $enabled): ?>
                                <?php if (WPMM_Hardening::is_install_temporarily_allowed()): ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <?php wp_nonce_field('wpmm_revoke_install_override'); ?>
                                        <input type="hidden" name="action" value="wpmm_revoke_install_override">
                                        <button type="submit" class="button">Re-Enable Now</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <?php wp_nonce_field('wpmm_allow_install_temporarily'); ?>
                                        <input type="hidden" name="action" value="wpmm_allow_install_temporarily">
                                        <select class="wpmm-s-e8b3012" name="minutes">
                                            <option value="15">15 minutes</option>
                                            <option value="30" selected>30 minutes</option>
                                            <option value="60">1 hour</option>
                                            <option value="180">3 hours</option>
                                        </select>
                                        <button type="submit" class="button button-primary">Temporarily Allow Installation</button>
                                    </form>
                                    <p class="description wpmm-s-0f9ed71">Automatically turns back off on its own when the window ends - no need to remember to re-enable it.</p>
                                <?php endif; ?>
                            <?php elseif (!$enabled && $can_fix): ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <?php wp_nonce_field('wpmm_apply_hardening'); ?>
                                    <input type="hidden" name="action" value="wpmm_apply_hardening">
                                    <input type="hidden" name="check_key" value="<?php echo esc_attr($key); ?>">
                                    <button type="submit" class="button button-primary">Fix Automatically</button>
                                </form>
                            <?php elseif (!$enabled && !$can_fix): ?>
                                <span class="wpmm-core-protected-note">Requires HTTPS first</span>
                            <?php else: ?>
                                &#10003; Enabled
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <?php if (WPMM_Hardening::is_enabled('lockdown_new_registrations')): ?>
                <h3>Public Self-Registration</h3>
                <div class="wpmm-info-box">
                    <p>If this site never expects a random visitor to create their own account (most business/brochure sites, and even most WooCommerce stores where checkout doesn't require a real account), disabling this entirely removes an entire class of attack surface - there's simply no registration form left for a bot or attacker to abuse.</p>
                </div>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_save_registration_lockdown'); ?>
                    <input type="hidden" name="action" value="wpmm_save_registration_lockdown">
                    <label><input type="checkbox" name="disable_registration" value="1" <?php checked(get_option('wpmm_disable_public_registration', false)); ?>> Disable public self-registration entirely (<?php echo get_option('users_can_register') ? 'currently open' : 'currently already closed'; ?>)</label><br><br>
                    <button type="submit" class="button">Save</button>
                </form>
            <?php endif; ?>

            <h2>Manual Steps (for Nginx, or if a fix above couldn't write to disk)</h2>
            <p><strong>Protect wp-config.php (Nginx):</strong></p>
            <pre class="wpmm-code-block">location ~* wp-config\.php { deny all; }</pre>
            <p><strong>Disable directory listing (Nginx):</strong></p>
            <pre class="wpmm-code-block">autoindex off;</pre>
        </div>
        <?php
    }

public static function render_user_security() {
        if (!current_user_can('manage_options')) return;

        $admin_scan = WPMM_User_Security::scan_admin_accounts();
        $events = WPMM_User_Security::get_events(50);
        $login_activity = WPMM_User_Security::get_login_activity(50);
        $sessions = WPMM_User_Security::get_session_overview();
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('admin-users', 'User & Account Security', 'Administrator accounts, login activity, privilege changes, and active sessions.'); ?>

            <?php if (isset($_GET['admin_report_sent'])): ?><div class="notice notice-success is-dismissible"><p>Admin security report emailed.</p></div><?php endif; ?>
            <?php if (class_exists('WPMM_Notifications')): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_send_admin_security_report'); ?>
                    <input type="hidden" name="action" value="wpmm_send_admin_security_report">
                    <button type="submit" class="button">Email Admin Security Report</button>
                </form>
            <?php endif; ?>

            <h2>Block Suspicious Auto-Generated Usernames</h2>
            <?php if (isset($_GET['username_block_saved'])): ?><div class="notice notice-success"><p>Saved.</p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p>Prevents a NEW account from ever being created (not just detecting it afterward) when its username matches a known auto-generated/malware pattern - a generic prefix (wp, admin, support, backup, user, service...) directly followed by a short, meaningless run of random-looking characters. This is exactly the kind of username real attack tools generate when creating a rogue account, and something a genuine human choosing their own username essentially never produces. Applies only to brand-new accounts - never affects existing users.</p>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_username_block_setting'); ?>
                <input type="hidden" name="action" value="wpmm_save_username_block_setting">
                <label><input type="checkbox" name="block_usernames" value="1" <?php checked(WPMM_User_Security::is_username_block_enabled()); ?>> Block new accounts with suspicious auto-generated usernames</label><br><br>
                <button type="submit" class="button button-primary">Save</button>
            </form>

            <?php self::pro_section('device_approval', 'section_device_approval'); ?>
            <?php self::pro_section('auto_suspend_rogue_admins', 'section_auto_suspend_rogue_admins'); ?>
            <h2>Strong Password Policy</h2>
            <?php if (isset($_GET['policy_saved'])): ?><div class="notice notice-success"><p>Saved.</p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p>WordPress's built-in password-strength meter is only a visual suggestion - it never actually stops a weak password from being saved. Turning this on for a role requires at least 12 characters, a mix of character types, and checks the password against <a href="https://haveibeenpwned.com/" target="_blank" rel="noopener">HaveIBeenPwned's</a> database of known-breached passwords - only the first 5 characters of a secure hash are ever sent for that check, never the password itself.</p>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_password_policy'); ?>
                <input type="hidden" name="action" value="wpmm_save_password_policy">
                <?php $policy_roles = WPMM_User_Security::get_password_policy_roles(); ?>
                <?php foreach (wp_roles()->get_names() as $role_key => $role_label): ?>
                    <label class="wpmm-s-bbd5a6c">
                        <input type="checkbox" name="policy_roles[]" value="<?php echo esc_attr($role_key); ?>" <?php checked(in_array($role_key, $policy_roles, true)); ?>>
                        <?php echo esc_html($role_label); ?>
                    </label>
                <?php endforeach; ?>
                <p><button type="submit" class="button button-primary">Save Password Policy</button></p>
            </form>

            <h2>Administrator Accounts (<?php echo count($admin_scan); ?>)</h2>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>Username</th><th>Email</th><th>Registered</th><th>Last Login</th><th>Risk</th><th>Flags</th></tr></thead>
                <tbody>
                <?php foreach ($admin_scan as $row):
                    $risk = WPMM_User_Security::calculate_admin_risk($row['user']->ID);
                    $risk_badge = ['low' => 'wpmm-badge-ok', 'medium' => 'wpmm-badge-medium', 'high' => 'wpmm-badge-critical'][$risk['level']];
                ?>
                    <tr>
                        <td><?php echo esc_html($row['user']->user_login); ?></td>
                        <td><?php echo esc_html($row['user']->user_email); ?></td>
                        <td><?php echo esc_html($row['user']->user_registered); ?></td>
                        <td><?php echo $row['last_login'] ? esc_html($row['last_login']) : 'Never tracked'; ?></td>
                        <td>
                            <span class="wpmm-badge <?php echo esc_attr($risk_badge); ?>" title="<?php echo esc_attr(implode('; ', $risk['reasons'])); ?>"><?php echo esc_html(ucfirst($risk['level'])); ?></span>
                            <?php if (!empty($risk['reasons'])): ?>
                                <div class="wpmm-s-1f69841"><?php echo esc_html(implode('; ', $risk['reasons'])); ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (empty($row['flags'])): ?>
                                <span class="wpmm-badge wpmm-badge-ok">OK</span>
                            <?php else: ?>
                                <?php foreach ($row['flags'] as $flag): ?>
                                    <span class="wpmm-badge wpmm-badge-high"><?php echo esc_html($flag); ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h2>Security Events</h2>
            <?php if (empty($events)): ?>
                <p class="wpmm-all-clean">No account security events recorded.</p>
            <?php endif; ?>
            <?php foreach ($events as $e): ?>
                <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($e['severity']); ?>">
                    <div class="wpmm-finding-header">
                        <?php echo wp_kses(self::severity_badge($e['severity']), WPMM_Kses::allowed()); ?>
                        <span><?php echo esc_html($e['created_at']); ?> UTC</span>
                    </div>
                    <div class="wpmm-finding-path"><?php echo esc_html(ucwords(str_replace('_', ' ', $e['event_type']))); ?> - <?php echo esc_html($e['user_login']); ?></div>
                    <div class="wpmm-finding-reason"><?php echo esc_html($e['details']); ?></div>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form">
                        <?php wp_nonce_field('wpmm_user_event_reviewed'); ?>
                        <input type="hidden" name="action" value="wpmm_user_event_reviewed">
                        <input type="hidden" name="id" value="<?php echo (int) $e['id']; ?>">
                        <button type="submit" class="button">Dismiss</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <h2>Active Sessions</h2>
            <?php if (empty($sessions)): ?>
                <p>No active sessions found.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>User</th><th>Active Sessions</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td><?php echo esc_html($s['user_login']); ?></td>
                            <td><?php echo (int) $s['session_count']; ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Log this user out of all their sessions on all devices?');">
                                    <?php wp_nonce_field('wpmm_destroy_sessions'); ?>
                                    <input type="hidden" name="action" value="wpmm_destroy_sessions">
                                    <input type="hidden" name="user_id" value="<?php echo (int) $s['user_id']; ?>">
                                    <button type="submit" class="button button-link-delete">Logout All Sessions</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <h2>Recent Login Activity</h2>
            <?php if (empty($login_activity)): ?>
                <p>No login activity recorded yet.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>User</th><th>IP</th><th>Country</th><th>Browser</th><th>OS</th><th>Status</th><th>Time</th></tr></thead>
                    <tbody>
                    <?php foreach ($login_activity as $l): ?>
                        <tr>
                            <td><?php echo esc_html($l['user_login']); ?></td>
                            <td><code><?php echo esc_html($l['ip_address']); ?></code></td>
                            <td><?php echo wp_kses(WPMM_GeoIP::flag_img_html($l['country_code']), WPMM_Kses::allowed()); ?> <?php echo esc_html($l['country']); ?></td>
                            <td><?php echo esc_html($l['browser']); ?></td>
                            <td><?php echo esc_html($l['os']); ?></td>
                            <td><?php echo $l['status'] === 'success' ? '<span class="wpmm-badge wpmm-badge-ok">Success</span>' : '<span class="wpmm-badge wpmm-badge-critical">Failed</span>'; ?></td>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($l['created_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php self::pro_section('session_monitoring', 'section_session_monitoring'); ?>
            <?php self::pro_section('new_user_approval', 'section_new_user_approval'); ?>
            <?php self::pro_section('registration_guard', 'section_registration_guard'); ?>
            <?php self::pro_section('session_fingerprinting', 'section_session_fingerprinting'); ?>
            <h2><?php echo wp_kses(WPMM_Icons::render('key-round', 18), WPMM_Kses::allowed()); ?> Rotate Authentication Keys</h2>
            <?php if (isset($_GET['rotation_error'])): ?>
                <div class="notice notice-error"><p><strong>Key rotation was NOT performed:</strong> <?php echo esc_html(sanitize_text_field(wp_unslash($_GET['rotation_error']))); ?></p></div>
            <?php endif; ?>
            <div class="wpmm-security-status-banner is-at-risk wpmm-s-5b93668">
                <div class="wpmm-security-status-icon wpmm-s-8f89a63"><?php echo wp_kses(WPMM_Icons::render('shield-alert', 28), WPMM_Kses::allowed()); ?></div>
                <div class="wpmm-security-status-text">
                    <strong>Post-incident hygiene: invalidate every active session, instantly</strong>
                    <span>Rotates WordPress's own authentication salts in wp-config.php. This immediately signs EVERYONE out of the site - every browser, every device, every user, including you right now - regardless of whether an attacker's specific session was ever identified. A safety backup of wp-config.php is taken automatically before any change, and is restored automatically if anything goes wrong.</span>
                </div>
            </div>
            <?php $wpmm_last_rotation = WPMM_Secret_Rotation::get_last_rotation_time(); ?>
            <p class="description">Last rotation: <?php echo $wpmm_last_rotation ? esc_html($wpmm_last_rotation) . ' UTC' : 'Never'; ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('This will immediately sign out every logged-in user on this site, including you. You will need to log back in right after. Continue?');">
                <?php wp_nonce_field('wpmm_rotate_secret_keys'); ?>
                <input type="hidden" name="action" value="wpmm_rotate_secret_keys">
                <button type="submit" class="button wpmm-s-839ce8e">Rotate Keys Now (Signs Everyone Out)</button>
            </form>
        </div>
        <?php
    }

public static function render_notifications($embedded = false) {
        if (!current_user_can('manage_options')) return;

        $settings = wp_parse_args((array) get_option('wpmm_notification_settings', []), WPMM_Notifications::default_settings());
        ?>
        <?php if (!$embedded): ?><div class="wrap wpmm-wrap">
            <?php self::render_hero('bell', 'Notifications', 'Get alerted the moment something important happens - by email, Slack, Teams, Discord, or a custom webhook.'); ?>
        <?php else: ?><h2 id="notifications">Notifications</h2><?php endif; ?>

            <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p>Settings saved.</p></div><?php endif; ?>
            <?php if (isset($_GET['tested']) && $_GET['tested'] === '1'): ?><div class="notice notice-success"><p>Test alert accepted by this site's mail system. WordPress cannot confirm that it reached the inbox, so check your inbox (and spam folder).</p></div><?php endif; ?>
            <?php if (isset($_GET['tested']) && $_GET['tested'] === 'failed'): ?><div class="notice notice-error"><p><strong>The test alert could not be sent.</strong> This site's mail system refused it, so the server's outgoing mail may not be set up. <?php $wpmm_fail = class_exists('WPMM_Email_Diagnostics') ? WPMM_Email_Diagnostics::get_recent_failure() : null; if ($wpmm_fail) { echo 'Mail system said: <em>' . esc_html($wpmm_fail['reason']) . '</em>. ' . esc_html(WPMM_Email_Diagnostics::explain($wpmm_fail['reason'])); } ?> <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=settings') . '#wpmm-email-delivery'); ?>">Check email delivery</a>.</p></div><?php endif; ?>

            <div class="wpmm-info-box">
                <p><strong>Events that trigger an alert:</strong> malware detected, new PHP file created, core file modified, admin user created, brute-force attack, firewall block spike, plugin/theme file modified, security score dropped.</p>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_notification_settings'); ?>
                <input type="hidden" name="action" value="wpmm_save_notification_settings">

                <table class="form-table">
                    <tr>
                        <th>Minimum Severity</th>
                        <td>
                            <select name="min_severity">
                                <?php foreach (['low' => 'Low and above', 'medium' => 'Medium and above', 'high' => 'High and above', 'critical' => 'Critical only'] as $val => $label): ?>
                                    <option value="<?php echo esc_attr($val); ?>" <?php selected($settings['min_severity'], $val); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Email</th>
                        <td>
                            <label><input type="checkbox" name="email_enabled" value="1" <?php checked(!empty($settings['email_enabled'])); ?>> Enabled</label>
                            <input type="email" name="email_to" value="<?php echo esc_attr($settings['email_to']); ?>" class="regular-text" placeholder="you@example.com">
                        </td>
                    </tr>
                    <tr>
                        <th>Slack</th>
                        <td>
                            <label><input type="checkbox" name="slack_enabled" value="1" <?php checked(!empty($settings['slack_enabled'])); ?>> Enabled</label>
                            <input type="url" name="slack_webhook" value="<?php echo esc_attr($settings['slack_webhook']); ?>" class="regular-text" placeholder="https://hooks.slack.com/services/...">
                        </td>
                    </tr>
                    <tr>
                        <th>Microsoft Teams</th>
                        <td>
                            <label><input type="checkbox" name="teams_enabled" value="1" <?php checked(!empty($settings['teams_enabled'])); ?>> Enabled</label>
                            <input type="url" name="teams_webhook" value="<?php echo esc_attr($settings['teams_webhook']); ?>" class="regular-text" placeholder="https://outlook.office.com/webhook/...">
                        </td>
                    </tr>
                    <tr>
                        <th>Discord</th>
                        <td>
                            <label><input type="checkbox" name="discord_enabled" value="1" <?php checked(!empty($settings['discord_enabled'])); ?>> Enabled</label>
                            <input type="url" name="discord_webhook" value="<?php echo esc_attr($settings['discord_webhook']); ?>" class="regular-text" placeholder="https://discord.com/api/webhooks/...">
                        </td>
                    </tr>
                    <tr>
                        <th>Custom Webhook</th>
                        <td>
                            <label><input type="checkbox" name="custom_enabled" value="1" <?php checked(!empty($settings['custom_enabled'])); ?>> Enabled</label>
                            <input type="url" name="custom_webhook" value="<?php echo esc_attr($settings['custom_webhook']); ?>" class="regular-text" placeholder="https://your-service.example.com/webhook">
                            <p class="description">Receives a JSON POST: <code>{event, label, message, severity, site_url, timestamp}</code> - build any future integration against this.</p>
                        </td>
                    </tr>
                </table>
                <button type="submit" class="button button-primary">Save Settings</button>
            </form>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px;">
                <?php wp_nonce_field('wpmm_test_notification'); ?>
                <input type="hidden" name="action" value="wpmm_test_notification">
                <button type="submit" class="button">Send Test Alert to All Enabled Channels</button>
            </form>

            <h2>Email Digest</h2>
            <?php if (isset($_GET['digest_saved'])): ?><div class="notice notice-success is-dismissible"><p>Digest settings saved.</p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p>Instead of sending one email per event (which can arrive far too frequently to be useful), batch every event into a single, table-formatted summary email sent at a regular interval - similar to how Wordfence's own security digest works. Events are grouped into clear sections (Blocked IPs & Firewall, Accounts & Logins, Malware & Scan Findings, Other) with severity, description, and time for each. No digest is ever sent for an interval with zero events - this only reduces email volume, it never adds an empty one.</p>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_digest_settings'); ?>
                <input type="hidden" name="action" value="wpmm_save_digest_settings">
                <?php $wpmm_digest_custom = WPMM_Email_Digest::can_customize(); ?>
                <?php if ($wpmm_digest_custom && class_exists('WPMM_Pro_Admin')): WPMM_Pro_Admin::section_digest_schedule(); ?>
                <?php else: ?>
                <p class="description wpmm-s-11fb00d">A weekly security digest collects every attack, file and scan event from the week into one email.</p>
                <?php endif; ?>
                <p class="description"><?php echo (int) WPMM_Email_Digest::get_pending_count(); ?> unique event(s) queued for the next digest<?php $wpmm_next = wp_next_scheduled('wpmm_send_email_digest'); echo $wpmm_next ? ', next send ' . esc_html(human_time_diff(time(), $wpmm_next)) . ' from now' : ''; ?>. Repeats of the same event are counted, not listed again.</p>
                <button type="submit" class="button button-primary">Save Settings</button>
            </form>

            <?php if (isset($_GET['digest_sent'])): ?><div class="notice notice-success is-dismissible"><p>Digest sent - or nothing was queued, in which case nothing was sent.</p></div><?php endif; ?>
            <?php if ($wpmm_digest_custom && WPMM_Email_Digest::get_pending_count() > 0): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_send_digest_now'); ?>
                    <input type="hidden" name="action" value="wpmm_send_digest_now">
                    <button type="submit" class="button">Send Queued Digest Now (<?php echo (int) WPMM_Email_Digest::get_pending_count(); ?> pending)</button>
                </form>
            <?php endif; ?>
        <?php if (!$embedded): ?></div><?php endif; ?>
        <?php
    }

public static function render_backups() {
        if (!current_user_can('manage_options')) return;

        $backups = WPMM_Backup::get_backups();
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('database-export', 'Backups', 'Database and file backups, with one-click restore for the database and downloadable file archives.'); ?>

            <?php if (isset($_GET['created'])): ?><div class="notice notice-success"><p>Backup created.</p></div><?php endif; ?>
            <?php if (isset($_GET['restored'])): ?><div class="notice notice-success"><p>Database restored. A snapshot of the previous database was automatically saved first.</p></div><?php endif; ?>
            <?php if (isset($_GET['wpmm_error'])): ?><div class="notice notice-error"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['wpmm_error']))); ?></p></div><?php endif; ?>

            <div class="wpmm-info-box">
                <p>Database backups can be restored with one click (a safety snapshot of the current database is always taken first). File backups are downloadable but must be restored manually - automatically overwriting a live site's files is one of the easiest ways to make a bad situation worse, so that step is intentionally left in your hands.</p>
            </div>

            <div class="wpmm-inline-form wpmm-s-3019698">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_create_backup'); ?>
                    <input type="hidden" name="action" value="wpmm_create_backup">
                    <input type="hidden" name="backup_type" value="database">
                    <button type="submit" class="button button-primary">Backup Database Now</button>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_create_backup'); ?>
                    <input type="hidden" name="action" value="wpmm_create_backup">
                    <input type="hidden" name="backup_type" value="files_full">
                    <button type="submit" class="button">Backup Files Now (Full)</button>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_create_backup'); ?>
                    <input type="hidden" name="action" value="wpmm_create_backup">
                    <input type="hidden" name="backup_type" value="files_incremental">
                    <button type="submit" class="button">Backup Files Now (Incremental)</button>
                </form>
            </div>

            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>Label</th><th>Type</th><th>Size</th><th>Created</th><th></th></tr></thead>
                <tbody>
                <?php if (empty($backups)): ?>
                    <tr><td colspan="5">No backups yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($backups as $b): ?>
                    <tr>
                        <td><?php echo esc_html($b['label']); ?></td>
                        <td><?php echo esc_html(ucwords(str_replace('_', ' ', $b['type']))); ?></td>
                        <td><?php echo esc_html(size_format($b['file_size'])); ?></td>
                        <td><?php echo esc_html($b['created_at']); ?> UTC</td>
                        <td>
                            <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=wpmm_download_backup&id=' . (int) $b['id']), 'wpmm_download_backup')); ?>">Download</a>
                            <?php if ($b['type'] === 'database'): ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('This will REPLACE the current database with this backup (a safety snapshot is taken first). Continue?');">
                                    <?php wp_nonce_field('wpmm_restore_db_backup'); ?>
                                    <input type="hidden" name="action" value="wpmm_restore_db_backup">
                                    <input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>">
                                    <button type="submit" class="button button-small button-link-delete">Restore</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('Delete this backup permanently?');">
                                <?php wp_nonce_field('wpmm_delete_backup'); ?>
                                <input type="hidden" name="action" value="wpmm_delete_backup">
                                <input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>">
                                <button type="submit" class="button button-small">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="description">Backups older than the 10 most recent (per type) are removed automatically once a day.</p>

            <h2>Quarantined Files</h2>
            <p class="description">Individual malware files that were removed from the site by the scanner - each one is backed up here and can be restored.</p>
            <?php
            $quarantine_items = class_exists('WPMM_Remediation') ? WPMM_Remediation::get_quarantine_list() : [];
            ?>
            <?php if (empty($quarantine_items)): ?>
                <p>No quarantined files.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Original Path</th><th>Status</th><th>Backed Up At</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($quarantine_items as $q): ?>
                        <tr>
                            <td><code><?php echo esc_html($q['original_path']); ?></code></td>
                            <td>
                                <?php
                                $status_labels = ['quarantined' => 'Quarantined (file removed from site)', 'restored' => 'Restored', 'erased' => 'Backup erased'];
                                echo esc_html($status_labels[$q['status']] ?? $q['status']);
                                ?>
                            </td>
                            <td><?php echo esc_html($q['quarantined_at']); ?> UTC</td>
                            <td>
                                <?php if ($q['status'] === 'quarantined'): ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form">
                                        <?php wp_nonce_field('wpmm_restore_file'); ?>
                                        <input type="hidden" name="action" value="wpmm_restore_file">
                                        <input type="hidden" name="id" value="<?php echo (int) $q['id']; ?>">
                                        <button type="submit" class="button button-small">Restore</button>
                                    </form>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('This permanently deletes the backup copy. It cannot be undone. Continue?');">
                                        <?php wp_nonce_field('wpmm_erase_backup'); ?>
                                        <input type="hidden" name="action" value="wpmm_erase_backup">
                                        <input type="hidden" name="id" value="<?php echo (int) $q['id']; ?>">
                                        <button type="submit" class="button button-small button-link-delete">Erase Backup</button>
                                    </form>
                                <?php else: ?>
                                    &mdash;
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

public static function render_reports() {
        if (!current_user_can('manage_options')) return;

        $reports = WPMM_Reports::get_reports();
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('media-document', 'Security Reports', 'Client-presentable weekly reports - security score, findings, firewall activity, and recommendations.'); ?>

            <?php if (isset($_GET['generated'])): ?><div class="notice notice-success"><p>Report generated.</p></div><?php endif; ?>
            <?php if (isset($_GET['email_settings_saved'])): ?><div class="notice notice-success"><p>Settings saved.</p></div><?php endif; ?>

            <div class="wpmm-info-box">
                <p>Reports are generated automatically every week, or on demand below. Each is a self-contained HTML page - open it and use your browser's "Print &rarr; Save as PDF" to get a PDF to send a client.</p>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:16px;">
                <?php wp_nonce_field('wpmm_save_weekly_report_email'); ?>
                <input type="hidden" name="action" value="wpmm_save_weekly_report_email">
                <div class="wpmm-toggle-row">
                    <label class="wpmm-toggle-switch">
                        <input type="checkbox" name="email_enabled" value="1" <?php checked(WPMM_Reports::is_email_enabled()); ?>>
                        <span class="wpmm-toggle-slider"></span>
                    </label>
                    <div class="wpmm-toggle-label">
                        <strong>Email the weekly report automatically</strong>
                        <span>Sent to the address configured under Settings &rsaquo; Notifications</span>
                    </div>
                </div>
                <button type="submit" class="button button-primary">Save Settings</button>
            </form>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:16px;">
                <?php wp_nonce_field('wpmm_save_daily_digest_setting'); ?>
                <input type="hidden" name="action" value="wpmm_save_daily_digest_setting">
                <div class="wpmm-toggle-row">
                    <label class="wpmm-toggle-switch">
                        <input type="checkbox" name="enabled" value="1" <?php checked(WPMM_Reports::is_daily_digest_enabled()); ?>>
                        <span class="wpmm-toggle-slider"></span>
                    </label>
                    <div class="wpmm-toggle-label">
                        <strong>Email a daily security digest</strong>
                        <span>A shorter, more frequent summary than the weekly report - covers the last 24 hours, with a plain-language executive summary built entirely from this site's own real telemetry.</span>
                    </div>
                </div>
                <button type="submit" class="button button-primary">Save Settings</button>
            </form>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_generate_report'); ?>
                <input type="hidden" name="action" value="wpmm_generate_report">
                <button type="submit" class="button button-primary">Generate Report Now (Last 7 Days)</button>
            </form>

            <?php if (isset($_GET['waf_report_sent'])): ?><div class="notice notice-success is-dismissible"><p>WAF attack report emailed.</p></div><?php endif; ?>
            <?php if (class_exists('WPMM_Notifications')): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:10px;">
                    <?php wp_nonce_field('wpmm_send_waf_report'); ?>
                    <input type="hidden" name="action" value="wpmm_send_waf_report">
                    <button type="submit" class="button">Email WAF Attack Report Now</button>
                </form>
            <?php endif; ?>

            <table class="wp-list-table widefat fixed striped wpmm-s-b0043ef">
                <thead><tr><th>Title</th><th>Period</th><th>Generated</th><th></th></tr></thead>
                <tbody>
                <?php if (empty($reports)): ?>
                    <tr><td colspan="4">No reports yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($reports as $r): ?>
                    <tr>
                        <td><?php echo esc_html($r['title']); ?></td>
                        <td class="wpmm-s-6b9c179"><?php echo esc_html($r['period_start']); ?> &rarr; <?php echo esc_html($r['period_end']); ?></td>
                        <td><?php echo esc_html($r['created_at']); ?> UTC</td>
                        <td>
                            <a class="button button-small" target="_blank" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=wpmm_view_report&id=' . (int) $r['id']), 'wpmm_view_report')); ?>">View / Print</a>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('Delete this report?');">
                                <?php wp_nonce_field('wpmm_delete_report'); ?>
                                <input type="hidden" name="action" value="wpmm_delete_report">
                                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                                <button type="submit" class="button button-small">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function render_security_baseline() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('security_baseline')) return WPMM_Pro_Admin::render_security_baseline();
        self::pro_unavailable('security_baseline', false);
    }

public static function render_configuration() {
        if (!current_user_can('manage_options')) return;

        $findings = WPMM_Configuration_Security::get_findings('open');
        $last_scan = get_option('wpmm_config_last_scan', '');
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('admin-settings', 'Configuration Security', 'Checks wp-config.php, .htaccess, and PHP settings for common misconfigurations - never displays actual secret values.'); ?>

            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card <?php echo count($findings) > 0 ? 'wpmm-warn' : 'wpmm-ok'; ?>"><div class="wpmm-stat-number"><?php echo count($findings); ?></div><div class="wpmm-stat-label">Open Findings</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-0cf08eb"><?php echo $last_scan ? esc_html($last_scan) . ' UTC' : 'Never'; ?></div><div class="wpmm-stat-label">Last Scan</div></div>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_scan_configuration'); ?>
                <input type="hidden" name="action" value="wpmm_scan_configuration">
                <button type="submit" class="button button-primary">Scan Configuration Now</button>
            </form>

            <h2>Findings</h2>
            <?php if (empty($findings)): ?>
                <p class="wpmm-all-clean">No configuration issues found.</p>
            <?php endif; ?>
            <?php foreach ($findings as $f): ?>
                <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($f['severity']); ?>">
                    <div class="wpmm-finding-header"><?php echo wp_kses(self::severity_badge($f['severity']), WPMM_Kses::allowed()); ?></div>
                    <div class="wpmm-finding-reason"><?php echo esc_html($f['description']); ?></div>
                    <div class="wpmm-finding-reason"><strong>Recommendation:</strong> <?php echo esc_html($f['recommendation']); ?></div>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form">
                        <?php wp_nonce_field('wpmm_config_status'); ?>
                        <input type="hidden" name="action" value="wpmm_config_status">
                        <input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
                        <button type="submit" name="status" value="resolved" class="button">Mark Resolved</button>
                        <button type="submit" name="status" value="ignored" class="button">Ignore</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <h2>Zero-Trust File-Write Protection</h2>
            <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p>Setting saved.</p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p><strong>Tier 1 (always on):</strong> wraps WordPress's own file-write API (used by core/plugin/theme installers and well-behaved plugins) - blocks writes to wp-config.php, the root .htaccess, or any .php file inside uploads/ unless it's part of a genuine WordPress update.</p>
                <p><strong>Tier 2 (advanced, opt-in):</strong> also intercepts raw PHP file-write calls (fwrite/file_put_contents) that bypass WordPress's own API entirely - this catches more, including most real-world malware, but is a more invasive technique. <strong>Test thoroughly after enabling</strong> before relying on it.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_toggle_file_guard_tier2'); ?>
                    <input type="hidden" name="action" value="wpmm_toggle_file_guard_tier2">
                    <label><input type="checkbox" name="enabled" value="1" <?php checked(WPMM_File_Guard::is_tier2_enabled()); ?> onchange="this.form.submit()"> Enable Tier 2 (advanced raw file-write interception)</label>
                </form>
            </div>

            <h3>Recently Blocked Writes</h3>
            <?php $blocked_writes = WPMM_File_Guard::get_recent_blocks(20); ?>
            <?php if (empty($blocked_writes)): ?>
                <p class="wpmm-all-clean">No suspicious file writes blocked yet.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Path</th><th>Reason</th><th>Source</th><th>When</th></tr></thead>
                    <tbody>
                    <?php foreach ($blocked_writes as $b): ?>
                        <tr>
                            <td><code class="wpmm-s-8b68521"><?php echo esc_html($b['path']); ?></code></td>
                            <td class="wpmm-s-6b9c179"><?php echo esc_html($b['reason']); ?></td>
                            <td><?php echo esc_html($b['backtrace']); ?></td>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($b['time']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

public static function render_secrets() {
        if (!current_user_can('manage_options')) return;

        $subtab = isset($_GET['subtab']) ? sanitize_key($_GET['subtab']) : 'findings';
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('privacy', 'Secret Scanner', 'Looks for accidentally-exposed API keys, credentials, and private keys. Values are always masked - never shown in full.'); ?>

            <div class="wpmm-filter-tabs">
                <a href="?page=wpmm-security-hub&tab=secrets&subtab=findings" class="<?php echo $subtab === 'findings' ? 'active' : ''; ?>">Findings</a>
                <a href="?page=wpmm-security-hub&tab=secrets&subtab=fuzzy-hash" class="<?php echo $subtab === 'fuzzy-hash' ? 'active' : ''; ?>">Fuzzy Hash Signatures</a>
            </div>

            <?php if ($subtab === 'fuzzy-hash'): self::render_fuzzy_hash_subtab(); else: self::render_secrets_findings_subtab(); endif; ?>
        </div>
        <?php
    }

    protected static function render_secrets_findings_subtab() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('scan_secrets')) return WPMM_Pro_Admin::render_secrets_findings_subtab();
        self::pro_unavailable('scan_secrets', false);
    }

    protected static function render_fuzzy_hash_subtab() {
        $signatures = WPMM_FuzzyHash::get_signatures();
        $computed = get_transient('wpmm_last_computed_fuzzy_hash');
        ?>
            <div class="wpmm-info-box">
                <p><strong>How this works:</strong> unlike an exact-hash match (which only catches a byte-for-byte identical file), a fuzzy hash still recognizes a <em>modified copy</em> of a known malicious file - renamed variables, added comments/whitespace, minor edits - as "80% similar to WSO Shell", for example. It won't catch a file that's been heavily rewritten from scratch (that's what the signature/entropy/behavioral checks elsewhere in this plugin are for) - this is one extra layer, not a replacement for the others.</p>
            </div>

            <?php if (isset($_GET['added'])): ?><div class="notice notice-success"><p>Signature added.</p></div><?php endif; ?>

            <h2>Step 1: Compute a Fuzzy Hash</h2>
            <p class="description">Paste the content of a file you've confirmed is malicious (e.g. from Quarantine, or a sample you're investigating) to get its fuzzy hash.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_compute_fuzzy_hash'); ?>
                <input type="hidden" name="action" value="wpmm_compute_fuzzy_hash">
                <textarea class="wpmm-s-73d2908" name="sample_content" rows="8" placeholder="Paste suspicious file content here..."></textarea>
                <button type="submit" class="button wpmm-s-d431697">Compute Fuzzy Hash</button>
            </form>
            <?php if (isset($_GET['computed'])): ?>
                <div class="wpmm-info-box wpmm-s-5371db1">
                    <p><strong>Computed hash:</strong> <code><?php echo esc_html($computed ?: '(content too short to hash)'); ?></code></p>
                    <p class="description">Copy this into the form below to save it as a known-family signature.</p>
                </div>
            <?php endif; ?>

            <h2>Step 2: Add a Signature</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_add_fuzzy_signature'); ?>
                <input type="hidden" name="action" value="wpmm_add_fuzzy_signature">
                <table class="form-table">
                    <tr><th>Family name</th><td><input class="wpmm-s-291674d" type="text" name="family" placeholder="e.g. WSO Shell variant" required></td></tr>
                    <tr><th>Fuzzy hash</th><td><input type="text" name="hash" value="<?php echo esc_attr($computed ?: ''); ?>" style="width:500px;font-family:monospace;" required></td></tr>
                    <tr><th>Match threshold</th><td><input class="wpmm-s-8db8d85" type="number" name="threshold" value="60" min="1" max="100"> % (higher = stricter, fewer false positives; lower = catches more variants but riskier)</td></tr>
                    <tr><th>Notes</th><td><input class="wpmm-s-58b1d7b" type="text" name="notes" placeholder="Optional context"></td></tr>
                </table>
                <button type="submit" class="button button-primary">Add Signature</button>
            </form>

            <h2>Known Signatures (<?php echo count($signatures); ?>)</h2>
            <p class="description">This list is stored locally and can be extended at any time without a plugin update - just add entries here (or share/import a list from your own research).</p>
            <?php if (empty($signatures)): ?>
                <p>No signatures added yet. Fuzzy-hash matching is skipped entirely until at least one is added.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Family</th><th>Threshold</th><th>Notes</th><th>Added</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($signatures as $i => $sig): ?>
                        <tr>
                            <td><?php echo esc_html($sig['family']); ?></td>
                            <td><?php echo (int) $sig['threshold']; ?>%</td>
                            <td><?php echo esc_html($sig['notes']); ?></td>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($sig['added_at']); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Remove this signature?');">
                                    <?php wp_nonce_field('wpmm_remove_fuzzy_signature'); ?>
                                    <input type="hidden" name="action" value="wpmm_remove_fuzzy_signature">
                                    <input type="hidden" name="index" value="<?php echo (int) $i; ?>">
                                    <button type="submit" class="button button-small button-link-delete">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif;
    }

    public static function render_steganography() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('scan_media')) return WPMM_Pro_Admin::render_steganography();
        self::pro_unavailable('scan_media', false);
    }

    public static function render_js_scanner() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('scan_js_skimmer')) return WPMM_Pro_Admin::render_js_scanner();
        self::pro_unavailable('scan_js_skimmer', false);
    }

    public static function render_vendor_drift() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('vendor_drift')) return WPMM_Pro_Admin::render_vendor_drift();
        self::pro_unavailable('vendor_drift', false);
    }

    public static function handle_stego_scan_now() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('scan_media')) return WPMM_Pro_Admin::handle_stego_scan_now();
        self::pro_unavailable('scan_media', true);
    }

    public static function handle_js_scan_now() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('scan_js_skimmer')) return WPMM_Pro_Admin::handle_js_scan_now();
        self::pro_unavailable('scan_js_skimmer', true);
    }

    public static function handle_js_update_status() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('scan_js_skimmer')) return WPMM_Pro_Admin::handle_js_update_status();
        self::pro_unavailable('scan_js_skimmer', true);
    }

    public static function handle_add_trusted_ip() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_add_trusted_ip');
        $result = WPMM_Firewall::add_trusted_ip(sanitize_text_field(wp_unslash($_POST['ip'] ?? '')), sanitize_text_field(wp_unslash($_POST['label'] ?? '')));
        if (is_wp_error($result)) {
            wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=firewall&trusted_error=' . urlencode($result->get_error_message())));
        } else {
            wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=firewall&trusted_added=1'));
        }
        exit;
    }

    public static function handle_save_trusted_proxies() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_trusted_proxies');
        $raw = sanitize_textarea_field(wp_unslash($_POST['proxies'] ?? ''));
        $saved = WPMM_Firewall::set_trusted_proxies(preg_split('/[\s,]+/', $raw));
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('trusted_proxies_saved', implode(', ', $saved), 'Reverse proxies whose forwarded-IP headers the firewall trusts were updated.');
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=firewall&proxies_saved=1#fw-proxies'));
        exit;
    }

    public static function handle_remove_trusted_ip() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_remove_trusted_ip');
        WPMM_Firewall::remove_trusted_ip(sanitize_text_field(wp_unslash($_POST['entry'] ?? '')));
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=firewall'));
        exit;
    }

    public static function handle_save_country_blocking() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_country_blocking');

        $mode = (isset($_POST['mode']) && $_POST['mode'] === 'allowlist') ? 'allowlist' : 'blocklist';
        $countries = isset($_POST['countries']) ? sanitize_text_field(wp_unslash($_POST['countries'])) : '';
        $codes = array_filter(array_map(function ($c) {
            return strtoupper(trim($c));
        }, explode(',', $countries)));
        $codes = array_values(array_unique($codes));

        update_option(WPMM_Firewall::OPTION_COUNTRY_BLOCK_MODE, $mode);
        update_option(WPMM_Firewall::OPTION_BLOCKED_COUNTRIES, $codes);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('country_blocking_updated', 'site', "Country $mode set to: " . (empty($codes) ? 'none (disabled)' : implode(', ', $codes)));
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=firewall&country_saved=1'));
        exit;
    }

    public static function handle_save_rate_limits() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_rate_limits');

        $limits = [];
        foreach (['login', 'comments', 'rest_api', 'xmlrpc'] as $key) {
            $limits[$key] = [
                'limit'  => sanitize_text_field(wp_unslash($_POST['limit_' . $key] ?? '')),
                'window' => sanitize_text_field(wp_unslash($_POST['window_' . $key] ?? '')),
            ];
        }
        WPMM_Firewall::save_rate_limits($limits);

        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=firewall&rate_limits_saved=1'));
        exit;
    }

    public static function handle_stego_update_status() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('scan_media')) return WPMM_Pro_Admin::handle_stego_update_status();
        self::pro_unavailable('scan_media', true);
    }

    public static function handle_register_vendor_baseline() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('vendor_drift')) return WPMM_Pro_Admin::handle_register_vendor_baseline();
        self::pro_unavailable('vendor_drift', true);
    }

    public static function handle_remove_vendor_baseline() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('vendor_drift')) return WPMM_Pro_Admin::handle_remove_vendor_baseline();
        self::pro_unavailable('vendor_drift', true);
    }

    public static function handle_check_vendor_drift() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('vendor_drift')) return WPMM_Pro_Admin::handle_check_vendor_drift();
        self::pro_unavailable('vendor_drift', true);
    }

    public static function render_hub() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('multisite_hub')) return WPMM_Pro_Admin::render_hub();
        self::pro_unavailable('multisite_hub', false);
    }

    public static function render_outbound() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('outbound_monitor')) return WPMM_Pro_Admin::render_outbound();
        self::pro_unavailable('outbound_monitor', false);
    }

public static function render_investigate() {
        if (!current_user_can('manage_options')) return;

        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $event = WPMM_File_Integrity::get_event($id);
        if (!$event) {
            echo '<div class="wrap wpmm-wrap"><p>Event not found.</p></div>';
            return;
        }

        $context = WPMM_File_Integrity::get_related_context($event['file_path'], $event['detected_at']);
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('search', 'Investigate Change', $event['file_path']); ?>

            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-2592cc7"><?php echo esc_html(ucwords(str_replace('_', ' ', $event['event_type']))); ?></div><div class="wpmm-stat-label">Change Type</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-2592cc7"><?php echo esc_html($event['status']); ?></div><div class="wpmm-stat-label">Status</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-0cf08eb"><?php echo esc_html($event['detected_at']); ?> UTC</div><div class="wpmm-stat-label">Detected</div></div>
            </div>

            <h2>Hashes</h2>
            <table class="wp-list-table widefat fixed striped">
                <tr><th>Original Hash</th><td><code><?php echo esc_html($event['old_hash'] ?: '—'); ?></code></td></tr>
                <tr><th>Current Hash</th><td><code><?php echo esc_html($event['new_hash'] ?: '—'); ?></code></td></tr>
                <tr><th>File Size</th><td><?php echo esc_html(size_format((int) $event['file_size'])); ?></td></tr>
            </table>

            <?php if ($event['old_content'] !== null || $event['new_content'] !== null): ?>
                <h2>Before / After</h2>
                <?php if ($event['old_content'] !== null): ?>
                    <p><strong>Before:</strong></p>
                    <pre class="wpmm-code-block wpmm-s-3559382"><?php echo esc_html($event['old_content']); ?></pre>
                <?php endif; ?>
                <?php if ($event['new_content'] !== null): ?>
                    <p><strong>After:</strong></p>
                    <pre class="wpmm-code-block wpmm-s-3559382"><?php echo esc_html($event['new_content']); ?></pre>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($event['diff_summary']): $diff = json_decode($event['diff_summary'], true); if ($diff): ?>
                <h2>Diff Summary</h2>
                <?php if (!empty($diff['removed'])): ?><pre class="wpmm-finding-snippet wpmm-s-799f47f">- <?php echo esc_html(implode("\n- ", $diff['removed'])); ?></pre><?php endif; ?>
                <?php if (!empty($diff['added'])): ?><pre class="wpmm-finding-snippet wpmm-s-da99f4e">+ <?php echo esc_html(implode("\n+ ", $diff['added'])); ?></pre><?php endif; ?>
            <?php endif; endif; ?>

            <h2>Related Malware Finding</h2>
            <?php if ($context['malware_finding']): ?>
                <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($context['malware_finding']['severity']); ?>">
                    <?php echo wp_kses(self::severity_badge($context['malware_finding']['severity']), WPMM_Kses::allowed()); ?>
                    <div class="wpmm-finding-reason"><?php echo esc_html($context['malware_finding']['reason']); ?></div>
                </div>
            <?php else: ?>
                <p>No related malware scanner finding for this file.</p>
            <?php endif; ?>

            <h2>Nearby Activity (&plusmn;10 minutes)</h2>
            <p><strong>Logins:</strong>
            <?php if (empty($context['nearby_logins'])): ?> none.<?php else: ?>
                <?php foreach ($context['nearby_logins'] as $l): ?>
                    <?php echo esc_html($l['user_login'] . ' from ' . $l['ip_address'] . ' (' . $l['status'] . ') at ' . $l['created_at']); ?><br>
                <?php endforeach; ?>
            <?php endif; ?></p>
            <p><strong>Firewall events:</strong>
            <?php if (empty($context['nearby_firewall_events'])): ?> none.<?php else: ?>
                <?php foreach ($context['nearby_firewall_events'] as $e): ?>
                    <?php echo esc_html($e['ip_address'] . ' - ' . $e['reason'] . ' at ' . $e['created_at']); ?><br>
                <?php endforeach; ?>
            <?php endif; ?></p>
        </div>
        <?php
    }

    public static function render_site_detail() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('multisite_hub')) return WPMM_Pro_Admin::render_site_detail();
        self::pro_unavailable('multisite_hub', false);
    }

    public static function render_ip_detail() {
        if (!current_user_can('manage_options')) return;

        $ip = isset($_GET['ip']) ? sanitize_text_field(wp_unslash($_GET['ip'])) : '';
        $events = $ip ? WPMM_Firewall::get_events_for_ip($ip, 100) : [];
        $geo = $ip ? WPMM_GeoIP::lookup($ip) : ['country' => '', 'country_code' => '', 'asn' => ''];
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('visibility', 'IP Activity: ' . $ip, 'Every recorded event from this IP address - what it tried, and on which file/endpoint.'); ?>

            <div class="wpmm-stat-cards">
                <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-2592cc7"><?php echo wp_kses(WPMM_GeoIP::flag_img_html($geo['country_code']), WPMM_Kses::allowed()); ?> <?php echo esc_html($geo['country'] ?: 'Unknown'); ?></div><div class="wpmm-stat-label">Country</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number wpmm-s-3044b60"><?php echo esc_html($geo['asn'] ?: '—'); ?></div><div class="wpmm-stat-label">ASN / Org</div></div>
                <div class="wpmm-stat-card"><div class="wpmm-stat-number"><?php echo count($events); ?></div><div class="wpmm-stat-label">Recorded Events</div></div>
            </div>

            <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=firewall')); ?>" class="button">&larr; Back to Firewall</a>

            <h2>Event History</h2>
            <?php if (empty($events)): ?>
                <p>No events recorded for this IP.</p>
            <?php endif; ?>
            <?php foreach ($events as $e): ?>
                <div class="wpmm-finding-card wpmm-severity-<?php echo esc_attr($e['category'] === 'brute_force' ? 'medium' : 'high'); ?>">
                    <div class="wpmm-finding-header">
                        <span class="wpmm-badge wpmm-badge-high"><?php echo esc_html(ucwords(str_replace('_', ' ', $e['category']))); ?></span>
                        <span class="wpmm-s-885e49b"><?php echo esc_html($e['created_at']); ?> UTC</span>
                    </div>
                    <div class="wpmm-finding-reason"><?php echo esc_html($e['reason']); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    public static function render_settings($embedded = false) {
        if (!current_user_can('manage_options')) return;
        ?>
        <?php if (!$embedded): ?><div class="wrap wpmm-wrap">
            <?php self::render_hero('admin-generic', 'Settings'); ?>
        <?php else: ?><h2 id="general">General</h2><?php endif; ?>
            <p class="description">This plugin protects the WordPress site it's installed on. There are no other sites to configure here.</p>

            <h3>Setup Wizard</h3>
            <p class="description">Re-run the guided setup at any time - your existing settings won't be reset, and any step you'd already finished is shown as already complete.</p>
            <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-setup-wizard&step=welcome')); ?>" class="button">Re-run Setup Wizard</a>
        <?php if (!$embedded): ?></div><?php endif; ?>
        <?php
    }

public static function render_settings_all() {
        if (!current_user_can('manage_options')) return;
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('admin-generic', 'Settings', 'Every configuration option on one page - jump to a section, or just scroll.'); ?>

            <?php
            $wpmm_notif_settings = get_option('wpmm_notification_settings', []);
            $wpmm_notif_on = !empty($wpmm_notif_settings['email_enabled']) || !empty($wpmm_notif_settings['slack_enabled']) || !empty($wpmm_notif_settings['teams_enabled']) || !empty($wpmm_notif_settings['discord_enabled']);
            $wpmm_2fa_on = (bool) get_option(WPMM_Two_Factor::OPTION_ENABLED, false);
            $wpmm_login_url_on = class_exists('WPMM_Login_URL') && WPMM_Login_URL::is_enabled();
            $wpmm_remote_on = class_exists('WPMM_Child') && WPMM_Child::is_enabled();
            ?>
            <div class="wpmm-settings-jumpnav">
                <a href="#notifications"><span class="wpmm-nav-dot <?php echo $wpmm_notif_on ? 'is-on' : 'is-off'; ?>"></span>Notifications</a>
                <a href="#two-factor-auth"><span class="wpmm-nav-dot <?php echo $wpmm_2fa_on ? 'is-on' : 'is-off'; ?>"></span>Two-Factor Auth</a>
                <a href="#login-url"><span class="wpmm-nav-dot <?php echo $wpmm_login_url_on ? 'is-on' : 'is-off'; ?>"></span>Login URL</a>
                <a href="#remote-access"><span class="wpmm-nav-dot <?php echo $wpmm_remote_on ? 'is-on' : 'is-off'; ?>"></span>Remote Access</a>
                <a href="#general">General</a>
            </div>

            <div class="wpmm-settings-section">
                <?php self::render_notifications(true); ?>
            </div>
            <div class="wpmm-settings-section">
                <?php self::render_2fa_settings(true); ?>
            </div>
            <div class="wpmm-settings-section">
                <?php self::render_login_url_settings(true); ?>
            </div>
            <div class="wpmm-settings-section">
                <?php self::render_remote_access(true); ?>
            </div>
            <div class="wpmm-settings-section">
                <?php self::render_settings(true); ?>
            </div>
        </div>
        <?php
    }

public static function render_firewall() {
        if (!current_user_can('manage_options')) return;

        $blocked = WPMM_Firewall::get_blocked_ips();
        $range = isset($_GET['range']) && in_array(sanitize_text_field(wp_unslash($_GET['range'])), ['24hours', '7days', '30days'], true) ? sanitize_text_field(wp_unslash($_GET['range'])) : '24hours';
        $top_ips = WPMM_Firewall::get_top_attacking_ips($range, 10);

$by_country = [];
        foreach ($top_ips as $row) {
            $c = $row['country'] ?: 'Unknown';
            if (!isset($by_country[$c])) $by_country[$c] = ['country' => $c, 'country_code' => $row['country_code'], 'count' => 0];
            $by_country[$c]['count'] += (int) $row['block_count'];
        }
        usort($by_country, function ($a, $b) { return $b['count'] <=> $a['count']; });

        $trusted_ips = WPMM_Firewall::get_trusted_ips();
        $login_filter = isset($_GET['login_filter']) && $_GET['login_filter'] === 'failed' ? 'failed' : 'success';
        $recent_logins = array_filter(
            class_exists('WPMM_User_Security') ? WPMM_User_Security::get_login_activity(100) : [],
            function ($l) use ($login_filter) { return $l['status'] === $login_filter; }
        );
        $recent_logins = array_slice($recent_logins, 0, 8);
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('lock', 'Firewall / IP Blocks', 'Automatic and manual IP blocking for attacks seen through WordPress.'); ?>

            <div class="wpmm-settings-jumpnav">
                <a href="#fw-overview">Overview</a>
                <a href="#fw-top-ips">Top IPs</a>
                <a href="#fw-hardening">Server Hardening</a>
                <a href="#fw-block-ip">Block IP</a>
                <a href="#fw-honeypot">Honeypot</a>
                <a href="#fw-rate-limiting">Rate Limiting</a>
                <a href="#fw-country">Country Blocking</a>
                <a href="#fw-trusted">Trusted IPs</a>
                <a href="#fw-reputation">IP Reputation</a>
                <a href="#fw-blocked">Blocked IPs (<?php echo count($blocked); ?>)</a>
                <a href="#fw-waf">WAF Engine</a>
                <a href="#fw-honeytoken">Honeytoken</a>
            </div>

                <div id="fw-overview" class="wpmm-fw-status-row wpmm-s-0948d9d">
                <div class="wpmm-fw-status-check">
                    <span class="wpmm-fw-checkmark">&#10003;</span>
                    <div>
                        <strong>Firewall Active</strong>
                        <p class="description wpmm-s-9bed7a6">Protecting this site against SQLi, XSS, LFI, webshells, and known attack patterns.</p>
                    </div>
                </div>
                <div class="wpmm-fw-gauges">
                    <?php
                    $lockout_threshold = (int) get_option('wpmm_login_rate_limit', 5);
                    $fake_crawler_on = true; 
                    $trusted_count = count($trusted_ips);
                    ?>
                    <div class="wpmm-fw-gauge"><div class="wpmm-fw-gauge-val">ON</div><div class="wpmm-fw-gauge-label">Web Application Firewall</div></div>
                    <div class="wpmm-fw-gauge"><div class="wpmm-fw-gauge-val"><?php echo esc_html($lockout_threshold); ?></div><div class="wpmm-fw-gauge-label">Failed Logins Before Lockout</div></div>
                    <div class="wpmm-fw-gauge"><div class="wpmm-fw-gauge-val">ON</div><div class="wpmm-fw-gauge-label">Fake Crawler Blocking</div></div>
                    <div class="wpmm-fw-gauge"><div class="wpmm-fw-gauge-val"><?php echo esc_html($trusted_count); ?></div><div class="wpmm-fw-gauge-label">Trusted IPs Configured</div></div>
                </div>
            </div>

            <div id="fw-top-ips" class="wpmm-fw-two-col wpmm-s-0948d9d">
                <div>
                    <h2>Top IPs Blocked</h2>
                    <div class="wpmm-filter-tabs">
                        <a href="<?php echo esc_url(add_query_arg(['page' => 'wpmm-security-hub', 'tab' => 'firewall', 'range' => '24hours'], admin_url('admin.php'))); ?>" class="<?php echo $range === '24hours' ? 'active' : ''; ?>">24 Hours</a>
                        <a href="<?php echo esc_url(add_query_arg(['page' => 'wpmm-security-hub', 'tab' => 'firewall', 'range' => '7days'], admin_url('admin.php'))); ?>" class="<?php echo $range === '7days' ? 'active' : ''; ?>">7 Days</a>
                        <a href="<?php echo esc_url(add_query_arg(['page' => 'wpmm-security-hub', 'tab' => 'firewall', 'range' => '30days'], admin_url('admin.php'))); ?>" class="<?php echo $range === '30days' ? 'active' : ''; ?>">30 Days</a>
                    </div>

                    <?php if (empty($top_ips)): ?>
                        <p>No attack attempts recorded in this time range.</p>
                    <?php else: ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead><tr><th>IP Address</th><th>Country</th><th>ASN / Org</th><th>Attempts</th><th>Threat Score</th><th>First Seen</th><th>Last Seen</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($top_ips as $ip_row): ?>
                                <tr>
                                    <td><code><?php echo esc_html($ip_row['ip_address']); ?></code></td>
                                    <td><?php echo wp_kses(WPMM_GeoIP::flag_img_html($ip_row['country_code']), WPMM_Kses::allowed()); ?> <?php echo esc_html($ip_row['country']); ?></td>
                                    <td class="wpmm-s-8b68521"><?php echo esc_html($ip_row['asn'] ?: '—'); ?></td>
                                    <td><strong><?php echo (int) $ip_row['block_count']; ?></strong></td>
                                    <td><?php echo (int) $ip_row['threat_score']; ?></td>
                                    <td class="wpmm-s-8b68521"><?php echo esc_html($ip_row['first_seen']); ?></td>
                                    <td class="wpmm-s-8b68521"><?php echo esc_html($ip_row['last_seen']); ?></td>
                                    <td><a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-ip-detail&ip=' . urlencode($ip_row['ip_address']))); ?>">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="description">"Local/Private" and a blank ASN/Org mean the IP is in a private/internal range (like 10.x.x.x) - these have no public country or ASN data. If most or all attacking IPs show as Local/Private on a live site, it usually means the site is behind a reverse proxy/CDN - this plugin already checks common forwarding headers (X-Forwarded-For, CF-Connecting-IP) to find the real visitor IP in that case.</p>
                    <?php endif; ?>
                </div>

                <div>
                    <h2>Top Countries by Attacks</h2>
                    <?php if (empty($by_country)): ?>
                        <p class="wpmm-all-clean">No attacks recorded in this time range.</p>
                    <?php else: ?>
                        <div class="wpmm-s-3692d84"><canvas id="wpmm-country-chart"></canvas></div>

                        <?php

$ips_by_country = [];
                        foreach ($top_ips as $row) {
                            $c = $row['country'] ?: 'Unknown';
                            $ips_by_country[$c][] = $row;
                        }
                        ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead><tr><th>Country</th><th>Block Count</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach (array_slice($by_country, 0, 8) as $i => $c): ?>
                                <tr class="wpmm-country-row" data-country-toggle="wpmm-country-detail-<?php echo (int) $i; ?>" style="cursor:pointer;">
                                    <td><?php echo wp_kses(WPMM_GeoIP::flag_img_html($c['country_code']), WPMM_Kses::allowed()); ?> <?php echo esc_html($c['country']); ?></td>
                                    <td><strong><?php echo (int) $c['count']; ?></strong></td>
                                    <td class="wpmm-s-e099ee2">Details &#9662;</td>
                                </tr>
                                <tr id="wpmm-country-detail-<?php echo (int) $i; ?>" style="display:none;">
                                    <td class="wpmm-s-67956f5" colspan="3">
                                        <strong class="wpmm-s-6b9c179">IPs from <?php echo esc_html($c['country']); ?>:</strong>
                                        <table class="wp-list-table widefat fixed striped wpmm-s-d431697">
                                            <thead><tr><th>IP</th><th>ASN / Org</th><th>Attempts</th><th>Threat Score</th><th>Last Seen</th></tr></thead>
                                            <tbody>
                                            <?php foreach ($ips_by_country[$c['country']] ?? [] as $ip_row): ?>
                                                <tr>
                                                    <td class="wpmm-mono"><?php echo esc_html($ip_row['ip_address']); ?></td>
                                                    <td class="wpmm-s-8b68521"><?php echo esc_html($ip_row['asn'] ?: '—'); ?></td>
                                                    <td><?php echo (int) $ip_row['block_count']; ?></td>
                                                    <td><?php echo (int) $ip_row['threat_score']; ?></td>
                                                    <td class="wpmm-s-8b68521"><?php echo esc_html($ip_row['last_seen']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
        <?php ob_start(); ?>
                        document.querySelectorAll('.wpmm-country-row').forEach(function (row) {
                            row.addEventListener('click', function () {
                                var target = document.getElementById(row.getAttribute('data-country-toggle'));
                                if (target) target.style.display = getComputedStyle(target).display === 'none' ? 'table-row' : 'none';
                            });
                        });
                        (function() {
                            function initCountryChart() {
                                if (typeof Chart === 'undefined') { setTimeout(initCountryChart, 100); return; }
                                var el = document.getElementById('wpmm-country-chart');
                                if (!el) return;
                                new Chart(el, {
                                    type: 'bar',
                                    data: {
                                        labels: <?php echo wp_json_encode(array_column(array_slice($by_country, 0, 8), 'country')); ?>,
                                        datasets: [{
                                            label: 'Blocked Attempts',
                                            data: <?php echo wp_json_encode(array_column(array_slice($by_country, 0, 8), 'count')); ?>,
                                            backgroundColor: '#B58A45',
                                            borderRadius: 4
                                        }]
                                    },
                                    options: {
                                        responsive: true,
                                        maintainAspectRatio: false,
                                        indexAxis: 'y',
                                        plugins: { legend: { display: false } },
                                        scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
                                    }
                                });
                            }
                            initCountryChart();
                        })();
                        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
                    <?php endif; ?>

                    <h2 class="wpmm-s-3ae1f62">Recent Login Attempts</h2>
                    <div class="wpmm-filter-tabs">
                        <a href="<?php echo esc_url(add_query_arg(['login_filter' => 'success'])); ?>" class="<?php echo $login_filter === 'success' ? 'active' : ''; ?>">Successful</a>
                        <a href="<?php echo esc_url(add_query_arg(['login_filter' => 'failed'])); ?>" class="<?php echo $login_filter === 'failed' ? 'active' : ''; ?>">Failed</a>
                    </div>
                    <?php if (empty($recent_logins)): ?>
                        <p class="wpmm-all-clean">No <?php echo esc_html($login_filter); ?> logins recorded yet.</p>
                    <?php else: ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead><tr><th>Username</th><th>IP</th><th>When</th></tr></thead>
                            <tbody>
                            <?php foreach ($recent_logins as $l): ?>
                                <tr>
                                    <td><?php echo esc_html($l['user_login']); ?></td>
                                    <td><code><?php echo esc_html($l['ip_address']); ?></code></td>
                                    <td class="wpmm-s-8b68521"><?php echo esc_html($l['created_at']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <div class="wpmm-section-card" id="fw-hardening">
                <h2 class="wpmm-s-f2536ff">Recommended Server-Level Hardening (do this too)</h2>
                <p class="description">Add this to your site's configuration to stop <em>any</em> PHP file in the uploads folder from ever executing, even if one gets planted there in the future. This works at a layer this plugin cannot reach on its own.</p>

                <p><strong>If you use Apache</strong> - add to <code>wp-content/uploads/.htaccess</code>:</p>
                <pre class="wpmm-code-block">&lt;FilesMatch "\.(php|phtml|phar)$"&gt;
    Require all denied
&lt;/FilesMatch&gt;</pre>

                <p><strong>If you use Nginx</strong> - add inside your server block:</p>
                <pre class="wpmm-code-block">location ~* /wp-content/uploads/.*\.(php|phtml|phar)$ {
    deny all;
}</pre>
            </div>

            <div class="wpmm-section-card" id="fw-block-ip">
                <h2 class="wpmm-s-f2536ff">Block an IP Manually</h2>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_block_ip'); ?>
                    <input type="hidden" name="action" value="wpmm_block_ip">
                    <table class="form-table">
                        <tr>
                            <th><label for="wpmm_ip">IP Address</label></th>
                            <td><input type="text" id="wpmm_ip" name="ip_address" class="regular-text" required placeholder="203.0.113.42"></td>
                        </tr>
                        <tr>
                            <th><label for="wpmm_reason">Reason</label></th>
                            <td><input type="text" id="wpmm_reason" name="reason" class="regular-text" placeholder="e.g. repeated login attempts"></td>
                        </tr>
                    </table>
                    <button type="submit" class="button button-primary">Block IP</button>
                </form>
            </div>

            <div class="wpmm-section-card" id="fw-honeypot">
                <h2 class="wpmm-s-f2536ff">Honeypot / Deception Layer</h2>
                <?php if (isset($_GET['honeypot_rotated'])): ?><div class="notice notice-success"><p>Honeypot bait paths regenerated.</p></div><?php endif; ?>
                <div class="wpmm-info-box">
                    <p>This plugin watches for requests to a rotating set of fake "bait" file paths and AJAX actions that no legitimate visitor has any reason to request (e.g. <code>.env</code>, <code>wp-config.php.bak</code>, common webshell filenames). Any hit is treated as 100% confirmed malicious and the IP is instantly blocked - no scoring, no review needed, since nothing legitimate would ever trigger this.</p>
                    <p class="description">Last rotated: <?php echo esc_html(get_option('wpmm_honeypot_last_rotated', 'Never')); ?> UTC. Currently watching <?php echo count(WPMM_Honeypot::get_paths()); ?> bait path(s) and <?php echo count(WPMM_Honeypot::get_ajax_actions()); ?> bait AJAX action(s), rotated weekly so they can't be permanently fingerprinted.</p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Generate a fresh set of bait paths now?');">
                        <?php wp_nonce_field('wpmm_rotate_honeypots'); ?>
                        <input type="hidden" name="action" value="wpmm_rotate_honeypots">
                        <button type="submit" class="button">Rotate Now</button>
                    </form>
                </div>

                <h3>Recent Honeypot Hits</h3>
                <?php $honeypot_hits = WPMM_Honeypot::get_recent_hits(50); ?>
                <?php if (empty($honeypot_hits)): ?>
                    <p class="wpmm-all-clean">No honeypot hits recorded - no confirmed attackers caught yet.</p>
                <?php else: ?>
                    <?php self::render_expandable_table(function () use ($honeypot_hits) { ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead><tr><th>IP Address</th><th>Type</th><th>Target</th><th>When</th></tr></thead>
                            <tbody>
                            <?php foreach ($honeypot_hits as $h): ?>
                                <tr>
                                    <td><code><?php echo esc_html($h['ip_address']); ?></code></td>
                                    <td><span class="wpmm-badge wpmm-badge-critical"><?php echo esc_html(ucfirst($h['honeypot_type'])); ?></span></td>
                                    <td><code><?php echo esc_html($h['target']); ?></code></td>
                                    <td class="wpmm-s-8b68521"><?php echo esc_html($h['created_at']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php }, count($honeypot_hits), 10); ?>
                <?php endif; ?>
            </div>

<div class="wpmm-section-card" id="fw-rate-limiting">
            <h2>Rate Limiting</h2>
            <?php if (isset($_GET['rate_limits_saved'])): ?><div class="notice notice-success"><p>Saved.</p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p>How many requests an IP can make to these commonly-abused endpoints before it's temporarily blocked. Defaults work for most sites - raise a limit if this site has heavy legitimate traffic on it (e.g. a very active comments section).</p>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_rate_limits'); ?>
                <input type="hidden" name="action" value="wpmm_save_rate_limits">
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Endpoint</th><th>Max Requests</th><th>Per (seconds)</th></tr></thead>
                    <tbody>
                    <?php $rl = WPMM_Firewall::get_rate_limits(); $labels = ['login' => 'Login attempts (wp-login.php)', 'comments' => 'Comment submissions', 'rest_api' => 'REST API requests', 'xmlrpc' => 'XML-RPC requests', 'admin_ajax' => 'AJAX requests (admin-ajax.php)']; ?>
                    <?php foreach ($labels as $key => $label): ?>
                        <tr>
                            <td><?php echo esc_html($label); ?></td>
                            <td><input type="number" min="1" name="limit_<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($rl[$key]['limit']); ?>" style="width:80px;"></td>
                            <td><input type="number" min="10" name="window_<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($rl[$key]['window']); ?>" style="width:80px;"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p><button type="submit" class="button button-primary">Save Rate Limits</button></p>
            </form>
            </div>

            <div class="wpmm-section-card" id="fw-country">
            <h2>Country Blocking</h2>
            <?php if (isset($_GET['country_saved'])): ?><div class="notice notice-success"><p>Saved.</p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p>Block (or, in allowlist mode, <em>only permit</em>) frontend traffic from specific countries. This never affects a logged-in user, even browsing the front end from abroad, so the site owner can never be geography-locked-out of their own site.</p>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_country_blocking'); ?>
                <input type="hidden" name="action" value="wpmm_save_country_blocking">
                <?php $current_mode = WPMM_Firewall::get_country_block_mode(); ?>
                <p>
                    <label><input type="radio" name="mode" value="blocklist" <?php checked($current_mode, 'blocklist'); ?>> Block these countries</label>
                    &nbsp;&nbsp;
                    <label><input type="radio" name="mode" value="allowlist" <?php checked($current_mode, 'allowlist'); ?>> Only allow these countries (block everywhere else)</label>
                </p>
                <p>
                    <input type="text" name="countries" class="regular-text" style="width:400px;" value="<?php echo esc_attr(implode(', ', WPMM_Firewall::get_blocked_countries())); ?>" placeholder="e.g. CN, RU, KP (2-letter country codes, comma-separated)">
                </p>
                <p class="description">Use standard 2-letter country codes (US, GB, IN, CN, RU, etc.), separated by commas. Leave empty to disable.</p>
                <button type="submit" class="button button-primary">Save Country Blocking</button>
            </form>
            </div>

            <div class="wpmm-section-card" id="fw-proxies">
            <h2>Proxies and visitor IPs</h2>
            <div class="wpmm-info-box">
                <p>The firewall sees the address that connects to your server. When your site is behind a proxy, that address is the proxy's, and the visitor's real address is in a forwarded header. The firewall only believes those headers when the connection comes from a proxy it trusts, so a visitor can't pretend to be someone else.</p>
                <p>Trusted automatically: Cloudflare (its published addresses) and your host's own proxy on a private network address. Add your load balancer or CDN here only if it uses public addresses and is not Cloudflare.</p>
            </div>
            <?php if (isset($_GET['proxies_saved'])): ?><div class="notice notice-success"><p>Saved.</p></div><?php endif; ?>
            <?php $remote_seen = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : ''; ?>
            <p>Connection from: <code><?php echo esc_html($remote_seen); ?></code> &middot; Your IP as the firewall sees it: <code><?php echo esc_html(WPMM_Firewall::get_client_ip()); ?></code></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_trusted_proxies'); ?>
                <input type="hidden" name="action" value="wpmm_save_trusted_proxies">
                <p><label for="wpmm_proxies">Trusted proxy addresses (IP or CIDR range, one per line)</label></p>
                <textarea id="wpmm_proxies" name="proxies" rows="3" class="large-text code" placeholder="198.51.100.10&#10;203.0.113.0/24"><?php echo esc_textarea(implode("\n", (array) get_option(WPMM_Firewall::OPTION_TRUSTED_PROXIES, []))); ?></textarea>
                <p><button type="submit" class="button button-primary">Save proxies</button></p>
            </form>
            </div>

            <div class="wpmm-section-card" id="fw-trusted">
            <h2>Trusted IPs</h2>
            <div class="wpmm-info-box">
                <p>A source here bypasses <strong>every</strong> firewall check entirely - never rate-limited, never WAF-scored, never auto-blocked. Use this for your own known office/home IP, or trusted services like uptime monitors (UptimeRobot) or site-management tools (ManageWP, MainWP) that make frequent, repetitive requests that could otherwise look like automated abuse.</p>
            </div>
            <?php if (isset($_GET['trusted_added'])): ?><div class="notice notice-success"><p>Added to the trust list.</p></div><?php endif; ?>
            <?php if (isset($_GET['trusted_error'])): ?><div class="notice notice-error"><p><?php echo esc_html(urldecode(sanitize_text_field(wp_unslash($_GET['trusted_error'])))); ?></p></div><?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_add_trusted_ip'); ?>
                <input type="hidden" name="action" value="wpmm_add_trusted_ip">
                <table class="form-table">
                    <tr>
                        <th><label for="trusted_ip">IP Address or CIDR Range</label></th>
                        <td><input type="text" id="trusted_ip" name="ip" class="regular-text" placeholder="203.0.113.5 or 203.0.113.0/24" required></td>
                    </tr>
                    <tr>
                        <th><label for="trusted_label">Label (optional)</label></th>
                        <td><input type="text" id="trusted_label" name="label" class="regular-text" placeholder="e.g. Office IP, UptimeRobot"></td>
                    </tr>
                </table>
                <button type="submit" class="button button-primary">Add to Trust List</button>
            </form>

            <?php $trusted_ips = WPMM_Firewall::get_trusted_ips(); ?>
            <?php if (!empty($trusted_ips)): ?>
                <table class="wp-list-table widefat fixed striped wpmm-s-002535c">
                    <thead><tr><th>IP / Range</th><th>Label</th><th>Added</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($trusted_ips as $entry => $meta): ?>
                        <tr>
                            <td><code><?php echo esc_html($entry); ?></code></td>
                            <td><?php echo esc_html($meta['label'] ?: '—'); ?></td>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($meta['added_at']); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <?php wp_nonce_field('wpmm_remove_trusted_ip'); ?>
                                    <input type="hidden" name="action" value="wpmm_remove_trusted_ip">
                                    <input type="hidden" name="entry" value="<?php echo esc_attr($entry); ?>">
                                    <button type="submit" class="button button-small">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            </div>

            <div class="wpmm-section-card" id="fw-reputation">
            <h2>External IP Reputation</h2>
            <?php if (isset($_GET['reputation_saved'])): ?><div class="notice notice-success is-dismissible"><p>Saved.</p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p>Reliable IP-reputation services (AbuseIPDB, IPQualityScore, and similar) require a paid API subscription to use at any real production volume, so this plugin doesn't ship a specific commercial integration built-in - embedding one vendor's key/logic directly would force every site onto that one vendor's pricing. This toggle instead enables a documented integration point: if you already have (or later obtain) a subscription to a reputation service, wire it in via the <code>wpmm_ip_reputation_lookup</code> filter, and its score becomes one additional signal in the existing WAF confidence scoring - never an independent block/allow decision on its own. With no provider connected, this stays a complete no-op.</p>
            </div>
            <?php $wpmm_rep_status = class_exists('WPMM_IP_Reputation') ? WPMM_IP_Reputation::get_status_summary() : ['toggle_on' => false, 'has_provider' => false]; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_ip_reputation'); ?>
                <input type="hidden" name="action" value="wpmm_save_ip_reputation">
                <div class="wpmm-toggle-row">
                    <label class="wpmm-toggle-switch">
                        <input type="checkbox" name="enabled" value="1" <?php checked($wpmm_rep_status['toggle_on']); ?>>
                        <span class="wpmm-toggle-slider"></span>
                    </label>
                    <div class="wpmm-toggle-label">
                        <strong>Enable external IP reputation scoring</strong>
                        <span>Requires a provider connected via the <code>wpmm_ip_reputation_lookup</code> filter - currently <?php echo $wpmm_rep_status['has_provider'] ? '<strong class="wpmm-s-49df454">a provider is connected</strong>' : 'no provider is connected'; ?>.</span>
                    </div>
                </div>
                <button type="submit" class="button button-primary">Save Settings</button>
            </form>
            </div>

            <div class="wpmm-section-card" id="fw-blocked">
            <h2>Currently Blocked IPs (<?php echo count($blocked); ?>)</h2>
            <?php if (empty($blocked)): ?>
                <p>No IPs are currently blocked.</p>
            <?php else: ?>
                <?php self::render_expandable_table(function () use ($blocked) { ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead><tr><th>IP Address</th><th>Country</th><th>Risk Score</th><th>Category</th><th>Reason</th><th>Blocked By</th><th>Blocked At</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($blocked as $b): ?>
                            <?php
                            $geo = WPMM_GeoIP::lookup($b['ip_address']);
                            $wpmm_risk = class_exists('WPMM_Risk_Engine') ? WPMM_Risk_Engine::get_ip_risk_score($b['ip_address']) : ['score' => 0];
                            ?>
                            <tr>
                                <td><code><?php echo esc_html($b['ip_address']); ?></code></td>
                                <td><?php echo wp_kses(WPMM_GeoIP::flag_img_html($geo['country_code']), WPMM_Kses::allowed()); ?> <?php echo esc_html($geo['country']); ?></td>
                                <td><span class="wpmm-badge <?php echo $wpmm_risk['score'] >= 60 ? 'wpmm-badge-critical' : ($wpmm_risk['score'] >= 30 ? 'wpmm-badge-high' : 'wpmm-badge-offline'); ?>"><?php echo (int) $wpmm_risk['score']; ?></span></td>
                                <td><?php echo esc_html(ucwords(str_replace('_', ' ', $b['category'] ?? 'manual'))); ?></td>
                                <td><?php echo esc_html($b['reason']); ?></td>
                                <td><?php echo $b['blocked_by'] === 'auto' ? 'Automatic (firewall)' : 'Manual'; ?></td>
                                <td><?php echo esc_html($b['created_at']); ?> UTC</td>
                                <td>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <?php wp_nonce_field('wpmm_unblock_ip'); ?>
                                        <input type="hidden" name="action" value="wpmm_unblock_ip">
                                        <input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>">
                                        <button type="submit" class="button button-small">Unblock</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php }, count($blocked), 10); ?>
            <?php endif; ?>
            </div>

            <div class="wpmm-section-card" id="fw-waf">
            <h2><?php echo wp_kses(WPMM_Icons::render('shield-check', 18), WPMM_Kses::allowed()); ?> Advanced WAF Rule Engine (356 Rules)</h2>
            <?php $wpmm_waf_report = WPMM_WAF_Engine::coverage_report(); ?>
            <div class="wpmm-info-box">
                <p>A 356-rule application-layer detection matrix covering SQL injection, XSS, LFI/RFI, RCE, obfuscation/decode-chains, SSRF, object injection, XXE, file-upload attacks, authorization/CSRF, authentication abuse, and WordPress/plugin-specific exploit patterns - all context-aware and confidence-scored rather than keyword-blacklist based, so an innocent word like "select" or "eval" in normal text is never treated as an attack on its own.</p>
            </div>
            <div class="wpmm-stat-row">
                <div class="wpmm-stat"><div class="wpmm-stat-value"><?php echo (int) $wpmm_waf_report['total']; ?></div><div class="wpmm-stat-label">Rules Registered</div></div>
                <div class="wpmm-stat"><div class="wpmm-stat-value"><?php echo (int) $wpmm_waf_report['implemented']; ?></div><div class="wpmm-stat-label">Rules Implemented</div></div>
            </div>
            <?php
            global $wpdb;
            $waf_recent = WPMM_WAF_Event_Logger::get_recent(50);
            ?>
            <?php if (!empty($waf_recent)): ?>
                <h3>Recent WAF Events</h3>
                <?php self::render_expandable_table(function () use ($waf_recent) { ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead><tr><th class="wpmm-s-5b7e16e">Rule</th><th>Route</th><th class="wpmm-s-c78f494">Action</th><th class="wpmm-s-ee0435f">Confidence</th><th class="wpmm-s-df7d100">Time (UTC)</th></tr></thead>
                        <tbody>
                        <?php foreach ($waf_recent as $e): $wpmm_blocked = ($e['action'] === 'block'); ?>
                            <tr>
                                <td><span class="wpmm-badge wpmm-s-e89ae9a"><?php echo esc_html($e['rule_id']); ?></span> <?php echo esc_html($e['rule_name']); ?></td>
                                <td><code class="wpmm-s-6b9c179"><?php echo esc_html($e['route']); ?></code></td>
                                <td><span class="wpmm-badge <?php echo $wpmm_blocked ? 'wpmm-badge-critical' : 'wpmm-badge-ok'; ?>"><?php echo esc_html(ucfirst($e['action'])); ?></span></td>
                                <td><?php echo esc_html(round(((float) $e['confidence']) * 100)); ?>%</td>
                                <td class="wpmm-s-58aa1b8"><?php echo esc_html($e['created_at']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php }, count($waf_recent), 10); ?>
            <?php else: ?>
                <p class="description">No WAF events recorded yet.</p>
            <?php endif; ?>
            <?php self::render_show_more_script(); ?>
            </div>

            <?php if (class_exists('WPMM_Honeytoken')): ?>
            <div class="wpmm-section-card" id="fw-honeytoken">
            <h2>Honeytoken Bait Files</h2>
            <?php if (isset($_GET['honeytokens_planted'])): ?><div class="notice notice-success is-dismissible"><p>Bait files planted.</p></div><?php endif; ?>
            <?php if (isset($_GET['honeytokens_removed'])): ?><div class="notice notice-success is-dismissible"><p>Bait files removed.</p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p>Plants a handful of fake, realistic-looking "leaked" files (a backup wp-config.php, a database dump, an API-keys file) that no legitimate visitor, admin, or plugin has any reason to ever request. If any one of them is EVER accessed, the requesting IP is automatically blocked and a critical alert is sent immediately - catching an attacker while they're still searching your filesystem, before they ever reach whatever their real target was. This is the one detector in this plugin confident enough to auto-block without human review, precisely because there is no legitimate way to trigger it by accident.</p>
            </div>
            <?php if (WPMM_Honeytoken::is_enabled()): ?>
                <p><strong>Status:</strong> <span class="wpmm-badge wpmm-badge-ok">Active</span> - <?php echo count(WPMM_Honeytoken::get_planted_files()); ?> bait file(s) planted: <code><?php echo esc_html(implode(', ', WPMM_Honeytoken::get_planted_files())); ?></code></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_remove_honeytokens'); ?>
                    <input type="hidden" name="action" value="wpmm_remove_honeytokens">
                    <button type="submit" class="button">Remove Bait Files</button>
                </form>
            <?php else: ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_plant_honeytokens'); ?>
                    <input type="hidden" name="action" value="wpmm_plant_honeytokens">
                    <button type="submit" class="button button-primary">Plant Bait Files</button>
                </form>
            <?php endif; ?>

            <?php $triggers = WPMM_Honeytoken::get_trigger_log(); ?>
            <?php if (!empty($triggers)): ?>
                <h3>Trigger History</h3>
                <table class="wpmm-summary-table">
                    <tr><th>File</th><th>IP Address</th><th>Time</th></tr>
                    <?php foreach (array_slice($triggers, 0, 20) as $t): ?>
                        <tr><td><?php echo esc_html($t['filename']); ?></td><td><?php echo esc_html($t['ip']); ?></td><td><?php echo esc_html($t['time']); ?></td></tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>

            <h2><?php echo wp_kses(WPMM_Icons::render('database', 18), WPMM_Kses::allowed()); ?> Database Honeytoken</h2>
            <?php if (isset($_GET['db_honeytoken_planted'])): ?><div class="notice notice-success is-dismissible"><p>Database honeytoken account created.</p></div><?php endif; ?>
            <?php if (isset($_GET['db_honeytoken_removed'])): ?><div class="notice notice-success is-dismissible"><p>Database honeytoken account removed.</p></div><?php endif; ?>
            <?php if (isset($_GET['db_honeytoken_error'])): ?><div class="notice notice-error"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['db_honeytoken_error']))); ?></p></div><?php endif; ?>
            <div class="wpmm-info-box">
                <p>A different tripwire from the file-based bait above: this plants a fake, unused Administrator account directly in the database. Nothing in wp-admin ever links to it, no email is ever sent about it, and no legitimate process has any reason to ever attempt logging into it - the only way anyone could learn this specific username exists at all is by reading the wp_users table directly (a SQL injection, a leaked database export, or a compromised database credential). Any login attempt against it, successful or not, is a strong signal of database-level compromise. The account itself has zero real privileges even if somehow logged into.</p>
            </div>
            <?php if (WPMM_Honeytoken::is_db_honeytoken_planted()):
                $wpmm_db_ht_user = get_userdata(WPMM_Honeytoken::get_db_honeytoken_user_id()); ?>
                <p><strong>Status:</strong> <span class="wpmm-badge wpmm-badge-ok">Active</span> - account: <code><?php echo esc_html($wpmm_db_ht_user ? $wpmm_db_ht_user->user_login : 'unknown'); ?></code></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_remove_db_honeytoken'); ?>
                    <input type="hidden" name="action" value="wpmm_remove_db_honeytoken">
                    <button type="submit" class="button">Remove Database Honeytoken</button>
                </form>
            <?php else: ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_plant_db_honeytoken'); ?>
                    <input type="hidden" name="action" value="wpmm_plant_db_honeytoken">
                    <button type="submit" class="button button-primary">Create Database Honeytoken</button>
                </form>
            <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

public static function render_quarantine() {
        if (!current_user_can('manage_options')) return;

        $items = WPMM_Remediation::get_quarantine_list();
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('archive', 'Quarantine & Backups', 'Every file this plugin removes is backed up here first.'); ?>
            <p class="description">Every file this plugin removes or repairs is backed up here first. Nothing is ever permanently gone unless you choose "Erase Backup".</p>

            <?php if (empty($items)): ?>
                <p>No backups yet.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Original Path</th><th>Status</th><th>Backed Up At</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $q): ?>
                        <tr>
                            <td><code><?php echo esc_html($q['original_path']); ?></code></td>
                            <td>
                                <?php
                                $status_labels = ['quarantined' => 'Quarantined (file removed from site)', 'restored' => 'Restored', 'erased' => 'Backup erased'];
                                echo esc_html($status_labels[$q['status']] ?? $q['status']);
                                ?>
                            </td>
                            <td><?php echo esc_html($q['quarantined_at']); ?> UTC</td>
                            <td>
                                <?php if ($q['status'] === 'quarantined'): ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form">
                                        <?php wp_nonce_field('wpmm_restore_file'); ?>
                                        <input type="hidden" name="action" value="wpmm_restore_file">
                                        <input type="hidden" name="id" value="<?php echo (int) $q['id']; ?>">
                                        <button type="submit" class="button">Restore</button>
                                    </form>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-inline-form" onsubmit="return confirm('This permanently deletes the backup copy. It cannot be undone. Continue?');">
                                        <?php wp_nonce_field('wpmm_erase_backup'); ?>
                                        <input type="hidden" name="action" value="wpmm_erase_backup">
                                        <input type="hidden" name="id" value="<?php echo (int) $q['id']; ?>">
                                        <button type="submit" class="button button-link-delete">Erase Backup</button>
                                    </form>
                                <?php else: ?>
                                    &mdash;
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

public static function render_core_integrity() {
        if (!current_user_can('manage_options')) return;

        $result = null;
        if (isset($_GET['checked'])) {
            $result = WPMM_Core_Integrity::check();
        }
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('yes-alt', 'Core Integrity Check', 'Compare your WordPress core files against the official WordPress.org release.'); ?>
            <p class="description">Compares your WordPress core files against the official checksums published by WordPress.org for your exact version. This is a much more reliable way to catch tampering in core files than pattern scanning, and "Repair" replaces a file with the genuine official copy rather than guessing.</p>

            <p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=core-integrity&checked=1')); ?>" class="button button-primary">Check Core Integrity Now</a>
            </p>

            <?php if (isset($_GET['integrity_report_sent'])): ?><div class="notice notice-success is-dismissible"><p>File integrity report emailed.</p></div><?php endif; ?>
            <?php if (class_exists('WPMM_Notifications')): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_send_integrity_report'); ?>
                    <input type="hidden" name="action" value="wpmm_send_integrity_report">
                    <button type="submit" class="button">Email File Integrity Report</button>
                </form>
            <?php endif; ?>

            <?php if ($result !== null): ?>
                <?php if (!$result['ok']): ?>
                    <div class="notice notice-error"><p><?php echo esc_html($result['error']); ?></p></div>
                <?php else: ?>
                    <div class="notice notice-info">
                        <p>Checked <?php echo (int) $result['checked_count']; ?> core files for WordPress <?php echo esc_html($result['version']); ?>.</p>
                    </div>

                    <h2>Modified Files (<?php echo count($result['modified']); ?>)</h2>
                    <?php if (empty($result['modified'])): ?>
                        <p class="wpmm-all-clean">No modified core files found. Your WordPress core matches the official release.</p>
                    <?php else: ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead><tr><th>File</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($result['modified'] as $path): ?>
                                <tr>
                                    <td><code><?php echo esc_html($path); ?></code></td>
                                    <td>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('This will back up the current file and replace it with the official WordPress copy. Continue?');">
                                            <?php wp_nonce_field('wpmm_repair_core_file'); ?>
                                            <input type="hidden" name="action" value="wpmm_repair_core_file">
                                            <input type="hidden" name="file_path" value="<?php echo esc_attr($path); ?>">
                                            <button type="submit" class="button">Repair (Restore Official File)</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <?php if (!empty($result['missing'])): ?>
                        <h2>Missing Core Files (<?php echo count($result['missing']); ?>)</h2>
                        <p class="description">
                            These files are part of the official WordPress release but were not found on this site.
                            <strong>This is often normal</strong> - many sites remove unused default themes
                            (Twenty Twenty-Three/Four/Five) or their font files, and that alone is not a sign
                            of compromise. Focus mainly on the "Modified Files" list above; treat this list as
                            lower-priority unless you see files you don't recognize removing on purpose.
                        </p>
                        <table class="wp-list-table widefat fixed striped">
                            <thead><tr><th>File</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($result['missing'] as $path): ?>
                                <tr>
                                    <td><code><?php echo esc_html($path); ?></code></td>
                                    <td>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                            <?php wp_nonce_field('wpmm_repair_core_file'); ?>
                                            <input type="hidden" name="action" value="wpmm_repair_core_file">
                                            <input type="hidden" name="file_path" value="<?php echo esc_attr($path); ?>">
                                            <button type="submit" class="button">Restore Official File</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>

            <h2>Plugin Integrity Check</h2>
            <p class="description">Extends the same official-checksum comparison to WordPress.org-hosted plugins - finds files that were planted in a plugin folder (never part of the official package) or files that were modified from the official release. Only works for plugins actually hosted on WordPress.org; premium/custom plugins have no public checksum registry to compare against and are skipped.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_check_plugin_integrity'); ?>
                <input type="hidden" name="action" value="wpmm_check_plugin_integrity">
                <button type="submit" class="button button-primary">Check Plugin Integrity Now</button>
            </form>

            <?php if (isset($_GET['plugin_checked'])):
                $plugin_result = get_transient('wpmm_plugin_integrity_result');
                if ($plugin_result): ?>
                    <div class="notice notice-info">
                        <p>Checked <?php echo (int) $plugin_result['checked']; ?> WordPress.org-hosted plugin(s) (<?php echo (int) $plugin_result['skipped']; ?> skipped - not on WordPress.org or version not archived).</p>
                    </div>
                    <?php if (!empty($plugin_result['extra_files'])): ?>
                        <div class="wpmm-finding-card wpmm-severity-critical">
                            <div class="wpmm-finding-header"><?php echo wp_kses(self::severity_badge('critical'), WPMM_Kses::allowed()); ?><span>Extra/Planted Files</span></div>
                            <div class="wpmm-finding-reason">These files exist inside a plugin folder but were never part of the official WordPress.org package - a strong sign something was planted here:</div>
                            <pre class="wpmm-code-block"><?php echo esc_html(implode("\n", $plugin_result['extra_files'])); ?></pre>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($plugin_result['modified_files'])): ?>
                        <div class="wpmm-finding-card wpmm-severity-high">
                            <div class="wpmm-finding-header"><?php echo wp_kses(self::severity_badge('high'), WPMM_Kses::allowed()); ?><span>Modified Files</span></div>
                            <div class="wpmm-finding-reason">These files don't match the official WordPress.org release for the installed version:</div>
                            <pre class="wpmm-code-block"><?php echo esc_html(implode("\n", $plugin_result['modified_files'])); ?></pre>
                        </div>
                    <?php endif; ?>
                    <?php if (empty($plugin_result['extra_files']) && empty($plugin_result['modified_files'])): ?>
                        <p class="wpmm-all-clean">All checked plugins match their official WordPress.org release exactly.</p>
                    <?php endif; ?>
                <?php endif;
            endif; ?>

            <h2>Runtime Function-Call Protection</h2>
            <div class="wpmm-info-box">
                <p><strong>What this can and can't do:</strong> eval() is a PHP language construct, not a function - nothing (including this plugin) can disable or intercept it directly without a custom PHP build. What works: real functions like system/exec/shell_exec CAN be disabled server-side via <code>disable_functions</code> in php.ini (VPS/self-managed hosting only - shared hosting users typically can't edit php.ini and should ask their host). Once disabled, this plugin catches and instantly blocks any attempt to call them - a confirmed exploitation signal, not a guess.</p>
                <?php
                $any_disabled = false;
                foreach (WPMM_Function_Guard::DISABLEABLE_FUNCTIONS as $fn) {
                    if (WPMM_Function_Guard::is_function_disabled($fn)) { $any_disabled = true; break; }
                }
                ?>
                <p><strong>Current status:</strong> <?php echo $any_disabled ? '<span class="wpmm-badge wpmm-badge-ok">Some dangerous functions are disabled</span> - this protection is active.' : '<span class="wpmm-badge wpmm-badge-medium">No dangerous functions currently disabled</span> - add the snippet below to activate this protection.'; ?></p>
                <p class="description">Recommended <code>disable_functions</code> value for your php.ini (includes anything already disabled, so pasting this won't accidentally re-enable something else):</p>
                <pre class="wpmm-code-block">disable_functions = <?php echo esc_html(WPMM_Function_Guard::get_recommended_ini_snippet()); ?></pre>
            </div>

            <h3>Confirmed Exploitation Attempts (Disabled-Function Calls)</h3>
            <?php $function_hits = WPMM_Function_Guard::get_recent_hits(20); ?>
            <?php if (empty($function_hits)): ?>
                <p class="wpmm-all-clean">No disabled-function-call attempts recorded.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Function</th><th>IP</th><th>Request</th><th>When</th></tr></thead>
                    <tbody>
                    <?php foreach ($function_hits as $h): ?>
                        <tr>
                            <td><code><?php echo esc_html($h['function_name']); ?>()</code></td>
                            <td><code><?php echo esc_html($h['ip_address']); ?></code></td>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($h['request_uri']); ?></td>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($h['created_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <h3>Per-Plugin Dangerous-Function Baseline</h3>
            <p class="description">Learned automatically during scans - if an existing, already-known plugin's files suddenly start calling a dangerous function they never used before, it's flagged as a possible sign of tampering (shown as a regular finding on this site's Findings page).</p>
            <?php $baseline_summary = WPMM_Function_Guard::get_baseline_summary(); ?>
            <?php if (empty($baseline_summary)): ?>
                <p class="wpmm-all-clean">No baseline established yet - run a scan first.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>Plugin</th><th>Known Functions</th><th>Baseline Established</th></tr></thead>
                    <tbody>
                    <?php foreach ($baseline_summary as $b): ?>
                        <tr>
                            <td><?php echo esc_html($b['plugin']); ?></td>
                            <td><?php echo empty($b['functions']) ? '<span class="description">none</span>' : esc_html(implode(', ', $b['functions'])); ?></td>
                            <td class="wpmm-s-8b68521"><?php echo esc_html($b['established_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

public static function render_activity_log() {
        if (!current_user_can('manage_options')) return;

        $filter = isset($_GET['filter']) ? sanitize_text_field(wp_unslash($_GET['filter'])) : '';
        $entries = WPMM_Activity_Log::get_recent(200);

        if ($filter) {
            $entries = array_values(array_filter($entries, function ($e) use ($filter) {
                return $e['action'] === $filter;
            }));
        }

        $all_actions = array_unique(array_column(WPMM_Activity_Log::get_recent(200), 'action'));
        sort($all_actions);
        ?>
        <div class="wrap wpmm-wrap">
            <?php self::render_hero('list-view', 'Activity Log', 'A full audit trail of every security action taken.'); ?>

            <?php
            $wpmm_chain_result = isset($_GET['verify_chain']) ? WPMM_Activity_Log::verify_chain_integrity() : null;
            ?>
            <div class="wpmm-security-status-banner <?php echo ($wpmm_chain_result === null || $wpmm_chain_result['intact']) ? 'is-protected' : 'is-at-risk'; ?>" style="margin-bottom:16px;">
                <div class="wpmm-security-status-icon"><?php echo wp_kses(WPMM_Icons::render(($wpmm_chain_result === null || $wpmm_chain_result['intact']) ? 'shield-check' : 'shield-alert', 28), WPMM_Kses::allowed()); ?></div>
                <div class="wpmm-security-status-text">
                    <strong>Tamper-Evident Log Chain</strong>
                    <?php if ($wpmm_chain_result === null): ?>
                        <span>Every log entry's hash incorporates the previous entry's hash - if any row is ever directly edited or deleted at the database level, the chain breaks at that exact point and becomes provably detectable. Click "Verify Integrity" to check the entire chain now.</span>
                    <?php elseif ($wpmm_chain_result['intact']): ?>
                        <span>Verified: all <?php echo (int) $wpmm_chain_result['checked']; ?> hashed entries are intact<?php echo $wpmm_chain_result['skipped_legacy'] ? ' (' . (int) $wpmm_chain_result['skipped_legacy'] . ' pre-existing entry/entries from before this feature was added could not be verified, but are not themselves evidence of tampering)' : ''; ?>.</span>
                    <?php else: ?>
                        <span><strong>Tampering detected</strong> - the chain breaks at log entry #<?php echo (int) $wpmm_chain_result['broken_at_id']; ?>. Everything before that entry verified correctly; that entry (or something after it, chained from it) does not match what it was originally recorded with.</span>
                    <?php endif; ?>
                </div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=activity-log&verify_chain=1')); ?>" class="wpmm-security-status-badge" style="text-decoration:none;">Verify Integrity</a>
            </div>
            <p class="description">A full history of every security action taken by this plugin - IP blocks, file quarantines/restores/deletions, repairs, and core file restores.</p>

            <form class="wpmm-s-47100cf" method="get">
                <input type="hidden" name="page" value="wpmm-activity-log">
                <select name="filter" onchange="this.form.submit()">
                    <option value="">All Activity</option>
                    <?php foreach ($all_actions as $a): ?>
                        <option value="<?php echo esc_attr($a); ?>" <?php selected($filter, $a); ?>><?php echo esc_html(ucwords(str_replace('_', ' ', $a))); ?></option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if (empty($entries)): ?>
                <p>No activity recorded<?php echo $filter ? ' matching this filter' : ' yet'; ?>.</p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead><tr><th>When</th><th>Action</th><th>Country</th><th>Target</th><th>By</th><th>Details</th></tr></thead>
                    <tbody>
                    <?php foreach ($entries as $e): ?>
                        <?php
                        $is_ip = filter_var($e['target'], FILTER_VALIDATE_IP) !== false;
                        $flag = '';
                        $flag_country = '';
                        if ($is_ip) {
                            $geo = WPMM_GeoIP::lookup($e['target']);
                            $flag = WPMM_GeoIP::flag_img_html($geo['country_code']);
                            $flag_country = $geo['country'];
                        }
                        ?>
                        <tr>
                            <td><?php echo esc_html($e['created_at']); ?> UTC</td>
                            <td><?php echo esc_html(str_replace('_', ' ', $e['action'])); ?></td>
                            <td><?php echo wp_kses($is_ip ? $flag . esc_html($flag_country) : '&mdash;', WPMM_Kses::allowed()); ?></td>
                            <td><code><?php echo esc_html($e['target']); ?></code></td>
                            <td><?php echo esc_html($e['performed_by']); ?></td>
                            <td><?php echo esc_html($e['details']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

public static function render_2fa_settings($embedded = false) {
        if (!current_user_can('manage_options')) return;

        $enabled = get_option(WPMM_Two_Factor::OPTION_ENABLED, false);
        $scope = get_option(WPMM_Two_Factor::OPTION_SCOPE, 'administrators');
        ?>
        <?php if (!$embedded): ?><div class="wrap wpmm-wrap">
            <?php self::render_hero('email-alt2', 'Two-Factor Authentication', 'Require an emailed code (or backup code) after the password.'); ?>
        <?php else: ?><h2 id="two-factor-auth"><?php echo wp_kses(WPMM_Icons::render('shield-check', 18), WPMM_Kses::allowed()); ?> Two-Factor Authentication</h2><?php endif; ?>

            <?php if (isset($_GET['saved'])): ?>
                <div class="notice notice-success"><p>Settings saved.</p></div>
            <?php endif; ?>

            <div class="wpmm-security-status-banner <?php echo $enabled ? 'is-protected' : 'is-at-risk'; ?>">
                <div class="wpmm-security-status-icon"><?php echo wp_kses(WPMM_Icons::render($enabled ? 'shield-check' : 'shield-alert', 28), WPMM_Kses::allowed()); ?></div>
                <div class="wpmm-security-status-text">
                    <strong><?php echo $enabled ? 'Two-Factor Authentication is ON' : 'Two-Factor Authentication is OFF'; ?></strong>
                    <span><?php echo $enabled
                        ? 'A stolen or guessed password alone is not enough to log in - ' . ($scope === 'all' ? 'every account' : 'administrator accounts') . ' also need the emailed code.'
                        : 'A correct password is currently enough to log in on its own. This is the single highest-impact protection you can turn on.'; ?></span>
                </div>
                <div class="wpmm-security-status-badge"><?php echo $enabled ? 'Protected' : 'At Risk'; ?></div>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_2fa_settings'); ?>
                <input type="hidden" name="action" value="wpmm_save_2fa_settings">

                <div class="wpmm-toggle-row">
                    <label class="wpmm-toggle-switch">
                        <input type="checkbox" name="enabled" value="1" <?php checked($enabled); ?>>
                        <span class="wpmm-toggle-slider"></span>
                    </label>
                    <div class="wpmm-toggle-label">
                        <strong>Require a second verification step to log in</strong>
                        <span>An emailed one-time code, in addition to the password</span>
                    </div>
                </div>

                <div class="wpmm-radio-group">
                    <p class="wpmm-radio-group-label">Who needs it</p>
                    <label class="wpmm-radio-card <?php echo $scope === 'administrators' ? 'is-selected' : ''; ?>">
                        <input type="radio" name="scope" value="administrators" <?php checked($scope, 'administrators'); ?>>
                        <span><?php echo wp_kses(WPMM_Icons::render('user-check', 16), WPMM_Kses::allowed()); ?> Administrators only <em>Recommended minimum - the highest-value accounts</em></span>
                    </label>
                    <label class="wpmm-radio-card <?php echo $scope === 'all' ? 'is-selected' : ''; ?>">
                        <input type="radio" name="scope" value="all" <?php checked($scope, 'all'); ?>>
                        <span><?php echo wp_kses(WPMM_Icons::render('users', 16), WPMM_Kses::allowed()); ?> All users <em>Maximum protection - every account on the site</em></span>
                    </label>
                </div>
                <button type="submit" class="button button-primary">Save Settings</button>
            </form>

            <hr>
            <h2><?php echo wp_kses(WPMM_Icons::render('key-round', 18), WPMM_Kses::allowed()); ?> Backup Codes</h2>
            <p class="description">Each user manages their own backup codes from their profile page: <a href="<?php echo esc_url(admin_url('profile.php')); ?>">Your Profile</a>. As an administrator, you can also generate new ones for another user from their <a href="<?php echo esc_url(admin_url('users.php')); ?>">user edit page</a>.</p>

            <p class="description">Emails are sent using <code>wp_mail()</code>, so they will go out through whatever mail/SMTP setup this site already has (e.g. an SMTP plugin, if one is active). If codes aren't arriving, check that mail sending is working on this site first.</p>

<hr>
            <?php self::pro_section('login_recaptcha', 'section_login_recaptcha'); ?>
        <?php if (!$embedded): ?></div><?php endif; ?>
        <?php
    }

    public static function render_remote_access($embedded = false) {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('multisite_hub')) return WPMM_Pro_Admin::render_remote_access($embedded);
        self::pro_unavailable('multisite_hub', false);
    }

    public static function render_login_url_settings($embedded = false) {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('custom_login_url')) return WPMM_Pro_Admin::render_login_url_settings($embedded);
        self::pro_unavailable('custom_login_url', false);
    }

    public static function handle_download_forensic_bundle() {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('forensic_bundle')) return WPMM_Pro_Admin::handle_download_forensic_bundle();
        wp_die(esc_html__('This feature needs the Silent Threads Security Pro add-on and a plan that includes it.', 'silent-threads-security'), '', ['response' => 403, 'back_link' => true]);
    }

    public static function handle_save_settings() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_settings');

        $source = isset($_POST['sites_source']) && $_POST['sites_source'] === 'api' ? 'api' : 'manual';
        $api_url = isset($_POST['sites_api_url']) ? esc_url_raw(wp_unslash($_POST['sites_api_url'])) : '';
        $api_auth = isset($_POST['sites_api_auth']) ? sanitize_text_field(wp_unslash($_POST['sites_api_auth'])) : '';

        if (class_exists('WPMM_Remote_Sites') && WPMM_Plans::allows('multisite_hub')) {
            update_option(WPMM_Remote_Sites::OPTION_SOURCE, $source);
            update_option(WPMM_Remote_Sites::OPTION_API_URL, $api_url);
            update_option(WPMM_Remote_Sites::OPTION_API_KEY, $api_auth);
        }

        // Opt-in country lookups (sends IP addresses to our service). OFF unless ticked.
        if (class_exists('WPMM_GeoIP')) {
            update_option(WPMM_GeoIP::OPTION_ENABLED, isset($_POST['wpmm_geoip_enabled']) ? 1 : 0);
        }

        // Return to the screen the form was on (the old target, page=wpmm-settings, is not a registered page).
        wp_safe_redirect(add_query_arg('geo_saved', '1', self::settings_return_url()) . '#wpmm-privacy');
        exit;
    }

    /** Where to send the user after a settings form posted from a Silent Threads screen. */
    private static function settings_return_url() {
        $back = wp_get_referer();
        if (!$back || strpos($back, 'page=wpmm') === false) {
            $back = admin_url('admin.php?page=wpmm-dashboard&view=settings');
        }
        return remove_query_arg(['geo_saved', 'saved', 'regenerated'], $back);
    }

    public static function handle_regenerate_key() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_regenerate_key');

        update_option('wpmm_api_key', wp_generate_password(40, false, false));

        wp_safe_redirect(add_query_arg('regenerated', '1', self::settings_return_url()));
        exit;
    }

    public static function handle_save_registration_lockdown() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_registration_lockdown');

        update_option('wpmm_disable_public_registration', isset($_POST['disable_registration']) ? '1' : '0');

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('registration_lockdown_changed', 'site', 'Public self-registration disable-toggle set to ' . (isset($_POST['disable_registration']) ? 'ON' : 'OFF') . '.');
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=hardening&fixed=lockdown_new_registrations'));
        exit;
    }

    public static function render_waf_rules() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('waf_rules_manager')) return WPMM_Pro_Admin::render_waf_rules();
        self::pro_unavailable('waf_rules_manager', false);
    }

    public static function handle_toggle_waf_rule() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('waf_rules_manager')) return WPMM_Pro_Admin::handle_toggle_waf_rule();
        self::pro_unavailable('waf_rules_manager', true);
    }

    public static function handle_toggle_waf_engine() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_toggle_waf_engine');

        $enable = !empty($_POST['enable']);
        if (!$enable && class_exists('WPMM_Step_Up_Auth')) {
            WPMM_Step_Up_Auth::guard('wpmm_toggle_waf_engine');
        }

        update_option('wpmm_waf_engine_enabled', $enable);
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('waf_engine_toggled', 'site', 'The WAF engine was ' . ($enable ? 'enabled' : 'disabled') . '.');
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=waf-rules&toggled=1'));
        exit;
    }

    public static function handle_save_new_user_approval() {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('new_user_approval')) return WPMM_Pro_Admin::handle_save_new_user_approval();
        wp_die(esc_html__('This feature needs the Silent Threads Security Pro add-on and a plan that includes it.', 'silent-threads-security'), '', ['response' => 403, 'back_link' => true]);
    }

    public static function handle_save_registration_guard() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('registration_guard')) return WPMM_Pro_Admin::handle_save_registration_guard();
        self::pro_unavailable('registration_guard', true);
    }

    public static function handle_save_fingerprint_settings() {
        if (class_exists('WPMM_Pro_Admin') && WPMM_Plans::allows('session_fingerprinting')) return WPMM_Pro_Admin::handle_save_fingerprint_settings();
        self::pro_unavailable('session_fingerprinting', true);
    }
}
