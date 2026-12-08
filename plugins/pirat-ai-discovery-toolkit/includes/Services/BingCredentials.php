<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\AdminLanguage;

if (!defined('ABSPATH')) {
    exit;
}

/** Authenticated encryption boundary for the Bing credential option. */
final class BingCredentials
{
    private static function stored(): string
    {
        $stored = get_option('aist_bing_api_key', '');
        return is_string($stored) ? $stored : '';
    }

    private static function available(): bool
    {
        $available = function_exists('openssl_encrypt') && function_exists('openssl_decrypt');
        if (!$available) {
            return false;
        }

        // The filter can only reduce availability. It can never bypass missing OpenSSL.
        if (function_exists('apply_filters')) {
            return (bool) apply_filters('aist_bing_credentials_crypto_available', true);
        }

        return true;
    }

    /** Blank input preserves the previous option; failed writes never create plaintext. */
    public static function sanitize(mixed $value): string
    {
        $previous = self::stored();
        if (!is_string($value)) {
            self::save_error();
            return $previous;
        }
        $value = trim($value);
        if ($value === '') {
            return $previous;
        }
        if (!self::available()) {
            self::save_error();
            return $previous;
        }
        try {
            $key = hash('sha256', wp_salt('auth'), true);
            $iv = random_bytes(16);
            $cipher = openssl_encrypt($value, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
            if (!is_string($cipher) || $cipher === '') {
                self::save_error();
                return $previous;
            }
            $mac = hash_hmac('sha256', $iv . $cipher, $key, true);
            return 'aistenc:' . base64_encode($iv . $mac . $cipher);
        } catch (\Throwable) {
            self::save_error();
            return $previous;
        }
    }

    private static function save_error(): void
    {
        add_settings_error('aist_bing_api_key', 'aist_bing_key_not_saved', AdminLanguage::text('bing_key_save_failed'), 'error');
    }

    public static function read(): string
    {
        return self::decrypt(self::stored());
    }

    private static function decrypt(string $stored): string
    {
        // Legacy Base64 and raw options are deliberately unusable until admin re-entry.
        if (!str_starts_with($stored, 'aistenc:') || !self::available()) {
            return '';
        }
        try {
            $payload = base64_decode(substr($stored, 8), true);
            if (!is_string($payload) || strlen($payload) < 64) {
                return '';
            }
            $iv = substr($payload, 0, 16);
            $mac = substr($payload, 16, 32);
            $cipher = substr($payload, 48);
            if (strlen($cipher) % 16 !== 0) {
                return '';
            }
            $key = hash('sha256', wp_salt('auth'), true);
            $expected = hash_hmac('sha256', $iv . $cipher, $key, true);
            if (!hash_equals($mac, $expected)) {
                return '';
            }
            $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
            return is_string($plain) ? $plain : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /** A usable encrypted credential is the only state that may appear connected. */
    public static function status(): string
    {
        $stored = self::stored();
        if ($stored === '') {
            return 'missing';
        }
        if (!str_starts_with($stored, 'aistenc:')) {
            return 'legacy';
        }
        if (!self::available()) {
            return 'unavailable';
        }
        return self::decrypt($stored) !== '' ? 'encrypted' : 'invalid';
    }

    public static function status_label(): string
    {
        return AdminLanguage::text('bing_key_state_' . self::status());
    }
}
