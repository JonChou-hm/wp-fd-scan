<?php
/**
 * Idempotently mirrors a successful COD Scale order into WooCommerce.
 */
if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Woo_Order_Mirror
{
    const OPTION_PRODUCT_MAPPINGS = 'baha_ecom_product_mappings';

    const RETRY_HOOK = 'baha_ecom_retry_external_reference_link';

    const STATUS_SYNC_HOOK = 'baha_ecom_sync_order_statuses';

    const STATUS_SYNC_KICK_HOOK = 'baha_ecom_kick_order_status_sync';

    const OPTION_STATUS_SYNC_LAST_KICKOFF = 'baha_ecom_status_sync_last_kickoff';

    const OPTION_STATUS_SYNC_HEALTH = 'baha_ecom_status_sync_health';

    const STATUS_SYNC_LOCK = 'baha_ecom_status_sync_lock';

    const OPPORTUNISTIC_SYNC_INTERVAL = 60;

    const MAX_LINK_ATTEMPTS = 6;

    private static $applying_remote_status = false;

    public static function register_hooks()
    {
        add_action(self::RETRY_HOOK, [self::class, 'retry_external_reference_link'], 10, 1);
        add_action(self::STATUS_SYNC_HOOK, [self::class, 'pull_status_events'], 10, 0);
        add_action(self::STATUS_SYNC_KICK_HOOK, [self::class, 'pull_status_events'], 10, 0);
        add_action('woocommerce_order_status_changed', [self::class, 'push_status_change'], 10, 4);
        add_action('init', [self::class, 'maybe_pull_status_events'], 99, 0);

        if (! wp_next_scheduled(self::STATUS_SYNC_HOOK)) {
            wp_schedule_event(time() + 60, 'baha_ecom_five_minutes', self::STATUS_SYNC_HOOK);
        }
    }

    /**
     * WP-Cron is traffic-driven and may not run on a quiet store. Use ordinary
     * site/admin traffic as a throttled safety net. The pull runs through a
     * non-blocking WP-Cron loopback so customer requests never wait on COD
     * Scale and the normal five-minute schedule remains the fallback.
     */
    public static function maybe_pull_status_events()
    {
        if (
            ! Baha_Ecom_Api::is_configured()
            || ! function_exists('wc_get_order')
            || (function_exists('wp_doing_cron') && wp_doing_cron())
        ) {
            return;
        }

        $now = time();
        $last_kickoff = absint(get_option(self::OPTION_STATUS_SYNC_LAST_KICKOFF, 0));
        if ($last_kickoff > 0 && ($now - $last_kickoff) < self::OPPORTUNISTIC_SYNC_INTERVAL) {
            return;
        }

        update_option(self::OPTION_STATUS_SYNC_LAST_KICKOFF, $now, false);

        if (! wp_next_scheduled(self::STATUS_SYNC_KICK_HOOK)) {
            wp_schedule_single_event($now, self::STATUS_SYNC_KICK_HOOK);
        }

        if (function_exists('spawn_cron')) {
            spawn_cron($now);
        }
    }

    public static function cron_schedules($schedules)
    {
        $schedules['baha_ecom_five_minutes'] = [
            'interval' => 300,
            'display' => __('Every five minutes (COD Scale Bridge)', 'cod-scale-bridge'),
        ];

        return $schedules;
    }

    public static function mirror($payload, $result, $idempotency_key)
    {
        if (! function_exists('wc_create_order')) {
            return [
                'status' => 'skipped',
                'reason' => 'woocommerce_unavailable',
            ];
        }

        $payload = self::accepted_snapshot($payload, $result);
        $existing = self::existing_order($result['data']['order_id'] ?? null, $idempotency_key);

        if ($existing) {
            return [
                'status' => 'already_mirrored',
                'woocommerce_order_id' => method_exists($existing, 'get_id') ? $existing->get_id() : null,
                'repaired' => self::repair_existing_order($existing, $payload, $result),
            ];
        }

        try {
            $order = wc_create_order();

            if (function_exists('is_wp_error') && is_wp_error($order)) {
                return [
                    'status' => 'failed',
                    'reason' => 'wc_create_order_failed',
                    'message' => $order->get_error_message(),
                ];
            }

            if (! is_object($order)) {
                return [
                    'status' => 'failed',
                    'reason' => 'wc_create_order_invalid',
                ];
            }

            $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
            $shipping_fee = self::shipping_amount($payload);
            $discount = self::discount_amount($payload);
            $total = self::order_total($payload, $result);
            $items_total = 0.0;

            foreach ($items as $item) {
                if (is_array($item)) {
                    $items_total += self::add_item($order, $payload, $item);
                }
            }

            self::set_address($order, $payload);

            if (method_exists($order, 'set_created_via')) {
                $order->set_created_via('cod-scale');
            }

            if (method_exists($order, 'set_payment_method')) {
                $order->set_payment_method('cod');
            }

            if (method_exists($order, 'set_payment_method_title')) {
                $order->set_payment_method_title(__('Cash on delivery', 'cod-scale-bridge'));
            }

            $currency = $result['data']['currency'] ?? $payload['currency'] ?? '';

            if (method_exists($order, 'set_currency') && $currency !== '') {
                $order->set_currency(sanitize_text_field((string) $currency));
            }

            if (method_exists($order, 'set_shipping_total')) {
                $order->set_shipping_total($shipping_fee);
            }
            self::ensure_shipping_item($order, $payload, $shipping_fee);
            self::ensure_discount_item($order, $discount);

            if (method_exists($order, 'set_discount_total')) {
                $order->set_discount_total($discount);
            }

            if (method_exists($order, 'calculate_totals')) {
                $order->calculate_totals(false);
            }

            if ($total <= 0) {
                $total = max(0, $items_total + $shipping_fee - $discount);
            }

            if (method_exists($order, 'set_total') && $total > 0) {
                $order->set_total($total);
            }

            if (method_exists($order, 'add_meta_data')) {
                $order->add_meta_data('_baha_order_mirror_source', 'baha_ecom_bridge', true);
                $order->add_meta_data('_baha_laravel_order_id', $result['data']['order_id'] ?? null, true);
                $order->add_meta_data('_baha_idempotency_key', $idempotency_key, true);
                $order->add_meta_data('_baha_shipping_context', $payload['shipping_context'] ?? [], true);
                $order->add_meta_data('_baha_digital_spa_cart', $payload['digital_spa_cart'] ?? [], true);
                $order->add_meta_data('_baha_oms_upsell', $payload['oms_editor']['upsell'] ?? [], true);
            }

            if (method_exists($order, 'update_status')) {
                $order->update_status('pending', __('Mirrored from COD Scale after the platform order was created.', 'cod-scale-bridge'));
            }

            if (method_exists($order, 'save')) {
                $order->save();
            }

            return [
                'status' => 'mirrored',
                'woocommerce_order_id' => method_exists($order, 'get_id') ? $order->get_id() : null,
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'failed',
                'reason' => 'exception',
                'message' => $exception->getMessage(),
            ];
        }
    }

    /**
     * Link the two durable order identities and retry without duplicating the
     * WooCommerce order when COD Scale is temporarily unavailable.
     */
    public static function link_external_reference($laravel_order_id, $woocommerce_order_id, $attempt = 0)
    {
        $laravel_order_id = absint($laravel_order_id);
        $woocommerce_order_id = absint($woocommerce_order_id);
        $attempt = max(0, absint($attempt));
        $result = Baha_Ecom_Api::link_external_order($laravel_order_id, $woocommerce_order_id);
        $order = function_exists('wc_get_order') ? wc_get_order($woocommerce_order_id) : null;

        if (! empty($result['success'])) {
            self::set_order_meta($order, '_baha_external_reference_linked_at', gmdate('c'));
            self::delete_order_meta($order, '_baha_external_reference_link_attempts');
            self::delete_order_meta($order, '_baha_external_reference_link_status');
            self::save_order($order);

            return $result + ['scheduled' => false];
        }

        $attempt++;
        self::set_order_meta($order, '_baha_external_reference_link_attempts', $attempt);
        self::set_order_meta($order, '_baha_external_reference_link_status', (int) ($result['status'] ?? 0));
        self::save_order($order);

        $scheduled = false;
        if ($attempt < self::MAX_LINK_ATTEMPTS && function_exists('wp_schedule_single_event')) {
            $args = [$woocommerce_order_id];
            if (! function_exists('wp_next_scheduled') || ! wp_next_scheduled(self::RETRY_HOOK, $args)) {
                $scheduled = (bool) wp_schedule_single_event(time() + min(3600, 60 * (2 ** ($attempt - 1))), self::RETRY_HOOK, $args);
            }
        }

        return $result + ['scheduled' => $scheduled, 'attempt' => $attempt];
    }

    public static function retry_external_reference_link($woocommerce_order_id)
    {
        $order = function_exists('wc_get_order') ? wc_get_order(absint($woocommerce_order_id)) : null;
        if (! is_object($order)) {
            return;
        }

        $laravel_order_id = absint(self::get_order_meta($order, '_baha_laravel_order_id'));
        $attempt = absint(self::get_order_meta($order, '_baha_external_reference_link_attempts'));
        if ($laravel_order_id < 1 || $attempt >= self::MAX_LINK_ATTEMPTS) {
            return;
        }

        self::link_external_reference($laravel_order_id, absint($woocommerce_order_id), $attempt);
    }

    /**
     * Push only lifecycle states that have an unambiguous COD Scale meaning.
     */
    public static function push_status_change($woocommerce_order_id, $from, $to, $order = null)
    {
        if (self::$applying_remote_status) {
            return;
        }

        $order = is_object($order) ? $order : (function_exists('wc_get_order') ? wc_get_order(absint($woocommerce_order_id)) : null);
        $laravel_order_id = absint(self::get_order_meta($order, '_baha_laravel_order_id'));
        $status = self::cod_scale_status_for_woocommerce($to);

        // Only newly imported native orders carry this marker. Re-pairing
        // must not send their old canonical ID to a different connection.
        $import_connection = self::get_order_meta($order, '_baha_native_import_connection');
        if ($import_connection !== '' && ! hash_equals((string) $import_connection,
            hash('sha256', Baha_Ecom_Api::get_base_url()."\n".Baha_Ecom_Api::get_api_key()))) {
            return;
        }

        if ($laravel_order_id < 1 || $status === null) {
            return;
        }

        Baha_Ecom_Api::update_external_order_status($laravel_order_id, $status, $to);
    }

    /**
     * Pull unacknowledged COD Scale status events. Events are acknowledged only
     * after the matching mirrored Woo order is safely updated.
     */
    public static function pull_status_events()
    {
        if (get_transient(self::STATUS_SYNC_LOCK)) {
            return array_merge(self::status_sync_health(), [
                'skipped' => true,
                'skip_reason' => 'sync_in_progress',
            ]);
        }

        set_transient(self::STATUS_SYNC_LOCK, 1, 30);

        try {
            return self::perform_status_event_pull();
        } catch (Throwable $exception) {
            return self::record_status_sync_health([
                'status' => 'failed',
                'http_status' => null,
                'error_code' => 'status_sync_exception',
                'exception_class' => get_class($exception),
            ]);
        } finally {
            delete_transient(self::STATUS_SYNC_LOCK);
        }
    }

    private static function perform_status_event_pull()
    {
        if (! Baha_Ecom_Api::is_configured() || ! function_exists('wc_get_order')) {
            return self::record_status_sync_health([
                'status' => 'skipped',
                'error_code' => 'bridge_not_configured',
            ]);
        }

        $attempted_at = gmdate('c');
        $response = Baha_Ecom_Api::unacknowledged_status_events();
        if ((int) ($response['status'] ?? 0) !== 200 || empty($response['body']['success'])) {
            return self::record_status_sync_health([
                'status' => 'failed',
                'attempted_at' => $attempted_at,
                'http_status' => (int) ($response['status'] ?? 0),
                'error_code' => 'status_event_fetch_failed',
            ]);
        }

        $events = $response['body']['data']['events'] ?? [];
        $event_count = 0;
        $applied_count = 0;
        $acknowledged_count = 0;
        $unresolved_count = 0;
        foreach (is_array($events) ? $events : [] as $event) {
            $event_count++;
            $woocommerce_order_id = absint($event['external_order_id'] ?? 0);
            $laravel_order_id = absint($event['order_id'] ?? 0);
            $woocommerce_status = self::woocommerce_status_for_cod_scale($event['to_status'] ?? '');
            if ($woocommerce_order_id < 1 || $laravel_order_id < 1 || $woocommerce_status === null) {
                $unresolved_count++;
                continue;
            }

            $order = wc_get_order($woocommerce_order_id);
            if (! is_object($order) || absint(self::get_order_meta($order, '_baha_laravel_order_id')) !== $laravel_order_id) {
                $unresolved_count++;
                continue;
            }
            $import_connection = self::get_order_meta($order, '_baha_native_import_connection');
            if ($import_connection !== '' && ! hash_equals((string) $import_connection,
                hash('sha256', Baha_Ecom_Api::get_base_url()."\n".Baha_Ecom_Api::get_api_key()))) {
                $unresolved_count++;
                continue;
            }

            self::$applying_remote_status = true;
            try {
                $current = method_exists($order, 'get_status') ? (string) $order->get_status() : '';
                if ($current !== $woocommerce_status && method_exists($order, 'update_status')) {
                    $order->update_status($woocommerce_status, __('Status synchronized from COD Scale.', 'cod-scale-bridge'));
                    $applied_count++;
                }
            } finally {
                self::$applying_remote_status = false;
            }

            $acknowledgement = Baha_Ecom_Api::acknowledge_status_event($event['id'] ?? 0, $woocommerce_order_id);
            if ((int) ($acknowledgement['status'] ?? 0) >= 200 && (int) ($acknowledgement['status'] ?? 0) < 300) {
                $acknowledged_count++;
            } else {
                $unresolved_count++;
            }
        }

        return self::record_status_sync_health([
            'status' => $unresolved_count > 0 ? 'partial' : 'healthy',
            'attempted_at' => $attempted_at,
            'succeeded_at' => gmdate('c'),
            'http_status' => 200,
            'event_count' => $event_count,
            'applied_count' => $applied_count,
            'acknowledged_count' => $acknowledged_count,
            'unresolved_count' => $unresolved_count,
            'error_code' => $unresolved_count > 0 ? 'status_events_unresolved' : null,
        ]);
    }

    public static function status_sync_health()
    {
        $health = get_option(self::OPTION_STATUS_SYNC_HEALTH, []);

        return is_array($health) ? $health : [];
    }

    private static function record_status_sync_health($health)
    {
        $health = array_merge([
            'status' => 'unknown',
            'attempted_at' => gmdate('c'),
            'succeeded_at' => null,
            'http_status' => null,
            'event_count' => 0,
            'applied_count' => 0,
            'acknowledged_count' => 0,
            'unresolved_count' => 0,
            'error_code' => null,
        ], is_array($health) ? $health : []);

        update_option(self::OPTION_STATUS_SYNC_HEALTH, $health, false);

        return $health;
    }

    private static function cod_scale_status_for_woocommerce($status)
    {
        return [
            'pending' => 'pending',
            'on-hold' => 'pending',
            'processing' => 'confirmed',
            'completed' => 'delivered',
            'cancelled' => 'cancelled',
            'failed' => 'cancelled',
            'refunded' => 'returned',
        ][sanitize_key((string) $status)] ?? null;
    }

    private static function woocommerce_status_for_cod_scale($status)
    {
        return [
            'pending' => 'pending',
            'confirmed' => 'processing',
            'ready_to_ship' => 'processing',
            'shipped' => 'processing',
            'delivered' => 'completed',
            'cancelled' => 'cancelled',
            'returned' => 'refunded',
        ][sanitize_key((string) $status)] ?? null;
    }

    private static function get_order_meta($order, $key)
    {
        return is_object($order) && method_exists($order, 'get_meta') ? $order->get_meta($key, true) : '';
    }

    private static function set_order_meta($order, $key, $value)
    {
        if (is_object($order) && method_exists($order, 'update_meta_data')) {
            $order->update_meta_data($key, $value);
        }
    }

    private static function delete_order_meta($order, $key)
    {
        if (is_object($order) && method_exists($order, 'delete_meta_data')) {
            $order->delete_meta_data($key);
        }
    }

    private static function save_order($order)
    {
        if (is_object($order) && method_exists($order, 'save')) {
            $order->save();
        }
    }

    private static function existing_order($laravel_order_id, $idempotency_key)
    {
        if (! function_exists('wc_get_orders')) {
            return null;
        }

        $identities = [
            '_baha_laravel_order_id' => trim((string) $laravel_order_id),
            '_baha_idempotency_key' => trim((string) $idempotency_key),
        ];

        foreach ($identities as $meta_key => $meta_value) {
            if ($meta_value === '') {
                continue;
            }

            $orders = wc_get_orders([
                'limit' => 1,
                'return' => 'objects',
                'meta_key' => $meta_key,
                'meta_value' => $meta_value,
            ]);

            if (is_array($orders) && isset($orders[0]) && is_object($orders[0])) {
                return $orders[0];
            }
        }

        return null;
    }

    private static function add_item($order, $payload, $item)
    {
        $quantity = max(1, (int) ($item['quantity'] ?? 1));
        $ids = self::woocommerce_ids($payload, $item);
        $wc_product_id = $ids['external_variant_id'] ?: $ids['external_product_id'];
        $wc_product = null;

        if ($wc_product_id > 0 && function_exists('wc_get_product') && method_exists($order, 'add_product')) {
            $wc_product = wc_get_product($wc_product_id);
        }

        $line_total = self::item_line_total($item, $wc_product);

        if ($wc_product) {
            $order->add_product($wc_product, $quantity, [
                'subtotal' => $line_total,
                'total' => $line_total,
            ]);

            return $line_total;
        }

        if (class_exists('WC_Order_Item_Fee') && method_exists($order, 'add_item')) {
            $fee = new WC_Order_Item_Fee();
            $fee->set_name(sanitize_text_field((string) ($item['product_name'] ?? __('COD Scale order item', 'cod-scale-bridge'))));
            $fee->set_amount($line_total);
            $fee->set_total($line_total);
            $order->add_item($fee);
        }

        return $line_total;
    }

    private static function woocommerce_ids($payload, $item)
    {
        $external_product_id = absint($item['external_product_id'] ?? $payload['client_signals']['external_product_id'] ?? 0);
        $external_variant_id = absint($item['external_variant_id'] ?? $payload['client_signals']['external_variant_id'] ?? 0);
        $baha_product_id = absint($item['baha_product_id'] ?? $item['product_id'] ?? 0);
        $baha_variant_id = absint($item['baha_product_variant_id'] ?? $item['product_variant_id'] ?? 0);

        if (($external_product_id <= 0 || ($baha_variant_id > 0 && $external_variant_id <= 0)) && function_exists('get_option')) {
            $mappings = get_option(self::OPTION_PRODUCT_MAPPINGS, []);
            $mapping = is_array($mappings) && is_array($mappings[(string) $baha_product_id] ?? null)
                ? $mappings[(string) $baha_product_id]
                : [];

            if ($external_product_id <= 0) {
                $external_product_id = absint($mapping['external_product_id'] ?? 0);
            }

            if ($external_variant_id <= 0 && $baha_variant_id > 0) {
                $external_variant_id = absint($mapping['variants'][(string) $baha_variant_id] ?? 0);
            }
        }

        return [
            'external_product_id' => $external_product_id,
            'external_variant_id' => $external_variant_id,
        ];
    }

    private static function set_address($order, $payload)
    {
        $setters = [
            'set_billing_first_name' => $payload['customer_name'] ?? '',
            'set_billing_phone' => $payload['customer_phone'] ?? '',
            'set_billing_email' => $payload['customer_email'] ?? '',
            'set_billing_country' => $payload['country_code'] ?? '',
            'set_billing_state' => $payload['wilaya'] ?? '',
            'set_billing_city' => $payload['commune'] ?? '',
            'set_billing_postcode' => $payload['postal_code'] ?? '',
            'set_billing_address_1' => $payload['address'] ?? '',
            'set_shipping_first_name' => $payload['customer_name'] ?? '',
            'set_shipping_country' => $payload['country_code'] ?? '',
            'set_shipping_state' => $payload['wilaya'] ?? '',
            'set_shipping_city' => $payload['commune'] ?? '',
            'set_shipping_postcode' => $payload['postal_code'] ?? '',
            'set_shipping_address_1' => $payload['address'] ?? '',
            'set_customer_note' => $payload['notes'] ?? '',
        ];

        foreach ($setters as $method => $value) {
            if ($value !== '' && method_exists($order, $method)) {
                $order->{$method}(sanitize_text_field((string) $value));
            }
        }
    }

    private static function item_line_total($item, $wc_product = null)
    {
        $quantity = max(1, (int) ($item['quantity'] ?? 1));
        $unit_price = (float) ($item['unit_price'] ?? 0);
        $line_total = (float) ($item['total_price'] ?? 0);

        if ($unit_price <= 0 && is_object($wc_product) && method_exists($wc_product, 'get_price')) {
            $unit_price = (float) $wc_product->get_price();
        }

        if ($line_total <= 0 && $unit_price > 0) {
            $line_total = $unit_price * $quantity;
        }

        return max(0, $line_total);
    }

    private static function order_total($payload, $result)
    {
        return max(0, (float) (
            $result['data']['total_amount']
            ?? $payload['digital_spa_cart']['total']
            ?? $payload['total_amount']
            ?? 0
        ));
    }

    private static function repair_existing_order($order, $payload, $result)
    {
        // The original accepted checkout must never overwrite later merchant
        // edits. Repair the legacy missing-line bug once, not on every retry.
        if (method_exists($order, 'get_items') && $order->get_items('shipping')) {
            return false;
        }
        $changed = false;
        $items_total = 0.0;
        $payload_items = is_array($payload['items'] ?? null) ? array_values($payload['items']) : [];

        if (method_exists($order, 'get_items')) {
            $order_items = array_values((array) $order->get_items('line_item'));

            foreach ($payload_items as $index => $payload_item) {
                if (! is_array($payload_item) || ! isset($order_items[$index]) || ! is_object($order_items[$index])) {
                    continue;
                }

                $ids = self::woocommerce_ids($payload, $payload_item);
                $wc_product_id = $ids['external_variant_id'] ?: $ids['external_product_id'];
                $wc_product = $wc_product_id > 0 && function_exists('wc_get_product')
                    ? wc_get_product($wc_product_id)
                    : null;
                $line_total = self::item_line_total($payload_item, $wc_product);
                $items_total += $line_total;

                if ($line_total <= 0) {
                    continue;
                }

                $order_item = $order_items[$index];
                $current_total = method_exists($order_item, 'get_total') ? (float) $order_item->get_total() : null;

                if ($current_total !== null && abs($current_total - $line_total) < 0.01) {
                    continue;
                }

                if (method_exists($order_item, 'set_subtotal')) {
                    $order_item->set_subtotal($line_total);
                }

                if (method_exists($order_item, 'set_total')) {
                    $order_item->set_total($line_total);
                }

                if (method_exists($order_item, 'save')) {
                    $order_item->save();
                }

                $changed = true;
            }
        }

        $shipping_fee = self::shipping_amount($payload);
        $discount = self::discount_amount($payload);
        $currency = $result['data']['currency'] ?? $payload['currency'] ?? '';

        if (method_exists($order, 'set_shipping_total')) {
            $order->set_shipping_total($shipping_fee);
        }
        $changed = self::ensure_shipping_item($order, $payload, $shipping_fee) || $changed;
        $changed = self::ensure_discount_item($order, $discount) || $changed;

        if (method_exists($order, 'set_discount_total')) {
            $order->set_discount_total($discount);
        }

        if (method_exists($order, 'set_currency') && $currency !== '') {
            $order->set_currency(sanitize_text_field((string) $currency));
        }

        if (method_exists($order, 'calculate_totals')) {
            $order->calculate_totals(false);
        }

        $expected_total = self::order_total($payload, $result);

        if ($expected_total <= 0) {
            $expected_total = max(0, $items_total + $shipping_fee - $discount);
        }

        $current_total = method_exists($order, 'get_total') ? (float) $order->get_total() : null;

        if ($expected_total > 0 && ($current_total === null || abs($current_total - $expected_total) >= 0.01)) {
            if (method_exists($order, 'set_total')) {
                $order->set_total($expected_total);
                $changed = true;
            }
        }

        if ($changed && method_exists($order, 'save')) {
            $order->save();
        }

        return $changed;
    }

    private static function accepted_snapshot($payload, $result)
    {
        $snapshot = $result['data']['wordpress_mirror'] ?? null;
        if (! is_array($snapshot) || ($snapshot['schema_version'] ?? null) !== 1) {
            return $payload; // Backwards compatible with older COD Scale servers.
        }
        $shipping = is_array($snapshot['shipping'] ?? null) ? $snapshot['shipping'] : [];
        $payload['shipping_context'] = array_merge($shipping, [
            'fee' => $shipping['amount'] ?? 0,
            'type' => $shipping['type'] ?? 'home',
        ]);
        $payload['digital_spa_cart'] = ['shipping' => $shipping['amount'] ?? 0, 'discount' => $snapshot['discount'] ?? 0];
        if (is_array($snapshot['items'] ?? null)) {
            $payload['items'] = $snapshot['items'];
        }
        return $payload;
    }

    private static function shipping_amount($payload)
    {
        $cart_shipping = $payload['digital_spa_cart']['shipping'] ?? null;
        $amount = $payload['shipping_context']['fee'] ?? $payload['shipping_fee']
            ?? $payload['shipping']['amount'] ?? $payload['shipping']['fee']
            ?? (is_array($cart_shipping) ? ($cart_shipping['amount'] ?? $cart_shipping['fee'] ?? 0) : ($cart_shipping ?? 0));
        if (! is_numeric($amount) || ! is_finite((float) $amount) || (float) $amount < 0) {
            throw new RuntimeException('COD Scale shipping amount is invalid. Retry with the same order reference.');
        }
        return (float) $amount;
    }

    private static function discount_amount($payload)
    {
        $discount = $payload['digital_spa_cart']['discount'] ?? 0;
        $amount = is_array($discount) ? ($discount['amount'] ?? 0) : $discount;
        return is_numeric($amount) && is_finite((float) $amount) ? max(0, (float) $amount) : 0.0;
    }

    private static function ensure_discount_item($order, $discount)
    {
        if ($discount <= 0) {
            return false;
        }
        foreach ($order->get_items('fee') as $fee) {
            if ($fee->get_meta('_cod_scale_source', true) === 'checkout_discount') {
                return false;
            }
        }
        $fee = new WC_Order_Item_Fee;
        $fee->set_name(__('COD Scale checkout discount', 'cod-scale-bridge'));
        $fee->set_amount(-$discount);
        $fee->set_total(-$discount);
        $fee->set_tax_status('none');
        $fee->add_meta_data('_cod_scale_source', 'checkout_discount', true);
        $order->add_item($fee);
        return true;
    }

    private static function ensure_shipping_item($order, $payload, $amount)
    {
        if (! class_exists('WC_Order_Item_Shipping') || ! method_exists($order, 'get_items') || ! method_exists($order, 'add_item')) {
            throw new RuntimeException('WooCommerce shipping item APIs are unavailable.');
        }
        // Never replace merchant/courier-created lines on an existing order.
        if ($order->get_items('shipping')) {
            return false;
        }
        $context = is_array($payload['shipping_context'] ?? null) ? $payload['shipping_context'] : [];
        $type = ($context['type'] ?? $payload['shipping_method'] ?? 'home') === 'desk' ? 'desk' : 'home';
        $item = new WC_Order_Item_Shipping;
        $item->set_method_id($type === 'desk' ? 'baha_oms_pickup' : 'baha_oms_home');
        $item->set_method_title(sanitize_text_field((string) ($context['label'] ?? ($type === 'desk' ? 'Stop desk / pickup' : 'Home delivery'))));
        $item->set_total(wc_format_decimal($amount));
        $item->add_meta_data('_cod_scale_source', 'checkout_snapshot', true);
        $order->add_item($item);
        self::set_order_meta($order, '_cod_scale_shipping_type', $type);
        self::set_order_meta($order, '_cod_scale_pickup_center_id', sanitize_text_field((string) ($context['center_id'] ?? '')));
        self::set_order_meta($order, '_cod_scale_pickup_center_name', sanitize_text_field((string) ($context['center_name'] ?? '')));
        self::set_order_meta($order, '_baha_shipping_mirror_version', 1);
        return true;
    }
}
