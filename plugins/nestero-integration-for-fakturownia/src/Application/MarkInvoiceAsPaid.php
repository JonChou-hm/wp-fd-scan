<?php

/**
 * Marks a Fakturownia invoice as paid when the WooCommerce order is completed.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use Nestero\Fakturownia\Infrastructure\Settings\Settings;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;

/**
 * Marks a remote invoice as paid.
 */
final class MarkInvoiceAsPaid
{
    public function __construct(
        private readonly FakturowniaProvider $provider,
        private readonly InvoiceRepository $repository,
        private readonly Settings $settings,
        private readonly Logger $logger
    ) {
    }

    /**
     * Execute the mark-as-paid action for an order document.
     *
     * @param bool $force Ręczna akcja administratora — pomija ustawienie
     *                    automatyzacji i działa też poza stanami przejściowymi.
     * @param int  $invoice_row_id Lokalny rekord dokumentu; zero zachowuje zgodność ze starszymi wywołaniami.
     * @throws Exception
     */
    public function execute( int $order_id, bool $force = false, int $invoice_row_id = 0 ): void
    {
        if ( ! $force && ! (bool) $this->settings->get( 'payments', 'mark_paid', true ) ) {
            return;
        }

        $record = $invoice_row_id > 0
            ? $this->repository->findById( $invoice_row_id )
            : $this->salesDocument( $order_id );

        if ( $record !== null && (int) $record['order_id'] !== $order_id ) {
            throw new Exception( esc_html__( 'This document does not belong to the order.', 'nestero-integration-for-fakturownia' ) );
        }

        if ( $record === null || $record['remote_id'] === null ) {
            if ( $force ) {
                throw new Exception( esc_html__( 'This order has no invoice in Fakturownia.', 'nestero-integration-for-fakturownia' ) );
            }

            return;
        }

        // Automat nie wraca do dokumentu, który już jest opłacony — także gdy
        // wystawiono go od razu jako opłacony (płatność online).
        if ( ! $force && ! in_array( $record['state'], array( 'created', 'sent' ), true ) ) {
            return;
        }

        $remote_id = (int) $record['remote_id'];
        $row_id    = (int) $record['id'];

        $result = $this->provider->changeStatus( $remote_id, 'paid' );

        // Konto Fakturowni może mieć blokadę zmiany statusu — zapisujemy stan
        // faktycznie zwrócony przez API, nie ten, o który prosiliśmy. Odpowiedź
        // bez statusu (pusty JSON) nie jest potwierdzeniem: wcześniej lokalnie
        // robiło się z niej „opłacona", choć Fakturownia nic nie zmieniła.
        if ( ! isset( $result['status'] ) || ! is_string( $result['status'] ) || $result['status'] === '' ) {
            throw new Exception( esc_html__( 'Fakturownia did not confirm the new status of the document. Refresh it from Fakturownia to see its current state.', 'nestero-integration-for-fakturownia' ) );
        }

        $remote_status = sanitize_text_field( $result['status'] );

        $this->repository->update(
            $row_id,
            array(
                'state'         => $remote_status === 'paid' ? 'paid' : (string) $record['state'],
                'remote_status' => $remote_status,
            )
        );

        $this->logger->log(
            'invoice_marked_paid',
            array(
                'remote_id' => $remote_id,
                'number'    => $result['number'] ?? $record['document_number'] ?? null,
            ),
            $order_id,
            $row_id,
            $remote_id,
            $remote_status,
            200,
            null,
            1,
            null,
            null
        );
    }

    /**
     * The order's sales document (invoice, receipt or bill), issued in Fakturownia.
     *
     * Wcześniej tylko faktura VAT — paragon czy rachunek z rozszerzenia nigdy
     * nie stawały się „opłacone".
     *
     * @return array<string, mixed>|null
     */
    private function salesDocument( int $order_id ): ?array
    {
        foreach ( CreateInvoiceForOrder::salesKinds() as $kind ) {
            $record = $this->repository->findByOrder( $order_id, $kind, 0 );

            if ( $record !== null && ! empty( $record['remote_id'] ) && in_array( $record['state'], CreateInvoiceForOrder::ISSUED_STATES, true ) ) {
                return $record;
            }
        }

        return null;
    }
}
