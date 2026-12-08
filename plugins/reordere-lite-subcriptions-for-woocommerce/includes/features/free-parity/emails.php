<?php
/**
 * Emails of this feature, built on the customer feature's Rorder_Lite_Email (WooCommerce > Settings > Emails,
 * sent in the customer's language, logged on the subscription): subscription started, renewal payment
 * received, renewal payment failed (with the next attempt), on hold after the last attempt, and renewal
 * price change.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('rorder_lite_email_definitions', function ($defs) {
    $defs['Rorder_Lite_Email_Welcome'] = array(
        'id'          => 'rorder_lite_welcome',
        'title'       => __('Subscription started', 'reordere-lite-subcriptions-for-woocommerce'),
        'description' => __('Sent to the customer when a new subscription starts (also when it starts with a free trial).', 'reordere-lite-subcriptions-for-woocommerce'),
        'subject'     => __('Your {site_title} subscription has started', 'reordere-lite-subcriptions-for-woocommerce'),
        'heading'     => __('Welcome aboard', 'reordere-lite-subcriptions-for-woocommerce'),
        'body'        => __("Hi {customer_name},\n\nThank you for subscribing to {product_name}. {trial_text}Your next payment of {amount} is on {next_payment_date}. You can view or manage your subscription in your account at any time.", 'reordere-lite-subcriptions-for-woocommerce'),
    );
    $defs['Rorder_Lite_Email_Renewal_Paid'] = array(
        'id'          => 'rorder_lite_renewal_paid',
        'title'       => __('Subscription renewal payment received', 'reordere-lite-subcriptions-for-woocommerce'),
        'description' => __('Sent to the customer when a renewal is paid. Off by default, because WooCommerce already emails a receipt for each renewal order.', 'reordere-lite-subcriptions-for-woocommerce'),
        'subject'     => __('Your {site_title} subscription has renewed', 'reordere-lite-subcriptions-for-woocommerce'),
        'heading'     => __('Thank you for your payment', 'reordere-lite-subcriptions-for-woocommerce'),
        'body'        => __("Hi {customer_name},\n\nWe received your payment of {amount} for {product_name}. Your subscription continues; the next payment is on {next_payment_date}.", 'reordere-lite-subcriptions-for-woocommerce'),
        'off'         => true,
    );
    $defs['Rorder_Lite_Email_Payment_Failed'] = array(
        'id'          => 'rorder_lite_payment_failed',
        'title'       => __('Subscription renewal payment failed', 'reordere-lite-subcriptions-for-woocommerce'),
        'description' => __('Sent to the customer each time an automatic renewal payment fails and another attempt is scheduled.', 'reordere-lite-subcriptions-for-woocommerce'),
        'subject'     => __('We could not take your {site_title} subscription payment', 'reordere-lite-subcriptions-for-woocommerce'),
        'heading'     => __('Payment failed', 'reordere-lite-subcriptions-for-woocommerce'),
        'body'        => __("Hi {customer_name},\n\nWe could not take the payment of {amount} for your subscription to {product_name}. We will try your card again on {retry_date}. To keep your subscription running without interruption, you can pay now or change your card in your account.", 'reordere-lite-subcriptions-for-woocommerce'),
    );
    $defs['Rorder_Lite_Email_On_Hold'] = array(
        'id'          => 'rorder_lite_payment_on_hold',
        'title'       => __('Subscription on hold (payment failed)', 'reordere-lite-subcriptions-for-woocommerce'),
        'description' => __('Sent to the customer when the last payment attempt failed and the subscription was put on hold.', 'reordere-lite-subcriptions-for-woocommerce'),
        'subject'     => __('Your {site_title} subscription is on hold', 'reordere-lite-subcriptions-for-woocommerce'),
        'heading'     => __('Subscription on hold', 'reordere-lite-subcriptions-for-woocommerce'),
        'body'        => __("Hi {customer_name},\n\nWe could not take the renewal payment of {amount} for {product_name}, so your subscription is on hold. Pay the renewal to restart it straight away.", 'reordere-lite-subcriptions-for-woocommerce'),
    );
    $defs['Rorder_Lite_Email_Price_Change'] = array(
        'id'          => 'rorder_lite_price_change',
        'title'       => __('Subscription price change', 'reordere-lite-subcriptions-for-woocommerce'),
        'description' => __('Sent to the customer when the renewal price of their subscription changes (the product price changed, or the store edited it).', 'reordere-lite-subcriptions-for-woocommerce'),
        'subject'     => __('The price of your {site_title} subscription is changing', 'reordere-lite-subcriptions-for-woocommerce'),
        'heading'     => __('Price change', 'reordere-lite-subcriptions-for-woocommerce'),
        'body'        => __("Hi {customer_name},\n\nThe price of your subscription to {product_name} changes from {old_amount} to {amount}, starting with your next payment on {next_payment_date}. You can manage or cancel your subscription in your account before then.", 'reordere-lite-subcriptions-for-woocommerce'),
    );
    return $defs;
});

// The classes extend the customer feature's email, which is loaded with the WooCommerce emails (priority 10).
add_filter('woocommerce_email_classes', function ($emails) {
    require_once RORDER_LITE_CUSTOMER_DIR . 'class-email.php';
    require_once __DIR__ . '/class-emails.php';
    return $emails;
}, 5);

// Subscription started: after the whole thank-you handling (dates, trial) is saved.
add_action('rorder_lite_subscription_created', function ($id) {
    rorder_lite_queue_email('Rorder_Lite_Email_Welcome', $id);
}, 30);

// Renewal paid (also a retry or a payment-link payment).
add_action('woocommerce_order_status_changed', function ($order_id, $from, $to, $order) {
    $paid = array('processing', 'completed');
    if (!$order instanceof WC_Order || !in_array($to, $paid, true) || in_array($from, $paid, true)) {
        return;
    }
    $sid = rorder_lite_order_subscription_id($order);
    if ($sid) {
        rorder_lite_queue_email('Rorder_Lite_Email_Renewal_Paid', $sid, array('amount' => $order->get_total()));
    }
}, 40, 4);
