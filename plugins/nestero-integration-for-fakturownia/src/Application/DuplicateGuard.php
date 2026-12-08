<?php

/**
 * Second sales document for one order, issued outside the plugin at the same time.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;
use Nestero\Fakturownia\Integrations\Fakturownia\OrderOid;
use WC_Order;

/**
 * Catches the duplicate a check before issuing cannot see.
 *
 * Sklep z dwiema integracjami: obie reagują na tę samą zmianę statusu i obie
 * wystawiają fakturę w tej samej sekundzie (zgłoszenie z 2026-10-18: 14/10
 * i 15/10, `oid` „29539" i „29539-5h75er"). Sprawdzenie przed wysłaniem nie
 * widzi dokumentu, który powstaje równolegle — dlatego patrzymy jeszcze raz
 * zaraz po wystawieniu i przed automatycznym mailem. Dokumentu nie kasujemy
 * (mógł już pójść do KSeF albo do klienta); oznaczamy zamówienie i nie
 * wysyłamy drugiej faktury klientowi.
 */
final class DuplicateGuard
{
    public const REVIEW_CODE = 'duplicate';

    /**
     * Default wait, in seconds, before the automatic invoice e-mail.
     */
    public const EMAIL_DELAY = 120;

    public function __construct(
        private readonly FakturowniaProvider $provider,
        private readonly InvoiceRepository $repository,
        private readonly Logger $logger
    ) {
    }

    /**
     * Seconds the automatic invoice e-mail waits after the document is issued.
     *
     * Druga integracja wystawia swój dokument sekundę–dwie po naszym
     * (zamówienie 29550: nasz o 13:44:00, cudzy o 13:44:01, nasz PDF pobrany do
     * maila o 13:44:02). Kontrola tuż przed mailem jeszcze go nie widziała
     * i klient dostał dwie faktury. Po dwóch minutach widzi.
     */
    public static function emailDelay(): int
    {
        /**
         * Seconds between issuing and the automatic invoice e-mail.
         *
         * @param int $seconds Domyślnie 120. 0 = od razu (bez osłony przed
         *                     dokumentem drugiej integracji).
         */
        return max( 0, (int) apply_filters( 'nestero_fakt_auto_email_delay', self::EMAIL_DELAY ) );
    }

    /**
     * Flag the record when Fakturownia has another sales document for the order.
     *
     * @return bool Czy znaleziono drugi dokument.
     */
    public function check( WC_Order $order, int $record_id, int $own_remote_id ): bool
    {
        // Administrator uznał dokument z samym numerem za inną sprzedaż
        // („Mimo to wystaw nową fakturę") — to nie duplikat.
        if ( $order->get_meta( CreateInvoiceForOrder::SKIP_LEGACY_META, true ) === '1' ) {
            return false;
        }

        try {
            $others = array_values(
                array_filter(
                    $this->provider->findSalesDocumentsByOid( OrderOid::legacy( (string) $order->get_order_number() ), CreateInvoiceForOrder::salesKinds() ),
                    static fn( array $document ): bool => (int) $document['id'] !== $own_remote_id
                )
            );
        } catch ( Exception $e ) {
            // Sprawdzenie jest dodatkowe: jego błąd nie może zatrzymać dokumentu,
            // który już powstał.
            return false;
        }

        if ( count( $others ) === 0 ) {
            return false;
        }

        $numbers = implode( ', ', array_map( static fn( array $document ): string => sanitize_text_field( (string) ( $document['number'] ?? '#' . $document['id'] ) ), $others ) );
        $message = sprintf(
            /* translators: 1: document number(s), 2: order number */
            __( 'Fakturownia also has %1$s for order %2$s, issued at the same time outside this plugin — usually by the WooCommerce module in Fakturownia (Settings → Integrations and add-ons → E-commerce → WooCommerce) or another plugin. The order now has two sales documents and this plugin did not e-mail its invoice. Keep one: cancel the other in Fakturownia, then mark this as checked. Switch the other integration off, or every order will get two invoices.', 'nestero-integration-for-fakturownia' ),
            $numbers,
            (string) $order->get_order_number()
        );

        $this->repository->update(
            $record_id,
            array(
                'review_code' => self::REVIEW_CODE,
                'review_note' => sanitize_text_field( $message ),
            )
        );

        $this->logger->warning(
            'duplicate_document',
            array( 'others' => array_map( static fn( array $document ): int => (int) $document['id'], $others ) ),
            (int) $order->get_id(),
            $record_id,
            $message
        );

        return true;
    }
}
