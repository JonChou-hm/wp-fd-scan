<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

/**
 * Persistent merchant alerts for payment problems that must not be overlooked (a payment the
 * bank stopped reporting on, contradictory updates, a second payment for one order, a payment
 * that failed after the order was fulfilled, manual review). They stay until an administrator
 * dismisses them.
 */
final class PaymentAlerts
{
    public const OPTION = 'buckmerce_nellopay_payment_alerts';
    private const MAX_ALERTS = 200;

    public const MANUAL_REVIEW = 'manual_review';
    public const NONTRACKABLE = 'nontrackable';
    public const STATUS_CONFLICT = 'status_conflict';
    public const DUPLICATE_PAYMENT = 'duplicate_payment';
    public const FAILED_AFTER_FULFILMENT = 'failed_after_fulfilment';
    public const CONFIRMATION_OVERDUE = 'confirmation_overdue';
    public const PAYEE_VERIFICATION = 'payee_verification';

    /** Alerts that mean money was lost, may be lost or must be returned. */
    public const CRITICAL = array(self::NONTRACKABLE, self::STATUS_CONFLICT, self::DUPLICATE_PAYMENT, self::FAILED_AFTER_FULFILMENT);

    public function add(\WC_Order $order, string $type, string $code = '', string $key_suffix = ''): void
    {
        $this->store($order->get_id() . ':' . $type . ('' === $key_suffix ? '' : ':' . preg_replace('/[^A-Za-z0-9_\-]/', '', $key_suffix)), $order, $type, $code);
    }

    /** One alert for the whole store, however many orders raise it (for example a payee verification notice). */
    public function add_global(\WC_Order $order, string $type, string $code = ''): void
    {
        $key = 'store:' . $type;
        if (isset($this->all()[$key])) {
            return;
        }
        $this->store($key, $order, $type, $code);
    }

    private function store(string $key, \WC_Order $order, string $type, string $code): void
    {
        $alerts = $this->all();
        $alerts[$key] = array(
            'order_id' => $order->get_id(),
            'order_number' => (string) $order->get_order_number(),
            'type' => $type,
            'code' => substr(preg_replace('/[^A-Za-z0-9_\-]/', '', $code) ?? '', 0, 40),
            'at' => gmdate('c'),
        );
        if (count($alerts) > self::MAX_ALERTS) {
            $alerts = array_slice($alerts, -self::MAX_ALERTS, null, true);
        }
        update_option(self::OPTION, $alerts, false);
    }

    /** @return array<string, array{order_id:int, order_number:string, type:string, code:string, at:string}> */
    public function all(): array
    {
        $alerts = get_option(self::OPTION, array());
        if (! is_array($alerts)) {
            return array();
        }
        $valid = array();
        foreach ($alerts as $key => $alert) {
            if (is_string($key) && is_array($alert) && isset($alert['order_id'], $alert['type'])) {
                $valid[$key] = array(
                    'order_id' => (int) $alert['order_id'],
                    'order_number' => (string) ($alert['order_number'] ?? $alert['order_id']),
                    'type' => (string) $alert['type'],
                    'code' => (string) ($alert['code'] ?? ''),
                    'at' => (string) ($alert['at'] ?? ''),
                );
            }
        }
        return $valid;
    }

    /** @return array<string, array{order_id:int, order_number:string, type:string, code:string, at:string}> */
    public function for_order(int $order_id): array
    {
        return array_filter($this->all(), static fn (array $alert, string $key): bool => $order_id === $alert['order_id'] && ! str_starts_with($key, 'store:'), ARRAY_FILTER_USE_BOTH);
    }

    public function dismiss(string $key): void
    {
        $alerts = $this->all();
        unset($alerts[$key]);
        update_option(self::OPTION, $alerts, false);
    }

    public function dismiss_for_order(int $order_id, string $type): void
    {
        $this->dismiss($order_id . ':' . $type);
    }

    /** @param array<string, string|int> $alert */
    public static function message(array $alert): string
    {
        $number = (string) ($alert['order_number'] ?? '');
        $code = '' === (string) ($alert['code'] ?? '') ? '—' : (string) $alert['code'];
        return match ((string) ($alert['type'] ?? '')) {
            /* translators: %s: order number */
            self::NONTRACKABLE => sprintf(__('Nello Pay: the customer approved the bank payment for order #%s, but the bank stopped reporting on it. The outcome cannot be confirmed automatically. Check your bank account, then confirm or reject the payment on the order.', 'buckmerce-nellopay'), $number),
            /* translators: 1: order number, 2: Nello Pay status */
            self::STATUS_CONFLICT => sprintf(__('Nello Pay reported %2$s for order #%1$s, which contradicts the outcome already recorded. Nothing was changed automatically. Check the payment in the Nello Pay Merchant Portal and your bank account.', 'buckmerce-nellopay'), $number, $code),
            /* translators: %s: order number */
            self::DUPLICATE_PAYMENT => sprintf(__('Nello Pay: a bank payment arrived for an earlier payment attempt of order #%s that could not be assigned to the order (the order is already paid or its amount changed). The customer may have paid twice: check your bank account and return the money if needed.', 'buckmerce-nellopay'), $number),
            /* translators: 1: order number, 2: Nello Pay status */
            self::FAILED_AFTER_FULFILMENT => sprintf(__('Nello Pay: the bank payment for order #%1$s ended as %2$s AFTER the order was marked paid. No funds were confirmed for this order. Review the order now.', 'buckmerce-nellopay'), $number, $code),
            /* translators: %s: order number */
            self::CONFIRMATION_OVERDUE => sprintf(__('Nello Pay: the customer approved the bank payment for order #%s several days ago, but the funds have not been confirmed yet. Check the Nello Pay Merchant Portal and your bank account, then confirm or reject the payment on the order.', 'buckmerce-nellopay'), $number),
            /* translators: %s: verification status reported by Nello Pay */
            self::PAYEE_VERIFICATION => sprintf(__('Nello Pay reported a payee verification problem (%s) for your receiving account. Correct the account holder name in the Nello Pay Merchant Portal; payments may be blocked otherwise.', 'buckmerce-nellopay'), $code),
            /* translators: 1: order number, 2: reason code */
            default => sprintf(__('Nello Pay: order #%1$s requires manual payment review (%2$s).', 'buckmerce-nellopay'), $number, $code),
        };
    }
}
