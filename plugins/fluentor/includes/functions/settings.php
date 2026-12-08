<?php

/**
 * General Helper Functions
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (!defined('FLUENTOR_DEFAULT_MAX_BACKUPS')) {
    define('FLUENTOR_DEFAULT_MAX_BACKUPS', 5);
}

if (!defined('FLUENTOR_DEFAULT_DEBUG_LOG_RETENTION')) {
    define('FLUENTOR_DEFAULT_DEBUG_LOG_RETENTION', 5000);
}

if (!defined('FLUENTOR_DEFAULT_HISTORY_LOG_RETENTION')) {
    define('FLUENTOR_DEFAULT_HISTORY_LOG_RETENTION', 5000);
}


/**
 * Functions — Configuration limits and option helpers
 *
 * @package Fluentor
 */

/**
 * Return the key used to encrypt sensitive secrets at rest (e.g. AI provider API keys).
 *
 * A dedicated constant wins over the shared AUTH_SALT so hosts can rotate the
 * plugin encryption key independently. Changing the key invalidates previously
 * stored encrypted secrets.
 *
 * @return string
 */
function fluentor_get_secret_encryption_key()
{
    if (defined('FLUENTOR_ENCRYPTION_KEY') && FLUENTOR_ENCRYPTION_KEY !== '') {
        return (string) FLUENTOR_ENCRYPTION_KEY;
    }

    return wp_salt('auth');
}


/**
 * Encrypt a sensitive string for storage at rest.
 *
 * Uses AES-256-CBC when OpenSSL is available and falls back to a reversible
 * base64 marker when it is not (non-plaintext, but not strong encryption).
 * Returns '' for empty input. Values are prefixed so decryption can detect the
 * format and so legacy plaintext values can be identified for migration.
 *
 * @param string $plain Plain text secret.
 * @return string Encrypted/encoded value with format marker, or ''.
 */
function fluentor_encrypt_secret($plain)
{
    $plain = is_scalar($plain) ? (string) $plain : '';
    if ($plain === '') {
        return '';
    }

    if (!function_exists('openssl_encrypt')) {
        return 'fluentor_b64:' . base64_encode($plain);
    }

    $iv = openssl_random_pseudo_bytes(16);
    $ciphertext = openssl_encrypt($plain, 'AES-256-CBC', substr(hash('sha256', fluentor_get_secret_encryption_key(), true), 0, 32), OPENSSL_RAW_DATA, $iv);
    if ($ciphertext === false) {
        return 'fluentor_b64:' . base64_encode($plain);
    }

    return 'fluentor_v1:' . base64_encode($iv . $ciphertext);
}


/**
 * Decrypt a stored secret back to plain text.
 *
 * Understands the 'fluentor_v1:' (AES-256-CBC) and 'fluentor_b64:' (fallback)
 * markers. Unprefixed values are treated as legacy plaintext and returned as-is
 * so pre-upgrade installs keep working until their keys are re-saved.
 *
 * @param string $stored Stored secret value.
 * @return string Plain text secret, or '' when it cannot be decoded.
 */
function fluentor_decrypt_secret($stored)
{
    if (!is_string($stored) || $stored === '') {
        return '';
    }

    if (strpos($stored, 'fluentor_v1:') === 0) {
        if (!function_exists('openssl_decrypt')) {
            return '';
        }
        $raw = base64_decode(substr($stored, strlen('fluentor_v1:')), true);
        if ($raw === false || strlen($raw) < 17) {
            return '';
        }
        $iv = substr($raw, 0, 16);
        $ciphertext = substr($raw, 16);
        $plain = openssl_decrypt($ciphertext, 'AES-256-CBC', substr(hash('sha256', fluentor_get_secret_encryption_key(), true), 0, 32), OPENSSL_RAW_DATA, $iv);
        return is_string($plain) ? $plain : '';
    }

    if (strpos($stored, 'fluentor_b64:') === 0) {
        $decoded = base64_decode(substr($stored, strlen('fluentor_b64:')), true);
        return $decoded !== false ? $decoded : '';
    }

    // Legacy plaintext.
    return $stored;
}


/**
 * Whether a stored secret uses a plugin-known encrypted/encoded marker.
 *
 * @param string $stored Stored secret value.
 * @return bool
 */
function fluentor_is_encrypted_secret($stored)
{
    return is_string($stored)
        && (strpos($stored, 'fluentor_v1:') === 0 || strpos($stored, 'fluentor_b64:') === 0);
}


/**
 * Build a masked display value for a stored secret (never exposes the full key).
 *
 * @param string $stored Stored secret value.
 * @return string Masked representation, or '' when nothing is stored.
 */
function fluentor_get_masked_secret($stored)
{
    $plain = fluentor_decrypt_secret($stored);
    if ($plain === '') {
        return '';
    }

    return '••••••••' . substr($plain, -4);
}


/**
 * Resolve an integer plugin limit from an option with a fallback constant.
 *
 * @param string $option_name Option name.
 * @param int    $default Default value.
 * @param int    $minimum Minimum accepted value.
 * @return int
 */
function fluentor_get_integer_limit_option($option_name, $default, $minimum = 1)
{
    $value = get_option($option_name, $default);
    $value = is_numeric($value) ? (int) $value : (int) $default;

    return max((int) $minimum, $value);
}


/**
 * Get the backup retention limit.
 *
 * @return int
 */
function fluentor_get_backup_retention_limit()
{
    return max(1, (int) apply_filters('fluentor_backup_retention_limit', FLUENTOR_DEFAULT_MAX_BACKUPS));
}


/**
 * Get the maximum number of debug log rows to retain.
 *
 * @return int
 */
function fluentor_get_debug_log_retention_limit()
{
    $default = (int) apply_filters('fluentor_default_debug_log_retention', FLUENTOR_DEFAULT_DEBUG_LOG_RETENTION);

    return fluentor_get_integer_limit_option('fluentor_debug_log_retention_limit', $default);
}


/**
 * Get the maximum number of history rows to retain.
 *
 * @return int
 */
function fluentor_get_history_log_retention_limit()
{
    $default = (int) apply_filters('fluentor_default_history_log_retention', FLUENTOR_DEFAULT_HISTORY_LOG_RETENTION);

    return fluentor_get_integer_limit_option('fluentor_history_log_retention_limit', $default);
}
