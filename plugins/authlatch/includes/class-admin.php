<?php
/**
 * Admin settings and link generation.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Admin
{
    private const PAGE_SLUG = 'authlatch-login-settings';

    public function __construct(private Token_Store $tokens)
    {
    }

    public function hooks(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_action('admin_post_magic_login_save_settings', [$this, 'save_settings']);
        add_action('admin_post_magic_login_generate_link', [$this, 'generate_link']);
        add_action('admin_post_magic_login_test_smtp', [$this, 'test_smtp']);
    }

    public function menu(): void
    {
        add_submenu_page(
            Account::PAGE_SLUG,
            __('AuthLatch Settings', 'authlatch'),
            __('Settings', 'authlatch'),
            CAPABILITY,
            self::PAGE_SLUG,
            [$this, 'render']
        );
    }

    public function enqueue(string $hook): void
    {
        if ($hook !== 'authlatch_page_' . self::PAGE_SLUG) {
            return;
        }

        wp_enqueue_style('authlatch-login-admin', MAGIC_LOGIN_URL . 'assets/css/admin.css', [], MAGIC_LOGIN_VERSION);
    }

    public function save_settings(): void
    {
        if (! current_user_can(CAPABILITY)) {
            wp_die(esc_html__('Forbidden.', 'authlatch'), '', ['response' => 403]);
        }

        check_admin_referer('magic_login_save_settings');
        $input = $this->sanitize_settings_input($this->post_array('magic_login_options'));

        update_option(OPTION_NAME, Settings::sanitize((array) $input), false);
        audit('settings_saved');

        wp_safe_redirect(add_query_arg(['page' => self::PAGE_SLUG, 'updated' => 1], admin_url('admin.php')));
        exit;
    }

    public function generate_link(): void
    {
        if (! current_user_can(CAPABILITY)) {
            wp_die(esc_html__('Forbidden.', 'authlatch'), '', ['response' => 403]);
        }

        check_admin_referer('magic_login_generate_link');

        $user_identifier = $this->input_value(INPUT_POST, 'user_identifier');
        $user = $this->resolve_user($user_identifier);
        if (! $user instanceof \WP_User) {
            $this->store_result(['error' => __('User not found.', 'authlatch')], 'generate');
            wp_safe_redirect(add_query_arg(['page' => self::PAGE_SLUG, 'tab' => 'generate'], admin_url('admin.php')));
            exit;
        }

        $expiry_input = absint($this->input_value(INPUT_POST, 'expiry_minutes'));
        $auto_logout_input = absint($this->input_value(INPUT_POST, 'auto_logout_minutes'));
        $redirect_input = esc_url_raw($this->input_value(INPUT_POST, 'redirect_to')) ?: admin_url();
        $expiry = validate_minutes($expiry_input, (int) options()['default_link_expiry_minutes'], 1, 1440);
        $auto_logout = validate_minutes($auto_logout_input, 0, 0, 10080);
        $redirect = sanitize_url_setting($redirect_input);
        $redirect = wp_validate_redirect($redirect, admin_url());
        $ip = '';
        $bind_ip = '1' === $this->input_value(INPUT_POST, 'bind_ip');

        if ($bind_ip) {
            $candidate = $this->input_value(INPUT_POST, 'bind_ip_value');
            $candidate = $candidate !== '' ? $candidate : current_ip();
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                $ip = ip_hash($candidate);
            }
        }

        $deny_input = array_map('sanitize_text_field', $this->post_array('deny_menus'));
        $custom_deny_input = $this->input_value(INPUT_POST, 'deny_menus_custom');
        $deny = clean_key_list($deny_input);
        $custom_deny = clean_key_list($custom_deny_input);
        $deny = array_values(array_unique(array_merge($deny, $custom_deny)));

        $token = $this->tokens->create(
            (int) $user->ID,
            $expiry,
            get_current_user_id(),
            $ip,
            $redirect ?: admin_url(),
            $deny,
            $auto_logout
        );

        if (! empty($token['error']) && is_wp_error($token['error'])) {
            $this->store_result(['error' => $token['error']->get_error_message()], 'generate');
        } else {
            $this->store_result([
                'url' => (string) $token['url'],
                'expires_at' => (string) $token['expires_at'],
                'user' => $user->user_email,
            ], 'generate');
        }

        wp_safe_redirect(add_query_arg(['page' => self::PAGE_SLUG, 'tab' => 'generate'], admin_url('admin.php')));
        exit;
    }

    public function test_smtp(): void
    {
        if (! current_user_can(CAPABILITY)) {
            wp_die(esc_html__('Forbidden.', 'authlatch'), '', ['response' => 403]);
        }

        check_admin_referer('magic_login_test_smtp');

        $user = wp_get_current_user();
        if (! SMTP::is_configured() || ! is_email($user->user_email)) {
            $this->store_result(['error' => __('SMTP is not fully configured.', 'authlatch')], 'settings');
            wp_safe_redirect(add_query_arg(['page' => self::PAGE_SLUG], admin_url('admin.php')));
            exit;
        }

        $sent = wp_mail(
            $user->user_email,
            sprintf(
                /* translators: %s: site name. */
                __('SMTP test email from %s', 'authlatch'),
                wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)
            ),
            __('SMTP is working for AuthLatch.', 'authlatch'),
            ['Content-Type: text/plain; charset=UTF-8']
        );

        if ($sent) {
            /* translators: %s: email address. */
            $result = ['success' => sprintf(__('Test email sent to %s.', 'authlatch'), $user->user_email)];
        } else {
            $result = ['error' => __('Test email failed. Check host, port, encryption, username, and password.', 'authlatch')];
        }

        $this->store_result($result, 'settings');

        audit($sent ? 'smtp_test_sent' : 'smtp_test_failed', get_current_user_id());
        wp_safe_redirect(add_query_arg(['page' => self::PAGE_SLUG], admin_url('admin.php')));
        exit;
    }

    public function render(): void
    {
        if (! current_user_can(CAPABILITY)) {
            wp_die(esc_html__('Forbidden.', 'authlatch'), '', ['response' => 403]);
        }

        $tab = sanitize_key($this->input_value(INPUT_GET, 'tab')) ?: 'settings';
        ?>
        <div class="wrap authlatch-login-admin">
            <div class="authlatch-login-brandbar">
                <img src="<?php echo esc_url(MAGIC_LOGIN_URL . 'assets/brand/authlatch-mark.svg'); ?>" alt="" width="54" height="54">
                <div>
                    <h1><?php esc_html_e('AuthLatch', 'authlatch'); ?></h1>
                    <p><?php esc_html_e('Passwordless access, passkeys, and session control for WordPress.', 'authlatch'); ?></p>
                </div>
            </div>
            <nav class="nav-tab-wrapper">
                <a href="<?php echo esc_url(add_query_arg(['page' => self::PAGE_SLUG, 'tab' => 'settings'], admin_url('admin.php'))); ?>" class="nav-tab <?php echo $tab === 'settings' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Settings', 'authlatch'); ?></a>
                <a href="<?php echo esc_url(add_query_arg(['page' => self::PAGE_SLUG, 'tab' => 'generate'], admin_url('admin.php'))); ?>" class="nav-tab <?php echo $tab === 'generate' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Generate Link', 'authlatch'); ?></a>
                <a href="<?php echo esc_url(add_query_arg(['page' => self::PAGE_SLUG, 'tab' => 'audit'], admin_url('admin.php'))); ?>" class="nav-tab <?php echo $tab === 'audit' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Audit', 'authlatch'); ?></a>
            </nav>
            <?php
            if ($tab === 'generate') {
                $this->render_generate();
            } elseif ($tab === 'audit') {
                $this->render_audit();
            } else {
                $this->render_settings();
            }
            ?>
        </div>
        <?php
    }

    private function render_settings(): void
    {
        global $wp_roles;

        $options = options();
        $result = $this->consume_result('settings');
        ?>
        <?php if (! passkey_library_available()) : ?>
            <div class="notice notice-warning"><p><?php esc_html_e('Passkey support needs Composer dependencies. Run composer install in the plugin directory.', 'authlatch'); ?></p></div>
        <?php endif; ?>
        <?php if (! empty($result['error'])) : ?>
            <div class="notice notice-error"><p><?php echo esc_html((string) $result['error']); ?></p></div>
        <?php elseif (! empty($result['success'])) : ?>
            <div class="notice notice-success"><p><?php echo esc_html((string) $result['success']); ?></p></div>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="magic_login_save_settings">
            <?php wp_nonce_field('magic_login_save_settings'); ?>

            <h2><?php esc_html_e('Authentication', 'authlatch'); ?></h2>
            <table class="form-table" role="presentation">
                <?php $this->checkbox_row('enable_magic_links', __('Magic links', 'authlatch'), $options); ?>
                <?php $this->checkbox_row('enable_passkeys', __('Passkeys', 'authlatch'), $options); ?>
                <?php $this->checkbox_row('password_login_enabled', __('Username/password login', 'authlatch'), $options); ?>
                <?php $this->checkbox_row('allow_admin_password_login', __('Keep admin password fallback', 'authlatch'), $options); ?>
                <?php $this->checkbox_row('single_session_enabled', __('Single active session', 'authlatch'), $options); ?>
                <tr>
                    <th scope="row"><label for="default_link_expiry_minutes"><?php esc_html_e('Default link expiry', 'authlatch'); ?></label></th>
                    <td><input type="number" min="1" max="1440" name="magic_login_options[default_link_expiry_minutes]" id="default_link_expiry_minutes" value="<?php echo esc_attr((string) $options['default_link_expiry_minutes']); ?>"> <?php esc_html_e('minutes', 'authlatch'); ?></td>
                </tr>
                <tr>
                    <th scope="row"><label for="default_auto_logout_minutes"><?php esc_html_e('Default auto logout', 'authlatch'); ?></label></th>
                    <td><input type="number" min="0" max="10080" name="magic_login_options[default_auto_logout_minutes]" id="default_auto_logout_minutes" value="<?php echo esc_attr((string) $options['default_auto_logout_minutes']); ?>"> <?php esc_html_e('minutes; 0 disables', 'authlatch'); ?></td>
                </tr>
            </table>

            <h2><?php esc_html_e('Self-Service Page', 'authlatch'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Sidebar access roles', 'authlatch'); ?></th>
                    <td>
                        <?php foreach (($wp_roles->roles ?? []) as $role_key => $role) : ?>
                            <label class="authlatch-login-checkline">
                                <input type="checkbox" name="magic_login_options[account_page_roles][]" value="<?php echo esc_attr($role_key); ?>" <?php checked(in_array($role_key, (array) ($options['account_page_roles'] ?? []), true)); ?>>
                                <?php echo esc_html(translate_user_role($role['name'])); ?>
                            </label>
                        <?php endforeach; ?>
                        <p class="description"><?php esc_html_e('Only selected roles see the AuthLatch sidebar page for their own magic links and passkeys.', 'authlatch'); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e('Passkeys', 'authlatch'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Allowed roles', 'authlatch'); ?></th>
                    <td>
                        <?php foreach (($wp_roles->roles ?? []) as $role_key => $role) : ?>
                            <label class="authlatch-login-checkline">
                                <input type="checkbox" name="magic_login_options[passkey_roles][]" value="<?php echo esc_attr($role_key); ?>" <?php checked(in_array($role_key, (array) $options['passkey_roles'], true)); ?>>
                                <?php echo esc_html(translate_user_role($role['name'])); ?>
                            </label>
                        <?php endforeach; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="max_passkeys_per_user"><?php esc_html_e('Passkeys per user', 'authlatch'); ?></label></th>
                    <td><input type="number" min="1" max="20" name="magic_login_options[max_passkeys_per_user]" id="max_passkeys_per_user" value="<?php echo esc_attr((string) $options['max_passkeys_per_user']); ?>"></td>
                </tr>
                <?php $this->select_row('passkey_user_verification', __('User verification', 'authlatch'), ['required', 'preferred', 'discouraged'], $options); ?>
                <?php $this->select_row('passkey_resident_key', __('Resident key', 'authlatch'), ['required', 'preferred', 'discouraged'], $options); ?>
            </table>

            <h2><?php esc_html_e('Branding', 'authlatch'); ?></h2>
            <table class="form-table" role="presentation">
                <?php $this->text_row('brand_name', __('Brand name', 'authlatch'), $options); ?>
                <?php $this->url_row('login_logo_url', __('Logo URL', 'authlatch'), $options); ?>
                <?php $this->color_row('button_color', __('Button color', 'authlatch'), $options); ?>
                <?php $this->color_row('button_text_color', __('Button text color', 'authlatch'), $options); ?>
                <?php $this->color_row('background_color', __('Login background', 'authlatch'), $options); ?>
            </table>

            <h2><?php esc_html_e('Login Text', 'authlatch'); ?></h2>
            <table class="form-table" role="presentation">
                <?php foreach (['magic_title', 'magic_intro', 'magic_email_label', 'magic_button_text', 'magic_sent_text', 'passkey_button_text'] as $key) : ?>
                    <?php $this->text_row($key, ucwords(str_replace('_', ' ', $key)), $options); ?>
                <?php endforeach; ?>
            </table>

            <h2><?php esc_html_e('Email Template', 'authlatch'); ?></h2>
            <table class="form-table" role="presentation">
                <?php $this->text_row('email_subject', __('Subject', 'authlatch'), $options); ?>
                <tr>
                    <th scope="row"><label for="email_body"><?php esc_html_e('Body', 'authlatch'); ?></label></th>
                    <td>
                        <textarea name="magic_login_options[email_body]" id="email_body" rows="8" class="large-text code"><?php echo esc_textarea((string) $options['email_body']); ?></textarea>
                        <p class="description"><?php esc_html_e('Placeholders: {site_name}, {display_name}, {email}, {login_link}, {expires_at}', 'authlatch'); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e('SMTP Delivery', 'authlatch'); ?></h2>
            <table class="form-table" role="presentation">
                <?php $this->checkbox_row('enable_smtp', __('Use SMTP for WordPress emails', 'authlatch'), $options); ?>
                <?php $this->text_row('smtp_host', __('SMTP host', 'authlatch'), $options); ?>
                <tr>
                    <th scope="row"><label for="smtp_port"><?php esc_html_e('SMTP port', 'authlatch'); ?></label></th>
                    <td><input type="number" min="1" max="65535" name="magic_login_options[smtp_port]" id="smtp_port" value="<?php echo esc_attr((string) $options['smtp_port']); ?>"></td>
                </tr>
                <?php $this->select_row('smtp_encryption', __('Encryption', 'authlatch'), ['tls', 'ssl', 'none'], $options); ?>
                <?php $this->checkbox_row('smtp_auth', __('SMTP authentication', 'authlatch'), $options); ?>
                <?php $this->text_row('smtp_username', __('SMTP username', 'authlatch'), $options); ?>
                <tr>
                    <th scope="row"><label for="smtp_password"><?php esc_html_e('SMTP password', 'authlatch'); ?></label></th>
                    <td>
                        <input type="password" class="regular-text" name="magic_login_options[smtp_password]" id="smtp_password" value="" autocomplete="new-password">
                        <?php if (! empty($options['smtp_password'])) : ?>
                            <p class="description"><?php esc_html_e('Password saved. Leave blank to keep it.', 'authlatch'); ?></p>
                            <label><input type="checkbox" name="magic_login_options[smtp_password_clear]" value="1"> <?php esc_html_e('Clear saved password', 'authlatch'); ?></label>
                        <?php else : ?>
                            <p class="description"><?php esc_html_e('Password is encrypted before storage with WordPress salts.', 'authlatch'); ?></p>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php $this->text_row('smtp_from_email', __('From email', 'authlatch'), $options); ?>
                <?php $this->text_row('smtp_from_name', __('From name', 'authlatch'), $options); ?>
                <tr>
                    <th scope="row"><label for="smtp_timeout"><?php esc_html_e('SMTP timeout', 'authlatch'); ?></label></th>
                    <td><input type="number" min="5" max="120" name="magic_login_options[smtp_timeout]" id="smtp_timeout" value="<?php echo esc_attr((string) $options['smtp_timeout']); ?>"> <?php esc_html_e('seconds', 'authlatch'); ?></td>
                </tr>
            </table>

            <?php submit_button(__('Save Settings', 'authlatch')); ?>
        </form>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="authlatch-login-test-smtp">
            <input type="hidden" name="action" value="magic_login_test_smtp">
            <?php wp_nonce_field('magic_login_test_smtp'); ?>
            <p class="description"><?php esc_html_e('Save SMTP settings before sending a test email.', 'authlatch'); ?></p>
            <?php submit_button(__('Send Test Email', 'authlatch'), 'secondary'); ?>
        </form>
        <?php
    }

    private function render_generate(): void
    {
        $result = $this->consume_result('generate');
        $generated_user = '';
        $generated_expiry = '';
        if (! empty($result['url'])) {
            /* translators: %s: user email address. */
            $generated_user = sprintf(__('User: %s', 'authlatch'), (string) $result['user']);
            /* translators: %s: UTC expiry datetime. */
            $generated_expiry = sprintf(__('Expires UTC: %s', 'authlatch'), (string) $result['expires_at']);
        }
        ?>
        <?php if (! empty($result['error'])) : ?>
            <div class="notice notice-error"><p><?php echo esc_html((string) $result['error']); ?></p></div>
        <?php elseif (! empty($result['url'])) : ?>
            <div class="notice notice-success">
                <p><strong><?php esc_html_e('One-time link generated.', 'authlatch'); ?></strong></p>
                <p><?php echo esc_html($generated_user); ?></p>
                <textarea readonly class="large-text code authlatch-login-generated-link" rows="3"><?php echo esc_textarea((string) $result['url']); ?></textarea>
                <p><?php echo esc_html($generated_expiry); ?></p>
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="magic_login_generate_link">
            <?php wp_nonce_field('magic_login_generate_link'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="user_identifier"><?php esc_html_e('User', 'authlatch'); ?></label></th>
                    <td><input type="text" class="regular-text" name="user_identifier" id="user_identifier" required placeholder="<?php esc_attr_e('Email, username, or user ID', 'authlatch'); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="expiry_minutes"><?php esc_html_e('Link expiry', 'authlatch'); ?></label></th>
                    <td><input type="number" min="1" max="1440" name="expiry_minutes" id="expiry_minutes" value="<?php echo esc_attr((string) options()['default_link_expiry_minutes']); ?>"> <?php esc_html_e('minutes', 'authlatch'); ?></td>
                </tr>
                <tr>
                    <th scope="row"><label for="auto_logout_minutes"><?php esc_html_e('Auto logout after', 'authlatch'); ?></label></th>
                    <td><input type="number" min="0" max="10080" name="auto_logout_minutes" id="auto_logout_minutes" value="0"> <?php esc_html_e('minutes; 0 disables', 'authlatch'); ?></td>
                </tr>
                <tr>
                    <th scope="row"><label for="redirect_to"><?php esc_html_e('Redirect after login', 'authlatch'); ?></label></th>
                    <td><input type="url" class="regular-text" name="redirect_to" id="redirect_to" value="<?php echo esc_url(admin_url()); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('IP binding', 'authlatch'); ?></th>
                    <td>
                        <label><input type="checkbox" name="bind_ip" value="1"> <?php esc_html_e('Bind link to an IP address', 'authlatch'); ?></label>
                        <input type="text" name="bind_ip_value" class="regular-text" placeholder="<?php echo esc_attr(current_ip()); ?>">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Blocked admin menus', 'authlatch'); ?></th>
                    <td>
                        <?php foreach (admin_menu_choices() as $slug => $label) : ?>
                            <label class="authlatch-login-checkline">
                                <input type="checkbox" name="deny_menus[]" value="<?php echo esc_attr($slug); ?>">
                                <?php echo esc_html($label); ?>
                            </label>
                        <?php endforeach; ?>
                        <p>
                            <input type="text" class="large-text" name="deny_menus_custom" placeholder="<?php esc_attr_e('Custom slugs, comma-separated', 'authlatch'); ?>">
                        </p>
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Generate Secure Link', 'authlatch')); ?>
        </form>
        <?php
    }

    private function render_audit(): void
    {
        global $wpdb;
        $audit_logs_table = table('audit_logs');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom audit table lookup.
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY created_at DESC LIMIT 100', $audit_logs_table)) ?: [];
        ?>
        <table class="widefat striped authlatch-login-audit">
            <thead>
                <tr>
                    <th><?php esc_html_e('Time', 'authlatch'); ?></th>
                    <th><?php esc_html_e('Event', 'authlatch'); ?></th>
                    <th><?php esc_html_e('User', 'authlatch'); ?></th>
                    <th><?php esc_html_e('Actor', 'authlatch'); ?></th>
                    <th><?php esc_html_e('Context', 'authlatch'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)) : ?>
                    <tr><td colspan="5"><?php esc_html_e('No audit events yet.', 'authlatch'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td><?php echo esc_html(get_date_from_gmt((string) $row->created_at)); ?></td>
                        <td><code><?php echo esc_html((string) $row->event); ?></code></td>
                        <td><?php echo esc_html((string) $row->user_id); ?></td>
                        <td><?php echo esc_html((string) $row->actor_id); ?></td>
                        <td><code><?php echo esc_html((string) $row->context); ?></code></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    private function checkbox_row(string $key, string $label, array $options): void
    {
        ?>
        <tr>
            <th scope="row"><?php echo esc_html($label); ?></th>
            <td><label><input type="checkbox" name="magic_login_options[<?php echo esc_attr($key); ?>]" value="1" <?php checked(! empty($options[$key])); ?>> <?php esc_html_e('Enabled', 'authlatch'); ?></label></td>
        </tr>
        <?php
    }

    private function text_row(string $key, string $label, array $options): void
    {
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td><input type="text" class="regular-text" name="magic_login_options[<?php echo esc_attr($key); ?>]" id="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr((string) ($options[$key] ?? '')); ?>"></td>
        </tr>
        <?php
    }

    private function url_row(string $key, string $label, array $options): void
    {
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td><input type="url" class="regular-text" name="magic_login_options[<?php echo esc_attr($key); ?>]" id="<?php echo esc_attr($key); ?>" value="<?php echo esc_url((string) ($options[$key] ?? '')); ?>"></td>
        </tr>
        <?php
    }

    private function color_row(string $key, string $label, array $options): void
    {
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td><input type="color" name="magic_login_options[<?php echo esc_attr($key); ?>]" id="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr((string) ($options[$key] ?? '#000000')); ?>"></td>
        </tr>
        <?php
    }

    private function select_row(string $key, string $label, array $choices, array $options): void
    {
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td>
                <select name="magic_login_options[<?php echo esc_attr($key); ?>]" id="<?php echo esc_attr($key); ?>">
                    <?php foreach ($choices as $choice) : ?>
                        <option value="<?php echo esc_attr($choice); ?>" <?php selected((string) $options[$key], $choice); ?>><?php echo esc_html(ucfirst($choice)); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <?php
    }

    private function resolve_user(string $identifier): ?\WP_User
    {
        $identifier = trim(sanitize_text_field(wp_unslash($identifier)));
        if ($identifier === '') {
            return null;
        }

        if (ctype_digit($identifier)) {
            $user = get_user_by('id', (int) $identifier);
            if ($user instanceof \WP_User) {
                return $user;
            }
        }

        if (is_email($identifier)) {
            $user = get_user_by('email', sanitize_email($identifier));
            if ($user instanceof \WP_User) {
                return $user;
            }
        }

        $user = get_user_by('login', sanitize_user($identifier));
        return $user instanceof \WP_User ? $user : null;
    }

    private function input_value(int $type, string $key): string
    {
        $value = filter_input($type, $key, FILTER_UNSAFE_RAW);
        if (! is_scalar($value)) {
            return '';
        }

        return sanitize_text_field(wp_unslash((string) $value));
    }

    private function post_array(string $key): array
    {
        $value = filter_input(INPUT_POST, $key, FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY);
        if (! is_array($value)) {
            return [];
        }

        return (array) wp_unslash($value);
    }

    private function sanitize_settings_input(array $input): array
    {
        $clean = [];

        foreach ($input as $key => $value) {
            $key = sanitize_key((string) $key);
            if ($key === '') {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitize_settings_input($value);
                continue;
            }

            $value = (string) $value;
            if ($key === 'email_body') {
                $clean[$key] = sanitize_textarea_field($value);
            } elseif (str_contains($key, 'url')) {
                $clean[$key] = esc_url_raw($value);
            } else {
                $clean[$key] = sanitize_text_field($value);
            }
        }

        return $clean;
    }

    private function store_result(array $result, string $scope = 'admin'): void
    {
        set_transient('magic_login_admin_result_' . sanitize_key($scope) . '_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS);
    }

    private function consume_result(string $scope = 'admin'): array
    {
        $key = 'magic_login_admin_result_' . sanitize_key($scope) . '_' . get_current_user_id();
        $result = get_transient($key);
        delete_transient($key);
        return is_array($result) ? $result : [];
    }
}
