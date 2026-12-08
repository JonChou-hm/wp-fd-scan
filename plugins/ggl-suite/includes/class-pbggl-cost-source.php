<?php
namespace PBGGL;

defined('ABSPATH') || exit;

/**
 * Free cost-source integration. Cost consumption is public; profit/POAS
 * calculations remain in premium modules.
 */
final class Cost_Source {
    private const GGL_META = '_pbggl_cost';

    private $settings;

    public function __construct(Settings $settings) {
        $this->settings = $settings;
        add_action('woocommerce_product_options_pricing', [$this, 'render_product_field']);
        add_action('woocommerce_admin_process_product_object', [$this, 'save_product_field']);
        add_action('woocommerce_variation_options_pricing', [$this, 'render_variation_field'], 10, 3);
        add_action('woocommerce_admin_process_variation_object', [$this, 'save_variation_field'], 10, 2);
    }

    public function get_cost(\WC_Product $product): float {
        $source = (string)$this->settings->get('cost_source', 'auto');
        if ($source === 'woocommerce' || $source === 'auto') {
            if (method_exists($product, 'get_cogs_value')) {
                $cost = (float)$product->get_cogs_value();
                if ($cost > 0) {
                    return $cost;
                }
            }
        }
        $keys = $source === 'ggl'
            ? [self::GGL_META]
            : ($source === 'custom'
                ? [trim((string)$this->settings->get('product_cogs_meta_key', ''))]
                : ['_wc_cog_cost', '_alg_wc_cog_cost', '_cost_price', '_woocommerce_cost_of_good', '_wcpdf_purchase_price', self::GGL_META]);
        foreach (array_filter($keys) as $key) {
            $value = $this->read_meta($product, (string)$key);
            if ($value > 0) {
                return $value;
            }
        }
        return 0.0;
    }

    public function detected_source(\WC_Product $product): string {
        if (method_exists($product, 'get_cogs_value') && (float)$product->get_cogs_value() > 0) {
            return 'WooCommerce COGS';
        }
        foreach (['_wc_cog_cost', '_alg_wc_cog_cost', '_cost_price', '_woocommerce_cost_of_good', '_wcpdf_purchase_price', self::GGL_META] as $key) {
            if ($this->read_meta($product, $key) > 0) {
                return $key;
            }
        }
        return '';
    }

    public function render_product_field(): void {
        if (!function_exists('woocommerce_wp_text_input')) {
            return;
        }
        woocommerce_wp_text_input([
            'id' => self::GGL_META,
            'label' => __('GGL unit cost', 'ggl-suite'),
            'desc_tip' => true,
            'description' => __('Optional fallback cost used when automatic detection finds no other source.', 'ggl-suite'),
            'data_type' => 'price',
        ]);
    }

    public function save_product_field(\WC_Product $product): void {
        if (isset($_POST[self::GGL_META])) {
            $product->update_meta_data(self::GGL_META, wc_format_decimal(wp_unslash($_POST[self::GGL_META])));
        }
    }

    public function render_variation_field($loop, $variation_data, $variation): void {
        if (!function_exists('woocommerce_wp_text_input')) {
            return;
        }
        $variation_id = $variation instanceof \WP_Post ? (int)$variation->ID : 0;
        woocommerce_wp_text_input([
            'id' => self::GGL_META . '_' . (int)$loop,
            'name' => self::GGL_META . '[' . (int)$loop . ']',
            'value' => $variation_id ? get_post_meta($variation_id, self::GGL_META, true) : '',
            'label' => __('GGL unit cost', 'ggl-suite'),
            'data_type' => 'price',
            'wrapper_class' => 'form-row form-row-full',
        ]);
    }

    public function save_variation_field(\WC_Product_Variation $variation, int $index): void {
        if (isset($_POST[self::GGL_META][$index])) {
            $variation->update_meta_data(self::GGL_META, wc_format_decimal(wp_unslash($_POST[self::GGL_META][$index])));
        }
    }

    private function read_meta(\WC_Product $product, string $key): float {
        $raw = $product->get_meta($key, true);
        if (($raw === '' || $raw === null) && $product->is_type('variation')) {
            $parent = wc_get_product((int)$product->get_parent_id());
            if ($parent instanceof \WC_Product) {
                $raw = $parent->get_meta($key, true);
            }
        }
        if (!is_scalar($raw)) {
            return 0.0;
        }
        return max(0.0, (float)str_replace(',', '.', preg_replace('/[^0-9,\.\-]/', '', (string)$raw)));
    }
}
