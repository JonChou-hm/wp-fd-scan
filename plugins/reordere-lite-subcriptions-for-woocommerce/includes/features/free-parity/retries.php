<?php
/**
 * Failed-payment retries and grace period (Stripe). When an automatic Stripe renewal charge fails, the same
 * renewal order is charged again up to N times at a set interval (ReordeRe > Billing & renewals). The
 * subscription stays active meanwhile (the grace period) and the customer is emailed after each failed
 * attempt with a pay link. After the last attempt the subscription goes on hold (no more renewals) and the
 * customer is emailed; paying the renewal makes it active again. The "Expire after an unpaid renewal" setting
 * (Customer & emails) can then end it for good. PayPal Payments renewals are retried the same way (a new PayPal
 * attempt only after PayPal confirmed the previous one declined). Razorpay token renewals are not retried.
 *
 * Never twice:
 * - each attempt runs under the per-subscription lock and the WooCommerce Stripe Gateway's own order payment
 *   lock (the one its pay-page checkout takes), on a fresh copy of the order, only while it is failed and unpaid;
 * - the PaymentIntent last attached to the order (an earlier attempt, or the customer on the pay page) is read
 *   from Stripe first: paid is recorded, in-progress waits, an abandoned confirmation is cancelled;
 * - an attempt that got no answer from Stripe is sent again with the same idempotency key (Stripe returns its
 *   first result) instead of becoming a new attempt;
 * - the attempt number is saved on the order before the charge and is part of the idempotency key.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RORDER_LITE_FP_RETRY_HOOK', 'rorder_lite_retry_renewal');
define('RORDER_LITE_FP_RECONCILE_HOOK', 'rorder_lite_reconcile_renewal');
define('RORDER_LITE_FP_AS_GROUP', 'reordere-lite');
define('RORDER_LITE_FP_MAX_WAITS', 24);

/** Gateways whose declined automatic renewals are retried (Stripe with its SEPA-family split gateways, and PayPal through PayPal Payments). */
function rorder_lite_fp_retry_gateways() {
    return array_merge(array('stripe', 'stripe_sepa_debit', 'stripe_ideal', 'stripe_bancontact'), Rorder_Paypal_Payment_Helper::GATEWAYS);
}

/** The renewal order was charged automatically by the renewal engine (set when it is charged). */
function rorder_lite_fp_was_auto_charged($order) {
    return 'yes' === $order->get_meta('_rorder_lite_auto_charge');
}

/** Schedule an action for an order once (pending ones only: a running action schedules its successor itself). */
function rorder_lite_fp_schedule($hook, $order_id, $when) {
    if (!function_exists('as_schedule_single_action') || !function_exists('as_get_scheduled_actions')) {
        return;
    }
    if (as_get_scheduled_actions(array('hook' => $hook, 'args' => array((int) $order_id), 'group' => RORDER_LITE_FP_AS_GROUP, 'status' => 'pending', 'per_page' => 1), 'ids')) {
        return;
    }
    as_schedule_single_action((int) $when, $hook, array((int) $order_id), RORDER_LITE_FP_AS_GROUP);
}

function rorder_lite_fp_schedule_retry($order_id, $when) {
    rorder_lite_fp_schedule(RORDER_LITE_FP_RETRY_HOOK, $order_id, $when);
}

function rorder_lite_fp_unschedule_retry($order_id) {
    if (function_exists('as_unschedule_all_actions')) {
        as_unschedule_all_actions(RORDER_LITE_FP_RETRY_HOOK, array((int) $order_id), RORDER_LITE_FP_AS_GROUP);
    }
}

/* ---------------------------------------------------------------- Order status changes */

add_action('woocommerce_order_status_changed', function ($order_id, $from, $to, $order) {
    if ($order instanceof WC_Order && in_array($to, array('failed', 'processing', 'completed', 'cancelled', 'refunded'), true) && rorder_lite_order_subscription_id($order)) {
        rorder_lite_fp_reconcile((int) $order_id);
    }
}, 25, 4);
add_action(RORDER_LITE_FP_RECONCILE_HOOK, 'rorder_lite_fp_reconcile');

// While a charge Stripe has not answered is being settled, the order is never payable (pay page, My Account).
add_filter('woocommerce_order_needs_payment', function ($needs, $order) {
    return $needs && $order instanceof WC_Order && $order->get_meta('_rorder_lite_stripe_unknown') ? false : $needs;
}, 30, 2);
add_action('before_woocommerce_pay', function () {
    $order_id = absint(get_query_var('order-pay'));
    $order = $order_id ? wc_get_order($order_id) : null;
    if ($order && $order->get_meta('_rorder_lite_stripe_unknown')) {
        wc_print_notice(__('A payment for this order is being confirmed with Stripe. Please check back later; you will be emailed if anything is needed.', 'reordere-lite-subcriptions-for-woocommerce'), 'notice');
    }
});

// Stripe gave no answer to a charge (the order is on hold, not payable): send the same request again soon.
add_action('rorder_lite_stripe_charge_unknown', function ($order) {
    $sid = rorder_lite_order_subscription_id($order);
    if ($sid) {
        rorder_lite_fp_schedule_retry($order->get_id(), time() + 15 * MINUTE_IN_SECONDS);
        /* translators: %d: order id */
        rorder_lite_add_note($sid, sprintf(__('Renewal order #%d: Stripe did not confirm the charge. The order is on hold and the same request is sent again in 15 minutes to get its result; no new charge is made.', 'reordere-lite-subcriptions-for-woocommerce'), $order->get_id()), 'payment');
    }
});

/**
 * React to the current state of a renewal order, under the subscription lock (re-entrant inside the renewal
 * that already holds it). Busy: tried again in a minute, nothing is changed without the lock.
 */
function rorder_lite_fp_reconcile($order_id) {
    $order = wc_get_order((int) $order_id);
    $sid = $order ? rorder_lite_order_subscription_id($order) : 0;
    if (!$sid) {
        return;
    }
    if (!rorder_lock_subscription($sid, 10)) {
        rorder_lite_fp_schedule(RORDER_LITE_FP_RECONCILE_HOOK, $order_id, time() + MINUTE_IN_SECONDS);
        return;
    }
    try {
        $order = rorder_lite_fresh_order((int) $order_id);
        $sub = rorder_lite_get_subscription($sid);
        if (!$order || !$sub) {
            return;
        }
        if ($order->has_status('failed') && !$order->is_paid()) {
            // First decline of a charge the renewal engine made (not a payment the customer tried on the pay page).
            if (rorder_lite_fp_was_auto_charged($order) && in_array($order->get_payment_method(), rorder_lite_fp_retry_gateways(), true) && 'active' === $sub->sub_status) {
                rorder_lite_fp_after_failure($order, $sub);
            }
            return;
        }
        if (!$order->has_status(array('processing', 'completed', 'cancelled', 'refunded'))) {
            return;
        }
        rorder_lite_fp_unschedule_retry($order_id);
        if ($order->is_paid() && 'on-hold' === $sub->sub_status && (int) reordere_get_subscription_meta($sid, 'rorder_lite_hold_order', 0) === (int) $order_id) {
            /* translators: %d: order id */
            if (rorder_lite_set_subscription_status($sid, 'active', sprintf(__('Renewal order #%d was paid: subscription active again.', 'reordere-lite-subcriptions-for-woocommerce'), $order_id), 'on-hold')) {
                reordere_delete_subscription_meta($sid, 'rorder_lite_hold_order');
            }
        }
    } finally {
        rorder_unlock_subscription($sid);
    }
}

/** Schedule the next attempt, or put the subscription on hold after the last one. Caller holds the lock. */
function rorder_lite_fp_after_failure($order, $sub) {
    $done = (int) $order->get_meta('_rorder_lite_retries');
    // Each declined attempt is handled once (the status hook and the retry itself both report it).
    if ('a' . $done === (string) $order->get_meta('_rorder_lite_failure_handled')) {
        return;
    }
    $order->update_meta_data('_rorder_lite_failure_handled', 'a' . $done);
    $order->save_meta_data();
    $max = (int) rorder_lite_fp_setting('retry_count');
    $pay_url = $order->get_checkout_payment_url();
    if ('retry' === rorder_lite_fp_after_failure_action($done, $max)) {
        $when = time() + rorder_lite_fp_retry_delay(rorder_lite_fp_setting('retry_interval'), rorder_lite_fp_setting('retry_unit'));
        rorder_lite_fp_schedule_retry($order->get_id(), $when);
        rorder_lite_add_note($sub->id, sprintf(
            /* translators: 1: order id, 2: attempt number, 3: number of attempts, 4: date */
            __('Renewal order #%1$d: payment attempt %2$d of %3$d failed. Next attempt on %4$s; the subscription stays active until then.', 'reordere-lite-subcriptions-for-woocommerce'),
            $order->get_id(),
            $done + 1,
            $max + 1,
            wp_date(wc_date_format() . ' ' . wc_time_format(), $when)
        ), 'payment');
        // Queued: sent at the end of the request, after the renewal has moved the next payment date.
        rorder_lite_queue_email('Rorder_Lite_Email_Payment_Failed', $sub->id, array('amount' => $order->get_total(), 'retry_date' => $when, 'pay_url' => $pay_url));
        do_action('rorder_lite_renewal_payment_failed', (int) $sub->id, (int) $order->get_id(), $done + 1, $when);
        return;
    }
    rorder_lite_fp_hold($order, $sub, $done + 1);
}

function rorder_lite_fp_hold($order, $sub, $attempts) {
    rorder_lite_fp_unschedule_retry($order->get_id());
    /* translators: 1: order id, 2: number of attempts */
    $note = sprintf(__('Renewal order #%1$d was not paid after %2$d payment attempts: subscription put on hold. Paying the order makes it active again.', 'reordere-lite-subcriptions-for-woocommerce'), $order->get_id(), $attempts);
    if (rorder_lite_set_subscription_status($sub->id, 'on-hold', $note, 'active')) {
        reordere_update_subscription_meta($sub->id, 'rorder_lite_hold_order', $order->get_id());
        rorder_lite_drop_queued_renewals($sub->id);
        rorder_lite_queue_email('Rorder_Lite_Email_On_Hold', $sub->id, array('amount' => $order->get_total(), 'pay_url' => $order->get_checkout_payment_url()));
        do_action('rorder_lite_renewal_payment_on_hold', (int) $sub->id, (int) $order->get_id());
    }
}

/** Stop automatic retries for a person to look at (logged, store emailed). */
function rorder_lite_fp_stop_for_review($order, $sid, $why) {
    rorder_lite_fp_unschedule_retry($order->get_id());
    /* translators: 1: order id, 2: reason */
    $note = sprintf(__('Payment retries of renewal order #%1$d stopped for review: %2$s No charge was made. Check the payment in Stripe, then mark the order paid or let the customer pay it from the payment link.', 'reordere-lite-subcriptions-for-woocommerce'), $order->get_id(), $why);
    rorder_lite_add_note($sid, $note, 'payment');
    $order->add_order_note($note);
    rorder_lite_queue_email('Rorder_Lite_Email_Admin_Attention', $sid, array('note' => $note));
}

/** Try again later without counting an attempt; after too many waits, stop for review. */
function rorder_lite_fp_postpone($order, $sid, $why) {
    $waits = (int) $order->get_meta('_rorder_lite_retry_waits') + 1;
    $order->update_meta_data('_rorder_lite_retry_waits', $waits);
    $order->save_meta_data();
    if ($waits > RORDER_LITE_FP_MAX_WAITS) {
        rorder_lite_fp_stop_for_review($order, $sid, $why);
        return;
    }
    rorder_lite_fp_schedule_retry($order->get_id(), time() + HOUR_IN_SECONDS);
    /* translators: 1: order id, 2: reason */
    rorder_lite_add_note($sid, sprintf(__('Payment retry of renewal order #%1$d postponed by an hour: %2$s', 'reordere-lite-subcriptions-for-woocommerce'), $order->get_id(), $why), 'payment');
}

/* ---------------------------------------------------------------- One retry */

add_action(RORDER_LITE_FP_RETRY_HOOK, 'rorder_lite_fp_run_retry');

function rorder_lite_fp_run_retry($order_id) {
    $order = wc_get_order((int) $order_id);
    $sid = $order ? rorder_lite_order_subscription_id($order) : 0;
    if (!$sid) {
        return;
    }
    if (!rorder_lock_subscription($sid, 0)) {
        rorder_lite_fp_schedule_retry($order_id, time() + 5 * MINUTE_IN_SECONDS); // a renewal or customer action is running
        return;
    }
    $stripe_lock = null;
    try {
        $order = rorder_lite_fresh_order((int) $order_id);
        $sub = rorder_lite_get_subscription($sid);
        $unknown = $order ? (int) $order->get_meta('_rorder_lite_stripe_unknown') : 0;
        // Failed, or on hold while an unanswered charge is checked.
        if (!$order || $order->is_paid() || !($order->has_status('failed') || ($unknown && $order->has_status('on-hold'))) || !$sub || 'active' !== $sub->sub_status || !in_array($order->get_payment_method(), rorder_lite_fp_retry_gateways(), true)) {
            return; // paid, cancelled, on hold or stopped in the meantime
        }
        if (!$unknown && (!rorder_lite_fp_is_auto($sub) || 'manual' === rorder_lite_fp_renewal_mode($sub))) {
            rorder_lite_add_note($sid, sprintf(
                /* translators: %d: order id */
                __('Payment retries of renewal order #%d stopped: the subscription no longer renews automatically. The customer can pay it from the payment link.', 'reordere-lite-subcriptions-for-woocommerce'),
                $order->get_id()
            ), 'payment');
            return;
        }
        // The gateway's order lock: its pay-page checkout and webhooks take the same one. PayPal: the helper's own
        // order lock and open-attempt check (an attempt PayPal has not settled is never sent again as a new one).
        if (0 === strpos($order->get_payment_method(), 'stripe') && class_exists('WC_Stripe_Order_Helper') && method_exists('WC_Stripe_Order_Helper', 'get_instance')) {
            $helper = WC_Stripe_Order_Helper::get_instance();
            if (method_exists($helper, 'lock_order_payment')) {
                if ($helper->lock_order_payment($order)) {
                    rorder_lite_fp_schedule_retry($order_id, time() + 10 * MINUTE_IN_SECONDS);
                    return; // the customer is paying it right now
                }
                $stripe_lock = $helper;
            }
        }
        // Read the order again now that the lock is held: the pay page may have attached a payment just before.
        $order = rorder_lite_fresh_order((int) $order_id);
        $unknown = $order ? (int) $order->get_meta('_rorder_lite_stripe_unknown') : 0;
        if (!$order || $order->is_paid() || !($order->has_status('failed') || ($unknown && $order->has_status('on-hold'))) || !in_array($order->get_payment_method(), rorder_lite_fp_retry_gateways(), true)) {
            return;
        }
        if ($unknown) {
            // Same attempt, same idempotency key: Stripe returns the first request's result (keys last 24 hours).
            if (time() - $unknown > 20 * HOUR_IN_SECONDS) {
                rorder_lite_fp_stop_for_review($order, $sid, __('Stripe did not answer an earlier charge request and its result can no longer be read safely.', 'reordere-lite-subcriptions-for-woocommerce'));
                return;
            }
            /* translators: %d: order id */
            rorder_lite_add_note($sid, sprintf(__('Renewal order #%d: sending the unanswered charge request again to get its result.', 'reordere-lite-subcriptions-for-woocommerce'), $order->get_id()), 'payment');
        } else {
            $intent_id = (string) $order->get_meta('_stripe_intent_id');
            $intent = null;
            if ('' !== $intent_id) {
                $intent = rorder_lite_fp_stripe_api('GET', 'payment_intents/' . rawurlencode($intent_id));
                if (is_wp_error($intent)) {
                    rorder_lite_fp_postpone($order, $sid, sprintf(/* translators: %s: error */ __('Stripe could not be asked about the earlier payment (%s).', 'reordere-lite-subcriptions-for-woocommerce'), $intent->get_error_message()));
                    return;
                }
            }
            $act = rorder_lite_fp_intent_action($intent);
            if ('paid' === $act) {
                $order->payment_complete(sanitize_text_field($intent['id']));
                /* translators: %s: Stripe payment id */
                $order->add_order_note(sprintf(__('Stripe payment %s of this renewal had succeeded: recorded as paid, no new charge.', 'reordere-lite-subcriptions-for-woocommerce'), sanitize_text_field($intent['id'])));
                return;
            }
            if ('wait' === $act) {
                rorder_lite_fp_postpone($order, $sid, __('a Stripe payment of this order is still in progress.', 'reordere-lite-subcriptions-for-woocommerce'));
                return;
            }
            $done = (int) $order->get_meta('_rorder_lite_retries');
            $max = (int) rorder_lite_fp_setting('retry_count');
            if ($done >= $max) {
                rorder_lite_fp_hold($order, $sub, $done + 1); // retries were lowered or turned off since this one was scheduled
                return;
            }
            $order->update_meta_data('_rorder_lite_retries', $done + 1); // saved before the charge: part of its idempotency key
            $order->save();
            /* translators: 1: attempt, 2: attempts, 3: order id */
            rorder_lite_add_note($sid, sprintf(__('Payment retry %1$d of %2$d for renewal order #%3$d.', 'reordere-lite-subcriptions-for-woocommerce'), $done + 1, $max, $order->get_id()), 'payment');
        }
        $controller = new Rorder_Payments_Controller();
        $result = $controller->rorder_ts_charge_customers(rorder_get_subscription_renewal_payment_method($sid), $order->get_id());
        $order = rorder_lite_fresh_order((int) $order_id);
        if ($order && is_wp_error($result) && 'paypal_busy' === $result->get_error_code()) {
            // The customer is paying it (or PayPal settles it) right now: nothing was sent, try again later uncounted.
            $order->update_meta_data('_rorder_lite_retries', max(0, (int) $order->get_meta('_rorder_lite_retries') - 1));
            $order->save_meta_data();
            rorder_lite_fp_schedule_retry($order_id, time() + 10 * MINUTE_IN_SECONDS);
        } elseif ($order && is_wp_error($result) && 'unknown_unreplayable' === $result->get_error_code()) {
            rorder_lite_fp_stop_for_review($order, $sid, __('the unanswered Stripe request could not be sent again unchanged (the Stripe test/live mode changed).', 'reordere-lite-subcriptions-for-woocommerce'));
        } elseif ($order && !$order->is_paid() && $order->has_status('failed')) {
            rorder_lite_fp_after_failure($order, rorder_lite_get_subscription($sid));
        } elseif ($order && $order->get_meta('_rorder_lite_stripe_unknown') && time() - (int) $order->get_meta('_rorder_lite_stripe_unknown') > 20 * HOUR_IN_SECONDS) {
            rorder_lite_fp_unschedule_retry($order_id); // still unanswered and the key is about to expire
            rorder_lite_fp_stop_for_review($order, $sid, __('Stripe did not answer the charge request for 20 hours.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
    } finally {
        $fresh = $stripe_lock ? rorder_lite_fresh_order((int) $order_id) : null;
        if ($fresh) {
            $stripe_lock->unlock_order_payment($fresh);
        }
        rorder_unlock_subscription($sid);
    }
}

// Leaving "on hold" by any other path ends the link to that renewal.
add_action('rorder_lite_subscription_status_changed', function ($id, $old) {
    if ('on-hold' === $old) {
        reordere_delete_subscription_meta($id, 'rorder_lite_hold_order');
    }
}, 9, 2);

/** Next scheduled retry of a subscription's latest renewal (timestamp), or 0. */
function rorder_lite_fp_next_retry($sub) {
    $ids = rorder_lite_order_ids($sub);
    if (count($ids) < 2 || !function_exists('as_next_scheduled_action')) {
        return 0;
    }
    $next = as_next_scheduled_action(RORDER_LITE_FP_RETRY_HOOK, array((int) end($ids)), RORDER_LITE_FP_AS_GROUP);
    return is_int($next) ? $next : 0;
}
