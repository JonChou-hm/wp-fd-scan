<?php
if (!defined('ABSPATH')) exit;

add_filter('hibuilder_widget_variants', function ($variants) {
    if (!hibuilder_woocommerce_widgets_enabled()) return $variants;
    $variants['add-to-cart'] = ['base' => 'button', 'label' => __('Add to Cart', 'hibuilder')];
    return $variants;
});
add_action('hibuilder_after_heading_widget', function () {
    if (!hibuilder_woocommerce_widgets_enabled()) return;
    if (get_post_type(hibuilder_get_current_post_id()) !== 'hibuilder_global') return;
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icon markup is generated from the plugin's fixed, locally bundled SVG library; the label is escaped below.
    echo '<div class="hb-widget" data-type="add-to-cart">' . hibuilder_icon('shopping-cart-plus') . '<span>' . esc_html__('Add to Cart', 'hibuilder') . '</span></div>';
});
function hibuilder_dynamic_cart_data($context_id = 0) {
    if (!function_exists('wc_get_product')) return [];
    $id = hibuilder_dynamic_heading_id('product', $context_id);
    $product = $id && !post_password_required($id) ? wc_get_product($id) : false;
    if (!$product) return [];
    return ['url' => $product->add_to_cart_url(), 'label' => $product->add_to_cart_text()];
}
function hibuilder_render_dynamic_cart_buttons($layout) {
    if (strpos($layout, 'data-hb-button-cart') === false) return $layout;
    $data = hibuilder_dynamic_cart_data(is_singular() ? get_queried_object_id() : 0);
    return preg_replace_callback('~<a\b(?=[^>]*\sdata-hb-button-cart=["\']1["\'])[^>]*>.*?</a>~is', function ($match) use ($data) {
        if (!$data) return '';
        $processor = new WP_HTML_Tag_Processor($match[0]);
        $processor->next_tag('A');
        $processor->set_attribute('href', esc_url($data['url']));
        $processor->set_attribute('rel', 'nofollow');
        $processor->remove_attribute('target');
        return preg_replace_callback('~(<span\b[^>]*class=["\']hb-button-label["\'][^>]*>).*?(</span>)~is', function ($label) use ($data) {
            return $label[1] . esc_html($data['label']) . $label[2];
        }, $processor->get_updated_html());
    }, $layout);
}
