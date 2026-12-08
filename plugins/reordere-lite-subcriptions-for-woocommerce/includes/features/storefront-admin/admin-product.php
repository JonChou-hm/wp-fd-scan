<?php
/**
 * Product editor and products list: per-product layout and one-time purchase toggle (Product data >
 * Inventory), plan card fields (badge, benefits) and copy-link buttons inside each plan row, and a
 * subscription marker in Products > All Products. The plan card inputs are named
 * subscription_fields[N][_subs_badge|_subs_benefit_N], so the 1.0 save handler stores them with the plan.
 *
 * @package ReordeRe Lite
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('woocommerce_product_options_inventory_product_data', function () {
    global $post;
    $one_time = 'yes' !== get_post_meta($post->ID, '_hide_one_time_subscription', true);
    echo '<div class="options_group show_if_simple rorder-lite-product-options">';
    echo '<input type="hidden" name="rorder_lite_product_panel" value="1">';
    woocommerce_wp_checkbox(array(
        'id'          => 'rorder_lite_one_time',
        'label'       => __('One-time purchase', 'reordere-lite-subcriptions-for-woocommerce'),
        'value'       => $one_time ? 'yes' : 'no',
        'cbvalue'     => 'yes',
        'description' => __('Also sell this subscription product without a subscription, at its regular/sale price.', 'reordere-lite-subcriptions-for-woocommerce'),
    ));
    woocommerce_wp_select(array(
        'id'          => '_rorder_plan_layout',
        'label'       => __('Plan selector layout', 'reordere-lite-subcriptions-for-woocommerce'),
        'options'     => array('' => __('Store default (ReordeRe > Storefront)', 'reordere-lite-subcriptions-for-woocommerce')) + rorder_lite_sf_layouts(),
        'desc_tip'    => true,
        'description' => __('How the subscription plans of this product are shown on its page.', 'reordere-lite-subcriptions-for-woocommerce'),
    ));
    echo '</div>';
}, 20);

add_action('woocommerce_admin_process_product_object', function ($product) {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the product form nonce
    if (empty($_POST['rorder_lite_product_panel'])) {
        return;
    }
    $product->update_meta_data('_hide_one_time_subscription', isset($_POST['rorder_lite_one_time']) ? 'no' : 'yes');
    $layout = isset($_POST['_rorder_plan_layout']) ? sanitize_key(wp_unslash($_POST['_rorder_plan_layout'])) : '';
    $layouts = rorder_lite_sf_layouts();
    $product->update_meta_data('_rorder_plan_layout', isset($layouts[$layout]) ? $layout : '');
    // phpcs:enable
});

/** Saved plan card values and links of one product, keyed by plan key. */
function rorder_lite_sf_admin_plan_map($id) {
    rorder_lite_sf_ensure_plan_uids($id); // plans saved before 1.1.0 get their link id now
    $rows = get_post_meta($id, '_subscription_fields', true);
    $out  = array();
    if (!is_array($rows)) {
        return $out;
    }
    foreach ($rows as $key => $row) {
        if (!is_array($row)) {
            continue;
        }
        $benefits = array();
        for ($i = 1; $i <= 5; $i++) {
            $benefits[] = isset($row['_subs_benefit_' . $i]) ? (string) $row['_subs_benefit_' . $i] : '';
        }
        $uid = isset($row['_subs_uid']) ? (string) $row['_subs_uid'] : '';
        $ref = '' !== $uid ? $uid : (string) $key;
        $out[(string) $key] = array(
            'uid'      => $uid,
            'badge'    => isset($row['_subs_badge']) ? (string) $row['_subs_badge'] : '',
            'trial'    => isset($row['_subs_trial_count']) ? (string) absint($row['_subs_trial_count']) : '',
            'trialUnit' => isset($row['_subs_trial_unit']) ? (string) $row['_subs_trial_unit'] : 'day',
            'more'     => isset($row['_subs_learn_more']) ? (string) $row['_subs_learn_more'] : '',
            'benefits' => $benefits,
            'cart'     => rorder_lite_sf_add_to_cart_url($id, $ref),
            'checkout' => rorder_lite_sf_checkout_url($id, $ref),
        );
    }
    return $out;
}

add_action('admin_enqueue_scripts', function ($hook) {
    if (!in_array($hook, array('post.php', 'post-new.php'), true) || 'product' !== get_post_type()) {
        return;
    }
    $id = (int) get_the_ID();
    wp_enqueue_style('rorder-lite-sf-admin', RORDER_LITE_SA_URL . 'assets/admin.css', array(), RORDER_LITE_SA_VERSION);
    wp_enqueue_script('rorder-lite-sf-admin', RORDER_LITE_SA_URL . 'assets/admin.js', array('jquery'), RORDER_LITE_SA_VERSION, true);
    wp_localize_script('rorder-lite-sf-admin', 'rorderLiteSfAdmin', array(
        'plans' => array('subscription_fields' => $id ? rorder_lite_sf_admin_plan_map($id) : array()),
        'i18n'  => array(
            'summary'   => __('Free trial, plan card and links', 'reordere-lite-subcriptions-for-woocommerce'),
            'trial'     => __('Free trial (0 = none)', 'reordere-lite-subcriptions-for-woocommerce'),
            'trialHelp' => __('New subscribers pay nothing today; the first payment is charged when the trial ends. One trial per customer and product.', 'reordere-lite-subcriptions-for-woocommerce'),
            'units'     => array('day' => __('days', 'reordere-lite-subcriptions-for-woocommerce'), 'week' => __('weeks', 'reordere-lite-subcriptions-for-woocommerce'), 'month' => __('months', 'reordere-lite-subcriptions-for-woocommerce'), 'year' => __('years', 'reordere-lite-subcriptions-for-woocommerce')),
            'more'      => __('"Learn more" (a web address for a link, or text shown in a panel)', 'reordere-lite-subcriptions-for-woocommerce'),
            'badge'     => __('Badge / ribbon (max 30 characters, e.g. "Most popular")', 'reordere-lite-subcriptions-for-woocommerce'),
            /* translators: %d: line number */
            'benefit'   => __('Benefit line %d', 'reordere-lite-subcriptions-for-woocommerce'),
            'copyCart'  => __('Copy add-to-cart link', 'reordere-lite-subcriptions-for-woocommerce'),
            'copyCheck' => __('Copy checkout link', 'reordere-lite-subcriptions-for-woocommerce'),
            'copied'    => __('Link copied.', 'reordere-lite-subcriptions-for-woocommerce'),
            'copyFail'  => __('Copy this link:', 'reordere-lite-subcriptions-for-woocommerce'),
            'unsaved'   => __('Update the product to get links for this plan.', 'reordere-lite-subcriptions-for-woocommerce'),
        ),
    ));
});

// Products > All Products: mark subscription products next to their name.
add_filter('display_post_states', function ($states, $post) {
    if ($post instanceof WP_Post && 'product' === $post->post_type && 'yes' === get_post_meta($post->ID, '_enable_subscription', true)) {
        $states['rorder_lite_subscription'] = '<span class="dashicons dashicons-update" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom" aria-hidden="true"></span> ' . esc_html__('Subscription', 'reordere-lite-subcriptions-for-woocommerce');
    }
    return $states;
}, 10, 2);

add_filter('plugin_action_links_' . plugin_basename(RORDER_LITE_SA_MAIN), function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=rorder-lite-setup')) . '">' . esc_html__('Setup wizard', 'reordere-lite-subcriptions-for-woocommerce') . '</a>');
    $links[] = '<a href="https://reordere.com/" target="_blank" rel="noopener noreferrer">' . esc_html__('Upgrade', 'reordere-lite-subcriptions-for-woocommerce') . '</a>';
    return $links;
});
