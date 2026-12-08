<?php
/** Shared WooCommerce catalog normalization for manual and background sync. */
if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Woo_Catalog
{
    public function normalize($product)
    {
        $product_id = $product->get_id();
        $variants = [];

        if ($product->is_type('variable')) {
            foreach ($product->get_children() as $index => $variation_id) {
                $variation = wc_get_product($variation_id);

                if ($variation) {
                    $variants[] = $this->normalize_woo_variation($variation, $product_id, $index);
                } else {
                    // Missing reads are not proof that a variation was deleted.
                    throw new RuntimeException('woocommerce_variant_read_incomplete');
                }
            }
        }

        return [
            'external_product' => [
                'id' => (string) $product_id,
                'key' => $product->get_slug(),
                'parent_id' => null,
                'updated_at' => $product->get_date_modified() ? $product->get_date_modified()->date(DATE_ATOM) : null,
            ],
            'product' => [
                'name' => $product->get_name(),
                'slug' => $product->get_slug(),
                'sku' => $product->get_sku(),
                'type' => $this->normalize_product_type($product->get_type()),
                'status' => $product->get_status(),
                'short_description' => wp_strip_all_tags($product->get_short_description()),
                'description' => wp_strip_all_tags($product->get_description()),
                'image_url' => $this->product_image_url($product),
                'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'DZD',
                'price' => $this->numeric_or_null($product->get_price()),
                'compare_at_price' => $this->numeric_or_null($product->get_regular_price()),
                'stock_status' => $this->normalize_stock_status($product->get_stock_status()),
                'stock_quantity' => $product->managing_stock() ? $product->get_stock_quantity() : null,
                'is_visible' => $product->is_visible(),
                'attributes' => $this->product_attributes($product),
                'metadata' => [
                    'woocommerce_type' => $product->get_type(),
                    'permalink' => get_permalink($product_id),
                ],
            ],
            'variants' => $variants,
            'sync' => [
                'archive_missing_variants' => true,
            ],
        ];
    }

    private function normalize_woo_variation($variation, $parent_id, $index)
    {
        return [
            'external_variant' => [
                'id' => (string) $variation->get_id(),
                'key' => $variation->get_sku(),
                'parent_id' => (string) $parent_id,
                'updated_at' => $variation->get_date_modified() ? $variation->get_date_modified()->date(DATE_ATOM) : null,
            ],
            'name' => $variation->get_name(),
            'sku' => $variation->get_sku(),
            'status' => $variation->get_status(),
            'options' => $this->variation_options($variation),
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'DZD',
            'price' => $this->numeric_or_null($variation->get_price()),
            'compare_at_price' => $this->numeric_or_null($variation->get_regular_price()),
            'stock_status' => $this->normalize_stock_status($variation->get_stock_status()),
            'stock_quantity' => $variation->managing_stock() ? $variation->get_stock_quantity() : null,
            'image_url' => $this->product_image_url($variation),
            'sort_order' => $index,
            'is_visible' => true,
            'metadata' => [
                'woocommerce_parent_id' => $parent_id,
            ],
        ];
    }

    private function product_attributes($product)
    {
        $attributes = [];

        foreach ($product->get_attributes() as $attribute) {
            $name = method_exists($attribute, 'get_name') ? $attribute->get_name() : '';

            if ($name === '') {
                continue;
            }

            $label = function_exists('wc_attribute_label') ? wc_attribute_label($name) : $name;

            if (method_exists($attribute, 'is_taxonomy') && $attribute->is_taxonomy()) {
                $attributes[$label] = wc_get_product_terms($product->get_id(), $name, ['fields' => 'names']);
            } elseif (method_exists($attribute, 'get_options')) {
                $attributes[$label] = $attribute->get_options();
            }
        }

        return $attributes;
    }

    private function variation_options($variation)
    {
        $options = [];

        foreach ($variation->get_attributes() as $name => $value) {
            $label = function_exists('wc_attribute_label') ? wc_attribute_label(str_replace('attribute_', '', $name)) : $name;
            $options[$label] = $value;
        }

        return $options;
    }

    private function product_image_url($product)
    {
        $image_id = $product->get_image_id();

        if (! $image_id) {
            return null;
        }

        $url = wp_get_attachment_image_url($image_id, 'full');

        return $url ?: null;
    }

    private function normalize_product_type($type)
    {
        if (in_array($type, ['simple', 'variable', 'bundle'], true)) {
            return $type;
        }

        return 'custom';
    }

    private function normalize_stock_status($status)
    {
        if ($status === 'instock') {
            return 'in_stock';
        }

        if ($status === 'outofstock') {
            return 'out_of_stock';
        }

        if ($status === 'onbackorder') {
            return 'on_backorder';
        }

        return 'unknown';
    }

    private function numeric_or_null($value)
    {
        if ($value === '' || $value === null) {
            return null;
        }

        return (float) $value;
    }

    public function persist_mappings($mappings)
    {
        if (! is_array($mappings) || $mappings === []) {
            return;
        }

        $stored = get_option('baha_ecom_product_mappings', []);
        $stored = is_array($stored) ? $stored : [];

        foreach ($mappings as $mapping) {
            if (! is_array($mapping)) {
                continue;
            }

            $baha_product_id = absint($mapping['baha_product_id'] ?? 0);
            $external_product_id = absint($mapping['external_product_id'] ?? 0);

            if ($baha_product_id <= 0 || $external_product_id <= 0) {
                continue;
            }

            $variant_mappings = [];

            foreach (($mapping['variants'] ?? []) as $variant_mapping) {
                $baha_variant_id = absint($variant_mapping['baha_product_variant_id'] ?? 0);
                $external_variant_id = absint($variant_mapping['external_variant_id'] ?? 0);

                if ($baha_variant_id > 0 && $external_variant_id > 0) {
                    $variant_mappings[(string) $baha_variant_id] = $external_variant_id;
                }
            }

            $stored[(string) $baha_product_id] = [
                'external_product_id' => $external_product_id,
                'variants' => $variant_mappings,
                'updated_at' => gmdate('c'),
            ];
        }

        update_option('baha_ecom_product_mappings', $stored, false);
    }
}

