<?php

/**
 * Attaches invoice PDFs to WooCommerce transactional emails.
 *
 * @package Nestero\Fakturownia\Integrations\WooCommerce
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\WooCommerce;

use Exception;
use Nestero\Fakturownia\Application\CreateInvoiceForOrder;
use Nestero\Fakturownia\Application\DuplicateGuard;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Infrastructure\Storage\TempPdf;
use WC_Order;

/**
 * FR-E-04: PDF faktury w wybranych mailach transakcyjnych Woo (domyślnie
 * „Completed order"). Załącznik pobierany z API dopiero w momencie wysyłki
 * maila; brak PDF nigdy nie blokuje samego maila.
 */
final class EmailAttachments
{
    /**
     * PDFs already fetched in this request, by remote document ID.
     *
     * Jedno zamówienie potrafi wysłać kilka maili w jednym żądaniu — każdy
     * pobierał ten sam PDF z API od nowa.
     *
     * @var array<int, string>
     */
    private static array $downloaded = array();

    /**
     * Register the attachments filter.
     */
    public function register(): void
    {
        add_filter( 'woocommerce_email_attachments', array( $this, 'maybeAttach' ), 10, 4 );
    }

    /**
     * Attach the invoice PDF when the email type is enabled in settings.
     *
     * @param mixed  $attachments
     * @param string $email_id
     * @param mixed  $email_object
     * @param mixed  $email
     * @return array<int, string>
     */
    public function maybeAttach( $attachments, $email_id, $email_object, $email = null ): array
    {
        $attachments = is_array( $attachments ) ? $attachments : array();

        if ( ! $email_object instanceof WC_Order ) {
            return $attachments;
        }

        $enabled = Container::getInstance()->settings()->get( 'emails', 'attach_to_wc_emails', array() );

        if ( ! is_array( $enabled ) || ! in_array( (string) $email_id, $enabled, true ) ) {
            return $attachments;
        }

        // Wyłączenie maila dla zamówienia wyłącza też PDF w mailach WooCommerce —
        // wcześniej klient, który miał nie dostać faktury, dostawał ją tędy.
        if ( $email_object->get_meta( '_nestero_fakt_no_email', true ) === '1' ) {
            return $attachments;
        }

        $record = null;

        foreach ( CreateInvoiceForOrder::salesKinds() as $kind ) {
            $candidate = Container::getInstance()->invoiceRepository()->findByOrder( $email_object->get_id(), $kind, 0 );

            if ( $candidate !== null && ! empty( $candidate['remote_id'] ) && in_array( (string) $candidate['state'], CreateInvoiceForOrder::ISSUED_STATES, true ) ) {
                $record = $candidate;
                break;
            }
        }

        // Jedna faktura na zamówienie: przy dokumencie drugiej integracji klient
        // nie dostaje naszego PDF-u także tą drogą.
        if ( $record === null || (string) ( $record['review_code'] ?? '' ) === DuplicateGuard::REVIEW_CODE ) {
            return $attachments;
        }

        try {
            $remote_id = (int) $record['remote_id'];

            if ( ! isset( self::$downloaded[ $remote_id ] ) || ! file_exists( self::$downloaded[ $remote_id ] ) ) {
                $pdf  = Container::getInstance()->provider()->downloadPdf( $remote_id );
                $name = ( ! empty( $record['document_number'] ) ? str_replace( '/', '_', (string) $record['document_number'] ) : sanitize_file_name( _x( 'invoice', 'PDF file name prefix', 'nestero-integration-for-fakturownia' ) ) . '-' . $remote_id ) . '.pdf';

                self::$downloaded[ $remote_id ] = TempPdf::create( $name, $pdf );
            }

            // Plik sprząta godzinne zadanie `TempPdf::sweep()`, nie koniec
            // żądania: wtyczki kolejkujące pocztę czytają załącznik później.
            $attachments[] = self::$downloaded[ $remote_id ];
        } catch ( Exception $e ) {
            Container::getInstance()->logger()->log(
                'wc_email_attachment_failed',
                array(
                    'email_id' => (string) $email_id,
                    'error'    => $e->getMessage(),
                ),
                $email_object->get_id(),
                (int) $record['id'],
                (int) $record['remote_id'],
                null,
                null,
                null,
                1,
                'attachment_failed',
                sanitize_text_field( $e->getMessage() )
            );
        }

        return $attachments;
    }
}
