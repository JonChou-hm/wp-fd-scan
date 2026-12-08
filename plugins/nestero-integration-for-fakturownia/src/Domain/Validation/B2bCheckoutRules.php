<?php

/**
 * Checkout rules for company orders.
 *
 * @package Nestero\Fakturownia\Domain\Validation
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Domain\Validation;

/**
 * Decides what is wrong with the tax number on a checkout submission.
 *
 * Reguły żyły w dwóch kopiach — jedna w zamawianiu klasycznym, druga miała
 * powstać w blokowym. Druga nie powstała, więc zamówienie firmowe bez NIP-u
 * przechodziło przez Store API bez słowa. Jedno źródło prawdy zamyka tę klasę
 * błędów: obie ścieżki pytają o werdykt tutaj i tylko różnie go pokazują.
 */
final class B2bCheckoutRules
{
    /** Firma bez NIP-u przy włączonym wymogu — zamawianie stoi. */
    public const NIP_REQUIRED = 'nip_required';

    /** Błędny NIP przy twardej walidacji — zamawianie stoi. */
    public const NIP_INVALID = 'nip_invalid';

    /** Błędny NIP przy walidacji miękkiej — klient dostaje ostrzeżenie i idzie dalej. */
    public const NIP_SUSPECT = 'nip_suspect';

    /**
     * Verdict for a single checkout submission, or null when nothing is wrong.
     *
     * @param string $nip               Tax number as entered.
     * @param string $company           Company name as entered.
     * @param bool   $nip_required_b2b  Hard rule: a company order must carry a tax number.
     * @param bool   $validate_nip      Whether the tax number is checked at all.
     * @param bool   $blocks_on_invalid Whether an invalid tax number stops the sale.
     */
    public static function check(
        string $nip,
        string $company,
        bool $nip_required_b2b,
        bool $validate_nip,
        bool $blocks_on_invalid
    ): ?string {
        $nip     = trim( $nip );
        $company = trim( $company );

        if ( $nip === '' ) {
            return ( $company !== '' && $nip_required_b2b ) ? self::NIP_REQUIRED : null;
        }

        if ( ! $validate_nip || NipValidator::isValid( $nip ) ) {
            return null;
        }

        return $blocks_on_invalid ? self::NIP_INVALID : self::NIP_SUSPECT;
    }

    /**
     * Whether a verdict must stop the sale.
     */
    public static function blocks( ?string $verdict ): bool
    {
        return $verdict === self::NIP_REQUIRED || $verdict === self::NIP_INVALID;
    }

    /**
     * Message shown to the customer.
     */
    public static function message( string $verdict ): string
    {
        switch ( $verdict ) {
            case self::NIP_REQUIRED:
                return __( 'Enter a tax number (NIP) — it is required for a company order.', 'nestero-integration-for-fakturownia' );
            case self::NIP_INVALID:
                return __( 'The tax number (NIP) you entered is not valid.', 'nestero-integration-for-fakturownia' );
            default:
                return __( 'The tax number (NIP) you entered looks wrong — check it if you need a company invoice.', 'nestero-integration-for-fakturownia' );
        }
    }
}
