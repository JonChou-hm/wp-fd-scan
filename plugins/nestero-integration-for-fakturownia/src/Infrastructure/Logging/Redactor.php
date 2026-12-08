<?php

/**
 * Redacts sensitive data from log contexts.
 *
 * @package Nestero\Fakturownia\Infrastructure\Logging
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Logging;

/**
 * Masks tokens, emails, phones, NIP numbers and address details.
 */
final class Redactor
{
    /**
     * Remove API tokens from free text.
     *
     * Fakturownia odpowiada na błędny token treścią z PEŁNYM adresem żądania
     * („Musisz być zalogowany, aby mieć dostęp do strony https://…?api_token=…").
     * Ta treść trafiała jawnym tekstem do kolumny `message` logu, do opisu błędu
     * dokumentu i do raportu diagnostycznego — maskowanie działało tylko na
     * kluczach tablicy kontekstu, nie na treści.
     */
    public static function scrubText( string $text ): string
    {
        $text = (string) preg_replace( '/(api_token(?:=|%3D|"\s*:\s*"))[^&\s"\'<>]+/i', '$1***REDACTED***', $text );

        // Adres żądania (`/clients.json?tax_no=…&email=…`) trafia do logu przy
        // każdym błędzie API, także bez szczegółowych logów.
        return (string) preg_replace_callback(
            '/([?&](?:buyer_)?(?:tax_no|nip|email)=)([^&\s"\'<>]*)/i',
            static fn ( array $found ): string => $found[1] . ( $found[2] === '' ? '' : '***' ),
            $text
        );
    }

    /**
     * Mask e-mail addresses inside free text.
     *
     * Serwer poczty odpowiada na odrzucony adres treścią z tym adresem
     * („Invalid address: (to): jan@…"). Maskowanie po kluczu kontekstu tego nie
     * łapało, a treść trafia do kolumny `message` logu i do opisu błędu dokumentu.
     */
    public static function scrubEmails( string $text ): string
    {
        return (string) preg_replace_callback(
            '/[A-Z0-9._%+\-]+@[A-Z0-9\-]+(?:\.[A-Z0-9\-]+)*\.[A-Z]{2,}/i',
            static fn ( array $found ): string => self::maskEmailAddress( $found[0] ),
            $text
        );
    }

    /**
     * Redact sensitive keys in an array.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function redact( array $data, string $parent_key = '' ): array
    {
        foreach ( $data as $key => $value ) {
            $lower = strtolower( (string) $key );

            if ( in_array( $lower, array( 'api_token', 'token', 'password', 'secret', 'authorization' ), true ) ) {
                $data[ $key ] = '***REDACTED***';
                continue;
            }

            if ( is_array( $value ) ) {
                $data[ $key ] = $this->redact( $value, $lower );
                continue;
            }

            if ( is_string( $value ) ) {
                $data[ $key ] = $this->redactValue( $lower, $value, $parent_key );
            }
        }

        return $data;
    }

    /**
     * Redact a single value based on key name.
     */
    private function redactValue( string $key, string $value, string $parent_key = '' ): string
    {
        // Token potrafi przyjść w dowolnym polu — w adresie, ale też w treści
        // błędu zwróconej przez API.
        $value = self::scrubText( $value );

        if ( str_contains( $key, 'email' ) ) {
            return $this->maskEmail( $value );
        }

        if ( str_contains( $key, 'phone' ) ) {
            return $this->maskPhone( $value );
        }

        if ( str_contains( $key, 'nip' ) || str_contains( $key, 'tax_no' ) ) {
            return $this->maskNip( $value );
        }

        // Dane adresowe nabywcy trafiają do logu tylko przy włączonych
        // szczegółowych logach. Zostawiamy pierwszy znak i długość — to wystarcza
        // do diagnozy („ulica ma 300 znaków"), a nie odsłania adresu klienta.
        // Klucze bez prefiksu niesie payload `/clients.json` — ten sam adres,
        // inna nazwa pola.
        if ( preg_match( '/^((buyer|billing|shipping)_)?(first_name|last_name|street|post_code|postcode|address_1|address_2)$|^(buyer|billing|shipping)_name$/', $key ) === 1 ) {
            return $this->maskText( $value );
        }

        // Uwagi klienta bywają adresem albo telefonem kuriera; `name` karty
        // klienta w Fakturowni to imię i nazwisko albo nazwa firmy.
        if ( $key === 'buyer_note' || $key === 'note' || ( $key === 'name' && $parent_key === 'client' ) ) {
            return $this->maskText( $value );
        }

        return $value;
    }

    /**
     * Mask free text, keeping the first character and the length.
     */
    private function maskText( string $text ): string
    {
        $length = mb_strlen( $text );

        if ( $length === 0 ) {
            return '';
        }

        return mb_substr( $text, 0, 1 ) . '*** (' . $length . ')';
    }

    /**
     * Mask an email address.
     */
    private function maskEmail( string $email ): string
    {
        return self::maskEmailAddress( $email );
    }

    /**
     * Mask one e-mail address, keeping two characters and the top-level domain.
     */
    private static function maskEmailAddress( string $email ): string
    {
        if ( ! is_email( $email ) ) {
            return $email;
        }

        [$local, $domain] = explode( '@', $email, 2 );
        $local            = strlen( $local ) > 2 ? substr( $local, 0, 2 ) . '***' : '***';
        $domain           = strlen( $domain ) > 4 ? substr( $domain, 0, 2 ) . '***.' . substr( $domain, (int) strrpos( $domain, '.' ) + 1 ) : '***';

        return $local . '@' . $domain;
    }

    /**
     * Mask a phone number.
     */
    private function maskPhone( string $phone ): string
    {
        $digits = preg_replace( '/\D/', '', $phone ) ?? '';

        if ( strlen( $digits ) < 4 ) {
            return '***';
        }

        return str_repeat( '*', strlen( $digits ) - 3 ) . substr( $digits, -3 );
    }

    /**
     * Mask a NIP.
     */
    private function maskNip( string $nip ): string
    {
        $digits = preg_replace( '/\D/', '', $nip ) ?? '';

        // Krótki numer (miękka walidacja go przepuszcza) maskujemy w całości —
        // `str_repeat()` z ujemną liczbą rzucał błąd i wywracał zadanie, które
        // dokument w Fakturowni już utworzyło.
        if ( strlen( $digits ) <= 6 ) {
            return '***';
        }

        return substr( $digits, 0, 3 ) . str_repeat( '*', strlen( $digits ) - 6 ) . substr( $digits, -3 );
    }
}
