<?php
/**
 * Cart side of the plan selector and links: the chosen plan becomes the 1.0 cart line shape
 * (plan_type / plan_details / price), so pricing, order meta and the thank-you handler that creates
 * the subscription work unchanged. Also: one unit per subscription line, recurring totals on the
 * classic and block cart/checkout, and the checkout account mode.
 *
 * @package ReordeRe Lite
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plan asked for by the add-to-cart being processed.
 *
 * @return array|null ref (plan key, link reference, 'one-time-purchase' or null for none) and link
 *                    (true for shared links, whose reference must match the exact plan). Null when the
 *                    request says nothing about plans.
 */
function rorder_lite_sf_plan_request() {
    if (array_key_exists('rorder_lite_sf_plan', $GLOBALS)) { // set per line by the checkout link
        return array('ref' => null === $GLOBALS['rorder_lite_sf_plan'] ? null : (string) $GLOBALS['rorder_lite_sf_plan'], 'link' => true);
    }
    // phpcs:disable WordPress.Security.NonceVerification -- add-to-cart forms and links carry no nonce in WooCommerce either
    if (isset($_POST['rorder_lite_plan']) && is_string($_POST['rorder_lite_plan'])) {
        return array('ref' => sanitize_text_field(wp_unslash($_POST['rorder_lite_plan'])), 'link' => false);
    }
    if (isset($_GET['add-to-cart'], $_GET['rorder_lite_plan']) && is_string($_GET['rorder_lite_plan'])) {
        return array('ref' => sanitize_text_field(wp_unslash($_GET['rorder_lite_plan'])), 'link' => true);
    }
    // phpcs:enable
    return null;
}

/**
 * What a requested plan means for a product. Pure. Never substitutes another option: null means
 * "refuse this add-to-cart".
 *
 * @return string|null 'one-time-purchase' | plan key | null
 */
function rorder_lite_sf_resolve_plan_key($ref, $from_link, array $plans, $one_time_ok) {
    $ref = null === $ref ? '' : (string) $ref;
    if ('' === $ref || 'one-time-purchase' === $ref) {
        return $one_time_ok ? 'one-time-purchase' : null;
    }
    if ($from_link) {
        return rorder_lite_sf_plan_key_from_ref($plans, $ref);
    }
    return isset($plans[$ref]) ? $ref : null;
}

/**
 * Resolve the current request for a product id.
 *
 * @return array|null array(key|null, request, plans), or null when this feature leaves the line alone
 *                    (no plans, variable product, or a 1.0 classic-view product added from its own form).
 */
function rorder_lite_sf_resolve_request($product_id, $variation_id = 0) {
    $req = rorder_lite_sf_plan_request();
    // A plan asked for explicitly (link or form) must resolve to that plan, even when the product no
    // longer has plans: never fall back to a one-time purchase at the ordinary price.
    $explicit = $req && null !== $req['ref'] && '' !== $req['ref'] && 'one-time-purchase' !== $req['ref'];
    $product = $variation_id ? null : wc_get_product($product_id);
    $plans = $product ? rorder_lite_sf_get_plans($product) : array();
    if (!$plans) {
        return $explicit ? array(null, $req, array()) : null;
    }
    if ('classic' === rorder_lite_sf_layout_for($product) && !($req && $req['link'])) {
        return null;
    }
    $key = rorder_lite_sf_resolve_plan_key($req ? $req['ref'] : null, $req ? $req['link'] : false, $plans, rorder_lite_sf_one_time_allowed($product));
    return array($key, $req, $plans);
}

add_filter('woocommerce_add_to_cart_validation', function ($passed, $product_id, $qty = 1, $variation_id = 0) {
    $r = $passed ? rorder_lite_sf_resolve_request($product_id, $variation_id) : null;
    if (!$r || null !== $r[0]) {
        return $passed;
    }
    $ref = $r[1] ? (string) $r[1]['ref'] : '';
    if ('' === $ref || 'one-time-purchase' === $ref) {
        $msg = __('This product is only sold as a subscription. Please choose a plan.', 'reordere-lite-subcriptions-for-woocommerce');
    } elseif (!$r[2]) {
        $msg = __('The subscription you asked for is no longer offered for this product. Nothing was added to your cart.', 'reordere-lite-subcriptions-for-woocommerce');
    } elseif ($r[1]['link']) {
        $msg = __('The subscription plan in this link is no longer available. Please choose a plan on the product page.', 'reordere-lite-subcriptions-for-woocommerce');
    } else {
        $msg = __('Please choose one of the available subscription plans.', 'reordere-lite-subcriptions-for-woocommerce');
    }
    wc_add_notice($msg, 'error');
    return false;
}, 20, 4);

/** Attach the chosen plan to a new cart line, in the shape the 1.0 checkout turns into a subscription. */
add_filter('woocommerce_add_cart_item_data', function ($data, $product_id, $variation_id = 0) {
    if (isset($data['plan_type'])) {
        return $data; // 1.0 AJAX add-to-cart already carries its plan
    }
    $r = rorder_lite_sf_resolve_request($product_id, $variation_id);
    if (!$r || null === $r[0]) {
        return $data; // refused by validation; direct add_to_cart() calls get a plain line
    }
    list($key, , $plans) = $r;
    unset($data['_selected_subscription'], $data['_subscription_price'], $data['_create_subscription']);
    if ('one-time-purchase' === $key) {
        $data['rorder_lite_one_time'] = 1; // keeps it apart from a subscription line of the same product
        return $data;
    }
    $plan = $plans[$key];
    $data['plan_type'] = 'subscription';
    // Simple-product shape read by rorder_add_subscription_details_to_order_items(): period = count, interval = unit.
    $data['plan_details'] = array('name' => $plan['title'], 'price' => (float) $plan['price'], 'interval' => $plan['unit'], 'period' => (int) $plan['count']);
    $data['price'] = (float) $plan['price'];
    $data['rorder_lite_plan'] = array('key' => (string) $key, 'uid' => $plan['uid']);
    return $data;
}, 20, 3);

/** Billing count and unit of a subscription cart line or order values array (either 1.0 shape), or null. */
function rorder_lite_sf_line_terms($values) {
    if (!isset($values['plan_type'], $values['plan_details']) || 'subscription' !== $values['plan_type'] || !is_array($values['plan_details'])) {
        return null;
    }
    $d = $values['plan_details'];
    $a = isset($d['interval']) ? (string) $d['interval'] : '';
    $b = isset($d['period']) ? (string) $d['period'] : '';
    $units = rorder_lite_sf_units();
    if (in_array($a, $units, true)) {
        $unit = $a;
        $count = (int) $b;
    } elseif (in_array($b, $units, true)) {
        $unit = $b;
        $count = (int) $a;
    } else {
        return null;
    }
    $price = isset($values['price']) ? (float) $values['price'] : (isset($d['price']) ? (float) $d['price'] : 0.0);
    $trial = isset($values['rorder_lite_trial']['count'], $values['rorder_lite_trial']['unit']) ? array('count' => (int) $values['rorder_lite_trial']['count'], 'unit' => (string) $values['rorder_lite_trial']['unit']) : null;
    return array('count' => max(1, $count), 'unit' => $unit, 'price' => $price, 'name' => isset($d['name']) ? (string) $d['name'] : '', 'trial' => $trial);
}

// Cart and order wording for subscription lines (replaces the 1.0 "Monthly (Month 1 at $9)" text).
add_action('init', function () {
    remove_filter('woocommerce_get_item_data', 'rorder_display_subscription_plan_in_cart', 10);
    remove_action('woocommerce_checkout_create_order_line_item', 'rorder_save_subscription_plan_in_order', 10);
});

function rorder_lite_sf_line_text($t) {
    $every = rorder_lite_sf_every($t['count'], $t['unit']);
    $text = rorder_lite_sf_plain(wc_price($t['price'])) . ' ' . $every;
    if (!empty($t['trial'])) {
        /* translators: 1: trial length such as "14 days", 2: "$10.00 every month" */
        $text = sprintf(__('Free for %1$s, then %2$s', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_sf_duration($t['trial']['count'], $t['trial']['unit']), $text);
    }
    return '' !== $t['name'] && 0 !== strcasecmp($t['name'], $every) ? $t['name'] . ': ' . $text : $text;
}

add_filter('woocommerce_get_item_data', function ($item_data, $cart_item) {
    $t = rorder_lite_sf_line_terms($cart_item);
    if ($t) {
        $item_data[] = array('key' => __('Subscription', 'reordere-lite-subcriptions-for-woocommerce'), 'value' => esc_html(rorder_lite_sf_line_text($t)));
    } elseif (!empty($cart_item['rorder_lite_one_time']) || (isset($cart_item['plan_type']) && 'one-time-purchase' === $cart_item['plan_type'])) {
        $item_data[] = array('key' => __('Purchase', 'reordere-lite-subcriptions-for-woocommerce'), 'value' => esc_html__('One-time', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    return $item_data;
}, 10, 2);

add_action('woocommerce_checkout_create_order_line_item', function ($item, $cart_item_key, $values) {
    $t = rorder_lite_sf_line_terms($values);
    if ($t) {
        $item->add_meta_data(__('Subscription', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_sf_line_text($t));
    }
}, 10, 3);

/* ---------------------------------------------------------------- One unit per subscription line */

// Renewals bill one unit, so a subscription line is always quantity 1, whichever way it got there.
add_action('woocommerce_before_calculate_totals', function ($cart) {
    foreach ($cart->get_cart() as $key => $item) {
        if ($item['quantity'] > 1 && rorder_lite_sf_line_terms($item)) {
            $cart->set_quantity($key, 1, false);
            $msg = __('Subscriptions are billed one unit per renewal, so the quantity was set to 1.', 'reordere-lite-subcriptions-for-woocommerce');
            if (WC()->session && !wc_has_notice($msg, 'notice')) {
                wc_add_notice($msg, 'notice');
            }
        }
    }
}, 5);
add_filter('woocommerce_store_api_product_quantity_maximum', function ($max, $product, $item = null) {
    return is_array($item) && rorder_lite_sf_line_terms($item) ? 1 : $max;
}, 20, 3);
add_filter('woocommerce_cart_item_quantity', function ($html, $key, $item) {
    return rorder_lite_sf_line_terms($item) ? sprintf('1 <input type="hidden" name="cart[%s][qty]" value="1" />', esc_attr($key)) : $html;
}, 20, 3);

/* ---------------------------------------------------------------- Recurring totals */

/**
 * Recurring lines of the current cart.
 *
 * @return array[] name, amount (HTML), every, next (date).
 */
function rorder_lite_sf_recurring_lines() {
    if ('yes' !== rorder_lite_setting('recurring_totals') || !function_exists('WC') || !WC()->cart) {
        return array();
    }
    $lines = array();
    foreach (WC()->cart->get_cart() as $item) {
        $t = rorder_lite_sf_line_terms($item);
        if (!$t) {
            continue;
        }
        $lines[] = array(
            'name'   => $item['data']->get_name(),
            'amount' => wc_price(wc_get_price_to_display($item['data'], array('price' => $t['price'], 'qty' => 1, 'display_context' => 'cart'))),
            'every'  => rorder_lite_sf_every($t['count'], $t['unit']),
            'next'   => wp_date(get_option('date_format'), rorder_lite_sf_next_payment_ts($t, null, $t['trial'])),
            /* translators: %s: trial length such as "14 days" */
            'note'   => $t['trial'] ? sprintf(__('Free trial: %s, nothing to pay today for this subscription.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_sf_duration($t['trial']['count'], $t['trial']['unit'])) : '',
        );
    }
    return $lines;
}

function rorder_lite_sf_print_recurring_rows() {
    $lines = rorder_lite_sf_recurring_lines();
    foreach ($lines as $l) {
        $label = 1 === count($lines) ? __('Recurring total', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(
            /* translators: %s: product name */
            __('Recurring total: %s', 'reordere-lite-subcriptions-for-woocommerce'),
            $l['name']
        );
        echo '<tr class="rorder-recurring-total"><th>' . esc_html($label) . '</th><td data-title="' . esc_attr($label) . '">';
        echo '<strong>' . wp_kses_post($l['amount']) . '</strong> ' . esc_html($l['every']);
        /* translators: %s: date */
        echo '<br><small class="rorder-recurring-total__next">' . esc_html(sprintf(__('Next payment: %s', 'reordere-lite-subcriptions-for-woocommerce'), $l['next'])) . '</small>';
        if ('' !== $l['note']) {
            echo '<br><small class="rorder-recurring-total__note">' . esc_html($l['note']) . '</small>';
        }
        echo '</td></tr>';
    }
}
add_action('woocommerce_cart_totals_after_order_total', 'rorder_lite_sf_print_recurring_rows');
add_action('woocommerce_review_order_after_order_total', 'rorder_lite_sf_print_recurring_rows');

// Block cart and checkout: data on the Store API cart, shown by assets/checkout-blocks.js.
add_action('woocommerce_blocks_loaded', function () {
    if (!function_exists('woocommerce_store_api_register_endpoint_data') || !class_exists('Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema')) {
        return;
    }
    woocommerce_store_api_register_endpoint_data(array(
        'endpoint'        => Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
        'namespace'       => 'rorder_lite',
        'schema_type'     => ARRAY_A,
        'data_callback'   => function () {
            $out = array();
            foreach (rorder_lite_sf_recurring_lines() as $l) {
                $out[] = array('name' => $l['name'], 'amount' => rorder_lite_sf_plain($l['amount']), 'every' => $l['every'], 'next' => $l['next'], 'note' => $l['note']);
            }
            return array(
                'recurring' => $out,
                'i18n'      => array(
                    'title' => __('Recurring total', 'reordere-lite-subcriptions-for-woocommerce'),
                    /* translators: %s: date */
                    'next'  => __('Next payment: %s', 'reordere-lite-subcriptions-for-woocommerce'),
                ),
            );
        },
        'schema_callback' => function () {
            return array(
                'recurring' => array('description' => 'Recurring payments of the subscriptions in the cart.', 'type' => 'array', 'context' => array('view', 'edit'), 'readonly' => true),
                'i18n'      => array('description' => 'Labels.', 'type' => 'object', 'context' => array('view', 'edit'), 'readonly' => true),
            );
        },
    ));
});

add_action('wp_enqueue_scripts', function () {
    if (!function_exists('is_cart') || !(is_cart() || is_checkout()) || 'yes' !== rorder_lite_setting('recurring_totals')) {
        return;
    }
    // Missing dependencies (classic cart, Blocks unavailable) = WordPress skips the script: the PHP rows cover it.
    wp_enqueue_script('rorder-lite-checkout-blocks', RORDER_LITE_SA_URL . 'assets/checkout-blocks.js', array('wc-blocks-checkout', 'wp-plugins', 'wp-element'), RORDER_LITE_SA_VERSION, true);
    wp_enqueue_style('rorder-lite-storefront', RORDER_LITE_SA_URL . 'assets/storefront.css', array(), RORDER_LITE_SA_VERSION);
});

/* ---------------------------------------------------------------- Checkout accounts */

/** Cart holds a subscription (re-entrancy safe: option filters below may run while the cart loads). */
function rorder_lite_sf_cart_needs_account() {
    static $busy = false;
    if ($busy || is_admin() || !function_exists('rorder_cart_has_subscription') || !did_action('woocommerce_cart_loaded_from_session')) {
        return false;
    }
    $busy = true;
    $has = rorder_cart_has_subscription();
    $busy = false;
    return $has;
}

// A subscription belongs to an account (so it can be managed and renewed): no guest orders for it,
// and the block checkout offers account creation like the classic one (1.0 filters cover classic).
add_filter('pre_option_woocommerce_enable_guest_checkout', function ($v) {
    return rorder_lite_sf_cart_needs_account() && !is_user_logged_in() ? 'no' : $v;
});
add_filter('pre_option_woocommerce_enable_signup_and_login_from_checkout', function ($v) {
    return rorder_lite_sf_cart_needs_account() ? 'yes' : $v;
});

// "auto": the customer only gives an email address; WooCommerce creates the account (username and
// password generated, set-password email sent) before payment.
function rorder_lite_sf_auto_account() {
    return 'auto' === rorder_lite_setting('accounts') && rorder_lite_sf_cart_needs_account();
}
add_filter('pre_option_woocommerce_registration_generate_username', function ($v) {
    return rorder_lite_sf_auto_account() ? 'yes' : $v;
});
add_filter('pre_option_woocommerce_registration_generate_password', function ($v) {
    return rorder_lite_sf_auto_account() ? 'yes' : $v;
});
add_filter('woocommerce_checkout_fields', function ($fields) {
    if (rorder_lite_sf_auto_account()) {
        unset($fields['account']['account_username'], $fields['account']['account_password']);
    }
    return $fields;
}, 20);
add_action('woocommerce_before_checkout_form', function () {
    if (rorder_lite_sf_auto_account() && !is_user_logged_in()) {
        wc_print_notice(__('No account needed: we create one with your email address so you can manage your subscription. You will get an email to set your password.', 'reordere-lite-subcriptions-for-woocommerce'), 'notice');
    }
}, 5);
