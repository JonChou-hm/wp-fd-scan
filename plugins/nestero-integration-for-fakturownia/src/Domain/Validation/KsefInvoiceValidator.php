<?php

/**
 * Local KSeF invoice payload validator.
 *
 * @package Nestero\Fakturownia\Domain\Validation
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Domain\Validation;

/**
 * Validates invoice payload before it is sent to Fakturownia.
 *
 * The goal is to catch data that the API would reject with HTTP 422 and turn
 * it into a non-retryable local error with a clear message for the merchant.
 */
final class KsefInvoiceValidator
{
    /**
     * @param array<string, mixed> $payload
     *
     * @throws KsefValidationException
     */
    public function validate( array $payload ): void
    {
        $this->validateBuyer( $payload );
        $this->validatePositions(
            (array) ( $payload['positions'] ?? array() ),
            $this->stringValue( $payload['kind'] ?? 'vat' ) === 'correction'
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @throws KsefValidationException
     */
    private function validateBuyer( array $payload ): void
    {
        $buyer_name = $this->stringValue( $payload['buyer_name'] ?? '' );

        if ( $buyer_name === '' ) {
            throw new KsefValidationException(
                esc_html__( 'The buyer name or company name is required.', 'nestero-integration-for-fakturownia' )
            );
        }

        $this->assertMaxLength( 'buyer_name', $buyer_name, 256 );

        $country = $this->stringValue( $payload['buyer_country'] ?? '' );

        if ( strlen( $country ) !== 2 ) {
            throw new KsefValidationException(
                esc_html__( 'The buyer country code must be two ISO characters.', 'nestero-integration-for-fakturownia' )
            );
        }

        $this->assertMaxLength( 'buyer_city', $this->stringValue( $payload['buyer_city'] ?? '' ), 64 );
        $this->assertMaxLength( 'buyer_street', $this->stringValue( $payload['buyer_street'] ?? '' ), 256 );
        $this->assertMaxLength( 'buyer_post_code', $this->stringValue( $payload['buyer_post_code'] ?? '' ), 12 );

        $email = $this->stringValue( $payload['buyer_email'] ?? '' );

        // Adres nie jest obowiązkowy ani na fakturze, ani w KSeF. Zamówienie
        // telefoniczne bez e-maila dostaje fakturę — tylko bez wysyłki (F-50).
        if ( $email !== '' && ! is_email( $email ) ) {
            throw new KsefValidationException(
                esc_html__( 'The buyer e-mail address is not valid.', 'nestero-integration-for-fakturownia' )
            );
        }

        $this->assertMaxLength( 'buyer_email', $email, 254 );

        $phone = $this->stringValue( $payload['buyer_phone'] ?? '' );

        if ( $phone !== '' && strlen( preg_replace( '/[^0-9+\-\s]/', '', $phone ) ?? '' ) > 16 ) {
            throw new KsefValidationException(
                esc_html__( 'The buyer phone number may be at most 16 characters long.', 'nestero-integration-for-fakturownia' )
            );
        }

        $company_flag = $this->stringValue( $payload['buyer_company'] ?? '' );

        if ( $company_flag !== '0' && $company_flag !== '1' ) {
            $this->assertMaxLength( 'buyer_company', $company_flag, 256 );
        }

        $tax_no_kind = $this->stringValue( $payload['buyer_tax_no_kind'] ?? '' );
        $tax_no      = $this->stringValue( $payload['buyer_tax_no'] ?? '' );

        if ( $tax_no_kind === 'empty' ) {
            return;
        }

        if ( $tax_no === '' ) {
            throw new KsefValidationException(
                esc_html__( 'A tax number is required for a B2B invoice.', 'nestero-integration-for-fakturownia' )
            );
        }

        $this->validateTaxNumber( $tax_no, $country, $tax_no_kind );
    }

    /**
     * @param array<int, array<string, mixed>> $positions
     * @param bool                             $is_correction Pozycje korekty mają inny kształt.
     *
     * @throws KsefValidationException
     */
    private function validatePositions( array $positions, bool $is_correction = false ): void
    {
        if ( count( $positions ) === 0 ) {
            throw new KsefValidationException(
                esc_html__( 'The invoice must contain at least one item.', 'nestero-integration-for-fakturownia' )
            );
        }

        foreach ( array_values( $positions ) as $index => $position ) {
            if ( ! is_array( $position ) ) {
                continue;
            }

            if ( $is_correction ) {
                $this->validateCorrectionPosition( $index, $position );

                continue;
            }

            $this->validateSinglePosition( $index, $position );
        }
    }

    /**
     * Validate one position of a correction document.
     *
     * Pozycja korekty opisuje RÓŻNICĘ: ilość i kwota bywają ujemne (zwrot) albo
     * zerowe (korekta samej ceny). Sprawdzamy więc to, co da się sprawdzić bez
     * dokumentu pierwotnego: nazwę, stawkę i oba stany — przed i po — z ilością,
     * która nie schodzi poniżej zera.
     *
     * @param array<string, mixed> $position
     *
     * @throws KsefValidationException
     */
    private function validateCorrectionPosition( int $index, array $position ): void
    {
        $name = $this->stringValue( $position['name'] ?? '' );

        if ( $name === '' ) {
            throw new KsefValidationException(
                /* translators: %d = position index */
                esc_html( sprintf( __( 'The name of item %d is required.', 'nestero-integration-for-fakturownia' ), $index + 1 ) )
            );
        }

        $this->assertMaxLength( 'position.name', $name, 256 );

        if ( $this->stringValue( $position['tax'] ?? '' ) === '' ) {
            throw new KsefValidationException(
                /* translators: %d = position index */
                esc_html( sprintf( __( 'The VAT rate of item %d is required.', 'nestero-integration-for-fakturownia' ), $index + 1 ) )
            );
        }

        foreach ( array( 'correction_before_attributes', 'correction_after_attributes' ) as $side ) {
            $attributes = $position[ $side ] ?? null;

            if ( ! is_array( $attributes ) ) {
                throw new KsefValidationException(
                    /* translators: %d = position index */
                    esc_html( sprintf( __( 'Item %d of the correction must describe the state before and after the change.', 'nestero-integration-for-fakturownia' ), $index + 1 ) )
                );
            }

            if ( (float) ( $attributes['quantity'] ?? 0 ) < 0 ) {
                throw new KsefValidationException(
                    /* translators: %d = position index */
                    esc_html( sprintf( __( 'The quantity of item %d of the correction cannot be negative.', 'nestero-integration-for-fakturownia' ), $index + 1 ) )
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $position
     *
     * @throws KsefValidationException
     */
    private function validateSinglePosition( int $index, array $position ): void
    {
        $name = $this->stringValue( $position['name'] ?? '' );

        if ( $name === '' ) {
            throw new KsefValidationException(
                /* translators: %d = position index */
                esc_html( sprintf( __( 'The name of item %d is required.', 'nestero-integration-for-fakturownia' ), $index + 1 ) )
            );
        }

        $this->assertMaxLength( 'position.name', $name, 256 );

        $quantity = (float) ( $position['quantity'] ?? 0 );

        if ( $quantity <= 0 ) {
            throw new KsefValidationException(
                /* translators: %d = position index */
                esc_html( sprintf( __( 'The quantity of item %d must be greater than zero.', 'nestero-integration-for-fakturownia' ), $index + 1 ) )
            );
        }

        $price = (float) ( $position['price_gross'] ?? 0 );

        if ( $price < 0 ) {
            throw new KsefValidationException(
                /* translators: %d = position index */
                esc_html( sprintf( __( 'The price of item %d cannot be negative.', 'nestero-integration-for-fakturownia' ), $index + 1 ) )
            );
        }

        $tax = $this->stringValue( $position['tax'] ?? '' );

        if ( $tax === '' ) {
            throw new KsefValidationException(
                /* translators: %d = position index */
                esc_html( sprintf( __( 'The VAT rate of item %d is required.', 'nestero-integration-for-fakturownia' ), $index + 1 ) )
            );
        }
    }

    /**
     * Check a tax number by its shape.
     *
     * O tym, czy to numer polski, decyduje sam numer i jego rodzaj, a nie kraj
     * adresu: polska firma z adresem w Niemczech ma polski NIP, a firma z UE
     * zawsze ma numer z prefiksem kraju.
     *
     * @throws KsefValidationException
     */
    private function validateTaxNumber( string $tax_no, string $country, string $kind = '' ): void
    {
        $clean = preg_replace( '/[\s\-]/', '', $tax_no ) ?? '';

        // Numer spoza UE (np. szwajcarski, brytyjski) nie ma wspólnego wzoru.
        if ( $kind === 'other' ) {
            $this->assertMaxLength( 'buyer_tax_no', $clean, 50 );

            return;
        }

        if ( preg_match( '/^[A-Za-z]{2}/', $clean ) === 1 && strtoupper( substr( $clean, 0, 2 ) ) !== 'PL' ) {
            // EU: two-letter prefix followed by 2 to 15 characters.
            if ( preg_match( '/^[A-Za-z]{2}[A-Za-z0-9]{2,15}$/', $clean ) !== 1 ) {
                throw new KsefValidationException(
                    esc_html__( 'The EU VAT number is not valid.', 'nestero-integration-for-fakturownia' )
                );
            }

            return;
        }

        $digits = preg_replace( '/[^0-9]/', '', $clean ) ?? '';

        if ( strlen( $digits ) !== 10 || ! ctype_digit( $digits ) ) {
            throw new KsefValidationException(
                esc_html__( 'A Polish tax number (NIP) must have 10 digits.', 'nestero-integration-for-fakturownia' )
            );
        }

        unset( $country );
    }

    /**
     * @throws KsefValidationException
     */
    private function assertMaxLength( string $field, string $value, int $max ): void
    {
        // Limity KSeF liczą znaki, nie bajty: „ą" to jeden znak, a w UTF-8 dwa
        // bajty — polska nazwa firmy odpadała przy połowie dozwolonej długości.
        if ( mb_strlen( $value ) > $max ) {
            throw new KsefValidationException(
                /* translators: 1: field name, 2: max length */
                esc_html( sprintf( __( 'Field %1$s exceeds the maximum length of %2$d characters.', 'nestero-integration-for-fakturownia' ), $field, $max ) )
            );
        }
    }

    /**
     * Collect validation warnings for a payload without throwing.
     *
     * Warnings are meant for proactive UI hints in the admin order screen.
     *
     * @param array<string, mixed> $payload
     * @return array<int, string>
     */
    public function collectWarnings( array $payload ): array
    {
        $warnings = array();
        $this->collectBuyerWarnings( $payload, $warnings );

        return $warnings;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<int, string>   $warnings
     */
    private function collectBuyerWarnings( array $payload, array &$warnings ): void
    {
        $buyer_name = $this->stringValue( $payload['buyer_name'] ?? '' );

        if ( $buyer_name === '' ) {
            $warnings[] = esc_html__( 'The buyer name or company name is required.', 'nestero-integration-for-fakturownia' );
        }

        $country = $this->stringValue( $payload['buyer_country'] ?? '' );

        if ( strlen( $country ) !== 2 ) {
            $warnings[] = esc_html__( 'The buyer country code must be two ISO characters.', 'nestero-integration-for-fakturownia' );
        }

        if ( $this->stringValue( $payload['buyer_city'] ?? '' ) === '' ) {
            $warnings[] = esc_html__( 'The buyer city is required.', 'nestero-integration-for-fakturownia' );
        }

        if ( $this->stringValue( $payload['buyer_street'] ?? '' ) === '' ) {
            $warnings[] = esc_html__( 'The buyer street and number are required.', 'nestero-integration-for-fakturownia' );
        }

        if ( $this->stringValue( $payload['buyer_post_code'] ?? '' ) === '' ) {
            $warnings[] = esc_html__( 'The buyer postcode is required.', 'nestero-integration-for-fakturownia' );
        }

        $email = $this->stringValue( $payload['buyer_email'] ?? '' );

        if ( $email !== '' && ! is_email( $email ) ) {
            $warnings[] = esc_html__( 'The buyer e-mail address is not valid.', 'nestero-integration-for-fakturownia' );
        }

        $phone = $this->stringValue( $payload['buyer_phone'] ?? '' );

        if ( $phone !== '' && strlen( preg_replace( '/[^0-9+\-\s]/', '', $phone ) ?? '' ) > 16 ) {
            $warnings[] = esc_html__( 'The buyer phone number may be at most 16 characters long.', 'nestero-integration-for-fakturownia' );
        }

        $tax_no_kind = $this->stringValue( $payload['buyer_tax_no_kind'] ?? '' );
        $tax_no      = $this->stringValue( $payload['buyer_tax_no'] ?? '' );

        if ( $tax_no_kind === 'empty' ) {
            return;
        }

        if ( $tax_no === '' ) {
            $warnings[] = esc_html__( 'A tax number is required for a B2B invoice.', 'nestero-integration-for-fakturownia' );
            return;
        }

        try {
            $this->validateTaxNumber( $tax_no, $country, $tax_no_kind );
        } catch ( KsefValidationException $e ) {
            $warnings[] = $e->getMessage();
        }
    }

    private function stringValue( mixed $value ): string
    {
        if ( is_string( $value ) ) {
            return $value;
        }

        if ( is_numeric( $value ) ) {
            return (string) $value;
        }

        return '';
    }
}
