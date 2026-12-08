<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- Base64 is the specified authenticated ciphertext envelope, never executable code.

/** The W-05 byte contract, shared by restore tokens and immutable deliveries. */
final class WooCommerce_Protected_Data
{
    private const SALT = 'maildroppa/plugin-checkout/v1';
    private const KEY_BYTES = 32;
    private const NONCE_BYTES = 12;
    private const TAG_BYTES = 16;

    private string $secret;
    private string $siteUrl;
    private string $credentialId;

    public function __construct(string $secret, string $siteUrl, string $credentialId)
    {
        $this->secret = $secret;
        $this->siteUrl = $siteUrl;
        $this->credentialId = $credentialId;
    }

    public function protect(string $subjectId, string $purpose, string $plaintext): array
    {
        $nonce = random_bytes(self::NONCE_BYTES);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA,
            $nonce, $tag, $this->aad($subjectId, $purpose), self::TAG_BYTES);
        if ($ciphertext === false) {
            throw new \RuntimeException('PLUGIN_STORAGE_ENCRYPTION_FAILED');
        }
        return ['key_id' => $this->credentialId, 'nonce' => base64_encode($nonce),
            'ciphertext' => base64_encode($ciphertext), 'tag' => base64_encode($tag)];
    }

    public function reveal(string $subjectId, string $purpose, array $envelope): string
    {
        if ($envelope['key_id'] !== $this->credentialId) {
            throw new \RuntimeException('PLUGIN_STORAGE_KEY_UNKNOWN');
        }
        $nonce = base64_decode($envelope['nonce'], true);
        $tag = base64_decode($envelope['tag'], true);
        $ciphertext = base64_decode($envelope['ciphertext'], true);
        if ($nonce === false || strlen($nonce) !== self::NONCE_BYTES || $tag === false
            || strlen($tag) !== self::TAG_BYTES || $ciphertext === false) {
            throw new \RuntimeException('PLUGIN_STORAGE_CIPHERTEXT_INVALID');
        }
        $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA,
            $nonce, $tag, $this->aad($subjectId, $purpose));
        if ($plaintext === false) {
            throw new \RuntimeException('PLUGIN_STORAGE_CIPHERTEXT_INVALID');
        }
        return $plaintext;
    }

    private function key(): string
    {
        return hash_hkdf('sha256', $this->secret, self::KEY_BYTES,
            wp_json_encode(['checkout-storage-v1', $this->siteUrl, $this->credentialId], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), self::SALT);
    }

    private function aad(string $subjectId, string $purpose): string
    {
        if (! in_array($purpose, ['restore-token', 'inflight-payload', 'privacy-erasure'], true)) {
            throw new \LogicException('PLUGIN_STORAGE_PURPOSE_INVALID');
        }
        return wp_json_encode(['MD-CHECKOUT-1', $this->siteUrl, $this->credentialId, $subjectId, $purpose], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
