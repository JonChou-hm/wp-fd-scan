<?php

namespace EAEE\Services;

if (!defined('ABSPATH')) exit;

class OrderCategories
{
    public static function init(): void
    {
        add_action('woocommerce_checkout_create_order_line_item', [self::class, 'attachCategoriesToLineItem'], 10, 4);
        add_filter('woocommerce_hidden_order_itemmeta', [self::class, 'hideTechnicalItemMeta']);
    }

    public static function hideTechnicalItemMeta(array $hidden): array
    {
        $hidden[] = '_eaee_categories';
        return array_values(array_unique($hidden));
    }

    public static function attachCategoriesToLineItem($item, $cart_item_key, $values, $order): void
    {
        try {
            if (!is_object($item) || !is_a($item, \WC_Order_Item_Product::class)) {
                return;
            }

            if (!method_exists($item, 'get_product_id') || !method_exists($item, 'add_meta_data')) {
                return;
            }

            $product_id = (int) $item->get_product_id();
            if ($product_id <= 0) {
                return;
            }

            if (!taxonomy_exists('product_cat')) {
                return;
            }

            $terms = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'all']);
            if (is_wp_error($terms) || empty($terms) || !is_array($terms)) {
                return;
            }

            $categories = [];

            foreach ($terms as $term) {
                if (!is_object($term) || !isset($term->term_id, $term->name)) {
                    continue;
                }

                $term_id = (int) $term->term_id;
                $term_name = sanitize_text_field((string) $term->name);

                if ($term_id <= 0 || $term_name === '') {
                    continue;
                }

                $categories[] = [
                    'id'   => $term_id,
                    'name' => $term_name,
                ];
            }

            if (empty($categories)) {
                return;
            }

            $json = wp_json_encode($categories, JSON_UNESCAPED_UNICODE);
            if (!is_string($json) || $json === '') {
                return;
            }

            // Teknik veri API için saklanır; admin sipariş item meta görünümünde gizlenir.
            $item->add_meta_data('_eaee_categories', $json, true);
        } catch (\Throwable $e) {
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->warning(
                    'EAEE OrderCategories attach skipped: ' . $e->getMessage(),
                    ['source' => 'eaee-order-categories']
                );
            }
        }
    }
}
