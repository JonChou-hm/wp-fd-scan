<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Checkout;

use Buckmerce\NelloPay\Payment\AttemptWatchdog;

/**
 * Authorizes customer access to one order's payment status.
 *
 * A numeric order ID is never sufficient: the caller must present the order key, which
 * WooCommerce gives only to the customer of the order, and an order that belongs to a
 * registered customer is shown to that logged-in customer only.
 */
final class PaymentAccess
{
    public function can_access(\WC_Order $order, string $order_key): bool
    {
        if (! AttemptWatchdog::is_buckmerce_order($order)) {
            return false;
        }
        $expected_key = (string) $order->get_order_key();
        if ('' === $expected_key || '' === $order_key || ! hash_equals($expected_key, $order_key)) {
            return false;
        }
        $customer_id = $order->get_customer_id();
        if ($customer_id > 0) {
            return is_user_logged_in() && get_current_user_id() === $customer_id;
        }
        return true;
    }

    public static function nonce_action(int $order_id): string
    {
        return 'bmnp_payment_' . $order_id;
    }
}
