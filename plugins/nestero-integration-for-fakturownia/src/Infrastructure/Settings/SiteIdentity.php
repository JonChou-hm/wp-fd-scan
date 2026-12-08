<?php

/**
 * Identity of this installation.
 *
 * @package Nestero\Fakturownia\Infrastructure\Settings
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Settings;

/**
 * Tells this shop apart from other shops, and from its own copies.
 *
 * Dwie rzeczy, które wcześniej nie istniały:
 *
 *   - identyfikator instalacji w `oid` dokumentu — numer zamówienia sam w sobie
 *     nie jest unikalny na koncie Fakturowni, z którego korzystają dwa sklepy
 *     (albo stary sklep po migracji), więc wtyczka podpinała cudze faktury;
 *   - adres, pod którym połączono konto — kopia sklepu na stagingu ma tę samą
 *     bazę, ten sam token i wystawiała prawdziwe faktury na produkcyjnym koncie.
 */
final class SiteIdentity
{
    public const ID_OPTION          = 'nestero_fakt_site_id';
    public const CONNECTED_OPTION   = 'nestero_fakt_connected_site';
    public const ALLOW_NON_PROD_KEY = 'allow_non_production';

    /**
     * Short random identifier of this installation, created once.
     *
     * Losowy, nie wyliczany z adresu: zmiana domeny sklepu nie może zmienić
     * `oid` dokumentów, które już są w Fakturowni.
     */
    public static function id(): string
    {
        $stored = get_option( self::ID_OPTION, '' );

        if ( is_string( $stored ) && preg_match( '/^[a-z0-9]{6}$/', $stored ) === 1 ) {
            return $stored;
        }

        $id = self::generate();

        // `add_option` nie nadpisze wartości, którą równoległe żądanie zapisało
        // ułamek sekundy wcześniej — wygrywa pierwsza, a obie strony ją czytają.
        add_option( self::ID_OPTION, $id, '', true );

        $stored = get_option( self::ID_OPTION, $id );

        return is_string( $stored ) && $stored !== '' ? $stored : $id;
    }

    /**
     * Normalised address of the site as it runs now.
     */
    public static function fingerprint(): string
    {
        $url  = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '';
        $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
        $path = rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );

        return preg_replace( '/^www\./', '', $host ) . $path;
    }

    /**
     * Remember the current address as the one the account belongs to.
     */
    public static function confirmCurrent(): void
    {
        update_option( self::CONNECTED_OPTION, self::fingerprint(), true );
    }

    /**
     * Address the Fakturownia account was connected on, or an empty string.
     */
    public static function connectedFingerprint(): string
    {
        $stored = get_option( self::CONNECTED_OPTION, '' );

        return is_string( $stored ) ? $stored : '';
    }

    /**
     * Whether the site runs under a different address than the one it was connected on.
     */
    public static function hasMoved(): bool
    {
        $connected = self::connectedFingerprint();

        return $connected !== '' && $connected !== self::fingerprint();
    }

    /**
     * Whether WordPress declares itself as something other than production.
     */
    public static function isNonProduction(): bool
    {
        return function_exists( 'wp_get_environment_type' ) && wp_get_environment_type() !== 'production';
    }

    /**
     * Why documents must not be sent from this site right now, or an empty string.
     *
     * @param bool $allow_non_production Ustawienie „wystawiaj też poza produkcją".
     * @return string `site_moved`, `non_production` albo pusty ciąg.
     */
    public static function blockReason( bool $allow_non_production ): string
    {
        if ( self::hasMoved() ) {
            return 'site_moved';
        }

        if ( self::isNonProduction() && ! $allow_non_production ) {
            return 'non_production';
        }

        return '';
    }

    /**
     * Six lowercase alphanumeric characters.
     */
    private static function generate(): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $id       = '';

        for ( $i = 0; $i < 6; $i++ ) {
            $id .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
        }

        return $id;
    }
}
