<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Background;

use Buckmerce\NelloPay\Exception\PaymentAttemptBusyException;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\Payment\AttemptWatchdog;
use Buckmerce\NelloPay\Persistence\DatabaseMutex;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;

/**
 * Recovers from interrupted workers and stale local state. Nello Pay has no API to read a
 * checkout, so reconciliation never contacts it: it finishes the webhook inbox (deferred and
 * reclaimed updates) and runs the local checks that are due (abandoned checkouts, approved
 * payments that stay unconfirmed). It maintains EXISTING payments, so it runs whether or not
 * the gateway currently accepts new payments. Work per run is bounded and uses indexed
 * queries only; it never scans WooCommerce orders.
 */
final class ReconciliationService
{
    public const LAST_RUN_OPTION = 'buckmerce_nellopay_last_reconciliation';
    public const LAST_ERROR_OPTION = 'buckmerce_nellopay_last_reconciliation_error';

    public const ORDERS_PER_RUN = 25;
    /** Retry delay after a failed per-order check. */
    public const RETRY_SECONDS = 900;
    private const TIME_BUDGET_SECONDS = 45;

    public function __construct(
        private readonly EventProcessingService $events,
        private readonly AttemptWatchdog $watchdog,
        private readonly PaymentLockStore $locks,
        private readonly Logger $logger
    ) {
    }

    /** @return array{status:string, events:int, checked:int, more:bool} */
    public function run(): array
    {
        $mutex = new DatabaseMutex();
        if (! $mutex->acquire('reconciliation')) {
            return array('status' => 'busy', 'events' => 0, 'checked' => 0, 'more' => false);
        }
        $deadline = time() + self::TIME_BUDGET_SECONDS;
        try {
            // 1. Updates that were stored but not applied yet.
            $events = $this->events->run();
            // 2. Attempts whose local check is due (bounded, oldest due first).
            $checked = 0;
            $candidates = $this->locks->due_for_reconciliation(self::ORDERS_PER_RUN);
            foreach ($candidates as $order_id) {
                if (time() >= $deadline) {
                    break;
                }
                $checked += $this->check_order($order_id) ? 1 : 0;
            }
            update_option(self::LAST_RUN_OPTION, gmdate('c'), false);
            if ('failed' === $events['status']) {
                update_option(self::LAST_ERROR_OPTION, array('at' => gmdate('c'), 'code' => 'event_processing_failed'), false);
            } else {
                delete_option(self::LAST_ERROR_OPTION);
            }
            $more = $events['more'] || count($candidates) >= self::ORDERS_PER_RUN || time() >= $deadline;
            return array('status' => 'ok', 'events' => $events['processed'], 'checked' => $checked, 'more' => $more);
        } catch (\Throwable $exception) {
            update_option(self::LAST_ERROR_OPTION, array('at' => gmdate('c'), 'code' => Logger::fingerprint($exception->getMessage())), false);
            $this->logger->log('error', 'reconciliation_failed', array('error_code' => Logger::fingerprint($exception->getMessage())));
            return array('status' => 'failed', 'events' => 0, 'checked' => 0, 'more' => false);
        } finally {
            $mutex->release();
        }
    }

    private function check_order(int $order_id): bool
    {
        if (! wc_get_order($order_id) instanceof \WC_Order) {
            $this->locks->schedule_reconciliation($order_id, null);
            return false;
        }
        try {
            $this->watchdog->check($order_id);
            return true;
        } catch (PaymentAttemptBusyException $exception) {
            // The order is being processed right now: its check stays due and runs next time.
            return false;
        } catch (\Throwable $exception) {
            $this->locks->schedule_reconciliation($order_id, self::RETRY_SECONDS);
            $this->logger->log('warning', 'reconciliation_order_failed', array('order_id' => $order_id, 'error_code' => Logger::fingerprint($exception->getMessage())));
            return false;
        }
    }
}
