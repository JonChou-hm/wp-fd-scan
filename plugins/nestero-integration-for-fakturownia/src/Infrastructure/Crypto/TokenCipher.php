<?php

/**
 * Symmetric encryption for the API token.
 *
 * @package Nestero\Fakturownia\Infrastructure\Crypto
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Crypto;

use Exception;
use Throwable;

/**
 * Encrypts and decrypts sensitive credentials using libsodium.
 *
 * Klucz pochodzi kolejno z:
 * 1. stałej `NESTERO_FAKT_ENCRYPTION_KEY` (32 bajty w base64; inna wartość jest
 *    haszowana do 32 bajtów, zamiast wywracać zapis tokenu błędem krytycznym),
 * 2. `wp_salt( 'auth' )` — WordPress łączy tu `AUTH_KEY` z `AUTH_SALT`, a gdy
 *    w wp-config.php zostały przykładowe frazy, sięga po losowy sekret z bazy.
 *
 * Do 0.6.1 kluczem był hash samego `AUTH_KEY`. Taki klucz bywa publiczny
 * (fraza „put your unique phrase here" z wp-config-sample.php), więc token
 * zaszyfrowany starym kluczem nadal da się odczytać, ale wraca do bazy
 * zaszyfrowany nowym.
 */
final class TokenCipher
{
    private const CONTEXT = 'nestero-fakturownia';

    /**
     * @param string|null $configured_key Wartość stałej NESTERO_FAKT_ENCRYPTION_KEY (null = odczyt ze stałej).
     * @param string|null $salt           Sól WordPressa (null = `wp_salt( 'auth' )`).
     * @param string|null $legacy_key     Dawne źródło klucza (null = `AUTH_KEY`).
     */
    public function __construct(
        private readonly ?string $configured_key = null,
        private readonly ?string $salt = null,
        private readonly ?string $legacy_key = null
    ) {
    }

    /**
     * Encrypt a plaintext string.
     *
     * @throws Exception When encryption fails.
     */
    public function encrypt( string $plaintext ): string
    {
        if ( $plaintext === '' ) {
            return '';
        }

        try {
            $nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
            $box   = sodium_crypto_secretbox( $plaintext, $nonce, $this->primaryKey() );

            return sodium_bin2base64( $nonce . $box, SODIUM_BASE64_VARIANT_ORIGINAL );
        } catch ( Throwable $e ) {
            throw new Exception( esc_html__( 'The API token could not be encrypted.', 'nestero-integration-for-fakturownia' ) );
        }
    }

    /**
     * Decrypt a ciphertext string.
     *
     * @throws Exception When decryption fails.
     */
    public function decrypt( string $ciphertext ): string
    {
        return $this->decryptDetailed( $ciphertext )['plaintext'];
    }

    /**
     * Decrypt and report whether an outdated key had to be used.
     *
     * @return array{plaintext: string, outdated_key: bool}
     * @throws Exception When no known key opens the ciphertext.
     */
    public function decryptDetailed( string $ciphertext ): array
    {
        if ( $ciphertext === '' ) {
            return array(
                'plaintext'    => '',
                'outdated_key' => false,
            );
        }

        try {
            $raw = sodium_base642bin( $ciphertext, SODIUM_BASE64_VARIANT_ORIGINAL, '' );
        } catch ( Throwable $e ) {
            throw new Exception( esc_html__( 'The stored API token has an invalid format.', 'nestero-integration-for-fakturownia' ) );
        }

        if ( strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
            throw new Exception( esc_html__( 'The stored API token is too short.', 'nestero-integration-for-fakturownia' ) );
        }

        $nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
        $box   = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

        foreach ( $this->keys() as $index => $key ) {
            $plaintext = sodium_crypto_secretbox_open( $box, $nonce, $key );

            if ( $plaintext !== false ) {
                return array(
                    'plaintext'    => $plaintext,
                    'outdated_key' => $index > 0,
                );
            }
        }

        throw new Exception( esc_html__( 'The API token could not be decrypted — the encryption keys of the site have probably changed.', 'nestero-integration-for-fakturownia' ) );
    }

    /**
     * Keys to try, the current one first.
     *
     * @return array<int, string>
     */
    private function keys(): array
    {
        $keys = array( $this->primaryKey() );

        $legacy = $this->legacy_key ?? ( defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '' );

        if ( $legacy !== '' ) {
            $keys[] = hash( 'sha256', $legacy . self::CONTEXT, true );
        }

        return array_values( array_unique( $keys ) );
    }

    /**
     * The key new ciphertexts are written with.
     *
     * @throws Exception When no key source is available.
     */
    private function primaryKey(): string
    {
        $configured = $this->configured_key ?? ( defined( 'NESTERO_FAKT_ENCRYPTION_KEY' ) ? (string) NESTERO_FAKT_ENCRYPTION_KEY : '' );

        if ( $configured !== '' ) {
            $decoded = base64_decode( $configured, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the documented format of the key constant.

            if ( is_string( $decoded ) && strlen( $decoded ) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) {
                return $decoded;
            }

            return hash( 'sha256', $configured . self::CONTEXT, true );
        }

        $salt = $this->salt ?? ( function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : '' );

        if ( $salt === '' ) {
            throw new Exception( esc_html__( 'No encryption key is available. Define NESTERO_FAKT_ENCRYPTION_KEY in wp-config.php.', 'nestero-integration-for-fakturownia' ) );
        }

        return hash( 'sha256', $salt . self::CONTEXT, true );
    }
}
