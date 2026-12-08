<?php

namespace SrwVendor\Core\Helpers;

use WC_Order;
class MyAccount
{
    const QUERY_REFUND_KEY = 'refund';
    public static function get_refund_url(WC_Order $order): string
    {
        return wc_get_endpoint_url(self::QUERY_REFUND_KEY, $order->get_id(), wc_get_page_permalink('myaccount'));
    }
    /**
     * Date and time the customer submitted the return declaration, in the
     * store's timezone. Empty string when no declaration has been recorded.
     *
     * The stored meta is a UTC timestamp, so the WC_DateTime must be built in
     * UTC and then converted - setting the timezone alone would leave the
     * object reading UTC and print the wrong hour on a legally relevant date.
     */
    public static function get_request_date(WC_Order $order): string
    {
        $timestamp = (int) $order->get_meta('wpsp_srw_request_date');
        if (!$timestamp) {
            return '';
        }
        $datetime = new \WC_DateTime("@{$timestamp}", new \DateTimeZone('UTC'));
        $datetime->setTimezone(new \DateTimeZone(wc_timezone_string()));
        return wc_format_datetime($datetime, wc_date_format() . ' ' . wc_time_format());
    }
}
