<?php
/**
 * Shared helpers.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

const CAPABILITY = 'manage_magic_login';
const OPTION_NAME = 'magic_login_options';

function defaults(): array
{
    return [
        'enable_magic_links' => 1,
        'enable_passkeys' => 1,
        'password_login_enabled' => 1,
        'allow_admin_password_login' => 1,
        'single_session_enabled' => 1,
        'default_link_expiry_minutes' => 15,
        'default_auto_logout_minutes' => 0,
        'brand_name' => 'AuthLatch',
        'login_logo_url' => '',
        'button_color' => '#0f766e',
        'button_text_color' => '#ffffff',
        'background_color' => '#eef7f5',
        'magic_title' => 'Secure passwordless sign-in',
        'magic_intro' => 'Enter your username or email to receive a one-time login link.',
        'magic_email_label' => 'Username or email address',
        'magic_button_text' => 'Send login link',
        'magic_sent_text' => 'If an account exists, a secure login link has been sent.',
        'passkey_button_text' => 'Sign in with passkey',
        'email_subject' => 'Your login link for {site_name}',
        'email_body' => "Hi {display_name},\n\nUse this one-time link to sign in:\n{login_link}\n\nThis link expires at {expires_at}.\n\nIf you did not request this, ignore this email.",
        'enable_smtp' => 0,
        'smtp_host' => '',
        'smtp_port' => 587,
        'smtp_encryption' => 'tls',
        'smtp_auth' => 1,
        'smtp_username' => '',
        'smtp_password' => '',
        'smtp_from_email' => '',
        'smtp_from_name' => '',
        'smtp_timeout' => 15,
        'passkey_roles' => ['administrator'],
        'account_page_roles' => ['administrator'],
        'max_passkeys_per_user' => 3,
        'passkey_user_verification' => 'preferred',
        'passkey_resident_key' => 'required',
    ];
}

function options(): array
{
    $stored = get_option(OPTION_NAME, []);
    return wp_parse_args(is_array($stored) ? $stored : [], defaults());
}

function option_bool(string $key): bool
{
    $options = options();
    return ! empty($options[$key]);
}

function table(string $suffix): string
{
    global $wpdb;
    return $wpdb->prefix . 'magic_login_' . $suffix;
}

function db_table(string $suffix): string
{
    return esc_sql(table($suffix));
}

function now_ts(): int
{
    return (int) current_time('timestamp', true);
}

function db_datetime(?int $timestamp = null): string
{
    return gmdate('Y-m-d H:i:s', $timestamp ?? now_ts());
}

function hmac(string $value): string
{
    return hash_hmac('sha256', $value, wp_salt('auth'));
}

function random_hex(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

function current_ip(): string
{
    $raw = filter_input(INPUT_SERVER, 'REMOTE_ADDR', FILTER_UNSAFE_RAW);
    $ip = is_scalar($raw) ? sanitize_text_field(wp_unslash((string) $raw)) : '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function ip_hash(?string $ip = null): string
{
    $ip = $ip ?? current_ip();
    return $ip === '' ? '' : hmac($ip);
}

function clean_key_list($value): array
{
    $items = is_array($value) ? $value : explode(',', (string) $value);
    $clean = [];

    foreach ($items as $item) {
        $item = sanitize_text_field(wp_unslash((string) $item));
        $item = trim($item);
        if ($item === '') {
            continue;
        }
        if (strlen($item) > 120) {
            $item = substr($item, 0, 120);
        }
        $clean[] = $item;
    }

    return array_values(array_unique($clean));
}

function validate_minutes($value, int $default, int $min, int $max): int
{
    $value = is_numeric($value) ? (int) $value : $default;
    return max($min, min($max, $value));
}

function sanitize_text_setting($value, int $max = 500): string
{
    $value = sanitize_textarea_field(wp_unslash((string) $value));
    return mb_substr($value, 0, $max);
}

function sanitize_url_setting($value): string
{
    $value = trim((string) wp_unslash($value));
    return $value === '' ? '' : esc_url_raw($value);
}

function sanitize_color(string $value, string $fallback): string
{
    $clean = sanitize_hex_color($value);
    return $clean ?: $fallback;
}

function encrypt_secret(string $secret): string
{
    if ($secret === '' || ! function_exists('openssl_encrypt')) {
        return '';
    }

    $iv = random_bytes(16);
    $key = hash('sha256', wp_salt('secure_auth'), true);
    $cipher = openssl_encrypt($secret, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if (! is_string($cipher)) {
        return '';
    }

    $mac = hash_hmac('sha256', $iv . $cipher, $key, true);
    return 'v1:' . base64_encode($iv) . ':' . base64_encode($cipher) . ':' . base64_encode($mac);
}

function decrypt_secret(string $stored): string
{
    if ($stored === '' || ! str_starts_with($stored, 'v1:') || ! function_exists('openssl_decrypt')) {
        return '';
    }

    $parts = explode(':', $stored);
    if (count($parts) !== 4) {
        return '';
    }

    $iv = base64_decode($parts[1], true);
    $cipher = base64_decode($parts[2], true);
    $mac = base64_decode($parts[3], true);
    if (! is_string($iv) || ! is_string($cipher) || ! is_string($mac)) {
        return '';
    }

    $key = hash('sha256', wp_salt('secure_auth'), true);
    $expected = hash_hmac('sha256', $iv . $cipher, $key, true);
    if (! hash_equals($expected, $mac)) {
        return '';
    }

    $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return is_string($plain) ? $plain : '';
}

function passkey_library_available(): bool
{
    return class_exists('\\lbuchs\\WebAuthn\\WebAuthn');
}

function user_can_use_passkeys(\WP_User $user): bool
{
    $options = options();
    $allowed_roles = array_map('sanitize_key', (array) ($options['passkey_roles'] ?? []));

    if (empty($allowed_roles)) {
        return false;
    }

    return count(array_intersect($allowed_roles, (array) $user->roles)) > 0;
}

function user_can_access_account_page(\WP_User $user): bool
{
    $options = options();
    $allowed_roles = array_map('sanitize_key', (array) ($options['account_page_roles'] ?? []));

    if (empty($allowed_roles)) {
        return false;
    }

    return count(array_intersect($allowed_roles, (array) $user->roles)) > 0;
}

function b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function b64url_decode(string $data): string
{
    $decoded = base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4), true);
    return $decoded === false ? '' : $decoded;
}

function base64_decode_strict($value): string
{
    if (! is_string($value) || strlen($value) > 20000) {
        return '';
    }

    $decoded = base64_decode($value, true);
    return $decoded === false ? '' : $decoded;
}

function rate_limit(string $bucket, int $limit, int $window): bool
{
    $key = 'magic_login_rl_' . hmac($bucket);
    $count = (int) get_transient($key);

    if ($count >= $limit) {
        return false;
    }

    set_transient($key, $count + 1, $window);
    return true;
}

function audit(string $event, int $user_id = 0, array $context = []): void
{
    global $wpdb;

    $safe_context = [];
    foreach ($context as $key => $value) {
        $safe_key = sanitize_key((string) $key);
        if ($safe_key === '') {
            continue;
        }
        if (is_scalar($value) || $value === null) {
            $safe_context[$safe_key] = is_string($value) ? mb_substr(sanitize_text_field($value), 0, 500) : $value;
        }
    }

    $audit_logs_table = db_table('audit_logs');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- AuthLatch writes security audit events to a custom table.
    $wpdb->insert(
        $audit_logs_table,
        [
            'event' => sanitize_key($event),
            'user_id' => max(0, $user_id),
            'actor_id' => get_current_user_id(),
            'ip_hash' => ip_hash(),
            'created_at' => db_datetime(),
            'context' => wp_json_encode($safe_context),
        ],
        ['%s', '%d', '%d', '%s', '%s', '%s']
    );
}

function admin_menu_choices(): array
{
    return [
        'index.php' => __('Dashboard', 'authlatch'),
        'edit.php' => __('Posts', 'authlatch'),
        'upload.php' => __('Media', 'authlatch'),
        'edit.php?post_type=page' => __('Pages', 'authlatch'),
        'edit-comments.php' => __('Comments', 'authlatch'),
        'themes.php' => __('Appearance', 'authlatch'),
        'plugins.php' => __('Plugins', 'authlatch'),
        'users.php' => __('Users', 'authlatch'),
        'tools.php' => __('Tools', 'authlatch'),
        'options-general.php' => __('Settings', 'authlatch'),
    ];
}
