<?php
if (!defined('ABSPATH')) exit;

class WPMM_Wizard {

    const OPTION_PROGRESS = 'wpmm_onboarding_progress';

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_hidden_page']);
        add_action('admin_init', [__CLASS__, 'maybe_redirect_to_wizard']);
        add_action('admin_init', [__CLASS__, 'maybe_render_wizard_page']);
        add_action('wp_ajax_wpmm_wizard_save_step', [__CLASS__, 'ajax_save_step']);
        add_action('wp_ajax_wpmm_wizard_skip', [__CLASS__, 'ajax_skip_wizard']);
        add_action('admin_notices', [__CLASS__, 'render_reminder_banner']);
        add_action('wp_ajax_wpmm_wizard_dismiss_banner', [__CLASS__, 'ajax_dismiss_banner']);
    }

public static function register_hidden_page() {
        add_submenu_page('', 
            'Setup Wizard',
            'Setup Wizard',
            'manage_options',
            'wpmm-setup-wizard',
            '__return_null'
        );
    }

public static function get_steps() {
        $steps = [
            [
                'slug'    => 'welcome',
                'title'   => 'Welcome',
                'render'  => ['WPMM_Wizard_Steps', 'render_welcome'],
            ],
            [
                'slug'    => 'baseline',
                'title'   => 'Site Check',
                'render'  => ['WPMM_Wizard_Steps', 'render_baseline'],
            ],
            [
                'slug'    => 'schedule',
                'title'   => 'Scan Schedule',
                'render'  => ['WPMM_Wizard_Steps', 'render_schedule'],
            ],
            [
                'slug'    => 'hardening',
                'title'   => 'Hardening',
                'render'  => ['WPMM_Wizard_Steps', 'render_hardening'],
            ],
            [
                'slug'    => 'alerts',
                'title'   => 'Alerts',
                'render'  => ['WPMM_Wizard_Steps', 'render_alerts'],
            ],
            [
                'slug'    => '2fa',
                'title'   => 'Secure Your Account',
                'render'  => ['WPMM_Wizard_Steps', 'render_2fa'],
            ],
            [
                'slug'    => 'first-scan',
                'title'   => 'First Scan',
                'render'  => ['WPMM_Wizard_Steps', 'render_first_scan'],
            ],
            [
                'slug'    => 'complete',
                'title'   => 'Done',
                'render'  => ['WPMM_Wizard_Steps', 'render_complete'],
            ],
        ];

return apply_filters('wpmm_wizard_steps', $steps);
    }

    public static function get_step($slug) {
        foreach (self::get_steps() as $step) {
            if ($step['slug'] === $slug) return $step;
        }
        return null;
    }

    public static function get_progress() {
        $default = ['completed_steps' => [], 'current_step' => '', 'dismissed' => false, 'started_at' => null];
        $progress = get_option(self::OPTION_PROGRESS, $default);
        return wp_parse_args(is_array($progress) ? $progress : [], $default);
    }

    public static function is_complete() {
        $progress = self::get_progress();
        $steps = self::get_steps();
        $last_slug = end($steps)['slug'];
        return in_array($last_slug, $progress['completed_steps'], true);
    }

    public static function mark_step_complete($slug) {
        $progress = self::get_progress();
        if (!in_array($slug, $progress['completed_steps'], true)) {
            $progress['completed_steps'][] = $slug;
        }
        if (!$progress['started_at']) {
            $progress['started_at'] = current_time('mysql', true);
        }
        update_option(self::OPTION_PROGRESS, $progress);
    }

    protected static function set_current_step($slug) {
        $progress = self::get_progress();
        $progress['current_step'] = $slug;
        update_option(self::OPTION_PROGRESS, $progress);
    }

public static function get_next_incomplete_step() {
        $progress = self::get_progress();
        foreach (self::get_steps() as $step) {
            if (!in_array($step['slug'], $progress['completed_steps'], true)) {
                return $step['slug'];
            }
        }
        return null; 
    }

public static function schedule_first_activation_redirect() {

if (get_option(self::OPTION_PROGRESS) === false) {
            set_transient('wpmm_wizard_redirect_pending', 1, MINUTE_IN_SECONDS * 5);
        }
    }

    public static function maybe_redirect_to_wizard() {
        if (!get_transient('wpmm_wizard_redirect_pending')) return;
        delete_transient('wpmm_wizard_redirect_pending');

        if (!current_user_can('manage_options')) return;
        if (wp_doing_ajax() || defined('DOING_CRON')) return;

        wp_safe_redirect(admin_url('admin.php?page=wpmm-setup-wizard'));
        exit;
    }

public static function maybe_render_wizard_page() {
        if (!isset($_GET['page']) || $_GET['page'] !== 'wpmm-setup-wizard') return;
        if (!current_user_can('manage_options')) wp_die('You do not have permission to access this page.');

        $requested_step = isset($_GET['step']) ? sanitize_key($_GET['step']) : '';
        $step_slug = $requested_step && self::get_step($requested_step)
            ? $requested_step
            : (self::get_next_incomplete_step() ?: 'complete');

        self::set_current_step($step_slug);
        self::render_wizard_shell($step_slug);
        exit;
    }

    protected static function render_wizard_shell($current_slug) {
        $steps = self::get_steps();
        $progress = self::get_progress();
        $current_step = self::get_step($current_slug);
        $current_index = array_search($current_slug, array_column($steps, 'slug'), true);
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Setup Wizard &lsaquo; Silent Threads Security</title>
            <?php
            // Register with NO cross-dependencies (a missing dep previously stopped wizard.css
            // from printing on this standalone page), then print them in order.
            wp_register_style('wpmm-brand-tokens', WPMM_PLUGIN_URL . 'assets/brand-tokens.css', [], WPMM_VERSION);
            wp_register_style('wpmm-wizard', WPMM_PLUGIN_URL . 'assets/wizard.css', [], WPMM_VERSION);
            // The security-console skin goes last so the wizard matches the dashboard.
            wp_register_style('wpmm-st-console', WPMM_PLUGIN_URL . 'assets/st-console.css', [], WPMM_VERSION);
            wp_print_styles(['common', 'wpmm-brand-tokens', 'wpmm-wizard', 'wpmm-st-console']);
            ?>
        </head>
        <body class="wpmm-wizard-body">
            <div class="wpmm-wizard-shell">
                <header class="wpmm-wizard-header">
                    <div class="wpmm-wizard-logo"><img src="<?php echo esc_url(WPMM_PLUGIN_URL . 'assets/brand/icon.png'); ?>" alt="" width="30" height="30"> Silent Threads Security</div>
                    <a href="#" id="wpmm-wizard-skip-link" class="wpmm-wizard-skip">Skip setup, I'll do it myself</a>
                </header>

                <div class="wpmm-wizard-progress">
                    <?php foreach ($steps as $i => $step): ?>
                        <div class="wpmm-wizard-progress-step <?php
                            echo $i < $current_index ? 'is-complete' : ($i === $current_index ? 'is-current' : '');
                        ?>">
                            <div class="wpmm-wizard-progress-dot"><?php echo esc_html($i < $current_index ? '&#10003;' : ($i + 1)); ?></div>
                            <div class="wpmm-wizard-progress-label"><?php echo esc_html($step['title']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <main class="wpmm-wizard-content" id="wpmm-wizard-content" data-step="<?php echo esc_attr($current_slug); ?>">
                    <?php call_user_func($current_step['render'], $progress); ?>
                </main>
            </div>

            <?php
            $next_step = $steps[$current_index + 1]['slug'] ?? null;
            wp_register_script('wpmm-wizard', WPMM_PLUGIN_URL . 'assets/wizard.js', [], WPMM_VERSION, true);
            wp_localize_script('wpmm-wizard', 'wpmmWizard', [
                'ajaxUrl'      => admin_url('admin-ajax.php'),
                'saveNonce'    => wp_create_nonce('wpmm_wizard_save_step'),
                'skipNonce'    => wp_create_nonce('wpmm_wizard_skip'),
                'currentStep'  => $current_slug,
                'nextStepUrl'  => $next_step ? admin_url('admin.php?page=wpmm-setup-wizard&step=' . $next_step) : admin_url('admin.php?page=wpmm-dashboard'),
                'dashboardUrl' => admin_url('admin.php?page=wpmm-dashboard'),
            ]);
            wp_print_scripts(['wpmm-wizard']);
            // Each step queues its own script with WPMM_Assets::js() (Apply Selected, Send Test Alert,
            // the first-scan runner). This standalone page has no admin footer to print them, so print
            // them here, after wizard.js (they call wpmmWizardPost when clicked).
            if (class_exists('WPMM_Assets') && wp_script_is(WPMM_Assets::HANDLE, 'registered')) {
                wp_print_scripts([WPMM_Assets::HANDLE]);
            }
            ?>
        </body>
        </html>
        <?php
    }

public static function ajax_save_step() {
        check_ajax_referer('wpmm_wizard_save_step', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('forbidden', 403);

        $slug = isset($_POST['step']) ? sanitize_key($_POST['step']) : '';
        $step = self::get_step($slug);
        if (!$step) wp_send_json_error('unknown_step', 400);

if (class_exists('WPMM_Wizard_Steps') && method_exists('WPMM_Wizard_Steps', 'save_' . str_replace('-', '_', $slug))) {
            $result = call_user_func(['WPMM_Wizard_Steps', 'save_' . str_replace('-', '_', $slug)], $_POST);
            if (is_wp_error($result)) {
                wp_send_json_error($result->get_error_message(), 400);
            }
        }

        self::mark_step_complete($slug);
        // A step may return details for the page (the hardening step returns each fix's outcome).
        $extra = (isset($result) && is_array($result)) ? $result : [];
        wp_send_json_success(array_merge($extra, ['step' => $slug, 'completed' => true]));
    }

    public static function ajax_skip_wizard() {
        check_ajax_referer('wpmm_wizard_skip', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('forbidden', 403);

$progress = self::get_progress();
        update_option(self::OPTION_PROGRESS, $progress);
        wp_send_json_success(['redirect' => admin_url('admin.php?page=wpmm-dashboard')]);
    }

    public static function ajax_dismiss_banner() {
        check_ajax_referer('wpmm_wizard_dismiss_banner', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('forbidden', 403);

        $progress = self::get_progress();
        $progress['dismissed'] = true;
        update_option(self::OPTION_PROGRESS, $progress);
        wp_send_json_success();
    }

public static function render_reminder_banner() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'wpmm-dashboard') === false) return;
        if (!current_user_can('manage_options')) return;
        if (self::is_complete()) return;

        $progress = self::get_progress();
        if ($progress['dismissed']) return;
        if ($progress['started_at'] === null) return; 

        $steps = self::get_steps();
        $remaining = count($steps) - count($progress['completed_steps']);
        if ($remaining <= 0) return;
        ?>
        <div class="notice notice-warning wpmm-wizard-reminder-banner" style="display:flex; align-items:center; justify-content:space-between; padding:12px 16px;">
            <p style="margin:0;">
                <strong>Finish setting up Silent Threads Security</strong> &mdash;
                <span><?php echo (int) $remaining; ?> step<?php echo $remaining === 1 ? '' : 's'; ?> remaining.</span>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-setup-wizard')); ?>" style="color:#B58A45; font-weight:600;">Continue setup &rarr;</a>
            </p>
            <button type="button" class="notice-dismiss wpmm-wizard-dismiss-banner" style="position:static;">
                <span class="screen-reader-text">Dismiss</span>
            </button>
        </div>
        <?php ob_start(); ?>
        document.addEventListener('DOMContentLoaded', function() {
            var btn = document.querySelector('.wpmm-wizard-dismiss-banner');
            if (!btn) return;
            btn.addEventListener('click', function() {
                var data = new URLSearchParams();
                data.append('action', 'wpmm_wizard_dismiss_banner');
                data.append('nonce', <?php echo wp_json_encode(wp_create_nonce('wpmm_wizard_dismiss_banner')); ?>);
                fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: data });
                btn.closest('.wpmm-wizard-reminder-banner').remove();
            });
        });
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }
}
