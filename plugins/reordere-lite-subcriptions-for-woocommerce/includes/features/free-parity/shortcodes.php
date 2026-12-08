<?php
/**
 * Shortcodes (also usable in page builders and the Shortcode block):
 * - [reordere_lite_plans product="123"]: the product's plan selector and Subscribe button, anywhere.
 * - [reordere_lite_subscriptions]: the logged-in customer's subscriptions list (as in My Account).
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

add_shortcode('reordere_lite_plans', function ($atts) {
    $atts = shortcode_atts(array('product' => 0), $atts, 'reordere_lite_plans');
    $product = wc_get_product(absint($atts['product']));
    if (!$product || !$product->is_type('simple') || 'publish' !== $product->get_status() || !rorder_lite_sf_get_plans($product)) {
        return '';
    }
    global $post;
    $saved_product = isset($GLOBALS['product']) ? $GLOBALS['product'] : null;
    $saved_post = $post;
    $GLOBALS['product'] = $product;
    $post = get_post($product->get_id()); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below
    ob_start();
    echo '<div class="woocommerce rorder-lite-plans-shortcode">';
    woocommerce_template_single_add_to_cart(); // the plan selector hooks into this form
    echo '</div>';
    $html = (string) ob_get_clean();
    $GLOBALS['product'] = $saved_product;
    $post = $saved_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    return $html;
});

add_shortcode('reordere_lite_subscriptions', function () {
    if (!is_user_logged_in()) {
        return '<p>' . esc_html__('Please log in to see your subscriptions.', 'reordere-lite-subcriptions-for-woocommerce') . ' <a href="' . esc_url(wc_get_page_permalink('myaccount')) . '">' . esc_html__('Log in', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
    }
    wp_enqueue_style('rorder-lite-portal', RORDER_LITE_CUSTOMER_URL . 'portal.css', array(), RORDER_LITE_SA_VERSION);
    ob_start();
    echo '<div class="woocommerce">';
    rorder_lite_render_list();
    echo '</div>';
    return (string) ob_get_clean();
});
