<?php

/**
 * Encrypted credentials storage.
 *
 * @package Nestero\Fakturownia\Infrastructure\Settings
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Settings;

use Nestero\Fakturownia\Infrastructure\Crypto\TokenCipher;
use RuntimeException;
use Throwable;

/**
 * Reads and writes the encrypted API token.
 */
final class Credentials
{
    private const OPTION_NAME = 'nestero_fakt_credentials';

    /**
     * Set when a stored token exists but no key opens it.
     */
    public const UNREADABLE_OPTION = 'nestero_fakt_token_unreadable';

    public function __construct(
        private readonly TokenCipher $cipher
    ) {
    }

    /**
     * Store the token encrypted.
     *
     * @throws RuntimeException When the token cannot be encrypted.
     */
    public function saveToken( string $token ): void
    {
        try {
            $encrypted = $this->cipher->encrypt( $token );
        } catch ( Throwable $e ) {
            throw new RuntimeException( esc_html( $e->getMessage() ) );
        }

        update_option( self::OPTION_NAME, $encrypted, false );
        delete_option( self::UNREADABLE_OPTION );

        // Zapis tokenu to połączenie TEGO sklepu z kontem. Jego adres jest od teraz
        // adresem produkcji — kopia bazy pod innym adresem nie wyśle nic sama.
        SiteIdentity::confirmCurrent();
    }

    /**
     * Retrieve the decrypted token.
     */
    public function getToken(): string
    {
        $encrypted = get_option( self::OPTION_NAME, '' );

        if ( ! is_string( $encrypted ) || $encrypted === '' ) {
            return '';
        }

        try {
            $result = $this->cipher->decryptDetailed( $encrypted );
        } catch ( Throwable $e ) {
            // Zmiana kluczy albo przeniesienie sklepu czyni token nieczytelnym.
            // Pusta wartość znaczy „brak połączenia", a flaga pozwala panelowi
            // powiedzieć, CO się stało — zamiast ogólnego „połącz sklep".
            if ( get_option( self::UNREADABLE_OPTION ) === false ) {
                update_option( self::UNREADABLE_OPTION, time(), false );
            }

            return '';
        }

        if ( $result['outdated_key'] ) {
            try {
                update_option( self::OPTION_NAME, $this->cipher->encrypt( $result['plaintext'] ), false );
            } catch ( Throwable $e ) {
                // Odczyt się udał — ponowne zaszyfrowanie spróbuje przy następnym.
                unset( $e );
            }
        }

        return $result['plaintext'];
    }

    /**
     * Whether a token is stored but cannot be decrypted.
     */
    public function isUnreadable(): bool
    {
        return get_option( self::UNREADABLE_OPTION ) !== false;
    }

    /**
     * Remove stored credentials.
     */
    public function clear(): void
    {
        delete_option( self::OPTION_NAME );
        delete_option( self::UNREADABLE_OPTION );
    }
}
