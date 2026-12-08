<?php

/**
 * Fakturownia API adapter.
 *
 * @package Nestero\Fakturownia\Integrations\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\Fakturownia;

use Exception;
use Nestero\Fakturownia\Infrastructure\Http\HttpClientInterface;
use Nestero\Fakturownia\Infrastructure\Http\HttpResponse;
use Nestero\Fakturownia\Infrastructure\Logging\Redactor;
use Nestero\Fakturownia\Infrastructure\Settings\Credentials;
use Nestero\Fakturownia\Infrastructure\Settings\Settings;
use Nestero\Fakturownia\Infrastructure\Settings\SiteIdentity;

/**
 * Low-level adapter for Fakturownia REST API.
 */
final class FakturowniaProvider
{
    private FakturowniaErrorMapper $errorMapper;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly Settings $settings,
        private readonly Credentials $credentials
    ) {
        $this->errorMapper = new FakturowniaErrorMapper();
    }

    /**
     * Test the API connection.
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    public function testConnection(): array
    {
        $response = $this->get( '/invoices.json', array( 'per_page' => 1 ) );
        $this->errorMapper->throwIfError( $response );

        return $response->body;
    }

    /**
     * Test details typed in the settings form, without saving them.
     *
     * Przycisk testu ma sprawdzać to, co widać w polach. Wcześniej sprawdzał
     * zapisane dane, więc nowy token przed zapisem dawał wynik starego.
     *
     * @param string $subdomain Subdomena po sanityzacji (tylko [a-z0-9-]).
     * @param string $token     Token do sprawdzenia.
     * @throws Exception
     */
    public function testConnectionWith( string $subdomain, string $token ): void
    {
        $url = 'https://' . $subdomain . '.fakturownia.pl/invoices.json?' . http_build_query(
            array(
                'per_page'  => 1,
                'api_token' => $token,
            ),
            '',
            '&'
        );

        $this->errorMapper->throwIfError( $this->http->get( $url, $this->defaultArgs() ) );
    }

    /**
     * Departments of the account, as Fakturownia returns them.
     *
     * @return array<int|string, mixed>
     * @throws Exception
     */
    public function listDepartments(): array
    {
        $response = $this->get( '/departments.json' );
        $this->errorMapper->throwIfError( $response );

        return $response->body;
    }

    /**
     * Find a document by its external order id.
     *
     * Pierwszy element listy brany „na wiarę" podpinał dowolny dokument, który
     * API zwróciło — korektę, proformę albo fakturę innego sklepu, gdy filtr
     * nie zadziałał tak, jak zakładaliśmy. Zostaje wyłącznie dokument o dokładnie
     * tym `oid` (i rodzaju, gdy go podano); anulowany przegrywa z żywym.
     *
     * @param string $kind Rodzaj dokumentu (`vat`, `correction`…); pusty = dowolny.
     * @return array<string, mixed>|null
     * @throws Exception
     */
    public function findInvoiceByOid( string $oid, string $kind = '' ): ?array
    {
        if ( $oid === '' ) {
            return null;
        }

        // `period=all`: domyślny okres listy nie jest udokumentowany, a dokument
        // sprzed miesiąca (ponowienie po długiej awarii) musi się znaleźć.
        $query = array(
            'oid'      => $oid,
            'period'   => 'all',
            'per_page' => 25,
        );

        if ( $kind !== '' ) {
            $query['kind'] = $kind;
        }

        $response = $this->get( '/invoices.json', $query );
        $this->errorMapper->throwIfError( $response );

        $match     = null;
        $cancelled = null;

        foreach ( $response->body as $item ) {
            if ( ! is_array( $item ) || ! isset( $item['oid'] ) || (string) $item['oid'] !== $oid ) {
                continue;
            }

            if ( $kind !== '' && isset( $item['kind'] ) && (string) $item['kind'] !== $kind ) {
                continue;
            }

            if ( self::isCancelled( $item ) ) {
                $cancelled = $cancelled ?? $item;
                continue;
            }

            $match = $item;
            break;
        }

        return $match ?? $cancelled;
    }

    /**
     * All active sales documents carrying exactly this `oid`.
     *
     * Bez filtra `kind` w zapytaniu: dokument z samym numerem zamówienia mogła
     * wystawić inna integracja jako paragon albo rachunek — „jedna faktura na
     * zamówienie" obejmuje każdy dokument sprzedaży, nie tylko fakturę VAT.
     *
     * @param array<int, string> $kinds Rodzaje dokumentów sprzedaży.
     * @return array<int, array<string, mixed>>
     * @throws Exception
     */
    public function findSalesDocumentsByOid( string $oid, array $kinds ): array
    {
        if ( $oid === '' ) {
            return array();
        }

        $response = $this->get(
            '/invoices.json',
            array(
                'oid'      => $oid,
                'period'   => 'all',
                'per_page' => 25,
            )
        );
        $this->errorMapper->throwIfError( $response );

        $found = array();

        foreach ( $response->body as $item ) {
            if ( ! is_array( $item ) || ! isset( $item['oid'] ) || (string) $item['oid'] !== $oid ) {
                continue;
            }

            if ( ! in_array( (string) ( $item['kind'] ?? '' ), $kinds, true ) || self::isCancelled( $item ) || empty( $item['id'] ) ) {
                continue;
            }

            $found[] = $item;
        }

        return $found;
    }

    /**
     * Create a document in Fakturownia.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws Exception
     */
    public function createDocument( array $payload ): array
    {
        $response = $this->post( '/invoices.json', array( 'invoice' => $payload ) );
        $this->errorMapper->throwIfError( $response );

        return $response->body;
    }

    /**
     * Get a document by remote id.
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    public function getDocument( int $remote_id ): array
    {
        $response = $this->get( '/invoices/' . $remote_id . '.json' );
        $this->errorMapper->throwIfError( $response );

        return $response->body;
    }

    /**
     * Send a document by email.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     * @throws Exception
     */
    public function sendByEmail( int $remote_id, array $options = array() ): array
    {
        $response = $this->post( '/invoices/' . $remote_id . '/send_by_email.json', $options );

        // Some errors are returned as HTTP 200 with status error.
        if ( $response->status === 200 && isset( $response->body['status'] ) && $response->body['status'] === 'error' ) {
            $message = (string) ( $response->body['message'] ?? esc_html__( 'The e-mail could not be sent.', 'nestero-integration-for-fakturownia' ) );
            throw new Exception( esc_html( $message ) );
        }

        $this->errorMapper->throwIfError( $response );

        return $response->body;
    }

    /**
     * Download the invoice PDF as binary content.
     *
     * Pobranie idzie przez serwer sklepu — token nie wycieka do przeglądarki.
     *
     * @throws Exception
     */
    public function downloadPdf( int $remote_id ): string
    {
        $base = $this->settings->apiBaseUrl();

        if ( $base === '' ) {
            throw new Exception( esc_html__( 'The Fakturownia subdomain is not configured.', 'nestero-integration-for-fakturownia' ) );
        }

        $url = $base . '/invoices/' . $remote_id . '.pdf?' . http_build_query(
            array( 'api_token' => $this->credentials->getToken() ),
            '',
            '&'
        );

        $response = wp_remote_get(
            $url,
            array(
                'timeout'               => max( 30, (int) $this->settings->get( 'advanced', 'timeout', 15 ) ),
                'limited_response_size' => 10 * MB_IN_BYTES,
            )
        );

        // Komunikat WordPressa potrafi nieść cały adres z tokenem („User has
        // blocked requests through HTTP to the URL: …?api_token=…").
        if ( is_wp_error( $response ) ) {
            throw new Exception( esc_html( Redactor::scrubText( $response->get_error_message() ) ) );
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        $body   = (string) wp_remote_retrieve_body( $response );

        if ( $status !== 200 || $body === '' ) {
            throw new Exception(
                esc_html(
                    sprintf(
                        /* translators: %d = HTTP status code */
                        __( 'Could not download the invoice PDF (HTTP %d).', 'nestero-integration-for-fakturownia' ),
                        $status
                    )
                )
            );
        }

        // Strona utrzymaniowa przychodzi z kodem 200. Bez tej kontroli klient
        // dostawał „Trwają prace serwisowe" w załączniku nazwanym faktura.pdf.
        if ( ! self::isPdf( $body ) ) {
            throw new Exception( esc_html__( 'Fakturownia returned something other than a PDF (probably a maintenance page). The e-mail will be retried.', 'nestero-integration-for-fakturownia' ) );
        }

        return $body;
    }

    /**
     * Cancel a document.
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    public function cancelDocument( int $remote_id, string $reason = '' ): array
    {
        $response = $this->post(
            '/invoices/cancel.json',
            array(
				'cancel_invoice_id' => $remote_id,
				'cancel_reason'     => $reason,
			)
        );
        $this->errorMapper->throwIfError( $response );

        // Odpowiedź `{"code":"success"}` nie mówi, czy dokument anulowano — przy
        // ostatniej fakturze Fakturownia potrafi odmówić. Wierzymy dopiero
        // dokumentowi: anulowany ma `kind: "canceled"`.
        $document = $this->getDocument( $remote_id );

        if ( ! self::isCancelled( $document ) ) {
            throw new Exception(
                esc_html__( 'Fakturownia accepted the request, but the document is still active, so the store did not mark it as cancelled. Check the document in Fakturownia — if it should not exist, cancel or correct it there.', 'nestero-integration-for-fakturownia' )
            );
        }

        return $document;
    }

    /**
     * Change invoice status.
     *
     * Allowed statuses: issued, sent, paid.
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    public function changeStatus( int $remote_id, string $status ): array
    {
        $allowed = array( 'issued', 'sent', 'paid' );

        if ( ! in_array( $status, $allowed, true ) ) {
            throw new Exception(
                esc_html__( 'Invalid document status.', 'nestero-integration-for-fakturownia' )
            );
        }

        $path     = '/invoices/' . $remote_id . '/change_status.json?status=' . rawurlencode( $status );
        $response = $this->post( $path );
        $this->errorMapper->throwIfError( $response );

        return $response->body;
    }

    /**
     * GET request wrapper.
     *
     * @param array<string, mixed> $query
     */
    private function get( string $path, array $query = array() ): HttpResponse
    {
        $url = $this->buildUrl( $path, $query );

        return $this->http->get( $url, $this->defaultArgs() );
    }

    /**
     * Whether Fakturownia reports the document as cancelled.
     *
     * Fakturownia anuluje dokument, zmieniając jego rodzaj na `kind: "canceled"`
     * — `status` (np. „paid") i flaga `cancelled` (false) zostają bez zmian
     * (konto testowe i sklep produkcyjny, 2026-10-18). Flagę i status
     * sprawdzamy dodatkowo, na wypadek innej postaci odpowiedzi.
     *
     * @param array<string, mixed> $document
     */
    public static function isCancelled( array $document ): bool
    {
        if ( in_array( (string) ( $document['kind'] ?? '' ), array( 'canceled', 'cancelled' ), true ) ) {
            return true;
        }

        if ( ! empty( $document['cancelled'] ) && $document['cancelled'] !== 'false' ) {
            return true;
        }

        return in_array( (string) ( $document['status'] ?? '' ), array( 'cancelled', 'canceled' ), true );
    }

    /**
     * Whether a downloaded body is a PDF document.
     */
    public static function isPdf( string $body ): bool
    {
        return strncmp( ltrim( substr( $body, 0, 1024 ) ), '%PDF-', 5 ) === 0;
    }

    /**
     * POST request wrapper.
     *
     * Każdy POST coś w Fakturowni zapisuje (dokument, klient, wysyłka, status),
     * więc tu stoi bramka dla kopii sklepu: staging z produkcyjną bazą i tokenem
     * nie może wystawiać prawdziwych dokumentów.
     *
     * @param array<string, mixed> $body
     * @throws SiteMovedException Gdy ta kopia sklepu nie może zapisywać w Fakturowni.
     */
    private function post( string $path, array $body = array() ): HttpResponse
    {
        $this->assertMaySend();

        $url = $this->buildUrl( $path );

        return $this->http->post( $url, $body, $this->defaultArgs() );
    }

    /**
     * Refuse to write to Fakturownia from a moved or non-production copy.
     *
     * @throws SiteMovedException
     */
    public function assertMaySend(): void
    {
        $reason = SiteIdentity::blockReason( (bool) $this->settings->get( 'advanced', SiteIdentity::ALLOW_NON_PROD_KEY, false ) );

        if ( $reason === '' ) {
            return;
        }

        $message = $reason === 'site_moved'
            ? __( 'The store runs under a different address than the one Fakturownia was connected on (a copy or a moved site?). Nothing is sent to Fakturownia until you confirm this is the production store.', 'nestero-integration-for-fakturownia' )
            : __( 'WordPress reports a non-production environment. Nothing is sent to Fakturownia until you allow it in Settings → Advanced.', 'nestero-integration-for-fakturownia' );

        throw new SiteMovedException( esc_html( $message ), $reason ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $reason is one of two literals.
    }

    /**
     * Build full API URL with authentication.
     *
     * @param array<string, mixed> $query
     */
    private function buildUrl( string $path, array $query = array() ): string
    {
        $base = $this->settings->apiBaseUrl();

        if ( $base === '' ) {
            throw new Exception( esc_html__( 'The Fakturownia subdomain is not configured.', 'nestero-integration-for-fakturownia' ) );
        }

        $query['api_token'] = $this->credentials->getToken();
        $url                = $base . $path;

        if ( strpos( $url, '?' ) === false ) {
            $url .= '?' . http_build_query( $query, '', '&' );
        } else {
            $url .= '&' . http_build_query( $query, '', '&' );
        }

        return $url;
    }

    /**
     * Default request args.
     *
     * @return array<string, mixed>
     */
    private function defaultArgs(): array
    {
        return array(
            'timeout' => $this->settings->get( 'advanced', 'timeout', 15 ),
            'headers' => array(
                'Accept' => 'application/json',
            ),
        );
    }
}
