<?php

namespace SoftminalCache\App\Edge;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Seals a secret (the Cloudflare token) before it goes into the database, with a key made from
 * this site's salts. A database dump alone does not reveal it; changing the salts makes it
 * unreadable, and the screen then asks to connect again.
 */
final class Secret
{
    public static function seal(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key())); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing binary ciphertext in an option
    }

    public static function open(string $sealed): ?string
    {
        $raw = base64_decode($sealed, true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading the stored ciphertext back
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }
        try {
            $plain = sodium_crypto_secretbox_open(
                substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                self::key()
            );
        } catch (\Throwable $error) {
            return null;
        }

        return is_string($plain) ? $plain : null;
    }

    private static function key(): string
    {
        return hash('sha256', wp_salt('auth') . '|softminal-cache edge secret', true);
    }
}
