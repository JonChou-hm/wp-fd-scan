<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Rest {
    /** @var Settings */
    private $settings;

    public function __construct(Settings $settings) {
        $this->settings = $settings;
    }

    public function register_routes(): void {
        register_rest_route('pbggl/v1', '/product/(?P<id>\\d+)', [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'callback' => [$this, 'get_product'],
            'args' => [
                'id' => [
                    'validate_callback' => function($param){ return is_numeric($param) && (int)$param > 0; },
                ],
            ],
        ]);
        register_rest_route('pbggl/v1', '/products', [
            'methods' => 'POST',
            'permission_callback' => '__return_true',
            'callback' => [$this, 'get_products'],
        ]);
    }

    public function get_product(\WP_REST_Request $request) {
        if (!class_exists('WooCommerce') || !function_exists('wc_get_product')) {
            return new \WP_REST_Response(['error' => 'WooCommerce not active'], 400);
        }

        $id = absint($request['id']);
        $product = wc_get_product($id);
        if (!$product instanceof \WC_Product) {
            return new \WP_REST_Response(['error' => 'Product not found'], 404);
        }
        if (!$this->is_public_product($product)) {
            return new \WP_REST_Response(['error' => 'Product not found'], 404);
        }

        $data = $this->map_product_to_item($product);
        return new \WP_REST_Response($data, 200);
    }

    public function get_products(\WP_REST_Request $request) {
        if (!class_exists('WooCommerce') || !function_exists('wc_get_product')) {
            return new \WP_REST_Response(['error' => 'WooCommerce not active'], 400);
        }
        $ids = $request->get_param('ids');
        if (!is_array($ids)) {
            return new \WP_REST_Response(['error' => 'ids must be an array'], 400);
        }
        $ids = array_slice(array_values(array_unique(array_filter(array_map('absint', $ids)))), 0, 50);
        $items = [];
        foreach ($ids as $id) {
            $product = wc_get_product($id);
            if (!$product instanceof \WC_Product || !$this->is_public_product($product)) {
                continue;
            }
            $items[(string)$id] = $this->map_product_to_item($product);
        }
        return new \WP_REST_Response(['items' => $items], 200);
    }

    private function is_public_product(\WC_Product $product): bool {
        if (method_exists($product, 'get_status') && $product->get_status() !== 'publish') {
            return false;
        }

        if ($product->is_type('variation')) {
            $parent = wc_get_product($product->get_parent_id());
            return $parent instanceof \WC_Product && $this->is_public_product($parent);
        }

        $visibility = method_exists($product, 'get_catalog_visibility') ? (string)$product->get_catalog_visibility() : 'visible';
        return in_array($visibility, ['visible', 'catalog', 'search'], true);
    }

    private function map_product_to_item(\WC_Product $product): array {
        $id = (int)$product->get_id();
        $parent_id = $product->is_type('variation') ? $product->get_parent_id() : 0;
        $context_id = $this->get_taxonomy_context_product_id($product);

        $brand = $this->get_brand_for_product($context_id);

        $cats = wc_get_product_category_list($context_id, ' > ', '', '');
        $price = (float) wc_get_price_to_display($product);

        $item = [
            'item_id' => (string)$id,
            'item_name' => $product->get_name(),
            'price' => $price,
            'currency' => $this->get_currency(),
        ];

        if ($parent_id) {
            $item['item_group_id'] = (string)$parent_id;
        }
        if ($brand) {
            $item['item_brand'] = $brand;
        }
        if ($cats) {
            $levels = array_map('trim', explode('>', wp_strip_all_tags($cats)));
            foreach ($levels as $i => $lvl) {
                if ($i === 0) $item['item_category'] = $lvl;
                if ($i === 1) $item['item_category2'] = $lvl;
                if ($i === 2) $item['item_category3'] = $lvl;
                if ($i === 3) $item['item_category4'] = $lvl;
                if ($i === 4) $item['item_category5'] = $lvl;
            }
        }

        if ($product->is_type('variation')) {
            $attrs = $product->get_attributes();
            $variant_parts = [];
            foreach ($attrs as $k => $v) {
                if (!is_scalar($v)) {
                    continue;
                }
                $variant_parts[] = $this->format_attribute_value((string)$k, (string)$v);
            }
            $item['item_variant'] = trim(implode(' / ', array_filter($variant_parts)));
        }

        $sku = $product->get_sku();
        if (!$sku && $parent_id) {
            $parent = wc_get_product((int)$parent_id);
            if ($parent instanceof \WC_Product) {
                $sku = $parent->get_sku();
            }
        }
        if ($sku) {
            $item['item_sku'] = $sku;
        }

        return $item;
    }

    private function get_taxonomy_context_product_id(\WC_Product $product): int {
        if ($product->is_type('variation')) {
            $parent_id = (int)$product->get_parent_id();
            if ($parent_id > 0) {
                return $parent_id;
            }
        }
        return (int)$product->get_id();
    }

    private function format_attribute_value(string $attribute, string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $taxonomy = $attribute;
        if (strpos($taxonomy, 'attribute_') === 0) {
            $taxonomy = substr($taxonomy, 10);
        }
        if (strpos($taxonomy, 'pa_') !== 0 && taxonomy_exists('pa_' . $taxonomy)) {
            $taxonomy = 'pa_' . $taxonomy;
        }

        if (taxonomy_exists($taxonomy)) {
            $term = get_term_by('slug', $value, $taxonomy);
            if ($term && !is_wp_error($term)) {
                return (string)$term->name;
            }
        }

        return $value;
    }

    private function get_currency(): string {
        $override = trim((string)$this->settings->get('currency', ''));
        if ($override) {
            return $override;
        }
        return function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'EUR';
    }

    private function get_brand_for_product(int $product_id): string {
        $source = (string)$this->settings->get('brand_source', 'taxonomy');
        if ($source === 'meta') {
            $key = trim((string)$this->settings->get('brand_meta_key', ''));
            if ($key !== '') {
                $val = get_post_meta($product_id, $key, true);
                if (is_string($val) && $val !== '') {
                    return $val;
                }
                if (is_array($val) && !empty($val)) {
                    $first = reset($val);
                    if (is_string($first)) {
                        return $first;
                    }
                }
            }
            return '';
        }

        $taxonomy = trim((string)$this->settings->get('brand_taxonomy', 'product_brand'));
        if ($taxonomy === '' || !taxonomy_exists($taxonomy)) {
            return '';
        }
        $terms = get_the_terms($product_id, $taxonomy);
        if (is_array($terms) && !empty($terms)) {
            return (string) $terms[0]->name;
        }
        return '';
    }
}

