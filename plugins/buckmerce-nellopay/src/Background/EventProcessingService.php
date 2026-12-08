<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Background;

use Buckmerce\NelloPay\Exception\PaymentAttemptBusyException;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\Payment\WebhookEventProcessor;
use Buckmerce\NelloPay\Persistence\WebhookEventStore;

/**
 * Drains the webhook inbox:
 *
 *   claim stored updates under a lease → apply each → record the outcome
 *
 * An update that cannot be applied now (the order is busy, a local error) is deferred with
 * exponential backoff and abandoned after a bounded number of attempts, which diagnostics
 * report. Several workers may run at once: a row is claimed by one of them only, and every
 * change of an order runs under that order's mutex.
 */
final class EventProcessingService
{
    private const MAX_EVENTS_PER_RUN = 200;
    private const BATCH_SIZE = 25;
    private const TIME_BUDGET_SECONDS = 40;

    public function __construct(
        private readonly WebhookEventStore $store,
        private readonly WebhookEventProcessor $processor,
        private readonly Logger $logger
    ) {
    }

    /**
     * @param string   $checkout_id Limit the run to the updates of one checkout ('' = all).
     * @param int|null $budget      Seconds this run may take (null = the background default).
     * @return array{status:string, processed:int, deferred:int, more:bool}
     */
    public function run(string $checkout_id = '', ?int $budget = null): array
    {
        $deadline = microtime(true) + ($budget ?? self::TIME_BUDGET_SECONDS);
        $processed = 0;
        $deferred = 0;
        try {
            while (microtime(true) < $deadline && $processed + $deferred < self::MAX_EVENTS_PER_RUN) {
                $batch = $this->store->claim_batch(self::BATCH_SIZE, $checkout_id);
                if (array() === $batch) {
                    break;
                }
                foreach ($batch as $claim) {
                    $this->process_claim($claim) ? ++$processed : ++$deferred;
                }
            }
        } catch (\Throwable $exception) {
            $this->logger->log('error', 'event_processing_failed', array('error_code' => Logger::fingerprint($exception->getMessage())));
            return array('status' => 'failed', 'processed' => $processed, 'deferred' => $deferred, 'more' => true);
        }
        return array('status' => 'ok', 'processed' => $processed, 'deferred' => $deferred, 'more' => $this->store->has_processable($checkout_id));
    }

    /** @param array{id:int, owner_token:string, event:\Buckmerce\NelloPay\NelloPay\DTO\WebhookEvent, attempts:int} $claim */
    private function process_claim(array $claim): bool
    {
        $event = $claim['event'];
        try {
            $result = $this->processor->process($event);
        } catch (PaymentAttemptBusyException $exception) {
            // Another request is changing the order right now; the update is applied afterwards.
            $this->store->defer($claim['id'], $claim['owner_token'], 'order_busy', $claim['attempts']);
            return false;
        } catch (\Throwable $exception) {
            $this->logger->log('error', 'webhook_event_failed', array('checkout_id' => $event->checkout_id, 'checkout_status' => $event->status, 'error_code' => Logger::fingerprint($exception->getMessage())));
            $this->store->defer($claim['id'], $claim['owner_token'], 'processing_error', $claim['attempts']);
            return false;
        }
        if (! $this->store->finish($claim['id'], $claim['owner_token'], $result['status'], $result['error_code'], $result['order_id'])) {
            // Lease lost: another worker reclaimed it; state transitions are idempotent.
            $this->logger->log('warning', 'webhook_event_lease_lost', array('checkout_id' => $event->checkout_id));
        }
        return true;
    }
}
