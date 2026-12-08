<?php

/**
 * Sends the invoice to the customer by email.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Infrastructure\Logging\Redactor;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use Nestero\Fakturownia\Infrastructure\Settings\Settings;
use Nestero\Fakturownia\Infrastructure\Storage\TempPdf;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;
use WC_Order;

/**
 * Delivers a created invoice through the configured channel (FR-E-01):
 * - 'woocommerce' (default): PDF pobrany przez serwer sklepu i wysłany mailem
 *   Woo (pełna kontrola treści i nadawcy po stronie WordPressa),
 * - 'fakturownia': wysyłka przez API `/send_by_email.json` (treść i nadawca
 *   konfigurowane w panelu Fakturowni),
 * - 'disabled': brak wysyłki.
 */
final class SendInvoiceEmail
{
    public function __construct(
        private readonly FakturowniaProvider $provider,
        private readonly InvoiceRepository $repository,
        private readonly Settings $settings,
        private readonly Logger $logger
    ) {
    }

    /**
     * Execute email sending for the given local invoice row.
     *
     * @param bool $automatic Wysyłka zlecona przez automat po wystawieniu (nie przycisk).
     * @throws Exception
     */
    public function execute( int $invoice_row_id, bool $automatic = false ): void
    {
        $record = $this->repository->findById( $invoice_row_id );

        if ( $record === null ) {
            throw new Exception( esc_html__( 'No such invoice was found.', 'nestero-integration-for-fakturownia' ) );
        }

        if ( $record['remote_id'] === null ) {
            throw new Exception( esc_html__( 'The remote invoice id is missing.', 'nestero-integration-for-fakturownia' ) );
        }

        // Automat wysyła dokument raz. Ponowne podpięcie tej samej faktury (po
        // zerwanym połączeniu, po odświeżeniu) zlecało kolejny mail z tym samym
        // PDF-em. Przycisk w panelu wysyła zawsze — to świadoma decyzja.
        if ( $automatic && ! empty( $record['emailed_at'] ) ) {
            return;
        }

        $remote_id = (int) $record['remote_id'];
        $order_id  = (int) $record['order_id'];
        $order     = wc_get_order( $order_id );

        if ( ! $order instanceof WC_Order ) {
            throw new Exception( esc_html__( 'The order does not exist.', 'nestero-integration-for-fakturownia' ) );
        }

        $channel = $this->settings->emailChannel();

        if ( $channel === 'disabled' ) {
            return;
        }

        // Wyłączenie wysyłki dla pojedynczego zamówienia (FR-E-08).
        if ( $order->get_meta( '_nestero_fakt_no_email', true ) === '1' ) {
            $this->logger->log(
                'email_skipped',
                array( 'reason' => 'order_opt_out' ),
                $order_id,
                $invoice_row_id,
                $remote_id,
                null,
                null,
                null,
                1,
                null,
                null
            );

            return;
        }

        // Bez adresu nie wysyłamy niczym. Fakturownia przy pustym adresie bierze
        // e-mail klienta o tej samej nazwie (konto testowe, 3.11) — faktura
        // poszłaby do obcej osoby. Dokument dostaje znacznik widoczny w panelu.
        if ( ! is_email( sanitize_email( (string) $order->get_billing_email() ) ) ) {
            $message = __( 'The order has no e-mail address, so the invoice was not sent. Add the address to the billing details and send the invoice from the order screen.', 'nestero-integration-for-fakturownia' );

            $this->repository->update( $invoice_row_id, array( 'email_skipped' => 'no_address' ) );
            $this->logger->warning( 'email_skipped', array( 'reason' => 'no_address' ), $order_id, $invoice_row_id, $message );

            if ( ! $automatic ) {
                throw new Exception( esc_html( $message ) );
            }

            return;
        }

        // Jedna faktura na zamówienie: dokument oznaczony jako podwójny nie idzie
        // do klienta automatem, a przed wysyłką sprawdzamy jeszcze raz — druga
        // integracja mogła wystawić swój dokument kilka sekund po naszym.
        if ( $automatic && in_array( (string) $record['document_kind'], CreateInvoiceForOrder::salesKinds(), true ) ) {
            $duplicate = (string) ( $record['review_code'] ?? '' ) === DuplicateGuard::REVIEW_CODE
                || ( new DuplicateGuard( $this->provider, $this->repository, $this->logger ) )->check( $order, $invoice_row_id, $remote_id );

            if ( $duplicate ) {
                $this->logger->log( 'email_skipped', array( 'reason' => 'duplicate_document' ), $order_id, $invoice_row_id, $remote_id, null, null, null, 1, null, null );

                return;
            }
        }

        /**
         * Pozwala wstrzymać wysyłkę e-maila (np. Pro: do nadania numeru KSeF).
         *
         * Zwróć false, aby wstrzymać; konsument filtra odpowiada za ponowne
         * zakolejkowanie `nestero_fakt_send_email`, gdy warunek minie.
         *
         * @param bool                 $should_send Domyślnie true.
         * @param array<string, mixed> $record      Lokalny rekord faktury.
         * @param WC_Order             $order       Zamówienie.
         */
        if ( ! (bool) apply_filters( 'nestero_fakt_should_send_email', true, $record, $order ) ) {
            return;
        }

        if ( $channel === 'fakturownia' ) {
            $this->sendViaFakturownia( $order, $remote_id );
        } else {
            $this->sendViaWooCommerce( $order, $record, $remote_id );
        }

        $sent = array(
            'emailed_at'    => gmdate( 'Y-m-d H:i:s' ),
            'email_skipped' => null,
        );

        if ( (string) $record['state'] !== 'paid' ) {
            $sent['state']         = 'sent';
            $sent['remote_status'] = 'sent';
        }

        $this->repository->update( $invoice_row_id, $sent );

        // Znacznik wysyłki (FR-E-07) — chroni przed duplikatem i dokumentuje moment.
        $order->update_meta_data( '_fakturownia_email_sent_at', (string) time() );
        $order->save();

        $this->logger->log(
            'email_sent',
            array(
                'email'   => $order->get_billing_email(),
                'channel' => $channel,
            ),
            $order_id,
            $invoice_row_id,
            $remote_id,
            (string) $record['state'] === 'paid' ? 'paid' : 'sent',
            200,
            null,
            1,
            null,
            null
        );

        /**
         * Faktura wysłana e-mailem.
         *
         * @param int $order_id       Zamówienie.
         * @param int $invoice_row_id Lokalny rekord faktury.
         */
        do_action( 'nestero_fakt_invoice_sent', $order_id, $invoice_row_id );
    }

    /**
     * Send via Fakturownia's send_by_email endpoint.
     *
     * @throws Exception
     */
    private function sendViaFakturownia( WC_Order $order, int $remote_id ): void
    {
        $recipients = array( sanitize_email( $order->get_billing_email() ) );
        $additional = $this->settings->get( 'emails', 'additional_to', array() );

        if ( is_array( $additional ) && ! empty( $additional ) ) {
            $recipients = array_merge( $recipients, array_map( 'sanitize_email', $additional ) );
        }

        $recipients = array_values( array_unique( array_filter( $recipients, 'is_email' ) ) );

        if ( count( $recipients ) === 0 ) {
            throw new Exception( esc_html__( 'The order has no valid e-mail address.', 'nestero-integration-for-fakturownia' ) );
        }

        // API przyjmuje maksymalnie 5 odbiorców — przycinamy z logiem.
        if ( count( $recipients ) > 5 ) {
            $this->logger->log(
                'email_recipients_truncated',
                array( 'requested' => count( $recipients ) ),
                $order->get_id(),
                null,
                $remote_id,
                null,
                null,
                null,
                1,
                null,
                null
            );
            $recipients = array_slice( $recipients, 0, 5 );
        }

        // `email_to` to lista rozdzielona przecinkami (string), NIE tablica —
        // tablica powodowała po stronie API błąd 500 "Something went wrong...".
        $options = array(
            'email_to'           => implode( ',', $recipients ),
            'email_pdf'          => (bool) $this->settings->get( 'emails', 'attach_pdf', true ),
            'update_buyer_email' => false,
        );

        $result = $this->provider->sendByEmail( $remote_id, $options );

        if ( isset( $result['status'] ) && $result['status'] === 'error' ) {
            $message = (string) ( $result['message'] ?? esc_html__( 'The e-mail could not be sent.', 'nestero-integration-for-fakturownia' ) );
            throw new Exception( esc_html( $message ) );
        }
    }

    /**
     * Send via WooCommerce mailer with the PDF fetched server-side.
     *
     * @param array<string, mixed> $record
     * @throws Exception
     */
    private function sendViaWooCommerce( WC_Order $order, array $record, int $remote_id ): void
    {
        $email = sanitize_email( $order->get_billing_email() );

        if ( ! is_email( $email ) ) {
            throw new Exception( esc_html__( 'The order has no valid e-mail address.', 'nestero-integration-for-fakturownia' ) );
        }

        $number  = sanitize_text_field( (string) ( $record['document_number'] ?? '' ) );
        $subject = $this->fillPlaceholders(
            self::templateOrDefault( $this->settings->get( 'emails', 'subject', '' ), self::defaultSubject() ),
            $order,
            $number
        );
        $message = $this->fillPlaceholders(
            self::templateOrDefault( $this->settings->get( 'emails', 'message', '' ), self::defaultMessage() ),
            $order,
            $number
        );

        $attachments = array();
        $temp_file   = '';
        $attach_pdf  = (bool) $this->settings->get( 'emails', 'attach_pdf', true );

        if ( $attach_pdf ) {
            $pdf = $this->provider->downloadPdf( $remote_id );

            // wp_mail używa basename jako nazwy załącznika — od razu czytelna nazwa.
            $temp_file = TempPdf::create(
                ( $number !== '' ? str_replace( '/', '_', $number ) : sanitize_file_name( _x( 'invoice', 'PDF file name prefix', 'nestero-integration-for-fakturownia' ) ) . '-' . $remote_id ) . '.pdf',
                $pdf
            );

            $attachments[] = $temp_file;
        } elseif ( ! empty( $record['pdf_token'] ) ) {
            // Bez załącznika: publiczny link podglądu. Uwaga prywatności w dokumentacji.
            $message .= "\n\n" . $this->settings->apiBaseUrl() . '/invoice/' . sanitize_text_field( (string) $record['pdf_token'] ) . '.pdf';
        }

        // `wp_mail()` i mailer WooCommerce zwracają samo „nie wyszło". Przyczyna
        // — odrzucone logowanie SMTP, adres, rozmiar załącznika — przychodzi
        // osobno, w `wp_mail_failed`. Bez niej w logu zostawało „wp_mail reported
        // a sending error" i nic, od czego dałoby się zacząć.
        $mail_error = '';
        $capture    = static function ( $error ) use ( &$mail_error ): void {
            if ( $error instanceof \WP_Error ) {
                $mail_error = $error->get_error_message();
            }
        };

        add_action( 'wp_mail_failed', $capture );

        try {
            $mailer  = function_exists( 'WC' ) ? WC()->mailer() : null;
            $body    = wpautop( esc_html( $message ) );
            $headers = $this->buildHeaders();

            if ( $mailer !== null ) {
                // Szablon Woo — mail dziedziczy nagłówek/stopkę sklepu.
                $body = $mailer->wrap_message( $subject, $body );
                $sent = $mailer->send(
                    $email,
                    $subject,
                    $body,
                    implode( "\r\n", $headers ) . "\r\n",
                    $temp_file
                );
            } else {
                $sent = wp_mail( $email, $subject, $body, $headers, $attachments );
            }

            if ( ! $sent ) {
                throw new Exception(
                    $mail_error !== ''
                        ? esc_html(
                            sprintf(
                                /* translators: %s = error reported by the mail server or the mailer plugin */
                                __( 'The e-mail was not sent: %s', 'nestero-integration-for-fakturownia' ),
                                Redactor::scrubEmails( $mail_error )
                            )
                        )
                        : esc_html__( 'wp_mail reported a sending error.', 'nestero-integration-for-fakturownia' )
                );
            }
        } finally {
            // Załącznika nie kasujemy tutaj: wtyczki kolejkujące pocztę czytają
            // plik po zakończeniu zadania. Sprząta go `TempPdf::sweep()`.
            remove_action( 'wp_mail_failed', $capture );
        }
    }

    /**
     * Build mail headers, honouring the configured From / Reply-To (FR-E-05).
     *
     * Puste ustawienia = nadawca z WooCommerce, więc domyślnie nie ruszamy
     * konfiguracji deliverability sklepu.
     *
     * @return array<int, string>
     */
    private function buildHeaders(): array
    {
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );

        $from_email = sanitize_email( (string) $this->settings->get( 'emails', 'from_email', '' ) );
        $from_name  = sanitize_text_field( (string) $this->settings->get( 'emails', 'from_name', '' ) );

        if ( is_email( $from_email ) ) {
            $headers[] = $from_name !== ''
                ? sprintf( 'From: %s <%s>', $from_name, $from_email )
                : sprintf( 'From: %s', $from_email );
        }

        $reply_to = sanitize_email( (string) $this->settings->get( 'emails', 'reply_to', '' ) );

        if ( is_email( $reply_to ) ) {
            $headers[] = sprintf( 'Reply-To: %s', $reply_to );
        }

        return $headers;
    }

    /**
     * Replace template placeholders (FR-E-05).
     */
    /**
     * Subject used when the shop has not written its own.
     */
    public static function defaultSubject(): string
    {
        /* translators: default subject; placeholders are replaced at send time */
        return __( 'Invoice {invoice_number} for order {order_number}', 'nestero-integration-for-fakturownia' );
    }

    /**
     * Body used when the shop has not written its own.
     */
    public static function defaultMessage(): string
    {
        /* translators: default e-mail body; placeholders are replaced at send time */
        return __( "Hello,\n\nplease find attached invoice {invoice_number} for order {order_number}.\n\nKind regards,\n{shop_name}", 'nestero-integration-for-fakturownia' );
    }

    /**
     * The shop's own template, or the default when the field was left empty.
     *
     * Aktywacja zapisuje w ustawieniach puste `subject` i `message`, więc
     * domyślna wartość z `Settings::get()` nigdy się nie włączała — mail z
     * fakturą wychodził bez tematu i bez treści.
     *
     * @param mixed $stored Wartość z ustawień.
     */
    public static function templateOrDefault( mixed $stored, string $fallback ): string
    {
        $stored = is_scalar( $stored ) ? trim( (string) $stored ) : '';

        return $stored !== '' ? $stored : $fallback;
    }

    private function fillPlaceholders( string $template, WC_Order $order, string $invoice_number ): string
    {
        return strtr(
            $template,
            array(
                '{invoice_number}' => $invoice_number,
                '{order_number}'   => (string) $order->get_order_number(),
                '{shop_name}'      => (string) get_bloginfo( 'name' ),
            )
        );
    }
}
