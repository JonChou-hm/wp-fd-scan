<?php
if (!defined('ABSPATH')) exit;

class WPMM_License_Admin {

    public static function init() {
        add_action('admin_post_wpmm_license_request_code', [__CLASS__, 'handle_request_code']);
        add_action('admin_post_wpmm_license_verify_code', [__CLASS__, 'handle_verify_code']);
        add_action('admin_post_wpmm_license_activate', [__CLASS__, 'handle_activate']);
        add_action('admin_post_wpmm_license_deactivate', [__CLASS__, 'handle_deactivate']);
        add_action('admin_post_wpmm_license_refresh', [__CLASS__, 'handle_refresh']);
        add_action('admin_menu', [__CLASS__, 'register_menu'], 20);
        add_action('admin_init', [__CLASS__, 'maybe_redirect_to_welcome']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets_unlicensed'], 20);
    }

    // Before a license is active WPMM_Admin is not started, so its stylesheets (including
    // the activation popup's) would never load. Load the same set for our screens.
    public static function enqueue_assets_unlicensed($hook) {
        if (has_action('admin_enqueue_scripts', ['WPMM_Admin', 'enqueue_assets'])) return;
        if (class_exists('WPMM_Admin')) WPMM_Admin::enqueue_assets($hook);
    }

    const OPTION_ONBOARDED = 'wpmm_onboarding_completed';

    protected static function kept_key_name() {
        return 'wpmm_lm_key_' . get_current_user_id();
    }

    public static function schedule_welcome() {
        if (class_exists('WPMM_License') && WPMM_License::is_valid()) return;
        set_transient('wpmm_license_welcome_pending', 1, 5 * MINUTE_IN_SECONDS);
    }

    public static function maybe_redirect_to_welcome() {
        if (!get_transient('wpmm_license_welcome_pending')) return;
        if (wp_doing_ajax() || is_network_admin() || isset($_GET['activate-multi'])) return;
        if ((isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'GET') !== 'GET') return;
        if (basename(isset($_SERVER['SCRIPT_NAME']) ? esc_url_raw(wp_unslash($_SERVER['SCRIPT_NAME'])) : '') === 'admin-post.php') return;
        if (!current_user_can('manage_options')) return;

        delete_transient('wpmm_license_welcome_pending');
        if (class_exists('WPMM_License') && WPMM_License::is_valid()) return;
        if ((isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '') === 'wpmm-license') return;

        wp_safe_redirect(admin_url('admin.php?page=wpmm-license&wpmm_welcome=1'));
        exit;
    }

    public static function register_menu() {
        // The plugin now has a single top-level menu (registered by WPMM_Admin). This page is
        // a hidden submenu so the wpmm-license address keeps working (welcome screen, license
        // emails, the checkout return link) without creating a second "Silent Threads" item.
        $hook = add_submenu_page('', 'Activation', 'Activation', 'manage_options', 'wpmm-license', [__CLASS__, 'render_page']);
        if ($hook && class_exists('WPMM_License') && WPMM_License::is_valid()) {
            add_action('load-' . $hook, [__CLASS__, 'redirect_licensed_to_dashboard']);
        }
    }

    public static function redirect_licensed_to_dashboard() {
        // Messages that only this page shows (a newly issued key, an error) stay here.
        foreach (['wpmm_license_key', 'wpmm_license_error', 'wpmm_license_code_sent', 'wpmm_key', 'wpmm_license_done'] as $arg) {
            if (isset($_GET[$arg])) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which page to show.
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-dashboard&view=license'));
        exit;
    }

    public static function handle_request_code() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_license_request_code');

        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $result = WPMM_License::request_activation_code($email);

        $redirect_args = is_wp_error($result)
            ? ['wpmm_license_error' => rawurlencode($result->get_error_message()), 'wpmm_license_step' => 'email']
            : ['wpmm_license_code_sent' => 1];

        wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php?page=wpmm-license')));
        exit;
    }

    public static function handle_verify_code() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_license_verify_code');

        $code = sanitize_text_field(wp_unslash($_POST['code'] ?? ''));
        $result = WPMM_License::verify_activation_code($code);

        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg(['wpmm_license_error' => rawurlencode($result->get_error_message()), 'wpmm_license_step' => 'code'], admin_url('admin.php?page=wpmm-license')));
            exit;
        }

        wp_safe_redirect(add_query_arg(['wpmm_license_key' => rawurlencode($result)], admin_url('admin.php?page=wpmm-license')));
        exit;
    }

    public static function handle_activate() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_license_activate');

        $license_key = sanitize_text_field(wp_unslash($_POST['license_key'] ?? ''));
        $result = WPMM_License::activate($license_key);

        if (is_wp_error($result)) {
            // Keep what was typed so a failed attempt never loses the key: stored for this admin only, for
            // 10 minutes, server-side (never in the URL), and cleared as soon as it is shown again.
            if ($license_key !== '') set_transient(self::kept_key_name(), $license_key, 10 * MINUTE_IN_SECONDS);
            wp_safe_redirect(add_query_arg(['wpmm_license_error' => rawurlencode($result->get_error_message())], admin_url('admin.php?page=wpmm-license')));
            exit;
        }
        delete_transient(self::kept_key_name());
        update_option(self::OPTION_ONBOARDED, ['version' => defined('WPMM_VERSION') ? WPMM_VERSION : '', 'at' => time()], false);
        wp_safe_redirect(admin_url('admin.php?page=wpmm-license&wpmm_license_done=1'));
        exit;
    }

public static function handle_refresh() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_license_refresh');
        $before = '';
        WPMM_License::revalidate();
        if (class_exists('WPMM_Pro_Updater')) WPMM_Pro_Updater::flush();
        $after = '';
        wp_safe_redirect(add_query_arg(['view' => 'license', 'wpmm_license_refreshed' => rawurlencode($after ?: 'none'), 'wpmm_plan_changed' => $before !== $after ? 1 : 0], admin_url('admin.php?page=wpmm-dashboard')));
        exit;
    }

        public static function handle_deactivate() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_license_deactivate');
        WPMM_License::deactivate();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-license'));
        exit;
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) return;

        $incoming_key = '';
        if (isset($_GET['wpmm_key'])) {
            $candidate = rawurldecode((string) sanitize_text_field(wp_unslash($_GET['wpmm_key'])));
            if (preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $candidate)) $incoming_key = $candidate;
        }
        $error = isset($_GET['wpmm_license_error']) ? rawurldecode((string) sanitize_text_field(wp_unslash($_GET['wpmm_license_error']))) : '';
        $pricing_url = class_exists('WPMM_License') ? WPMM_License::pricing_url() : '';
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- these only choose which popup step to show.
        $free_key = '';
        if (isset($_GET['wpmm_license_key'])) {
            $candidate = rawurldecode(sanitize_text_field(wp_unslash($_GET['wpmm_license_key'])));
            if (preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $candidate)) $free_key = $candidate;
        }
        $step = isset($_GET['wpmm_license_step']) ? sanitize_key(wp_unslash($_GET['wpmm_license_step'])) : '';
        $code_sent = isset($_GET['wpmm_license_code_sent']);
        $done = isset($_GET['wpmm_license_done']) && class_exists('WPMM_License') && WPMM_License::is_valid();
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $kept_key = '';
        if ($error !== '') {
            $kept = get_transient(self::kept_key_name());
            if (is_string($kept) && preg_match('/^[A-Za-z0-9_\-]{1,128}$/', $kept)) $kept_key = $kept;
            delete_transient(self::kept_key_name());
        }
        $site_origin = class_exists('WPMM_License') && method_exists('WPMM_License', 'site_origin') ? WPMM_License::site_origin() : '';
        $privacy_screen = admin_url('admin.php?page=wpmm-privacy');
        if ($done)                                             $open_state = 'done';
        elseif ($incoming_key !== '')                          $open_state = 'confirm';
        elseif ($free_key !== '')                              $open_state = 'ready';
        elseif ($code_sent || ($error !== '' && $step === 'code')) $open_state = 'code';
        elseif ($error !== '' && $step === 'email')            $open_state = 'email';
        elseif ($error !== '')                                 $open_state = 'key';
        else                                                   $open_state = 'choose';
        $action_url = admin_url('admin-post.php');
        ?>

        <div id="wpmm-license-modal" role="dialog" aria-modal="true" aria-labelledby="wpmm-lm-title" data-open="<?php echo esc_attr($open_state); ?>">
            <div class="wpmm-lm-card">
                <button type="button" class="wpmm-lm-close" id="wpmm-lm-close" aria-label="Close">&times;</button>

                <div data-panel="choose">
                    <h2 id="wpmm-lm-title">Activate Silent Threads Security</h2>
                    <p class="wpmm-lm-sub">The basic firewall and login protection already run. Activating a license (the Free plan costs nothing, covers one website and never expires) turns on malware scanning, the full firewall rule set and signed security updates.</p>
                    <button type="button" class="wpmm-lm-choice" data-goto="key">
                        <strong>I already have an activation key</strong>
                        <span>Paste it in and activate on this site.</span>
                    </button>
                    <?php if ($pricing_url !== ''): ?>
                        <a class="wpmm-lm-choice" id="wpmm-lm-new" href="<?php echo esc_url($pricing_url); ?>">
                            <strong>Get a license</strong>
                            <span>Compare the Free, Basic, Pro and Agency plans on silenthreads.com. Your key is emailed to you, and you come straight back here.</span>
                        </a>
                    <?php else: ?>
                        <div class="wpmm-lm-choice" style="opacity:.6;cursor:not-allowed;">
                            <strong>I just installed it &mdash; I'm new</strong>
                            <span>The licensing server address is not securely configured, so the pricing page cannot be opened.</span>
                        </div>
                    <?php endif; ?>
                    <div class="wpmm-lm-foot">Just want the Free plan? <button type="button" class="wpmm-lm-link" data-goto="email">Get a free license with an emailed code</button> &middot; no card needed.</div>
                    <?php self::privacy_note($privacy_screen, $site_origin); ?>
                </div>

                <div data-panel="key" hidden>
                    <h2>Enter your activation key</h2>
                    <p class="wpmm-lm-sub">You'll find it in the email we sent you after choosing a plan.</p>
                    <?php if ($error !== ''): ?><div class="wpmm-lm-error" id="wpmm-lm-key-error" role="alert"><?php echo esc_html($error); ?></div><?php endif; ?>
                    <form method="post" action="<?php echo esc_url($action_url); ?>">
                        <?php wp_nonce_field('wpmm_license_activate'); ?>
                        <input type="hidden" name="action" value="wpmm_license_activate">
                        <label for="wpmm-lm-key-input" class="screen-reader-text">License key</label>
                        <input type="text" name="license_key" id="wpmm-lm-key-input" value="<?php echo esc_attr($kept_key); ?>" placeholder="Paste your license key" autocomplete="off" spellcheck="false" required<?php echo $error !== '' ? ' aria-invalid="true" aria-describedby="wpmm-lm-key-error"' : ''; ?>>
                        <button type="submit" class="wpmm-lm-primary">Activate license</button>
                        <button type="button" class="wpmm-lm-link" data-goto="choose" style="margin-left:12px;">&larr; Back</button>
                    </form>
                    <p class="wpmm-lm-help">No key yet? <button type="button" class="wpmm-lm-link" data-goto="email">Get a free license</button><?php if ($pricing_url !== ''): ?> or <a href="<?php echo esc_url($pricing_url); ?>">see the paid plans</a><?php endif; ?>.</p>
                    <?php self::privacy_note($privacy_screen, $site_origin); ?>
                </div>

                <div data-panel="email" hidden>
                    <h2>Get your free activation key</h2>
                    <p class="wpmm-lm-sub">Enter your email and we'll send you a 6-digit code. The free plan costs nothing and never expires.</p>
                    <?php if ($error !== '' && $open_state === 'email'): ?><div class="wpmm-lm-error"><?php echo esc_html($error); ?></div><?php endif; ?>
                    <form method="post" action="<?php echo esc_url($action_url); ?>">
                        <?php wp_nonce_field('wpmm_license_request_code'); ?>
                        <input type="hidden" name="action" value="wpmm_license_request_code">
                        <input type="email" name="email" id="wpmm-lm-email-input" placeholder="you@example.com" autocomplete="email" required>
                        <button type="submit" class="wpmm-lm-primary">Send code</button>
                        <button type="button" class="wpmm-lm-link" data-goto="choose" style="margin-left:12px;">&larr; Back</button>
                    </form>
                </div>

                <div data-panel="code" hidden>
                    <h2>Enter the code from your email</h2>
                    <p class="wpmm-lm-sub">We sent a 6-digit code to your email. It can take a minute to arrive - check your spam folder too.</p>
                    <?php if ($error !== '' && $open_state === 'code'): ?><div class="wpmm-lm-error"><?php echo esc_html($error); ?></div><?php endif; ?>
                    <form method="post" action="<?php echo esc_url($action_url); ?>">
                        <?php wp_nonce_field('wpmm_license_verify_code'); ?>
                        <input type="hidden" name="action" value="wpmm_license_verify_code">
                        <input type="text" name="code" id="wpmm-lm-code-input" placeholder="123456" inputmode="numeric" autocomplete="one-time-code" required>
                        <button type="submit" class="wpmm-lm-primary">Verify code</button>
                        <button type="button" class="wpmm-lm-link" data-goto="email" style="margin-left:12px;">Send a new code</button>
                    </form>
                </div>

                <div data-panel="ready" hidden>
                    <h2>Your free activation key is ready</h2>
                    <p class="wpmm-lm-sub">We've also emailed this key to you. Activate it to turn protection on.</p>
                    <div class="wpmm-lm-keybox"><?php echo esc_html($free_key); ?></div>
                    <form method="post" action="<?php echo esc_url($action_url); ?>">
                        <?php wp_nonce_field('wpmm_license_activate'); ?>
                        <input type="hidden" name="action" value="wpmm_license_activate">
                        <input type="hidden" name="license_key" value="<?php echo esc_attr($free_key); ?>">
                        <button type="submit" class="wpmm-lm-primary">Activate now</button>
                    </form>
                </div>

                <div data-panel="done" hidden>
                    <?php $s = $done ? self::status_summary() : ['plan' => '', 'site' => '', 'until' => '']; ?>
                    <h2>Protection is on</h2>
                    <p class="wpmm-lm-sub">This website is connected to Silent Threads.</p>
                    <dl class="wpmm-lm-status">
                        <div><dt>Plan</dt><dd><?php echo esc_html($s['plan']); ?></dd></div>
                        <div><dt>Website</dt><dd><?php echo esc_html($s['site']); ?></dd></div>
                        <?php if ($s['until'] !== ''): ?><div><dt>Signed status valid until</dt><dd><?php echo esc_html($s['until']); ?></dd></div><?php endif; ?>
                    </dl>
                    <a class="wpmm-lm-primary" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard')); ?>">Open the security dashboard</a>
                    <a class="wpmm-lm-link" href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard&view=license')); ?>" style="margin-left:12px;">License details</a>
                </div>

                <div data-panel="confirm" hidden>
                    <h2>Activate this key on your site?</h2>
                    <p class="wpmm-lm-sub">An activation key was sent to you from our website. Only continue if you requested it.</p>
                    <div class="wpmm-lm-keybox"><?php echo esc_html($incoming_key); ?></div>
                    <form method="post" action="<?php echo esc_url($action_url); ?>">
                        <?php wp_nonce_field('wpmm_license_activate'); ?>
                        <input type="hidden" name="action" value="wpmm_license_activate">
                        <input type="hidden" name="license_key" value="<?php echo esc_attr($incoming_key); ?>">
                        <button type="submit" class="wpmm-lm-primary">Activate now</button>
                        <button type="button" class="wpmm-lm-link" data-goto="choose" style="margin-left:12px;">Not now</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="wrap" style="max-width:600px;">
            <h1>Activate Silent Threads Security</h1>
            <p>Activate to turn on malware scanning, the full firewall rule set and signed security updates. The Free plan costs nothing. <a href="<?php echo esc_url($privacy_screen); ?>">What is shared with Silent Threads</a>.
                <button type="button" class="button button-primary" id="wpmm-lm-reopen">Open activation options</button></p>

            <?php if ($error !== ''): ?>
                <div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div>
            <?php endif; ?>
        </div>
        <?php ob_start(); ?>
        (function () {
            var modal = document.getElementById('wpmm-license-modal');
            if (!modal) return;
            var panels = modal.querySelectorAll('[data-panel]');
            function show(name) {
                for (var i = 0; i < panels.length; i++) panels[i].hidden = (panels[i].getAttribute('data-panel') !== name);
                var inputs = {key: 'wpmm-lm-key-input', email: 'wpmm-lm-email-input', code: 'wpmm-lm-code-input'};
                var focusTarget = inputs[name] ? document.getElementById(inputs[name]) : modal.querySelector('[data-panel="' + name + '"] button, [data-panel="' + name + '"] a');
                if (focusTarget) setTimeout(function () { focusTarget.focus(); }, 30);
            }
            function close() { modal.hidden = true; }
            modal.addEventListener('click', function (e) {
                var g = e.target.closest ? e.target.closest('[data-goto]') : null;
                if (g) { show(g.getAttribute('data-goto')); return; }
                if (e.target === modal) close();
            });
            document.getElementById('wpmm-lm-close').addEventListener('click', close);
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
            document.getElementById('wpmm-lm-reopen').addEventListener('click', function () { modal.hidden = false; show('choose'); });
            show(modal.getAttribute('data-open') || 'choose');
        })();
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }

    /** Plan and website for the success panel, from the signed license state (nothing is fetched). */
    protected static function status_summary() {
        $plan = class_exists('WPMM_Plans') ? (string) WPMM_Plans::current_plan() : '';
        $labels = ['free' => 'Free', 'basic' => 'Basic', 'pro' => 'Pro', 'agency' => 'Agency', 'trial' => 'Trial', 'complimentary' => 'Complimentary'];
        $state = get_option('wpmm_license_state', []);
        $until = is_array($state) && !empty($state['valid_until']) ? wp_date(get_option('date_format'), (int) $state['valid_until']) : '';
        return ['plan' => $labels[$plan] ?? ($plan !== '' ? ucfirst($plan) : 'Active'), 'site' => wp_parse_url(home_url(), PHP_URL_HOST), 'until' => $until];
    }

    /** One short paragraph about data, below the activation choices (details on the Privacy & data screen). */
    protected static function privacy_note($privacy_screen, $site_origin) {
        ?>
        <p class="wpmm-lm-privacy">Activating sends this site's address, the license key and the WordPress, PHP and plugin versions to Silent Threads to check the license and deliver signed updates. Nothing else is shared unless you turn it on, and the plugin sets no tracking cookies.
            <a href="<?php echo esc_url($privacy_screen); ?>">Privacy &amp; data</a><?php if ($site_origin !== ''): ?> &middot; <a href="<?php echo esc_url($site_origin . '/privacy'); ?>" target="_blank" rel="noopener">Privacy policy</a><?php endif; ?></p>
        <?php
    }

    public static function render_activation_required_notice() {
        if (!current_user_can('manage_options')) return;
        $screen = get_current_screen();
        if ($screen && $screen->id === 'toplevel_page_wpmm-license') return;
        ?>
        <div class="notice notice-error">
            <p><strong>Silent Threads Security is not active.</strong> <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-license')); ?>">Activate your license</a> to turn on malware scanning, the full firewall rule set and signed security updates. The basic firewall and login protection already run.</p>
        </div>
        <?php
    }
}
