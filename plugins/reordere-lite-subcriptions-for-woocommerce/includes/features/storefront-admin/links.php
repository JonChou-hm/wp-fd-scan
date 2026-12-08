<?php
/**
 * Direct links with a chosen plan (work with any permalink setting):
 *
 *   <product url>?add-to-cart=ID&rorder_lite_plan=REF            adds to the cart (WooCommerce's own handler)
 *   <home>/?rorder_lite_checkout=1&products=ID:QTY[:REF],...     replaces the cart and opens checkout
 *       &plan=REF  plan for lines without their own              &coupon=CODE  optional
 *
 * REF is the plan's stable id (the editor's Copy link buttons use it), so a link keeps buying the
 * plan it was made for; a deleted plan makes the link fail with a notice. No REF = one-time
 * purchase (refused when the product is subscription-only).
 *
 * The link itself never changes a cart that already has items: it shows what would be replaced and
 * only a nonce-checked confirmation (POST) replaces it. Every line is checked first, the cart is
 * staged without touching the saved (persistent) cart, and on any failure the session cart is put
 * back exactly as it was.
 *
 * @package ReordeRe Lite
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Parse "12:1,15:2:abc" into lines. Pure.
 *
 * @return array[] id, qty, plan (null when not given).
 */
function rorder_lite_sf_parse_products($raw) {
    $lines = array();
    foreach (explode(',', (string) $raw) as $part) {
        $bits = array_map('trim', explode(':', trim($part)));
        if (!isset($bits[0]) || !ctype_digit($bits[0]) || (int) $bits[0] < 1) {
            continue;
        }
        $qty = isset($bits[1]) && ctype_digit($bits[1]) ? (int) $bits[1] : 1;
        $lines[] = array(
            'id'   => (int) $bits[0],
            'qty'  => max(1, min(999, $qty)),
            'plan' => isset($bits[2]) && '' !== $bits[2] ? preg_replace('/[^A-Za-z0-9_\-]/', '', $bits[2]) : null,
        );
        if (count($lines) >= 50) {
            break;
        }
    }
    return $lines;
}

/** Checkout link for a product and plan reference. */
function rorder_lite_sf_checkout_url($product_id, $plan = '', $qty = 1) {
    $products = (int) $product_id . ':' . max(1, (int) $qty) . ('' !== (string) $plan ? ':' . $plan : '');
    return add_query_arg(array('rorder_lite_checkout' => 1, 'products' => $products), home_url('/'));
}

/** Add-to-cart link for a product and plan reference. */
function rorder_lite_sf_add_to_cart_url($product_id, $plan = '') {
    $product = wc_get_product($product_id);
    $args = array('add-to-cart' => (int) $product_id);
    if ('' !== (string) $plan) {
        $args['rorder_lite_plan'] = $plan;
    }
    return add_query_arg($args, $product ? $product->get_permalink() : home_url('/'));
}

/** Link contents from the request (GET link or confirmation POST): lines, plan, coupon, raw products. */
function rorder_lite_sf_link_request() {
    // phpcs:disable WordPress.Security.NonceVerification -- shareable read-only links; the POST is nonce-checked by the caller
    $raw    = isset($_REQUEST['products']) && is_string($_REQUEST['products']) ? sanitize_text_field(wp_unslash($_REQUEST['products'])) : '';
    $plan   = isset($_REQUEST['plan']) && is_string($_REQUEST['plan']) ? preg_replace('/[^A-Za-z0-9_\-]/', '', sanitize_text_field(wp_unslash($_REQUEST['plan']))) : '';
    $coupon = isset($_REQUEST['coupon']) && is_string($_REQUEST['coupon']) ? wc_format_coupon_code(sanitize_text_field(wp_unslash($_REQUEST['coupon']))) : '';
    // phpcs:enable
    return array('lines' => rorder_lite_sf_parse_products($raw), 'plan' => '' !== $plan ? $plan : null, 'coupon' => $coupon, 'raw' => $raw);
}

/**
 * Check every line before anything changes.
 *
 * @return array|WP_Error Lines with product and a description, or the first problem.
 */
function rorder_lite_sf_link_check(array $link) {
    $out = array();
    foreach ($link['lines'] as $line) {
        $product = wc_get_product($line['id']);
        if (!$product || !$product->is_type('simple') || !$product->is_purchasable() || !$product->is_in_stock() || 'publish' !== get_post_status($product->get_id())) {
            /* translators: %d: product id */
            return new WP_Error('rorder_lite_link', sprintf(__('Product #%d from this link is not available.', 'reordere-lite-subcriptions-for-woocommerce'), $line['id']));
        }
        $ref   = null !== $line['plan'] ? $line['plan'] : $link['plan'];
        $plans = rorder_lite_sf_get_plans($product);
        $key   = null === $ref ? (rorder_lite_sf_one_time_allowed($product) || !$plans ? 'one-time-purchase' : null) : ($plans ? rorder_lite_sf_resolve_plan_key($ref, true, $plans, rorder_lite_sf_one_time_allowed($product)) : null);
        if (null === $key) {
            return new WP_Error('rorder_lite_link', sprintf(
                /* translators: %s: product name */
                __('The subscription plan in this link is no longer available for %s.', 'reordere-lite-subcriptions-for-woocommerce'),
                $product->get_name()
            ));
        }
        $what = 'one-time-purchase' === $key ? __('one-time purchase', 'reordere-lite-subcriptions-for-woocommerce') : $plans[$key]['title'];
        $out[] = $line + array('ref' => $ref, 'label' => sprintf('%s × %d (%s)', $product->get_name(), $line['qty'], $what));
    }
    return $out;
}

/**
 * Replace the cart with the link's lines. The saved cart of a logged-in shopper is not written
 * while staging; on failure the session cart and coupons are restored as they were.
 */
function rorder_lite_sf_apply_link(array $lines, $coupon) {
    $cart           = WC()->cart;
    $before_items   = $cart->get_cart_contents();
    $before_coupons = $cart->get_applied_coupons();
    add_filter('woocommerce_persistent_cart_enabled', '__return_false', 999);
    $cart->empty_cart(false);
    $ok = true;
    foreach ($lines as $line) {
        $GLOBALS['rorder_lite_sf_plan'] = $line['ref']; // null = "no plan in the link"
        // WC_Cart::add_to_cart() does not run the add-to-cart validation filter (the form handler does).
        $ok = apply_filters('woocommerce_add_to_cart_validation', true, $line['id'], $line['qty'], 0, array())
            && $cart->add_to_cart($line['id'], $line['qty']);
        unset($GLOBALS['rorder_lite_sf_plan']);
        if (!$ok) {
            break;
        }
    }
    if ($ok && $coupon) {
        $cart->apply_coupon($coupon);
    }
    if (!$ok) {
        $cart->empty_cart(false);
        $cart->set_cart_contents($before_items);
        $cart->set_applied_coupons($before_coupons);
    }
    remove_filter('woocommerce_persistent_cart_enabled', '__return_false', 999);
    $cart->calculate_totals(); // also stores the session cart
    if ($ok) {
        $cart->persistent_cart_update();
    } else {
        wc_add_notice(__('Your cart was not changed.', 'reordere-lite-subcriptions-for-woocommerce'), 'notice');
    }
    if (WC()->session && !WC()->session->has_session()) {
        WC()->session->set_customer_session_cookie(true); // keep a guest's new cart across the redirect
    }
    return $ok;
}

function rorder_lite_sf_link_nonce_action(array $link) {
    return 'rorder_lite_checkout|' . $link['raw'] . '|' . (string) $link['plan'] . '|' . $link['coupon'];
}

/** Confirmation page shown instead of replacing a cart that has items. */
function rorder_lite_sf_link_confirm_page(array $link, array $lines) {
    $html = '<h1>' . esc_html__('Replace your cart?', 'reordere-lite-subcriptions-for-woocommerce') . '</h1>';
    $html .= '<p>' . esc_html__('This link puts these items in your cart:', 'reordere-lite-subcriptions-for-woocommerce') . '</p><ul>';
    foreach ($lines as $l) {
        $html .= '<li>' . esc_html($l['label']) . '</li>';
    }
    $html .= '</ul><p>' . esc_html__('Your cart has items that would be removed:', 'reordere-lite-subcriptions-for-woocommerce') . '</p><ul>';
    foreach (WC()->cart->get_cart() as $item) {
        $html .= '<li>' . esc_html($item['data']->get_name() . ' × ' . (int) $item['quantity']) . '</li>';
    }
    $html .= '</ul><form method="post" action="' . esc_url(home_url('/')) . '">'
        . '<input type="hidden" name="rorder_lite_checkout_confirm" value="1">'
        . '<input type="hidden" name="products" value="' . esc_attr($link['raw']) . '">'
        . '<input type="hidden" name="plan" value="' . esc_attr((string) $link['plan']) . '">'
        . '<input type="hidden" name="coupon" value="' . esc_attr($link['coupon']) . '">'
        . wp_nonce_field(rorder_lite_sf_link_nonce_action($link), '_wpnonce', false, false)
        . '<p><button type="submit" class="button">' . esc_html__('Replace my cart and check out', 'reordere-lite-subcriptions-for-woocommerce') . '</button> '
        . '<a href="' . esc_url(wc_get_cart_url()) . '">' . esc_html__('Keep my cart', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p></form>';
    wp_die($html, esc_html__('Replace your cart?', 'reordere-lite-subcriptions-for-woocommerce'), array('response' => 200)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
}

add_action('template_redirect', function () {
    // phpcs:ignore WordPress.Security.NonceVerification -- routing only; the confirmation POST is nonce-checked below
    $confirm = isset($_POST['rorder_lite_checkout_confirm']);
    if ((!$confirm && !isset($_GET['rorder_lite_checkout'])) || !function_exists('WC') || !WC()->cart) { // phpcs:ignore WordPress.Security.NonceVerification
        return;
    }
    $link = rorder_lite_sf_link_request();
    if ($confirm && !wp_verify_nonce(isset($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '', rorder_lite_sf_link_nonce_action($link))) {
        wc_add_notice(__('This confirmation has expired. Please open the link again.', 'reordere-lite-subcriptions-for-woocommerce'), 'error');
        wp_safe_redirect(wc_get_cart_url());
        exit;
    }
    $lines = $link['lines'] ? rorder_lite_sf_link_check($link) : new WP_Error('rorder_lite_link', __('This checkout link has no products.', 'reordere-lite-subcriptions-for-woocommerce'));
    if (is_wp_error($lines)) {
        wc_add_notice($lines->get_error_message(), 'error');
        wp_safe_redirect(wc_get_cart_url());
        exit;
    }
    if (!$confirm && !WC()->cart->is_empty()) {
        rorder_lite_sf_link_confirm_page($link, $lines); // exits
    }
    $ok = rorder_lite_sf_apply_link($lines, $link['coupon']);
    wp_safe_redirect($ok ? wc_get_checkout_url() : wc_get_cart_url());
    exit;
}, 5);
