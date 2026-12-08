<?php

/**
 * Maps Fakturownia API responses to domain exceptions.
 *
 * @package Nestero\Fakturownia\Integrations\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\Fakturownia;

use Exception;
use Nestero\Fakturownia\Infrastructure\Http\HttpResponse;
use Nestero\Fakturownia\Infrastructure\Logging\Redactor;

/**
 * Translates HTTP status and response body to typed exceptions.
 */
final class FakturowniaErrorMapper
{
    /**
     * Throw an exception for an API error response.
     *
     * @throws Exception
     */
    public function throwIfError( HttpResponse $response ): void
    {
        if ( $response->isSuccess() ) {
            return;
        }

        // Komunikat trafia do opisu błędu dokumentu, do panelu i do logu — bez tokenu.
        $message     = Redactor::scrubText( $this->buildMessage( $response ) );
        $retry_after = $this->retryAfter( $response );

        // Kod wyjątku niesie status HTTP — to dla kodu. Treść jest dla człowieka:
        // wcześniej doklejaliśmy do niej „[AUTH]", „[NETWORK]" i podobne znaczniki,
        // które lądowały potem w panelu i w mailach do sklepu.
        $code = max( 0, $response->status );

        // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $code and $retry_after are integers, not output.
        match ( true ) {
            $response->status === 401 || $response->status === 403 => throw new AuthException( esc_html( $message ), $code ),
            $response->status === 429 => throw new RateLimitException( esc_html( $message ), $retry_after ),
            $response->status === 422 => throw new ValidationException( esc_html( $this->withHints( $message, $this->fieldErrors( $response ) ) ), $this->fieldErrors( $response ) ),
            default => throw new Exception( esc_html( $message ), $code ),
        };
        // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }

    /**
     * Field errors from a validation response.
     *
     * @return array<string, array<int, string>>
     */
    public function fieldErrors( HttpResponse $response ): array
    {
        $fields = array();

        foreach ( array( 'message', 'errors' ) as $key ) {
            if ( ! isset( $response->body[ $key ] ) || ! is_array( $response->body[ $key ] ) ) {
                continue;
            }

            foreach ( $response->body[ $key ] as $field => $errors ) {
                if ( ! is_string( $field ) ) {
                    continue;
                }

                $fields[ sanitize_key( $field ) ] = array_map(
                    static fn ( $error ): string => sanitize_text_field( is_scalar( $error ) ? (string) $error : '' ),
                    (array) $errors
                );
            }
        }

        return $fields;
    }

    /**
     * What the shop owner can do about a rejected field.
     *
     * Surowe „seller_name: nie może być puste" mówiło programiście, co się
     * stało, a właścicielowi sklepu — nic o tym, gdzie to poprawić.
     */
    public static function hint( string $field ): string
    {
        $hints = array(
            'seller_name'     => __( 'Fill in the seller details in Settings → Taxes and seller, or pick a department that has them.', 'nestero-integration-for-fakturownia' ),
            'seller_tax_no'   => __( 'Fill in the seller tax number in Settings → Taxes and seller, or pick a department that has it.', 'nestero-integration-for-fakturownia' ),
            'buyer_name'      => __( 'The order has no buyer name — add the billing name or company on the order.', 'nestero-integration-for-fakturownia' ),
            'buyer_tax_no'    => __( 'Check the tax number on the order.', 'nestero-integration-for-fakturownia' ),
            'buyer_email'     => __( 'Check the billing e-mail address on the order.', 'nestero-integration-for-fakturownia' ),
            'buyer_post_code' => __( 'Check the billing postcode on the order.', 'nestero-integration-for-fakturownia' ),
            'positions'       => __( 'Check the order items: names, quantities and prices.', 'nestero-integration-for-fakturownia' ),
            'department_id'   => __( 'The department chosen in Settings → Connection no longer exists in Fakturownia.', 'nestero-integration-for-fakturownia' ),
            'oid'             => __( 'Fakturownia already has a document with this order ID.', 'nestero-integration-for-fakturownia' ),
        );

        return $hints[ $field ] ?? '';
    }

    /**
     * Append the hints for every rejected field the plugin knows about.
     *
     * @param array<string, array<int, string>> $fields
     */
    private function withHints( string $message, array $fields ): string
    {
        $hints = array();

        foreach ( array_keys( $fields ) as $field ) {
            $hint = self::hint( $field );

            if ( $hint !== '' && $field !== 'oid' ) {
                $hints[] = $hint;
            }
        }

        return count( $hints ) > 0 ? $message . ' — ' . implode( ' ', array_unique( $hints ) ) : $message;
    }

    /**
     * Read the `Retry-After` header (seconds or HTTP-date).
     */
    private function retryAfter( HttpResponse $response ): ?int
    {
        /** @var array<string, mixed> $headers */
        $headers = array_change_key_case( $response->headers, CASE_LOWER );
        $raw     = $headers['retry-after'] ?? null;

        if ( $raw === null || $raw === '' ) {
            return null;
        }

        $value = is_array( $raw ) ? (string) reset( $raw ) : (string) $raw;

        if ( ctype_digit( trim( $value ) ) ) {
            return max( 1, (int) $value );
        }

        $timestamp = strtotime( $value );

        if ( $timestamp === false ) {
            return null;
        }

        return max( 1, $timestamp - time() );
    }

    /**
     * Build a human-readable message from response body.
     */
    private function buildMessage( HttpResponse $response ): string
    {
        if ( $response->error !== null ) {
            return $response->error;
        }

        // Fakturownia zwraca komunikat pod różnymi kluczami: `message` przy
        // walidacji (mapa pole => błędy), `error`/`errors` przy 5xx i części 4xx.
        foreach ( array( 'message', 'error', 'errors' ) as $key ) {
            if ( ! isset( $response->body[ $key ] ) ) {
                continue;
            }

            $message = $response->body[ $key ];

            if ( is_array( $message ) ) {
                $parts = array();
                foreach ( $message as $field => $errors ) {
                    $label   = is_string( $field ) ? sanitize_text_field( $field ) . ': ' : '';
                    $parts[] = $label . sanitize_text_field( implode( ', ', array_map( static fn ( $e ): string => is_scalar( $e ) ? (string) $e : '', (array) $errors ) ) );
                }

                return implode( '; ', $parts );
            }

            return sanitize_text_field( (string) $message );
        }

        return sprintf(
            /* translators: %d = HTTP status code */
            __( 'Fakturownia API error (HTTP %d).', 'nestero-integration-for-fakturownia' ),
            $response->status
        );
    }
}
