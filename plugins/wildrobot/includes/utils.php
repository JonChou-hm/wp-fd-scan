<?php

/**
 * Utility functions for Wildrobot plugin
 *
 * @link       https://wildrobot.no
 * @since      1.0.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Utility class for Wildrobot plugin
 *
 * This class contains various utility methods used throughout the plugin.
 *
 * @since      1.0.0
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Utils
{

    public static function get_pickup_point_identifier_from_session($package_index = null)
    {
        if (!WC()->session) {
            return null;
        }

        // Per-package lookup
        if ($package_index !== null) {
            $pickup_points = WC()->session->get('wildrobot_pickup_points', []);
            if (is_array($pickup_points) && isset($pickup_points[$package_index]['id'])) {
                return $pickup_points[$package_index]['id'];
            }
        }

        // Fallback to legacy flat key
        $wildrobot_pickup_point_id = WC()->session->get('wildrobot_pickup_point_id', null);
        if (!empty($wildrobot_pickup_point_id)) {
            return $wildrobot_pickup_point_id;
        }
        return null;
    }
}

/**
 * Cart utility class for Wildrobot plugin
 *
 * This class contains cart-related utility methods used throughout the plugin.
 *
 * @since      1.0.0
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Cart_Utils
{

    /**
     * The "Default package weight" setting converted to the shop's weight unit.
     *
     * The setting is entered in kg; product weights are stored in the unit
     * WooCommerce is configured with, so the two are only comparable after
     * conversion.
     *
     * @return float Weight per weightless item, 0 when no default is set.
     */
    public static function get_default_item_weight()
    {
        $default = wildrobot_get_option('default_package_weight', '');
        if ($default === '' || !is_numeric($default) || floatval($default) <= 0) {
            return 0.0;
        }

        $unit = get_option('woocommerce_weight_unit', 'kg');
        return round((float) wc_get_weight(floatval($default), $unit, 'kg'), 3);
    }

    /**
     * Weight of one line, applying the default package weight to products
     * without a weight.
     *
     * @param WC_Product|null $product  The product (or variation).
     * @param int|float       $quantity Line quantity.
     * @return float Line weight in the shop's weight unit.
     */
    public static function get_line_weight($product, $quantity)
    {
        if (!$product) {
            return 0.0;
        }

        $unit_weight = (float) $product->get_weight();
        if ($unit_weight <= 0) {
            $unit_weight = self::get_default_item_weight();
        }

        return $unit_weight * (float) $quantity;
    }

    /**
     * Calculate total weight from a shipping package's contents.
     *
     * Items without a product weight count as the default package weight
     * (0 when that setting is empty).
     *
     * @param array $package WooCommerce shipping package.
     * @return float Weight rounded to 3 decimals.
     */
    public static function get_package_weight($package)
    {
        $weight = 0;
        foreach ($package['contents'] as $item) {
            $weight += self::get_line_weight($item['data'] ?? null, $item['quantity']);
        }
        return round($weight, 3, PHP_ROUND_HALF_DOWN);
    }

    /**
     * Names of the products in a shipping package that have no weight.
     *
     * @param array $package WooCommerce shipping package.
     * @return string[] Product names, empty when every item has a weight.
     */
    public static function get_weightless_product_names($package)
    {
        $names = [];
        foreach ($package['contents'] as $item) {
            $product = $item['data'] ?? null;
            if ($product && (float) $product->get_weight() <= 0) {
                $names[] = $product->get_name();
            }
        }
        return array_values(array_unique($names));
    }

    /**
     * Calculate total weight from an order's line items.
     *
     * Items without a product weight count as the default package weight
     * (0 when that setting is empty), the same way checkout weighs the cart.
     *
     * @param WC_Order $order The order.
     * @return float Weight rounded to 3 decimals.
     */
    public static function get_order_weight($order)
    {
        $weight = 0;
        foreach ($order->get_items() as $item) {
            $weight += self::get_line_weight($item->get_product(), $item->get_quantity());
        }
        return round($weight, 3, PHP_ROUND_HALF_DOWN);
    }

    /**
     * Calculate subtotal from a shipping package's contents.
     *
     * @param array $package WooCommerce shipping package.
     * @return float Subtotal.
     */
    public static function get_package_subtotal($package)
    {
        $subtotal = 0;
        foreach ($package['contents'] as $item) {
            $subtotal += (float) ($item['line_subtotal'] ?? 0);
        }
        return $subtotal;
    }
}
