<?php
/**
 * Free-plan parity (Lite 1.2.0): free trials per plan, Stripe card saving for subscriptions, failed-payment
 * retries with on-hold and emails, manual or automatic renewals, the customer's automatic-renewal switch,
 * renewal price following the product, a per-product subscription limit, changing the card of a
 * subscription, welcome and renewal emails, more admin editing (price, interval, renew now), shortcodes
 * and an Integrations screen. Settings: ReordeRe > Billing & renewals.
 *
 * Loaded by one require line in the main plugin file, after the storefront-admin and customer features
 * whose functions it uses.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RORDER_LITE_FP_DIR', __DIR__ . '/');

/* ---------------------------------------------------------------- Settings */

function rorder_lite_fp_defaults() {
    return array(
        'renewal_mode'      => 'auto',       // auto | manual
        'auto_renew_toggle' => 'no',         // customers may turn automatic renewal off and on
        'renewal_price'     => 'subscribed', // subscribed | current
        'retry_count'       => 3,            // 0 = no retries
        'retry_interval'    => 2,
        'retry_unit'        => 'day',        // hour | day
    );
}

function rorder_lite_fp_setting($key) {
    $saved = get_option('rorder_lite_fp_settings', array());
    if (is_array($saved) && array_key_exists($key, $saved)) {
        return $saved[$key];
    }
    $d = rorder_lite_fp_defaults();
    return isset($d[$key]) ? $d[$key] : null;
}

/** Sanitised settings from a form. Pure. */
function rorder_lite_fp_sanitize(array $in) {
    return array(
        'renewal_mode'      => isset($in['renewal_mode']) && 'manual' === $in['renewal_mode'] ? 'manual' : 'auto',
        'auto_renew_toggle' => empty($in['auto_renew_toggle']) ? 'no' : 'yes',
        'renewal_price'     => isset($in['renewal_price']) && 'current' === $in['renewal_price'] ? 'current' : 'subscribed',
        'retry_count'       => isset($in['retry_count']) ? max(0, min(10, (int) $in['retry_count'])) : 0,
        'retry_interval'    => isset($in['retry_interval']) ? max(1, min(30, (int) $in['retry_interval'])) : 1,
        'retry_unit'        => isset($in['retry_unit']) && 'hour' === $in['retry_unit'] ? 'hour' : 'day',
    );
}

/* ---------------------------------------------------------------- Shared helpers */

/** Gateways Lite charges by itself at renewal (Razorpay only with a saved token, PayPal Payments only with a saved method, see rorder_lite_fp_is_auto()). */
function rorder_lite_fp_auto_gateways() {
    return (array) apply_filters('rorder_lite_auto_gateways', array('stripe', 'razorpay', 'ppcp-gateway', 'ppcp-credit-card-gateway'));
}

/** The subscription is charged automatically at renewal (not by payment link). */
function rorder_lite_fp_is_auto($sub) {
    if (!$sub || !in_array((string) $sub->payment_mode, rorder_lite_fp_auto_gateways(), true) || '' !== rorder_lite_razorpay_id($sub->id)) {
        return false;
    }
    if (!in_array((string) $sub->payment_mode, Rorder_Paypal_Payment_Helper::GATEWAYS, true)) {
        return true;
    }
    // PayPal Payments: only when a PayPal account or card was saved for this subscription at checkout.
    $ids = rorder_lite_order_ids($sub);
    $original = $ids ? wc_get_order($ids[0]) : null;
    return $original && !in_array(Rorder_Paypal_Payment_Helper::recorded_vault_id($original, (int) $sub->user_id, (string) $sub->payment_mode), array('', 'none'), true);
}

/** Order lines of a subscription: an original order (plan meta) or a renewal (subscription id). */
function rorder_lite_fp_order_has_subscription($order) {
    $order = $order instanceof WC_Order ? $order : wc_get_order($order);
    if (!$order) {
        return false;
    }
    foreach ($order->get_items() as $item) {
        if ($item->get_meta('_subscription_id') || $item->get_meta('_subscription_period')) {
            return true;
        }
    }
    return false;
}

/** Live subscriptions of a customer to a product. */
function rorder_lite_fp_live_count($user_id, $product_id) {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}subscription_details WHERE user_id = %d AND product_id = %s AND sub_status IN ('pending', 'active', 'on-hold', 'paused', 'pending-cancel')",
        (int) $user_id,
        (string) (int) $product_id
    ));
}

/** Retry delay in seconds. Pure. */
function rorder_lite_fp_retry_delay($interval, $unit) {
    return max(1, (int) $interval) * ('hour' === $unit ? HOUR_IN_SECONDS : DAY_IN_SECONDS);
}

/**
 * What to do after a failed automatic renewal charge. Pure.
 *
 * @param int $attempts_done Retries already made (0 after the first, scheduled charge).
 * @param int $max           Retries allowed.
 * @return string 'retry' or 'hold'.
 */
function rorder_lite_fp_after_failure_action($attempts_done, $max) {
    return (int) $attempts_done < (int) $max ? 'retry' : 'hold';
}

/**
 * Stop the checkout with a message: a RouteException for the block checkout (Store API answers 400 with
 * the message), a plain Exception for the classic checkout (shown as a notice).
 */
function rorder_lite_fp_checkout_error($message) {
    if (class_exists('\\Automattic\\WooCommerce\\StoreApi\\Exceptions\\RouteException') && defined('REST_REQUEST') && REST_REQUEST) {
        throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('rorder_lite_checkout', $message, 400); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped by the caller
    }
    throw new Exception($message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped by the caller
}

/** Plain-text money for notes and emails. */
function rorder_lite_fp_money($amount, $currency = '') {
    return html_entity_decode(wp_strip_all_tags(wc_price((float) $amount, $currency ? array('currency' => $currency) : array())), ENT_QUOTES, 'UTF-8');
}

require_once __DIR__ . '/emails.php';
require_once __DIR__ . '/trials.php';
require_once __DIR__ . '/stripe.php';
require_once __DIR__ . '/retries.php';
require_once __DIR__ . '/renewals.php';
require_once __DIR__ . '/shortcodes.php';
if (is_admin()) {
    require_once __DIR__ . '/admin.php';
}
