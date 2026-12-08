<?php
/**
 * Encryption Class
 *
 * @package RuxoSEO\Security
 * @since 16.1.0
 */

namespace RuxoSEO\Security;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Encryption class for API keys
 *
 * Uses AES-256-CBC encryption with WordPress AUTH_KEY as base
 */
class Encryption
{

    /**
     * Encryption cipher
     */
    const CIPHER = 'aes-256-cbc';

    /**
     * Encryption prefix to identify encrypted strings
     */
    const PREFIX = 'enc:';

    /**
     * Encrypt a plain text string
     *
     * @param string $plain_text Text to encrypt
     * @return string Encrypted text with prefix
     */
    public function encrypt($plain_text)
    {
        if (empty($plain_text)) {
            return '';
        }

        // Don't re-encrypt already encrypted data
        if ($this->is_encrypted($plain_text)) {
            return $plain_text;
        }

        $key = $this->get_encryption_key();
        $iv_length = openssl_cipher_iv_length(self::CIPHER);
        $iv = openssl_random_pseudo_bytes($iv_length);

        if (!function_exists('openssl_encrypt')) {
             return $plain_text; // Fallback if OpenSSL missing
        }

        $encrypted = openssl_encrypt(
            $plain_text,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($encrypted === false) {
            return $plain_text; // Fallback to plain text
        }

        // Combine IV and encrypted data, then base64 encode
        $result = base64_encode($iv . $encrypted);

        return self::PREFIX . $result;
    }

    /**
     * Decrypt an encrypted string
     *
     * @param string $encrypted_text Encrypted text with prefix
     * @return string Decrypted plain text
     */
    public function decrypt($encrypted_text)
    {
        if (empty($encrypted_text)) {
            return '';
        }

        // If not encrypted, return as-is (backwards compatibility)
        if (!$this->is_encrypted($encrypted_text)) {
            return $encrypted_text;
        }

        // Remove prefix
        $encrypted_text = substr($encrypted_text, strlen(self::PREFIX));

        $key = $this->get_encryption_key();
        $data = base64_decode($encrypted_text);

        if ($data === false) {
            return ''; // Invalid base64
        }

        $iv_length = openssl_cipher_iv_length(self::CIPHER);
        
        if (!function_exists('openssl_decrypt')) {
             return ''; // Fail silently if OpenSSL missing
        }

        if (strlen($data) < $iv_length) {
            return ''; // Invalid data
        }

        $iv = substr($data, 0, $iv_length);
        $encrypted = substr($data, $iv_length);

        $decrypted = openssl_decrypt(
            $encrypted,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($decrypted === false) {
            return ''; // Decryption failed
        }

        return $decrypted;
    }

    /**
     * Check if a string is encrypted
     *
     * @param string $text Text to check
     * @return bool True if encrypted
     */
    public function is_encrypted($text)
    {
        return strpos($text, self::PREFIX) === 0;
    }

    /**
     * Get encryption key
     *
     * Uses WordPress AUTH_KEY as base for encryption key
     *
     * @return string Encryption key
     */
    private function get_encryption_key()
    {
        // Use WordPress AUTH_KEY as base
        $base_key = defined('AUTH_KEY') ? AUTH_KEY : 'ruxoseo-default-key';

        // Hash to get consistent 32-byte key for AES-256
        return hash('sha256', $base_key, true);
    }

    /**
     * Migrate plain text API key to encrypted
     *
     * @param string $option_name Option name to migrate
     * @return bool True if migrated
     */
    public function migrate_option($option_name)
    {
        $value = get_option($option_name);

        if (empty($value)) {
            return false;
        }

        // Already encrypted
        if ($this->is_encrypted($value)) {
            return false;
        }

        // Encrypt and save
        $encrypted = $this->encrypt($value);
        update_option($option_name, $encrypted);

        return true;
    }
}
