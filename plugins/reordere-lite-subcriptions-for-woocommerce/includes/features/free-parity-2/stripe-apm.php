<?php
/**
 * Stripe SEPA Direct Debit, iDEAL and Bancontact renewals through the WooCommerce Stripe Gateway (port of Pro's
 * stripe-apm feature to Lite's Stripe charge path).
 *
 * - Detection: UPE split gateways stripe_sepa_debit / stripe_ideal / stripe_bancontact (and legacy stripe_sepa),
 *   or the single gateway "stripe" with the method in the first order's _stripe_upe_payment_type.
 * - Sign-up: the reusable SEPA PaymentMethod (for iDEAL/Bancontact the charge's generated_sepa_debit), the Stripe
 *   customer and the mandate are read from Stripe and stored on the subscription. For iDEAL/Bancontact nothing is
 *   stored until Stripe has returned the generated SEPA method: the one-off iDEAL method is never kept, and the
 *   lookup is tried again at each renewal.
 * - Renewal: the subscription's gateway is charged by Lite's Stripe helper (the queued-row claim, the subscription
 *   lock, the per-attempt idempotency key and the replay of unanswered requests all apply) as an off-session
 *   sepa_debit PaymentIntent with the mandate. Without a verified SEPA method or its saved token the customer gets
 *   a payment link; no other saved method (no default card) is charged instead.
 * - A debit in "processing" keeps the order on hold and is never charged again; WooCommerce Stripe's webhooks or the
 *   status check below (after 1 hour, then daily for 15 days) settle it. A failed debit goes through Lite's retries.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Stripe types renewed as SEPA Direct Debit (iDEAL and Bancontact through their generated SEPA mandate). */
const RORDER_LITE_APM_SEPA = array('sepa_debit', 'ideal', 'bancontact');

/** Stripe type of a split gateway id ('stripe_ideal' => 'ideal'), '' for other gateways. Pure. */
function rorder_lite_apm_gateway_type($gateway) {
    $gateway = (string) $gateway;
    if ('stripe_sepa' === $gateway || 'stripe_sepa_debit' === $gateway) {
        return 'sepa_debit';
    }
    return 0 === strpos($gateway, 'stripe_') ? substr($gateway, 7) : '';
}

/** The order the subscription was bought with (renewal orders carry no Stripe meta of their own). */
function rorder_lite_apm_first_order($order) {
    $sid = rorder_lite_order_subscription_id($order);
    $sub = $sid ? rorder_lite_get_subscription($sid) : null;
    $first = $sub ? wc_get_order((int) strtok((string) $sub->order_id, ',')) : null;
    return $first ? $first : $order;
}

/** Stripe payment method type of an order paid with WooCommerce Stripe ('sepa_debit', 'ideal', ...), '' for cards and other gateways. */
function rorder_lite_apm_type($order) {
    if (!$order instanceof WC_Order) {
        return '';
    }
    $gateway = (string) $order->get_payment_method();
    if ('stripe' !== $gateway) {
        return rorder_lite_apm_gateway_type($gateway);
    }
    $type = (string) rorder_lite_apm_first_order($order)->get_meta('_stripe_upe_payment_type');
    return 'card' === $type ? '' : $type;
}

function rorder_lite_apm_is_sepa($order) {
    return in_array(rorder_lite_apm_type($order), RORDER_LITE_APM_SEPA, true);
}

/* ---------------------------------------------------------------- Sign-up: PaymentMethod, customer, mandate */

/**
 * What to store for a SEPA-family signup, from the signup PaymentIntent (latest_charge expanded). Pure.
 *
 * @param string     $type      Stripe type of the signup order.
 * @param array|null $intent    PaymentIntent, null when Stripe gave no answer.
 * @param string     $source_id The order's _stripe_source_id.
 * @return array|null payment_method, customer, mandate; null while nothing reusable is verified.
 */
function rorder_lite_apm_mandate_from_intent($type, $intent, $source_id) {
    $intent = is_array($intent) ? $intent : array();
    $details = isset($intent['latest_charge']['payment_method_details']) && is_array($intent['latest_charge']['payment_method_details']) ? $intent['latest_charge']['payment_method_details'] : array();
    $dtype = isset($details['type']) ? (string) $details['type'] : '';
    $pm = '';
    $mandate = '';
    if ('sepa_debit' === $dtype) {
        $pm = isset($intent['payment_method']) && is_string($intent['payment_method']) ? $intent['payment_method'] : (string) $source_id;
        $mandate = isset($details['sepa_debit']['mandate']) ? (string) $details['sepa_debit']['mandate'] : '';
    } elseif ('' !== $dtype && !empty($details[$dtype]['generated_sepa_debit']) && is_string($details[$dtype]['generated_sepa_debit'])) {
        $pm = $details[$dtype]['generated_sepa_debit']; // the reusable SEPA method, never the one-off iDEAL/Bancontact one
        $mandate = isset($details[$dtype]['generated_sepa_debit_mandate']) ? (string) $details[$dtype]['generated_sepa_debit_mandate'] : '';
    } elseif ('sepa_debit' === $type) {
        $pm = (string) $source_id; // no answer from Stripe: a SEPA Direct Debit signup was paid with the reusable method itself
    }
    if (0 !== strpos($pm, 'pm_')) {
        return null; // nothing verified yet (iDEAL/Bancontact), or a legacy Source (src_) PaymentIntents cannot debit
    }
    return array(
        'payment_method' => $pm,
        'customer'       => isset($intent['customer']) && is_string($intent['customer']) ? $intent['customer'] : '',
        'mandate'        => $mandate,
    );
}

/** Read and store the SEPA method, customer and mandate of a subscription. True once stored. */
function rorder_lite_apm_capture($sid, $order) {
    $type = $order ? rorder_lite_apm_type($order) : '';
    if (!in_array($type, RORDER_LITE_APM_SEPA, true)) {
        return false;
    }
    $intent_id = (string) $order->get_meta('_stripe_intent_id');
    $intent = '' !== $intent_id ? rorder_lite_fp_stripe_api('GET', 'payment_intents/' . rawurlencode($intent_id) . '?expand[]=latest_charge') : null;
    $setup_id = (string) $order->get_meta('_stripe_setup_intent');
    if ('' === $intent_id && '' !== $setup_id) {
        // A $0 trial signup: WooCommerce Stripe saved the method through a SetupIntent; read its attempt like a charge.
        $si = rorder_lite_fp_stripe_api('GET', 'setup_intents/' . rawurlencode($setup_id) . '?expand[]=latest_attempt');
        $details = is_array($si) && isset($si['latest_attempt']['payment_method_details']) && is_array($si['latest_attempt']['payment_method_details']) ? $si['latest_attempt']['payment_method_details'] : null;
        if ($details && isset($details['type']) && 'sepa_debit' === $details['type'] && !empty($si['mandate']) && is_string($si['mandate'])) {
            $details['sepa_debit'] = array('mandate' => $si['mandate']);
        }
        $intent = $details ? array('payment_method' => isset($si['payment_method']) ? $si['payment_method'] : '', 'customer' => isset($si['customer']) ? $si['customer'] : '', 'latest_charge' => array('payment_method_details' => $details)) : null;
    }
    $found = rorder_lite_apm_mandate_from_intent($type, is_array($intent) ? $intent : null, (string) $order->get_meta('_stripe_source_id'));
    if (!$found) {
        return false;
    }
    $customer = '' !== $found['customer'] ? $found['customer'] : (string) $order->get_meta('_stripe_customer_id');
    reordere_update_subscription_meta($sid, 'rorder_lite_apm_pm', $found['payment_method']);
    reordere_update_subscription_meta($sid, 'rorder_lite_apm_customer', $customer);
    reordere_update_subscription_meta($sid, 'rorder_lite_apm_mandate', $found['mandate']);
    /* translators: 1: payment method id, 2: mandate id or "-" */
    rorder_lite_add_note($sid, sprintf(__('Stripe SEPA Direct Debit saved for renewals: payment method %1$s, mandate %2$s.', 'reordere-lite-subcriptions-for-woocommerce'), $found['payment_method'], '' !== $found['mandate'] ? $found['mandate'] : '-'), 'payment');
    return true;
}

add_action('rorder_lite_subscription_created', function ($sid, $order_id) {
    $order = wc_get_order($order_id);
    if ($order && rorder_lite_apm_is_sepa($order) && !rorder_lite_apm_capture($sid, $order)) {
        rorder_lite_add_note($sid, __('Stripe has not confirmed a reusable SEPA mandate for this subscription yet; it is looked up again before each renewal (a payment link is sent while there is none).', 'reordere-lite-subcriptions-for-woocommerce'), 'payment');
    }
}, 10, 2);

/** The stored SEPA method, customer and mandate of a subscription (empty strings while unknown). */
function rorder_lite_apm_sub_mandate($sid) {
    static $tried = array(); // one Stripe lookup per request
    if ($sid && empty($tried[$sid]) && '' === (string) reordere_get_subscription_meta($sid, 'rorder_lite_apm_pm', '')) {
        $tried[$sid] = true;
        $sub = rorder_lite_get_subscription($sid);
        rorder_lite_apm_capture($sid, $sub ? wc_get_order((int) strtok((string) $sub->order_id, ',')) : null);
    }
    return array(
        'payment_method' => $sid ? (string) reordere_get_subscription_meta($sid, 'rorder_lite_apm_pm', '') : '',
        'customer'       => $sid ? (string) reordere_get_subscription_meta($sid, 'rorder_lite_apm_customer', '') : '',
        'mandate'        => $sid ? (string) reordere_get_subscription_meta($sid, 'rorder_lite_apm_mandate', '') : '',
    );
}

/* ---------------------------------------------------------------- Renewal charge */

// The renewal engine charges only "stripe" and "razorpay": a SEPA-family split gateway is charged by the Stripe helper.
add_filter('rorder_lite_renewal_payment_method', function ($method, $order) {
    return in_array(rorder_lite_apm_gateway_type($method), RORDER_LITE_APM_SEPA, true) ? 'stripe' : $method;
}, 5, 2);

/** Gateway ids WooCommerce Stripe saves a type's SEPA token under. */
function rorder_lite_apm_token_gateways($type) {
    $map = array('sepa_debit' => array('stripe_sepa_debit', 'stripe_sepa'), 'ideal' => array('stripe_ideal'), 'bancontact' => array('stripe_bancontact'));
    return isset($map[$type]) ? $map[$type] : array();
}

add_filter('rorder_lite_stripe_token_gateways', function ($gateways, $order) {
    return array_merge((array) $gateways, rorder_lite_apm_token_gateways(rorder_lite_apm_type($order)));
}, 10, 2);

// The method charged: a card chosen since signup (My Account) is kept; otherwise the verified SEPA method only.
add_filter('rorder_lite_stripe_authorised_method', function ($authorised, $sid, $order) {
    if (!$sid || '' !== rorder_lite_fp_sub_card($sid) || !rorder_lite_apm_is_sepa($order)) {
        return $authorised;
    }
    $own = rorder_lite_apm_sub_mandate($sid);
    return '' !== $own['payment_method'] ? $own['payment_method'] : 'none'; // 'none' matches no token: payment link, never a default card
}, 20, 3);

/** The renewal PaymentIntent as a merchant-initiated SEPA Direct Debit on the stored mandate. */
function rorder_lite_apm_intent_body($body, $order) {
    if (!rorder_lite_apm_is_sepa($order)) {
        return $body;
    }
    $own = rorder_lite_apm_sub_mandate(rorder_lite_order_subscription_id($order));
    if ('' === $own['payment_method'] || !isset($body['payment_method']) || $body['payment_method'] !== $own['payment_method']) {
        return $body; // not the mandate (a card the customer chose since)
    }
    unset($body['automatic_payment_methods[enabled]'], $body['automatic_payment_methods[allow_redirects]']);
    $body['payment_method_types[]'] = 'sepa_debit';
    if ('' !== $own['mandate']) {
        $body['mandate'] = $own['mandate'];
    }
    if ('' !== $own['customer']) {
        $body['customer'] = $own['customer'];
    }
    return $body;
}
add_filter('rorder_lite_stripe_renewal_intent_body', 'rorder_lite_apm_intent_body', 10, 2);

/** SEPA-family gateways renewed automatically (iDEAL/Bancontact only when WooCommerce Stripe saves them as SEPA). */
function rorder_lite_apm_gateway_ids() {
    if (!function_exists('woocommerce_gateway_stripe') && !class_exists('WC_Stripe')) {
        return array();
    }
    $s = get_option('woocommerce_stripe_settings');
    $s = is_array($s) ? $s : array();
    if (isset($s['saved_cards']) && 'no' === $s['saved_cards']) {
        return array(); // WooCommerce Stripe saves nothing for renewals
    }
    $ids = array('stripe_sepa_debit');
    foreach (array('ideal', 'bancontact') as $type) {
        // Per-method setting (WooCommerce Stripe 10+), else the shared one of 9.x.
        $on = isset($s['sepa_tokens_for_' . $type]) ? $s['sepa_tokens_for_' . $type] : (isset($s['sepa_tokens_for_other_methods']) ? $s['sepa_tokens_for_other_methods'] : 'no');
        if ('yes' === $on) {
            $ids[] = 'stripe_' . $type;
        }
    }
    return $ids;
}
add_filter('rorder_lite_auto_gateways', function ($ids) {
    return array_merge((array) $ids, rorder_lite_apm_gateway_ids());
});

/*
 * Stripe Checkout Sessions (Adaptive Pricing) cannot save iDEAL/Bancontact as SEPA mandates: subscription carts use
 * the regular payment element.
 */
add_filter('wc_stripe_is_adaptive_pricing_supported', function ($supported) {
    return $supported && !(function_exists('rorder_cart_has_subscription') && function_exists('WC') && WC()->cart && rorder_cart_has_subscription());
});

/* ---------------------------------------------------------------- Processing debits */

/** The intent still processing on an on-hold, unpaid order ('' = none, or the order's current Stripe intent is another one). */
function rorder_lite_apm_processing_intent($order) {
    $id = $order && !$order->is_paid() && $order->has_status('on-hold') ? (string) $order->get_meta('_rorder_lite_stripe_processing') : '';
    return '' !== $id && $id === (string) $order->get_meta('_stripe_intent_id') ? $id : ''; // a payment made since (pay page) owns the order
}

function rorder_lite_apm_schedule_poll($order_id, $check, $intent_id) {
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    if ($check > 16 || !function_exists('as_schedule_single_action')) {
        $note = __('The Stripe debit is still processing after 15 days; check the payment in the Stripe dashboard.', 'reordere-lite-subcriptions-for-woocommerce');
        $order->add_order_note($note);
        $sid = rorder_lite_order_subscription_id($order);
        if ($sid) {
            rorder_lite_add_note($sid, sprintf('#%d: %s', $order_id, $note), 'payment');
        }
        return;
    }
    as_schedule_single_action(time() + (1 === (int) $check ? HOUR_IN_SECONDS : DAY_IN_SECONDS), 'rorder_lite_apm_poll', array((int) $order_id, (int) $check, (string) $intent_id), RORDER_LITE_FP_AS_GROUP);
}

add_action('rorder_lite_stripe_payment_processing', function ($order, $intent) {
    $sid = rorder_lite_order_subscription_id($order);
    if ($sid) {
        /* translators: %d: order id */
        rorder_lite_add_note($sid, sprintf(__('Renewal order #%d: the Stripe debit is processing; the order stays on hold until Stripe confirms it.', 'reordere-lite-subcriptions-for-woocommerce'), $order->get_id()), 'payment');
    }
    rorder_lite_apm_schedule_poll($order->get_id(), 1, isset($intent['id']) ? (string) $intent['id'] : '');
}, 10, 2);

/** The debit's charge (expanded latest_charge) went through and is not refunded or disputed. Pure. */
function rorder_lite_apm_charge_settled($charge) {
    return is_array($charge) && isset($charge['status']) && 'succeeded' === $charge['status'] && !empty($charge['paid'])
        && empty($charge['refunded']) && empty($charge['amount_refunded']) && empty($charge['disputed']);
}

/** Read-only status check of a processing debit: settles the order when Stripe has an outcome, never charges. */
function rorder_lite_apm_poll($order_id, $check = 1, $expected = '') {
    $order = wc_get_order($order_id);
    if ('' === rorder_lite_apm_processing_intent($order)) {
        return; // settled already (webhook, admin)
    }
    $sid = rorder_lite_order_subscription_id($order);
    if ($sid && !rorder_lock_subscription($sid)) {
        as_schedule_single_action(time() + 10 * MINUTE_IN_SECONDS, 'rorder_lite_apm_poll', array((int) $order_id, (int) $check, (string) $expected), RORDER_LITE_FP_AS_GROUP);
        return;
    }
    try {
        // Read under the lock: a retry may have replaced the debit this check was scheduled for.
        $intent_id = rorder_lite_apm_processing_intent(rorder_lite_fresh_order($order_id));
        if ('' === $intent_id || ('' !== (string) $expected && $intent_id !== (string) $expected)) {
            return;
        }
        $intent = rorder_lite_fp_stripe_api('GET', 'payment_intents/' . rawurlencode($intent_id) . '?expand[]=latest_charge');
        $order = rorder_lite_fresh_order($order_id);
        if (rorder_lite_apm_processing_intent($order) !== $intent_id) {
            return; // settled or replaced (webhook) while Stripe was asked
        }
        $status = is_array($intent) && isset($intent['id'], $intent['status']) && $intent['id'] === $intent_id ? (string) $intent['status'] : '';
        $charge = 'succeeded' === $status && isset($intent['latest_charge']) && is_array($intent['latest_charge']) ? $intent['latest_charge'] : null;
        if ('succeeded' === $status && !rorder_lite_apm_charge_settled($charge)) {
            // A PaymentIntent stays "succeeded" after its debit is refunded or disputed: never record that as paid.
            $order->delete_meta_data('_rorder_lite_stripe_processing');
            $order->save_meta_data();
            /* translators: %s: Stripe payment id */
            rorder_lite_fp_stop_for_review($order, $sid, sprintf(__('Stripe reports debit %s as succeeded, but its charge is refunded, disputed or unreadable.', 'reordere-lite-subcriptions-for-woocommerce'), $intent_id));
        } elseif ('succeeded' === $status) {
            $order->delete_meta_data('_rorder_lite_stripe_processing');
            $order->update_meta_data('_stripe_charge_captured', 'yes'); // as the immediate-success path: WooCommerce Stripe refunds need it
            $order->save_meta_data();
            $order->payment_complete(isset($charge['id']) && is_string($charge['id']) ? $charge['id'] : $intent_id);
            /* translators: %s: Stripe payment id */
            $order->add_order_note(sprintf(__('Stripe debit %s succeeded.', 'reordere-lite-subcriptions-for-woocommerce'), $intent_id));
        } elseif (in_array($status, array('requires_payment_method', 'canceled'), true)) {
            $order->delete_meta_data('_rorder_lite_stripe_processing');
            $order->save_meta_data();
            /* translators: %s: Stripe payment id */
            $order->update_status('failed', sprintf(__('Stripe debit %s failed.', 'reordere-lite-subcriptions-for-woocommerce'), $intent_id)); // Lite's retry rules take over
        } else {
            rorder_lite_apm_schedule_poll($order_id, (int) $check + 1, $intent_id); // still processing, or no answer
        }
    } finally {
        if ($sid) {
            rorder_unlock_subscription($sid);
        }
    }
}
add_action('rorder_lite_apm_poll', 'rorder_lite_apm_poll', 10, 3);

/* ---------------------------------------------------------------- Admin */

add_action('rorder_admin_subscription_details', function ($sid) {
    $sub = current_user_can('manage_woocommerce') ? rorder_lite_get_subscription($sid) : null;
    $first = $sub ? wc_get_order((int) strtok((string) $sub->order_id, ',')) : null;
    $type = $first ? rorder_lite_apm_type($first) : '';
    if (!in_array($type, RORDER_LITE_APM_SEPA, true)) {
        return;
    }
    $labels = array('sepa_debit' => 'SEPA Direct Debit', 'ideal' => 'iDEAL', 'bancontact' => 'Bancontact');
    $pm = (string) reordere_get_subscription_meta($sid, 'rorder_lite_apm_pm', '');
    $mandate = (string) reordere_get_subscription_meta($sid, 'rorder_lite_apm_mandate', '');
    echo '<div class="postbox" style="margin-top:16px"><h2 class="hndle" style="padding:8px 12px">' . esc_html__('Stripe renewals', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><div class="inside">';
    if ('' !== rorder_lite_fp_sub_card($sid)) {
        echo '<p>' . esc_html__('Renewals are charged to the card chosen for this subscription.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    } elseif ('' === $pm) {
        /* translators: %s: payment method name */
        echo '<p>' . esc_html(sprintf(__('Paid with %s, but Stripe has not confirmed a reusable SEPA mandate yet: renewals send a payment link. For iDEAL and Bancontact turn on "Save as SEPA" for that method in the Stripe settings, and keep saved payment methods on.', 'reordere-lite-subcriptions-for-woocommerce'), $labels[$type])) . '</p>';
    } else {
        /* translators: 1: payment method name, 2: payment method id, 3: mandate id */
        echo '<p>' . esc_html(sprintf(__('Paid with %1$s; renewals are charged as SEPA Direct Debit. Payment method %2$s, mandate %3$s.', 'reordere-lite-subcriptions-for-woocommerce'), $labels[$type], $pm, '' !== $mandate ? $mandate : '-')) . '</p>';
    }
    echo '</div></div>';
});
