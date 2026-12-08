<?php
/**
 * Customer features (1.1.0): status API with activity log, customer cancellation (end of the paid period)
 * with survey, reactivation, subscription detail page in My Account, renewal reminder and status emails
 * (WooCommerce emails, sent in the customer's language), low-stock auto-pause/resume, admin "change next
 * payment date". Settings: ReordeRe > Customer & emails.
 *
 * Lite and Pro define the same core functions, so they cannot run together; everything here is
 * prefixed rorder_lite_ anyway. The activity log uses Pro's table name and schema, so it carries over
 * on an upgrade to Pro.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RORDER_LITE_CUSTOMER_DIR', __DIR__ . '/');
define('RORDER_LITE_CUSTOMER_URL', plugin_dir_url(__FILE__));

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/portal.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/emails.php';

/* ---------------------------------------------------------------- Settings */

function rorder_lite_customer_defaults() {
    return array(
        'allow_cancel'       => 'yes',
        'survey_enabled'     => 'yes',
        'survey_reasons'     => implode("\n", array(
            __("It's too expensive", 'reordere-lite-subcriptions-for-woocommerce'),
            __("I don't use it enough", 'reordere-lite-subcriptions-for-woocommerce'),
            __('I found an alternative', 'reordere-lite-subcriptions-for-woocommerce'),
            __('Missing features I need', 'reordere-lite-subcriptions-for-woocommerce'),
            __('I no longer need it', 'reordere-lite-subcriptions-for-woocommerce'),
        )),
        'survey_comment'     => 'yes',
        'allow_reactivate'   => 'yes',
        'expire_unpaid_days' => 0,
        'stock_pause'        => 'no',
        'stock_threshold'    => 0,
    );
}

function rorder_lite_customer_setting($key) {
    $saved = get_option('rorder_lite_customer_settings', array());
    if (is_array($saved) && array_key_exists($key, $saved)) {
        return $saved[$key];
    }
    $d = rorder_lite_customer_defaults();
    return isset($d[$key]) ? $d[$key] : null;
}

function rorder_lite_customer_on($key) {
    return 'yes' === rorder_lite_customer_setting($key);
}

/* ---------------------------------------------------------------- Subscriptions */

function rorder_lite_statuses() {
    return apply_filters('rorder_lite_subscription_statuses', array(
        'pending'        => __('Pending', 'reordere-lite-subcriptions-for-woocommerce'),
        'active'         => __('Active', 'reordere-lite-subcriptions-for-woocommerce'),
        'on-hold'        => __('On hold', 'reordere-lite-subcriptions-for-woocommerce'),
        'paused'         => __('Paused', 'reordere-lite-subcriptions-for-woocommerce'),
        'pending-cancel' => __('Pending cancellation', 'reordere-lite-subcriptions-for-woocommerce'),
        'cancelled'      => __('Cancelled', 'reordere-lite-subcriptions-for-woocommerce'),
        'inactive'       => __('Inactive', 'reordere-lite-subcriptions-for-woocommerce'),
        'expired'        => __('Expired', 'reordere-lite-subcriptions-for-woocommerce'),
    ));
}

function rorder_lite_status_label($status) {
    $all = rorder_lite_statuses();
    return isset($all[$status]) ? $all[$status] : ucfirst((string) $status);
}

/** @return object|null Row of {prefix}subscription_details. */
function rorder_lite_get_subscription($id) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}subscription_details WHERE id = %d", $id));
}

/** Order ids of a subscription, original first (the order_id column holds "original,renewal,..."). */
function rorder_lite_order_ids($sub) {
    return array_values(array_filter(array_map('intval', explode(',', (string) $sub->order_id))));
}

/** Dates in the subscription table are GMT. */
function rorder_lite_ts($mysql_date) {
    return $mysql_date ? (int) strtotime($mysql_date . ' UTC') : 0;
}

function rorder_lite_mysql($ts) {
    return gmdate('Y-m-d H:i:s', (int) $ts);
}

function rorder_lite_date($mysql_or_ts) {
    $ts = is_numeric($mysql_or_ts) ? (int) $mysql_or_ts : rorder_lite_ts($mysql_or_ts);
    return $ts ? wp_date(wc_date_format(), $ts) : '';
}

/** Latest renewal order of the subscription when it still waits for payment. */
function rorder_lite_unpaid_renewal_order($sub) {
    $ids = rorder_lite_order_ids($sub);
    if (count($ids) < 2) {
        return null;
    }
    $order = wc_get_order(end($ids));
    return ($order && $order->needs_payment()) ? $order : null;
}

/**
 * Latest renewal order that is not paid yet: pending, failed or on-hold (offline payment awaiting funds).
 * Unlike needs_payment() this includes on-hold, so the unpaid-expiry rule covers bank transfers and cheques.
 */
function rorder_lite_awaiting_renewal_order($sub, $fresh = false) {
    $ids = rorder_lite_order_ids($sub);
    if (count($ids) < 2) {
        return null;
    }
    $order = $fresh ? rorder_lite_fresh_order(end($ids)) : wc_get_order(end($ids));
    return ($order && !$order->is_paid() && $order->has_status(array('pending', 'failed', 'on-hold'))) ? $order : null;
}

/** The order as saved now (another request may have just paid it). */
function rorder_lite_fresh_order($order_id) {
    if (function_exists('wc_get_container') && class_exists('\Automattic\WooCommerce\Caches\OrderCache')) {
        try {
            wc_get_container()->get('\Automattic\WooCommerce\Caches\OrderCache')->remove($order_id);
        } catch (Throwable $e) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
        }
    }
    clean_post_cache($order_id);
    return wc_get_order($order_id);
}

/** Razorpay subscription id when Razorpay itself bills this subscription (native Razorpay subscription). */
function rorder_lite_razorpay_id($id) {
    return (string) reordere_get_subscription_meta($id, 'razorpay_subscription_id', '');
}

/**
 * Cancel a native Razorpay subscription at Razorpay (same credentials and SDK as the plugin's Razorpay
 * subscription manager). Local cancellation only goes ahead when Razorpay confirmed it.
 *
 * @return true|WP_Error
 */
function rorder_lite_razorpay_cancel($razorpay_id, $at_cycle_end) {
    $fail = new WP_Error('rorder_lite_razorpay', __('This subscription is billed by Razorpay and could not be cancelled there right now, so nothing was changed. Please try again later or contact us.', 'reordere-lite-subcriptions-for-woocommerce'));
    $settings = get_option('woocommerce_razorpay_settings');
    if (empty($settings['key_id']) || empty($settings['key_secret'])) {
        return $fail;
    }
    if (!class_exists('\Razorpay\Api\Api')) {
        $sdk = WP_PLUGIN_DIR . '/woo-razorpay/razorpay-sdk/Razorpay.php';
        if (!file_exists($sdk)) {
            return $fail;
        }
        require_once $sdk;
    }
    try {
        $api = new \Razorpay\Api\Api($settings['key_id'], $settings['key_secret']);
        $api->subscription->fetch($razorpay_id)->cancel(array('cancel_at_cycle_end' => $at_cycle_end ? 1 : 0));
    } catch (Throwable $e) {
        rorder_lite_log('ReordeRe Lite: Razorpay cancellation failed for ' . $razorpay_id . ': ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
        return $fail;
    }
    return true;
}

/**
 * Razorpay charges a native subscription on its own billing cycle, which cannot be moved to another day from
 * here. A local date change would then show one date while Razorpay charges (and the webhook records the
 * renewal) on the other, so it is refused: logged on the subscription and in the PHP error log, and the admin
 * gets the returned message.
 *
 * @param object $sub    Subscription row.
 * @param int    $new_ts Requested date (UTC timestamp).
 * @return false|WP_Error False when the subscription is not billed by Razorpay.
 */
function rorder_lite_razorpay_date_refused($sub, $new_ts) {
    $razorpay = rorder_lite_razorpay_id($sub->id);
    if ('' === $razorpay) {
        return false;
    }
    /* translators: 1: requested date, 2: Razorpay subscription id, 3: current date */
    $note = sprintf(__('Next payment date not changed to %1$s: Razorpay bills this subscription (%2$s) on its own schedule and cannot move it, so the date stays %3$s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($new_ts), $razorpay, rorder_lite_date($sub->subscription_end_date));
    rorder_lite_add_note($sub->id, $note, 'admin');
    rorder_lite_log('ReordeRe Lite: refused a next payment date change on subscription ' . (int) $sub->id . ' billed by Razorpay subscription ' . $razorpay . '.'); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
    return new WP_Error('rorder_lite_razorpay', __('This subscription is billed by Razorpay on its own schedule, and Razorpay cannot move its payment date, so the date was not changed. To bill on another date, cancel it and have the customer subscribe again.', 'reordere-lite-subcriptions-for-woocommerce'));
}

/** Another subscription of the same customer to the same product that is still running. */
function rorder_lite_has_other_live($sub) {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}subscription_details WHERE user_id = %d AND product_id = %s AND id <> %d AND sub_status IN ('pending', 'active', 'on-hold', 'paused', 'pending-cancel')",
        $sub->user_id,
        (string) $sub->product_id,
        $sub->id
    ));
}

function rorder_lite_is_stock_paused($sub) {
    return 'paused' === $sub->sub_status && (int) reordere_get_subscription_meta($sub->id, 'rorder_lite_stock_paused', 0) > 0;
}

/**
 * Change the status atomically (only from the status just read) and fire
 * rorder_lite_subscription_status_changed ($id, $old, $new, $note). The activity log and the emails listen to it.
 *
 * @param string|array $from Only change when the current status is one of these.
 * @return bool True when the status changed.
 */
function rorder_lite_set_subscription_status($id, $new, $note = '', $from = array()) {
    global $wpdb;
    $sub = rorder_lite_get_subscription($id);
    if (!$sub || !array_key_exists($new, rorder_lite_statuses())) {
        return false;
    }
    $old = $sub->sub_status;
    if ($old === $new || ($from && !in_array($old, (array) $from, true))) {
        return false;
    }
    if (!$wpdb->update($wpdb->prefix . 'subscription_details', array('sub_status' => $new), array('id' => (int) $id, 'sub_status' => $old), array('%s'), array('%d', '%s'))) {
        return false;
    }
    do_action('rorder_lite_subscription_status_changed', (int) $id, $old, $new, (string) $note);
    return true;
}

/** Update other columns (never the status). */
function rorder_lite_update_subscription($id, array $data, $note = '') {
    global $wpdb;
    unset($data['sub_status'], $data['id']);
    $ok = $data && false !== $wpdb->update($wpdb->prefix . 'subscription_details', $data, array('id' => (int) $id));
    if ($ok && $note) {
        rorder_lite_add_note($id, $note, 'change');
    }
    return $ok;
}

/** A queued renewal is being charged right now. */
function rorder_lite_renewal_running($id) {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}subscription_cron_order_details WHERE subscription_id = %d AND sub_status = 'processing'", $id));
}

/**
 * Drop queued (not yet charged) renewals after the date moved or the subscription stopped. The Action
 * Scheduler job goes too: it takes any pending row and would otherwise block or misfire the new date.
 */
function rorder_lite_drop_queued_renewals($id) {
    global $wpdb;
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}subscription_cron_order_details WHERE subscription_id = %d AND sub_status = 'pending'", $id));
    if (function_exists('as_unschedule_all_actions')) {
        as_unschedule_all_actions('process_subscription_renewal', array((string) $id));
        as_unschedule_all_actions('process_subscription_renewal', array((int) $id));
    }
}

/* ---------------------------------------------------------------- Activity log */

function rorder_lite_notes_table() {
    global $wpdb;
    return $wpdb->prefix . 'rorder_subscription_notes';
}

add_action('init', function () {
    if ('1' === get_option('rorder_lite_notes_db')) {
        return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta('CREATE TABLE ' . rorder_lite_notes_table() . " (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        subscription_id BIGINT UNSIGNED NOT NULL,
        note TEXT NOT NULL,
        type VARCHAR(32) NOT NULL DEFAULT 'system',
        actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
        KEY subscription_id (subscription_id)
    ) " . $wpdb->get_charset_collate() . ';');
    if (function_exists('reordere_create_subscriptions_meta_table')) {
        reordere_create_subscriptions_meta_table(); // the meta table is otherwise only created on an admin visit
    }
    update_option('rorder_lite_notes_db', '1');
}, 1);

/**
 * @param string $type status|change|payment|customer|admin|email|stock
 */
function rorder_lite_add_note($id, $note, $type = 'system') {
    global $wpdb;
    $wpdb->insert(rorder_lite_notes_table(), array(
        'subscription_id' => (int) $id,
        'note'            => wp_strip_all_tags((string) $note),
        'type'            => sanitize_key($type),
        'actor_id'        => get_current_user_id(),
        'created_at'      => current_time('mysql'),
    ));
}

/** @return object[] Newest first. created_at is site time. */
function rorder_lite_get_notes($id, $limit = 100) {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE subscription_id = %d ORDER BY id DESC LIMIT %d', rorder_lite_notes_table(), $id, $limit));
}

// Every status change is logged, also the ones the admin screen makes itself.
add_action('rorder_lite_subscription_status_changed', function ($id, $old, $new, $note) {
    rorder_lite_add_note($id, '' !== $note ? $note : sprintf(
        /* translators: 1: old status, 2: new status */
        __('Status changed from %1$s to %2$s.', 'reordere-lite-subcriptions-for-woocommerce'),
        rorder_lite_status_label($old),
        rorder_lite_status_label($new)
    ), 'status');
}, 5, 4);

// Back to active by any path (also the admin screen's own status select): a past due date would never be
// queued again, a pause is over, and queued renewals for the old date go.
add_action('rorder_lite_subscription_status_changed', function ($id, $old, $new) {
    if ('active' !== $new) {
        return;
    }
    $sub = rorder_lite_get_subscription($id);
    if (!$sub) {
        return;
    }
    $end = rorder_lite_ts($sub->subscription_end_date);
    if ('paused' === $old && $sub->paused_until) {
        $end = rorder_lite_pause_settled_end($end, rorder_lite_ts($sub->paused_until), time());
    }
    rorder_lite_update_subscription($id, array('subscription_end_date' => rorder_lite_mysql(max($end, time())), 'paused_until' => null));
    reordere_delete_subscription_meta($id, 'rorder_lite_stock_paused');
    rorder_lite_drop_queued_renewals($id);
}, 8, 3);

// Cancelled for good: an unpaid renewal must not stay payable, and nothing stays queued.
add_action('rorder_lite_subscription_status_changed', function ($id, $old, $new) {
    if ('cancelled' !== $new) {
        return;
    }
    rorder_lite_drop_queued_renewals($id);
    $sub = rorder_lite_get_subscription($id);
    $unpaid = $sub ? rorder_lite_unpaid_renewal_order($sub) : null;
    if ($unpaid) {
        $unpaid->update_status('cancelled', __('Subscription cancelled: this renewal is no longer payable.', 'reordere-lite-subcriptions-for-woocommerce'));
        /* translators: %d: order id */
        rorder_lite_add_note($id, sprintf(__('Unpaid renewal order #%d cancelled with the subscription.', 'reordere-lite-subcriptions-for-woocommerce'), $unpaid->get_id()), 'payment');
    }
}, 8, 3);

/* ---------------------------------------------------------------- Actions (customer and admin) */

/**
 * Cancel. Free plan timing is fixed: at the end of the paid period ("Pending cancellation" until then, no
 * renewal). Immediately when the period is over or its renewal is unpaid, or when $immediately.
 *
 * @return int|WP_Error End timestamp (0 = now).
 */
function rorder_lite_cancel_subscription($sub, $who, $reason = '', $comment = '', $immediately = false) {
    $id = (int) $sub->id;
    $now = time();
    $end = rorder_lite_ts($sub->subscription_end_date);
    if ('paused' === $sub->sub_status && $sub->paused_until) {
        $end = rorder_lite_pause_settled_end($end, rorder_lite_ts($sub->paused_until), $now); // unused pause days are not paid time
    }
    $ends = $immediately ? 0 : rorder_lite_cancel_effective($sub->sub_status, $end, $now, (bool) rorder_lite_unpaid_renewal_order($sub));
    if ('' !== $reason || '' !== $comment) {
        // Saved before the status change so the emails can show them.
        reordere_update_subscription_meta($id, 'rorder_lite_cancel_reason', $reason);
        reordere_update_subscription_meta($id, 'rorder_lite_cancel_comment', $comment);
    }
    $by = 'admin' === $who ? __('the store', 'reordere-lite-subcriptions-for-woocommerce') : __('the customer', 'reordere-lite-subcriptions-for-woocommerce');
    // Razorpay bills native subscriptions itself: cancel there first (at the cycle end when access continues).
    $razorpay = rorder_lite_razorpay_id($id);
    if ($razorpay) {
        $r = rorder_lite_razorpay_cancel($razorpay, (bool) $ends);
        if (is_wp_error($r)) {
            reordere_delete_subscription_meta($id, 'rorder_lite_cancel_reason');
            reordere_delete_subscription_meta($id, 'rorder_lite_cancel_comment');
            return $r;
        }
        /* translators: %s: Razorpay subscription id */
        rorder_lite_add_note($id, sprintf($ends ? __('Razorpay subscription %s set to cancel at the end of the current cycle.', 'reordere-lite-subcriptions-for-woocommerce') : __('Razorpay subscription %s cancelled.', 'reordere-lite-subcriptions-for-woocommerce'), $razorpay), 'payment');
    }
    if ($ends) {
        /* translators: 1: who, 2: date */
        $ok = rorder_lite_set_subscription_status($id, 'pending-cancel', sprintf(__('Cancelled by %1$s; ends on %2$s (end of the paid period) and will not renew.', 'reordere-lite-subcriptions-for-woocommerce'), $by, rorder_lite_date($ends)), array('active', 'paused'));
        if ($ok) {
            rorder_lite_update_subscription($id, array('paused_until' => null, 'subscription_end_date' => rorder_lite_mysql($ends)));
        }
    } else {
        /* translators: %s: who */
        $ok = rorder_lite_set_subscription_status($id, 'cancelled', sprintf(__('Cancelled by %s.', 'reordere-lite-subcriptions-for-woocommerce'), $by), array('active', 'on-hold', 'paused', 'pending-cancel', 'pending'));
    }
    if (!$ok) {
        reordere_delete_subscription_meta($id, 'rorder_lite_cancel_reason');
        reordere_delete_subscription_meta($id, 'rorder_lite_cancel_comment');
        return new WP_Error('rorder_lite', __('The subscription could not be cancelled. Please reload the page and try again.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    reordere_delete_subscription_meta($id, 'rorder_lite_stock_paused');
    rorder_lite_drop_queued_renewals($id);
    if ('' !== $reason || '' !== $comment) {
        /* translators: 1: reason, 2: comment */
        rorder_lite_add_note($id, sprintf(__('Cancellation reason: %1$s. Comment: %2$s', 'reordere-lite-subcriptions-for-woocommerce'), '' !== $reason ? $reason : '-', '' !== $comment ? $comment : '-'), 'customer');
    }
    do_action('rorder_lite_subscription_cancellation_reason', $id, $reason, $comment);
    return $ends;
}

/**
 * Reactivate: "Pending cancellation" back to active (free undo), or a cancelled subscription back to active.
 * If the paid period is over the renewal is due now: the normal renewal run creates the order and charges
 * it, or emails a payment link.
 *
 * @return array|WP_Error array('due_now' => bool, 'next' => timestamp).
 */
function rorder_lite_reactivate_subscription($sub, $who) {
    $id = (int) $sub->id;
    if (rorder_lite_razorpay_id($id)) {
        return new WP_Error('rorder_lite', __('This subscription was cancelled at Razorpay and cannot be restarted. Please subscribe again from the product page.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    $product = wc_get_product($sub->product_id);
    if (!$product || !$product->is_purchasable()) {
        return new WP_Error('rorder_lite', __('This product is no longer available, so the subscription cannot be reactivated.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    if ('cancelled' === $sub->sub_status) {
        // One running subscription per customer and product: serialise reactivations of sibling subscriptions.
        $lock = 'rorder_lite_cp_' . (int) $sub->user_id . '_' . (int) $sub->product_id;
        if (!rorder_db_lock($lock, 10)) {
            return new WP_Error('rorder_lite', __('Please try again in a moment.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        try {
            if (rorder_lite_has_other_live($sub)) {
                return new WP_Error('rorder_lite', __('You already have a running subscription to this product.', 'reordere-lite-subcriptions-for-woocommerce'));
            }
            return rorder_lite_reactivate_locked($sub, $who);
        } finally {
            rorder_db_unlock($lock);
        }
    }
    return rorder_lite_reactivate_locked($sub, $who);
}

function rorder_lite_reactivate_locked($sub, $who) {
    $id = (int) $sub->id;
    $by = 'admin' === $who ? __('the store', 'reordere-lite-subcriptions-for-woocommerce') : __('the customer', 'reordere-lite-subcriptions-for-woocommerce');
    $end = rorder_lite_ts($sub->subscription_end_date);
    $next = rorder_lite_reactivation_end($end, time());
    $due_now = $next !== $end;
    $note = $due_now
        /* translators: %s: who */
        ? sprintf(__('Reactivated by %s; the paid period had ended, so a renewal is due now.', 'reordere-lite-subcriptions-for-woocommerce'), $by)
        /* translators: 1: who, 2: date */
        : sprintf(__('Reactivated by %1$s; next payment on %2$s.', 'reordere-lite-subcriptions-for-woocommerce'), $by, rorder_lite_date($next));
    if ('pending-cancel' === $sub->sub_status) {
        /* translators: 1: who, 2: date */
        $note = sprintf(__('Cancellation undone by %1$s; the subscription renews on %2$s.', 'reordere-lite-subcriptions-for-woocommerce'), $by, rorder_lite_date($next));
    }
    if (!rorder_lite_set_subscription_status($id, 'active', $note, array('cancelled', 'pending-cancel'))) {
        return new WP_Error('rorder_lite', __('The subscription could not be reactivated. Please reload the page and try again.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    rorder_lite_drop_queued_renewals($id);
    if ($due_now) {
        rorder_lite_update_subscription($id, array('subscription_end_date' => rorder_lite_mysql($next)));
    }
    reordere_delete_subscription_meta($id, 'rorder_lite_cancel_reason');
    reordere_delete_subscription_meta($id, 'rorder_lite_cancel_comment');
    return array('due_now' => $due_now, 'next' => $next);
}

/** Customer pause until a date (Y-m-d): the next payment moves on by the length of the pause. */
function rorder_lite_pause_subscription($sub, $until) {
    $today = strtotime(gmdate('Y-m-d') . ' 00:00:00 UTC');
    $ts = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $until) ? strtotime($until . ' 00:00:00 UTC') : false;
    if (!$ts || $ts <= $today) {
        return new WP_Error('rorder_lite', __('Please choose a date in the future.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    if (function_exists('reordere_get_subscription_meta') && reordere_get_subscription_meta($sub->id, 'razorpay_subscription_id')) {
        return new WP_Error('rorder_lite', __('Pause is not available for this payment method.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    $days = (int) round(($ts - $today) / DAY_IN_SECONDS);
    $new_end = rorder_lite_ts($sub->subscription_end_date) + $days * DAY_IN_SECONDS;
    /* translators: 1: date, 2: days, 3: date */
    $note = sprintf(__('Paused until %1$s (%2$d days); next payment moved to %3$s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($ts), $days, rorder_lite_date($new_end));
    if (!rorder_lite_set_subscription_status($sub->id, 'paused', $note, 'active')) {
        return new WP_Error('rorder_lite', __('Only active subscriptions can be paused.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    rorder_lite_update_subscription($sub->id, array('paused_until' => rorder_lite_mysql($ts), 'subscription_end_date' => rorder_lite_mysql($new_end)));
    rorder_lite_drop_queued_renewals($sub->id);
    /* translators: 1: date, 2: date */
    return sprintf(__('Subscription paused until %1$s. Your next payment is on %2$s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($ts), rorder_lite_date($new_end));
}

/** Resume a customer pause; resuming early gives the unused pause days back. */
function rorder_lite_resume_subscription($sub, $auto = false) {
    if (rorder_lite_is_stock_paused($sub)) {
        return new WP_Error('rorder_lite', __('This subscription resumes automatically when the product is back in stock.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    $new_end = rorder_lite_pause_settled_end(rorder_lite_ts($sub->subscription_end_date), rorder_lite_ts($sub->paused_until), time());
    $note = $auto
        ? __('Pause ended: subscription resumed automatically.', 'reordere-lite-subcriptions-for-woocommerce')
        /* translators: %s: date */
        : sprintf(__('Resumed by the customer; next payment on %s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($new_end));
    if (!rorder_lite_set_subscription_status($sub->id, 'active', $note, 'paused')) {
        return new WP_Error('rorder_lite', __('Only paused subscriptions can be resumed.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    rorder_lite_update_subscription($sub->id, array('paused_until' => null, 'subscription_end_date' => rorder_lite_mysql(max($new_end, time()))));
    /* translators: %s: date */
    return sprintf(__('Subscription resumed. Your next payment is on %s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date(max($new_end, time())));
}

/* ---------------------------------------------------------------- Legacy pause/resume (same AJAX actions, now logged) */

// Runs before the closures in public/class-subscription-products-public.php and ends the request.
add_action('wp_ajax_pause_subscription', 'rorder_lite_legacy_pause_ajax', 5);
add_action('wp_ajax_resume_subscription', 'rorder_lite_legacy_pause_ajax', 5);
function rorder_lite_legacy_pause_ajax() {
    check_ajax_referer('subscription_nonce', 'security');
    global $wpdb;
    $order_id = isset($_POST['order_id']) ? (string) absint($_POST['order_id']) : '0';
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}subscription_details WHERE (order_id = %s OR order_id LIKE %s) AND user_id = %d ORDER BY id DESC LIMIT 1", $order_id, $wpdb->esc_like($order_id) . ',%', get_current_user_id()));
    if (!$id || !get_current_user_id() || !rorder_lock_subscription($id, 10, true)) {
        wp_send_json_error(esc_html__('Subscription not found.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    $sub = rorder_lite_get_subscription($id);
    $until = isset($_POST['pause_until']) ? sanitize_text_field(wp_unslash($_POST['pause_until'])) : '';
    $result = 'wp_ajax_pause_subscription' === current_action() ? rorder_lite_pause_subscription($sub, $until) : rorder_lite_resume_subscription($sub);
    if (is_wp_error($result)) {
        wp_send_json_error(esc_html($result->get_error_message()));
    }
    wp_send_json_success(esc_html($result));
}

// Hourly: pauses that reached their end date resume through the status API (log, emails), before the old raw query runs.
add_action('rorder_reactivate_paused_subscriptions', function () {
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}subscription_details WHERE sub_status = 'paused' AND paused_until IS NOT NULL AND paused_until <= %s", gmdate('Y-m-d H:i:s')));
    foreach ($ids as $id) {
        if (!rorder_lock_subscription($id, 0)) {
            continue;
        }
        $sub = rorder_lite_get_subscription($id);
        if ($sub && 'paused' === $sub->sub_status && $sub->paused_until && rorder_lite_ts($sub->paused_until) <= time()) {
            rorder_lite_resume_subscription($sub, true);
        }
        rorder_unlock_subscription($id);
    }
}, 5);

/* ---------------------------------------------------------------- Scheduled jobs */

add_action('init', function () {
    if (!wp_next_scheduled('rorder_lite_customer_hourly')) {
        wp_schedule_event(time() + 60, 'hourly', 'rorder_lite_customer_hourly');
    }
});

// End of the paid period: scheduled cancellations take effect.
add_action('rorder_lite_customer_hourly', 'rorder_lite_finish_pending_cancellations');
function rorder_lite_finish_pending_cancellations() {
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}subscription_details WHERE sub_status = 'pending-cancel' AND subscription_end_date <= %s", gmdate('Y-m-d H:i:s')));
    foreach ($ids as $id) {
        if (rorder_lock_subscription($id, 0)) {
            $sub = rorder_lite_get_subscription($id); // the end date may have been moved since the query
            if ($sub && 'pending-cancel' === $sub->sub_status && rorder_lite_ts($sub->subscription_end_date) <= time()) {
                rorder_lite_set_subscription_status((int) $id, 'cancelled', __('Scheduled cancellation took effect at the end of the paid period.', 'reordere-lite-subcriptions-for-woocommerce'), 'pending-cancel');
            }
            rorder_unlock_subscription($id);
        }
    }
}

// Optional: a renewal left unpaid for N days expires the subscription. Paying that renewal later reactivates it.
add_action('rorder_lite_customer_hourly', 'rorder_lite_expire_unpaid');
function rorder_lite_expire_unpaid() {
    global $wpdb;
    $days = (int) rorder_lite_customer_setting('expire_unpaid_days');
    if ($days <= 0) {
        return;
    }
    // ponytail: scans every renewed active subscription hourly; add an index on unpaid orders if stores get large.
    $ids = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}subscription_details WHERE sub_status IN ('active', 'on-hold') AND order_id LIKE '%,%'");
    foreach ($ids as $id) {
        if (rorder_lite_razorpay_id($id) || !rorder_lock_subscription($id, 0)) {
            continue; // Razorpay bills native subscriptions itself; busy ones are retried next hour
        }
        try {
            // Re-read under the lock (the payment handler takes the same lock).
            $sub = rorder_lite_get_subscription($id);
            $order = $sub && in_array($sub->sub_status, array('active', 'on-hold'), true) ? rorder_lite_awaiting_renewal_order($sub, true) : null;
            $created = $order && $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0;
            if (!$order || !rorder_lite_unpaid_expired($created, time(), $days)) {
                continue;
            }
            reordere_update_subscription_meta($id, 'rorder_lite_expired_unpaid', $order->get_id());
            /* translators: 1: order id, 2: days */
            if (!rorder_lite_set_subscription_status($id, 'expired', sprintf(__('Expired: renewal order #%1$d was not paid within %2$d days.', 'reordere-lite-subcriptions-for-woocommerce'), $order->get_id(), $days), array('active', 'on-hold'))) {
                reordere_delete_subscription_meta($id, 'rorder_lite_expired_unpaid');
                continue;
            }
            rorder_lite_drop_queued_renewals($id);
            // Paid in the meantime (e.g. without the lock on databases that have none): never leave it expired.
            $fresh = rorder_lite_fresh_order($order->get_id());
            if ($fresh && $fresh->is_paid()) {
                rorder_lite_renewal_paid($id, $order->get_id());
            }
        } finally {
            rorder_unlock_subscription($id);
        }
    }
}

/* ---------------------------------------------------------------- Renewal payments */

function rorder_lite_order_subscription_id($order) {
    foreach ($order->get_items() as $item) {
        $id = (int) $item->get_meta('_subscription_id');
        if ($id) {
            return $id;
        }
    }
    return 0;
}

/** Paying this order brings the subscription back: only the renewal whose non-payment expired it. */
function rorder_lite_payment_reactivates($sub, $order_id) {
    return 'expired' === $sub->sub_status && (int) $order_id > 0 && (int) reordere_get_subscription_meta($sub->id, 'rorder_lite_expired_unpaid', 0) === (int) $order_id;
}

/** Unpaid renewal the customer may still pay: none once the store ended the subscription (expired by it, cancelled). */
function rorder_lite_payable_renewal_order($sub) {
    if (in_array($sub->sub_status, array('cancelled', 'inactive'), true)) {
        return null;
    }
    $order = rorder_lite_unpaid_renewal_order($sub);
    return ($order && ('expired' !== $sub->sub_status || rorder_lite_payment_reactivates($sub, $order->get_id()))) ? $order : null;
}

/**
 * A paid renewal reverses only the automatic unpaid expiry it caused. A subscription the store expired or that
 * was cancelled stays as it is: the late payment is logged on the subscription and the order, and the store is
 * emailed to review it (no automatic refund).
 */
function rorder_lite_renewal_paid($id, $order_id) {
    $sub = rorder_lite_get_subscription($id);
    if (!$sub) {
        return;
    }
    if (rorder_lite_payment_reactivates($sub, $order_id)) {
        /* translators: %d: order id */
        if (rorder_lite_set_subscription_status($id, 'active', sprintf(__('Reactivated: renewal order #%d was paid.', 'reordere-lite-subcriptions-for-woocommerce'), $order_id), 'expired')) {
            reordere_delete_subscription_meta($id, 'rorder_lite_expired_unpaid');
        }
        return;
    }
    if (!in_array($sub->sub_status, array('expired', 'cancelled', 'inactive'), true)) {
        return;
    }
    $order = wc_get_order($order_id);
    if (!$order || $order->get_meta('_rorder_lite_late_payment')) {
        return; // already reported
    }
    /* translators: 1: order id, 2: subscription status */
    $note = sprintf(__('Renewal order #%1$d was paid after the subscription was %2$s. The subscription was not restarted and no refund was made: please review the payment.', 'reordere-lite-subcriptions-for-woocommerce'), $order_id, rorder_lite_status_label($sub->sub_status));
    $order->update_meta_data('_rorder_lite_late_payment', (string) $sub->sub_status);
    $order->save();
    /* translators: %d: subscription id */
    $order->add_order_note(sprintf(__('Paid after subscription #%d ended: the subscription stays as it is and no refund was made. Please review.', 'reordere-lite-subcriptions-for-woocommerce'), $id));
    rorder_lite_add_note($id, $note, 'payment');
    rorder_lite_queue_email('Rorder_Lite_Email_Admin_Attention', $id, array('note' => $note));
}

// Leaving "expired" by any path ends the automatic expiry: its renewal must not restart a later, explicit one.
add_action('rorder_lite_subscription_status_changed', function ($id, $old) {
    if ('expired' === $old) {
        reordere_delete_subscription_meta($id, 'rorder_lite_expired_unpaid');
    }
}, 8, 2);

add_action('woocommerce_order_status_changed', function ($order_id, $from, $to, $order) {
    $id = $order ? rorder_lite_order_subscription_id($order) : 0;
    if (!$id) {
        return;
    }
    $paid = array('processing', 'completed');
    if (in_array($to, $paid, true) && !in_array($from, $paid, true)) {
        /* translators: %d: order id */
        rorder_lite_add_note($id, sprintf(__('Renewal order #%d paid.', 'reordere-lite-subcriptions-for-woocommerce'), $order_id), 'payment');
        // Same lock as the expiry job, so a payment and an expiry cannot pass each other. MySQL named locks are
        // re-entrant, so this also works inside a renewal that already holds it.
        $locked = rorder_lock_subscription($id, 10);
        try {
            rorder_lite_renewal_paid($id, $order_id);
        } finally {
            if ($locked) {
                rorder_unlock_subscription($id);
            }
        }
    } elseif ('failed' === $to) {
        /* translators: %d: order id */
        rorder_lite_add_note($id, sprintf(__('Renewal order #%d payment failed.', 'reordere-lite-subcriptions-for-woocommerce'), $order_id), 'payment');
    }
}, 10, 4);

/* ---------------------------------------------------------------- Customer language, saved at checkout */

function rorder_lite_save_checkout_locale($order) {
    if ($order instanceof WC_Order && !$order->get_meta('_rorder_lite_locale')) {
        $order->update_meta_data('_rorder_lite_locale', determine_locale());
        $order->save();
    }
}
add_action('woocommerce_checkout_order_created', 'rorder_lite_save_checkout_locale');
add_action('woocommerce_store_api_checkout_order_processed', 'rorder_lite_save_checkout_locale');

/* ---------------------------------------------------------------- Low stock: pause and resume */

add_action('woocommerce_product_set_stock', 'rorder_lite_stock_changed');
add_action('woocommerce_product_set_stock_status', function ($product_id, $status = '', $product = null) {
    rorder_lite_stock_changed($product ? $product : $product_id);
}, 10, 3);
add_action('rorder_lite_customer_hourly', 'rorder_lite_stock_reconcile');

/**
 * Pause or resume the subscriptions of a product after its stock changed. Simple products only.
 * With the setting off nothing new is paused, but subscriptions it paused earlier are still released.
 */
function rorder_lite_stock_changed($product) {
    $product = $product instanceof WC_Product ? $product : wc_get_product($product);
    if (!$product || $product->is_type('variation')) {
        return; // ponytail: Lite stores the parent product id, so a variation's stock cannot be matched to subscriptions
    }
    global $wpdb;
    $on = rorder_lite_customer_on('stock_pause');
    $low = $on && rorder_lite_is_low_stock($product->is_in_stock(), $product->managing_stock(), $product->get_stock_quantity(), (float) rorder_lite_customer_setting('stock_threshold'));
    $table = $wpdb->prefix . 'subscription_details';
    if ($low) {
        $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$table} WHERE product_id = %s AND sub_status = 'active'", (string) $product->get_id()));
    } else {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT s.id FROM {$table} s INNER JOIN {$wpdb->prefix}reordere_subscriptions_meta m ON m.subscription_id = s.id AND m.meta_key = 'rorder_lite_stock_paused' WHERE s.product_id = %s",
            (string) $product->get_id()
        ));
    }
    foreach ($ids as $id) {
        // Busy (customer action, renewal in another request): the hourly reconcile retries. MySQL named locks
        // are re-entrant, so a stock change inside a renewal that holds this lock still goes through.
        if (!rorder_lock_subscription($id, 0)) {
            continue;
        }
        try {
            $low ? rorder_lite_stock_pause_locked((int) $id) : rorder_lite_stock_resume_locked((int) $id);
        } finally {
            rorder_unlock_subscription($id);
        }
    }
}

function rorder_lite_stock_pause_locked($id) {
    $sub = rorder_lite_get_subscription($id);
    // Razorpay bills native subscriptions itself, so a local pause would not stop the charges.
    if (!$sub || 'active' !== $sub->sub_status || rorder_lite_razorpay_id($id)) {
        return;
    }
    reordere_update_subscription_meta($id, 'rorder_lite_stock_paused', time());
    if (rorder_lite_set_subscription_status($id, 'paused', __('Paused automatically: the product is low on stock. It resumes when stock is back.', 'reordere-lite-subcriptions-for-woocommerce'), 'active')) {
        rorder_lite_drop_queued_renewals($id);
        rorder_lite_queue_email('Rorder_Lite_Email_Stock_Paused', $id);
    } else {
        reordere_delete_subscription_meta($id, 'rorder_lite_stock_paused');
    }
}

function rorder_lite_stock_resume_locked($id) {
    $sub = rorder_lite_get_subscription($id);
    $paused_at = (int) reordere_get_subscription_meta($id, 'rorder_lite_stock_paused', 0);
    if (!$sub || !$paused_at) {
        return;
    }
    if ('paused' !== $sub->sub_status) {
        // Cancelled, expired or resumed some other way since: only drop the marker, never touch its dates.
        reordere_delete_subscription_meta($id, 'rorder_lite_stock_paused');
        return;
    }
    $next = rorder_lite_stock_resume_end(rorder_lite_ts($sub->subscription_end_date), $paused_at, time());
    // Date first (still paused, so nothing renews on it), then the status: listeners and emails see the final date.
    if (!rorder_lite_update_subscription($id, array('subscription_end_date' => rorder_lite_mysql($next), 'paused_until' => null))) {
        return;
    }
    /* translators: %s: date */
    if (rorder_lite_set_subscription_status($id, 'active', sprintf(__('Resumed automatically: the product is back in stock. Next payment on %s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($next)), 'paused')) {
        reordere_delete_subscription_meta($id, 'rorder_lite_stock_paused');
        rorder_lite_queue_email('Rorder_Lite_Email_Stock_Resumed', $id);
    } else {
        rorder_lite_update_subscription($id, array('subscription_end_date' => $sub->subscription_end_date));
    }
}

/** Hourly catch-up for stock that changed without a stock event (imports, direct edits, setting changed). */
function rorder_lite_stock_reconcile() {
    global $wpdb;
    $statuses = rorder_lite_customer_on('stock_pause') ? "'active', 'paused'" : "'paused'";
    $ids = $wpdb->get_col("SELECT DISTINCT product_id FROM {$wpdb->prefix}subscription_details WHERE sub_status IN ({$statuses})"); // phpcs:ignore WordPress.DB.PreparedSQL -- fixed strings
    foreach ($ids as $product_id) {
        rorder_lite_stock_changed((int) $product_id);
    }
}
