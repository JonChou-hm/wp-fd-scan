<?php
/**
 * MMAX Encryption Helper
 *
 * Provides AES-256 encryption/decryption for sensitive data.
 *
 * @package MemberMagix
 */

declare(strict_types=1);

namespace MemberMagix\Helper;

if (!defined('ABSPATH')) {
    exit;
}

class MMAX_Encryption {
    /**
     * Encryption method
     */
    private const CIPHER = 'aes-256-cbc';

    /**
     * Get encryption key from WordPress salts.
     *
     * @return string
     */
    private static function get_key(): string {
        $key = wp_salt('auth');
        return substr(hash('sha256', $key, true), 0, 32);
    }

    /**
     * Encrypt data using AES-256-CBC with a random IV.
     *
     * @param string $data
     * @return string
     */
    public static function encrypt(string $data): string {
        if (empty($data)) {
            return '';
        }

        $key = self::get_key();
        $iv_length = openssl_cipher_iv_length(self::CIPHER);
        $iv = openssl_random_pseudo_bytes($iv_length);

        $encrypted = openssl_encrypt($data, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);

        if ($encrypted === false) {
            return '';
        }

        // Return base64 encoded string with IV prepended
        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypt data using AES-256-CBC.
     *
     * @param string $data
     * @return string
     */
    public static function decrypt(string $data): string {
        if (empty($data)) {
            return '';
        }

        $key = self::get_key();
        
        // Decode base64
        $decoded = base64_decode($data);
        if ($decoded === false) {
            return '';
        }

        // Extract IV (first 16 bytes)
        $iv = substr($decoded, 0, 16);
        $encrypted = substr($decoded, 16);

        $decrypted = openssl_decrypt($encrypted, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        
        if ($decrypted === false) {
            return '';
        }

        return $decrypted;
    }

    /**
     * Encrypt user meta data.
     *
     * @param mixed $data
     * @return string
     */
    public static function encrypt_user_meta($data): string {
        if (is_array($data) || is_object($data)) {
            $data = wp_json_encode($data);
        }
        
        return self::encrypt((string) $data);
    }

    /**
     * Decrypt user meta data.
     *
     * @param string $data
     * @return mixed
     */
    public static function decrypt_user_meta(string $data) {
        $decrypted = self::decrypt($data);
        
        if (empty($decrypted)) {
            return '';
        }

        // Try to decode JSON
        $decoded = json_decode($decrypted, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        return $decrypted;
    }
} 