<?php

/**
 * COD Scale Bridge - Signed dashboard embed requests.
 *
 * Builds and signs the platform-agnostic SSO envelope used by Laravel.
 */
if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Embed_Signer
{
    const OPTION_CREDENTIAL_ID = 'baha_ecom_embed_credential_id';

    const OPTION_PRIVATE_JWK = 'baha_ecom_embed_private_key';

    const ALGORITHM = 'ed25519-v1';

    /**
     * Return whether an embed credential package is present.
     *
     * @return bool
     */
    public static function is_configured()
    {
        return self::credential_id() !== '' && self::private_jwk() !== '';
    }

    /**
     * Return the stored public credential identifier.
     *
     * @return string
     */
    public static function credential_id()
    {
        return trim((string) get_option(self::OPTION_CREDENTIAL_ID, ''));
    }

    /**
     * Return the stored one-time private JWK package.
     *
     * @return string
     */
    public static function private_jwk()
    {
        return trim((string) get_option(self::OPTION_PRIVATE_JWK, ''));
    }

    /**
     * Build the byte-exact Laravel verification envelope.
     *
     * @param string $method
     * @param string $endpoint
     * @param string $credential_id
     * @param string $raw_body
     * @return string
     */
    public static function build_envelope($method, $endpoint, $credential_id, $raw_body)
    {
        return "BAHA-EMBED-SSO-V1\n{$method}\n{$endpoint}\n{$credential_id}\n{$raw_body}";
    }

    /**
     * Sign an envelope with the Ed25519 seed packaged in the private JWK.
     *
     * @param string $envelope
     * @param string $private_jwk_json
     * @return string|null URL-safe unpadded base64 signature, or null.
     */
    public static function sign($envelope, $private_jwk_json)
    {
        try {
            $jwk = json_decode((string) $private_jwk_json, true);

            if (! is_array($jwk)
                || ($jwk['kty'] ?? '') !== 'OKP'
                || ($jwk['crv'] ?? '') !== 'Ed25519'
                || ($jwk['algorithm'] ?? '') !== self::ALGORITHM
                || ! is_string($jwk['d'] ?? null)
                || ! is_string($jwk['x'] ?? null)) {
                self::log_error('Stored embed private credential is malformed.');

                return null;
            }

            $seed = sodium_base642bin($jwk['d'], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $packaged_public_key = sodium_base642bin($jwk['x'], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

            if (strlen($seed) !== SODIUM_CRYPTO_SIGN_SEEDBYTES
                || strlen($packaged_public_key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                self::log_error('Stored embed private credential has invalid key material.');

                return null;
            }

            $keypair = sodium_crypto_sign_seed_keypair($seed);
            $public_key = sodium_crypto_sign_publickey($keypair);

            if (sodium_memcmp($public_key, $packaged_public_key) !== 0) {
                self::log_error('Stored embed private credential key material does not match.');

                return null;
            }

            $signature = sodium_crypto_sign_detached(
                (string) $envelope,
                sodium_crypto_sign_secretkey($keypair)
            );

            return sodium_bin2base64($signature, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (Throwable $exception) {
            self::log_error('Stored embed private credential could not be used.');

            return null;
        }
    }

    /**
     * Generate a fresh replay-protection nonce for one SSO request.
     *
     * @return string
     */
    public static function generate_nonce()
    {
        return wp_generate_uuid4();
    }

    /**
     * Log signer configuration errors without including credential material.
     *
     * @param string $message
     */
    private static function log_error($message)
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[COD Scale Bridge] Dashboard SSO signing failed: '.$message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }
}
