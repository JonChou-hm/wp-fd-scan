<?php

/**
 * One-time admin notices passed across a redirect.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

/**
 * Carries the result of an admin action to the next screen.
 *
 * Treść komunikatu nie jedzie w adresie. Wcześniej `?nestero_fakt_message=`
 * wyświetlało dowolny tekst jako komunikat panelu na każdym ekranie — link
 * „Twoje konto Fakturowni wygasło, zaloguj się na …" wyglądał jak prawdziwy
 * alert WordPressa. W adresie zostaje losowy klucz, a treść leży w transiencie
 * przypisanym do zalogowanego użytkownika i znika po pierwszym wyświetleniu.
 */
final class FlashNotice
{
    public const QUERY_ARG = 'nestero_fakt_notice';

    private const TTL_SECONDS = 300;

    /**
     * Store a notice and return the query args that point at it.
     *
     * @param string $type    `success` albo `error`.
     * @param string $message Treść komunikatu.
     * @return array<string, string>
     */
    public static function queryArgs( string $type, string $message ): array
    {
        $key = wp_generate_password( 16, false );

        set_transient(
            self::transientName( $key ),
            array(
                'type'    => $type === 'success' ? 'success' : 'error',
                // Treść wyjątków jest już escapowana przy rzucaniu, a ekran
                // escapuje ją raz jeszcze — bez dekodowania „&" wyświetlało
                // się jako „&amp;".
                'message' => sanitize_text_field( wp_specialchars_decode( $message, ENT_QUOTES ) ),
            ),
            self::TTL_SECONDS
        );

        return array( self::QUERY_ARG => $key );
    }

    /**
     * Take the notice for the given key, once.
     *
     * @return array{type: string, message: string}|null
     */
    public static function consume( string $key ): ?array
    {
        $key = preg_replace( '/[^A-Za-z0-9]/', '', $key ) ?? '';

        if ( $key === '' ) {
            return null;
        }

        $name   = self::transientName( $key );
        $notice = get_transient( $name );

        if ( ! is_array( $notice ) || ! isset( $notice['type'], $notice['message'] ) ) {
            return null;
        }

        delete_transient( $name );

        return array(
            'type'    => (string) $notice['type'],
            'message' => (string) $notice['message'],
        );
    }

    /**
     * Transient name scoped to the current user.
     */
    private static function transientName( string $key ): string
    {
        return 'nestero_fakt_flash_' . get_current_user_id() . '_' . $key;
    }
}
