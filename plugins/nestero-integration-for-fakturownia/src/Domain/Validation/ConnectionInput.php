<?php

/**
 * Validation of the Fakturownia connection details.
 *
 * @package Nestero\Fakturownia\Domain\Validation
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Domain\Validation;

/**
 * One set of rules for the settings form, the connection test and the wizard.
 */
final class ConnectionInput
{
    /**
     * Subdomain as typed, reduced to the account name.
     *
     * Przyjmuje także pełny adres („https://firma.fakturownia.pl/") — ludzie
     * wklejają to, co widzą w pasku przeglądarki. Zostają wyłącznie znaki
     * dozwolone w nazwie hosta, więc żądanie zawsze trafia do *.fakturownia.pl.
     */
    public static function sanitizeSubdomain( string $subdomain ): string
    {
        $subdomain = strtolower( trim( $subdomain ) );
        $subdomain = preg_replace( '/^https?:\/\//', '', $subdomain ) ?? $subdomain;
        $subdomain = preg_replace( '/\.fakturownia\.pl.*$/', '', $subdomain ) ?? $subdomain;

        return preg_replace( '/[^a-z0-9\-]/', '', $subdomain ) ?? '';
    }

    /**
     * Reason the details cannot be used, or null when they look right.
     *
     * @param string $subdomain          Subdomena po sanityzacji.
     * @param string $token              Token wpisany w formularzu (pusty = bez zmiany).
     * @param string $previous_token     Token zapisany wcześniej.
     * @param string $previous_subdomain Subdomena zapisana wcześniej (pusta = nie sprawdzaj).
     */
    public static function problem( string $subdomain, string $token, string $previous_token, string $previous_subdomain = '' ): ?string
    {
        if ( $subdomain === '' || strlen( $subdomain ) > 63 ) {
            return __( 'The subdomain is required and may be at most 63 characters long (lowercase letters, digits, hyphen).', 'nestero-integration-for-fakturownia' );
        }

        if ( $token === '' ) {
            if ( $previous_token === '' ) {
                return __( 'Enter the API token — without it the plugin cannot reach Fakturownia.', 'nestero-integration-for-fakturownia' );
            }

            // Token należy do konta. Zapisany token przy innej subdomenie
            // poleciałby do cudzego konta Fakturowni.
            if ( $previous_subdomain !== '' && $subdomain !== $previous_subdomain ) {
                return __( 'You changed the subdomain — enter the API token of that account as well.', 'nestero-integration-for-fakturownia' );
            }

            return null;
        }

        $length = strlen( $token );

        if ( $length < 10 || $length > 128 ) {
            return __( 'The API token has an unusual length (10–128 characters expected) — check whether you copied all of it.', 'nestero-integration-for-fakturownia' );
        }

        if ( preg_match( '/[^A-Za-z0-9._\-\/]/', $token ) === 1 ) {
            return __( 'The API token contains unexpected characters — copy it again from the Fakturownia panel.', 'nestero-integration-for-fakturownia' );
        }

        return null;
    }
}
