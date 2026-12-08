<?php
/**
 * Read-only Woo CRUD snapshot for the gated historical COD import contract.
 * This class registers no hooks, sends no requests and writes no order data.
 */
if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Woo_Order_Snapshot
{
    public static function build($order)
    {
        try {
            return self::snapshot($order);
        } catch (Throwable $exception) {
            // Woo extensions can throw messages containing customer details.
            // Only our machine-readable classification may leave this layer.
            $code = $exception instanceof RuntimeException
                && preg_match('/^native_order_[a-z_]+$/D', $exception->getMessage())
                ? $exception->getMessage() : 'native_order_read_failed';
            throw new RuntimeException($code);
        }
    }

    private static function snapshot($order)
    {
        if (! is_object($order) || self::read($order, 'get_type') !== 'shop_order') {
            throw new RuntimeException('native_order_type_unsupported');
        }
        $modified = self::timestamp(self::read($order, 'get_date_modified'));
        $created = self::timestamp(self::read($order, 'get_date_created'));
        if ($created > $modified || $modified > time() + 300) {
            throw new RuntimeException('native_order_dates_invalid');
        }
        $payment = self::read($order, 'get_payment_method');
        $status = self::read($order, 'get_status');
        if ($payment !== 'cod') {
            throw new RuntimeException('native_order_prepaid_unsupported');
        }
        if (! in_array($status, ['pending', 'on-hold', 'processing', 'completed', 'cancelled', 'failed', 'refunded'], true)) {
            throw new RuntimeException('native_order_status_unsupported');
        }
        $currency = self::read($order, 'get_currency');
        if (! is_string($currency) || ! preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new RuntimeException('native_order_currency_invalid');
        }
        $items = self::read($order, 'get_items', ['line_item']);
        if (! is_array($items) || count($items) < 1 || count($items) > 500) {
            throw new RuntimeException('native_order_lines_unsupported');
        }
        $lines = [];
        foreach ($items as $item) {
            $id = self::integer(self::read($item, 'get_id'), 1);
            if (isset($lines[$id])) {
                throw new RuntimeException('native_order_duplicate_line');
            }
            $lines[$id] = [
                'id' => $id,
                // Deleted catalog objects retain their order-line identity.
                'product_id' => self::integer(self::read($item, 'get_product_id'), 0),
                'variation_id' => self::integer(self::read($item, 'get_variation_id'), 0),
                'name' => self::text(self::read($item, 'get_name'), 255, false),
                // Do not export arbitrary line metadata or today's attributes
                // as if they were the customer's historical selection.
                'variation_label' => null,
                'quantity' => self::integer(self::read($item, 'get_quantity'), 1, 1000000),
                'total' => self::money(self::read($item, 'get_total')),
                'tax_total' => self::money(self::read($item, 'get_total_tax')),
            ];
        }
        ksort($lines, SORT_NUMERIC);
        $fees = self::read($order, 'get_items', ['fee']);
        if (! is_array($fees) || count($fees) > 500) {
            throw new RuntimeException('native_order_fees_unsupported');
        }
        $fee_cents = 0;
        foreach ($fees as $fee) {
            $amount = self::money(self::read($fee, 'get_total'), true);
            $fee_cents += (int) str_replace('.', '', $amount);
        }
        // Sum exact minor units, never round away unsupported precision.
        $fee_total = ($fee_cents < 0 ? '-' : '').intdiv(abs($fee_cents), 100).'.'.str_pad((string) (abs($fee_cents) % 100), 2, '0', STR_PAD_LEFT);
        $total = self::money(self::read($order, 'get_total'));
        $refunded = self::money(self::read($order, 'get_total_refunded'));
        if ((int) str_replace('.', '', $refunded) > (int) str_replace('.', '', $total)) {
            throw new RuntimeException('native_order_refund_invalid');
        }
        $snapshot = [
            'schema_version' => 1,
            'order' => [
                'id' => self::integer(self::read($order, 'get_id'), 1),
                'number' => self::text(self::read($order, 'get_order_number', []), 100, false),
                'modified_at' => gmdate('Y-m-d\TH:i:s\Z', $modified),
                'created_at' => gmdate('Y-m-d\TH:i:s\Z', $created),
                'status' => $status,
                'currency' => $currency,
                'total' => $total,
                'shipping_total' => self::money(self::read($order, 'get_shipping_total')),
                'tax_total' => self::money(self::read($order, 'get_total_tax')),
                'fee_total' => self::money($fee_total, true),
                'discount_total' => self::money(self::read($order, 'get_discount_total')),
                'refunded_total' => $refunded,
                'payment_method' => $payment,
                // A native order linked after import is still native. A link
                // ID alone must never turn it into a Direct checkout mirror.
                'mirrored' => self::meta($order, '_baha_order_mirror_source') === 'baha_ecom_bridge'
                    || self::read($order, 'get_created_via') === 'cod-scale',
                'customer' => self::customer($order),
                'shipping' => self::shipping($order),
                'items' => array_values($lines),
            ],
        ];
        if (self::timestamp(self::read($order, 'get_date_modified')) !== $modified) {
            throw new RuntimeException('native_order_snapshot_changed');
        }
        $json = json_encode($snapshot);
        if ($json === false || strlen($json) > 524288) {
            throw new RuntimeException('native_order_payload_unsupported');
        }

        return $snapshot;
    }

    private static function customer($order)
    {
        $shipping = [];
        $has_destination = false;
        foreach (['country', 'state', 'city', 'postcode', 'address_1', 'address_2'] as $field) {
            $shipping[$field] = self::read($order, 'get_shipping_'.$field);
            $has_destination = $has_destination || trim((string) $shipping[$field]) !== '';
        }
        $prefix = $has_destination ? 'shipping' : 'billing';
        $country = $has_destination ? $shipping['country'] : self::read($order, 'get_billing_country');
        if (! is_string($country) || ! preg_match('/^[A-Z]{2}$/D', $country)) {
            // Never fill a missing foreign destination from store defaults or
            // mix a shipping country with unrelated billing geography.
            throw new RuntimeException('native_order_country_missing');
        }
        $name = trim(self::read($order, 'get_'.$prefix.'_first_name').' '.self::read($order, 'get_'.$prefix.'_last_name'));
        if ($name === '') {
            $name = trim(self::read($order, 'get_billing_first_name').' '.self::read($order, 'get_billing_last_name'));
        }
        $phone = is_callable([$order, 'get_shipping_phone']) && $has_destination
            ? self::read($order, 'get_shipping_phone') : '';
        if (trim((string) $phone) === '') {
            $phone = self::read($order, 'get_billing_phone');
        }
        $email = self::text(self::read($order, 'get_billing_email'), 254);
        if ($email !== null && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('native_order_email_invalid');
        }
        $result = ['name' => self::text($name, 255), 'phone' => self::text($phone, 60), 'email' => $email, 'country' => $country];
        foreach (['state' => 255, 'city' => 255, 'postcode' => 40, 'address_1' => 2000, 'address_2' => 2000] as $field => $length) {
            $result[$field] = self::text($has_destination ? $shipping[$field] : self::read($order, 'get_billing_'.$field), $length);
        }

        return $result;
    }

    private static function shipping($order)
    {
        $type = self::meta($order, '_cod_scale_shipping_type');
        $context = self::meta($order, '_baha_shipping_context');
        if ($type === '' && is_array($context)) {
            $type = $context['type'] ?? '';
        }
        if (! in_array($type, ['', 'home', 'desk'], true)) {
            throw new RuntimeException('native_order_shipping_mode_unsupported');
        }
        // Unknown method labels/local_pickup do not prove a COD courier desk.
        $center_id = self::meta($order, '_cod_scale_pickup_center_id');
        $center_name = self::meta($order, '_cod_scale_pickup_center_name');
        if (is_array($context)) {
            $center_id = $center_id === '' ? ($context['center_id'] ?? '') : $center_id;
            $center_name = $center_name === '' ? ($context['center_name'] ?? '') : $center_name;
        }

        return ['type' => $type === '' ? null : $type,
            'center_id' => $type === 'desk' ? self::text($center_id, 100) : null,
            'center_name' => $type === 'desk' ? self::text($center_name, 255) : null];
    }

    private static function meta($order, $key)
    {
        return self::read($order, 'get_meta', [$key, true, 'edit']);
    }

    private static function read($object, $method, $args = ['edit'])
    {
        if (! is_object($object) || ! is_callable([$object, $method])) {
            throw new RuntimeException('native_order_read_incomplete');
        }

        return call_user_func_array([$object, $method], $args);
    }

    private static function timestamp($date)
    {
        if (! is_object($date) || ! is_callable([$date, 'getTimestamp']) || $date->getTimestamp() < 0) {
            throw new RuntimeException('native_order_dates_invalid');
        }

        return $date->getTimestamp();
    }

    private static function integer($value, $minimum, $maximum = PHP_INT_MAX)
    {
        $normalized = ltrim((string) (is_scalar($value) ? $value : ''), '0');
        $normalized = $normalized === '' ? '0' : $normalized;
        $integer = filter_var($normalized, FILTER_VALIDATE_INT);
        if ((! is_int($value) && ! is_string($value) && ! is_float($value))
            || ! preg_match('/^\d+$/D', (string) $value) || $integer === false
            || $integer < $minimum || $integer > $maximum) {
            throw new RuntimeException('native_order_integer_unsupported');
        }

        return $integer;
    }

    private static function money($value, $signed = false)
    {
        if ((! is_string($value) && ! is_int($value) && ! is_float($value))
            || ! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', (string) $value, $parts)) {
            throw new RuntimeException('native_order_money_unsupported');
        }
        $fraction = $parts[3] ?? '';
        if (trim(substr($fraction, 2), '0') !== '' || (! $signed && $parts[1] === '-')) {
            throw new RuntimeException('native_order_precision_unsupported');
        }
        $whole = ltrim($parts[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        if (strlen($whole) > 8) {
            throw new RuntimeException('native_order_money_unsupported');
        }
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');
        $sign = $parts[1] === '-' && ($whole !== '0' || $fraction !== '00') ? '-' : '';

        return $sign.$whole.'.'.$fraction;
    }

    private static function text($value, $maximum, $nullable = true)
    {
        if (! is_scalar($value) && $value !== null) {
            throw new RuntimeException('native_order_text_unsupported');
        }
        $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', strip_tags((string) $value));
        if ($value === null) {
            throw new RuntimeException('native_order_text_unsupported');
        }
        $value = trim($value);
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        if ($length > $maximum || (! $nullable && $value === '')) {
            throw new RuntimeException('native_order_text_unsupported');
        }

        return $value === '' && $nullable ? null : $value;
    }
}
