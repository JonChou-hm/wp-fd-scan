<?php

/**
 * WordPress HTTP API client.
 *
 * @package Nestero\Fakturownia\Infrastructure\Http
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Http;

use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use WP_Error;

/**
 * HTTP client implementation based on wp_remote_* functions.
 */
final class WpHttpClient implements HttpClientInterface
{
    private int $defaultTimeout = 15;
    private Logger $logger;

    /**
     * Czy zapisywać w logu treść zapytań i odpowiedzi.
     *
     * Domyślnie nie: payload faktury to komplet danych rozliczeniowych klienta,
     * a log żyje w bazie sklepu tygodniami. Diagnostyka włącza się świadomie
     * w Ustawieniach → Zaawansowane.
     */
    private bool $logBodies = false;

    public function __construct( int $timeout = 15, ?Logger $logger = null, bool $log_bodies = false )
    {
        $this->defaultTimeout = $timeout;
        $this->logger         = $logger ?? new Logger();
        $this->logBodies      = $log_bodies;
    }

    public function get( string $url, array $args = array() ): HttpResponse
    {
        return $this->request( 'GET', $url, array(), $args );
    }

    public function post( string $url, array $body = array(), array $args = array() ): HttpResponse
    {
        return $this->request( 'POST', $url, $body, $args );
    }

    public function put( string $url, array $body = array(), array $args = array() ): HttpResponse
    {
        return $this->request( 'PUT', $url, $body, $args );
    }

    public function delete( string $url, array $args = array() ): HttpResponse
    {
        return $this->request( 'DELETE', $url, array(), $args );
    }

    /**
     * Execute a remote request.
     *
     * @param array<string, mixed> $body Request body.
     * @param array<string, mixed> $args Request arguments.
     */
    private function request( string $method, string $url, array $body = array(), array $args = array() ): HttpResponse
    {
        $args['method']  = $method;
        $args['timeout'] = $args['timeout'] ?? $this->defaultTimeout;

        // Odpowiedź API to kilka(dziesiąt) KB. Limit chroni pamięć przed
        // niespodziewaną treścią (strona błędu z osadzonymi zasobami).
        $args['limited_response_size'] = $args['limited_response_size'] ?? 2 * MB_IN_BYTES;

        if ( ! isset( $args['headers'] ) ) {
            $args['headers'] = array();
        }

        if ( ! isset( $args['headers']['Accept'] ) ) {
            $args['headers']['Accept'] = 'application/json';
        }

        if ( in_array( $method, array( 'POST', 'PUT' ), true ) && ! empty( $body ) ) {
            $args['body']                    = wp_json_encode( $body );
            $args['headers']['Content-Type'] = 'application/json';
        }

        $start    = microtime( true );
        $response = wp_remote_request( $url, $args );
        $duration = (int) ( ( microtime( true ) - $start ) * 1000 );

        if ( $response instanceof WP_Error ) {
            $result = new HttpResponse(
                0,
                array(),
                array(),
                sanitize_text_field( $response->get_error_message() )
            );

            $this->logger->log(
                'http_request',
                $this->context(
                    $url,
                    $method,
                    array( 'error' => $result->error ),
                    (string) ( $args['body'] ?? '' )
                ),
                null,
                null,
                null,
                null,
                0,
                $duration,
                1,
                'network_error',
                $result->error
            );

            return $result;
        }

        $status   = wp_remote_retrieve_response_code( $response );
        $raw_body = wp_remote_retrieve_body( $response );
        $headers  = wp_remote_retrieve_headers( $response );
        $headers  = is_array( $headers ) ? $headers : $headers->getAll();

        $parsed = $this->parseBody( $raw_body );

        // Strona utrzymaniowa albo zapory przychodzi z kodem 200 i HTML-em w
        // treści. Jako „pusty dokument" nadpisywała numer faktury i token PDF,
        // a przy szukaniu po oid mówiła, że dokumentu nie ma.
        $error_code = null;
        $error      = null;

        if ( $status >= 400 ) {
            $error_code = 'http_error';
        } elseif ( $parsed === null ) {
            $error_code = 'invalid_response';
            $error      = __( 'Fakturownia returned a response that is not JSON. The service may be under maintenance — the plugin will try again.', 'nestero-integration-for-fakturownia' );
        }

        $parsed  = $parsed ?? array();
        $message = $error_code === 'http_error' ? $this->buildHttpErrorMessage( $status, $parsed, $raw_body ) : $error;

        // Udane żądanie to wpis, który niczego nie diagnozuje: przy każdej fakturze
        // powstawało ich kilka (szukanie po oid, klient, dokument, PDF), a logi
        // rosły szybciej, niż czyściło je zadanie retencji. Zostają błędy; komplet
        // wraca po włączeniu szczegółowych logów.
        if ( $error_code === null && ! $this->logBodies ) {
            return new HttpResponse( (int) $status, $parsed, $headers );
        }

        $this->logger->log(
            'http_request',
            $this->context(
                $url,
                $method,
                array( 'status' => (int) $status ),
                (string) ( $args['body'] ?? '' ),
                $raw_body
            ),
            null,
            null,
            null,
            null,
            (int) $status,
            $duration,
            1,
            $error_code,
            $message
        );

        return new HttpResponse( (int) $status, $parsed, $headers, $error );
    }

    /**
     * Build the log context for a single request.
     *
     * @param array<string, mixed> $extra Pola specyficzne dla wyniku.
     * @return array<string, mixed>
     */
    private function context( string $url, string $method, array $extra, string $request_body, ?string $response_body = null ): array
    {
        $context = array_merge(
            array(
                'url'    => $url,
                'method' => $method,
            ),
            $extra
        );

        if ( ! $this->logBodies ) {
            return $context;
        }

        $context['request_body'] = $this->bodyForLog( $request_body );

        if ( $response_body !== null ) {
            $context['response_body'] = $this->bodyForLog( $response_body );
        }

        return $context;
    }

    /**
     * Prepare a body for logging.
     *
     * Rozłożony JSON przechodzi przez maskowanie loggera (token, e-mail,
     * telefon, NIP) — string przeszedłby przez nie nietknięty, bo Redactor
     * patrzy na nazwy kluczy, nie na treść.
     *
     * @return array<string, mixed>|string
     */
    private function bodyForLog( string $raw ): array|string
    {
        if ( $raw === '' ) {
            return '';
        }

        $decoded = json_decode( $raw, true );

        return is_array( $decoded ) ? $decoded : $this->truncate( $raw );
    }

    /**
     * Parse JSON body; an empty body is an empty array, anything else is null.
     *
     * @return array<string, mixed>|null
     */
    private function parseBody( string $body ): ?array
    {
        if ( $body === '' ) {
            return array();
        }

        $decoded = json_decode( $body, true );

        return is_array( $decoded ) ? $decoded : null;
    }

    /**
     * Build a short, log-safe message from an HTTP error response.
     *
     * @param array<string, mixed> $parsed
     */
    private function buildHttpErrorMessage( int $status, array $parsed, string $raw_body ): string
    {
        if ( isset( $parsed['message'] ) ) {
            $message = is_array( $parsed['message'] )
                ? wp_json_encode( $parsed['message'] )
                : (string) $parsed['message'];

            return sanitize_text_field( (string) $message );
        }

        if ( isset( $parsed['error'] ) ) {
            return sanitize_text_field( (string) $parsed['error'] );
        }

        if ( $raw_body !== '' ) {
            return sanitize_text_field( $this->truncate( $raw_body ) );
        }

        return sprintf(
            /* translators: %d = HTTP status code */
            __( 'HTTP error %d with an empty response.', 'nestero-integration-for-fakturownia' ),
            $status
        );
    }

    /**
     * Truncate a string for safe logging.
     */
    private function truncate( string $text, int $limit = 2000 ): string
    {
        if ( mb_strlen( $text ) <= $limit ) {
            return $text;
        }

        return mb_substr( $text, 0, $limit ) . '...';
    }
}
