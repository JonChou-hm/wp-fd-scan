<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

use Buckmerce\NelloPay\Persistence\PaymentLockStore;

/**
 * Projects an order's current payment attempt into the payment index: its state and when its
 * next local check is due (MonitoringPolicy). Idempotent; called after every change of the
 * attempt and by reconciliation.
 */
final class PaymentMonitor
{
    public function __construct(private readonly PaymentLockStore $locks)
    {
    }

    public function refresh(\WC_Order $order, ?int $now = null): void
    {
        $snapshot = PaymentSnapshot::from_json((string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true));
        if (null === $snapshot) {
            return;
        }
        $state = (string) $order->get_meta(OrderMeta::PAYMENT_STATE, true);
        $this->locks->record_monitoring($order->get_id(), $snapshot->attempt_id, $state, MonitoringPolicy::next_check(self::input($order, $state, $now ?? time())));
    }

    /** @return array{state:string, now:int, last_activity_at:int|null, initiated_at:int|null, overdue_alerted:bool} */
    public static function input(\WC_Order $order, string $state, int $now): array
    {
        return array(
            'state' => $state,
            'now' => $now,
            'last_activity_at' => self::last_activity($order),
            'initiated_at' => self::time((string) $order->get_meta(OrderMeta::INITIATED_AT, true)),
            'overdue_alerted' => 'yes' === $order->get_meta(OrderMeta::OVERDUE_ALERTED, true),
        );
    }

    /** The last moment the checkout is known to have been alive: its creation or the last update applied. */
    public static function last_activity(\WC_Order $order): ?int
    {
        return self::time((string) $order->get_meta(OrderMeta::LAST_ACTIVITY_AT, true))
            ?? self::time((string) $order->get_meta(OrderMeta::CHECKOUT_CREATED_AT, true));
    }

    public static function time(string $value): ?int
    {
        if ('' === $value) {
            return null;
        }
        $timestamp = strtotime($value);
        return false === $timestamp ? null : $timestamp;
    }
}
