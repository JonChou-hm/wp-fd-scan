<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay;

use Buckmerce\NelloPay\Background\EventProcessingService;
use Buckmerce\NelloPay\Background\ReconciliationService;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\NelloPay\Checkout\CheckoutService;
use Buckmerce\NelloPay\NelloPay\Client\NelloPayClientInterface;
use Buckmerce\NelloPay\NelloPay\NelloPayClientFactory;
use Buckmerce\NelloPay\Payment\AttemptWatchdog;
use Buckmerce\NelloPay\Payment\ManualActions;
use Buckmerce\NelloPay\Payment\OrderLocator;
use Buckmerce\NelloPay\Payment\OrderPaymentProjector;
use Buckmerce\NelloPay\Payment\PaymentAlerts;
use Buckmerce\NelloPay\Payment\PaymentAttemptService;
use Buckmerce\NelloPay\Payment\PaymentMonitor;
use Buckmerce\NelloPay\Payment\WebhookEventProcessor;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;
use Buckmerce\NelloPay\Persistence\WebhookEventStore;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * Lazily wires services. Constructing it performs no I/O; the Nello Pay client is
 * created only when a service that needs it is requested.
 */
final class Container
{
    /** @var array<string, object> */
    private array $services = array();

    public function __construct(private ?Settings $settings = null, private ?NelloPayClientInterface $client = null)
    {
    }

    public function settings(): Settings
    {
        return $this->settings ??= Settings::load();
    }

    public function logger(): Logger
    {
        return $this->shared(Logger::class, static fn (): Logger => new Logger());
    }

    /** @throws \Buckmerce\NelloPay\Exception\ConfigurationException */
    public function client(): NelloPayClientInterface
    {
        return $this->client ??= (new NelloPayClientFactory())->create($this->settings());
    }

    /** @throws \Buckmerce\NelloPay\Exception\ConfigurationException */
    public function checkouts(): CheckoutService
    {
        return $this->shared(CheckoutService::class, fn (): CheckoutService => new CheckoutService($this->client()));
    }

    public function alerts(): PaymentAlerts
    {
        return $this->shared(PaymentAlerts::class, static fn (): PaymentAlerts => new PaymentAlerts());
    }

    public function locks(): PaymentLockStore
    {
        return $this->shared(PaymentLockStore::class, static fn (): PaymentLockStore => new PaymentLockStore());
    }

    public function event_store(): WebhookEventStore
    {
        return $this->shared(WebhookEventStore::class, static fn (): WebhookEventStore => new WebhookEventStore());
    }

    public function monitor(): PaymentMonitor
    {
        return $this->shared(PaymentMonitor::class, fn (): PaymentMonitor => new PaymentMonitor($this->locks()));
    }

    public function projector(): OrderPaymentProjector
    {
        return $this->shared(OrderPaymentProjector::class, fn (): OrderPaymentProjector => new OrderPaymentProjector($this->logger(), $this->alerts(), $this->monitor()));
    }

    /** Usable without an API key until a checkout must be created. */
    public function attempts(): PaymentAttemptService
    {
        return $this->shared(PaymentAttemptService::class, fn (): PaymentAttemptService => new PaymentAttemptService(
            $this->settings(),
            fn (): CheckoutService => $this->checkouts(),
            $this->projector(),
            $this->locks(),
            $this->alerts(),
            $this->logger()
        ));
    }

    public function event_processor(): WebhookEventProcessor
    {
        return $this->shared(WebhookEventProcessor::class, fn (): WebhookEventProcessor => new WebhookEventProcessor(
            new OrderLocator($this->locks()),
            $this->projector(),
            $this->locks(),
            $this->alerts(),
            $this->logger(),
            $this->monitor()
        ));
    }

    public function event_processing(): EventProcessingService
    {
        return $this->shared(EventProcessingService::class, fn (): EventProcessingService => new EventProcessingService($this->event_store(), $this->event_processor(), $this->logger()));
    }

    public function watchdog(): AttemptWatchdog
    {
        return $this->shared(AttemptWatchdog::class, fn (): AttemptWatchdog => new AttemptWatchdog($this->projector(), $this->alerts(), $this->monitor(), $this->logger()));
    }

    public function reconciliation(): ReconciliationService
    {
        return $this->shared(ReconciliationService::class, fn (): ReconciliationService => new ReconciliationService($this->event_processing(), $this->watchdog(), $this->locks(), $this->logger()));
    }

    public function manual_actions(): ManualActions
    {
        return $this->shared(ManualActions::class, fn (): ManualActions => new ManualActions($this->projector(), $this->locks(), $this->alerts(), $this->logger()));
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @param callable(): T   $factory
     * @return T
     */
    private function shared(string $id, callable $factory): object
    {
        if (! isset($this->services[$id])) {
            $this->services[$id] = $factory();
        }
        /** @var T */
        return $this->services[$id];
    }
}
