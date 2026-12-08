<?php
if (!defined('ABSPATH')) exit;

class WPMM_Backup_Encryption {

    const MAGIC = "WPMMENC1";

    protected static function derive_key() {
        $salt = function_exists('wp_salt') ? wp_salt('auth') . wp_salt('secure_auth') : 'wpmm-fallback-backup-key';
        return hash('sha256', $salt, true);
    }

    public static function is_available() {
        return function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
    }

public static function encrypt($plaintext) {
        if (!self::is_available()) return $plaintext;

        $key = self::derive_key();
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) return $plaintext;

        return self::MAGIC . $iv . $tag . $ciphertext;
    }

    public static function is_encrypted($data) {
        return substr($data, 0, strlen(self::MAGIC)) === self::MAGIC;
    }

public static function decrypt($data) {
        if (!self::is_encrypted($data)) return $data;

        $offset = strlen(self::MAGIC);
        $iv = substr($data, $offset, 12);
        $tag = substr($data, $offset + 12, 16);
        $ciphertext = substr($data, $offset + 12 + 16);

        $key = self::derive_key();
        $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        return $plaintext !== false ? $plaintext : false;
    }
}
