<?php

namespace EAEE\Services;

if (!defined('ABSPATH')) exit;

class OrderWeightService
{
    public static function init(): void
    {
        add_action('woocommerce_checkout_order_processed', [self::class, 'handleClassicCheckout'], 99, 1);
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'handleBlockCheckout'], 99, 1);
    }

    public static function handleClassicCheckout($order_id): void
    {
        self::storeOrderTotalWeight($order_id);
    }

    public static function handleBlockCheckout(\WC_Order $order): void
    {
        self::storeOrderTotalWeight($order->get_id());
    }

    public static function storeOrderTotalWeight($order_id): void
    {
        try {
            if (get_option('eaee_reflect_weight_data', 'no') !== 'yes') {
                return;
            }
            $order = wc_get_order($order_id);
            if (!$order instanceof \WC_Order) return;

            if ($order->get_meta('_eaee_total_weight_kg', true)) return;

            $totalKg = 0.0;
            $items = $order->get_items();

            if (empty($items)) return;

            foreach ($items as $item) {
                $qty = (float) $item->get_quantity();
                if ($qty <= 0) continue;

                $product_id = $item->get_variation_id() > 0 ? $item->get_variation_id() : $item->get_product_id();

                $product = wc_get_product($product_id);
                if (!$product) continue;
                $weight = (float) $product->get_weight();

                if ($weight > 0) {
                    $fromUnit = get_option('woocommerce_weight_unit', 'kg');
                    if (function_exists('wc_get_weight')) {
                        $weightKg = (float) wc_get_weight($weight, 'kg', $fromUnit);
                    } else {
                        $weightKg = $weight;
                    }
                    $totalKg += ($weightKg * $qty);
                }
            }

            if ($totalKg > 0) {
                $totalKgStr = (string) wc_format_decimal($totalKg, 3);
                $totalGr = (int) round($totalKg * 1000);

                $order->update_meta_data('_eaee_total_weight_kg', $totalKgStr);
                $order->update_meta_data('_eaee_total_weight_g', $totalGr);
                $order->save();
            }
        } catch (\Throwable $e) {
            error_log('Eafatura Weight Error: ' . $e->getMessage());
        }
    }
}
