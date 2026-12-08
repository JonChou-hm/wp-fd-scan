<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

/**
 * The three addresses Nello Pay sends the customer back to. They are ordinary WooCommerce
 * pages protected by the order key; the result named in them is a hint for the customer's
 * next step and never evidence about the payment.
 */
final class ReturnUrls
{
    public const RESULT_ARG = 'bmnp_return';
    public const ATTEMPT_ARG = 'bmnp_attempt';

    public const SUCCESS = 'success';
    public const FAIL = 'fail';
    public const CANCEL = 'cancel';

    /** @return array{success:string, fail:string, cancel:string} */
    public static function for_order(\WC_Order $order, string $attempt_id): array
    {
        $pay = $order->get_checkout_payment_url(false);
        return array(
            'success' => self::with_result($order->get_checkout_order_received_url(), self::SUCCESS, $attempt_id),
            'fail' => self::with_result($pay, self::FAIL, $attempt_id),
            'cancel' => self::with_result($pay, self::CANCEL, $attempt_id),
        );
    }

    private static function with_result(string $url, string $result, string $attempt_id): string
    {
        return add_query_arg(array(self::RESULT_ARG => $result, self::ATTEMPT_ARG => $attempt_id), $url);
    }
}
