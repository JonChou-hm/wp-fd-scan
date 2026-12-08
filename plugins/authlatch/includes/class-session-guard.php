<?php
/**
 * Session hardening and admin-scope restrictions.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Session_Guard
{
    private const USER_META = '_magic_login_session_restrictions';

    public function hooks(): void
    {
        add_action('set_auth_cookie', [$this, 'enforce_single_session_from_cookie'], 20, 6);
        add_action('init', [$this, 'enforce_session_restrictions'], 1);
        add_action('admin_menu', [$this, 'remove_denied_admin_menus'], PHP_INT_MAX);
        add_action('admin_init', [$this, 'block_denied_admin_page']);
    }

    public function login_user(int $user_id, bool $remember = false, array $restrictions = [])
    {
        $user = get_user_by('id', $user_id);
        if (! $user instanceof \WP_User) {
            return new \WP_Error('magic_login_user_missing', __('User does not exist.', 'authlatch'));
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Runs core authentication validation filters before passwordless login.
        $authenticated = apply_filters('wp_authenticate_user', $user, null);
        if (is_wp_error($authenticated)) {
            return $authenticated;
        }

        if (! $authenticated instanceof \WP_User) {
            return new \WP_Error('magic_login_user_missing', __('User does not exist.', 'authlatch'));
        }

        $user = $authenticated;
        $user_id = (int) $user->ID;

        if (option_bool('single_session_enabled')) {
            \WP_Session_Tokens::get_instance($user_id)->destroy_all();
        }

        $captured_token = '';
        $capture = static function ($auth_cookie, $expire, $expiration, $cookie_user_id, $scheme, $token) use (&$captured_token, $user_id): void {
            if ((int) $cookie_user_id === $user_id && is_string($token)) {
                $captured_token = $token;
            }
        };

        add_action('set_auth_cookie', $capture, 10, 6);
        // Passwordless login reaches this point only after a one-time token or WebAuthn assertion has been validated.
        wp_set_auth_cookie($user_id, $remember, is_ssl());
        remove_action('set_auth_cookie', $capture, 10);

        if ($captured_token !== '' && ! empty($restrictions)) {
            $this->store_restrictions($user_id, $captured_token, $restrictions);
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Fires the core wp_login action after passwordless login.
        do_action('wp_login', $user->user_login, $user);
        audit('user_logged_in_passwordless', $user_id);

        return true;
    }

    public function enforce_single_session_from_cookie($auth_cookie, int $expire, int $expiration, int $user_id, string $scheme, string $token): void
    {
        if (! option_bool('single_session_enabled') || $user_id <= 0 || $token === '') {
            return;
        }

        \WP_Session_Tokens::get_instance($user_id)->destroy_others($token);
    }

    public function enforce_session_restrictions(): void
    {
        if (! is_user_logged_in()) {
            return;
        }

        $restrictions = $this->current_restrictions();
        if (empty($restrictions)) {
            return;
        }

        if (! empty($restrictions['ip_hash']) && ! hash_equals((string) $restrictions['ip_hash'], ip_hash())) {
            audit('session_ip_mismatch', get_current_user_id());
            $this->end_current_session('magic_login_ip_mismatch');
        }

        if (! empty($restrictions['auto_logout_at']) && strtotime((string) $restrictions['auto_logout_at']) <= now_ts()) {
            audit('session_auto_logout', get_current_user_id());
            $this->end_current_session('magic_login_expired');
        }
    }

    public function remove_denied_admin_menus(): void
    {
        if (! is_admin() || ! is_user_logged_in()) {
            return;
        }

        $denied = $this->denied_menus();
        if (empty($denied)) {
            return;
        }

        foreach ($denied as $slug) {
            remove_menu_page($slug);
            remove_submenu_page($slug, $slug);
        }

        global $submenu;
        foreach ((array) $submenu as $parent => $items) {
            foreach ((array) $items as $item) {
                if (! empty($item[2]) && $this->is_denied_slug((string) $item[2], $denied)) {
                    remove_submenu_page((string) $parent, (string) $item[2]);
                }
            }
        }
    }

    public function block_denied_admin_page(): void
    {
        if (! is_admin() || wp_doing_ajax() || ! is_user_logged_in()) {
            return;
        }

        $slug = $this->current_admin_slug();
        if ($slug === '') {
            return;
        }

        if ($this->is_denied_slug($slug, $this->denied_menus())) {
            audit('admin_menu_denied', get_current_user_id(), ['slug' => $slug]);
            wp_die(esc_html__('This admin area is blocked for this login session.', 'authlatch'), '', ['response' => 403]);
        }
    }

    private function store_restrictions(int $user_id, string $token, array $restrictions): void
    {
        $all = get_user_meta($user_id, self::USER_META, true);
        $all = is_array($all) ? $all : [];
        $key = hmac($token);

        $all[$key] = [
            'deny_menus' => clean_key_list($restrictions['deny_menus'] ?? []),
            'auto_logout_at' => sanitize_text_field((string) ($restrictions['auto_logout_at'] ?? '')),
            'ip_hash' => sanitize_text_field((string) ($restrictions['ip_hash'] ?? '')),
            'created_at' => db_datetime(),
        ];

        update_user_meta($user_id, self::USER_META, $all);
    }

    private function current_restrictions(): array
    {
        $token = wp_get_session_token();
        if ($token === '') {
            return [];
        }

        $all = get_user_meta(get_current_user_id(), self::USER_META, true);
        $all = is_array($all) ? $all : [];
        $key = hmac($token);

        return isset($all[$key]) && is_array($all[$key]) ? $all[$key] : [];
    }

    private function denied_menus(): array
    {
        $restrictions = $this->current_restrictions();
        return clean_key_list($restrictions['deny_menus'] ?? []);
    }

    private function current_admin_slug(): string
    {
        global $pagenow;

        $page = sanitize_key($this->input_value(INPUT_GET, 'page'));
        if ($page !== '') {
            return $page;
        }

        $slug = (string) $pagenow;
        $post_type = sanitize_key($this->input_value(INPUT_GET, 'post_type'));

        if ($slug === 'post.php' || $slug === 'post-new.php') {
            $post_id = absint($this->input_value(INPUT_GET, 'post'));
            if ($post_id > 0) {
                $post_type = get_post_type($post_id) ?: $post_type;
            }
            return $post_type && $post_type !== 'post' ? 'edit.php?post_type=' . $post_type : 'edit.php';
        }

        if ($slug === 'edit.php' && $post_type !== '' && $post_type !== 'post') {
            return 'edit.php?post_type=' . $post_type;
        }

        return sanitize_text_field($slug);
    }

    private function input_value(int $type, string $key): string
    {
        $value = filter_input($type, $key, FILTER_UNSAFE_RAW);
        if (! is_scalar($value)) {
            return '';
        }

        return sanitize_text_field(wp_unslash((string) $value));
    }

    private function is_denied_slug(string $slug, array $denied): bool
    {
        if (in_array($slug, $denied, true)) {
            return true;
        }

        if (str_contains($slug, '?')) {
            return in_array(strtok($slug, '?'), $denied, true);
        }

        return false;
    }

    private function end_current_session(string $reason): void
    {
        if (function_exists('wp_destroy_current_session')) {
            wp_destroy_current_session();
        }

        wp_clear_auth_cookie();

        if (defined('REST_REQUEST') && REST_REQUEST) {
            wp_send_json_error(['code' => $reason], 401);
        }

        wp_safe_redirect(add_query_arg('magic_login', $reason, wp_login_url()));
        exit;
    }
}
