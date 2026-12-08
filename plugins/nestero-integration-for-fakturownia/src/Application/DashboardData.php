<?php

/**
 * Aggregates data for the admin dashboard.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Infrastructure\Persistence\DateFilter;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use Nestero\Fakturownia\Infrastructure\Settings\Settings;

/**
 * Provides the dashboard with aggregated stats and connection status.
 */
final class DashboardData
{
    public function __construct(
        private readonly ConnectionStatus $connectionStatus,
        private readonly InvoiceRepository $invoiceRepository,
        private readonly Logger $logger,
        private readonly Settings $settings,
        private readonly QueueHealth $queueHealth
    ) {
    }

    /**
     * Build the full dashboard payload.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $connection = $this->connectionStatus->cachedStatus();
        $counts     = $this->invoiceRepository->countByState();

        return array(
            'connection'        => $connection,
            'queue'             => $this->queueHealth->build(),
            'volume'            => $this->volume(),
            'automation'        => $this->automation(),
            'last_ksef_sync'    => $this->invoiceRepository->findLastKsefSyncAt(),
            'counts'            => $counts,
            'total'             => array_sum( $counts ),
            'pending_ksef'      => $this->invoiceRepository->countPendingKsef(),
            'external_count'    => $this->invoiceRepository->countExternal(),
            'validation_errors' => $this->invoiceRepository->countValidationErrors(),
            'failed_recent'     => $this->invoiceRepository->findRecentFailed( 10 ),
            'logs_recent'       => $this->logger->findRecent( 10 ),
            'logs_errors'       => $this->logger->findRecent( 10, 'error' ),
        );
    }

    /**
     * Issued-document counts for three time windows.
     *
     * @return array<string, int>
     */
    private function volume(): array
    {
        // `created_at` jest w UTC. Wcześniej granice liczono w czasie lokalnym,
        // więc „Dziś" w Polsce zaczynało się o 2:00 w nocy i gubiło nocne faktury.
        $today = DateFilter::utcBoundary( (string) wp_date( 'Y-m-d' ), false ) ?? gmdate( 'Y-m-d 00:00:00' );
        $now   = time();

        return array(
            'today' => $this->invoiceRepository->countIssuedSince( $today ),
            'week'  => $this->invoiceRepository->countIssuedSince( gmdate( 'Y-m-d H:i:s', $now - ( 7 * DAY_IN_SECONDS ) ) ),
            'month' => $this->invoiceRepository->countIssuedSince( gmdate( 'Y-m-d H:i:s', $now - ( 30 * DAY_IN_SECONDS ) ) ),
        );
    }

    /**
     * Effective automation configuration, as shown on the dashboard.
     *
     * @return array<string, mixed>
     */
    private function automation(): array
    {
        return array(
            'mode'             => $this->settings->automationMode(),
            'trigger_statuses' => (array) $this->settings->get( 'automation', 'trigger_statuses', array( 'processing', 'completed' ) ),
            'auto_send'        => (bool) $this->settings->get( 'emails', 'auto_send', true ),
        );
    }
}
