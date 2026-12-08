<?php

namespace EAEE\Services;

use EAEE\Repository\Options;

use WC_Order;
use Throwable;

if (!defined('ABSPATH')) exit;

class OrderSmsNotifier
{
    private const SUPPORTED_METHODS = ['bacs', 'cod'];
    private const CRON_HOOK = 'eaee_send_offline_payment_sms';
    private const FALLBACK_DELAY = 180;

    public static function init(): void
    {
        // Klasik checkout
        add_action('woocommerce_checkout_order_processed', [self::class, 'handleClassicCheckout'], 10, 1);

        // Blok checkout
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'handleBlockCheckout'], 10, 1);

        add_action('woocommerce_new_order', [self::class, 'handleNewOrder'], 10, 1);

        // Cron worker
        add_action(self::CRON_HOOK, [self::class, 'processQueuedSms'], 10, 1);
        add_action('woocommerce_order_status_pending', [self::class, 'handleOrderStatusChange'], 10, 1);
        add_action('woocommerce_order_status_on-hold', [self::class, 'handleOrderStatusChange'], 10, 1);
    }

    public static function handleClassicCheckout($order_id): void
    {
        self::queueSmsJob((int) $order_id);
    }

    public static function handleBlockCheckout($order): void
    {
        $order_id = $order instanceof WC_Order ? (int) $order->get_id() : (int) $order;
        self::queueSmsJob($order_id);
    }

    public static function handleNewOrder($order_id): void
    {
        self::queueSmsJob((int) $order_id);
    }

    public static function handleOrderStatusChange($order_id): void
    {
        self::queueSmsJob((int) $order_id);
    }

    private static function isActionSchedulerAvailable(): bool
    {
        return function_exists('as_has_scheduled_action')
            && function_exists('as_schedule_single_action');
    }

    private static function hasQueuedAction(int $order_id): bool
    {
        if (!self::isActionSchedulerAvailable()) {
            return false;
        }

        return as_has_scheduled_action(self::CRON_HOOK, ['order_id' => $order_id], 'eaee') || as_has_scheduled_action(self::CRON_HOOK, [$order_id], 'eaee');
    }

    private static function scheduleFallback(int $order_id): void
    {
        $timestamp = time() + self::FALLBACK_DELAY;

        if (self::isActionSchedulerAvailable()) {
            if (!self::hasQueuedAction($order_id)) {
                as_schedule_single_action($timestamp, self::CRON_HOOK, ['order_id' => $order_id], 'eaee');
            }
            return;
        }

        if (!wp_next_scheduled(self::CRON_HOOK, [$order_id])) {
            wp_schedule_single_event($timestamp, self::CRON_HOOK, [$order_id]);
        }

        self::pokeWpCron();
    }

    private static function runAfterResponse(int $order_id): void
    {
        add_action('shutdown', static function () use ($order_id) {
            if (function_exists('ignore_user_abort')) {
                @ignore_user_abort(true);
            }

            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }

            OrderSmsNotifier::processQueuedSms($order_id);
        }, 999);
    }

    private static function dispatchAsync(int $order_id): void
    {
        self::scheduleFallback($order_id);
        self::runAfterResponse($order_id);
    }

    private static function pokeWpCron(): void
    {
        $cron_url = add_query_arg([
            'doing_wp_cron' => sprintf('%.22F', microtime(true)),
        ], site_url('wp-cron.php'));

        wp_remote_post($cron_url, [
            'timeout'   => 0.01,
            'blocking'  => false,
            'sslverify' => apply_filters('https_local_ssl_verify', false),
        ]);
    }

    private static function queueSmsJob(int $order_id): void
    {
        if ($order_id <= 0) return;

        try {
            $order = wc_get_order($order_id);
            if (!$order instanceof WC_Order) return;

            $notified = (string) $order->get_meta('_eaee_sms_notified', true);
            if ($notified === 'yes') {
                return;
            }

            if (method_exists($order, 'get_status')) {
                $order_status = (string) $order->get_status();
                if ($order_status === 'checkout-draft') {
                    return;
                }
            }

            $payment_method = (string) $order->get_payment_method();
            if (!in_array($payment_method, self::SUPPORTED_METHODS, true)) {
                return;
            }

            $notify_bacs = Options::get('eaee_order_notify_bacs', 'no') === 'yes';
            $notify_cod  = Options::get('eaee_order_notify_cod', 'no') === 'yes';

            $should_notify = ($payment_method === 'bacs' && $notify_bacs)
                || ($payment_method === 'cod' && $notify_cod);

            if (! $should_notify) {
                return;
            }

            $status = (string) $order->get_meta('_eaee_sms_status', true);
            if (in_array($status, ['queued', 'sending'], true)) {
                return;
            }

            $order->update_meta_data('_eaee_sms_status', 'queued');
            $order->delete_meta_data('_eaee_sms_last_error');
            $order->save();

            self::dispatchAsync($order_id);
        } catch (Throwable $e) {
        }
    }

    public static function processQueuedSms($order_id = null): void
    {
        if (is_array($order_id)) {
            $order_id = isset($order_id['order_id']) ? (int) $order_id['order_id'] : 0;
        } else {
            $order_id = (int) $order_id;
        }

        if ($order_id <= 0) {
            return;
        }

        $lock_key = 'eaee_sms_lock_' . $order_id;
        if (get_transient($lock_key)) {
            return;
        }

        set_transient($lock_key, '1', 120);

        try {
            try {
                $order = wc_get_order($order_id);
                if (!$order instanceof WC_Order) return;

                $payment_method = (string) $order->get_payment_method();
                if (!in_array($payment_method, self::SUPPORTED_METHODS, true)) {
                    return;
                }

                $notify_bacs = Options::get('eaee_order_notify_bacs', 'no') === 'yes';
                $notify_cod  = Options::get('eaee_order_notify_cod', 'no') === 'yes';

                $should_notify = ($payment_method === 'bacs' && $notify_bacs)
                    || ($payment_method === 'cod' && $notify_cod);

                if (! $should_notify) {
                    return;
                }

                $status = (string) $order->get_meta('_eaee_sms_status', true);
                if ($status === 'sent') {
                    return;
                }

                $last_try_at = (string) $order->get_meta('_eaee_sms_last_try_at', true);
                if ($status === 'sending' && $last_try_at !== '') {
                    $last_try_ts = strtotime($last_try_at);
                    if ($last_try_ts && (time() - $last_try_ts) < 120) {
                        return;
                    }
                }

                $payload = self::buildPayload($order, $payment_method);
                if (empty($payload)) {
                    $order->update_meta_data('_eaee_sms_status', 'failed');
                    $order->update_meta_data('_eaee_sms_last_error', 'Payload boş veya telefon yok');
                    $order->save();
                    return;
                }

                $order->update_meta_data('_eaee_sms_status', 'sending');
                $order->update_meta_data('_eaee_sms_last_try_at', current_time('mysql'));
                $order->save();

                $res = EafaturaApi::queueWooOfflinePaymentSms($payload);

                $ok = is_array($res)
                    && !empty($res['ok'])
                    && !empty($res['json'])
                    && !empty($res['json']['success']);

                if ($ok) {
                    $order->update_meta_data('_eaee_sms_status', 'sent');
                    $order->update_meta_data('_eaee_sms_notified', 'yes');
                    $order->delete_meta_data('_eaee_sms_last_error');
                } else {
                    $error = is_array($res)
                        ? ($res['error'] ?? ($res['json']['message'] ?? 'Bilinmeyen hata'))
                        : 'Geçersiz API cevabı';

                    $order->update_meta_data('_eaee_sms_status', 'failed');
                    $order->update_meta_data('_eaee_sms_last_error', (string) $error);
                }

                $order->save();
            } catch (Throwable $e) {
                $order = wc_get_order($order_id);
                if ($order instanceof WC_Order) {
                    $order->update_meta_data('_eaee_sms_status', 'failed');
                    $order->update_meta_data('_eaee_sms_last_error', $e->getMessage());
                    $order->save();
                }
            }
        } finally {
            delete_transient($lock_key);
        }
    }

    private static function buildPayload(WC_Order $order, string $payment_method): array
    {
        $phone = self::normalizePhone((string) $order->get_billing_phone());
        if ($phone === '') return [];

        $shipping = $order->get_address('shipping');
        $billing  = $order->get_address('billing');

        $address_1 = trim((string) ($shipping['address_1'] ?? $billing['address_1'] ?? ''));
        $address_2 = trim((string) ($shipping['address_2'] ?? $billing['address_2'] ?? ''));
        $city      = trim((string) ($shipping['city'] ?? $billing['city'] ?? ''));
        $state     = trim((string) ($shipping['state'] ?? $billing['state'] ?? ''));
        $postcode  = trim((string) ($shipping['postcode'] ?? $billing['postcode'] ?? ''));
        $country   = trim((string) ($shipping['country'] ?? $billing['country'] ?? ''));

        $full_address = trim(implode(' ', array_filter([
            $address_1,
            $address_2,
            $state,
            $city,
            $postcode,
            $country
        ])));

        return [
            'order_id'             => (int) $order->get_id(),
            'order_number'         => (string) $order->get_order_number(),
            'order_date'           => $order->get_date_created()
                ? $order->get_date_created()->setTimezone(new \DateTimeZone('UTC'))->format('d/m/Y H:i')
                : null,
            'payment_method'       => $payment_method,
            'payment_method_title' => (string) $order->get_payment_method_title(),
            'customer_name'        => self::resolveCustomerName($order),
            'phone_number'                => $phone,
            'order_amount'               => wc_format_decimal((float) $order->get_total(), 2),
            'currency'             => (string) $order->get_currency(),
            'address'              => $full_address,
            'city'                 => $city,
            'district'             => $state,
            'customer_note'        => (string) $order->get_customer_note(),
            'site_url'             => get_site_url(),
        ];
    }

    private static function resolveCustomerName(WC_Order $order): string
    {
        $full_name = trim((string) $order->get_formatted_billing_full_name());
        if ($full_name !== '') return $full_name;

        $name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        if ($name !== '') return $name;

        return trim((string) $order->get_billing_company());
    }

    private static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D+/', '', $phone) ?: '';
        if ($phone === '') return '';
        if (strpos($phone, '90') === 0 && strlen($phone) === 12) return $phone;
        if (strpos($phone, '0') === 0 && strlen($phone) === 11) return '9' . $phone;
        if (strlen($phone) === 10) return '90' . $phone;
        return $phone;
    }
}
