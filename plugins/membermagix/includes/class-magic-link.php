<?php
/**
 * Magic Link Module
 *
 * Handles magic link registration, login, and form logic.
 *
 * @package MemberMagix
 */

declare(strict_types=1);

namespace MemberMagix\Module;

if (!defined('ABSPATH')) {
    exit;
}

class MagicLink {
    /**
     * Initialize module: hooks, shortcodes, REST API, settings.
     */
    public static function init(): void {
        // Register shortcode
        add_shortcode('mmax_membership_form', [__CLASS__, 'render_membership_form']);

        // Magic link processing
        add_action('init', [__CLASS__, 'process_magic_link']);

        // Settings registration (page is handled by tabbed settings in ContentProtection)
        add_action('admin_init', [__CLASS__, 'register_settings']);

        // REST API
        add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);

        // Email diagnostics
        add_action('wp_mail_failed', [__CLASS__, 'on_wp_mail_failed']);

        // SMTP admin notice
        add_action('admin_notices', [__CLASS__, 'smtp_admin_notice']);
        add_action('wp_ajax_mmax_dismiss_smtp_notice', [__CLASS__, 'dismiss_smtp_notice']);
        add_action('wp_ajax_mmax_send_test_email', [__CLASS__, 'ajax_send_test_email']);

        // User hooks
        add_action('user_register', [__CLASS__, 'on_user_registered']);

        // Session replacement notification
        add_action('wp_footer', [__CLASS__, 'render_session_replaced_notice']);

        // Block author archive pages for subscribers (no public profile)
        add_action('template_redirect', [__CLASS__, 'block_subscriber_author_archive']);

        // Subscriber UX hardening
        add_filter('show_admin_bar', [__CLASS__, 'maybe_hide_admin_bar']);
        add_action('admin_init', [__CLASS__, 'block_wp_admin_for_subscribers']);
        add_filter('wp_is_application_passwords_available_for_user', [__CLASS__, 'disable_app_passwords_for_non_admins'], 10, 2);

        // Passwordless subscriber — disable all password entry points
        add_filter('show_password_fields', [__CLASS__, 'hide_password_fields_for_subscribers'], 10, 2);
        add_filter('allow_password_reset', [__CLASS__, 'block_password_reset_for_subscribers'], 10, 2);
        add_action('user_profile_update_errors', [__CLASS__, 'block_subscriber_password_change'], 10, 3);
        add_filter('wp_authenticate_user', [__CLASS__, 'block_subscriber_password_login'], 10, 2);
        add_filter('user_row_actions', [__CLASS__, 'remove_subscriber_password_reset_action'], 10, 2);
        add_filter('rest_pre_insert_user', [__CLASS__, 'block_subscriber_password_change_rest'], 10, 2);
    }

    /**
     * Render the membership form shortcode.
     *
     * @param array $atts
     * @return string
     */
    public static function render_membership_form($atts = []): string {
        $atts = shortcode_atts([
            'title' => __('Get Your Magic Link', 'membermagix'),
            'description' => __('Enter your details to receive a secure login link.', 'membermagix'),
        ], $atts, 'mmax_membership_form');

        ob_start();
        include plugin_dir_path(__FILE__) . '../templates/membership-form-css.php';
        return ob_get_clean();
    }

    /**
     * Send a magic link for a user programmatically (server-side).
     *
     * Bypasses form validation (nonce, honeypot, rate limiting, bot detection)
     * because it's only called from trusted server-side code (e.g. webhook handler).
     * Reuses existing token if one is still valid, otherwise creates a new one.
     *
     * @param int    $user_id      WordPress user ID.
     * @param string $redirect_url URL to redirect after login.
     * @return bool True if magic link email was sent.
     */
    public static function send_magic_link_for_user(int $user_id, string $redirect_url = ''): bool {
        $user = get_user_by('ID', $user_id);
        if (!$user) {
            \MemberMagix\Helper\MMAX_Helpers::debug_log("send_magic_link_for_user: user {$user_id} not found", 'error');
            return false;
        }

        if (empty($redirect_url)) {
            $redirect_url = home_url();
        }

        global $wpdb;

        // Check for existing unexpired token — reuse if found
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing_token = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}mmax_tokens WHERE user_id = %d AND expires_at > UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1",
            $user->ID
        ));

        if ($existing_token) {
            $magic_link = add_query_arg([
                'mmax_token'  => $existing_token->token,
                'mmax_action' => 'login',
            ], home_url());
            return self::send_magic_link_email($user, $magic_link, false);
        }

        // Create new token
        $token = \MemberMagix\Helper\MMAX_Helpers::generate_token();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $expiry_hours = (int) apply_filters('mmax_token_expiry_hours', 1);
        $expires_at = gmdate('Y-m-d H:i:s', time() + ($expiry_hours * HOUR_IN_SECONDS));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $inserted = $wpdb->insert(
            $wpdb->prefix . 'mmax_tokens',
            [
                'user_id'      => $user->ID,
                'token'        => $token,
                'expires_at'   => $expires_at,
                'redirect_url' => $redirect_url,
            ],
            ['%d', '%s', '%s', '%s']
        );

        if (!$inserted) {
            \MemberMagix\Helper\MMAX_Helpers::debug_log("send_magic_link_for_user: failed to insert token for user {$user_id}", 'error');
            return false;
        }

        $magic_link = add_query_arg([
            'mmax_token'  => $token,
            'mmax_action' => 'login',
        ], home_url());

        $sent = self::send_magic_link_email($user, $magic_link, false);

        \MemberMagix\Helper\MMAX_Helpers::debug_log(
            sprintf('Programmatic magic link %s for user %d (%s)', $sent ? 'sent' : 'FAILED', $user_id, $user->user_email),
            $sent ? 'info' : 'error'
        );

        return $sent;
    }

    /**
     * Send magic link email.
     *
     * @param \WP_User $user
     * @param string $magic_link
     * @param bool $is_new_user
     * @return bool
     */
    private static function send_magic_link_email(\WP_User $user, string $magic_link, bool $is_new_user): bool {
        $subject = $is_new_user
            /* translators: %s: site name */
            ? sprintf(__('Welcome to %s - Your Magic Link', 'membermagix'), get_bloginfo('name'))
            /* translators: %s: site name */
            : sprintf(__('Your Magic Link for %s', 'membermagix'), get_bloginfo('name'));

        $message = self::get_email_template($user, $magic_link, $is_new_user);

        $headers = ['Content-Type: text/html; charset=UTF-8'];
        $from_email = get_option('mmax_from_email', get_option('admin_email'));
        $from_name = get_option('mmax_from_name', get_bloginfo('name'));

        $from_filter = function() use ($from_email) {
            return $from_email;
        };
        $from_name_filter = function() use ($from_name) {
            return $from_name;
        };

        add_filter('wp_mail_from', $from_filter);
        add_filter('wp_mail_from_name', $from_name_filter);

        \MemberMagix\Helper\MMAX_Helpers::debug_log(
            sprintf('Sending magic link email to %s (subject: %s)', $user->user_email, $subject)
        );

        $sent = wp_mail($user->user_email, $subject, $message, $headers);

        remove_filter('wp_mail_from', $from_filter);
        remove_filter('wp_mail_from_name', $from_name_filter);

        return $sent;
    }

    /**
     * Get email template.
     *
     * @param \WP_User $user
     * @param string $magic_link
     * @param bool $is_new_user
     * @return string
     */
    private static function get_email_template(\WP_User $user, string $magic_link, bool $is_new_user): string {
        $site_name = get_bloginfo('name');
        $site_url = home_url();

        $welcome_text = $is_new_user
            /* translators: %s: site name */
            ? sprintf(__('Welcome to %s! We\'re excited to have you as a member.', 'membermagix'), $site_name)
            /* translators: %1$s: user display name, %2$s: site name */
            : sprintf(__('Hello %1$s! Here\'s your secure login link for %2$s.', 'membermagix'), $user->display_name, $site_name);

        // CTA button text (admin-configurable).
        $button_text = get_option('mmax_email_button_text', '');
        if (empty($button_text)) {
            $button_text = __('View Blog', 'membermagix');
        }

        // Token expiry (respects the mmax_token_expiry_hours filter).
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $expiry_hours = (int) apply_filters('mmax_token_expiry_hours', 1);

        // Brand colors from Style tab with defaults.
        $style = get_option('mmax_style_settings', []);
        $primary_color = !empty($style['primary_color']) ? $style['primary_color'] : '#E5A73D';
        $accent_color  = !empty($style['accent_color'])  ? $style['accent_color']  : '#2BB5A0';
        $text_color    = !empty($style['text_color'])     ? $style['text_color']    : '#1F1F1F';
        $border_color  = !empty($style['border_color'])   ? $style['border_color']  : '#EBE3D8';
        $panel_color   = !empty($style['panel_color'])    ? $style['panel_color']   : '#ffffff';

        // Email template data — add-ons can inject subscription data, portal URLs, etc.
        $email_extra = apply_filters('mmax_email_template_vars', [
            'subscription' => null,
            'portal_url'   => '',
        ], $user, $magic_link);
        $subscription = $email_extra['subscription'] ?? null;
        $portal_url   = $email_extra['portal_url'] ?? '';

        // Branding link (opt-in via admin toggle, empty string suppresses).
        $branding_url = '';
        if (get_option('mmax_show_branding', false)) {
            $branding_url = 'https://membermagix.com/?utm_source=plugin&utm_medium=branding&utm_campaign=free-tier&utm_content=email-footer';
        }

        ob_start();
        include MMAX_PLUGIN_DIR . 'templates/email-magic-link.php';
        return ob_get_clean();
    }

    /**
     * Process magic link from URL.
     */
    public static function process_magic_link(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token-based auth, nonce not applicable.
        $token = sanitize_text_field(wp_unslash($_GET['mmax_token'] ?? ''));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token-based auth, nonce not applicable.
        $action = sanitize_text_field(wp_unslash($_GET['mmax_action'] ?? ''));

        if (empty($token) || $action !== 'login') {
            return;
        }

        // Verify token
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, no WP API available.
        $token_data = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}mmax_tokens WHERE token = %s AND expires_at > UTC_TIMESTAMP()",
            $token
        ));

        if (!$token_data) {
            wp_die(esc_html__('Invalid or expired magic link.', 'membermagix'));
        }

        // Get user
        $user = get_user_by('ID', $token_data->user_id);
        if (!$user) {
            wp_die(esc_html__('User not found.', 'membermagix'));
        }

        // Track token usage for analytics
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, no WP API available.
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}mmax_tokens SET used_count = used_count + 1 WHERE id = %d",
            $token_data->id
        ));

        // Store session replacement metadata — only when a DIFFERENT device is being kicked.
        // If the user is already logged in on this device, they're just re-authenticating
        // (e.g., clicking the portal link after the login link) — no notification needed.
        $is_same_device = is_user_logged_in() && get_current_user_id() === (int) $user->ID;
        if (!$is_same_device) {
            $existing_sessions = \WP_Session_Tokens::get_instance($user->ID);
            if (!empty($existing_sessions->get_all())) {
                update_user_meta($user->ID, 'mmax_session_replaced', [
                    'timestamp' => time(),
                    'ip'        => \MemberMagix\Helper\MMAX_Helpers::get_client_ip(),
                ]);
            }
        }

        // Destroy all existing sessions — one active session at a time
        wp_destroy_all_sessions($user->ID);

        // Log in user
        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID, true);

        // Update last login
        $login_data = [
            'date' => current_time('mysql'),
            'ip' => \MemberMagix\Helper\MMAX_Helpers::get_client_ip(),
        ];
        $encrypted_login = \MemberMagix\Helper\MMAX_Encryption::encrypt_user_meta($login_data);
        update_user_meta($user->ID, 'mmax_last_login', $encrypted_login);

        // Log action
        \MemberMagix\Helper\MMAX_Helpers::log_admin_action('magic_link_login', [
            'user_id' => $user->ID,
            'ip' => \MemberMagix\Helper\MMAX_Helpers::get_client_ip(),
        ], $user->ID);

        // Allow mmax_redirect query param to override token redirect (used by portal link in emails)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Magic link token is the auth mechanism.
        $redirect_override = isset($_GET['mmax_redirect']) ? esc_url_raw(wp_unslash($_GET['mmax_redirect'])) : '';

        // Validate redirect URL is same domain
        $redirect_url = $redirect_override ?: $token_data->redirect_url ?: home_url();
        $redirect_host = wp_parse_url($redirect_url, PHP_URL_HOST);
        $home_host = wp_parse_url(home_url(), PHP_URL_HOST);
        if ($redirect_host && $redirect_host !== $home_host) {
            $redirect_url = home_url();
        }

        // Check if another session was replaced — notify on this login
        $session_replaced = get_user_meta($user->ID, 'mmax_session_replaced', true);
        if ($session_replaced && !empty($session_replaced['timestamp']) && (time() - $session_replaced['timestamp']) < DAY_IN_SECONDS) {
            $redirect_url = add_query_arg('mmax_notice', 'session_replaced', $redirect_url);
        }
        delete_user_meta($user->ID, 'mmax_session_replaced');

        self::set_no_cache_headers();
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Add settings page for membership forms.
     */
    public static function add_settings_page(): void {
        add_submenu_page(
            'options-general.php',
            __('Membership Forms', 'membermagix'),
            __('Membership Forms', 'membermagix'),
            'manage_options',
            'mmax-membership-forms',
            [__CLASS__, 'render_settings_page']
        );
    }

    /**
     * Register settings fields.
     */
    public static function register_settings(): void {
        register_setting('mmax_membership_forms', 'mmax_terms_page_url', ['sanitize_callback' => 'esc_url_raw']);
        register_setting('mmax_membership_forms', 'mmax_from_email', ['sanitize_callback' => 'sanitize_email']);
        register_setting('mmax_membership_forms', 'mmax_from_name', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('mmax_membership_forms', 'mmax_email_button_text', ['sanitize_callback' => 'sanitize_text_field']);

        add_settings_section(
            'mmax_form_settings',
            __('Form Settings', 'membermagix'),
            [__CLASS__, 'render_form_settings_section'],
            'mmax-membership-forms'
        );

        add_settings_field(
            'terms_page_url',
            __('Terms & Conditions Page URL', 'membermagix'),
            [__CLASS__, 'render_terms_url_field'],
            'mmax-membership-forms',
            'mmax_form_settings'
        );

        add_settings_field(
            'from_email',
            __('From Email', 'membermagix'),
            [__CLASS__, 'render_from_email_field'],
            'mmax-membership-forms',
            'mmax_form_settings'
        );

        add_settings_field(
            'from_name',
            __('From Name', 'membermagix'),
            [__CLASS__, 'render_from_name_field'],
            'mmax-membership-forms',
            'mmax_form_settings'
        );

        add_settings_field(
            'email_button_text',
            __('Email Button Text', 'membermagix'),
            [__CLASS__, 'render_email_button_text_field'],
            'mmax-membership-forms',
            'mmax_form_settings'
        );

        add_settings_field(
            'send_test_email',
            __('Test Email', 'membermagix'),
            [__CLASS__, 'render_send_test_email_field'],
            'mmax-membership-forms',
            'mmax_form_settings'
        );
    }

    /**
     * Render the settings page.
     */
    public static function render_settings_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Membership Forms Settings', 'membermagix'); ?></h1>
            <!-- Debug Tools section removed for production cleanup -->
            <!-- Only show the main form settings below -->
            <form method="post" action="options.php">
                <?php
                settings_fields('mmax_membership_forms');
                do_settings_sections('mmax-membership-forms');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render form settings section.
     */
    public static function render_form_settings_section(): void {
        echo '<p>' . esc_html__('Configure the membership form and email settings.', 'membermagix') . '</p>';
    }

    /**
     * Render terms URL field.
     */
    public static function render_terms_url_field(): void {
        $value = get_option('mmax_terms_page_url', '');
        ?>
        <input type="url" name="mmax_terms_page_url" value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <p class="description"><?php esc_html_e('URL to your terms and conditions page.', 'membermagix'); ?></p>
        <?php
    }

    /**
     * Render from email field.
     */
    public static function render_from_email_field(): void {
        $value = get_option('mmax_from_email', get_option('admin_email'));
        ?>
        <input type="email" name="mmax_from_email" value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <p class="description"><?php esc_html_e('Email address for magic link emails.', 'membermagix'); ?></p>
        <p class="description"><?php esc_html_e('For reliable delivery, install an SMTP plugin (e.g. WP Mail SMTP) and configure it with a transactional email provider.', 'membermagix'); ?></p>
        <?php
    }

    /**
     * Render from name field.
     */
    public static function render_from_name_field(): void {
        $value = get_option('mmax_from_name', get_bloginfo('name'));
        ?>
        <input type="text" name="mmax_from_name" value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <p class="description"><?php esc_html_e('Name for magic link emails.', 'membermagix'); ?></p>
        <?php
    }

    /**
     * Render email button text field.
     */
    public static function render_email_button_text_field(): void {
        $value = get_option('mmax_email_button_text', '');
        ?>
        <input type="text" name="mmax_email_button_text" value="<?php echo esc_attr($value); ?>" class="regular-text" placeholder="<?php esc_attr_e('View Blog', 'membermagix'); ?>" />
        <p class="description"><?php esc_html_e('The text shown on the magic link button in emails sent to your members.', 'membermagix'); ?></p>
        <?php
    }

    /**
     * Render send test email button.
     */
    public static function render_send_test_email_field(): void {
        $admin_email = wp_get_current_user()->user_email;
        ?>
        <button type="button" id="mmax-send-test-email" class="button button-secondary">
            <?php esc_html_e('Send Test Email', 'membermagix'); ?>
        </button>
        <span id="mmax-test-email-result" style="margin-left:10px;"></span>
        <p class="description">
            <?php
            printf(
                /* translators: %s: admin email address */
                esc_html__('Sends a test magic link email to %s.', 'membermagix'),
                '<strong>' . esc_html($admin_email) . '</strong>'
            );
            ?>
        </p>
        <?php
        // Test email button handler — enqueued inline for WP.org compliance.
        wp_localize_script('mmax-admin-js', 'mmaxTestEmail', [
            'nonce'       => wp_create_nonce('mmax_send_test_email'),
            'sending'     => __('Sending...', 'membermagix'),
            'failed'      => __('Failed to send test email.', 'membermagix'),
            'requestFail' => __('Request failed.', 'membermagix'),
            'btnLabel'    => __('Send Test Email', 'membermagix'),
        ]);
        wp_add_inline_script('mmax-admin-js', "
            (function() {
                var btn = document.getElementById('mmax-send-test-email');
                var result = document.getElementById('mmax-test-email-result');
                if (!btn) return;
                btn.addEventListener('click', function() {
                    btn.disabled = true;
                    btn.textContent = mmaxTestEmail.sending;
                    result.textContent = '';
                    result.style.color = '';
                    var data = new FormData();
                    data.append('action', 'mmax_send_test_email');
                    data.append('_ajax_nonce', mmaxTestEmail.nonce);
                    fetch(ajaxurl, { method: 'POST', body: data })
                        .then(function(r) { return r.json(); })
                        .then(function(r) {
                            if (r.success) {
                                result.style.color = '#00a32a';
                                result.textContent = r.data.message;
                            } else {
                                result.style.color = '#d63638';
                                result.textContent = r.data.message || mmaxTestEmail.failed;
                            }
                        })
                        .catch(function() {
                            result.style.color = '#d63638';
                            result.textContent = mmaxTestEmail.requestFail;
                        })
                        .finally(function() {
                            btn.disabled = false;
                            btn.textContent = mmaxTestEmail.btnLabel;
                        });
                });
            })();
        ");
        ?>
        <?php
    }

    /**
     * AJAX handler: send a test magic link email to the current admin.
     */
    public static function ajax_send_test_email(): void {
        check_ajax_referer('mmax_send_test_email');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'membermagix')]);
        }

        $user = wp_get_current_user();
        $sent = self::send_magic_link_for_user($user->ID, home_url());

        if ($sent) {
            wp_send_json_success([
                'message' => sprintf(
                    /* translators: %s: email address the test was sent to */
                    __('Test email sent to %s.', 'membermagix'),
                    $user->user_email
                ),
            ]);
        }

        wp_send_json_error([
            'message' => __('Failed to send email. Check your SMTP configuration and debug.log for details.', 'membermagix'),
        ]);
    }

    /**
     * Register REST API routes.
     */
    public static function register_rest_routes(): void {
        // Public: anyone can request a magic link (signup/login form).
        // Security: honeypot, bot detection, rate limiting, nonce validation in callback.
        register_rest_route('mmax/v1', '/magic-link', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'rest_magic_link_request'],
            'permission_callback' => '__return_true',
            'args' => [
                'email' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_email',
                    'validate_callback' => function ($value) {
                        return is_email($value);
                    },
                ],
                'terms' => [
                    'required' => false,
                    'type' => 'boolean',
                    'default' => false,
                    'sanitize_callback' => 'rest_sanitize_boolean',
                ],
                'redirect_url' => [
                    'required' => false,
                    'type' => 'string',
                    'default' => '',
                    'sanitize_callback' => 'sanitize_url',
                ],
                'honeypot' => [
                    'required' => false,
                    'type' => 'string',
                    'default' => '',
                ],
                'timestamp' => [
                    'required' => false,
                    'type' => 'number',
                    'default' => 0,
                ],
            ],
        ]);

        // Public: frontend JavaScript checks own login status via cookie. No user data exposed.
        register_rest_route('mmax/v1', '/session', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'rest_session_check'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * REST API magic link request — full implementation.
     *
     * Handles honeypot, bot detection, rate limiting, user creation,
     * token generation, and email sending. Mirrors the AJAX handler logic.
     */
    public static function rest_magic_link_request(\WP_REST_Request $request): \WP_REST_Response {
        $email = sanitize_email($request->get_param('email'));
        $terms = (bool) $request->get_param('terms');
        $request_id = md5($email . microtime(true));

        // Honeypot check — if filled, silently return fake success
        if (!empty($request->get_param('honeypot'))) {
            return new \WP_REST_Response([
                'success' => true,
                'message' => __('Magic link sent successfully!', 'membermagix'),
                'can_resend' => false,
                'request_id' => $request_id,
            ], 200);
        }

        // Time-based bot detection — reject submissions under 2 seconds
        $timestamp = (float) $request->get_param('timestamp');
        if ($timestamp > 0 && (microtime(true) - $timestamp) < 2) {
            return new \WP_REST_Response([
                'success' => true,
                'message' => __('Magic link sent successfully!', 'membermagix'),
                'can_resend' => false,
                'request_id' => $request_id,
            ], 200);
        }

        $errors = [];

        if (empty($email) || !is_email($email)) {
            $errors['email'] = __('Valid email is required.', 'membermagix');
        }

        if (!empty($errors)) {
            return new \WP_REST_Response(['success' => false, 'errors' => $errors], 400);
        }

        // Terms always required — prevents account enumeration via differing error responses
        if (!$terms) {
            $errors['terms'] = __('You must accept the terms and conditions.', 'membermagix');
        }

        if (!empty($errors)) {
            return new \WP_REST_Response(['success' => false, 'errors' => $errors], 400);
        }

        $existing_user = get_user_by('email', $email);

        // Get redirect URL and validate same-domain
        $redirect_url = '';
        $raw_redirect = sanitize_url($request->get_param('redirect_url'));
        if (!empty($raw_redirect)) {
            $redirect_url = esc_url_raw($raw_redirect);
            $redirect_host = wp_parse_url($redirect_url, PHP_URL_HOST);
            $home_host = wp_parse_url(home_url(), PHP_URL_HOST);
            if ($redirect_host && $redirect_host !== $home_host) {
                $redirect_url = home_url();
            }
        }
        if (empty($redirect_url)) {
            $redirect_url = home_url();
        }

        // Block duplicate requests
        $lock_key = 'mmax_processing_' . md5($email);
        if (!wp_cache_add($lock_key, 1, '', 30)) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => __('Request already in progress. Please wait.', 'membermagix'),
            ], 429);
        }

        // Rate limiting check (per-email)
        $rate_limit_key = 'mmax_rate_limit_' . md5($email);
        $rate_limit = get_transient($rate_limit_key);
        if ($rate_limit !== false) {
            wp_cache_delete($lock_key);
            return new \WP_REST_Response([
                'success' => false,
                'errors' => ['email' => __('Please wait before requesting another magic link.', 'membermagix')],
            ], 429);
        }

        // IP-based rate limiting: max 5 requests per 15 minutes
        $client_ip = \MemberMagix\Helper\MMAX_Helpers::get_client_ip();
        $ip_rate_key = 'mmax_ip_rate_' . md5($client_ip);
        $ip_count = (int) get_transient($ip_rate_key);
        if ($ip_count >= 5) {
            wp_cache_delete($lock_key);
            return new \WP_REST_Response([
                'success' => false,
                'message' => __('Too many requests. Please try again later.', 'membermagix'),
            ], 429);
        }
        set_transient($ip_rate_key, $ip_count + 1, 15 * MINUTE_IN_SECONDS);

        try {
            global $wpdb;

            $user = $existing_user;
            $is_new_user = false;

            if (!$user) {
                $username = self::generate_username_from_email($email);
                $user_id = wp_create_user($username, wp_generate_password(), $email);
                if (is_wp_error($user_id)) {
                    wp_cache_delete($lock_key);
                    \MemberMagix\Helper\MMAX_Helpers::debug_log('User creation failed for ' . $email . ': ' . $user_id->get_error_message(), 'error');
                    return new \WP_REST_Response([
                        'success' => false,
                        'message' => __('Failed to create user account.', 'membermagix'),
                    ], 500);
                }

                $user = get_user_by('ID', $user_id);
                $is_new_user = true;

                if ($terms) {
                    $terms_data = [
                        'accepted' => true,
                        'date' => current_time('mysql'),
                        'ip' => $client_ip,
                    ];
                    $encrypted_terms = \MemberMagix\Helper\MMAX_Encryption::encrypt_user_meta($terms_data);
                    update_user_meta($user->ID, 'mmax_terms_accepted', $encrypted_terms);
                }
            }

            // Check for existing active token
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $existing_token = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}mmax_tokens WHERE user_id = %d AND expires_at > UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1",
                $user->ID
            ));

            if ($existing_token) {
                $sent = self::send_magic_link_email($user, add_query_arg([
                    'mmax_token' => $existing_token->token,
                    'mmax_action' => 'login',
                ], home_url()), $is_new_user);

                if ($sent) {
                    set_transient($rate_limit_key, true, 300);
                }

                wp_cache_delete($lock_key);
                return new \WP_REST_Response([
                    'success' => true,
                    'message' => __('Magic link sent successfully!', 'membermagix'),
                    'can_resend' => true,
                    'request_id' => $request_id,
                    'is_login' => !$is_new_user,
                ], 200);
            }

            // Create new token
            $token = \MemberMagix\Helper\MMAX_Helpers::generate_token();
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            $expiry_hours = (int) apply_filters('mmax_token_expiry_hours', 1);
            $expires_at = gmdate('Y-m-d H:i:s', time() + ($expiry_hours * HOUR_IN_SECONDS));

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $inserted = $wpdb->insert(
                $wpdb->prefix . 'mmax_tokens',
                [
                    'user_id' => $user->ID,
                    'token' => $token,
                    'expires_at' => $expires_at,
                    'redirect_url' => $redirect_url,
                ],
                ['%d', '%s', '%s', '%s']
            );

            if (!$inserted) {
                wp_cache_delete($lock_key);
                return new \WP_REST_Response([
                    'success' => false,
                    'message' => __('Failed to create magic link.', 'membermagix'),
                ], 500);
            }

            $sent = self::send_magic_link_email($user, add_query_arg([
                'mmax_token' => $token,
                'mmax_action' => 'login',
            ], home_url()), $is_new_user);

            if (!$sent) {
                wp_cache_delete($lock_key);
                return new \WP_REST_Response([
                    'success' => false,
                    'message' => __('Failed to send magic link email.', 'membermagix'),
                ], 500);
            }

            wp_cache_delete($lock_key);
            set_transient($rate_limit_key, true, 300);

            return new \WP_REST_Response([
                'success' => true,
                'message' => __('Magic link sent successfully!', 'membermagix'),
                'can_resend' => false,
                'request_id' => $request_id,
                'is_login' => !$is_new_user,
            ], 200);

        } catch (\Throwable $e) {
            wp_cache_delete($lock_key);
            \MemberMagix\Helper\MMAX_Helpers::debug_log('REST magic link error: ' . $e->getMessage(), 'error');
            return new \WP_REST_Response([
                'success' => false,
                'message' => __('An unexpected error occurred. Please try again.', 'membermagix'),
            ], 500);
        }
    }

    /**
     * Generate a unique WordPress username from an email address.
     *
     * Uses the local part (before @) as display_name and username base.
     * Appends a numeric suffix if the username already exists.
     */
    public static function generate_username_from_email(string $email): string {
        $local_part = strtolower(strstr($email, '@', true));
        // Sanitize for WordPress username (alphanumeric, dots, hyphens, underscores)
        $base = sanitize_user($local_part, true);
        if (empty($base)) {
            $base = 'member';
        }

        $username = $base;
        $suffix = 1;
        while (username_exists($username)) {
            $username = $base . $suffix;
            $suffix++;
        }

        return $username;
    }

    public static function on_user_registered($user_id): void {
        \MemberMagix\Helper\MMAX_Helpers::log_admin_action('user_registered', [
            'user_id' => $user_id,
            'method' => 'magic_link',
        ]);

        do_action('membermagix_user_registered', $user_id);
    }

    /**
     * Show a dismissible admin notice if no known SMTP plugin is active.
     */
    public static function smtp_admin_notice(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (get_user_meta(get_current_user_id(), 'mmax_smtp_notice_dismissed', true)) {
            return;
        }

        $smtp_plugins = [
            'wp-mail-smtp/wp_mail_smtp.php',
            'fluent-smtp/fluent-smtp.php',
            'post-smtp-mailer/post-smtp.php',
            'easy-wp-smtp/easy-wp-smtp.php',
        ];

        foreach ($smtp_plugins as $plugin) {
            if (\MemberMagix\Helper\MMAX_Helpers::is_plugin_active($plugin)) {
                return;
            }
        }

        $nonce = wp_create_nonce('mmax_dismiss_smtp_notice');
        ?>
        <div class="notice notice-warning is-dismissible" id="mmax-smtp-notice">
            <p>
                <strong><?php esc_html_e('MemberMagix:', 'membermagix'); ?></strong>
                <?php esc_html_e('No SMTP plugin detected. Magic link emails may not be delivered reliably. We recommend installing an SMTP plugin such as WP Mail SMTP.', 'membermagix'); ?>
            </p>
            <?php
            // SMTP notice dismiss handler — enqueued inline for WP.org compliance.
            wp_add_inline_script('jquery', "
                jQuery(function($) {
                    $('#mmax-smtp-notice').on('click', '.notice-dismiss', function() {
                        $.post(ajaxurl, {
                            action: 'mmax_dismiss_smtp_notice',
                            _wpnonce: '" . esc_js($nonce) . "'
                        });
                    });
                });
            ");
            ?>
        </div>
        <?php
    }

    /**
     * AJAX handler to dismiss the SMTP admin notice.
     */
    public static function dismiss_smtp_notice(): void {
        check_ajax_referer('mmax_dismiss_smtp_notice');

        if (!current_user_can('manage_options')) {
            wp_send_json_error();
        }

        update_user_meta(get_current_user_id(), 'mmax_smtp_notice_dismissed', true);
        wp_send_json_success();
    }

    /**
     * Handle wp_mail failures — log the error for diagnostics.
     *
     * @param \WP_Error $error
     */
    public static function on_wp_mail_failed(\WP_Error $error): void {
        \MemberMagix\Helper\MMAX_Helpers::debug_log(
            'wp_mail failed: ' . $error->get_error_message(),
            'error'
        );
    }

    /**
     * Cleanup expired tokens.
     */
    public static function cleanup_expired_tokens(): void {
        global $wpdb;
        
        // Clean up expired tokens (older than 24 hours)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, no WP API available.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}mmax_tokens WHERE expires_at < %s",
                gmdate('Y-m-d H:i:s', strtotime('-24 hours'))
            )
        );
    }

    /**
     * REST API session check.
     */
    public static function rest_session_check(): \WP_REST_Response {
        $data = ['authenticated' => is_user_logged_in()];
        if (is_user_logged_in()) {
            $data['user_id'] = get_current_user_id();
        }
        return new \WP_REST_Response($data, 200);
    }

    public static function set_no_cache_headers(): void {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    /**
     * Hide admin bar for users who cannot edit posts (subscribers).
     *
     * @param bool $show
     * @return bool
     */
    public static function maybe_hide_admin_bar(bool $show): bool {
        if (current_user_can('edit_posts')) {
            return $show;
        }
        return false;
    }

    /**
     * Redirect subscribers away from wp-admin to the homepage.
     * Allows AJAX requests so magic link form submissions still work.
     */
    public static function block_wp_admin_for_subscribers(): void {
        if (wp_doing_ajax()) {
            return;
        }
        if (current_user_can('edit_posts')) {
            return;
        }
        wp_safe_redirect(home_url());
        exit;
    }

    /**
     * Redirect author archive pages for subscribers to the homepage.
     *
     * Subscribers are content consumers, not authors — their archive pages
     * would be empty. This runs on template_redirect and only affects
     * front-end author archive requests.
     */
    public static function block_subscriber_author_archive(): void {
        if (!is_author()) {
            return;
        }
        $author = get_queried_object();
        if (!$author instanceof \WP_User) {
            return;
        }
        if (in_array('subscriber', $author->roles, true)) {
            global $wp_query;
            $wp_query->set_404();
            status_header(404);
        }
    }

    /**
     * Disable Application Passwords for non-administrator users.
     *
     * @param bool $available
     * @param \WP_User $user
     * @return bool
     */
    public static function disable_app_passwords_for_non_admins(bool $available, \WP_User $user): bool {
        if ($user->has_cap('manage_options')) {
            return $available;
        }
        return false;
    }

    /**
     * Render a dismissible toast when a user's session was replaced by a login on another device.
     *
     * Triggered by ?mmax_notice=session_replaced query param appended during magic link processing.
     * Shows once, auto-dismisses after 8 seconds.
     */
    public static function render_session_replaced_notice(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no state change.
        if (!isset($_GET['mmax_notice']) || sanitize_text_field(wp_unslash($_GET['mmax_notice'])) !== 'session_replaced') {
            return;
        }

        $message = esc_html__('You were logged out of another device. For security, only one active session is allowed at a time.', 'membermagix');
        ?>
        <div id="mmax-session-notice" style="
            position: fixed;
            bottom: 24px;
            right: 24px;
            max-width: 400px;
            padding: 16px 20px;
            background: #1a2332;
            color: #fff;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
            font-size: 14px;
            line-height: 1.5;
            z-index: 99999;
            opacity: 0;
            transform: translateY(12px);
            transition: opacity 0.3s ease, transform 0.3s ease;
            cursor: pointer;
        ">
            <?php echo esc_html($message); ?>
        </div>
        <?php
        // Session replacement toast animation — enqueued inline for WP.org compliance.
        wp_register_script('mmax-session-toast', '', [], MMAX_VERSION, true);
        wp_enqueue_script('mmax-session-toast');
        wp_add_inline_script('mmax-session-toast', "
            (function() {
                var el = document.getElementById('mmax-session-notice');
                if (!el) return;
                requestAnimationFrame(function() {
                    el.style.opacity = '1';
                    el.style.transform = 'translateY(0)';
                });
                var dismiss = function() {
                    el.style.opacity = '0';
                    el.style.transform = 'translateY(12px)';
                    setTimeout(function() { el.remove(); }, 300);
                };
                el.addEventListener('click', dismiss);
                setTimeout(dismiss, 8000);
            })();
        ");
        ?>
        <?php
    }

    /**
     * Hide password fields on the profile/user-edit screen for subscribers.
     *
     * @param bool     $show Whether to show password fields.
     * @param \WP_User $user The user being edited.
     * @return bool
     */
    public static function hide_password_fields_for_subscribers(bool $show, \WP_User $user): bool {
        if (in_array('subscriber', $user->roles, true)) {
            return false;
        }
        return $show;
    }

    /**
     * Block password reset for subscribers.
     *
     * Prevents the lost password form and "Send password reset" from working.
     *
     * @param bool $allow Whether password reset is allowed.
     * @param int  $user_id The user ID.
     * @return bool
     */
    public static function block_password_reset_for_subscribers(bool $allow, int $user_id): bool {
        $user = get_user_by('ID', $user_id);
        if ($user && in_array('subscriber', $user->roles, true)) {
            return false;
        }
        return $allow;
    }

    /**
     * Block password changes submitted via the profile update form for subscribers.
     *
     * Safety net: even if password fields were somehow rendered, reject the change server-side.
     *
     * @param \WP_Error $errors Error object.
     * @param bool      $update Whether this is a user update.
     * @param \stdClass $user   User object being updated.
     */
    public static function block_subscriber_password_change(\WP_Error $errors, bool $update, \stdClass $user): void {
        if (!$update || empty($user->ID)) {
            return;
        }
        $wp_user = get_user_by('ID', $user->ID);
        if (!$wp_user || !in_array('subscriber', $wp_user->roles, true)) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WP handles nonce for profile update.
        if (!empty($_POST['pass1'])) {
            $errors->add('mmax_no_password', __('Password changes are not available for this account type.', 'membermagix'));
        }
    }

    /**
     * Block subscribers from logging in with a password via wp-login.php.
     *
     * This fires after WordPress has verified the credentials, so we must not
     * reveal whether the password was correct. Returns a generic error directing
     * the user to magic link authentication.
     *
     * @param \WP_User|\WP_Error $user The authenticated user or error.
     * @param string             $password The password (not used).
     * @return \WP_User|\WP_Error
     */
    public static function block_subscriber_password_login($user, string $password) {
        if (is_wp_error($user)) {
            return $user;
        }
        if ($user instanceof \WP_User && in_array('subscriber', $user->roles, true)) {
            return new \WP_Error(
                'mmax_no_password_login',
                __('This account uses magic link authentication. Please check your email for your login link.', 'membermagix')
            );
        }
        return $user;
    }

    /**
     * Remove the "Send password reset" row action for subscribers in the Users list table.
     *
     * @param array    $actions Row actions.
     * @param \WP_User $user    The user object for the row.
     * @return array
     */
    public static function remove_subscriber_password_reset_action(array $actions, \WP_User $user): array {
        if (in_array('subscriber', $user->roles, true)) {
            unset($actions['resetpassword']);
            unset($actions['view']);
        }
        return $actions;
    }

    /**
     * Block REST API password changes for subscribers.
     *
     * The user_profile_update_errors hook does NOT fire for REST API updates,
     * so this separate guard is needed for PATCH /wp/v2/users/{id}.
     *
     * @param \stdClass|\WP_Error  $prepared_user User object or error.
     * @param \WP_REST_Request     $request       The REST request.
     * @return \stdClass|\WP_Error
     */
    public static function block_subscriber_password_change_rest($prepared_user, \WP_REST_Request $request) {
        if (is_wp_error($prepared_user) || empty($prepared_user->ID)) {
            return $prepared_user;
        }
        $wp_user = get_user_by('ID', $prepared_user->ID);
        if (!$wp_user || !in_array('subscriber', $wp_user->roles, true)) {
            return $prepared_user;
        }
        if (!empty($request->get_param('password'))) {
            return new \WP_Error(
                'mmax_rest_no_password',
                __('Password changes are not available for this account type.', 'membermagix'),
                ['status' => 403]
            );
        }
        return $prepared_user;
    }

}