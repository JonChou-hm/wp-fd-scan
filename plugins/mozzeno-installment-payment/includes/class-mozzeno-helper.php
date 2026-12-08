<?php
/**
 * Mozzeno Helper Class
 * Centralized helper functions and constants
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Helper {
    
    /**
     * Default minimum amount for Mozzeno financing (used as fallback)
     */
    const DEFAULT_MIN_AMOUNT = 1250.00;
    
    /**
     * Default maximum amount for Mozzeno financing (used as fallback)
     */
    const DEFAULT_MAX_AMOUNT = 50000.00;
    
    /**
     * Check if amount is eligible for Mozzeno financing
     *
     * @param float $amount
     * @return bool
     */
    public static function is_amount_eligible($amount) {
        return $amount >= self::get_min_amount() && $amount <= self::get_max_amount();
    }
    
    /**
     * Get minimum amount from settings
     *
     * @return float
     */
    public static function get_min_amount() {
        $min_amount = get_option('mozzeno_min_amount', self::DEFAULT_MIN_AMOUNT);
        return floatval($min_amount);
    }
    
    /**
     * Get maximum amount from settings
     *
     * @return float
     */
    public static function get_max_amount() {
        $max_amount = get_option('mozzeno_max_amount', self::DEFAULT_MAX_AMOUNT);
        return floatval($max_amount);
    }
    
    /**
     * Check if Mozzeno is enabled
     *
     * @return bool
     */
    public static function is_enabled() {
        return get_option('mozzeno_payment_method_enabled', '1') === '1';
    }
    
    /**
     * Get Branch ID
     *
     * @return string
     */
    public static function get_branch_id() {
        return get_option('mozzeno_branch_id', '');
    }
    
    /**
     * Check if in test mode
     *
     * @return bool
     */
    public static function is_test_mode() {
        return get_option('mozzeno_live_mode', '0') !== '1';
    }
    
    /**
     * Get language code
     *
     * @return string
     */
    public static function get_language() {
        $locale = get_locale();
        $lang = substr($locale, 0, 2);
        return in_array($lang, array('fr', 'nl', 'en')) ? $lang : 'fr';
    }
    
    /**
     * Check if product is eligible (not in excluded categories)
     *
     * @param WC_Product $product
     * @return bool
     */
    public static function is_product_eligible($product) {
        $excluded_categories = get_option('mozzeno_excluded_categories', '');
        
        if (empty($excluded_categories)) {
            return true;
        }
        
        $excluded_ids = array_map('absint', explode(',', $excluded_categories));
        $excluded_ids = array_filter($excluded_ids);
        
        if (empty($excluded_ids)) {
            return true;
        }
        
        $product_id = $product->get_id();
        $product_categories = wp_get_post_terms($product_id, 'product_cat', array('fields' => 'ids'));
        
        foreach ($excluded_ids as $excluded_id) {
            if (in_array($excluded_id, $product_categories)) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Check if cart is eligible (no excluded categories)
     *
     * @return bool
     */
    public static function is_cart_eligible() {
        $excluded_categories = get_option('mozzeno_excluded_categories', '');
        
        if (empty($excluded_categories)) {
            return true;
        }
        
        $excluded_ids = array_map('absint', explode(',', $excluded_categories));
        $excluded_ids = array_filter($excluded_ids);
        
        if (empty($excluded_ids)) {
            return true;
        }
        
        if (!WC()->cart) {
            return true;
        }
        
        // Check each cart item
        foreach (WC()->cart->get_cart() as $cart_item) {
            $product_id = $cart_item['product_id'];
            $product_categories = wp_get_post_terms($product_id, 'product_cat', array('fields' => 'ids'));
            
            // Check if product is in an excluded category
            foreach ($excluded_ids as $excluded_id) {
                if (in_array($excluded_id, $product_categories)) {
                    return false;
                }
            }
        }
        
        return true;
    }
    
    /**
     * Check if country is eligible
     *
     * @return bool
     */
    public static function is_country_eligible() {
        $allowed_countries = get_option('mozzeno_allowed_countries', '');
        
        if (empty($allowed_countries)) {
            return true;
        }
        
        $allowed_codes = array_map('trim', explode(',', strtoupper($allowed_countries)));
        $allowed_codes = array_filter($allowed_codes);
        
        if (empty($allowed_codes)) {
            return true;
        }
        
        // Get customer country
        $customer_country = '';
        if (WC()->customer) {
            $customer_country = WC()->customer->get_billing_country();
            if (empty($customer_country)) {
                $customer_country = WC()->customer->get_shipping_country();
            }
        }
        
        return in_array(strtoupper($customer_country), $allowed_codes);
    }
    
    /**
     * Format amount for display
     *
     * @param float $amount
     * @return string
     */
    public static function format_amount($amount) {
        return number_format((float)$amount, 2, '.', '');
    }

    /**
     * Internal order note: structured layout (matches webhook style). WC adds its own status-change line.
     *
     * @param WC_Order $order
     * @param string   $detail_code   Shown monospace-style (e.g. loan.preapproved or checkout.initiated).
     * @param string   $status_slug   Without wc- prefix.
     * @param string   $detail_label  Translatable column title (e.g. Webhook event, Source).
     */
    public static function add_structured_mozzeno_order_note($order, $detail_code, $status_slug, $detail_label) {
        if (!$order instanceof WC_Order) {
            return;
        }

        $status_label = wc_get_order_status_name($status_slug);
        $note         = sprintf(
            '<p class="mozzeno-order-note-title"><strong>%1$s</strong></p>'
            . '<div class="mozzeno-order-note-sep" aria-hidden="true"></div>'
            . '<p class="mozzeno-order-note-line"><span class="mozzeno-order-note-bullet" aria-hidden="true">&#8211;</span> <strong>%2$s</strong> <span class="mozzeno-order-note-code">%3$s</span></p>'
            . '<p class="mozzeno-order-note-line"><span class="mozzeno-order-note-bullet" aria-hidden="true">&#8211;</span> <strong>%4$s</strong> <strong class="mozzeno-order-note-status">%5$s</strong></p>',
            esc_html__('mozzeno', 'mozzeno-installment-payment'),
            esc_html($detail_label),
            esc_html($detail_code),
            esc_html__('Order status label', 'mozzeno-installment-payment'),
            esc_html($status_label ?: $status_slug)
        );

        $order->add_order_note($note);
    }
}
