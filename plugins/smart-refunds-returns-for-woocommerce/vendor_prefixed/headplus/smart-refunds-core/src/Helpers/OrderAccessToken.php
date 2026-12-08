<?php

namespace SrwVendor\Core\Helpers;

use WC_Order;
/**
 * Stateless, unforgeable access token for the public (guest) refund flow.
 *
 * The token is a site-salted hash of the order id + billing email. Because the
 * email and the WordPress salt are required to compute it, only a viewer who has
 * already proven the billing email (via the WooCommerce order-tracking lookup)
 * can obtain a valid token. This lets us carry authorization in the URL without
 * ever exposing the customer email in the URL or the page source.
 */
class OrderAccessToken
{
    public static function create(WC_Order $order): string
    {
        return self::hash((int) $order->get_id(), (string) $order->get_billing_email());
    }
    public static function is_valid(WC_Order $order, string $token): bool
    {
        if ('' === $token) {
            return \false;
        }
        return hash_equals(self::create($order), $token);
    }
    private static function hash(int $order_id, string $email): string
    {
        return wp_hash('srw_refund|' . $order_id . '|' . strtolower(trim($email)));
    }
}
