<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

use Buckmerce\NelloPay\Persistence\PaymentLockStore;

/**
 * Finds the order and the attempt a Nello Pay update belongs to.
 *
 * The checkout ID decides. The order is found through the plugin's own payment index (current
 * attempts) or through the order ID inside the referenceId the plugin sent (replaced attempts);
 * either way the order must itself name the checkout ID, in its current attempt or in its
 * attempt history, before anything is matched. This works identically with HPOS and legacy
 * order storage and never relies on WooCommerce order meta queries.
 */
final class OrderLocator
{
    public const MATCH_ACTIVE = 'active';
    public const MATCH_RETIRED = 'retired';

    public function __construct(private readonly PaymentLockStore $locks = new PaymentLockStore())
    {
    }

    /** @return array{order:\WC_Order, match:string, attempt_id:string}|null */
    public function by_checkout(string $checkout_id, string $reference_id): ?array
    {
        if ('' === $checkout_id) {
            return null;
        }
        $candidates = array();
        $row = $this->locks->find_by_checkout_id($checkout_id);
        if (null !== $row) {
            $candidates[] = $row['order_id'];
        }
        $reference = PaymentSnapshot::parse_reference($reference_id);
        if (null !== $reference) {
            $candidates[] = $reference['order_id'];
        }
        foreach (array_unique($candidates) as $order_id) {
            $order = wc_get_order($order_id);
            if (! $order instanceof \WC_Order) {
                continue;
            }
            $match = self::match($order, $checkout_id);
            if (null !== $match) {
                return array('order' => $order) + $match;
            }
        }
        return null;
    }

    /**
     * How the order knows the checkout: as its current attempt, as an archived attempt, or not at all.
     *
     * @return array{match:string, attempt_id:string}|null
     */
    public static function match(\WC_Order $order, string $checkout_id): ?array
    {
        if ('' === $checkout_id) {
            return null;
        }
        $snapshot = PaymentSnapshot::from_json((string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true));
        if (null !== $snapshot && hash_equals((string) $order->get_meta(OrderMeta::CHECKOUT_ID, true), $checkout_id)) {
            return array('match' => self::MATCH_ACTIVE, 'attempt_id' => $snapshot->attempt_id);
        }
        $entry = AttemptHistory::find_by_checkout($order, $checkout_id);
        if (null !== $entry) {
            return array('match' => self::MATCH_RETIRED, 'attempt_id' => $entry['attempt_id']);
        }
        return null;
    }
}
