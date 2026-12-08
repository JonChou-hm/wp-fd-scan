<?php

/**
 * Tax number validator: Polish NIP and EU VAT numbers.
 *
 * @package Nestero\Fakturownia\Domain\Validation
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Domain\Validation;

/**
 * Validates Polish VAT (NIP) numbers and the shape of EU VAT numbers.
 */
final class NipValidator
{
    /**
     * NIP weights for the checksum.
     */
    private const WEIGHTS = array( 6, 5, 7, 2, 3, 4, 5, 6, 7 );

    /**
     * Country prefixes of EU VAT numbers (EL = Greece, XI = Northern Ireland).
     */
    private const EU_PREFIXES = 'AT BE BG CY CZ DE DK EE EL ES FI FR HR HU IE IT LT LU LV MT NL PL PT RO SE SI SK XI';

    /**
     * Validate a tax number.
     *
     * Polski NIP dostaje sumę kontrolną. Numer VAT UE („DE123456789") ma prefiks
     * kraju i własne reguły w każdym państwie — sprawdzamy tylko kształt, bo
     * wcześniej tracił prefiks i szedł do KSeF jako błędny polski NIP.
     */
    public static function isValid( string $nip ): bool
    {
        $nip = self::normalize( $nip );

        if ( ! self::isPolish( $nip ) ) {
            return preg_match( '/^([A-Z]{2})[A-Z0-9]{2,13}$/', $nip, $matches ) === 1
                && in_array( $matches[1], explode( ' ', self::EU_PREFIXES ), true );
        }

        // „0000000000" ma sumę kontrolną zero, więc przechodził — a takiego
        // numeru nikt nie ma.
        if ( strlen( $nip ) !== 10 || trim( $nip, '0' ) === '' ) {
            return false;
        }

        $sum = 0;
        for ( $i = 0; $i < 9; $i++ ) {
            $sum += (int) $nip[ $i ] * self::WEIGHTS[ $i ];
        }

        $checksum = $sum % 11;

        return $checksum === (int) $nip[9];
    }

    /**
     * Whether the number is a domestic NIP (digits only, after normalisation).
     */
    public static function isPolish( string $nip ): bool
    {
        $nip = self::normalize( $nip );

        return $nip !== '' && ctype_digit( $nip );
    }

    /**
     * Normalize: letters and digits only, upper case, without the PL prefix.
     */
    public static function normalize( string $nip ): string
    {
        $nip = strtoupper( preg_replace( '/[^0-9A-Za-z]/', '', $nip ) ?? '' );

        return preg_replace( '/^PL(?=[0-9]{10}$)/', '', $nip ) ?? $nip;
    }

    /**
     * Tax number in the form the invoice carries it.
     *
     * Polski NIP: same cyfry. Numer UE i każdy inny: z prefiksem kraju, tak jak
     * go wpisano — wcześniej zostawały same cyfry („DE123456789" → „123456789"),
     * a walidator dokumentu odrzucał wtedy każdą fakturę dla firmy z UE.
     */
    public static function forInvoice( string $nip ): string
    {
        $normalized = self::normalize( $nip );

        return self::isPolish( $normalized ) ? ( preg_replace( '/[^0-9]/', '', $normalized ) ?? '' ) : $normalized;
    }

    /**
     * Fakturownia `buyer_tax_no_kind` for a tax number.
     *
     * @return string Pusty ciąg (polski NIP), `nip_ue` albo `other`.
     */
    public static function kind( string $nip ): string
    {
        $normalized = self::normalize( $nip );

        if ( $normalized === '' || self::isPolish( $normalized ) ) {
            return '';
        }

        $prefix = substr( $normalized, 0, 2 );

        // „PL" z błędną liczbą cyfr to nadal polski NIP — walidator powie, że zły.
        if ( $prefix === 'PL' ) {
            return '';
        }

        return in_array( $prefix, explode( ' ', self::EU_PREFIXES ), true ) && preg_match( '/^[A-Z]{2}[A-Z0-9]{2,13}$/', $normalized ) === 1
            ? 'nip_ue'
            : 'other';
    }

    /**
     * Tax number and its kind for the buyer of an invoice.
     *
     * Kupujący z UE często wpisuje sam numer, bez prefiksu kraju. Prefiks jest
     * częścią numeru VAT UE (Grecja: EL), więc dokładamy go z kraju adresu
     * rozliczeniowego — bez niego KSeF i Fakturownia nie rozpoznają nabywcy.
     *
     * @param string $country Kraj adresu rozliczeniowego (ISO 3166-1 alfa-2).
     * @return array{0: string, 1: string} Numer i `buyer_tax_no_kind`.
     */
    public static function forBuyer( string $nip, string $country ): array
    {
        $normalized = self::normalize( $nip );

        if ( $normalized === '' ) {
            return array( '', '' );
        }

        $country = strtoupper( trim( $country ) );

        if ( ! self::isPolish( $normalized ) ) {
            return array( $normalized, self::kind( $normalized ) );
        }

        if ( $country === '' || $country === 'PL' ) {
            return array( $normalized, '' );
        }

        $prefix = $country === 'GR' ? 'EL' : $country;

        if ( in_array( $prefix, explode( ' ', self::EU_PREFIXES ), true ) ) {
            return array( $prefix . $normalized, 'nip_ue' );
        }

        return array( $normalized, 'other' );
    }

    /**
     * Format a Polish NIP as 123-456-78-90; other numbers stay normalised.
     */
    public static function format( string $nip ): string
    {
        $nip = self::normalize( $nip );

        if ( ! self::isPolish( $nip ) || strlen( $nip ) !== 10 ) {
            return $nip;
        }

        return substr( $nip, 0, 3 ) . '-' . substr( $nip, 3, 3 ) . '-' . substr( $nip, 6, 2 ) . '-' . substr( $nip, 8, 2 );
    }
}
