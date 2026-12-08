<?php
/**
 * Encrypt sensitive options at rest using WordPress salts.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AES-256-CBC helpers for the site token (and similar secrets).
 */
class ClientCrafter_Secrets {

    public const PREFIX = 'ccenc:v1:';

    /**
     * @param string $plain Plaintext secret.
     * @return string Encrypted storage value (or plaintext if openssl unavailable).
     */
    public static function encrypt( $plain ) {
        $plain = is_string( $plain ) ? $plain : '';
        if ( '' === $plain || self::is_encrypted( $plain ) ) {
            return $plain;
        }
        if ( ! function_exists( 'openssl_encrypt' ) ) {
            return $plain;
        }

        $key = self::key();
        $iv  = random_bytes( 16 );
        $raw = openssl_encrypt( $plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
        if ( false === $raw ) {
            return $plain;
        }

        return self::PREFIX . base64_encode( $iv . $raw );
    }

    /**
     * @param string $stored Option value (encrypted or legacy plaintext).
     * @return string Plaintext.
     */
    public static function decrypt( $stored ) {
        $stored = is_string( $stored ) ? $stored : '';
        if ( '' === $stored || ! self::is_encrypted( $stored ) ) {
            return $stored;
        }
        if ( ! function_exists( 'openssl_decrypt' ) ) {
            return '';
        }

        $blob = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
        if ( ! is_string( $blob ) || strlen( $blob ) < 17 ) {
            return '';
        }

        $iv     = substr( $blob, 0, 16 );
        $cipher = substr( $blob, 16 );
        $plain  = openssl_decrypt( $cipher, 'AES-256-CBC', self::key(), OPENSSL_RAW_DATA, $iv );

        return is_string( $plain ) ? $plain : '';
    }

    /**
     * @param string $stored Option value.
     * @return bool
     */
    public static function is_encrypted( $stored ) {
        return is_string( $stored ) && 0 === strpos( $stored, self::PREFIX );
    }

    /**
     * Re-encrypt a legacy plaintext site token in place.
     *
     * @return bool True when a migration write occurred.
     */
    public static function migrate_site_token() {
        if ( ! class_exists( 'ClientCrafter_Settings' ) ) {
            return false;
        }

        $raw = get_option( ClientCrafter_Settings::SITE_TOKEN, '' );
        if ( ! is_string( $raw ) || '' === $raw || self::is_encrypted( $raw ) ) {
            return false;
        }

        $encrypted = self::encrypt( $raw );
        if ( $encrypted === $raw ) {
            return false;
        }

        update_option( ClientCrafter_Settings::SITE_TOKEN, $encrypted, false );
        return true;
    }

    /**
     * @return string Binary 32-byte key.
     */
    private static function key() {
        $parts = array();
        foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT' ) as $const ) {
            if ( defined( $const ) ) {
                $parts[] = (string) constant( $const );
            }
        }
        $material = $parts ? implode( '|', $parts ) : 'clientcrafter-insecure-fallback';
        return hash( 'sha256', $material, true );
    }
}
