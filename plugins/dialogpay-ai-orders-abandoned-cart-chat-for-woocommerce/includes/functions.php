<?php
if (!defined('ABSPATH')) {
    exit;
}

// Explicit ordered inclusion of all plugin modules
require_once DIALOGPAY_PLUGIN_DIR . 'includes/abandoned-cart/class-dialogpay-abandoned-cart-db.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/abandoned-cart/class-dialogpay-abandoned-cart-tracker.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/abandoned-cart/class-dialogpay-api-abandoned-cart.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/auth/class-auth.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/cart/class-dialogpay-api-cart.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/cart/class-payment-methods.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/cart/checkout.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/customer/login-customer.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/products/clean-product-transit.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/products/class-products.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/order/class-order.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/end-points/api-end-points.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/end-points/rewrite-rules.php';
require_once DIALOGPAY_PLUGIN_DIR . 'includes/webhooks/class-dialogpay-webhooks.php';

/* Initialize the End-Points & rewrite rules Class */
if (class_exists('Dialogpay_API')) {
    try {
        new Dialogpay_API();
    } catch (Throwable $e) {
        error_log('Error initializing Dialogpay_API: ' . $e->getMessage());
    }
}

if (class_exists('Dialogpay_Webhooks')) {
    try {
        new Dialogpay_Webhooks();
    } catch (Throwable $e) {
        error_log('Error initializing Dialogpay_Webhooks: ' . $e->getMessage());
    }
}

if (class_exists('Dialogpay_Abandoned_Cart_Tracker')) {
    try {
        if (class_exists('Dialogpay_Abandoned_Cart_DB')) {
            Dialogpay_Abandoned_Cart_DB::maybe_create_table();
        }
        new Dialogpay_Abandoned_Cart_Tracker();
    } catch (Throwable $e) {
        error_log('Error initializing Dialogpay_Abandoned_Cart_Tracker: ' . $e->getMessage());
    }
}

/**
 * Map custom order statuses to standard WooCommerce order statuses.
 * Standard WooCommerce statuses: pending, processing, on-hold, completed, cancelled, refunded, failed
 */
if (!function_exists('dialogpay_get_mapped_status')) {
    function dialogpay_get_mapped_status($status)
    {
        // Strip wc- prefix if present
        $status = str_replace('wc-', '', strtolower($status));

        $standard_statuses = ['pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed'];

        if (in_array($status, $standard_statuses, true)) {
            return $status;
        }

        // Map custom delivery/fulfillment statuses to completed
        if (preg_match('/(deliver|fulfil|done|complete)/i', $status)) {
            return 'completed';
        }

        // Map custom shipping/logistics statuses (like tcs-express, shipped, dispatched, transit) to processing
        if (preg_match('/(ship|tcs|leopard|courier|dispatch|transit|send)/i', $status)) {
            return 'processing';
        }

        // Default fallback for any other custom status
        return 'processing';
    }
}

/**
 * Generate tracking URL for a specific courier and tracking number.
 */
if (!function_exists('dialogpay_get_tracking_url')) {
    function dialogpay_get_tracking_url($courier, $tracking_number)
    {
        $courier = strtolower(trim($courier));
        $tracking_number = trim((string) $tracking_number);

        if (empty($courier) || empty($tracking_number)) {
            return '';
        }

        $couriers = [
            'tcs-express' => 'https://www.tcsexpress.com/track/tracking-number-here',
            'tcs' => 'https://www.tcsexpress.com/track/tracking-number-here',
            'fedex' => 'https://www.fedex.com/fedextrack/?tracknumbers=tracking-number-here',
            'ups' => 'https://www.ups.com/track?tracknum=tracking-number-here',
            'dhl' => 'https://www.dhl.com/en/express/tracking.html?AWB=tracking-number-here',
            'leopard' => 'https://www.leopardsc.com/track?tracking_number=tracking-number-here',
            'leopards' => 'https://www.leopardsc.com/track?tracking_number=tracking-number-here',
        ];

        if (isset($couriers[$courier])) {
            $url = $couriers[$courier];
            if (strpos($url, 'tracking-number-here') !== false) {
                return str_replace('tracking-number-here', rawurlencode($tracking_number), $url);
            }
            return $url . rawurlencode($tracking_number);
        }

        return '';
    }
}

/**
 * Automatically detect courier and tracking number from tracking info keys and populate tracking_url.
 */
if (!function_exists('dialogpay_populate_tracking_url')) {
    function dialogpay_populate_tracking_url(&$tracking_info)
    {
        if (!is_array($tracking_info)) {
            return;
        }

        // If tracking_url is already validly populated, do nothing
        if (!empty($tracking_info['tracking_url']) && filter_var($tracking_info['tracking_url'], FILTER_VALIDATE_URL)) {
            return;
        }

        $courier = '';
        $tracking_number = '';

        // Check if there is an explicit provider/courier/carrier defined
        if (!empty($tracking_info['tracking_provider'])) {
            $courier = $tracking_info['tracking_provider'];
        } elseif (!empty($tracking_info['courier'])) {
            $courier = $tracking_info['courier'];
        } elseif (!empty($tracking_info['carrier'])) {
            $courier = $tracking_info['carrier'];
        }

        // Check if there is an explicit tracking number
        if (!empty($tracking_info['tracking_number'])) {
            $tracking_number = $tracking_info['tracking_number'];
        }

        // Scan all keys if either is missing
        if (empty($courier) || empty($tracking_number)) {
            foreach ($tracking_info as $key => $val) {
                $key_lower = strtolower($key);
                $val_str = trim((string) $val);

                if (empty($val_str) || filter_var($val_str, FILTER_VALIDATE_URL)) {
                    continue;
                }

                // Detect courier from the key name
                $detected_courier = '';
                if (strpos($key_lower, 'tcs') !== false) {
                    $detected_courier = 'tcs-express';
                } elseif (strpos($key_lower, 'fedex') !== false) {
                    $detected_courier = 'fedex';
                } elseif (strpos($key_lower, 'ups') !== false) {
                    $detected_courier = 'ups';
                } elseif (strpos($key_lower, 'dhl') !== false) {
                    $detected_courier = 'dhl';
                } elseif (strpos($key_lower, 'leopard') !== false) {
                    $detected_courier = 'leopard';
                }

                if (!empty($detected_courier)) {
                    if (empty($courier)) {
                        $courier = $detected_courier;
                    }

                    // Look for key names representing consignment/tracking numbers
                    if (
                        strpos($key_lower, 'cn') !== false ||
                        strpos($key_lower, 'number') !== false ||
                        strpos($key_lower, 'no') !== false ||
                        strpos($key_lower, 'code') !== false ||
                        strpos($key_lower, 'consignment') !== false ||
                        strpos($key_lower, 'tracking') !== false
                    ) {
                        // Ignore account and id fields for tracking numbers unless nothing else found
                        if (strpos($key_lower, 'account') === false && strpos($key_lower, 'id') === false) {
                            $tracking_number = $val_str;
                        }
                    }
                }
            }
        }

        // If we successfully found a courier and tracking number, generate the URL
        if (!empty($courier) && !empty($tracking_number)) {
            $generated_url = dialogpay_get_tracking_url($courier, $tracking_number);
            if (!empty($generated_url)) {
                $tracking_info['tracking_url'] = $generated_url;
            }
        }
    }
}

/**
 * Format phone number with country calling code.
 */
if (!function_exists('dialogpay_format_phone_with_country_code')) {
    function dialogpay_format_phone_with_country_code($phone, $country_code = '')
    {
        $phone = trim((string) $phone);
        if (empty($phone)) {
            return '';
        }

        // Remove any non-numeric characters except '+'
        $phone = preg_replace('/[^\d+]/', '', $phone);

        // If it starts with '00', convert to '+'
        if (strpos($phone, '00') === 0) {
            $phone = '+' . substr($phone, 2);
        }

        // If it already has a + sign, assume it has a country code
        if (strpos($phone, '+') === 0) {
            return $phone;
        }

        if (empty($country_code) && function_exists('WC')) {
            $country_code = WC()->countries->get_base_country();
        }

        if (!empty($country_code) && function_exists('WC')) {
            $calling_code = WC()->countries->get_country_calling_code($country_code);
            $calling_code = is_array($calling_code) ? $calling_code[0] : $calling_code;

            if ($calling_code) {
                // If the phone starts with 0, replace it with the calling code
                if (strpos($phone, '0') === 0) {
                    return $calling_code . substr($phone, 1);
                }
                // Or just prepend if it doesn't start with 0
                return $calling_code . $phone;
            }
        }

        return $phone;
    }
}

/**
 * Extract shipment tracking information from a WooCommerce order.
 *
 * Checks for data added by the Advanced Shipment Tracking (AST) plugin first,
 * then falls back to scanning all order meta for keys that look like tracking
 * fields (tracking, tcs, carrier, cn_number, consignment, courier).
 *
 * This function replaces the identical block that was previously copy-pasted in
 * checkout.php, class-order.php, and class-dialogpay-webhooks.php.
 *
 * @param  WC_Order $order The order to inspect.
 * @return array           Associative array of tracking data (may be empty).
 */
if (!function_exists('dialogpay_extract_tracking_info')) {
    function dialogpay_extract_tracking_info(WC_Order $order): array
    {
        $tracking_info = [];
        $metadata      = $order->get_meta_data();

        // 1. Check for AST (Advanced Shipment Tracking) plugin data first.
        $ast_items = $order->get_meta('_wc_shipment_tracking_items');
        if (!empty($ast_items) && is_array($ast_items)) {
            foreach ($ast_items as $item) {
                if (isset($item['tracking_number'])) {
                    $tracking_info['tracking_number'] = $item['tracking_number'];
                }
                if (isset($item['tracking_provider'])) {
                    $tracking_info['tracking_provider'] = $item['tracking_provider'];
                }
                if (isset($item['formatted_tracking_link'])) {
                    $tracking_info['tracking_url'] = $item['formatted_tracking_link'];
                }
            }
        }

        // 2. Scan all order meta for keys related to tracking.
        foreach ($metadata as $meta) {
            $key = $meta->key;
            $val = $meta->value;

            if (empty($val) || is_array($val) || is_object($val)) {
                continue;
            }

            if (
                stripos($key, 'tracking')    !== false ||
                stripos($key, 'tcs')         !== false ||
                stripos($key, 'carrier')     !== false ||
                stripos($key, 'cn_number')   !== false ||
                stripos($key, 'consignment') !== false ||
                stripos($key, 'courier')     !== false
            ) {
                if (filter_var($val, FILTER_VALIDATE_URL)) {
                    $tracking_info['tracking_url'] = $val;
                } else {
                    $tracking_info[$key] = $val;
                }
            }
        }

        // 3. Auto-generate tracking URL from detected courier + tracking number.
        if (function_exists('dialogpay_populate_tracking_url')) {
            dialogpay_populate_tracking_url($tracking_info);
        }

        return $tracking_info;
    }
}
