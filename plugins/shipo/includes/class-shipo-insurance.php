<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shared declared-value insurance rules for checkout quotes and AWBs.
 */
class Shipo_Insurance {

    const DECLARED_VALUE_META_KEY = '_shipo_declared_value';
    const DECLARED_VALUE_SESSION_KEY = 'shipo_declared_value';
    const DEFAULT_DECLARED_VALUE = '20,00';
    const MIN_DECLARED_VALUE = 20.0;

    /**
     * Romanian Post's API slug has historically been returned with either
     * Romanian or English wording. Normalize separators/diacritics so both
     * forms are recognised without relying on the customer-facing label.
     *
     * @param string $courier_slug Courier slug from a Shipo shipping rate.
     * @return bool
     */
    public static function is_romanian_post_courier($courier_slug) {
        $normalized_slug = remove_accents((string) $courier_slug);
        $normalized_slug = strtolower($normalized_slug);
        $normalized_slug = preg_replace('/[^a-z0-9]+/', '', $normalized_slug);

        return in_array($normalized_slug, array('postaromana', 'romanianpost'), true);
    }

    /**
     * Parse a RON amount entered with either a comma or a period decimal
     * separator. Returns a canonical two-decimal string, or false.
     *
     * @param mixed $value Raw browser/session/order value.
     * @return string|false
     */
    public static function normalize_declared_value($value) {
        if (!is_scalar($value)) {
            return false;
        }

        $value = trim(wp_strip_all_tags((string) $value));

        if ('' === $value) {
            return false;
        }

        $value = str_replace(array("\xc2\xa0", ' '), '', $value);
        $comma_position = strrpos($value, ',');
        $dot_position   = strrpos($value, '.');

        if (false !== $comma_position && false !== $dot_position) {
            if ($comma_position > $dot_position) {
                // Romanian-style thousands/decimal separators: 1.234,56.
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                // International-style thousands/decimal separators: 1,234.56.
                $value = str_replace(',', '', $value);
            }
        } elseif (false !== $comma_position) {
            $value = str_replace(',', '.', $value);
        }

        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            return false;
        }

        $amount = (float) $value;
        if (!is_finite($amount)) {
            return false;
        }

        return number_format($amount, 2, '.', '');
    }

    /**
     * Return a customer-facing validation message, or an empty string when
     * the declared value is suitable for Romanian Post COD insurance.
     *
     * @param mixed $value Raw browser/session/order value.
     * @return string
     */
    public static function get_declared_value_error($value) {
        if (!is_scalar($value)) {
            return __('Declared value must be a valid monetary amount in RON.', 'shipo');
        }

        $raw_value = trim(wp_strip_all_tags((string) $value));

        if ('' === $raw_value) {
            return __('Declared value is required for Romanian Post COD deliveries.', 'shipo');
        }

        $normalized_value = self::normalize_declared_value($raw_value);
        if (false === $normalized_value) {
            return __('Declared value must be a valid monetary amount in RON.', 'shipo');
        }

        if ((float) $normalized_value < self::MIN_DECLARED_VALUE) {
            return __('Declared value must be at least 20 RON.', 'shipo');
        }

        return '';
    }

    /**
     * Read the selected Shipo courier slug from the current WC session.
     * This is used while rates are being recalculated, before an order exists.
     *
     * @return string
     */
    public static function get_selected_courier_slug() {
        if (!function_exists('WC') || !WC()->session) {
            return '';
        }

        $chosen_shipping_methods = (array) WC()->session->get('chosen_shipping_methods', array());

        foreach ($chosen_shipping_methods as $package_index => $method_id) {
            $package = WC()->session->get('shipping_for_package_' . $package_index);
            if (empty($package['rates']) || empty($package['rates'][$method_id]) || !is_a($package['rates'][$method_id], 'WC_Shipping_Rate')) {
                continue;
            }

            $meta_data = $package['rates'][$method_id]->get_meta_data();
            if (!empty($meta_data['courier_slug'])) {
                return (string) $meta_data['courier_slug'];
            }
        }

        return '';
    }

    /**
     * Determine whether the currently selected checkout rate/payment pair
     * requires a declared value.
     *
     * @param string $payment_method WooCommerce payment method id.
     * @return bool
     */
    public static function selected_checkout_requires_declared_value($payment_method) {
        return 'cod' === (string) $payment_method
            && self::is_romanian_post_courier(self::get_selected_courier_slug());
    }

    /**
     * Determine whether an already-created order requires declared-value
     * insurance. Only the selected Shipo shipping line is authoritative here.
     *
     * @param WC_Order $order WooCommerce order.
     * @param string   $payment_method Optional fallback during order creation.
     * @param bool     $allow_session_fallback Whether a pre-order session
     *                                         fallback is allowed.
     * @return bool
     */
    public static function order_requires_declared_value($order, $payment_method = '', $allow_session_fallback = true) {
        if (!is_a($order, 'WC_Order')) {
            return false;
        }

        $payment_method = $order->get_payment_method() ? $order->get_payment_method() : $payment_method;
        if ('cod' !== (string) $payment_method) {
            return false;
        }

        foreach ($order->get_shipping_methods() as $shipping_method) {
            if (strpos((string) $shipping_method->get_method_id(), 'shipo') !== 0) {
                continue;
            }

            $courier_slug = (string) $shipping_method->get_meta('courier_slug');
            if ('' !== $courier_slug) {
                return self::is_romanian_post_courier($courier_slug);
            }
        }

        // During classic order creation WC can invoke our callback before the
        // shipping item metadata is copied. The current selected rate is the
        // only safe fallback at that point. An existing order must never use
        // this request-scoped fallback when an AWB is generated later.
        if ($allow_session_fallback) {
            return self::selected_checkout_requires_declared_value($payment_method);
        }

        return false;
    }

    /**
     * Retrieve the validated value currently used for rate calculation.
     *
     * @return string|false
     */
    public static function get_session_declared_value() {
        if (!function_exists('WC') || !WC()->session) {
            return false;
        }

        $value = WC()->session->get(self::DECLARED_VALUE_SESSION_KEY, '');
        if ('' !== self::get_declared_value_error($value)) {
            return false;
        }

        return self::normalize_declared_value($value);
    }
}
