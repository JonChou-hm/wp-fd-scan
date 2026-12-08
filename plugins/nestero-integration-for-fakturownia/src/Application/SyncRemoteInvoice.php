<?php

/**
 * Synchronizes remote invoice data into local record.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;

/**
 * Pulls the latest invoice data from Fakturownia.
 */
final class SyncRemoteInvoice
{
    public function __construct(
        private readonly FakturowniaProvider $provider,
        private readonly InvoiceRepository $repository,
        private readonly Logger $logger
    ) {
    }

    /**
     * Sync remote invoice to local record.
     *
     * @throws Exception
     */
    public function execute( int $remote_id, int $invoice_row_id ): void
    {
        $record = $this->repository->findById( $invoice_row_id );

        if ( $record === null ) {
            throw new Exception( esc_html__( 'No such invoice was found.', 'nestero-integration-for-fakturownia' ) );
        }

        $remote = $this->provider->getDocument( $remote_id );

        if ( empty( $remote['id'] ) ) {
            throw new Exception( esc_html__( 'Fakturownia returned no document data, so the local record was left unchanged.', 'nestero-integration-for-fakturownia' ) );
        }

        $this->repository->update(
            $invoice_row_id,
            array(
                'document_number' => isset( $remote['number'] ) ? sanitize_text_field( (string) $remote['number'] ) : null,
                'remote_status'   => FakturowniaProvider::isCancelled( $remote ) ? 'cancelled' : ( isset( $remote['status'] ) ? sanitize_text_field( (string) $remote['status'] ) : null ),
                'gov_status'      => isset( $remote['gov_status'] ) ? sanitize_text_field( (string) $remote['gov_status'] ) : null,
                'gov_id'          => isset( $remote['gov_id'] ) ? sanitize_text_field( (string) $remote['gov_id'] ) : null,
                'pdf_token'       => isset( $remote['token'] ) ? sanitize_text_field( (string) $remote['token'] ) : null,
                'total_gross'     => isset( $remote['price_gross'] ) ? (float) $remote['price_gross'] : null,
                'currency'        => isset( $remote['currency'] ) ? sanitize_text_field( (string) $remote['currency'] ) : null,
            )
        );

        $this->logger->log(
            'invoice_synced',
            array(
				'remote_id'  => $remote_id,
				'gov_status' => $remote['gov_status'] ?? null,
			),
            (int) $record['order_id'],
            $invoice_row_id,
            $remote_id,
            $remote['status'] ?? null,
            200,
            null,
            1,
            null,
            null
        );

        /**
         * Dokument zsynchronizowany z Fakturownią.
         *
         * Wersja Pro używa tego punktu m.in. do zwolnienia e-maili wstrzymanych
         * do nadania numeru KSeF.
         *
         * @param array<string, mixed> $record Lokalny rekord (sprzed aktualizacji).
         * @param array<string, mixed> $remote Dane dokumentu z API.
         */
        do_action( 'nestero_fakt_invoice_synced', $record, $remote );
    }
}
