<?php
/**
 * Plan selector on simple product pages, and the shop "From" price.
 *
 * Every layout is a radio group (or a native select) named rorder_lite_plan inside WooCommerce's own
 * add-to-cart form, so the normal form submit and cart pipeline do the work and keyboard navigation
 * is the browser's own. Theme override: yourtheme/reordere-lite/plan-selector/<layout>.php.
 * Variable products get no subscription option in Lite (variation plans are a Pro feature).
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Layouts ('classic' keeps the 1.0 views chosen under Settings > Select Plan View). */
function rorder_lite_sf_layouts() {
    return array(
        'stacked'   => __('Stacked cards', 'reordere-lite-subcriptions-for-woocommerce'),
        'radio'     => __('Radio list', 'reordere-lite-subcriptions-for-woocommerce'),
        'dropdown'  => __('Dropdown', 'reordere-lite-subcriptions-for-woocommerce'),
        'buttons'   => __('Button row', 'reordere-lite-subcriptions-for-woocommerce'),
        'tiles'     => __('Tiles grid', 'reordere-lite-subcriptions-for-woocommerce'),
        'tiles-savings' => __('Tiles grid, biggest saving first', 'reordere-lite-subcriptions-for-woocommerce'),
        'accordion' => __('Accordion', 'reordere-lite-subcriptions-for-woocommerce'),
        'classic'   => __('Classic views (1.0 "Select Plan View" setting)', 'reordere-lite-subcriptions-for-woocommerce'),
    );
}

/** Layout for a product: its own override, else the store setting. */
function rorder_lite_sf_layout_for($product) {
    $layout = $product ? (string) get_post_meta($product->get_id(), '_rorder_plan_layout', true) : '';
    $all = rorder_lite_sf_layouts();
    if (!isset($all[$layout])) {
        $layout = (string) rorder_lite_setting('layout');
    }
    return isset($all[$layout]) ? $layout : 'stacked';
}

/** CSS custom properties from the colour/radius settings. */
function rorder_lite_sf_style_vars() {
    $vars = array();
    foreach (array('accent', 'text', 'border', 'badge') as $key) {
        $color = sanitize_hex_color((string) rorder_lite_setting($key));
        if ($color) {
            $vars[] = '--rorder-' . $key . ':' . $color;
        }
    }
    $vars[] = '--rorder-radius:' . max(0, min(40, (int) rorder_lite_setting('radius'))) . 'px';
    return implode(';', $vars);
}

function rorder_lite_sf_enqueue_assets() {
    wp_enqueue_style('rorder-lite-storefront', RORDER_LITE_SA_URL . 'assets/storefront.css', array(), RORDER_LITE_SA_VERSION);
    wp_enqueue_script('rorder-lite-storefront', RORDER_LITE_SA_URL . 'assets/storefront.js', array(), RORDER_LITE_SA_VERSION, true);
}

/** Print one option's content (title, badge, price, savings, terms, benefits). Used by every template. */
function rorder_lite_sf_option_body($o, $compact = false) {
    echo '<span class="rorder-ps__head">';
    echo '<span class="rorder-ps__title">' . esc_html($o['title']) . '</span>';
    if ('' !== $o['badge']) {
        echo '<span class="rorder-ps__badge">' . esc_html($o['badge']) . '</span>';
    }
    echo '</span><span class="rorder-ps__price">';
    if ($o['was_html']) {
        echo '<del class="rorder-ps__was" aria-hidden="true">' . wp_kses_post($o['was_html']) . '</del>';
        /* translators: %s: original price */
        echo '<span class="screen-reader-text">' . esc_html(sprintf(__('Was %s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_sf_plain($o['was_html']))) . '</span>';
    }
    echo '<span class="rorder-ps__amount">' . wp_kses_post($o['price_html']) . '</span>';
    if ($o['per']) {
        echo '<span class="rorder-ps__per">' . esc_html($o['per']) . '</span>';
    }
    if ($o['save'] > 0) {
        /* translators: %d: percent */
        echo '<span class="rorder-ps__save">' . esc_html(sprintf(__('Save %d%%', 'reordere-lite-subcriptions-for-woocommerce'), $o['save'])) . '</span>';
    }
    echo '</span>';
    if (!$compact) {
        rorder_lite_sf_option_details($o);
    }
}

/** Terms line and benefit list of an option. */
function rorder_lite_sf_option_details($o) {
    echo '<span class="rorder-ps__terms">' . wp_kses_post($o['terms']) . '</span>';
    if ($o['benefits']) {
        echo '<span class="rorder-ps__benefits" role="list">';
        foreach ($o['benefits'] as $b) {
            echo '<span class="rorder-ps__benefit" role="listitem">' . esc_html($b) . '</span>';
        }
        echo '</span>';
    }
    // "Learn more": a link when the plan's text is a web address, otherwise a panel that opens in place.
    $more = isset($o['learn_more']) ? (string) $o['learn_more'] : '';
    if ('' !== $more) {
        if (preg_match('#^https?://\S+$#i', $more)) {
            echo '<a class="rorder-ps__more" href="' . esc_url($more) . '" target="_blank" rel="noopener">' . esc_html__('Learn more', 'reordere-lite-subcriptions-for-woocommerce') . '</a>';
        } else {
            echo '<details class="rorder-ps__more"><summary>' . esc_html__('Learn more', 'reordere-lite-subcriptions-for-woocommerce') . '</summary><span class="rorder-ps__more-text">' . esc_html($more) . '</span></details>';
        }
    }
}

/**
 * Selector markup for a simple product.
 *
 * @param WC_Product $product
 * @param string     $layout  Optional layout override.
 * @return string Empty when the product has no plans or uses the classic views.
 */
function rorder_lite_sf_render_selector($product, $layout = '') {
    $layouts = rorder_lite_sf_layouts();
    $layout = isset($layouts[$layout]) ? $layout : rorder_lite_sf_layout_for($product);
    if ('classic' === $layout || !$product instanceof WC_Product || !$product->is_type('simple')) {
        return '';
    }
    $data = rorder_lite_sf_purchase_options($product);
    if (!$data['options']) {
        return '';
    }
    // "Biggest saving first": the tiles grid with the options ordered by saving (stable for equal savings).
    $template = $layout;
    if ('tiles-savings' === $layout) {
        $template = 'tiles';
        $order = array_flip(array_keys($data['options']));
        uksort($data['options'], function ($a, $b) use ($data, $order) {
            $d = $data['options'][$b]['save'] - $data['options'][$a]['save'];
            return 0 !== $d ? $d : $order[$a] - $order[$b];
        });
        $data['options'] = array_values($data['options']);
    }
    static $n = 0;
    $n++;
    rorder_lite_sf_enqueue_assets();
    $heading = (string) get_post_meta($product->get_id(), '_main_subscription_title', true);
    $heading = '' !== $heading ? $heading : (string) rorder_lite_setting('heading');
    $subscribe = (string) get_option('rorder_subscribe_button_text', '');
    ob_start();
    printf(
        '<div class="rorder-ps rorder-ps--%1$s" style="%2$s" data-layout="%1$s" data-subscribe-text="%3$s" data-buy-text="%4$s"><div class="rorder-ps__group">',
        esc_attr($template),
        esc_attr(rorder_lite_sf_style_vars()),
        esc_attr('' !== $subscribe ? $subscribe : __('Subscribe', 'reordere-lite-subcriptions-for-woocommerce')),
        esc_attr__('Add to cart', 'reordere-lite-subcriptions-for-woocommerce')
    );
    wc_get_template('plan-selector/' . $template . '.php', array(
        'product'  => $product,
        'options'  => $data['options'],
        'selected' => $data['selected'],
        'heading'  => $heading,
        'uid'      => 'rorder-ps-' . $product->get_id() . '-' . $n,
        'name'     => 'rorder_lite_plan',
        'disabled' => false,
    ), 'reordere-lite/', RORDER_LITE_SA_DIR . 'templates/');
    echo '</div></div>';
    return (string) ob_get_clean();
}

/* ---------------------------------------------------------------- Product page */

/**
 * Per form: when this form shows the new selector, the 1.0 views (priority 10 on the same hook) are
 * taken off for this form only and put back right after it, so other forms on the page decide for
 * themselves. Block themes never fire the woocommerce_before_single_product hook the 1.0 code uses.
 */
add_action('woocommerce_before_add_to_cart_button', function () {
    global $product;
    $GLOBALS['rorder_lite_sf_removed'] = array();
    if (!$product instanceof WC_Product) {
        return;
    }
    $html = rorder_lite_sf_render_selector($product);
    if ('' === $html) {
        return;
    }
    foreach (array('rorder_display_subscription_fields_for_simple_products', 'rorder_display_subscription_fields_for_variable_products') as $cb) {
        if (remove_action('woocommerce_before_add_to_cart_button', $cb, 10)) {
            $GLOBALS['rorder_lite_sf_removed'][] = $cb;
        }
    }
    echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
}, 9);
add_action('woocommerce_before_add_to_cart_button', function () {
    foreach (!empty($GLOBALS['rorder_lite_sf_removed']) ? $GLOBALS['rorder_lite_sf_removed'] : array() as $cb) {
        add_action('woocommerce_before_add_to_cart_button', $cb, 10);
    }
    $GLOBALS['rorder_lite_sf_removed'] = array();
}, 11);

// Button wording follows the preselected option (the script keeps it in sync after that).
add_filter('woocommerce_product_single_add_to_cart_text', function ($text, $product) {
    if ($product instanceof WC_Product && $product->is_type('simple') && 'classic' !== rorder_lite_sf_layout_for($product)) {
        $data = rorder_lite_sf_purchase_options($product);
        if ($data['options'] && 'one-time-purchase' !== $data['selected']) {
            $custom = (string) get_option('rorder_subscribe_button_text', '');
            return '' !== $custom ? $custom : __('Subscribe', 'reordere-lite-subcriptions-for-woocommerce');
        }
    }
    return $text;
}, 20, 2);

/* ---------------------------------------------------------------- Shop / catalogue */

/** Cheapest plan of a simple product, or null. */
function rorder_lite_sf_cheapest_plan($product) {
    if (!$product->is_purchasable() || !$product->is_in_stock()) {
        return null; // never advertise a price shoppers cannot buy
    }
    $best = null;
    foreach (rorder_lite_sf_get_plans($product) as $plan) {
        if (!$best || $plan['price'] < $best['price']) {
            $best = $plan;
        }
    }
    return $best;
}

add_filter('woocommerce_get_price_html', function ($html, $product) {
    if ((is_admin() && !wp_doing_ajax()) || 'yes' !== rorder_lite_setting('catalog_price') || !$product instanceof WC_Product || !$product->is_type('simple')) {
        return $html;
    }
    if (function_exists('is_product') && is_product() && $product->get_id() === get_queried_object_id()) {
        return $html; // the selector on this page shows every price
    }
    $plan = rorder_lite_sf_cheapest_plan($product);
    if (!$plan) {
        return $html;
    }
    $from = sprintf(
        /* translators: 1: price, 2: "/ month" */
        __('From %1$s %2$s', 'reordere-lite-subcriptions-for-woocommerce'),
        rorder_lite_sf_price_html($product, $plan['price']),
        esc_html(rorder_lite_sf_per($plan['count'], $plan['unit']))
    );
    if (!rorder_lite_sf_one_time_allowed($product) || '' === trim(wp_strip_all_tags((string) $html))) {
        return '<span class="rorder-from">' . $from . '</span>';
    }
    return $html . ' <span class="rorder-from rorder-from--alt">' . sprintf(
        /* translators: %s: "From $9 / month" */
        __('or subscribe: %s', 'reordere-lite-subcriptions-for-woocommerce'),
        $from
    ) . '</span>';
}, 20, 2);

// Shop loops and product blocks: a subscription-only product cannot be added "one-time" from a list;
// its button opens the product page to choose a plan.
function rorder_lite_sf_subscription_only($product) {
    return $product instanceof WC_Product && $product->is_type('simple') && rorder_lite_sf_get_plans($product) && !rorder_lite_sf_one_time_allowed($product);
}
add_filter('woocommerce_product_add_to_cart_url', function ($url, $product) {
    return rorder_lite_sf_subscription_only($product) ? $product->get_permalink() : $url;
}, 20, 2);
add_filter('woocommerce_product_add_to_cart_text', function ($text, $product) {
    return rorder_lite_sf_subscription_only($product) ? __('Choose a plan', 'reordere-lite-subcriptions-for-woocommerce') : $text;
}, 20, 2);
add_filter('woocommerce_product_supports', function ($supports, $feature, $product) {
    return 'ajax_add_to_cart' === $feature && rorder_lite_sf_subscription_only($product) ? false : $supports;
}, 20, 3);

add_action('wp_head', function () {
    if ('yes' === rorder_lite_setting('catalog_price')) {
        echo '<style id="rorder-lite-from-css">.rorder-from--alt{display:block;font-size:.85em;opacity:.85;font-weight:400}</style>';
    }
});
