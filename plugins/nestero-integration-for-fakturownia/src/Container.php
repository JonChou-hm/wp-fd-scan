<?php

/**
 * Simple service container.
 *
 * @package Nestero\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia;

use Nestero\Fakturownia\Application\ConnectionStatus;
use Nestero\Fakturownia\Application\CreateInvoiceForOrder;
use Nestero\Fakturownia\Application\DashboardData;
use Nestero\Fakturownia\Application\Departments;
use Nestero\Fakturownia\Application\MarkInvoiceAsPaid;
use Nestero\Fakturownia\Application\QueueHealth;
use Nestero\Fakturownia\Application\SendInvoiceEmail;
use Nestero\Fakturownia\Application\SyncRemoteInvoice;
use Nestero\Fakturownia\Application\TestConnection;
use Nestero\Fakturownia\Infrastructure\Crypto\TokenCipher;
use Nestero\Fakturownia\Infrastructure\Http\WpHttpClient;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Infrastructure\Locking\OrderInvoiceLock;
use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use Nestero\Fakturownia\Infrastructure\Queue\ActionSchedulerQueue;
use Nestero\Fakturownia\Infrastructure\Settings\Credentials;
use Nestero\Fakturownia\Infrastructure\Settings\Settings;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;

/**
 * Provides shared service instances.
 */
final class Container
{
    private static ?self $instance = null;

    private Settings $settings;
    private Credentials $credentials;
    private Logger $logger;
    private WpHttpClient $http;
    private FakturowniaProvider $provider;
    private ConnectionStatus $connectionStatus;
    private InvoiceRepository $invoiceRepository;
    private ActionSchedulerQueue $queue;

    private function __construct()
    {
        $this->settings          = new Settings();
        $this->credentials       = new Credentials( new TokenCipher() );
        $this->logger            = new Logger();
        $this->http              = new WpHttpClient(
            (int) $this->settings->get( 'advanced', 'timeout', 15 ),
            $this->logger,
            $this->settings->debugEnabled()
        );
        $this->provider          = new FakturowniaProvider( $this->http, $this->settings, $this->credentials );
        $this->connectionStatus  = new ConnectionStatus( $this->provider, $this->settings, $this->credentials );
        $this->invoiceRepository = new InvoiceRepository();
        $this->queue             = new ActionSchedulerQueue();
    }

    /**
     * Singleton accessor.
     */
    public static function getInstance(): self
    {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function settings(): Settings
    {
        return $this->settings;
    }

    public function credentials(): Credentials
    {
        return $this->credentials;
    }

    public function logger(): Logger
    {
        return $this->logger;
    }

    public function http(): WpHttpClient
    {
        return $this->http;
    }

    public function provider(): FakturowniaProvider
    {
        return $this->provider;
    }

    public function invoiceRepository(): InvoiceRepository
    {
        return $this->invoiceRepository;
    }

    public function queue(): ActionSchedulerQueue
    {
        return $this->queue;
    }

    public function testConnection(): TestConnection
    {
        return new TestConnection( $this->provider );
    }

    public function connectionStatus(): ConnectionStatus
    {
        return $this->connectionStatus;
    }

    public function departments(): Departments
    {
        return new Departments( $this->provider );
    }

    public function createInvoiceForOrder(): CreateInvoiceForOrder
    {
        return new CreateInvoiceForOrder(
            $this->provider,
            $this->invoiceRepository,
            $this->queue,
            $this->settings,
            $this->logger,
            new OrderInvoiceLock()
        );
    }

    public function dashboardData(): DashboardData
    {
        return new DashboardData(
            $this->connectionStatus,
            $this->invoiceRepository,
            $this->logger,
            $this->settings,
            new QueueHealth()
        );
    }

    public function sendInvoiceEmail(): SendInvoiceEmail
    {
        return new SendInvoiceEmail(
            $this->provider,
            $this->invoiceRepository,
            $this->settings,
            $this->logger
        );
    }

    public function syncRemoteInvoice(): SyncRemoteInvoice
    {
        return new SyncRemoteInvoice(
            $this->provider,
            $this->invoiceRepository,
            $this->logger
        );
    }

    public function markInvoiceAsPaid(): MarkInvoiceAsPaid
    {
        return new MarkInvoiceAsPaid(
            $this->provider,
            $this->invoiceRepository,
            $this->settings,
            $this->logger
        );
    }
}
