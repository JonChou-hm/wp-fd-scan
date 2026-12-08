<?php
namespace PluginBros\Support_SDK;

defined('ABSPATH') || exit;

final class Crypto {
    /** @var string */
    private $context;

    public function __construct(string $context) {
        $this->context = $context;
    }

    /**
     * @return string|\WP_Error
     */
    public function encrypt(string $plaintext) {
        try {
            $key = $this->key();

            if (function_exists('sodium_crypto_secretbox')) {
                $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $key);
                return 's1:' . $this->base64url_encode($nonce . $ciphertext);
            }

            if (function_exists('openssl_encrypt')) {
                $nonce = random_bytes(12);
                $tag = '';
                $ciphertext = openssl_encrypt(
                    $plaintext,
                    'aes-256-gcm',
                    $key,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    $this->context
                );
                if (is_string($ciphertext) && $tag !== '') {
                    return 'g1:' . $this->base64url_encode($nonce . $tag . $ciphertext);
                }
            }
        } catch (\Throwable $error) {
            return new \WP_Error('pluginbros_support_encrypt_failed', __('Support credentials could not be encrypted.', 'ggl-suite'));
        }

        return new \WP_Error('pluginbros_support_crypto_unavailable', __('Secure local credential storage is unavailable on this server.', 'ggl-suite'));
    }

    /**
     * @return string|\WP_Error
     */
    public function decrypt(string $payload) {
        try {
            $key = $this->key();
            if (strpos($payload, 's1:') === 0 && function_exists('sodium_crypto_secretbox_open')) {
                $raw = $this->base64url_decode(substr($payload, 3));
                if (!is_string($raw) || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
                    return $this->invalid_payload();
                }
                $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                $plaintext = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $key);
                return is_string($plaintext) ? $plaintext : $this->invalid_payload();
            }

            if (strpos($payload, 'g1:') === 0 && function_exists('openssl_decrypt')) {
                $raw = $this->base64url_decode(substr($payload, 3));
                if (!is_string($raw) || strlen($raw) <= 28) {
                    return $this->invalid_payload();
                }
                $nonce = substr($raw, 0, 12);
                $tag = substr($raw, 12, 16);
                $ciphertext = substr($raw, 28);
                $plaintext = openssl_decrypt(
                    $ciphertext,
                    'aes-256-gcm',
                    $key,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    $this->context
                );
                return is_string($plaintext) ? $plaintext : $this->invalid_payload();
            }
        } catch (\Throwable $error) {
            return $this->invalid_payload();
        }

        return $this->invalid_payload();
    }

    private function key(): string {
        return hash('sha256', wp_salt('auth') . '|PluginBros Support SDK|' . $this->context, true);
    }

    private function base64url_encode(string $value): string {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * @return string|false
     */
    private function base64url_decode(string $value) {
        $padding = strlen($value) % 4;
        if ($padding) {
            $value .= str_repeat('=', 4 - $padding);
        }
        return base64_decode(strtr($value, '-_', '+/'), true);
    }

    private function invalid_payload(): \WP_Error {
        return new \WP_Error('pluginbros_support_credentials_invalid', __('Stored support credentials could not be read. Disconnect and verify your email again.', 'ggl-suite'));
    }
}
