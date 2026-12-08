<?php
/**
 * Stripe (WooCommerce Stripe Gateway): always save the card when the cart or order has a subscription, so
 * renewals are charged off-session whether or not the customer ticked "save"; let the customer pick
 * another saved card for a subscription (My Account > subscription > Change card); a renewal the customer
 * paid with a new card makes that card the subscription's card.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Subscription order being paid on the order-pay page by its customer. */
function rorder_lite_fp_pay_page_subscription_order() {
    $order_id = function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-pay') ? absint(get_query_var('order-pay')) : 0;
    $order = $order_id ? wc_get_order($order_id) : null;
    return $order && rorder_lite_fp_order_has_subscription($order) ? $order : null;
}

/*
 * WooCommerce Stripe Gateway 9.6+: called with the order id when the payment is processed (checkout and
 * order-pay) and without one when the form is shown (the "save" checkbox is then hidden). The gateway
 * honours it while "Saved cards" is on in its settings (see the notice below). A $0 trial order then goes
 * through a SetupIntent (usage off_session) and the card is saved as a WooCommerce payment token.
 */
add_filter('wc_stripe_force_save_payment_method', function ($force, $order_id = null) {
    if ($force) {
        return $force;
    }
    if ($order_id) {
        return rorder_lite_fp_order_has_subscription($order_id);
    }
    if (rorder_lite_fp_pay_page_subscription_order()) {
        return true;
    }
    return function_exists('rorder_cart_has_subscription') && rorder_cart_has_subscription();
}, 10, 2);

add_action('admin_notices', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!current_user_can('manage_woocommerce') || !$screen || !preg_match('/wc-settings|woocommerce|reordere|subscription|rorder|plugins/', $screen->id)) {
        return;
    }
    $stripe = get_option('woocommerce_stripe_settings');
    if (is_array($stripe) && isset($stripe['enabled']) && 'yes' === $stripe['enabled'] && isset($stripe['saved_cards']) && 'yes' !== $stripe['saved_cards']) {
        echo '<div class="notice notice-warning"><p>' . esc_html__('ReordeRe: "Saved cards" is off in the Stripe settings, so Stripe cannot keep cards for subscriptions and renewals (also the first payment after a free trial) are sent as payment links. Turn on "Enable payment via saved cards" in WooCommerce > Settings > Payments > Stripe for automatic renewals.', 'reordere-lite-subcriptions-for-woocommerce') . '</p></div>';
    }
});

/* ---------------------------------------------------------------- Card of a subscription */

/** Saved Stripe cards (WooCommerce payment tokens) of a customer, keyed by token id. */
function rorder_lite_fp_stripe_tokens($user_id) {
    return $user_id && class_exists('WC_Payment_Tokens') ? WC_Payment_Tokens::get_customer_tokens((int) $user_id, 'stripe') : array();
}

/** Readable name of a token ("Visa ending in 4242 (expires 12/30)"). */
function rorder_lite_fp_token_label($token) {
    return wp_strip_all_tags(html_entity_decode($token->get_display_name(), ENT_QUOTES, 'UTF-8'));
}

/** Stripe payment method id the subscription renews with ('' = the one saved on its first order). */
function rorder_lite_fp_sub_card($sub_id) {
    return (string) reordere_get_subscription_meta($sub_id, 'rorder_lite_stripe_pm', '');
}

add_filter('rorder_lite_stripe_authorised_method', function ($authorised, $subscription_id) {
    $chosen = $subscription_id ? rorder_lite_fp_sub_card($subscription_id) : '';
    return '' !== $chosen ? $chosen : $authorised;
}, 10, 2);

/** The customer may choose a card for this subscription. */
function rorder_lite_fp_can_change_card($sub) {
    return rorder_lite_fp_stripe_enabled() && in_array($sub->sub_status, array('active', 'on-hold', 'paused'), true) && '' === rorder_lite_razorpay_id($sub->id);
}

add_filter('rorder_lite_portal_actions', function ($actions, $sub) {
    if (rorder_lite_fp_can_change_card($sub)) {
        $actions[] = 'change_card';
    }
    return $actions;
}, 10, 2);

add_action('rorder_lite_myaccount_subscription_actions', function ($sub) {
    if (!in_array('change_card', rorder_lite_portal_actions($sub), true)) {
        return;
    }
    $tokens = rorder_lite_fp_stripe_tokens($sub->user_id);
    $current = rorder_lite_fp_sub_card($sub->id);
    if ('' === $current && 'stripe' === $sub->payment_mode) {
        $first = wc_get_order((int) strtok((string) $sub->order_id, ','));
        $current = $first ? (string) $first->get_meta('_stripe_source_id') : '';
    }
    $add = function_exists('wc_get_account_endpoint_url') ? wc_get_account_endpoint_url('add-payment-method') : '';
    if (!$tokens) {
        echo '<p class="rorder-portal-help">' . esc_html__('To pay this subscription automatically by card, save a card first.', 'reordere-lite-subcriptions-for-woocommerce') . ' <a href="' . esc_url($add) . '">' . esc_html__('Add a card', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
        return;
    }
    $fields = '<fieldset class="rorder-portal-cards"><legend>' . esc_html__('Card for this subscription', 'reordere-lite-subcriptions-for-woocommerce') . '</legend>';
    foreach ($tokens as $token) {
        $is = 'stripe' === $sub->payment_mode && $token->get_token() === $current;
        $fields .= '<label style="display:block"><input type="radio" name="rorder_lite_token" value="' . esc_attr($token->get_id()) . '" ' . checked($is, true, false) . ' required> ' . esc_html(rorder_lite_fp_token_label($token)) . ($is ? ' <small>(' . esc_html__('current', 'reordere-lite-subcriptions-for-woocommerce') . ')</small>' : '') . '</label>';
    }
    $fields .= '</fieldset>';
    rorder_lite_action_form($sub, 'change_card', __('Use this card', 'reordere-lite-subcriptions-for-woocommerce'), array(
        'fields' => $fields,
        'help'   => __('Renewals are charged to the card you choose.', 'reordere-lite-subcriptions-for-woocommerce'),
    ));
    echo '<p class="rorder-portal-help"><a href="' . esc_url($add) . '">' . esc_html__('Add a new card', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
}, 20);

/**
 * Bind a saved card to a subscription (also switches a payment-link subscription to automatic Stripe renewals).
 *
 * @return string|WP_Error
 */
function rorder_lite_fp_set_card($sub, $token_id, $who) {
    $token = class_exists('WC_Payment_Tokens') ? WC_Payment_Tokens::get((int) $token_id) : null;
    if (!$token || (int) $token->get_user_id() !== (int) $sub->user_id || 'stripe' !== $token->get_gateway_id()) {
        return new WP_Error('rorder_lite', __('Please choose one of your saved cards.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    reordere_update_subscription_meta($sub->id, 'rorder_lite_stripe_pm', $token->get_token());
    $note = sprintf(
        /* translators: 1: card, 2: who */
        __('Renewal card changed to %1$s by %2$s.', 'reordere-lite-subcriptions-for-woocommerce'),
        rorder_lite_fp_token_label($token),
        $who
    );
    if ('stripe' !== $sub->payment_mode) {
        rorder_lite_update_subscription($sub->id, array('payment_mode' => 'stripe'));
        $note .= ' ' . __('Renewals are now charged automatically by Stripe instead of a payment link.', 'reordere-lite-subcriptions-for-woocommerce');
    }
    rorder_lite_add_note($sub->id, $note, 'payment');
    /* translators: %s: card */
    return sprintf(__('Your renewals will be charged to %s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_fp_token_label($token));
}

add_filter('rorder_lite_portal_run', function ($result, $do, $sub) {
    if ('change_card' !== $do) {
        return $result;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by rorder_lite_portal_handle_post() before this filter runs
    $token_id = isset($_POST['rorder_lite_token']) ? absint($_POST['rorder_lite_token']) : 0;
    return rorder_lite_fp_set_card($sub, $token_id, __('the customer', 'reordere-lite-subcriptions-for-woocommerce'));
}, 10, 3);

// A renewal the customer paid on the order-pay page with another Stripe card: renew with that card from now on.
add_action('woocommerce_order_status_changed', function ($order_id, $from, $to, $order) {
    // Only the payment itself (unpaid -> paid), never a later fulfilment or admin status change of a paid order.
    if (!$order instanceof WC_Order || 'stripe' !== $order->get_payment_method() || !in_array($to, array('processing', 'completed'), true) || !in_array($from, array('pending', 'failed', 'on-hold'), true)) {
        return;
    }
    $sid = rorder_lite_order_subscription_id($order);
    $sub = $sid ? rorder_lite_get_subscription($sid) : null;
    $pm = (string) $order->get_meta('_stripe_source_id');
    if (!$sub || '' === $pm || 'stripe' !== $sub->payment_mode || $pm === rorder_lite_fp_sub_card($sid)) {
        return;
    }
    $first = wc_get_order((int) strtok((string) $sub->order_id, ','));
    if ('' === rorder_lite_fp_sub_card($sid) && $first && $pm === (string) $first->get_meta('_stripe_source_id')) {
        return; // the card it already renews with
    }
    foreach (rorder_lite_fp_stripe_tokens($sub->user_id) as $token) {
        if ($token->get_token() === $pm) {
            reordere_update_subscription_meta($sid, 'rorder_lite_stripe_pm', $pm);
            /* translators: 1: order id, 2: card */
            rorder_lite_add_note($sid, sprintf(__('Renewal order #%1$d was paid with %2$s; later renewals are charged to this card.', 'reordere-lite-subcriptions-for-woocommerce'), $order_id, rorder_lite_fp_token_label($token)), 'payment');
            return;
        }
    }
}, 30, 4);

/* ---------------------------------------------------------------- Before a retry: Stripe state of the order */

/** Stripe secret key of the WooCommerce Stripe Gateway settings, '' when none. */
function rorder_lite_fp_stripe_key() {
    $o = get_option('woocommerce_stripe_settings', array());
    if (!is_array($o)) {
        return '';
    }
    $test = isset($o['testmode']) && 'yes' === $o['testmode'];
    return (string) ($test ? ($o['test_secret_key'] ?? '') : ($o['secret_key'] ?? ''));
}

/**
 * Call the Stripe API (form-encoded). Read calls only, except cancelling a PaymentIntent.
 *
 * @return array|WP_Error Decoded object.
 */
function rorder_lite_fp_stripe_api($method, $path, array $body = array()) {
    $key = rorder_lite_fp_stripe_key();
    if ('' === $key) {
        return new WP_Error('rorder_lite_stripe', 'No Stripe secret key.');
    }
    $response = wp_remote_request('https://api.stripe.com/v1/' . $path, array(
        'method'  => $method,
        'timeout' => 30,
        'headers' => array('Authorization' => 'Bearer ' . $key, 'Stripe-Version' => '2024-09-30.acacia'),
        'body'    => $body,
    ));
    if (is_wp_error($response)) {
        return $response;
    }
    $data = json_decode((string) wp_remote_retrieve_body($response), true);
    if (!is_array($data) || isset($data['error']) || (int) wp_remote_retrieve_response_code($response) >= 300) {
        return new WP_Error('rorder_lite_stripe', is_array($data) && isset($data['error']['message']) ? (string) $data['error']['message'] : 'Stripe request failed.');
    }
    return $data;
}

/**
 * What the PaymentIntent last attached to the order (by an earlier renewal attempt or by the customer on
 * the pay page) means for a new charge. Pure.
 *
 * @param array|null $intent PaymentIntent, null when the order has none.
 * @return string 'paid' | 'wait' (processing, or the customer may still be confirming it on the pay page:
 *                never charged over it) | 'charge' (nothing open, safe to charge).
 */
function rorder_lite_fp_intent_action($intent) {
    $status = is_array($intent) && isset($intent['status']) ? (string) $intent['status'] : '';
    if ('succeeded' === $status) {
        return 'paid';
    }
    if (in_array($status, array('processing', 'requires_capture', 'requires_action', 'requires_confirmation'), true)) {
        return 'wait';
    }
    return 'charge'; // requires_payment_method (declined), canceled, or none
}
