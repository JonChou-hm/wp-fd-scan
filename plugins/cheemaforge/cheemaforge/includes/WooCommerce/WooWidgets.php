<?php
declare(strict_types=1);

namespace CheemaForge\WooCommerce;

use CheemaForge\Rendering\StyleGenerator;

final class WooWidgets {
    public function register(): void {
        if (!class_exists('WooCommerce')) {
            return;
        }
        add_action('init', [$this, 'register_blocks']);
        add_filter('woocommerce_add_to_cart_fragments', [$this, 'cart_fragments']);
    }

    public function register_blocks(): void {
        $map = [
            'cheemaforge/wc-product-grid'  => [$this, 'render_product_grid'],
            'cheemaforge/wc-add-to-cart'   => [$this, 'render_add_to_cart'],
            'cheemaforge/wc-mini-cart'     => [$this, 'render_mini_cart'],
            'cheemaforge/wc-product-title' => [$this, 'render_product_title'],
            'cheemaforge/wc-product-price' => [$this, 'render_product_price'],
            'cheemaforge/wc-product-image' => [$this, 'render_product_image'],
            'cheemaforge/wc-cart'          => [$this, 'render_cart'],
            'cheemaforge/wc-checkout'      => [$this, 'render_checkout'],
            'cheemaforge/wc-my-account'    => [$this, 'render_my_account'],
        ];
        foreach ($map as $name => $cb) {
            register_block_type($name, ['render_callback' => $cb]);
        }
    }

    private function id_attr(array $attrs): string {
        $id = isset($attrs['cfId']) && is_string($attrs['cfId']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $attrs['cfId']) : '';
        if ($id === '') {
            $id = substr(md5(wp_json_encode($attrs) ?: ''), 0, 8);
        }
        StyleGenerator::collect($id, $attrs);
        return ' id="cf-' . esc_attr($id) . '"';
    }

    private function current_product(array $attrs) {
        if (!function_exists('wc_get_product')) return null;
        $pid = (int) ($attrs['productId'] ?? 0) ?: get_the_ID();
        return wc_get_product($pid);
    }

    public function render_product_grid(array $attrs): string {
        $count = max(1, min(24, (int) ($attrs['count'] ?? 4)));
        $cols  = max(1, min(6, (int) ($attrs['columns'] ?? 4)));
        return '<div class="cf-wc-grid"' . $this->id_attr($attrs) . '>' . do_shortcode(sprintf('[products limit="%d" columns="%d"]', $count, $cols)) . '</div>';
    }

    public function render_add_to_cart(array $attrs): string {
        $p = $this->current_product($attrs);
        return $p ? '<div class="cf-wc-atc"' . $this->id_attr($attrs) . '>' . do_shortcode(sprintf('[add_to_cart id="%d" show_price="true" style=""]', $p->get_id())) . '</div>' : '';
    }

    public function render_product_title(array $attrs): string {
        $p = $this->current_product($attrs);
        return $p ? '<h1 class="cf-wc-title"' . $this->id_attr($attrs) . '>' . esc_html($p->get_name()) . '</h1>' : '';
    }

    public function render_product_price(array $attrs): string {
        $p = $this->current_product($attrs);
        return $p ? '<div class="cf-wc-price"' . $this->id_attr($attrs) . '>' . wp_kses_post($p->get_price_html()) . '</div>' : '';
    }

    public function render_product_image(array $attrs): string {
        $p = $this->current_product($attrs);
        return $p ? '<div class="cf-wc-image"' . $this->id_attr($attrs) . '>' . wp_kses_post($p->get_image('large')) . '</div>' : '';
    }

    public function render_cart(array $attrs): string { return '<div class="cf-wc-cart"' . $this->id_attr($attrs) . '>' . do_shortcode('[woocommerce_cart]') . '</div>'; }
    public function render_checkout(array $attrs): string { return '<div class="cf-wc-checkout"' . $this->id_attr($attrs) . '>' . do_shortcode('[woocommerce_checkout]') . '</div>'; }
    public function render_my_account(array $attrs): string { return '<div class="cf-wc-account"' . $this->id_attr($attrs) . '>' . do_shortcode('[woocommerce_my_account]') . '</div>'; }

    private function mini_cart_inner(): string {
        $count = (function_exists('WC') && WC()->cart) ? (int) WC()->cart->get_cart_contents_count() : 0;
        $total = (function_exists('WC') && WC()->cart) ? WC()->cart->get_cart_total() : '';
        return sprintf('<span class="cf-wc-mini-cart-inner">Cart (%d) · %s</span>', $count, wp_kses_post($total));
    }

    public function cart_fragments(array $fragments): array {
        $fragments['span.cf-wc-mini-cart-inner'] = $this->mini_cart_inner();
        return $fragments;
    }

    public function render_mini_cart(array $attrs): string {
        if (!function_exists('WC')) return '';
        $url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : '#';
        return sprintf('<a class="cf-wc-mini-cart"%s href="%s" style="display:inline-flex;align-items:center;gap:6px;text-decoration:none;color:inherit;font-weight:600;">%s</a>', $this->id_attr($attrs), esc_url($url), $this->mini_cart_inner());
    }
}