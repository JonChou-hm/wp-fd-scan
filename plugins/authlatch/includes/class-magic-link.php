<?php
/**
 * Public magic-link flow.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Magic_Link
{
    public function __construct(
        private Token_Store $tokens,
        private Email $email,
        private Session_Guard $sessions
    ) {
    }

    public function hooks(): void
    {
        add_action('login_form_magic_login_request', [$this, 'handle_request']);
        add_action('login_form_magic_login', [$this, 'handle_login']);
        add_filter('authenticate', [$this, 'gate_password_auth'], 100, 3);
    }

    public function handle_request(): void
    {
        $method = sanitize_key($this->input_value(INPUT_SERVER, 'REQUEST_METHOD'));
        if (! option_bool('enable_magic_links') || $method !== 'POST') {
            wp_safe_redirect(wp_login_url());
            exit;
        }

        $redirect = add_query_arg('magic_login', 'sent', wp_login_url());
        $nonce = $this->input_value(INPUT_POST, 'magic_login_nonce');

        if (! wp_verify_nonce($nonce, 'magic_login_request')) {
            wp_safe_redirect(add_query_arg('magic_login', 'invalid', wp_login_url()));
            exit;
        }

        $identifier = $this->input_value(INPUT_POST, 'magic_login_login');
        if ($identifier === '') {
            $identifier = $this->input_value(INPUT_POST, 'magic_login_email');
        }
        $identifier = trim(mb_substr($identifier, 0, 100));
        $bucket = current_ip() . '|' . strtolower($identifier);

        if ($identifier === '' || ! rate_limit($bucket, 5, 15 * MINUTE_IN_SECONDS)) {
            wp_safe_redirect($redirect);
            exit;
        }

        $user = null;
        if (is_email($identifier)) {
            $user = get_user_by('email', sanitize_email($identifier));
        } else {
            $login = sanitize_user($identifier, true);
            if ($login !== '') {
                $user = get_user_by('login', $login);
            }
        }

        if ($user instanceof \WP_User) {
            $options = options();
            $token = $this->tokens->create(
                (int) $user->ID,
                (int) $options['default_link_expiry_minutes'],
                0,
                '',
                admin_url(),
                [],
                (int) $options['default_auto_logout_minutes']
            );

            if (empty($token['error'])) {
                $this->email->send_magic_link($user, (string) $token['url'], (string) $token['expires_at']);
            }
        }

        wp_safe_redirect($redirect);
        exit;
    }

    public function handle_login(): void
    {
        if (! option_bool('enable_magic_links')) {
            wp_safe_redirect(wp_login_url());
            exit;
        }

        if (! rate_limit('consume|' . current_ip(), 30, 10 * MINUTE_IN_SECONDS)) {
            wp_safe_redirect(add_query_arg('magic_login', 'rate_limited', wp_login_url()));
            exit;
        }

        $selector = $this->input_value(INPUT_GET, 'selector');
        $validator = $this->input_value(INPUT_GET, 'validator');
        $row = $this->tokens->consume($selector, $validator);

        if (is_wp_error($row)) {
            wp_safe_redirect(add_query_arg('magic_login', rawurlencode($row->get_error_code()), wp_login_url()));
            exit;
        }

        $deny_menus = json_decode((string) ($row->deny_menus ?? '[]'), true);
        $restrictions = [
            'deny_menus' => is_array($deny_menus) ? $deny_menus : [],
            'auto_logout_at' => (string) ($row->auto_logout_at ?? ''),
            'ip_hash' => (string) ($row->ip_hash ?? ''),
        ];

        $login = $this->sessions->login_user((int) $row->user_id, false, $restrictions);
        if (is_wp_error($login)) {
            wp_safe_redirect(add_query_arg('magic_login', rawurlencode($login->get_error_code()), wp_login_url()));
            exit;
        }

        $redirect = wp_validate_redirect((string) $row->redirect_to, admin_url());
        wp_safe_redirect($redirect ?: admin_url());
        exit;
    }

    public function gate_password_auth($user, string $username, string $password)
    {
        if (option_bool('password_login_enabled') || is_wp_error($user) || ! $user instanceof \WP_User) {
            return $user;
        }

        if (option_bool('allow_admin_password_login') && user_can($user, 'manage_options')) {
            return $user;
        }

        audit('password_login_blocked', (int) $user->ID);
        return new \WP_Error(
            'magic_login_password_disabled',
            __('Password login is disabled. Use a magic link or passkey.', 'authlatch')
        );
    }

    private function input_value(int $type, string $key): string
    {
        $value = filter_input($type, $key, FILTER_UNSAFE_RAW);
        if (! is_scalar($value)) {
            return '';
        }

        return sanitize_text_field(wp_unslash((string) $value));
    }
}
