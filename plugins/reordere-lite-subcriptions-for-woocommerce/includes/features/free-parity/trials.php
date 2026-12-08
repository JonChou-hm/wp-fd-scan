<?php
/**
 * Free trials per plan. A plan with a trial (Product data > subscription plans > "Free trial") costs nothing
 * today; the subscription's first payment date is the end of the trial, charged at the plan price by the
 * normal renewal engine (Stripe: the card saved at checkout, off-session; other gateways: a payment link).
 * One trial per customer and product.
 *
 * Checkout: a $0 cart with a trial still asks for a payment method when Stripe is enabled, so Stripe saves
 * the card with a SetupIntent (WooCommerce Stripe Gateway does this for $0 orders; stripe.php makes it keep
 * the card). Customers who pick another method, or stores without Stripe, place the $0 order without payment.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/** The customer already had a free trial of this product (any status, also ended ones). */
function rorder_lite_fp_trial_used($user_id, $product_id) {
    global $wpdb;
    if (!$user_id) {
        return false;
    }
    return (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}subscription_details s INNER JOIN {$wpdb->prefix}reordere_subscriptions_meta m ON m.subscription_id = s.id AND m.meta_key = 'rorder_lite_trial_end' WHERE s.user_id = %d AND s.product_id = %s",
        (int) $user_id,
        (string) (int) $product_id
    ));
}

/**
 * Trial of a plan for the current shopper, or null. Guests see it (a subscription needs a new account at
 * checkout, and WooCommerce asks existing customers to log in first); logged-in customers only once.
 *
 * @param array      $plan    Plan from rorder_lite_sf_get_plans().
 * @param WC_Product $product
 * @return array|null count, unit.
 */
function rorder_lite_fp_trial_offer($plan, $product) {
    if (empty($plan['trial']) || !$product instanceof WC_Product) {
        return null;
    }
    if (rorder_lite_fp_trial_used(get_current_user_id(), $product->get_id())) {
        return null;
    }
    return $plan['trial'];
}

/** "14 days" from the "14 day" stored on the order line. */
function rorder_lite_fp_trial_label($stored) {
    $parts = explode(' ', trim((string) $stored));
    return 2 === count($parts) ? rorder_lite_sf_duration((int) $parts[0], $parts[1]) : (string) $stored;
}

/** End of a trial started at $now (UTC timestamp). Pure. */
function rorder_lite_fp_trial_end_ts(array $trial, $now) {
    return (int) strtotime('+' . (int) $trial['count'] . ' ' . $trial['unit'], (int) $now);
}

/* ---------------------------------------------------------------- Cart */

// After storefront-admin (priority 20) has put the chosen plan on the line.
add_filter('woocommerce_add_cart_item_data', function ($data, $product_id) {
    if (!isset($data['rorder_lite_plan']['key'])) {
        return $data; // one-time purchase, or a 1.0 classic-view line (no trials there)
    }
    $product = wc_get_product($product_id);
    $plans = $product ? rorder_lite_sf_get_plans($product) : array();
    $key = (string) $data['rorder_lite_plan']['key'];
    $trial = isset($plans[$key]) ? rorder_lite_fp_trial_offer($plans[$key], $product) : null;
    if ($trial) {
        $data['rorder_lite_trial'] = array('count' => (int) $trial['count'], 'unit' => (string) $trial['unit']);
    }
    return $data;
}, 30, 2);

/** Cart lines with a free trial. */
function rorder_lite_fp_cart_has_trial() {
    if (!function_exists('WC') || !WC()->cart) {
        return false;
    }
    foreach (WC()->cart->get_cart() as $item) {
        if (!empty($item['rorder_lite_trial'])) {
            return true;
        }
    }
    return false;
}

// Trial lines cost nothing today. Runs after the 1.0 price setters (priority 10). A customer who logged in
// with an account that already had this trial pays the plan price now, and is told so.
add_action('woocommerce_before_calculate_totals', function ($cart) {
    $contents = $cart->get_cart_contents();
    $changed = false;
    $user = get_current_user_id();
    foreach ($contents as $key => $item) {
        if (empty($item['rorder_lite_trial'])) {
            continue;
        }
        if ($user && rorder_lite_fp_trial_used($user, $item['product_id'])) {
            unset($contents[$key]['rorder_lite_trial']);
            $changed = true;
            /* translators: %s: product name */
            $msg = sprintf(__('You have already had the free trial of %s, so its first payment is due today.', 'reordere-lite-subcriptions-for-woocommerce'), $item['data']->get_name());
            if (WC()->session && !wc_has_notice($msg, 'notice')) {
                wc_add_notice($msg, 'notice');
            }
            continue;
        }
        $item['data']->set_price(0);
    }
    if ($changed) {
        $cart->set_cart_contents($contents);
    }
}, 20);

/**
 * WooCommerce Stripe Gateway can take a card at this checkout (loaded, enabled and available, for example
 * with API keys). Otherwise a $0 trial completes without payment and its first renewal is a payment link.
 */
function rorder_lite_fp_stripe_enabled() {
    static $busy = false;
    if ($busy || !function_exists('WC') || !WC()->payment_gateways()) {
        return false;
    }
    $gateways = WC()->payment_gateways()->payment_gateways();
    if (!isset($gateways['stripe']) || 'yes' !== $gateways['stripe']->enabled) {
        return false;
    }
    $busy = true; // availability checks may ask whether the cart needs payment
    try {
        return (bool) $gateways['stripe']->is_available();
    } finally {
        $busy = false;
    }
}

// A $0 trial cart still shows the payment methods when Stripe can save the card. At the end of the classic
// checkout this filter is applied again to $order->needs_payment(): that decision (below) is kept.
add_filter('woocommerce_cart_needs_payment', function ($needs) {
    if ($needs || did_action('woocommerce_checkout_order_processed')) {
        return $needs;
    }
    return rorder_lite_fp_stripe_enabled() && rorder_lite_fp_cart_has_trial();
}, 20);

/** The order has a line that starts with a free trial. */
function rorder_lite_fp_order_has_trial($order) {
    foreach ($order->get_items() as $item) {
        if ($item->get_meta('_rorder_lite_trial')) {
            return true;
        }
    }
    return false;
}

// A $0 trial order paid with Stripe goes through the gateway, which saves the card (SetupIntent). Any other
// method completes the $0 order without payment; its first renewal is paid from a payment link.
add_filter('woocommerce_order_needs_payment', function ($needs, $order, $statuses = array()) {
    if ($needs || !$order instanceof WC_Order || 'stripe' !== $order->get_payment_method() || (float) $order->get_total() > 0) {
        return $needs;
    }
    $statuses = $statuses ? $statuses : array('pending', 'failed');
    return $order->has_status($statuses) && rorder_lite_fp_order_has_trial($order);
}, 20, 3);

// Order line: the plan sold (its stable id) and the trial length; the trial is dated when the subscription
// starts, so time spent on a block-checkout draft order does not shorten it. Last eligibility check too, in case
// the cart was built before login.
add_action('woocommerce_checkout_create_order_line_item', function ($item, $cart_item_key, $values) {
    if (!empty($values['rorder_lite_plan']['uid'])) {
        $item->add_meta_data('_rorder_lite_plan_uid', sanitize_key($values['rorder_lite_plan']['uid']), true);
    }
    if (empty($values['rorder_lite_trial']['count'])) {
        return;
    }
    // One trial per customer and product, also across lines of this checkout.
    $pid = (int) $values['product_id'];
    $twice = !empty($GLOBALS['rorder_lite_fp_trial_lines'][$pid]);
    $GLOBALS['rorder_lite_fp_trial_lines'][$pid] = true;
    if ($twice || rorder_lite_fp_trial_used(get_current_user_id(), $pid)) {
        rorder_lite_fp_checkout_error(esc_html__('You have already had the free trial of this product. Please review your cart: its first payment is due today.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    $trial = $values['rorder_lite_trial'];
    $item->add_meta_data('_rorder_lite_trial', (int) $trial['count'] . ' ' . $trial['unit'], true);
}, 20, 3);

/* ---------------------------------------------------------------- Subscription */

/**
 * Order line a subscription was created from: the first line of its product not yet claimed by another
 * subscription of the order (the 1.0 handler creates them in line order). The line is claimed.
 */
function rorder_lite_fp_claim_order_item($sub, $order) {
    foreach ($order->get_items() as $item) {
        $owner = (int) $item->get_meta('_rorder_lite_subscription');
        if ($owner === (int) $sub->id) {
            return $item;
        }
        if ($owner || (int) $item->get_product_id() !== (int) $sub->product_id || !$item->get_meta('_subscription_period')) {
            continue;
        }
        $item->update_meta_data('_rorder_lite_subscription', (int) $sub->id);
        $item->save();
        return $item;
    }
    return null;
}

// The plan the subscription was sold from, and a trial's first payment date (the 1.0 thank-you handler dated
// the first renewal one period away).
add_action('rorder_lite_subscription_created', function ($id, $order_id) {
    $sub = rorder_lite_get_subscription($id);
    $order = wc_get_order($order_id);
    $item = $sub && $order ? rorder_lite_fp_claim_order_item($sub, $order) : null;
    if (!$item) {
        return;
    }
    $uid = (string) $item->get_meta('_rorder_lite_plan_uid');
    if ('' !== $uid) {
        reordere_update_subscription_meta($id, 'rorder_lite_plan_uid', $uid);
    }
    $stored = (string) $item->get_meta('_rorder_lite_trial');
    $parts = explode(' ', $stored);
    if (2 === count($parts) && (int) $parts[0] > 0 && in_array($parts[1], rorder_lite_sf_units(), true) && !reordere_get_subscription_meta($id, 'rorder_lite_trial_end')) {
        $end = rorder_lite_mysql(rorder_lite_fp_trial_end_ts(array('count' => (int) $parts[0], 'unit' => $parts[1]), time()));
        reordere_update_subscription_meta($id, 'rorder_lite_trial_end', $end);
        rorder_lite_update_subscription($id, array('subscription_end_date' => $end), sprintf(
            /* translators: 1: trial length, 2: date, 3: amount */
            __('Free trial (%1$s) until %2$s; the first payment of %3$s is taken then.', 'reordere-lite-subcriptions-for-woocommerce'),
            rorder_lite_fp_trial_label((string) $item->get_meta('_rorder_lite_trial')),
            rorder_lite_date($end),
            rorder_lite_fp_money($sub->subscription_price, $order->get_currency())
        ));
        rorder_lite_drop_queued_renewals($id); // a renewal queued from the one-period date in between
        do_action('rorder_lite_trial_started', (int) $id, rorder_lite_ts($end));
    }
}, 5, 2);

/** End of a running free trial (UTC timestamp), or 0. */
function rorder_lite_fp_trial_running($sub) {
    $end = rorder_lite_ts((string) reordere_get_subscription_meta($sub->id, 'rorder_lite_trial_end', ''));
    return $end > time() && in_array($sub->sub_status, array('active', 'paused', 'pending-cancel'), true) && count(rorder_lite_order_ids($sub)) < 2 ? $end : 0;
}

add_action('rorder_lite_myaccount_subscription_actions', function ($sub) {
    $end = rorder_lite_fp_trial_running($sub);
    if ($end && 'active' === $sub->sub_status) {
        /* translators: 1: date, 2: amount, 3: date */
        echo '<p class="rorder-portal-help rorder-portal-trial">' . esc_html(sprintf(__('Free trial until %1$s. Your first payment of %2$s is on %3$s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($end), rorder_lite_fp_money($sub->subscription_price), rorder_lite_date($sub->subscription_end_date))) . '</p>';
    }
}, 5);
