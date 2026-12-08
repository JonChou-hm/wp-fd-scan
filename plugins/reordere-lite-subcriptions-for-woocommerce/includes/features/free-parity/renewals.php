<?php
/**
 * Renewal options: automatic or manual renewals for the store, the customer's automatic-renewal switch in
 * My Account, renewal price following the product's current price (with an email first), and a limit of
 * running subscriptions per customer and product.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------------------------------------------------------------- Automatic or manual */

/** 'manual' when this subscription's renewals are paid from a payment link by choice (store or customer). */
function rorder_lite_fp_renewal_mode($sub) {
    if ('manual' === rorder_lite_fp_setting('renewal_mode')) {
        return 'manual';
    }
    return 'no' === reordere_get_subscription_meta($sub->id, 'rorder_lite_auto_renew', '') ? 'manual' : 'auto';
}

// The renewal engine asks which method to charge: 'manual' sends the payment link instead of charging.
add_filter('rorder_lite_renewal_payment_method', function ($method, $order) {
    $sid = $order instanceof WC_Order ? rorder_lite_order_subscription_id($order) : 0;
    $sub = $sid ? rorder_lite_get_subscription($sid) : null;
    if (!$sub || '' !== rorder_lite_razorpay_id($sid)) {
        return $method;
    }
    if ('manual' === rorder_lite_fp_renewal_mode($sub) && in_array($method, rorder_lite_fp_auto_gateways(), true)) {
        $order->add_order_note('manual' === rorder_lite_fp_setting('renewal_mode')
            ? __('Renewals are manual in this store: not charged automatically.', 'reordere-lite-subcriptions-for-woocommerce')
            : __('The customer turned automatic renewal off: not charged automatically.', 'reordere-lite-subcriptions-for-woocommerce'));
        return 'manual';
    }
    if (in_array($method, rorder_lite_fp_auto_gateways(), true) && 'yes' !== $order->get_meta('_rorder_lite_auto_charge')) {
        $order->update_meta_data('_rorder_lite_auto_charge', 'yes'); // a decline of this charge is retried
        $order->save_meta_data();
    }
    return $method;
}, 10, 2);

/* ---------------------------------------------------------------- Customer switch */

add_filter('rorder_lite_portal_actions', function ($actions, $sub) {
    if ('yes' !== rorder_lite_fp_setting('auto_renew_toggle') || 'manual' === rorder_lite_fp_setting('renewal_mode') || !rorder_lite_fp_is_auto($sub) || !in_array($sub->sub_status, array('active', 'on-hold', 'paused'), true)) {
        return $actions;
    }
    $actions[] = 'manual' === rorder_lite_fp_renewal_mode($sub) ? 'auto_renew_on' : 'auto_renew_off';
    return $actions;
}, 10, 2);

add_action('rorder_lite_myaccount_subscription_actions', function ($sub) {
    $actions = rorder_lite_portal_actions($sub);
    if (in_array('auto_renew_off', $actions, true)) {
        rorder_lite_action_form($sub, 'auto_renew_off', __('Turn off automatic renewal', 'reordere-lite-subcriptions-for-woocommerce'), array(
            'help' => __('Automatic renewal is on: we charge your saved payment method. Turn it off to get a payment link by email for each renewal instead.', 'reordere-lite-subcriptions-for-woocommerce'),
        ));
    } elseif (in_array('auto_renew_on', $actions, true)) {
        rorder_lite_action_form($sub, 'auto_renew_on', __('Turn on automatic renewal', 'reordere-lite-subcriptions-for-woocommerce'), array(
            'class' => 'button alt',
            'help'  => __('Automatic renewal is off: you get a payment link by email for each renewal.', 'reordere-lite-subcriptions-for-woocommerce'),
        ));
    }
}, 15);

add_filter('rorder_lite_portal_run', function ($result, $do, $sub) {
    if ('auto_renew_off' === $do || 'auto_renew_on' === $do) {
        $on = 'auto_renew_on' === $do;
        reordere_update_subscription_meta($sub->id, 'rorder_lite_auto_renew', $on ? 'yes' : 'no');
        rorder_lite_add_note($sub->id, $on ? __('Automatic renewal turned on by the customer.', 'reordere-lite-subcriptions-for-woocommerce') : __('Automatic renewal turned off by the customer: renewals are paid from a payment link.', 'reordere-lite-subcriptions-for-woocommerce'), 'customer');
        return $on ? __('Automatic renewal is on.', 'reordere-lite-subcriptions-for-woocommerce') : __('Automatic renewal is off. We will email you a payment link for each renewal.', 'reordere-lite-subcriptions-for-woocommerce');
    }
    return $result;
}, 10, 3);

/* ---------------------------------------------------------------- Renewal price follows the product */

/**
 * New renewal price when the product's price for this plan changed, else null. Pure.
 *
 * @param float      $current Price the subscription renews at now.
 * @param float|null $plan    Product's current price of the same plan, null when the plan no longer exists.
 */
function rorder_lite_fp_price_change($current, $plan) {
    if (null === $plan || (float) $plan <= 0 || round((float) $plan, 2) === round((float) $current, 2)) {
        return null;
    }
    return round((float) $plan, 2);
}

/**
 * Plan a subscription was sold from, among the product's current plans, by the stable plan id saved at
 * checkout. Pure. Without an id (subscriptions from before 1.2.0) the plan cannot be told apart from another
 * plan with the same interval, so none is returned and the subscribed price is kept.
 *
 * @return array|null
 */
function rorder_lite_fp_match_plan(array $plans, $uid, $count, $unit) {
    if ('' === (string) $uid) {
        return null;
    }
    foreach ($plans as $plan) {
        if (isset($plan['uid']) && $plan['uid'] === (string) $uid) {
            return (int) $plan['count'] === (int) $count && $plan['unit'] === $unit ? $plan : null; // interval edited since: leave it
        }
    }
    return null;
}

/** Current price of the plan the subscription was sold from, or null (plan gone or not certain). */
function rorder_lite_fp_current_plan_price($sub) {
    $product = wc_get_product((int) $sub->product_id);
    $plan = $product ? rorder_lite_fp_match_plan(rorder_lite_sf_get_plans($product), (string) reordere_get_subscription_meta($sub->id, 'rorder_lite_plan_uid', ''), $sub->subscription_period, $sub->subscription_duration) : null;
    return $plan ? (float) $plan['price'] : null;
}

/**
 * Change the renewal price (logged, queued renewal requeued at the new price, customer emailed).
 * Caller holds the subscription lock.
 */
function rorder_lite_fp_set_price($sub, $new, $why, $email = true) {
    $old = (float) $sub->subscription_price;
    if (!rorder_lite_update_subscription($sub->id, array('subscription_price' => $new))) {
        return false;
    }
    /* translators: 1: old price, 2: new price, 3: reason */
    rorder_lite_add_note($sub->id, sprintf(__('Renewal price changed from %1$s to %2$s (%3$s).', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_fp_money($old), rorder_lite_fp_money($new), $why), 'change');
    rorder_lite_drop_queued_renewals($sub->id); // queued with the old amount
    if ($email) {
        rorder_lite_queue_email('Rorder_Lite_Email_Price_Change', $sub->id, array('old_amount' => $old));
    }
    do_action('rorder_lite_subscription_price_changed', (int) $sub->id, $old, (float) $new);
    return true;
}

// Hourly, when the store chose "current price": subscriptions renewing in 2 to 8 days take the product's
// current price for their plan, and the customer is emailed first (before the renewal is queued 7 days ahead).
add_action('rorder_lite_customer_hourly', 'rorder_lite_fp_follow_prices');
function rorder_lite_fp_follow_prices() {
    if ('current' !== rorder_lite_fp_setting('renewal_price')) {
        return;
    }
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}subscription_details WHERE sub_status = 'active' AND subscription_end_date >= %s AND subscription_end_date <= %s",
        gmdate('Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS),
        gmdate('Y-m-d H:i:s', time() + 8 * DAY_IN_SECONDS)
    ));
    foreach ($ids as $id) {
        if ('' !== rorder_lite_razorpay_id($id) || !rorder_lock_subscription($id, 0)) {
            continue; // Razorpay bills native subscriptions at its own plan price; busy ones next hour
        }
        try {
            $sub = rorder_lite_get_subscription($id);
            // Plans billed more often than every 3 days cannot get the notice in time: they keep their price.
            $short = $sub && 'day' === $sub->subscription_duration && (int) $sub->subscription_period < 3;
            $new = $sub && !$short && 'active' === $sub->sub_status && !rorder_lite_renewal_running($id) ? rorder_lite_fp_price_change($sub->subscription_price, rorder_lite_fp_current_plan_price($sub)) : null;
            if (null !== $new) {
                rorder_lite_fp_set_price($sub, $new, __('the product price changed', 'reordere-lite-subcriptions-for-woocommerce'));
            }
        } finally {
            rorder_unlock_subscription($id);
        }
    }
}

/* ---------------------------------------------------------------- Subscriptions per customer and product */

add_action('woocommerce_product_options_inventory_product_data', function () {
    woocommerce_wp_text_input(array(
        'id'                => '_rorder_lite_limit',
        'label'             => __('Subscriptions per customer', 'reordere-lite-subcriptions-for-woocommerce'),
        'type'              => 'number',
        'custom_attributes' => array('min' => '0', 'step' => '1'),
        'desc_tip'          => true,
        'description'       => __('How many running subscriptions to this product one customer may have (active, paused, on hold or ending). 0 or empty = no limit.', 'reordere-lite-subcriptions-for-woocommerce'),
    ));
}, 31);

add_action('woocommerce_admin_process_product_object', function ($product) {
    // WooCommerce verified the product edit nonce and capability before this hook.
    if (!isset($_POST['_rorder_lite_limit'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return;
    }
    $limit = absint(wp_unslash($_POST['_rorder_lite_limit'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if ($limit) {
        $product->update_meta_data('_rorder_lite_limit', $limit);
    } else {
        $product->delete_meta_data('_rorder_lite_limit');
    }
});

/** Error message when the customer may not start another subscription to this product, else ''. */
function rorder_lite_fp_limit_error($user_id, $product_id, $also = 0) {
    $limit = (int) get_post_meta(rorder_lite_sf_plan_source_id($product_id), '_rorder_lite_limit', true);
    if ($limit < 1 || !$user_id || rorder_lite_fp_live_count($user_id, $product_id) + (int) $also < $limit) {
        return '';
    }
    return sprintf(
        /* translators: 1: number, 2: product name */
        _n('You can have %1$d running subscription to %2$s, and you already have it. Manage it under My Account > Subscriptions.', 'You can have %1$d running subscriptions to %2$s, and you already have them. Manage them under My Account > Subscriptions.', $limit, 'reordere-lite-subcriptions-for-woocommerce'),
        $limit,
        get_the_title($product_id)
    );
}

add_filter('woocommerce_add_to_cart_validation', function ($passed, $product_id) {
    if (!$passed || !get_current_user_id()) {
        return $passed;
    }
    $r = rorder_lite_sf_resolve_request($product_id);
    if (!$r || null === $r[0] || 'one-time-purchase' === $r[0]) {
        return $passed;
    }
    $error = rorder_lite_fp_limit_error(get_current_user_id(), $product_id);
    if ('' !== $error) {
        wc_add_notice($error, 'error');
        return false;
    }
    return $passed;
}, 25, 2);

// At checkout (the customer may have logged in after adding to the cart).
add_action('woocommerce_checkout_create_order_line_item', function ($item, $cart_item_key, $values) {
    if (!function_exists('rorder_lite_sf_line_terms') || !rorder_lite_sf_line_terms($values)) {
        return;
    }
    // Lines of this checkout count too (another plan of the same product in the same order).
    $pid = (int) $values['product_id'];
    $GLOBALS['rorder_lite_fp_incoming'][$pid] = (isset($GLOBALS['rorder_lite_fp_incoming'][$pid]) ? (int) $GLOBALS['rorder_lite_fp_incoming'][$pid] : 0) + 1;
    $error = rorder_lite_fp_limit_error(get_current_user_id(), $pid, $GLOBALS['rorder_lite_fp_incoming'][$pid] - 1);
    if ('' !== $error) {
        rorder_lite_fp_checkout_error(esc_html($error));
    }
}, 25, 3);
