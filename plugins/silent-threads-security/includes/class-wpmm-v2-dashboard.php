<?php
if (!defined('ABSPATH')) exit;

class WPMM_V2_Dashboard {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_page']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_filter('admin_body_class', [__CLASS__, 'body_class']);
        add_action('admin_post_wpmm_scan_now_v2', [__CLASS__, 'handle_scan_now']);
        add_action('admin_post_wpmm_scan_everything', [__CLASS__, 'handle_scan_everything']);
        add_action('admin_post_wpmm_v2_generic_scan', [__CLASS__, 'handle_generic_scan']);
        add_action('admin_post_wpmm_save_scan_settings', [__CLASS__, 'handle_save_scan_settings']);
    }

    public static function handle_save_scan_settings() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_scan_settings');

foreach (['wpmm_scan_themes', 'wpmm_scan_plugins', 'wpmm_scan_uploads'] as $opt) {
            update_option($opt, isset($_POST[$opt]) ? '1' : '0');
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=malware-scanner&scan_settings_saved=1'));
        exit;
    }

public static function handle_generic_scan() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_v2_generic_scan');

        $class = sanitize_text_field(wp_unslash($_POST['scanner_class'] ?? ''));
        $view = sanitize_key($_POST['return_view'] ?? 'overview');

$allowed = [
            'WPMM_Attack_Surface', 'WPMM_Vulnerability_Scanner', 'WPMM_Persistence_Scanner',
            'WPMM_DB_Scanner', 'WPMM_Configuration_Security', 'WPMM_Secret_Scanner',
            'WPMM_Steganography_Scanner',
        ];
        if (in_array($class, $allowed, true) && class_exists($class) && method_exists($class, 'run_scan')) {
            $class::run_scan();
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=' . $view . '&scanned=1'));
        exit;
    }

    public static function handle_scan_now() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_scan_now');
        $profile = isset($_POST['profile']) ? sanitize_key($_POST['profile']) : get_option('wpmm_default_scan_profile', 'standard');
        if (in_array($profile, ['deep', 'full'], true) && (!class_exists('WPMM_Premium_Gate') || !WPMM_Premium_Gate::has_access('scan_deep'))) $profile = 'standard';
        if (!in_array($profile, ['quick', 'standard', 'deep', 'full'], true)) $profile = 'standard';
        if (class_exists('WPMM_Scanner')) {
            WPMM_Scanner::run_scan($profile);
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=malware-scanner&scanned=1'));
        exit;
    }

    public static function handle_scan_everything() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_scan_everything');
        if (class_exists('WPMM_Scanner')) {

WPMM_Scanner::run_full_scan('deep');
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&everything_scanned=1'));
        exit;
    }

    public static function register_page() {
        add_submenu_page('',
            'Silent Threads Security (New Design Preview)',
            'New Design Preview',
            'manage_options',
            'wpmm-v2-preview',
            [__CLASS__, 'render']
        );
    }

    public static function theme() {
        return 'dark';
    }

    public static function body_class($classes) {
        $page = sanitize_key(wp_unslash($_GET['page'] ?? ''));
        if (strpos($page, 'wpmm-') === 0 && $page !== 'wpmm-step-up-verify') $classes .= ' wpmm-dark';
        return $classes;
    }

    protected static function chart_theme_js() {
        return <<<'JS'
window.wpmmChartTheme = function () {
    if (!window.Chart) return;
    var dark = document.body.classList.contains('wpmm-dark');
    Chart.defaults.color = dark ? '#B8B1A5' : '#5B6478';
    Chart.defaults.borderColor = dark ? 'rgba(184,177,165,0.12)' : 'rgba(16,22,43,0.08)';
    Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "Segoe UI Variable", "Segoe UI", Roboto, sans-serif';
    Object.values(Chart.instances || {}).forEach(function (c) {
        var o = c.options || {};
        Object.values(o.scales || {}).forEach(function (sc) { if (sc.ticks) sc.ticks.color = Chart.defaults.color; if (sc.grid) sc.grid.color = Chart.defaults.borderColor; });
        if (o.plugins && o.plugins.legend && o.plugins.legend.labels) o.plugins.legend.labels.color = Chart.defaults.color;
        c.update('none');
    });
};
window.wpmmChartTheme();
JS;
    }

    protected static function autosave_toggles_js() {
        return <<<'JS'
(function () {
    var SAVE = /^[ \t\n]*(save|save changes|save settings|save preferences|update settings|update)[ \t\n]*$/i;
    function visibleFields(form) {
        return Array.prototype.filter.call(form.elements, function (el) {
            if (!el.name || el.disabled) return false;
            if (el.type === 'hidden' || el.type === 'submit' || el.type === 'button' || el.type === 'reset') return false;
            return !el.closest('td, th');
        });
    }
    document.querySelectorAll('.wpmm-v2 form').forEach(function (form) {
        if (form.hasAttribute('data-no-autosave')) return;
        var fields = visibleFields(form);
        if (!fields.length || fields.some(function (el) { return el.type !== 'checkbox'; })) return;
        var buttons = Array.prototype.filter.call(form.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]'), function (b) { return SAVE.test(b.textContent || b.value || ''); });
        if (!buttons.length) return;
        var saveBtn = buttons[0];
        buttons.forEach(function (b) { b.style.display = 'none'; });
        var note = document.createElement('span'); note.className = 'wpmm-autosave-note'; note.textContent = 'Changes save automatically';
        saveBtn.parentNode.insertBefore(note, saveBtn);
        fields.forEach(function (cb) {
            cb.setAttribute('role', 'switch');
            cb.setAttribute('aria-checked', cb.checked ? 'true' : 'false');
            cb.addEventListener('change', function () {
                cb.setAttribute('aria-checked', cb.checked ? 'true' : 'false');
                note.textContent = 'Saving...'; note.classList.add('is-saving');
                fields.forEach(function (f) { f.disabled = false; });
                if (form.requestSubmit) form.requestSubmit(saveBtn); else saveBtn.click();
            });
        });
    });
})();
JS;
    }

    public static function enqueue_assets($hook) {
        $page = sanitize_key(wp_unslash($_GET['page'] ?? ''));
        if (strpos($page, 'wpmm-v2-preview') === false && $page !== 'wpmm-dashboard') return;

        wp_enqueue_style('wpmm-v2-design-system', WPMM_PLUGIN_URL . 'assets/v2-design-system.css', [], WPMM_VERSION);
        wp_enqueue_style('wpmm-admin-css', WPMM_PLUGIN_URL . 'assets/admin.css', [], WPMM_VERSION);
        wp_enqueue_style('wpmm-v3-shared', WPMM_PLUGIN_URL . 'assets/v3-shared.css', ['wpmm-v2-design-system', 'wpmm-admin-css'], WPMM_VERSION);
        wp_enqueue_style('wpmm-v3-components', WPMM_PLUGIN_URL . 'assets/v3-components.css', ['wpmm-v3-shared'], WPMM_VERSION);
        wp_enqueue_style('wpmm-v3-dark', WPMM_PLUGIN_URL . 'assets/v3-dark-theme.css', ['wpmm-v3-components'], WPMM_VERSION);

        wp_enqueue_script('wpmm-chartjs', WPMM_PLUGIN_URL . 'assets/vendor/chart.umd.min.js', [], '4.4.4', true);
        wp_add_inline_script('wpmm-chartjs', self::chart_theme_js());

        wp_register_script('wpmm-v3-ui', false, [], WPMM_VERSION, true);
        wp_enqueue_script('wpmm-v3-ui');
        wp_add_inline_script('wpmm-v3-ui', self::autosave_toggles_js());
    }

    protected static function icon($name, $size = 20, $class = '') {
        return WPMM_Icons::get($name, $size, $class);
    }

protected static function render_embedded_legacy_page($callback, $args = []) {
        ob_start();
        call_user_func_array($callback, $args);
        $html = ob_get_clean();

$html = preg_replace('/<div class="wrap wpmm-wrap">\s*/', '', $html, 1);
        $html = preg_replace('/<div class="wpmm-hero">.*?<\/div>\s*/s', '', $html, 1);
        
        $html = preg_replace('/\s*<\/div>\s*$/', '', $html, 1);

        echo '<div class="wpmm-wrap wpmm-modern wpmm-s-1386d50">' . self::modernize_legacy_html($html) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML captured from this plugin's own screen (escaped when rendered); only wording is rewritten.
    }

    protected static function modernize_legacy_html($html) {
        $icon = self::icon('shield-check', 18);
        $html = preg_replace_callback(
            '#<div class="wpmm-info-box">\s*<p>\s*<strong>([^<]{2,90})</strong>\s*(?:-|&ndash;|&mdash;|:)\s*#u',
            function ($m) use ($icon) {
                return '<div class="wpmm-info-box wpmm-feature-card"><div class="wpmm-fc-head"><span class="wpmm-fc-icon">' . $icon . '</span><span class="wpmm-fc-title">' . $m[1] . '</span></div><p class="wpmm-fc-desc">';
            },
            $html
        );
        $html = preg_replace_callback('#(<p class="wpmm-fc-desc">)(\s*)([a-z])#u', function ($m) { return $m[1] . $m[2] . strtoupper($m[3]); }, $html);
        $parts = preg_split('#(<(script|style|textarea|pre|code)\b[^>]*>.*?</\2>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        for ($i = 0, $n = count($parts); $i < $n; $i++) {
            $part = $parts[$i];
            if (preg_match('#^<(script|style|textarea|pre|code)\b#i', $part)) { $out .= $part; $i++; continue; }
            $out .= preg_replace_callback('#>([^<]+)<#u', function ($m) {
                $t = preg_replace_callback('/\bGenuinely\s+(\w)/u', function ($x) { return strtoupper($x[1]); }, $m[1]);
                $t = preg_replace('/\bgenuinely\s+/u', '', $t);
                return '>' . $t . '<';
            }, $part);
        }
        return $out;
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;

        $view = isset($_GET['view']) ? sanitize_key($_GET['view']) : 'overview';
        echo '<div class="wpmm-v2"><div class="wpmm2-shell">';
        self::render_header();
        self::render_tabs($view);

        $view_feature = class_exists('WPMM_Plans') ? WPMM_Plans::feature_for_view($view) : null;
        if ($view_feature && (!class_exists('WPMM_Premium_Gate') || !WPMM_Premium_Gate::has_access($view_feature))) {
            if (class_exists('WPMM_Premium_Gate')) {
                WPMM_Premium_Gate::render_locked(WPMM_Plans::feature_label($view_feature), (class_exists('WPMM_Admin') && method_exists('WPMM_Admin','pro_feature_desc_public') ? WPMM_Admin::pro_feature_desc_public($view_feature) : 'This feature is part of the Silent Threads Security Pro add-on.'), $view_feature);
            }
            echo '</div></div>';
            return;
        }

        switch ($view) {
            case 'malware-scanner':
                $wpmm_feed_result = isset($_GET['wpmm_feed']) ? sanitize_key($_GET['wpmm_feed']) : '';
                if ($wpmm_feed_result === 'ok') {
                    ?><div class="notice notice-success wpmm-s-2280133"><p>Signatures are up to date.</p></div><?php
                } elseif ($wpmm_feed_result !== '') {
                    ?><div class="notice notice-warning wpmm-s-2280133"><p>Signatures could not be updated - see the note on the card below.</p></div><?php
                }
                if (class_exists('WPMM_Signature_Feed')) WPMM_Signature_Feed::render_status_card();
                self::render_malware_scanner();
                break;
            case 'security-center':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_security_center']);
                break;
            case 'firewall':
                if (isset($_GET['wpmm_net'])) { ?><div class="notice notice-success wpmm-s-2280133"><p>Cloud protection settings saved.</p></div><?php }
                if (class_exists('WPMM_Network_Blocklist')) WPMM_Network_Blocklist::render_card();
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_firewall']);
                break;
            case 'waf-rules':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_waf_rules']);
                break;
            case 'file-integrity':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_core_integrity']);
                break;
            case 'login-security':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_user_security']);
                break;
            case 'reports':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_reports']);
                break;
            case 'settings':
                self::render_settings_view();
                break;
            case 'support':
                if (class_exists('WPMM_Support')) WPMM_Support::render();
                break;
            case 'license':
                self::render_license_view();
                break;
            case 'pro':
                self::render_pro_view();
                break;
            case 'documentation':
                self::render_documentation_view();
                break;
            case 'attack-surface':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_attack_surface']);
                break;
            case 'vulnerabilities':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_vulnerabilities']);
                break;
            case 'persistence':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_persistence']);
                break;
            case 'database':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_db_scanner']);
                break;
            case 'configuration':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_configuration']);
                break;
            case 'secrets':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_secrets']);
                break;
            case 'steganography':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_steganography']);
                break;
            case 'js-scanner':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_js_scanner']);
                break;
            case 'security-baseline':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_security_baseline']);
                break;
            case 'vendor-drift':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_vendor_drift']);
                break;
            case 'outbound':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_outbound']);
                break;
            case 'hub':
                self::render_embedded_legacy_page(['WPMM_Admin', 'render_hub']);
                break;
            case 'activity-log':
                self::render_activity_log_view();
                break;
            case 'backups':
                self::render_backups_view();
                break;
            case 'overview':
            default:
                self::render_overview_body();
                break;
        }

        echo '</div></div>';
    }

protected static function render_header() {
        $summary = class_exists('WPMM_Scanner') ? WPMM_Scanner::get_summary() : [];
        $active_issues = (int) ($summary['active_issues'] ?? 0);
        self::render_status_bar($summary, $active_issues);
        ?>
        <div class="wpmm2-header">
            <div class="wpmm2-header-brand">
                <div class="wpmm2-header-logo"><img src="<?php echo esc_url(WPMM_PLUGIN_URL . 'assets/brand/icon.png'); ?>" alt="" width="26" height="27" style="display:block;"></div>
                <div>
                    <div class="wpmm2-header-title">SILENT THREADS</div>
                    <div class="wpmm2-header-subtitle">Security for WordPress</div>
                </div>
            </div>
            <div class="wpmm2-header-actions">
                <span class="wpmm2-header-version">Version <?php echo esc_html(WPMM_VERSION); ?></span>
                <a class="wpmm2-header-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=documentation')); ?>"><?php echo wp_kses(self::icon('file-text', 15), WPMM_Kses::allowed()); ?> Documentation</a>
                <?php if (class_exists('WPMM_Notification_Center')): WPMM_Notification_Center::render_bell(); else: ?>
                <span class="wpmm2-header-bell"><?php echo wp_kses(self::icon('bell', 19), WPMM_Kses::allowed()); ?><?php if ($active_issues > 0): ?><span class="wpmm2-header-bell-dot"></span><?php endif; ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

/**
     * Console status bar: one line of facts the plugin already knows (open findings, last scan,
     * plan, licence check, file integrity). Display only: it reads the same scanner summary,
     * licence summary and integrity state the rest of the dashboard uses, and changes nothing.
     */
    protected static function render_status_bar($summary, $active_issues) {
        $last_scan = $summary['last_scan'] ?? null;
        $lic = class_exists('WPMM_License') && method_exists('WPMM_License', 'get_status_summary') ? WPMM_License::get_status_summary() : ['licensed' => false, 'status' => 'not_activated'];
        $pro = class_exists('WPMM_Plans') && method_exists('WPMM_Plans', 'pro_loaded') && WPMM_Plans::pro_loaded();
        $tampered = class_exists('WPMM_Integrity') && method_exists('WPMM_Integrity', 'is_tampered') && WPMM_Integrity::is_tampered();
        $lic_url = admin_url('admin.php?page=wpmm-dashboard&view=license');

        if (!empty($lic['licensed'])) {
            $plan = ucfirst((string) ($lic['plan'] ?? ''));
            $plan_class = 'is-gold';
            $checked = !empty($lic['last_checked']) ? human_time_diff((int) $lic['last_checked'], time()) . ' ago' : 'verified';
            $lic_text = 'verified ' . $checked;
            $lic_class = 'is-good';
        } else {
            $plan = $pro ? 'Pro installed' : 'Free';
            $plan_class = $pro ? 'is-warn' : '';
            $state = (string) ($lic['status'] ?? 'not_activated');
            // A stored "active"/"trial" status that did not pass verification must not read as active.
            if (in_array($state, ['active', 'trial'], true)) $state = 'not_verified';
            $lic_text = $state === 'not_activated' ? 'not activated' : str_replace('_', ' ', $state);
            $lic_class = $pro ? 'is-warn' : '';
        }
        ?>
        <div class="stc-statusbar" role="status" aria-label="<?php esc_attr_e('Security status', 'silent-threads-security'); ?>">
            <span class="stc-k">Findings <b class="<?php echo $active_issues > 0 ? 'is-crit' : 'is-good'; ?>"><?php echo esc_html($active_issues > 0 ? number_format_i18n($active_issues) . ' open' : 'none open'); ?></b></span>
            <span class="stc-k">Last scan <b><?php echo esc_html($last_scan ? human_time_diff(strtotime($last_scan), time()) . ' ago' : 'never'); ?></b></span>
            <a class="stc-k" href="<?php echo esc_url($lic_url); ?>">Plan <b class="<?php echo esc_attr($plan_class); ?>"><?php echo esc_html($plan); ?></b></a>
            <a class="stc-k" href="<?php echo esc_url($lic_url); ?>">Licence <b class="<?php echo esc_attr($lic_class); ?>"><?php echo esc_html($lic_text); ?></b></a>
            <?php if ($tampered): ?><span class="stc-k">Plugin files <b class="is-crit">changed: reinstall</b></span><?php endif; ?>
        </div>
        <?php
    }

protected static function render_tabs($active) {
        $tabs = [
            'overview'         => ['layout-dashboard', 'Overview', admin_url('admin.php?page=wpmm-dashboard&view=overview')],
            'security-center'  => ['radar', 'Security Center', admin_url('admin.php?page=wpmm-dashboard&view=security-center')],
            'malware-scanner'  => ['bug', 'Malware Scanner', admin_url('admin.php?page=wpmm-dashboard&view=malware-scanner')],
            'firewall'         => ['lock', 'Firewall', admin_url('admin.php?page=wpmm-dashboard&view=firewall')],
            'file-integrity'   => ['file-check-2', 'File Integrity', admin_url('admin.php?page=wpmm-dashboard&view=file-integrity')],
            'login-security'   => ['user-check', 'Login Security', admin_url('admin.php?page=wpmm-dashboard&view=login-security')],
            'reports'          => ['bar-chart-3', 'Reports', admin_url('admin.php?page=wpmm-dashboard&view=reports')],
            'settings'         => ['settings', 'Settings', admin_url('admin.php?page=wpmm-dashboard&view=settings')],
            'support'          => ['message-circle', 'Support', admin_url('admin.php?page=wpmm-dashboard&view=support')],
            'license'          => ['key-round', 'Activation', admin_url('admin.php?page=wpmm-dashboard&view=license')],
        ];
        if (!class_exists('WPMM_Plans') || !WPMM_Plans::pro_loaded()) {
            $tabs['pro'] = ['rocket', 'Get Pro', admin_url('admin.php?page=wpmm-dashboard&view=pro')];
        }
        echo '<div class="wpmm2-tabs">';
        foreach ($tabs as $key => [$icon, $label, $url]) {
            $class = 'wpmm2-tab' . ($key === $active ? ' is-active' : '');
            echo wp_kses('<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '">' . self::icon($icon, 16) . ' ' . esc_html($label) . '</a>', WPMM_Kses::allowed());
        }
        echo '</div>';

$sub_groups = [
            'malware-scanner' => [
                'attack-surface'  => ['crosshair', 'Attack Surface'],
                'vulnerabilities' => ['bug', 'Vulnerabilities'],
                'persistence'     => ['radar', 'Persistence'],
                'database'        => ['database', 'Database'],
                'configuration'   => ['settings', 'Configuration'],
                'secrets'         => ['key-round', 'Secrets'],
                'steganography'   => ['files', 'Media Files'],
                'js-scanner'      => ['terminal', 'JS & Skimmer'],
            ],
            'firewall' => [
                'waf-rules' => ['shield-check', 'WAF Rules (356)'],
                'outbound'  => ['wifi', 'Outbound Connections'],
            ],
            'file-integrity' => [
                'security-baseline' => ['flag', 'Security Baseline'],
                'vendor-drift'      => ['folder-lock', 'Premium Plugin Drift'],
            ],
            'settings' => [
                'hub'          => ['globe', 'Remote Sites (Hub)'],
                'activity-log' => ['activity', 'Activity Log'],
                'backups'      => ['database', 'Backups'],
            ],
        ];

$owning_group = $active;
        foreach ($sub_groups as $parent => $children) {
            if (isset($children[$active])) { $owning_group = $parent; break; }
        }

        if (isset($sub_groups[$owning_group])) {
            echo '<div class="wpmm2-tabs wpmm-s-165feaf">';
            foreach ($sub_groups[$owning_group] as $key => [$icon, $label]) {
                $class = 'wpmm2-tab' . ($key === $active ? ' is-active' : '');
                $url = admin_url('admin.php?page=wpmm-dashboard&view=' . $key);
                $locked_feature = class_exists('WPMM_Plans') ? WPMM_Plans::feature_for_view($key) : null;
                $is_locked = $locked_feature && !WPMM_Premium_Gate::has_access($locked_feature);
                echo wp_kses('<a class="' . esc_attr($class) . ' wpmm-s-9bab468" href="' . esc_url($url) . '">' . self::icon($icon, 14) . ' ' . esc_html($label) . ($is_locked ? ' ' . self::icon('lock', 12) : '') . '</a>', WPMM_Kses::allowed());
            }
            echo '</div>';
        }
    }

    protected static function render_overview_body() {

$summary = class_exists('WPMM_Scanner') ? WPMM_Scanner::get_summary() : [];
        $active_issues = (int) ($summary['active_issues'] ?? 0);
        $critical_issues = (int) ($summary['critical_issues'] ?? 0);
        $last_scan = $summary['last_scan'] ?? null;

        $blocked_ips = class_exists('WPMM_Firewall') ? count(WPMM_Firewall::get_blocked_ips()) : 0;
        $attack_surface = class_exists('WPMM_Attack_Surface') ? WPMM_Attack_Surface::get_score() : ['score' => null];
        $hardening = class_exists('WPMM_Hardening') ? WPMM_Hardening::get_score() : ['percent' => 0];

        global $wp_version, $wpdb;

$findings = class_exists('WPMM_Scanner') ? $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM %i WHERE status IN ('new','reviewed') ORDER BY (severity='critical') DESC, last_seen DESC LIMIT 5", $wpdb->prefix . WPMM_TABLE_FINDINGS), ARRAY_A
        ) : [];
        $recent_ips = class_exists('WPMM_Firewall') ? array_slice(WPMM_Firewall::get_blocked_ips(), 0, 5) : [];
        $recent_activity = class_exists('WPMM_Activity_Log') ? WPMM_Activity_Log::get_recent(6) : [];

$trend_labels = [];
        $trend_threats = [];
        $trend_scans = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = gmdate('Y-m-d', strtotime("-$i days"));
            $trend_labels[] = gmdate('M j', strtotime($day));
            $trend_threats[] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE DATE(first_seen) = %s", $wpdb->prefix . WPMM_TABLE_FINDINGS, $day
            ));
            $trend_scans[] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE DATE(started_at) = %s AND status = 'completed'", $wpdb->prefix . WPMM_TABLE_SCANS, $day
            ));
        }

$donut_secure = max(0, 100 - $active_issues * 5 - $critical_issues * 10);
        $donut_secure = min(100, $donut_secure);
        $donut_warning = min(100 - $donut_secure, max(0, $active_issues * 5));
        $donut_critical = max(0, 100 - $donut_secure - $donut_warning);

        $site_status_ok = ($critical_issues === 0);
        ?>
                <?php if (class_exists('WPMM_Hub') && WPMM_Hub::is_enabled()): ?>
                <div class="wpmm-wrap wpmm-s-9341b35">
                    <?php WPMM_Admin::render_multisite_overview(); ?>
                </div>
                <?php endif; ?>

                <!-- Hero stat cards -->
                <?php if (isset($_GET['everything_scanned'])): ?>
                    <div class="wpmm2-card wpmm-s-22b6b44">
                        <strong class="wpmm-s-95c6ebc">&#9989; Full scan complete</strong> - every scanner included in your plan has just run. Results below reflect what was found.
                    </div>
                <?php endif; ?>
                <div class="wpmm2-flex-header wpmm-s-8e86974">
                    <div>
                        <div class="wpmm-s-45677bd">Run a Complete Security Sweep</div>
                        <?php
                        $wpmm_all_steps = [
                            ['malware', 'Malware Scan', 'bug'], ['js_malware', 'JS & Skimmer', 'terminal'], ['database', 'Database Scan', 'database'],
                            ['attack_surface', 'Attack Surface', 'radar'], ['vulnerabilities', 'Vulnerabilities', 'alert-triangle'], ['persistence', 'Persistence', 'folder-lock'],
                            ['configuration', 'Configuration', 'settings'], ['secrets', 'Secret Scanner', 'key-round'], ['steganography', 'Media Files', 'files'],
                            ['correlation', 'Security Intelligence', 'activity'],
                        ];
                        $wpmm_steps = []; $wpmm_locked_steps = []; $wpmm_locked_step_objs = [];
                        foreach ($wpmm_all_steps as [$wpmm_k, $wpmm_l, $wpmm_i]) {
                            if (!class_exists('WPMM_Plans') || WPMM_Plans::step_allowed($wpmm_k)) $wpmm_steps[] = ['key' => $wpmm_k, 'label' => $wpmm_l, 'icon' => $wpmm_i];
                            else { $wpmm_locked_steps[] = $wpmm_l; $wpmm_locked_step_objs[] = ['key' => $wpmm_k, 'label' => $wpmm_l, 'icon' => $wpmm_i]; }
                        }
                        $wpmm_deep_ok = class_exists('WPMM_Plans') && WPMM_Plans::allows('scan_deep');
                        ?>
                        <div class="wpmm2-text-muted-sm">One click runs every available scanner (<?php echo (int) count($wpmm_steps); ?>), with a <?php echo $wpmm_deep_ok ? 'Deep malware scan (WordPress core files included)' : 'Standard malware scan'; ?>.</div>
                    </div>
                    <button type="button" id="wpmm-scan-everything-btn" class="wpmm2-btn is-primary"><?php echo wp_kses(self::icon('zap', 15), WPMM_Kses::allowed()); ?> Scan Everything</button>
                </div>

                <div id="wpmm-scan-progress" class="wpmm-scan-progress-panel wpmm-s-cb45893">
                    <div class="wpmm-scan-progress-header">
                        <span class="wpmm-scan-progress-title">Running a complete security sweep</span>
                        <span class="wpmm-scan-progress-count" id="wpmm-scan-count"></span>
                    </div>
                    <div class="wpmm-scan-circles-row" id="wpmm-scan-circles"></div>
                    <div class="wpmm-scan-current-label" id="wpmm-scan-current-label">Preparing scan...</div>
                </div>
        <?php ob_start(); ?>
                (function() {
                    var steps = <?php echo wp_json_encode($wpmm_steps); ?>;
                    var lockedSteps = <?php echo wp_json_encode($wpmm_locked_step_objs); ?>;
                    var totalCircles = steps.length + lockedSteps.length;
                    var lockSvg = '<?php echo wp_kses(str_replace("\n", '', self::icon('lock', 12)), WPMM_Kses::allowed()); ?>';
                    var iconSvg = {
                        'bug': '<?php echo wp_kses(str_replace("\n", '', self::icon('bug', 20)), WPMM_Kses::allowed()); ?>',
                        'terminal': '<?php echo wp_kses(str_replace("\n", '', self::icon('terminal', 20)), WPMM_Kses::allowed()); ?>',
                        'database': '<?php echo wp_kses(str_replace("\n", '', self::icon('database', 20)), WPMM_Kses::allowed()); ?>',
                        'radar': '<?php echo wp_kses(str_replace("\n", '', self::icon('radar', 20)), WPMM_Kses::allowed()); ?>',
                        'alert-triangle': '<?php echo wp_kses(str_replace("\n", '', self::icon('alert-triangle', 20)), WPMM_Kses::allowed()); ?>',
                        'folder-lock': '<?php echo wp_kses(str_replace("\n", '', self::icon('folder-lock', 20)), WPMM_Kses::allowed()); ?>',
                        'settings': '<?php echo wp_kses(str_replace("\n", '', self::icon('settings', 20)), WPMM_Kses::allowed()); ?>',
                        'key-round': '<?php echo wp_kses(str_replace("\n", '', self::icon('key-round', 20)), WPMM_Kses::allowed()); ?>',
                        'files': '<?php echo wp_kses(str_replace("\n", '', self::icon('files', 20)), WPMM_Kses::allowed()); ?>',
                        'activity': '<?php echo wp_kses(str_replace("\n", '', self::icon('activity', 20)), WPMM_Kses::allowed()); ?>'
                    };
                    var checkSvg = '<?php echo wp_kses(str_replace("\n", '', self::icon('shield-check', 12)), WPMM_Kses::allowed()); ?>';
                    var xSvg = '<?php echo wp_kses(str_replace("\n", '', self::icon('x', 12)), WPMM_Kses::allowed()); ?>';

                    var btn = document.getElementById('wpmm-scan-everything-btn');
                    var progressWrap = document.getElementById('wpmm-scan-progress');
                    var circlesRow = document.getElementById('wpmm-scan-circles');
                    var currentLabel = document.getElementById('wpmm-scan-current-label');
                    var countLabel = document.getElementById('wpmm-scan-count');
                    if (!btn) return;

                    btn.addEventListener('click', function() {
                        var sweepProfile = window.wpmmSweepProfile || '';
                        window.wpmmSweepProfile = '';
                        btn.disabled = true;
                        btn.style.opacity = '0.6';
                        progressWrap.style.display = 'block';
                        circlesRow.innerHTML = '<div class="wpmm-scan-track-bg"></div><div class="wpmm-scan-track-fill" id="wpmm-scan-track-fill"></div>';
                        countLabel.textContent = '0 / ' + steps.length;
                        var trackFill = document.getElementById('wpmm-scan-track-fill');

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
                        lockedSteps.forEach(function(s) {
                            var circle = document.createElement('div');
                            circle.className = 'wpmm-scan-circle is-locked';
                            circle.title = s.label + ' - included in the ' + s.plan + ' plan';
                            circle.innerHTML = '<div class="wpmm-scan-circle-icon">' + (iconSvg[s.icon] || '') + '</div>'
                                + '<div class="wpmm-scan-circle-badge">' + lockSvg + '</div>'
                                + '<div class="wpmm-scan-circle-label">' + s.label + ' <span class="wpmm-scan-plan-tag">' + s.plan + '</span></div>';
                            circlesRow.appendChild(circle);
                        });

                        function runStep(i) {
                            if (i >= steps.length) {
                                currentLabel.textContent = 'Scan complete - reloading...';
                                trackFill.style.width = (totalCircles > 1 ? ((steps.length - 1) / (totalCircles - 1)) * 100 : 100) + '%';
                                setTimeout(function() { window.location.reload(); }, 900);
                                return;
                            }
                            var s = steps[i];
                            var circle = document.getElementById('wpmm-circle-' + s.key);
                            circle.className = 'wpmm-scan-circle is-running';
                            currentLabel.textContent = 'Running: ' + s.label + '...';
                            countLabel.textContent = i + ' / ' + steps.length;
                            // The green track flows forward to THIS
                            // step's own position as it starts running (not
                            // only once it finishes) - the "stick" moving
                            // through the sequence live, rather than jumping
                            // in fixed increments only on completion.
                            trackFill.style.width = ((i / Math.max(1, totalCircles - 1)) * 100) + '%';

                            var body = new URLSearchParams();
                            body.append('action', 'wpmm_scan_step');
                            body.append('step', s.key);
                            if (s.key === 'malware' && sweepProfile) body.append('profile', sweepProfile);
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
                                    // The green stick advances all
                                    // the way to THIS completed step's own
                                    // position - not just to the next one's
                                    // starting point - so the fill visibly
                                    // reaches each circle exactly as it
                                    // finishes.
                                    trackFill.style.width = ((i / Math.max(1, totalCircles - 1)) * 100) + '%';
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

                <div class="wpmm2-hero-grid">
                    <div class="wpmm2-hero-card <?php echo $active_issues > 0 ? 'is-danger' : 'is-success'; ?>">
                        <div class="wpmm2-hero-top">
                            <div class="wpmm2-hero-icon <?php echo esc_attr($active_issues > 0 ? 'is-danger' : 'is-success'); ?>"><?php echo wp_kses(self::icon($active_issues > 0 ? 'alert-triangle' : 'check-circle-2', 20), WPMM_Kses::allowed()); ?></div>
                        </div>
                        <div class="wpmm2-hero-label">Threats Detected</div>
                        <div class="wpmm2-hero-value"><?php echo esc_html($active_issues); ?></div>
                        <div class="wpmm2-hero-sub"><?php echo esc_html($critical_issues > 0 ? $critical_issues . ' Critical' : 'No critical issues'); ?></div>
                        <a class="wpmm2-hero-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-findings')); ?>">View Details <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
                    </div>

                    <div class="wpmm2-hero-card <?php echo $site_status_ok ? 'is-success' : 'is-danger'; ?>">
                        <div class="wpmm2-hero-top">
                            <div class="wpmm2-hero-icon <?php echo esc_attr($site_status_ok ? 'is-success' : 'is-danger'); ?>"><?php echo wp_kses(self::icon('shield-check', 20), WPMM_Kses::allowed()); ?></div>
                        </div>
                        <div class="wpmm2-hero-label">Website Status</div>
                        <div class="wpmm2-hero-value"><?php echo $site_status_ok ? 'Secure' : 'At Risk'; ?></div>
                        <div class="wpmm2-hero-sub">All systems <?php echo $site_status_ok ? 'running normally' : 'need attention'; ?></div>
                        <a class="wpmm2-hero-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=security-center')); ?>">View Details <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
                    </div>

                    <div class="wpmm2-hero-card is-info">
                        <div class="wpmm2-hero-top">
                            <div class="wpmm2-hero-icon is-info"><?php echo wp_kses(self::icon('search', 20), WPMM_Kses::allowed()); ?></div>
                        </div>
                        <div class="wpmm2-hero-label">Last Scan</div>
                        <div class="wpmm2-hero-value"><?php echo $last_scan ? esc_html(human_time_diff(strtotime($last_scan), current_time('timestamp', true))) . ' ago' : 'Never'; ?></div>
                        <div class="wpmm2-hero-sub wpmm2-mono"><?php echo $last_scan ? esc_html($last_scan) . ' UTC' : ''; ?></div>
                        <a class="wpmm2-hero-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-findings')); ?>">Scan Again <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
                    </div>

                    <div class="wpmm2-hero-card is-info">
                        <div class="wpmm2-hero-top">
                            <div class="wpmm2-hero-icon is-info"><?php echo wp_kses(self::icon('folder-lock', 20), WPMM_Kses::allowed()); ?></div>
                        </div>
                        <div class="wpmm2-hero-label">IPs Blocked</div>
                        <div class="wpmm2-hero-value"><?php echo esc_html($blocked_ips); ?></div>
                        <div class="wpmm2-hero-sub">Firewall &amp; brute-force protection</div>
                        <a class="wpmm2-hero-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=firewall')); ?>">View Details <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
                    </div>
                </div>

                <!-- World attack map -->
                <?php if (class_exists('WPMM_Attack_Map')) WPMM_Attack_Map::render_card(); ?>

                <!-- Security Overview / Protection Status / Site Info -->
                <div class="wpmm2-grid-3">
                    <div class="wpmm2-card">
                        <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('bar-chart-3', 18), WPMM_Kses::allowed()); ?> Security Overview</div>
                        <div class="wpmm2-card-desc">Real-time security summary of your website.</div>
                        <div class="wpmm-s-21be98e">
                            <div class="wpmm-s-940f08c">
                                <canvas id="wpmm2-security-donut" width="110" height="110"></canvas>
                                <div class="wpmm-s-e9e9801">
                                    <div class="wpmm-s-c69e1ad"><?php echo (int) $donut_secure; ?>%</div>
                                    <div class="wpmm-s-4bd3220">Secure</div>
                                </div>
                            </div>
                            <div class="wpmm2-flex-1">
                                <div class="wpmm2-status-row"><span class="wpmm2-dot is-danger"></span><span class="wpmm2-status-row-label">Malware Findings</span><strong><?php echo esc_html($active_issues); ?></strong></div>
                                <div class="wpmm2-status-row"><span class="wpmm2-dot is-warning"></span><span class="wpmm2-status-row-label">Attack Surface Score</span><strong><?php echo isset($attack_surface['score']) ? (int) $attack_surface['score'] . '%' : '—'; ?></strong></div>
                                <div class="wpmm2-status-row"><span class="wpmm2-dot is-info"></span><span class="wpmm2-status-row-label">IPs Blocked</span><strong><?php echo esc_html($blocked_ips); ?></strong></div>
                            </div>
                        </div>
                    </div>

                    <div class="wpmm2-card">
                        <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('shield', 18), WPMM_Kses::allowed()); ?> Protection Status</div>
                        <div class="wpmm2-card-desc">Active security modules on this site.</div>
                        <?php
                        $protections = [
                            ['bug', 'Malware Scanner', true],
                            ['lock', 'Firewall Protection', true],
                            ['file-check-2', 'File Integrity Monitor', true],
                            ['user-check', 'Login Security', (bool) get_option('wpmm_2fa_enabled')],
                            ['database', 'Database Security', true],
                        ];
                        foreach ($protections as [$icon, $label, $active]): ?>
                            <div class="wpmm2-status-row">
                                <?php echo wp_kses(self::icon($icon, 16), WPMM_Kses::allowed()); ?>
                                <span class="wpmm2-status-row-label"><?php echo esc_html($label); ?></span>
                                <span class="wpmm2-pill <?php echo $active ? 'is-success' : 'is-neutral'; ?>"><?php echo $active ? 'Active' : 'Off'; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="wpmm2-card">
                        <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('globe', 18), WPMM_Kses::allowed()); ?> Site Information</div>
                        <div class="wpmm2-card-desc">&nbsp;</div>
                        <div class="wpmm2-status-row"><span class="wpmm2-status-row-label">Website URL</span><span class="wpmm2-mono"><?php echo esc_html(preg_replace('#^https?://#', '', home_url())); ?></span></div>
                        <div class="wpmm2-status-row"><span class="wpmm2-status-row-label">WordPress Version</span><span class="wpmm2-mono"><?php echo esc_html($wp_version); ?></span></div>
                        <div class="wpmm2-status-row"><span class="wpmm2-status-row-label">PHP Version</span><span class="wpmm2-mono"><?php echo esc_html(PHP_VERSION); ?></span></div>
                        <div class="wpmm2-status-row"><span class="wpmm2-status-row-label">Active Theme</span><span class="wpmm2-mono"><?php echo esc_html(wp_get_theme()->get('Name')); ?></span></div>
                    </div>
                </div>

                <!-- Recent Threats / Recent Activity -->
                <div class="wpmm2-grid-2">
                    <div class="wpmm2-card">
                        <div class="wpmm2-card-header">
                            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('bug', 18), WPMM_Kses::allowed()); ?> Recent Threats</div>
                            <a class="wpmm2-card-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-findings')); ?>">View All <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
                        </div>
                        <?php if (empty($findings)): ?>
                            <p class="wpmm2-text-secondary">No open findings - nice and clean.</p>
                        <?php else: ?>
                        <table class="wpmm2-table">
                            <thead><tr><th>File</th><th>Severity</th><th>Detected</th></tr></thead>
                            <tbody>
                            <?php foreach ($findings as $f): ?>
                                <tr>
                                    <td class="wpmm2-mono" class="wpmm2-truncate wpmm2-truncate-md"><?php echo esc_html($f['file_path']); ?></td>
                                    <td><span class="wpmm2-pill is-<?php echo $f['severity'] === 'critical' ? 'danger' : ($f['severity'] === 'low' ? 'neutral' : 'warning'); ?>"><?php echo esc_html(ucfirst($f['severity'])); ?></span></td>
                                    <td class="wpmm2-text-muted-sm"><?php echo esc_html($f['last_seen']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>

                    <div class="wpmm2-card">
                        <div class="wpmm2-card-header">
                            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('activity', 18), WPMM_Kses::allowed()); ?> Recent Security Activity</div>
                        </div>
                        <?php if (empty($recent_activity)): ?>
                            <p class="wpmm2-text-secondary">No activity recorded yet.</p>
                        <?php else: foreach ($recent_activity as $a):
                            $is_bad = strpos($a['action'], 'block') !== false || strpos($a['action'], 'fail') !== false || strpos($a['action'], 'detected') !== false;
                        ?>
                            <div class="wpmm2-feed-item">
                                <span class="wpmm2-feed-dot is-<?php echo esc_attr($is_bad ? 'danger' : 'success'); ?>"><?php echo wp_kses(self::icon($is_bad ? 'x-circle' : 'check-circle-2', 12), WPMM_Kses::allowed()); ?></span>
                                <span class="wpmm2-feed-text"><?php echo esc_html(ucwords(str_replace('_', ' ', $a['action']))); ?></span>
                                <span class="wpmm2-feed-time"><?php echo esc_html(human_time_diff(strtotime($a['created_at']), current_time('timestamp', true))); ?> ago</span>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>

                <!-- Security Activity trend chart -->
                <div class="wpmm2-card">
                    <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('trending-up', 18), WPMM_Kses::allowed()); ?> Security Activity — Last 7 Days</div>
                    <div class="wpmm2-card-desc">Threats detected vs. scans completed, from this site's own history.</div>
                    <div class="wpmm-s-e4c3fa3"><canvas id="wpmm2-activity-line"></canvas></div>
                </div>

                <?php
                // Deep/Custom scans come from the Pro add-on. Shown only when it provides them.
                $wpmm_can_deep   = class_exists('WPMM_Plans') && WPMM_Plans::allows('scan_deep');
                $wpmm_can_custom = class_exists('WPMM_Plans') && WPMM_Plans::allows('custom_scan');
                if ($wpmm_can_deep || $wpmm_can_custom):
                    $wpmm_default = $wpmm_can_deep ? 'deep' : 'custom';
                ?>
                <div class="wpmm2-card" id="wpmm-advanced-scans">
                    <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('radar', 18), WPMM_Kses::allowed()); ?> Advanced Scans</div>
                    <div class="wpmm2-card-desc">Go deeper than <strong>Scan Everything</strong>: include WordPress core files, or scan only the folders and plugins you pick.</div>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="wpmm2-scan-form">
                        <?php wp_nonce_field('wpmm_scan_now'); ?>
                        <input type="hidden" name="action" value="wpmm_scan_now">
                        <div class="wpmm2-scan-grid wpmm-s-9f30ae1">
                            <?php if ($wpmm_can_deep): ?>
                            <label class="wpmm2-scan-option<?php echo $wpmm_default === 'deep' ? ' is-selected' : ''; ?>" data-scan-option style="position:relative;">
                                <input type="radio" name="profile" value="deep" <?php checked($wpmm_default, 'deep'); ?> style="display:none;">
                                <div class="wpmm2-scan-option-title"><?php echo wp_kses(self::icon('radar', 16), WPMM_Kses::allowed()); ?> Deep Scan</div>
                                <div class="wpmm2-scan-option-desc">Every file in wp-content <strong>plus WordPress core</strong> (wp-admin, wp-includes) - catches core-file tampering.</div>
                                <div class="wpmm2-scan-option-time"><?php echo wp_kses(self::icon('clock', 12), WPMM_Kses::allowed()); ?> Speed depends on site size</div>
                            </label>
                            <?php endif; ?>
                            <?php if ($wpmm_can_custom): ?>
                            <label class="wpmm2-scan-option<?php echo $wpmm_default === 'custom' ? ' is-selected' : ''; ?>" data-scan-option style="position:relative;">
                                <input type="radio" name="profile" value="custom" <?php checked($wpmm_default, 'custom'); ?> style="display:none;">
                                <div class="wpmm2-scan-option-title"><?php echo wp_kses(self::icon('settings', 16), WPMM_Kses::allowed()); ?> Custom Scan</div>
                                <div class="wpmm2-scan-option-desc">Pick exactly which folders or plugins to scan - ideal right after installing or updating something.</div>
                                <div class="wpmm2-scan-option-time"><?php echo wp_kses(self::icon('clock', 12), WPMM_Kses::allowed()); ?> Only what you choose</div>
                            </label>
                            <?php endif; ?>
                        </div>
                        <?php if ($wpmm_can_custom && class_exists('WPMM_Scanner')): ?>
                        <div id="wpmm-custom-targets" style="display:<?php echo $wpmm_default === 'custom' ? 'block' : 'none'; ?>; margin:-4px 0 16px; padding:14px 16px; border:1px solid var(--wpmm2-border, #e2e8f0); border-radius:10px;">
                            <div class="wpmm-s-51dd47b">Choose what to scan</div>
                            <div class="wpmm-s-095ee2e">
                            <?php foreach (WPMM_Scanner::custom_scan_choices() as $wpmm_ck => $wpmm_cl): ?>
                                <label class="wpmm-s-d968745"><input type="checkbox" name="custom_targets[]" value="<?php echo esc_attr($wpmm_ck); ?>"> <?php echo esc_html($wpmm_cl); ?></label>
                            <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <button type="submit" class="wpmm2-btn is-primary" id="wpmm-adv-scan-btn"><?php echo wp_kses(self::icon('play', 15), WPMM_Kses::allowed()); ?> <span>Start Scan</span></button>
                    </form>
                </div>
        <?php ob_start(); ?>
                (function () {
                    var form = document.getElementById('wpmm2-scan-form');
                    if (!form) return;
                    var targets = document.getElementById('wpmm-custom-targets');
                    form.querySelectorAll('[data-scan-option]').forEach(function (opt) {
                        opt.addEventListener('click', function () {
                            form.querySelectorAll('[data-scan-option]').forEach(function (o) { o.classList.remove('is-selected'); });
                            opt.classList.add('is-selected');
                            opt.querySelector('input[type=radio]').checked = true;
                            if (targets) targets.style.display = opt.querySelector('input[type=radio]').value === 'custom' ? 'block' : 'none';
                        });
                    });
                    form.addEventListener('submit', function (e) {
                        var picked = form.querySelector('input[name=profile]:checked');
                        if (picked && picked.value === 'custom' && !form.querySelector('input[name="custom_targets[]"]:checked')) {
                            e.preventDefault(); if (targets) { targets.style.display = 'block'; targets.style.borderColor = '#dc2626'; }
                            return;
                        }
                        var btn = document.getElementById('wpmm-adv-scan-btn');
                        if (btn) { btn.disabled = true; btn.style.opacity = '0.75'; btn.querySelector('span').textContent = 'Scanning... please keep this page open'; }
                    });
                })();
                <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
                <?php endif; ?>

                <!-- Advanced Protection Modules -->
                <div class="wpmm2-card">
                    <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('zap', 18), WPMM_Kses::allowed()); ?> Advanced Protection Modules</div>
                    <div class="wpmm2-card-desc">Behavior-based detection beyond signature scanning.</div>
                    <div class="wpmm2-module-grid">
                        <?php
                        $modules = [
                            ['crosshair', 'Honeypot Deception', class_exists('WPMM_Honeypot')],
                            ['terminal', 'Runtime Function Guard', class_exists('WPMM_Function_Guard')],
                            ['folder-lock', 'Zero-Trust File Writes', class_exists('WPMM_File_Guard')],
                            ['radar', 'Session Hijack Detection', class_exists('WPMM_Session_Guard')],
                        ];
                        foreach ($modules as [$icon, $label, $active]): ?>
                            <div class="wpmm2-module-card">
                                <div class="wpmm2-module-icon"><?php echo wp_kses(self::icon($icon, 18), WPMM_Kses::allowed()); ?></div>
                                <div>
                                    <div class="wpmm2-module-title"><?php echo esc_html($label); ?></div>
                                    <span class="wpmm2-pill <?php echo $active ? 'is-success' : 'is-neutral'; ?>"><?php echo $active ? 'Active' : 'Unavailable'; ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Scan History / Security Reports / Security Tips -->
                <div class="wpmm2-grid-2">
                    <div class="wpmm2-card">
                        <div class="wpmm2-card-header">
                            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('clock', 18), WPMM_Kses::allowed()); ?> Scan History</div>
                            <a class="wpmm2-card-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=malware-scanner')); ?>">View All <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
                        </div>
                        <?php
                        $scans_table_name = $wpdb->prefix . WPMM_TABLE_SCANS;
                        $recent_scans = $wpdb->get_results("SELECT * FROM $scans_table_name ORDER BY id DESC LIMIT 4", ARRAY_A);
                        ?>
                        <?php if (empty($recent_scans)): ?>
                            <p class="wpmm2-text-secondary">No scans run yet.</p>
                        <?php else: foreach ($recent_scans as $s): ?>
                            <div class="wpmm2-status-row">
                                <?php echo wp_kses(self::icon('search', 16), WPMM_Kses::allowed()); ?>
                                <span class="wpmm2-status-row-label"><?php echo esc_html($s['started_at']); ?></span>
                                <span class="wpmm2-pill is-<?php echo $s['issues_found'] > 0 ? 'warning' : 'success'; ?>"><?php echo (int) $s['issues_found']; ?> issue<?php echo (int) $s['issues_found'] === 1 ? '' : 's'; ?></span>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>

                    <div class="wpmm2-card">
                        <div class="wpmm2-card-header">
                            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('file-text', 18), WPMM_Kses::allowed()); ?> Security Reports</div>
                            <a class="wpmm2-card-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=reports')); ?>">View All <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
                        </div>
                        <?php $recent_reports = class_exists('WPMM_Reports') ? array_slice(WPMM_Reports::get_reports(), 0, 4) : []; ?>
                        <?php if (empty($recent_reports)): ?>
                            <p class="wpmm2-text-secondary">No reports generated yet.</p>
                        <?php else: foreach ($recent_reports as $r): ?>
                            <div class="wpmm2-status-row">
                                <?php echo wp_kses(self::icon('file-text', 16), WPMM_Kses::allowed()); ?>
                                <span class="wpmm2-status-row-label"><?php echo esc_html($r['title']); ?></span>
                                <a class="wpmm2-btn wpmm2-btn-sm" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=wpmm_view_report&id=' . (int) $r['id']), 'wpmm_view_report')); ?>"><?php echo wp_kses(self::icon('download', 12), WPMM_Kses::allowed()); ?> Download</a>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>

                <!-- Security Tips -->
                <div class="wpmm2-card">
                    <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('shield-check', 18), WPMM_Kses::allowed()); ?> Security Tips</div>
                    <div class="wpmm2-status-row"><?php echo wp_kses(self::icon('refresh-cw', 16), WPMM_Kses::allowed()); ?> <span class="wpmm2-status-row-label"><strong>Keep WordPress, themes and plugins updated</strong><br><span class="wpmm2-text-muted-sm">Updates patch known vulnerabilities.</span></span></div>
                    <div class="wpmm2-status-row"><?php echo wp_kses(self::icon('key-round', 16), WPMM_Kses::allowed()); ?> <span class="wpmm2-status-row-label"><strong>Use strong passwords for all accounts</strong><br><span class="wpmm2-text-muted-sm">Weak passwords can be easily compromised.</span></span></div>
                    <div class="wpmm2-status-row"><?php echo wp_kses(self::icon('lock', 16), WPMM_Kses::allowed()); ?> <span class="wpmm2-status-row-label"><strong>Enable two-factor authentication</strong><br><span class="wpmm2-text-muted-sm">Adds an extra layer of security to your login.</span></span></div>
                    <div class="wpmm2-status-row"><?php echo wp_kses(self::icon('database', 16), WPMM_Kses::allowed()); ?> <span class="wpmm2-status-row-label"><strong>Take regular backups</strong><br><span class="wpmm2-text-muted-sm">In case of an attack, you can restore quickly.</span></span></div>
                </div>

                <!-- Emergency Lockdown -->
                <div class="wpmm2-card wpmm-s-d002c6c">
                    <div class="wpmm2-flex-header">
                        <div class="wpmm-s-11582dd">
                            <div class="wpmm2-hero-icon is-danger"><?php echo wp_kses(self::icon('lock', 20), WPMM_Kses::allowed()); ?></div>
                            <div>
                                <div class="wpmm-s-c7cad6c">Emergency Lockdown</div>
                                <div class="wpmm2-text-muted-sm">Immediately lock down your site in case of a security breach.</div>
                            </div>
                        </div>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=security-center')); ?>" class="wpmm2-btn is-danger"><?php echo wp_kses(self::icon('zap', 15), WPMM_Kses::allowed()); ?> Activate Lockdown</a>
                    </div>
                </div>

                <!-- Recently Blocked IPs -->
                <div class="wpmm2-card">
                    <div class="wpmm2-card-header">
                        <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('ban', 18), WPMM_Kses::allowed()); ?> Recently Blocked IPs</div>
                        <a class="wpmm2-card-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=firewall')); ?>">View All <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
                    </div>
                    <?php if (empty($recent_ips)): ?>
                        <p class="wpmm2-text-secondary">No IPs currently blocked.</p>
                    <?php else: ?>
                    <table class="wpmm2-table">
                        <thead><tr><th>IP Address</th><th>Reason</th><th>Since</th></tr></thead>
                        <tbody>
                        <?php foreach ($recent_ips as $ip): ?>
                            <tr>
                                <td class="wpmm2-mono"><?php echo esc_html($ip['ip_address']); ?></td>
                                <td class="wpmm2-truncate-md"><?php echo esc_html($ip['reason']); ?></td>
                                <td class="wpmm2-text-muted-sm"><?php echo esc_html($ip['created_at']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
        <?php ob_start(); ?>
                (function() {
                    function initCharts() {
                        if (typeof Chart === 'undefined') { setTimeout(initCharts, 100); return; }

                        var donutEl = document.getElementById('wpmm2-security-donut');
                        if (donutEl) {
                            new Chart(donutEl, {
                                type: 'doughnut',
                                data: {
                                    labels: ['Secure', 'Warning', 'Critical'],
                                    datasets: [{
                                        data: [<?php echo (int) $donut_secure; ?>, <?php echo (int) $donut_warning; ?>, <?php echo (int) $donut_critical; ?>],
                                        backgroundColor: ['#4CC38A', '#E8B04A', '#D0687B'],
                                        borderWidth: 0
                                    }]
                                },
                                options: {
                                    cutout: '75%',
                                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: function(ctx) { return ctx.label + ': ' + ctx.parsed + '%'; } } } }
                                }
                            });
                        }

                        var lineEl = document.getElementById('wpmm2-activity-line');
                        if (lineEl) {
                            new Chart(lineEl, {
                                type: 'line',
                                data: {
                                    labels: <?php echo wp_json_encode($trend_labels); ?>,
                                    datasets: [
                                        {
                                            label: 'Threats Detected',
                                            data: <?php echo wp_json_encode($trend_threats); ?>,
                                            borderColor: '#D0687B',
                                            backgroundColor: 'rgba(208,104,123,0.08)',
                                            tension: 0.35,
                                            fill: true,
                                            pointRadius: 3
                                        },
                                        {
                                            label: 'Scans Completed',
                                            data: <?php echo wp_json_encode($trend_scans); ?>,
                                            borderColor: '#B58A45',
                                            backgroundColor: 'rgba(181,138,69,0.10)',
                                            tension: 0.35,
                                            fill: true,
                                            pointRadius: 3
                                        }
                                    ]
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    interaction: { mode: 'index', intersect: false },
                                    plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, font: { size: 11.5 } } } },
                                    scales: {
                                        y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#E6E9F2' } },
                                        x: { grid: { display: false } }
                                    }
                                }
                            });
                        }
                    }
                    initCharts();
                })();
                <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }

protected static function render_malware_scanner() {
        global $wpdb;
        $findings_table = $wpdb->prefix . WPMM_TABLE_FINDINGS;
        $scans_table = $wpdb->prefix . WPMM_TABLE_SCANS;

        $last_scan_row = $wpdb->get_row("SELECT * FROM $scans_table ORDER BY id DESC LIMIT 1", ARRAY_A);
        $summary = class_exists('WPMM_Scanner') ? WPMM_Scanner::get_summary() : [];
        $active_issues = (int) ($summary['active_issues'] ?? 0);
        $critical_issues = (int) ($summary['critical_issues'] ?? 0);

        $findings = $wpdb->get_results("SELECT * FROM $findings_table WHERE status IN ('new','reviewed') ORDER BY (severity='critical') DESC, last_seen DESC LIMIT 10", ARRAY_A);
        $wpmm_hist_days = class_exists('WPMM_Plans') ? WPMM_Plans::scan_history_days() : 0;
        if ($wpmm_hist_days > 0) {
            $wpmm_hist_since = gmdate('Y-m-d H:i:s', time() - $wpmm_hist_days * DAY_IN_SECONDS);
            $scan_history = $wpdb->get_results($wpdb->prepare("SELECT * FROM $scans_table WHERE started_at >= %s ORDER BY id DESC LIMIT 5", $wpmm_hist_since), ARRAY_A);
        } else {
            $scan_history = $wpdb->get_results("SELECT * FROM $scans_table ORDER BY id DESC LIMIT 5", ARRAY_A);
        }

        $duration_label = '—';
        if ($last_scan_row && $last_scan_row['started_at'] && $last_scan_row['finished_at']) {
            $seconds = strtotime($last_scan_row['finished_at']) - strtotime($last_scan_row['started_at']);
            $duration_label = $seconds < 60 ? "{$seconds}s" : round($seconds / 60) . ' min';
        }
        $is_complete = $last_scan_row && $last_scan_row['status'] === 'completed';
        ?>
        <div class="wpmm2-card wpmm-s-287adcf">
            <div>
                <div class="wpmm2-card-title" class="wpmm2-title-md"><?php echo wp_kses(self::icon('bug', 22), WPMM_Kses::allowed()); ?> Malware Scanner</div>
                <div class="wpmm2-card-desc" class="wpmm2-no-margin-b">Scan your WordPress site for malware, vulnerabilities &amp; suspicious code.</div>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_scan_now'); ?>
                <input type="hidden" name="action" value="wpmm_scan_now_v2">
                <button type="submit" class="wpmm2-btn is-primary"><?php echo wp_kses(self::icon('play', 15), WPMM_Kses::allowed()); ?> New Scan</button>
            </form>
        </div>

        <?php if (isset($_GET['malware_report_sent'])): ?><div class="notice notice-success is-dismissible"><p>Malware report emailed.</p></div><?php endif; ?>
        <?php if (class_exists('WPMM_Notifications')): ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:16px;">
                <?php wp_nonce_field('wpmm_send_malware_report'); ?>
                <input type="hidden" name="action" value="wpmm_send_malware_report">
                <button type="submit" class="wpmm2-btn">Email Malware Report</button>
            </form>
        <?php endif; ?>

        <div class="wpmm2-hero-grid" class="wpmm2-cols-4">
            <div class="wpmm2-hero-card is-info">
                <div class="wpmm2-hero-label">Scan Started</div>
                <div class="wpmm2-hero-value"  class="wpmm2-mono"><?php echo esc_html($last_scan_row['started_at'] ?? 'Never'); ?></div>
            </div>
            <div class="wpmm2-hero-card is-info">
                <div class="wpmm2-hero-label">Scan Duration</div>
                <div class="wpmm2-hero-value" ><?php echo esc_html($duration_label); ?></div>
            </div>
            <div class="wpmm2-hero-card is-info">
                <div class="wpmm2-hero-label">Files Scanned</div>
                <div class="wpmm2-hero-value" ><?php echo (int) ($last_scan_row['files_scanned'] ?? 0); ?></div>
            </div>
            <div class="wpmm2-hero-card <?php echo $critical_issues > 0 ? 'is-danger' : 'is-success'; ?>">
                <div class="wpmm2-hero-label">Status</div>
                <div class="wpmm2-hero-value" ><?php echo $is_complete ? 'Completed' : esc_html(ucfirst($last_scan_row['status'] ?? 'idle')); ?></div>
            </div>
        </div>

        <div class="wpmm2-card wpmm-s-b29c44c">
            <div class="wpmm2-ring" style="--wpmm2-ring-pct: <?php echo $is_complete ? 100 : 0; ?>; --wpmm2-ring-color: var(--wpmm2-success);">
                <div class="wpmm2-ring-inner">
                    <div class="wpmm2-ring-value"><?php echo $is_complete ? '100%' : '—'; ?></div>
                    <div class="wpmm2-ring-label">Completed</div>
                </div>
            </div>
            <div class="wpmm2-flex-1">
                <div class="wpmm-s-4fab350">
                    <?php echo wp_kses(self::icon($critical_issues > 0 ? 'alert-triangle' : 'check-circle-2', 18, $critical_issues > 0 ? '' : ''), WPMM_Kses::allowed()); ?>
                    <span class="<?php echo $critical_issues > 0 ? 'wpmm2-status-text-danger' : 'wpmm2-status-text-success'; ?>"><?php echo $critical_issues > 0 ? 'Threats Found' : 'Scan Completed Successfully'; ?></span>
                </div>
                <p class="wpmm-s-24e2150">
                    <?php echo esc_html($critical_issues > 0
                        ? "Your WordPress site has $critical_issues critical issue(s) that need attention."
                        : 'Your WordPress site has been thoroughly scanned. No critical threats found.'); ?>
                </p>
            </div>
            <div class="wpmm2-pill <?php echo $critical_issues > 0 ? 'is-danger' : 'is-success'; ?>" >
                <?php echo wp_kses(self::icon($critical_issues > 0 ? 'shield-alert' : 'shield-check', 15), WPMM_Kses::allowed()); ?>
                <?php echo $critical_issues > 0 ? 'At Risk' : 'Secure'; ?>
            </div>
        </div>

        <div class="wpmm2-card">
            <div class="wpmm2-card-header">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('file-text', 18), WPMM_Kses::allowed()); ?> Findings</div>
            </div>

            <?php

$status_filter = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : 'new';
            $all_findings = WPMM_Scanner::get_findings($status_filter === 'all' ? null : $status_filter);
            $base_url = admin_url('admin.php?page=wpmm-dashboard&view=malware-scanner');
            ?>
            <?php

?>
            <div class="wpmm-wrap wpmm-s-1551855">
            <div class="wpmm-inline-form wpmm-s-8c195f2">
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
                <a href="<?php echo esc_url(add_query_arg('status', 'new', $base_url)); ?>" class="<?php echo $status_filter === 'new' ? 'active' : ''; ?>">New</a>
                <a href="<?php echo esc_url(add_query_arg('status', 'all', $base_url)); ?>" class="<?php echo $status_filter === 'all' ? 'active' : ''; ?>">All</a>
                <a href="<?php echo esc_url(add_query_arg('status', 'reviewed', $base_url)); ?>" class="<?php echo $status_filter === 'reviewed' ? 'active' : ''; ?>">Reviewed</a>
                <a href="<?php echo esc_url(add_query_arg('status', 'ignored', $base_url)); ?>" class="<?php echo $status_filter === 'ignored' ? 'active' : ''; ?>">Ignored</a>
                <a href="<?php echo esc_url(add_query_arg('status', 'resolved', $base_url)); ?>" class="<?php echo $status_filter === 'resolved' ? 'active' : ''; ?>">Resolved</a>
                <a href="<?php echo esc_url(add_query_arg('status', 'trusted', $base_url)); ?>" class="<?php echo $status_filter === 'trusted' ? 'active' : ''; ?>">Trusted</a>
            </div>
            <?php if ($status_filter === 'new'): ?>
                <p class="description">Showing only unreviewed findings - once you mark something Reviewed, Ignored, Resolved, or Trusted, it moves out of this view. Use "All" to see everything.</p>
            <?php endif; ?>

            <?php

$current_page_url = admin_url('admin.php?page=wpmm-dashboard&view=malware-scanner');
                $old_findings_url = admin_url('admin.php?page=wpmm-findings');
                ob_start();
                WPMM_Admin::render_findings_grouped($all_findings, true);
                $findings_html = ob_get_clean();
                $findings_html = str_replace(esc_url($old_findings_url), esc_url($current_page_url), $findings_html);

$redirect_field = '<input type="hidden" name="redirect_base" value="' . esc_attr($current_page_url) . '"><input type="hidden" name="redirect" value="' . esc_attr($current_page_url) . '">';
                $findings_html = str_replace('class="wpmm-inline-form">', 'class="wpmm-inline-form">' . $redirect_field, $findings_html);
                echo $findings_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML captured from this plugin's own findings screen, escaped when it was rendered.
                ?>
            </div>
        </div>

        <div class="wpmm2-card">
            <div class="wpmm2-card-header">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('clock', 18), WPMM_Kses::allowed()); ?> Scan History</div>
            </div>
            <?php if (empty($scan_history)): ?>
                <p class="wpmm2-text-secondary">No scans recorded yet.</p>
            <?php else: ?>
            <table class="wpmm2-table">
                <thead><tr><th>Started</th><th>Files Scanned</th><th>Issues Found</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($scan_history as $s): ?>
                    <tr>
                        <td class="wpmm2-mono"><?php echo esc_html($s['started_at']); ?></td>
                        <td><?php echo (int) $s['files_scanned']; ?></td>
                        <td><?php echo (int) $s['issues_found']; ?></td>
                        <td><span class="wpmm2-pill is-<?php echo $s['issues_found'] > 0 ? 'warning' : 'success'; ?>"><?php echo esc_html(ucfirst($s['status'])); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('settings', 18), WPMM_Kses::allowed()); ?> Scan Settings</div>
            <div class="wpmm2-card-desc">Exclude an entire category from every future scan - useful for a large, trusted media library, for example. Applies to all scan types.</div>
            <?php if (isset($_GET['scan_settings_saved'])): ?><p class="wpmm-s-2a061a7">Saved.</p><?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_scan_settings'); ?>
                <input type="hidden" name="action" value="wpmm_save_scan_settings">
                <?php foreach (['wpmm_scan_themes' => 'Scan Themes', 'wpmm_scan_plugins' => 'Scan Plugins', 'wpmm_scan_uploads' => 'Scan Uploads'] as $opt_key => $label): ?>
                    <label class="wpmm-s-44a77e3">
                        <input type="checkbox" name="<?php echo esc_attr($opt_key); ?>" value="1" <?php checked(get_option($opt_key, true)); ?>>
                        <?php echo esc_html($label); ?>
                    </label>
                <?php endforeach; ?>
                <button type="submit" class="wpmm2-btn is-primary wpmm-s-553a645">Save Scan Settings</button>
            </form>
        </div>
        <?php
    }

protected static function render_security_center() {
        global $wpdb;
        $incident_summary = class_exists('WPMM_Incident') ? WPMM_Incident::get_summary() : ['active' => 0, 'critical' => 0];
        $incidents = class_exists('WPMM_Incident') ? WPMM_Incident::get_incidents('open', 5) : [];
        $auto_block = get_option('wpmm_incident_auto_block_critical', false);
        $lockdown_active = class_exists('WPMM_Lockdown') && WPMM_Lockdown::is_active();

        $findings_table = $wpdb->prefix . WPMM_TABLE_FINDINGS;
        $recommendations = $wpdb->get_results("SELECT * FROM $findings_table WHERE status IN ('new','reviewed') ORDER BY (severity='critical') DESC, (severity='high') DESC LIMIT 5", ARRAY_A);
        ?>
        <div class="wpmm2-hero-grid" class="wpmm2-cols-2">
            <div class="wpmm2-hero-card <?php echo $incident_summary['active'] > 0 ? 'is-danger' : 'is-success'; ?>">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon <?php echo esc_attr($incident_summary['active'] > 0 ? 'is-danger' : 'is-success'); ?>"><?php echo wp_kses(self::icon('alert-circle', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Active Incidents</div>
                <div class="wpmm2-hero-value"><?php echo (int) $incident_summary['active']; ?></div>
            </div>
            <div class="wpmm2-hero-card <?php echo $incident_summary['critical'] > 0 ? 'is-danger' : 'is-success'; ?>">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon <?php echo esc_attr($incident_summary['critical'] > 0 ? 'is-danger' : 'is-success'); ?>"><?php echo wp_kses(self::icon('shield-alert', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Critical Incidents</div>
                <div class="wpmm2-hero-value"><?php echo (int) $incident_summary['critical']; ?></div>
            </div>
        </div>

        <div class="wpmm2-grid-2">
            <div class="wpmm2-card">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('radar', 18), WPMM_Kses::allowed()); ?> Correlated Incidents</div>
                <div class="wpmm2-card-desc">Events from multiple detection engines linked into one incident.</div>
                <?php if (empty($incidents)): ?>
                    <p class="wpmm2-text-secondary">No open incidents.</p>
                <?php else: foreach ($incidents as $inc): ?>
                    <div class="wpmm2-status-row">
                        <?php echo wp_kses(self::icon('alert-triangle', 16), WPMM_Kses::allowed()); ?>
                        <span class="wpmm2-status-row-label"><?php echo esc_html($inc['title']); ?></span>
                        <span class="wpmm2-pill is-<?php echo $inc['severity'] === 'critical' ? 'danger' : 'warning'; ?>"><?php echo esc_html(ucfirst($inc['severity'])); ?></span>
                    </div>
                <?php endforeach; endif; ?>

                <hr class="wpmm-s-cfd5ec0">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('wpmm_save_auto_block_setting'); ?>
                    <input type="hidden" name="action" value="wpmm_save_auto_block_setting">
                    <label class="wpmm-s-c853553">
                        <input type="checkbox" name="enabled" value="1" <?php checked($auto_block); ?> onchange="this.form.submit()">
                        Automatically block the source IP when a critical incident is detected
                    </label>
                </form>
            </div>

            <div class="wpmm2-card">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('check-circle-2', 18), WPMM_Kses::allowed()); ?> Prioritized Recommendations</div>
                <div class="wpmm2-card-desc">Highest-impact issues to address first.</div>
                <?php if (empty($recommendations)): ?>
                    <p class="wpmm2-text-secondary">Nothing outstanding - you're all caught up.</p>
                <?php else: foreach ($recommendations as $r): ?>
                    <div class="wpmm2-status-row">
                        <?php echo wp_kses(self::icon('alert-triangle', 16), WPMM_Kses::allowed()); ?>
                        <span class="wpmm2-status-row-label wpmm-s-ea8bbc8"><?php echo esc_html(wp_trim_words($r['reason'], 10)); ?></span>
                        <span class="wpmm2-pill is-<?php echo $r['severity'] === 'critical' ? 'danger' : ($r['severity'] === 'low' ? 'neutral' : 'warning'); ?>"><?php echo esc_html(ucfirst($r['severity'])); ?></span>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <div class="wpmm2-card wpmm-s-d002c6c">
            <div class="wpmm2-flex-header">
                <div class="wpmm-s-11582dd">
                    <div class="wpmm2-hero-icon is-danger"><?php echo wp_kses(self::icon('lock', 20), WPMM_Kses::allowed()); ?></div>
                    <div>
                        <div >Emergency Lockdown</div>
                        <div class="wpmm-s-b2a9284">Immediately lock down your site in case of a suspected active breach.</div>
                    </div>
                </div>
                <?php if ($lockdown_active): ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('wpmm_rollback_lockdown'); ?>
                        <input type="hidden" name="action" value="wpmm_rollback_lockdown">
                        <button type="submit" class="wpmm2-btn">Deactivate Lockdown</button>
                    </form>
                <?php else: ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=security-center')); ?>" class="wpmm2-btn is-danger"><?php echo wp_kses(self::icon('zap', 15), WPMM_Kses::allowed()); ?> Go to Lockdown Checklist</a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

protected static function render_firewall() {
        $blocked = class_exists('WPMM_Firewall') ? WPMM_Firewall::get_blocked_ips() : [];
        $top_ips = class_exists('WPMM_Firewall') ? WPMM_Firewall::get_top_attacking_ips('7days', 8) : [];
        $honeypot_hits = class_exists('WPMM_Honeypot') ? WPMM_Honeypot::get_recent_hits(5) : [];
        $trusted = class_exists('WPMM_Firewall') ? WPMM_Firewall::get_trusted_ips() : [];

        $by_country = [];
        foreach ($top_ips as $row) {
            $c = $row['country'] ?: 'Unknown';
            if (!isset($by_country[$c])) $by_country[$c] = 0;
            $by_country[$c] += (int) $row['block_count'];
        }
        arsort($by_country);
        ?>
        <div class="wpmm2-hero-grid" class="wpmm2-cols-3">
            <div class="wpmm2-hero-card is-success">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon is-success"><?php echo wp_kses(self::icon('shield-check', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Web Application Firewall</div>
                <div class="wpmm2-hero-value" class="wpmm2-title-sm">Active</div>
            </div>
            <div class="wpmm2-hero-card is-info">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon is-info"><?php echo wp_kses(self::icon('ban', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Currently Blocked IPs</div>
                <div class="wpmm2-hero-value"><?php echo count($blocked); ?></div>
            </div>
            <div class="wpmm2-hero-card is-info">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon is-info"><?php echo wp_kses(self::icon('key-round', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Trusted IPs</div>
                <div class="wpmm2-hero-value"><?php echo count($trusted); ?></div>
            </div>
        </div>

        <div class="wpmm2-grid-2">
            <div class="wpmm2-card">
                <div class="wpmm2-card-header">
                    <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('ban', 18), WPMM_Kses::allowed()); ?> Currently Blocked IPs</div>
                </div>
                <?php if (empty($blocked)): ?>
                    <p class="wpmm2-text-secondary">No IPs currently blocked.</p>
                <?php else: ?>
                <table class="wpmm2-table">
                    <thead><tr><th>IP</th><th>Reason</th><th>Since</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($blocked, 0, 8) as $b): ?>
                        <tr>
                            <td class="wpmm2-mono"><?php echo esc_html($b['ip_address']); ?></td>
                            <td class="wpmm-s-e96bf0f"><?php echo esc_html(wp_trim_words($b['reason'], 8)); ?></td>
                            <td class="wpmm2-text-muted-sm"><?php echo esc_html($b['created_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <div class="wpmm2-card">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('map-pin', 18), WPMM_Kses::allowed()); ?> Top Attacking Countries (7 days)</div>
                <?php if (empty($by_country)): ?>
                    <p class="wpmm2-text-secondary">No attack data in this range.</p>
                <?php else: foreach (array_slice($by_country, 0, 6, true) as $country => $count): ?>
                    <div class="wpmm2-status-row">
                        <?php echo wp_kses(self::icon('globe', 16), WPMM_Kses::allowed()); ?>
                        <span class="wpmm2-status-row-label"><?php echo esc_html($country); ?></span>
                        <strong><?php echo (int) $count; ?></strong>
                    </div>
                <?php endforeach; endif; ?>

                <div class="wpmm2-mt-16-bordered">
                    <div class="wpmm2-card-title wpmm-s-bfc8248"><?php echo wp_kses(self::icon('crosshair', 16), WPMM_Kses::allowed()); ?> Recent Honeypot Hits</div>
                    <?php if (empty($honeypot_hits)): ?>
                        <p class="wpmm-s-b98f278">No confirmed attackers caught yet.</p>
                    <?php else: foreach ($honeypot_hits as $h): ?>
                        <div class="wpmm2-status-row">
                            <span class="wpmm2-status-row-label wpmm2-mono" ><?php echo esc_html($h['ip_address']); ?></span>
                            <span class="wpmm2-pill is-danger"><?php echo esc_html($h['honeypot_type']); ?></span>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>

        <div class="wpmm2-card">
            <div class="wpmm2-card-header">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('key-round', 18), WPMM_Kses::allowed()); ?> Trusted IP Allowlist</div>
                <a class="wpmm2-card-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=firewall')); ?>">Manage <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
            </div>
            <?php if (empty($trusted)): ?>
                <p class="wpmm2-text-secondary">No trusted IPs configured.</p>
            <?php else: ?>
            <table class="wpmm2-table">
                <thead><tr><th>IP / Range</th><th>Label</th></tr></thead>
                <tbody>
                <?php foreach ($trusted as $entry => $meta): ?>
                    <tr><td class="wpmm2-mono"><?php echo esc_html($entry); ?></td><td><?php echo esc_html($meta['label'] ?: '—'); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

protected static function render_file_integrity() {
        $result = null;
        if (isset($_GET['checked']) && class_exists('WPMM_Core_Integrity')) {
            $result = WPMM_Core_Integrity::check();
        }
        ?>
        <div class="wpmm2-card" class="wpmm2-flex-header">
            <div>
                <div class="wpmm2-card-title" class="wpmm2-title-sm"><?php echo wp_kses(self::icon('file-check-2', 20), WPMM_Kses::allowed()); ?> File Integrity</div>
                <div class="wpmm2-card-desc" class="wpmm2-no-margin-b">Compares your WordPress core files against the official WordPress.org release for your exact version.</div>
            </div>
            <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=file-integrity&checked=1')); ?>" class="wpmm2-btn is-primary"><?php echo wp_kses(self::icon('search', 15), WPMM_Kses::allowed()); ?> Check Now</a>
        </div>

        <?php if ($result === null): ?>
            <div class="wpmm2-card"><p class="wpmm2-text-secondary">Click "Check Now" to compare this site's core files against the official release.</p></div>
        <?php elseif (!$result['ok']): ?>
            <div class="wpmm2-card wpmm-s-6fd414b"><p class="wpmm-s-17e8cce"><?php echo wp_kses(self::icon('alert-triangle', 16), WPMM_Kses::allowed()); ?> <?php echo esc_html($result['error']); ?></p></div>
        <?php else:
            $modified = $result['modified'] ?? [];
            $missing = $result['missing'] ?? [];
            $all_clean = empty($modified) && empty($missing);
        ?>
            <div class="wpmm2-hero-grid" class="wpmm2-cols-3">
                <div class="wpmm2-hero-card <?php echo $all_clean ? 'is-success' : 'is-danger'; ?>">
                    <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon <?php echo esc_attr($all_clean ? 'is-success' : 'is-danger'); ?>"><?php echo wp_kses(self::icon($all_clean ? 'check-circle-2' : 'alert-triangle', 20), WPMM_Kses::allowed()); ?></div></div>
                    <div class="wpmm2-hero-label">Core Status</div>
                    <div class="wpmm2-hero-value" class="wpmm2-title-sm"><?php echo $all_clean ? 'Verified' : 'Issues Found'; ?></div>
                </div>
                <div class="wpmm2-hero-card <?php echo empty($modified) ? 'is-success' : 'is-danger'; ?>">
                    <div class="wpmm2-hero-label">Modified Files</div>
                    <div class="wpmm2-hero-value"><?php echo count($modified); ?></div>
                </div>
                <div class="wpmm2-hero-card <?php echo empty($missing) ? 'is-success' : 'is-warning'; ?>">
                    <div class="wpmm2-hero-label">Missing Files</div>
                    <div class="wpmm2-hero-value"><?php echo count($missing); ?></div>
                </div>
            </div>

            <?php if (!empty($modified)): ?>
            <div class="wpmm2-card">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('file-text', 18), WPMM_Kses::allowed()); ?> Modified Core Files</div>
                <table class="wpmm2-table">
                    <thead><tr><th>File</th></tr></thead>
                    <tbody><?php foreach (array_slice($modified, 0, 15) as $m): ?><tr><td class="wpmm2-mono"><?php echo esc_html($m); ?></td></tr><?php endforeach; ?></tbody>
                </table>
            </div>
            <?php endif; ?>
        <?php endif; ?>
        <?php
    }

protected static function render_login_security() {
        $admins = class_exists('WPMM_User_Security') ? WPMM_User_Security::scan_admin_accounts() : [];
        $logins = class_exists('WPMM_User_Security') ? array_slice(WPMM_User_Security::get_login_activity(50), 0, 8) : [];
        $sessions = class_exists('WPMM_Session_Guard') ? WPMM_Session_Guard::get_recent_tracking(6) : [];
        $policy_roles = class_exists('WPMM_User_Security') ? WPMM_User_Security::get_password_policy_roles() : [];
        ?>
        <div class="wpmm2-hero-grid" class="wpmm2-cols-3">
            <div class="wpmm2-hero-card is-info">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon is-info"><?php echo wp_kses(self::icon('users', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Administrator Accounts</div>
                <div class="wpmm2-hero-value"><?php echo count($admins); ?></div>
            </div>
            <div class="wpmm2-hero-card is-success">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon is-success"><?php echo wp_kses(self::icon('lock', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Strong-Password Policy</div>
                <div class="wpmm2-hero-value" ><?php echo esc_html(empty($policy_roles) ? 'Off' : implode(', ', array_map('ucfirst', $policy_roles))); ?></div>
            </div>
            <div class="wpmm2-hero-card is-info">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon is-info"><?php echo wp_kses(self::icon('monitor', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Tracked Sessions</div>
                <div class="wpmm2-hero-value"><?php echo count($sessions); ?></div>
            </div>
        </div>

        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('user-check', 18), WPMM_Kses::allowed()); ?> Administrator Accounts</div>
            <?php if (empty($admins)): ?>
                <p class="wpmm2-text-secondary">No administrator accounts found.</p>
            <?php else: ?>
            <table class="wpmm2-table">
                <thead><tr><th>User</th><th>Email</th><th>Risk</th></tr></thead>
                <tbody>
                <?php foreach ($admins as $row):
                    $risk = class_exists('WPMM_User_Security') ? WPMM_User_Security::calculate_admin_risk($row['user']->ID) : ['level' => 'low'];
                ?>
                    <tr>
                        <td><?php echo esc_html($row['user']->user_login); ?></td>
                        <td class="wpmm2-mono"><?php echo esc_html($row['user']->user_email); ?></td>
                        <td><span class="wpmm2-pill is-<?php echo $risk['level'] === 'high' ? 'danger' : ($risk['level'] === 'medium' ? 'warning' : 'success'); ?>"><?php echo esc_html(ucfirst($risk['level'])); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <div class="wpmm2-grid-2">
            <div class="wpmm2-card">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('activity', 18), WPMM_Kses::allowed()); ?> Login Activity</div>
                <?php if (empty($logins)): ?>
                    <p class="wpmm2-text-secondary">No login activity recorded yet.</p>
                <?php else: foreach ($logins as $l): ?>
                    <div class="wpmm2-status-row">
                        <?php echo wp_kses(self::icon($l['status'] === 'success' ? 'check-circle-2' : 'x-circle', 16), WPMM_Kses::allowed()); ?>
                        <span class="wpmm2-status-row-label"><?php echo esc_html($l['user_login']); ?> <span class="wpmm2-mono" class="wpmm2-text-muted-sm"><?php echo esc_html($l['ip_address']); ?></span></span>
                        <span class="wpmm2-pill is-<?php echo $l['status'] === 'success' ? 'success' : 'danger'; ?>"><?php echo esc_html(ucfirst($l['status'])); ?></span>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div class="wpmm2-card">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('monitor', 18), WPMM_Kses::allowed()); ?> Active Session Monitor</div>
                <div class="wpmm2-card-desc">Detects the same session being used from an impossibly different location.</div>
                <?php if (empty($sessions)): ?>
                    <p class="wpmm2-text-secondary">No session activity tracked yet.</p>
                <?php else: foreach ($sessions as $s): $su = get_userdata($s['user_id']); ?>
                    <div class="wpmm2-status-row">
                        <?php echo wp_kses(self::icon('smartphone', 16), WPMM_Kses::allowed()); ?>
                        <span class="wpmm2-status-row-label"><?php echo esc_html($su ? $su->user_login : '#' . $s['user_id']); ?></span>
                        <span class="wpmm2-mono wpmm-s-c73c410"><?php echo esc_html($s['ip_address']); ?></span>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
        <?php
    }

protected static function render_reports() {
        $reports = class_exists('WPMM_Reports') ? WPMM_Reports::get_reports() : [];
        ?>
        <div class="wpmm2-card" class="wpmm2-flex-header">
            <div>
                <div class="wpmm2-card-title" class="wpmm2-title-sm"><?php echo wp_kses(self::icon('bar-chart-3', 20), WPMM_Kses::allowed()); ?> Security Reports</div>
                <div class="wpmm2-card-desc" class="wpmm2-no-margin-b">Historical security reports, generated weekly.</div>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_generate_report'); ?>
                <input type="hidden" name="action" value="wpmm_generate_report">
                <button type="submit" class="wpmm2-btn is-primary"><?php echo wp_kses(self::icon('plus', 15), WPMM_Kses::allowed()); ?> Generate Report Now</button>
            </form>
        </div>

        <div class="wpmm2-card">
            <?php if (empty($reports)): ?>
                <p class="wpmm2-text-secondary">No reports generated yet.</p>
            <?php else: ?>
            <table class="wpmm2-table">
                <thead><tr><th>Title</th><th>Period</th><th>Generated</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($reports as $r): ?>
                    <tr>
                        <td><?php echo esc_html($r['title']); ?></td>
                        <td  class="wpmm2-mono"><?php echo esc_html($r['period_start']); ?> &rarr; <?php echo esc_html($r['period_end']); ?></td>
                        <td class="wpmm2-text-muted-sm"><?php echo esc_html($r['created_at']); ?></td>
                        <td><a class="wpmm2-btn wpmm2-btn-sm" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=wpmm_view_report&id=' . (int) $r['id']), 'wpmm_view_report')); ?>"><?php echo wp_kses(self::icon('download', 13), WPMM_Kses::allowed()); ?> View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

protected static function render_settings_view() {
        ?>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('shield-check', 18), WPMM_Kses::allowed()); ?> Hardening Center</div>
            <div class="wpmm2-card-desc">One-click WordPress hardening checklist.</div>
            <a class="wpmm2-btn is-primary" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-hardening')); ?>"><?php echo wp_kses(self::icon('external-link', 15), WPMM_Kses::allowed()); ?> Open Hardening Center</a>
        </div>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('user-check', 18), WPMM_Kses::allowed()); ?> User Security</div>
            <div class="wpmm2-card-desc">Administrator accounts, password policy, session monitoring - also reachable from the Login Security tab above.</div>
            <a class="wpmm2-btn is-primary" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=login-security')); ?>"><?php echo wp_kses(self::icon('external-link', 15), WPMM_Kses::allowed()); ?> Open User Security</a>
        </div>
        <div class="wpmm2-card" id="wpmm-privacy">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('globe', 18), WPMM_Kses::allowed()); ?> Privacy: country lookups</div>
            <?php if (isset($_GET['geo_saved'])): ?><div class="notice notice-success inline"><p>Saved. Country lookups are <?php echo (class_exists('WPMM_GeoIP') && WPMM_GeoIP::country_lookup_enabled()) ? 'on' : 'off'; ?>.</p></div><?php endif; ?>
            <div class="wpmm2-card-desc">Show the country next to IP addresses in your security logs. This sends those IP addresses to the Silent Threads cloud service to look up their country. It is off by default; turn it on only if you want this.</div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_save_settings'); ?>
                <input type="hidden" name="action" value="wpmm_save_settings">
                <label style="display:flex;align-items:center;gap:10px;margin:10px 0;">
                    <input type="checkbox" name="wpmm_geoip_enabled" value="1" <?php checked(class_exists('WPMM_GeoIP') && WPMM_GeoIP::country_lookup_enabled()); ?>>
                    <span>Enable country lookups (sends visitor/login IP addresses to the Silent Threads service)</span>
                </label>
                <button type="submit" class="wpmm2-btn is-primary">Save</button>
            </form>
        </div>
        <?php
        if (class_exists('WPMM_Email_Diagnostics')) WPMM_Email_Diagnostics::render_settings_card();

self::render_embedded_legacy_page(['WPMM_Admin', 'render_settings_all']);
    }

protected static function render_generic_scanner($class, $icon, $title, $desc, $view_key) {
        $findings = (class_exists($class) && method_exists($class, 'get_findings'))
            ? $class::get_findings(null)
            : [];
        $open = array_values(array_filter($findings, function ($f) {
            return in_array($f['status'] ?? 'new', ['new', 'reviewed'], true);
        }));
        $critical_count = count(array_filter($open, function ($f) { return ($f['severity'] ?? '') === 'critical'; }));
        ?>
        <div class="wpmm2-card" class="wpmm2-flex-header">
            <div>
                <div class="wpmm2-card-title" class="wpmm2-title-sm"><?php echo wp_kses(self::icon($icon, 20), WPMM_Kses::allowed()); ?> <?php echo esc_html($title); ?></div>
                <div class="wpmm2-card-desc" class="wpmm2-no-margin-b"><?php echo esc_html($desc); ?></div>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_v2_generic_scan'); ?>
                <input type="hidden" name="action" value="wpmm_v2_generic_scan">
                <input type="hidden" name="scanner_class" value="<?php echo esc_attr($class); ?>">
                <input type="hidden" name="return_view" value="<?php echo esc_attr($view_key); ?>">
                <button type="submit" class="wpmm2-btn is-primary"><?php echo wp_kses(self::icon('play', 15), WPMM_Kses::allowed()); ?> Scan Now</button>
            </form>
        </div>

        <?php if (isset($_GET['scanned'])): ?>
        <div class="wpmm2-card wpmm-s-cbedbd0">
            <p class="wpmm2-inline-notice-success"><?php echo wp_kses(self::icon('check-circle-2', 15), WPMM_Kses::allowed()); ?> Scan completed.</p>
        </div>
        <?php endif; ?>

        <div class="wpmm2-hero-grid" class="wpmm2-cols-2">
            <div class="wpmm2-hero-card <?php echo empty($open) ? 'is-success' : 'is-danger'; ?>">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon <?php echo esc_attr(empty($open) ? 'is-success' : 'is-danger'); ?>"><?php echo wp_kses(self::icon(empty($open) ? 'check-circle-2' : 'alert-triangle', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Open Findings</div>
                <div class="wpmm2-hero-value"><?php echo count($open); ?></div>
            </div>
            <div class="wpmm2-hero-card <?php echo $critical_count === 0 ? 'is-success' : 'is-danger'; ?>">
                <div class="wpmm2-hero-top"><div class="wpmm2-hero-icon <?php echo esc_attr($critical_count === 0 ? 'is-success' : 'is-danger'); ?>"><?php echo wp_kses(self::icon('shield-alert', 20), WPMM_Kses::allowed()); ?></div></div>
                <div class="wpmm2-hero-label">Critical</div>
                <div class="wpmm2-hero-value"><?php echo esc_html($critical_count); ?></div>
            </div>
        </div>

        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('file-text', 18), WPMM_Kses::allowed()); ?> Findings</div>
            <?php if (empty($open)): ?>
                <p class="wpmm2-text-secondary">Nothing found - this area looks clean.</p>
            <?php else: ?>
            <table class="wpmm2-table">
                <thead><tr><th>Details</th><th>Severity</th><th>First Seen</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($open, 0, 15) as $f): ?>
                    <tr>
                        <td class="wpmm2-truncate-lg"><?php echo esc_html(wp_trim_words($f['reason'] ?? ($f['description'] ?? ''), 14)); ?></td>
                        <td><span class="wpmm2-pill is-<?php echo ($f['severity'] ?? '') === 'critical' ? 'danger' : ((($f['severity'] ?? '') === 'low') ? 'neutral' : 'warning'); ?>"><?php echo esc_html(ucfirst($f['severity'] ?? 'info')); ?></span></td>
                        <td class="wpmm2-text-muted-sm"><?php echo esc_html($f['first_seen'] ?? ($f['created_at'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

protected static function render_security_baseline() {
        $baseline = class_exists('WPMM_Security_Baseline') ? WPMM_Security_Baseline::get_baseline() : null;
        $drift = class_exists('WPMM_Security_Baseline') ? WPMM_Security_Baseline::get_drift() : null;
        ?>
        <div class="wpmm2-card" class="wpmm2-flex-header">
            <div>
                <div class="wpmm2-card-title" class="wpmm2-title-sm"><?php echo wp_kses(self::icon('flag', 20), WPMM_Kses::allowed()); ?> Security Baseline</div>
                <div class="wpmm2-card-desc" class="wpmm2-no-margin-b">A snapshot of installed plugins/themes to detect drift over time.</div>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_create_baseline'); ?>
                <input type="hidden" name="action" value="wpmm_create_baseline">
                <button type="submit" class="wpmm2-btn is-primary"><?php echo wp_kses(self::icon('save', 15), WPMM_Kses::allowed()); ?> <?php echo esc_html($baseline ? 'Re-Create Baseline' : 'Create Baseline'); ?></button>
            </form>
        </div>

        <?php if (!$baseline): ?>
            <div class="wpmm2-card"><p class="wpmm2-text-secondary">No baseline created yet.</p></div>
        <?php elseif ($drift): ?>
            <?php foreach ($drift as $category => $data): ?>
                <div class="wpmm2-card">
                    <div class="wpmm2-card-title" class="wpmm2-capitalize"><?php echo wp_kses(self::icon('layout-dashboard', 16), WPMM_Kses::allowed()); ?> <?php echo esc_html($category); ?></div>
                    <div class="wpmm2-status-row"><span class="wpmm2-status-row-label">Baseline count</span><strong><?php echo (int) ($data['baseline'] ?? 0); ?></strong></div>
                    <?php if (!empty($data['added'])): ?><div class="wpmm2-status-row"><span class="wpmm2-status-row-label">Added since baseline</span><span class="wpmm2-pill is-warning"><?php echo count($data['added']); ?></span></div><?php endif; ?>
                    <?php if (!empty($data['removed'])): ?><div class="wpmm2-status-row"><span class="wpmm2-status-row-label">Removed since baseline</span><span class="wpmm2-pill is-neutral"><?php echo count($data['removed']); ?></span></div><?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php
    }

protected static function render_vendor_drift() {
        $registered = class_exists('WPMM_Vendor_Drift') ? WPMM_Vendor_Drift::get_registered_plugins() : [];
        ?>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('folder-lock', 18), WPMM_Kses::allowed()); ?> Premium Plugin Drift</div>
            <div class="wpmm2-card-desc">Detects tampering in premium plugins that aren't on WordPress.org (so they can't be checked against official checksums).</div>
            <a class="wpmm2-card-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=vendor-drift')); ?>">Manage Baselines <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
        </div>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('shield-check', 18), WPMM_Kses::allowed()); ?> Registered Plugins (<?php echo esc_html(count($registered)); ?>)</div>
            <?php if (empty($registered)): ?>
                <p class="wpmm2-text-secondary">No plugins have a registered baseline yet.</p>
            <?php else: ?>
                <?php foreach ($registered as $slug => $manifest): ?>
                    <div class="wpmm2-status-row">
                        <?php echo wp_kses(self::icon('folder-lock', 16), WPMM_Kses::allowed()); ?>
                        <span class="wpmm2-status-row-label wpmm2-mono"><?php echo esc_html($slug); ?></span>
                        <span class="wpmm2-pill is-success">Baselined</span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
    }

protected static function render_outbound() {
        $connections = class_exists('WPMM_Outbound_Monitor') ? WPMM_Outbound_Monitor::get_connections() : [];
        ?>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('wifi', 18), WPMM_Kses::allowed()); ?> Outbound Connections</div>
            <div class="wpmm2-card-desc">External domains this site's own PHP code has connected to - a common data-exfiltration signal when unexpected.</div>
            <?php if (empty($connections)): ?>
                <p class="wpmm2-text-secondary">No outbound connections recorded yet.</p>
            <?php else: ?>
            <table class="wpmm2-table">
                <thead><tr><th>Domain</th><th>Context</th><th>Last Seen</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($connections, 0, 15) as $c): ?>
                    <tr>
                        <td class="wpmm2-mono"><?php echo esc_html($c['domain']); ?></td>
                        <td ><?php echo esc_html($c['context'] ?? '—'); ?></td>
                        <td class="wpmm2-text-muted-sm"><?php echo esc_html($c['last_seen']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

protected static function render_hub_view() {
        $sites = class_exists('WPMM_Hub') ? WPMM_Hub::get_sites() : [];
        $overview = class_exists('WPMM_Hub') ? WPMM_Hub::get_overview() : ['total' => 0, 'healthy' => 0, 'critical' => 0];
        ?>
        <div class="wpmm2-hero-grid" class="wpmm2-cols-3">
            <div class="wpmm2-hero-card is-info">
                <div class="wpmm2-hero-label">Connected Sites</div>
                <div class="wpmm2-hero-value"><?php echo (int) $overview['total']; ?></div>
            </div>
            <div class="wpmm2-hero-card is-success">
                <div class="wpmm2-hero-label">Healthy</div>
                <div class="wpmm2-hero-value"><?php echo (int) $overview['healthy']; ?></div>
            </div>
            <div class="wpmm2-hero-card <?php echo $overview['critical'] > 0 ? 'is-danger' : 'is-success'; ?>">
                <div class="wpmm2-hero-label">Critical</div>
                <div class="wpmm2-hero-value"><?php echo (int) $overview['critical']; ?></div>
            </div>
        </div>
        <div class="wpmm2-card">
            <div class="wpmm2-card-header">
                <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('globe', 18), WPMM_Kses::allowed()); ?> Connected Sites</div>
                <a class="wpmm2-card-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-security-hub&tab=hub')); ?>">Manage <?php echo wp_kses(self::icon('chevron-right', 13), WPMM_Kses::allowed()); ?></a>
            </div>
            <?php if (empty($sites)): ?>
                <p class="wpmm2-text-secondary">No sites connected yet.</p>
            <?php else: ?>
            <table class="wpmm2-table">
                <thead><tr><th>Site</th><th>Status</th><th>Last Scan</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($sites as $s): ?>
                    <tr>
                        <td><?php echo esc_html($s['site_name']); ?></td>
                        <td><span class="wpmm2-pill is-<?php echo $s['status'] === 'active' ? 'success' : 'danger'; ?>"><?php echo esc_html(ucfirst($s['status'])); ?></span></td>
                        <td class="wpmm2-text-muted-sm"><?php echo esc_html($s['last_scan_at'] ?: 'Never'); ?></td>
                        <td><a class="wpmm2-btn" class="wpmm2-btn-sm" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-site-detail&site_id=' . (int) $s['id'])); ?>">View Details</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

protected static function render_activity_log_view() {
        $log = class_exists('WPMM_Activity_Log') ? WPMM_Activity_Log::get_recent(25) : [];
        $wpmm_chain_result = isset($_GET['verify_chain']) && class_exists('WPMM_Activity_Log') ? WPMM_Activity_Log::verify_chain_integrity() : null;
        ?>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title wpmm-s-3390deb">
                <span><?php echo wp_kses(self::icon('shield-check', 18), WPMM_Kses::allowed()); ?> Tamper-Evident Log Chain</span>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=activity-log&verify_chain=1')); ?>" class="wpmm2-btn wpmm2-btn-sm">Verify Integrity</a>
            </div>
            <?php if ($wpmm_chain_result === null): ?>
                <p class="wpmm2-text-secondary">Every log entry's hash incorporates the previous entry's hash - if any row is ever directly edited or deleted at the database level, the chain breaks at that exact point and becomes provably detectable.</p>
            <?php elseif ($wpmm_chain_result['intact']): ?>
                <p class="wpmm2-text-secondary">Verified: all <?php echo (int) $wpmm_chain_result['checked']; ?> hashed entries are intact<?php echo $wpmm_chain_result['skipped_legacy'] ? ' (' . (int) $wpmm_chain_result['skipped_legacy'] . ' pre-existing entry/entries could not be verified, but are not evidence of tampering)' : ''; ?>.</p>
            <?php else: ?>
                <p class="wpmm2-text-secondary"><strong>Tampering detected</strong> - the chain breaks at log entry #<?php echo (int) $wpmm_chain_result['broken_at_id']; ?>.</p>
            <?php endif; ?>
        </div>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('activity', 18), WPMM_Kses::allowed()); ?> Activity Log</div>
            <?php if (empty($log)): ?>
                <p class="wpmm2-text-secondary">No activity recorded yet.</p>
            <?php else: foreach ($log as $a): ?>
                <div class="wpmm2-feed-item">
                    <span class="wpmm2-feed-dot is-success"><?php echo wp_kses(self::icon('check-circle-2', 12), WPMM_Kses::allowed()); ?></span>
                    <span class="wpmm2-feed-text"><?php echo esc_html(ucwords(str_replace('_', ' ', $a['action']))); ?> <span class="wpmm2-text-muted-sm">— <?php echo esc_html(wp_trim_words($a['details'] ?? '', 10)); ?></span></span>
                    <span class="wpmm2-feed-time"><?php echo esc_html($a['created_at']); ?></span>
                </div>
            <?php endforeach; endif; ?>
        </div>
        <?php
    }

protected static function render_backups_view() {

self::render_embedded_legacy_page(['WPMM_Admin', 'render_backups']);
    }

protected static function render_license_view() {
        $summary = class_exists('WPMM_License') ? WPMM_License::get_status_summary() : ['licensed' => false, 'status' => 'not_activated'];
        $days_left = null;
        if (!empty($summary['trial_ends_at'])) {
            $days_left = (int) ceil(((int) $summary['trial_ends_at'] - time()) / DAY_IN_SECONDS);
        }
        $plan = ucfirst((string) ($summary['plan'] ?? 'none'));
        $ago = function ($t) { return $t ? human_time_diff((int) $t, time()) . ' ago' : 'never'; };
        ?>

        <?php if (isset($_GET['wpmm_license_deactivated'])): ?><div class="notice notice-success"><p>License deactivated on this site.</p></div><?php endif; ?>
        <?php if (!empty($summary['licensed']) && isset($_GET['wpmm_license_refreshed'])): ?>
            <div class="notice notice-success wpmm-s-2280133"><p><?php echo !empty($_GET['wpmm_plan_changed']) ? 'Your plan was updated to ' . esc_html(ucfirst(sanitize_key($_GET['wpmm_plan_changed']))) . '.' : 'License refreshed - your plan is up to date.'; ?></p></div>
        <?php endif; ?>

        <div class="wpmm-lic-hero">
            <div class="wpmm-lic-top">
                <div>
                    <div class="wpmm-lic-eyebrow">Your activation</div>
                    <div class="wpmm-lic-plan"><?php echo esc_html($summary['licensed'] ? $plan . ' plan' : 'Not active'); ?></div>
                    <span class="wpmm-lic-state <?php echo $summary['licensed'] ? 'on' : 'off'; ?>"><i></i><?php echo $summary['licensed'] ? 'Cloud protection connected' : 'Cloud protection not connected'; ?></span>
                </div>
                <div class="wpmm-lic-actions">
                    <?php if ($summary['licensed']): ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <?php wp_nonce_field('wpmm_license_refresh'); ?>
                            <input type="hidden" name="action" value="wpmm_license_refresh">
                            <button type="submit" class="wpmm2-btn is-primary">Refresh activation now</button>
                        </form>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <?php wp_nonce_field('wpmm_license_deactivate'); ?>
                            <input type="hidden" name="action" value="wpmm_license_deactivate">
                            <button type="submit" class="wpmm2-btn" onclick="return confirm('Deactivate this license on this site? Protection will stop until you activate again.');">Deactivate</button>
                        </form>
                    <?php else: ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-license')); ?>" class="wpmm2-btn is-primary">Activate now</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($summary['licensed']): ?>
                <div class="wpmm-lic-facts">
                    <div class="wpmm-lic-fact"><span>Status</span><b><?php echo esc_html(ucfirst((string) $summary['status'])); ?></b></div>
                    <div class="wpmm-lic-fact"><span>This site</span><b><?php echo esc_html(preg_replace('#^https?://#', '', untrailingslashit((string) ($summary['site_url'] ?? '')))); ?></b></div>
                    <div class="wpmm-lic-fact"><span>Activation key</span><b class="wpmm-s-6ccd80c"><?php echo esc_html($summary['key_masked'] ?? ''); ?></b></div>
                    <div class="wpmm-lic-fact"><span>Last verified</span><b><?php echo esc_html($ago($summary['last_checked'] ?? 0)); ?></b></div>
                    <?php if ($days_left !== null): ?>
                        <div class="wpmm-lic-fact"><span>Trial</span><b style="color:<?php echo $days_left <= 3 ? '#FF9AA5' : '#fff'; ?>;"><?php echo $days_left > 0 ? esc_html($days_left) . ' day(s) left' : 'Trial ended'; ?></b></div>
                    <?php endif; ?>
                </div>
                <div class="wpmm-lic-trust">
                    <span><?php echo !empty($summary['signed']) ? '<em>&#10003;</em> Signed by our activation server and verified on this site' : 'Verified with our activation server'; ?></span>
                    <span><em>&#10003;</em> Re-checked automatically every 12 hours</span>
                </div>
            <?php else: ?>
                <p class="wpmm-s-27cc03d">Cloud updates are paused until a license or trial is active.</p>
            <?php endif; ?>
        </div>

        <div class="wpmm2-card">
            <div class="wpmm2-card-title wpmm-s-1386d50"><?php echo wp_kses(self::icon('check-circle-2', 18), WPMM_Kses::allowed()); ?> What this activation does</div>
            <div class="wpmm2-text-secondary wpmm-s-92f5c2b">The activation connects this site to the Silent Threads cloud service for malware signatures, firewall rules and threat-intelligence feeds. All of this plugin's protection - scanning, firewall, brute-force protection, two-factor authentication, hardening, backups and monitoring - is included and fully functional.</div>
        </div>
        <?php
    }

protected static function render_pro_view() {
        $has_pro = class_exists('WPMM_Plans') && WPMM_Plans::pro_loaded();
        $url = class_exists('WPMM_Plans') ? WPMM_Plans::pricing_url() : 'https://silenthreads.com/pricing';
        ?>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('rocket', 18), WPMM_Kses::allowed()); ?> Silent Threads Pro</div>
            <?php if ($has_pro): ?>
                <div class="wpmm2-text-secondary wpmm-s-92f5c2b">The Pro add-on is active on this site. Thank you for supporting Silent Threads. Your plan's features are enabled automatically.</div>
            <?php else: ?>
                <div class="wpmm2-text-secondary wpmm-s-92f5c2b">This plugin is free and fully functional on its own. If you want more, the optional Pro add-on (installed from our website) adds the features below.</div>
                <p style="margin:14px 0;"><a class="wpmm2-btn is-primary" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener"><?php echo wp_kses(self::icon('external-link', 15), WPMM_Kses::allowed()); ?> View plans &amp; pricing</a></p>
            <?php endif; ?>
        </div>
        <?php if (!$has_pro && class_exists('WPMM_Plans')): ?>
        <div class="wpmm2-grid wpmm2-grid-3" style="margin-top:4px;">
            <?php foreach (WPMM_Plans::pro_feature_groups() as $plan => $features): ?>
            <div class="wpmm2-card">
                <div class="wpmm2-card-title"><?php echo esc_html($plan); ?></div>
                <ul class="wpmm-s-pro-list" style="margin:8px 0 0;padding-left:18px;line-height:1.7;">
                    <?php foreach ($features as $f): ?><li><?php echo esc_html($f); ?></li><?php endforeach; ?>
                </ul>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="wpmm2-text-muted-sm" style="margin-top:12px;">Already bought a plan? Download the Pro add-on from your account, then upload it under Plugins &gt; Add New &gt; Upload Plugin. Your activation key is used automatically.</p>
        <?php endif; ?>
        <?php
    }

protected static function render_documentation_view() {
        $sections = [
            'getting-started' => 'Getting Started',
            'plans'           => 'Plans & Features',
            'scanning'        => 'Scanning',
            'findings'        => 'Managing Findings',
            'firewall'        => 'Firewall & WAF',
            'login-security'  => 'Login Security',
            'hardening'       => 'Hardening Center',
            'alerts'          => 'Email Alerts',
            'support'         => 'Support & Notifications',
            'updates'         => 'Updates & License',
            'privacy'         => 'What We Send',
            'troubleshooting' => 'Troubleshooting',
        ];
        $doc = function ($id, $title, $html) { echo wp_kses('<div class="wpmm2-card" id="' . esc_attr($id) . '"><h2 class="wpmm-s-53896af">' . esc_html($title) . '</h2>' . $html . '</div>', WPMM_Kses::allowed()); };
        ?>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo wp_kses(self::icon('file-text', 18), WPMM_Kses::allowed()); ?> Documentation</div>
            <div class="wpmm2-card-desc">How Silent Threads Security works.</div>
            <div class="wpmm-s-7f50688">
                <?php foreach ($sections as $anchor => $label): ?>
                    <a href="#<?php echo esc_attr($anchor); ?>" style="padding:6px 14px; background:var(--wpmm2-bg); border-radius:20px; font-size:12.5px; color:var(--wpmm2-text); text-decoration:none;"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        $doc('getting-started', 'Getting Started',
            '<p>After activating the plugin, a popup asks how you want to continue. Choose <strong>I already have an activation key</strong> to paste your key, or <strong>I just installed it</strong> to pick a plan on our website - your activation key arrives by email with a link that brings you straight back here (you confirm with one click). Scanning and the firewall run from the start; activating connects the site to cloud protection (malware signature and firewall rule updates).</p>'
            . '<p>Once activated, the <strong>Setup Wizard</strong> walks you through the recommended settings. Then run a <strong>Standard</strong> scan once so every scanner has a baseline.</p>');

        $doc('whats-included', 'What\'s Included',
            '<p>This plugin is free and fully functional: the malware scanner (Quick and Standard), the web application firewall, core file integrity checks, the vulnerability scanner, database, configuration, attack-surface and persistence scanners, login protection with two-factor authentication, the Hardening Center, activity log, backups and automatic monitoring are all included.</p>'
            . '<p>A few advanced tools - such as deep and custom scans, the secret and card-skimmer scanners and the multi-site hub - are provided by a separate add-on from our website. When the add-on is installed, those screens turn on automatically.</p>');

        $doc('scanning', 'Scanning',
            '<p><strong>Quick</strong> checks the uploads folder and recently changed files for malware only - fastest, but it does not refresh the other scanner tabs. <strong>Standard</strong> scans every file in wp-content and runs every other scanner. <strong>Deep</strong> and <strong>Custom</strong> scans are provided by the add-on when it is installed.</p>'
            . '<p><strong>Scan Everything</strong> on the Overview runs each scanner one after another, so it never times out on shared hosting. Scheduled scans run automatically in the background.</p>');

        $doc('findings', 'Managing Findings',
            '<p>Each finding shows the file, why it was flagged and how confident the detection is. You can <strong>quarantine</strong> a file (moved out of reach and kept for restore), <strong>repair</strong> a modified WordPress core file from the official copy, or <strong>mark it safe</strong> if it is a false positive. Quarantined files can be restored at any time.</p>');

        $doc('firewall', 'Firewall & WAF',
            '<p>The firewall blocks malicious requests before WordPress loads, using 356 context-aware rules (SQL injection, XSS, file inclusion, remote code execution, CSRF and WordPress-specific exploits), plus brute-force lockouts, IP blocking and rate limiting. Every match is listed under <em>Recent WAF Events</em>. Pro adds country blocking, the rules manager, outbound connection monitoring, progressive response, the community blocklist and the rule sandbox.</p>');

        $doc('login-security', 'Login Security',
            '<p><strong>Every plan:</strong> two-factor authentication, strong password policy, blocking of auto-generated usernames, login activity and active sessions. <strong>Basic:</strong> custom login URL and login reCAPTCHA. <strong>Pro:</strong> also bot login detection, registration abuse prevention and a new-user approval queue. <strong>Agency:</strong> new-device/location login approval, session fingerprinting, active session monitoring, automatic suspension of rogue admin accounts and step-up verification for high-risk actions.</p>'
            . '<p>If a plan changes, features outside the new plan switch off safely - for example a custom login URL reverts to the normal wp-login.php, so you are never locked out.</p>');

        $doc('hardening', 'Hardening Center',
            '<p>One-click fixes for common weak spots. Some rules write to <code>.htaccess</code>, which only Apache-compatible servers read; on Nginx the plugin tells you instead of pretending the rule worked. Version-revealing files (readme.html, license.txt) are removed and removed again after every WordPress update, and the debug log is moved to a private, randomly named file.</p>');

        $doc('alerts', 'Email Alerts',
            '<p><strong>Free:</strong> one weekly security digest with every attack, file and scan event. <strong>Basic, Pro and Agency:</strong> a digest every 2 days by default - change the schedule, send it on demand, or switch the digest off to receive every alert immediately. A new administrator account is always emailed immediately on every plan. Repeated events are grouped with a count instead of being listed again.</p>'
            . '<p>Emails are sent through your site\'s mail setup. If they do not arrive, install an SMTP plugin - the plugin shows a warning whenever an email fails to send.</p>');

        $doc('support', 'Support & Notifications',
            '<p><strong>Pro</strong> can open and reply to support tickets from the Support tab. <strong>Agency</strong> also gets live chat with our team. The bell icon at the top shows new ticket replies and chat messages, plus recent high-severity security events.</p>');

        $doc('updates', 'Updates & License',
            '<p>Activated sites receive updates through the normal WordPress <em>Update available</em> notice. Every update package is verified against its checksum and our release signature before installation - a modified package is refused. After changing your plan on our website, click <strong>Refresh activation now</strong> on the License tab to apply it immediately (otherwise it updates within 12 hours).</p>');

        $doc('privacy', 'What We Send',
            '<p>To verify your activation, the plugin sends your activation key, your site address, and the plugin, WordPress and PHP versions to our activation server over HTTPS. Support tickets and chat messages are sent when you write them. To show attack locations and check attacker reputation, the plugin may send the IP addresses of requests it identifies as attacks to our server for a country lookup; these are not stored. If you turn on "Help protect other sites", the IP addresses this site blocks are shared with the network (you can turn this off any time). The plugin never sends your posts, files, passwords, or your visitors&#8217; personal data or page content.</p>');

        $doc('troubleshooting', 'Troubleshooting',
            '<p><strong>"Could not reach the activation server"</strong> - your host is blocking outgoing connections; ask them to allow HTTPS requests to our activation server.<br>'
            . '<strong>Emails not arriving</strong> - install and test an SMTP plugin.<br>'
            . '<strong>A hardening fix says Nginx</strong> - add the equivalent rule to your Nginx configuration, or ask your host.<br>'
            . '<strong>Plan or features look wrong</strong> - open the License tab and click Refresh activation now.<br>'
            . '<strong>Scans stop part-way on shared hosting</strong> - use Scan Everything or Standard/Deep from the Overview, which run step by step.</p>');
    }

}
