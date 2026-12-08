<?php
/**
 * Emails as WooCommerce emails (WooCommerce > Settings > Emails): renewal reminder (N days before),
 * subscription cancelled, expired, paused/resumed for low stock (customer) and status changed (admin).
 * Customer emails go out in the language the customer bought in (WPML, Polylang, checkout locale, user locale).
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Texts are read when needed so they follow the current (switched) locale. */
function rorder_lite_email_definitions() {
    // Other features add their emails (each needs its own Rorder_Lite_Email subclass) through this filter.
    return apply_filters('rorder_lite_email_definitions', array(
        'Rorder_Lite_Email_Renewal_Reminder' => array(
            'id'          => 'rorder_lite_renewal_reminder',
            'days'        => true,
            'title'       => __('Subscription renewal reminder', 'reordere-lite-subcriptions-for-woocommerce'),
            'description' => __('Sent to the customer a set number of days before a subscription renews.', 'reordere-lite-subcriptions-for-woocommerce'),
            'subject'     => __('Your {site_title} subscription renews on {next_payment_date}', 'reordere-lite-subcriptions-for-woocommerce'),
            'heading'     => __('Your subscription renews soon', 'reordere-lite-subcriptions-for-woocommerce'),
            'body'        => __("Hi {customer_name},\n\nThis is a reminder that your subscription to {product_name} renews on {next_payment_date} for {amount}. You can view or manage it in your account.", 'reordere-lite-subcriptions-for-woocommerce'),
        ),
        'Rorder_Lite_Email_Cancelled' => array(
            'id'          => 'rorder_lite_cancelled',
            'title'       => __('Subscription cancelled', 'reordere-lite-subcriptions-for-woocommerce'),
            'description' => __('Sent to the customer when their subscription is cancelled (also when it ends at the end of the paid period).', 'reordere-lite-subcriptions-for-woocommerce'),
            'subject'     => __('Your {site_title} subscription #{subscription_id} has been cancelled', 'reordere-lite-subcriptions-for-woocommerce'),
            'heading'     => __('Subscription cancelled', 'reordere-lite-subcriptions-for-woocommerce'),
            'body'        => __("Hi {customer_name},\n\nYour subscription to {product_name} has been cancelled and will not renew. Your access ends on {end_date}. You will not be charged again. We're sorry to see you go.", 'reordere-lite-subcriptions-for-woocommerce'),
        ),
        'Rorder_Lite_Email_Expired' => array(
            'id'          => 'rorder_lite_expired',
            'title'       => __('Subscription expired', 'reordere-lite-subcriptions-for-woocommerce'),
            'description' => __('Sent to the customer when their subscription expires.', 'reordere-lite-subcriptions-for-woocommerce'),
            'subject'     => __('Your {site_title} subscription #{subscription_id} has expired', 'reordere-lite-subcriptions-for-woocommerce'),
            'heading'     => __('Subscription expired', 'reordere-lite-subcriptions-for-woocommerce'),
            'body'        => __("Hi {customer_name},\n\nYour subscription to {product_name} has expired and will not renew. If it expired because a renewal was not paid, paying that renewal brings your subscription back.", 'reordere-lite-subcriptions-for-woocommerce'),
        ),
        'Rorder_Lite_Email_Stock_Paused' => array(
            'id'          => 'rorder_lite_stock_paused',
            'title'       => __('Subscription paused (low stock)', 'reordere-lite-subcriptions-for-woocommerce'),
            'description' => __('Sent to the customer when their subscription is paused because the product is low on stock.', 'reordere-lite-subcriptions-for-woocommerce'),
            'subject'     => __('Your {site_title} subscription is paused', 'reordere-lite-subcriptions-for-woocommerce'),
            'heading'     => __('Subscription paused', 'reordere-lite-subcriptions-for-woocommerce'),
            'body'        => __("Hi {customer_name},\n\n{product_name} is temporarily out of stock, so we paused your subscription. You will not be charged while it is paused, and it resumes automatically, with the paid time you had left, as soon as it is back.", 'reordere-lite-subcriptions-for-woocommerce'),
        ),
        'Rorder_Lite_Email_Stock_Resumed' => array(
            'id'          => 'rorder_lite_stock_resumed',
            'title'       => __('Subscription resumed (back in stock)', 'reordere-lite-subcriptions-for-woocommerce'),
            'description' => __('Sent to the customer when a subscription paused for low stock resumes.', 'reordere-lite-subcriptions-for-woocommerce'),
            'subject'     => __('Your {site_title} subscription has resumed', 'reordere-lite-subcriptions-for-woocommerce'),
            'heading'     => __('Back in stock', 'reordere-lite-subcriptions-for-woocommerce'),
            'body'        => __("Hi {customer_name},\n\nGood news: {product_name} is back in stock and your subscription has resumed. Your next payment is on {next_payment_date}.", 'reordere-lite-subcriptions-for-woocommerce'),
        ),
        'Rorder_Lite_Email_Admin_Status_Changed' => array(
            'id'          => 'rorder_lite_admin_status_changed',
            'admin'       => true,
            'title'       => __('Subscription status changed', 'reordere-lite-subcriptions-for-woocommerce'),
            'description' => __('Sent to the store when a subscription changes status (cancellations include the reason).', 'reordere-lite-subcriptions-for-woocommerce'),
            'subject'     => __('[{site_title}] Subscription #{subscription_id} is now {new_status}', 'reordere-lite-subcriptions-for-woocommerce'),
            'heading'     => __('Subscription status changed', 'reordere-lite-subcriptions-for-woocommerce'),
            'body'        => __('Subscription #{subscription_id} ({product_name}) changed from {old_status} to {new_status}.', 'reordere-lite-subcriptions-for-woocommerce'),
        ),
        'Rorder_Lite_Email_Admin_Attention' => array(
            'id'          => 'rorder_lite_admin_attention',
            'admin'       => true,
            'title'       => __('Subscription needs review', 'reordere-lite-subcriptions-for-woocommerce'),
            'description' => __('Sent to the store when something needs a person to look at it, such as a renewal paid after the subscription ended.', 'reordere-lite-subcriptions-for-woocommerce'),
            'subject'     => __('[{site_title}] Subscription #{subscription_id} needs review', 'reordere-lite-subcriptions-for-woocommerce'),
            'heading'     => __('Subscription needs review', 'reordere-lite-subcriptions-for-woocommerce'),
            'body'        => __('Subscription #{subscription_id} ({product_name}) needs your attention. Nothing was changed automatically; see the details below.', 'reordere-lite-subcriptions-for-woocommerce'),
        ),
    ));
}

add_filter('woocommerce_email_classes', function ($emails) {
    require_once __DIR__ . '/class-email.php';
    foreach (array_keys(rorder_lite_email_definitions()) as $class) {
        $emails[$class] = new $class();
    }
    return $emails;
});

add_filter('woocommerce_email_groups', function ($groups) {
    $groups['reordere-lite'] = __('Subscriptions', 'reordere-lite-subcriptions-for-woocommerce');
    return $groups;
});

/** @return array (locale, WPML language code) for the customer of a subscription. */
function rorder_lite_email_language($sub) {
    $order = wc_get_order((int) strtok((string) $sub->order_id, ','));
    $wpml_locale = '';
    $wpml = '';
    if ($order && has_filter('wpml_active_languages')) {
        $code = (string) $order->get_meta('wpml_language');
        $langs = $code ? apply_filters('wpml_active_languages', null, array('skip_missing' => 0)) : array();
        if (isset($langs[$code]['default_locale'])) {
            $wpml_locale = $langs[$code]['default_locale'];
            $wpml = $code;
        }
    }
    $locale = rorder_lite_pick_locale(array(
        $wpml_locale,
        ($order && function_exists('pll_get_post_language')) ? (string) pll_get_post_language($order->get_id(), 'locale') : '',
        $order ? (string) $order->get_meta('_rorder_lite_locale') : '',
        $sub->user_id ? get_user_locale((int) $sub->user_id) : '',
    ));
    return apply_filters('rorder_lite_email_language', array($locale, $wpml), $sub);
}

/**
 * Claim an event once (the meta table has a unique subscription_id + meta_key), so parallel runs cannot both send.
 */
function rorder_lite_email_claim($id, $email_id, $event_key) {
    global $wpdb;
    $table = $wpdb->prefix . 'reordere_subscriptions_meta';
    $key = 'rorder_lite_sent_' . md5($email_id . '|' . $event_key);
    if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE subscription_id = %d AND meta_key = %s", $id, $key))) {
        return false;
    }
    $suppress = $wpdb->suppress_errors(true);
    $ok = $wpdb->insert($table, array('subscription_id' => (int) $id, 'meta_key' => $key, 'meta_value' => gmdate('Y-m-d H:i:s')), array('%d', '%s', '%s')); // phpcs:ignore WordPress.DB.SlowDBQuery
    $wpdb->suppress_errors($suppress);
    return (bool) $ok;
}

/**
 * Send one of the emails for a subscription. With $event_key the same email is never sent twice for that key.
 */
function rorder_lite_send_email($class, $id, array $extra = array(), $event_key = '') {
    if (!function_exists('WC')) {
        return false;
    }
    $emails = WC()->mailer()->get_emails();
    $email = isset($emails[$class]) ? $emails[$class] : null;
    $sub = rorder_lite_get_subscription($id);
    if (!$email instanceof Rorder_Lite_Email || !$sub || !$email->is_enabled()) {
        return false;
    }
    if ('' !== $event_key && !rorder_lite_email_claim($sub->id, $email->id, $event_key)) {
        return false;
    }
    $sent = $email->deliver($sub, $extra);
    if (!$sent && '' !== $event_key) {
        rorder_lite_email_release($sub->id, $email->id, $event_key); // retried on the next run
    }
    return $sent;
}

function rorder_lite_email_release($id, $email_id, $event_key) {
    global $wpdb;
    $wpdb->delete($wpdb->prefix . 'reordere_subscriptions_meta', array('subscription_id' => (int) $id, 'meta_key' => 'rorder_lite_sent_' . md5($email_id . '|' . $event_key)), array('%d', '%s'));
}

/**
 * Status and stock emails are sent at the end of the request, after the whole change (status, dates, pause
 * data) is saved, so they always show the final dates.
 */
function rorder_lite_queue_email($class, $id, array $extra = array()) {
    if (empty($GLOBALS['rorder_lite_email_queue'])) {
        $GLOBALS['rorder_lite_email_queue'] = array();
        add_action('shutdown', 'rorder_lite_flush_emails', 1);
    }
    $GLOBALS['rorder_lite_email_queue'][] = array($class, (int) $id, $extra);
}

function rorder_lite_flush_emails() {
    while (!empty($GLOBALS['rorder_lite_email_queue'])) {
        list($class, $id, $extra) = array_shift($GLOBALS['rorder_lite_email_queue']);
        rorder_lite_send_email($class, $id, $extra);
    }
}

add_action('rorder_lite_subscription_status_changed', function ($id, $old, $new, $note) {
    rorder_lite_queue_email('Rorder_Lite_Email_Admin_Status_Changed', $id, array('old_status' => $old, 'new_status' => $new, 'note' => $note));
    // One cancellation email: when it is requested (ends at the period end) or when it is cancelled straight away.
    if ('pending-cancel' === $new || ('cancelled' === $new && 'pending-cancel' !== $old)) {
        rorder_lite_queue_email('Rorder_Lite_Email_Cancelled', $id);
    } elseif ('expired' === $new) {
        rorder_lite_queue_email('Rorder_Lite_Email_Expired', $id);
    }
}, 20, 4);

// Hourly: reminders for active subscriptions renewing within the configured days (once per renewal date).
add_action('rorder_lite_customer_hourly', 'rorder_lite_send_renewal_reminders');
function rorder_lite_send_renewal_reminders() {
    if (!function_exists('WC')) {
        return;
    }
    $emails = WC()->mailer()->get_emails();
    $email = isset($emails['Rorder_Lite_Email_Renewal_Reminder']) ? $emails['Rorder_Lite_Email_Renewal_Reminder'] : null;
    if (!$email || !$email->is_enabled()) {
        return;
    }
    global $wpdb;
    $days = min(60, max(1, (int) $email->get_option('days_before', 7)));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id, subscription_end_date FROM {$wpdb->prefix}subscription_details WHERE sub_status = 'active' AND subscription_end_date > %s AND subscription_end_date <= %s",
        gmdate('Y-m-d H:i:s'),
        gmdate('Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS)
    ));
    foreach ($rows as $row) {
        $left = (int) ceil((rorder_lite_ts($row->subscription_end_date) - time()) / DAY_IN_SECONDS);
        rorder_lite_send_email('Rorder_Lite_Email_Renewal_Reminder', (int) $row->id, array('days' => $left), 'renewal_' . $row->subscription_end_date);
    }
}
