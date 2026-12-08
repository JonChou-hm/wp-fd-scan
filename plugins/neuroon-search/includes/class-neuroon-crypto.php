<?php
/**
 * Neuroon Crypto Utility
 *
 * Provides encryption/decryption for sensitive data like API keys.
 * Uses AES-256-CBC with WordPress AUTH_KEY as the encryption key.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Crypto {

    const CIPHER = 'aes-256-cbc';
    const PREFIX = 'enc:';

    /**
     * Check if OpenSSL is available
     *
     * @return bool True if OpenSSL functions are available
     */
    public static function is_available() {
        return function_exists('openssl_encrypt') && function_exists('openssl_decrypt');
    }

    /**
     * Get encryption key derived from WordPress AUTH_KEY
     *
     * @return string 32-byte encryption key
     */
    public static function is_encryption_available() {
        return extension_loaded('openssl');
    }

    public static function is_using_fallback_key() {
        return !(defined('AUTH_KEY') && AUTH_KEY !== '');
    }

    private static function get_key() {
        if (defined('AUTH_KEY') && AUTH_KEY !== '') {
            $secret = AUTH_KEY;
        } else {
            $salt = wp_salt('auth');
            if (!empty($salt) && $salt !== 'put your unique phrase here') {
                $secret = $salt;
            } else {
                $stored = get_option('neuroon_encryption_key', '');
                if (empty($stored)) {
                    $stored = wp_generate_password(64, true, true);
                    update_option('neuroon_encryption_key', $stored, false);
                }
                $secret = $stored;
            }
        }
        return hash('sha256', $secret, true);
    }

    /**
     * Encrypt a value
     *
     * @param string $value Plain text value to encrypt
     * @return string Encrypted value with 'enc:' prefix, or original value if encryption fails
     */
    public static function encrypt($value) {
        if (empty($value)) {
            return $value;
        }

        if (!self::is_available()) {
            return false;
        }

        try {
            $key = self::get_key();
            $iv_length = openssl_cipher_iv_length(self::CIPHER);
            $iv = openssl_random_pseudo_bytes($iv_length);

            $encrypted = openssl_encrypt($value, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);

            if ($encrypted === false) {
                neuroon_log('Neuroon: Encryption failed - ' . openssl_error_string());
                return false;
            }

            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- AES-256-CBC IV+ciphertext serialized to base64 for storage in wp_options (binary not safe in DB string columns).
            return self::PREFIX . base64_encode($iv . $encrypted);
        } catch (Exception $e) {
            neuroon_log('Neuroon: Encryption exception - ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Decrypt a value
     *
     * @param string $value Encrypted value (with 'enc:' prefix) or plain text
     * @return string Decrypted value, or original value if not encrypted or decryption fails
     */
    public static function decrypt($value) {
        if (empty($value)) {
            return $value;
        }

        if (!self::is_encrypted($value)) {
            return $value;
        }

        if (!self::is_available()) {
            return '';
        }

        try {
            $key = self::get_key();
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reverse of encrypt() above: decode AES IV+ciphertext from wp_options storage.
            $data = base64_decode(substr($value, strlen(self::PREFIX)));

            if ($data === false) {
                return '';
            }

            $iv_length = openssl_cipher_iv_length(self::CIPHER);
            $iv = substr($data, 0, $iv_length);
            $encrypted = substr($data, $iv_length);

            $decrypted = openssl_decrypt($encrypted, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);

            if ($decrypted === false) {
                neuroon_log('Neuroon: Decryption failed - ' . openssl_error_string());
                return '';
            }

            return $decrypted;
        } catch (Exception $e) {
            neuroon_log('Neuroon: Decryption exception - ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Check if a value is encrypted (has 'enc:' prefix)
     *
     * @param string $value Value to check
     * @return bool True if value appears to be encrypted
     */
    public static function is_encrypted($value) {
        return is_string($value) && strpos($value, self::PREFIX) === 0;
    }

    /**
     * Migrate plaintext API key to encrypted format
     *
     * @param string $option_name Option name containing the API key
     * @return bool True if migration was performed
     */
    public static function maybe_migrate_api_key($option_name = 'neuroon_api_key') {
        $value = get_option($option_name, '');

        if (empty($value)) {
            return false;
        }

        if (self::is_encrypted($value)) {
            return false;
        }

        if (!self::is_available()) {
            return false;
        }

        $encrypted = self::encrypt($value);
        if ($encrypted !== false && $encrypted !== $value) {
            update_option($option_name, $encrypted);
            return true;
        }

        return false;
    }
}
