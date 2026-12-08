<?php
/**
 * Settings sanitization.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Settings
{
    public static function sanitize(array $input): array
    {
        $defaults = defaults();
        $existing = options();
        $clean = [];

        foreach (['enable_magic_links', 'enable_passkeys', 'password_login_enabled', 'allow_admin_password_login', 'single_session_enabled', 'enable_smtp', 'smtp_auth'] as $key) {
            $clean[$key] = empty($input[$key]) ? 0 : 1;
        }

        $clean['default_link_expiry_minutes'] = validate_minutes($input['default_link_expiry_minutes'] ?? null, $defaults['default_link_expiry_minutes'], 1, 1440);
        $clean['default_auto_logout_minutes'] = validate_minutes($input['default_auto_logout_minutes'] ?? null, $defaults['default_auto_logout_minutes'], 0, 10080);
        $clean['brand_name'] = sanitize_text_setting($input['brand_name'] ?? '', 120);
        $clean['login_logo_url'] = sanitize_url_setting($input['login_logo_url'] ?? '');
        $clean['button_color'] = sanitize_color((string) ($input['button_color'] ?? ''), $defaults['button_color']);
        $clean['button_text_color'] = sanitize_color((string) ($input['button_text_color'] ?? ''), $defaults['button_text_color']);
        $clean['background_color'] = sanitize_color((string) ($input['background_color'] ?? ''), $defaults['background_color']);

        foreach (['magic_title', 'magic_intro', 'magic_email_label', 'magic_button_text', 'magic_sent_text', 'passkey_button_text'] as $key) {
            $clean[$key] = sanitize_text_setting($input[$key] ?? $defaults[$key], 500);
        }

        $clean['email_subject'] = sanitize_text_setting($input['email_subject'] ?? $defaults['email_subject'], 200);
        $clean['email_body'] = sanitize_text_setting($input['email_body'] ?? $defaults['email_body'], 4000);
        $clean['smtp_host'] = sanitize_text_setting($input['smtp_host'] ?? '', 255);
        $clean['smtp_port'] = validate_minutes($input['smtp_port'] ?? null, $defaults['smtp_port'], 1, 65535);
        $clean['smtp_encryption'] = self::enum($input['smtp_encryption'] ?? '', ['none', 'ssl', 'tls'], $defaults['smtp_encryption']);
        $clean['smtp_username'] = sanitize_text_setting($input['smtp_username'] ?? '', 255);
        $clean['smtp_from_email'] = sanitize_email(wp_unslash((string) ($input['smtp_from_email'] ?? '')));
        $clean['smtp_from_name'] = sanitize_text_setting($input['smtp_from_name'] ?? '', 120);
        $clean['smtp_timeout'] = validate_minutes($input['smtp_timeout'] ?? null, $defaults['smtp_timeout'], 5, 120);
        $password = isset($input['smtp_password']) ? (string) wp_unslash($input['smtp_password']) : '';
        if (! empty($input['smtp_password_clear'])) {
            $clean['smtp_password'] = '';
        } elseif ($password !== '') {
            $clean['smtp_password'] = encrypt_secret($password);
        } else {
            $clean['smtp_password'] = (string) ($existing['smtp_password'] ?? '');
        }
        $clean['passkey_roles'] = self::sanitize_roles($input['passkey_roles'] ?? []);
        $clean['account_page_roles'] = self::sanitize_roles($input['account_page_roles'] ?? []);
        $clean['max_passkeys_per_user'] = validate_minutes($input['max_passkeys_per_user'] ?? null, $defaults['max_passkeys_per_user'], 1, 20);
        $clean['passkey_user_verification'] = self::enum($input['passkey_user_verification'] ?? '', ['required', 'preferred', 'discouraged'], $defaults['passkey_user_verification']);
        $clean['passkey_resident_key'] = self::enum($input['passkey_resident_key'] ?? '', ['required', 'preferred', 'discouraged'], $defaults['passkey_resident_key']);

        return wp_parse_args($clean, $defaults);
    }

    private static function sanitize_roles($roles): array
    {
        global $wp_roles;

        $roles = is_array($roles) ? $roles : [];
        $valid = array_keys($wp_roles->roles ?? []);
        $clean = [];

        foreach ($roles as $role) {
            $role = sanitize_key((string) $role);
            if (in_array($role, $valid, true)) {
                $clean[] = $role;
            }
        }

        return array_values(array_unique($clean));
    }

    private static function enum(string $value, array $allowed, string $fallback): string
    {
        $value = sanitize_key($value);
        return in_array($value, $allowed, true) ? $value : $fallback;
    }
}
