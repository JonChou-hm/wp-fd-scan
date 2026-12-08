<?php
/**
 * My Account: subscriptions list and subscription detail page (status, next payment, related orders,
 * pay link for an unpaid renewal, activity) with cancel (+ survey), undo/reactivate, pause and resume.
 * Every action is a POST form with a per-action nonce, checked against the owner and rorder_lite_portal_actions().
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RORDER_LITE_VIEW_ENDPOINT', 'view-subscription');

/* ---------------------------------------------------------------- Endpoints */

add_action('init', function () {
    remove_action('woocommerce_account_subscriptions_endpoint', 'rorder_subscriptions_tab_content');
    add_rewrite_endpoint(RORDER_LITE_VIEW_ENDPOINT, EP_ROOT | EP_PAGES);
    if ('1' !== get_option('rorder_lite_view_endpoint')) {
        flush_rewrite_rules(false);
        update_option('rorder_lite_view_endpoint', '1');
    }
}, 20);

add_filter('woocommerce_get_query_vars', function ($vars) {
    $vars['subscriptions'] = 'subscriptions';
    $vars[RORDER_LITE_VIEW_ENDPOINT] = RORDER_LITE_VIEW_ENDPOINT;
    return $vars;
});

add_filter('woocommerce_endpoint_subscriptions_title', function () {
    return __('Subscriptions', 'reordere-lite-subcriptions-for-woocommerce');
});

add_filter('woocommerce_endpoint_' . RORDER_LITE_VIEW_ENDPOINT . '_title', function () {
    /* translators: %d: subscription id */
    return sprintf(__('Subscription #%d', 'reordere-lite-subcriptions-for-woocommerce'), absint(get_query_var(RORDER_LITE_VIEW_ENDPOINT)));
});

add_filter('woocommerce_account_menu_item_classes', function ($classes, $endpoint) {
    if ('subscriptions' === $endpoint && function_exists('is_wc_endpoint_url') && is_wc_endpoint_url(RORDER_LITE_VIEW_ENDPOINT)) {
        $classes[] = 'is-active';
    }
    return $classes;
}, 10, 2);

add_action('woocommerce_account_subscriptions_endpoint', 'rorder_lite_render_list');
add_action('woocommerce_account_' . RORDER_LITE_VIEW_ENDPOINT . '_endpoint', 'rorder_lite_render_detail');

add_action('wp_enqueue_scripts', function () {
    if (function_exists('is_account_page') && is_account_page()) {
        wp_enqueue_style('rorder-lite-portal', RORDER_LITE_CUSTOMER_URL . 'portal.css', array(), RORDER_LITE_SA_VERSION);
    }
});

function rorder_lite_view_url($id, $args = array()) {
    return add_query_arg($args, wc_get_endpoint_url(RORDER_LITE_VIEW_ENDPOINT, (int) $id, wc_get_page_permalink('myaccount')));
}

/** The subscription, only when it belongs to the logged-in customer. */
function rorder_lite_own_subscription($id) {
    $user = get_current_user_id();
    $sub = $user ? rorder_lite_get_subscription((int) $id) : null;
    return ($sub && (int) $sub->user_id === $user) ? $sub : null;
}

function rorder_lite_cancel_allowed($sub) {
    $product = wc_get_product($sub->product_id);
    $override = $product ? (string) $product->get_meta('_rorder_lite_allow_cancel') : '';
    return 'yes' === $override || ('no' !== $override && rorder_lite_customer_on('allow_cancel'));
}

/** Actions the customer may take now: the one source of truth for buttons and the handler. */
function rorder_lite_portal_actions($sub) {
    $s = $sub->sub_status;
    $a = array();
    if (in_array($s, array('active', 'on-hold', 'paused'), true) && rorder_lite_cancel_allowed($sub)) {
        $a[] = 'cancel';
    }
    $native = '' !== rorder_lite_razorpay_id($sub->id); // a Razorpay cancellation cannot be undone
    if ('pending-cancel' === $s && !$native && rorder_lite_ts($sub->subscription_end_date) > time()) {
        $a[] = 'undo_cancel';
    }
    if ('cancelled' === $s && !$native && rorder_lite_customer_on('allow_reactivate')) {
        $product = wc_get_product($sub->product_id);
        if ($product && $product->is_purchasable() && !rorder_lite_has_other_live($sub)) {
            $a[] = 'reactivate';
        }
    }
    if ('active' === $s && !$native) {
        $a[] = 'pause';
    }
    if ('paused' === $s && !rorder_lite_is_stock_paused($sub)) {
        $a[] = 'resume';
    }
    return apply_filters('rorder_lite_portal_actions', $a, $sub);
}

/* ---------------------------------------------------------------- Form handler */

add_action('wp_loaded', 'rorder_lite_portal_handle_post', 20);

function rorder_lite_portal_handle_post() {
    if (empty($_POST['rorder_lite_action']) || empty($_POST['subscription_id']) || !function_exists('wc_add_notice') || (is_admin() && !wp_doing_ajax())) {
        return;
    }
    $do = sanitize_key(wp_unslash($_POST['rorder_lite_action']));
    $id = absint($_POST['subscription_id']);
    $nonce = isset($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
    $sub = wp_verify_nonce($nonce, 'rorder_lite_portal_' . $do . '_' . $id) ? rorder_lite_own_subscription($id) : null;
    if (!$sub) {
        $result = new WP_Error('rorder_lite', __('Your session expired or the subscription was not found. Please try again.', 'reordere-lite-subcriptions-for-woocommerce'));
    } elseif (!rorder_lock_subscription($id)) {
        $result = new WP_Error('rorder_lite', __('Your subscription is being updated. Please try again in a moment.', 'reordere-lite-subcriptions-for-woocommerce'));
    } else {
        try {
            $sub = rorder_lite_get_subscription($id); // re-read inside the lock
            $result = in_array($do, rorder_lite_portal_actions($sub), true) && !rorder_lite_renewal_running($id)
                ? rorder_lite_portal_run($do, $sub)
                : new WP_Error('rorder_lite', __('This action is not available for this subscription.', 'reordere-lite-subcriptions-for-woocommerce'));
        } finally {
            rorder_unlock_subscription($id);
        }
    }
    if (is_wp_error($result)) {
        wc_add_notice($result->get_error_message(), 'error');
    } else {
        wc_add_notice($result, 'success');
    }
    wp_safe_redirect($sub ? rorder_lite_view_url($id) : wc_get_account_endpoint_url('subscriptions'));
    exit;
}

/** @return string|WP_Error Message. */
function rorder_lite_portal_run($do, $sub) {
    switch ($do) {
        case 'cancel':
            $reason = '';
            $comment = '';
            if (rorder_lite_customer_on('survey_enabled')) {
                $reasons = rorder_lite_parse_reasons(rorder_lite_customer_setting('survey_reasons'));
                $with_comment = rorder_lite_customer_on('survey_comment');
                // The form submits the reason's position in the list (or "other"), never the label itself.
                $choice = isset($_POST['cancel_reason']) ? sanitize_key(wp_unslash($_POST['cancel_reason'])) : '';
                if ('other' === $choice && $with_comment) {
                    $reason = __('Other', 'reordere-lite-subcriptions-for-woocommerce');
                } elseif ('' !== $choice && ctype_digit($choice) && isset($reasons[(int) $choice])) {
                    $reason = $reasons[(int) $choice];
                } elseif ($reasons) {
                    return new WP_Error('rorder_lite', __('Please choose a reason for cancelling.', 'reordere-lite-subcriptions-for-woocommerce'));
                }
                if ($with_comment && isset($_POST['cancel_comment'])) {
                    $comment = mb_substr(sanitize_textarea_field(wp_unslash($_POST['cancel_comment'])), 0, 1000);
                }
            }
            $ends = rorder_lite_cancel_subscription($sub, 'customer', $reason, $comment);
            if (is_wp_error($ends)) {
                return $ends;
            }
            if ($ends && '' !== rorder_lite_razorpay_id($sub->id)) {
                /* translators: %s: date */
                return sprintf(__('Your subscription is cancelled and ends on %s. You will not be charged again.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($ends));
            }
            return $ends
                /* translators: %s: date */
                ? sprintf(__('Your subscription is cancelled and ends on %s. You will not be charged again, and you can undo this until then.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($ends))
                : __('Your subscription is cancelled.', 'reordere-lite-subcriptions-for-woocommerce');
        case 'undo_cancel':
        case 'reactivate':
            $r = rorder_lite_reactivate_subscription($sub, 'customer');
            if (is_wp_error($r)) {
                return $r;
            }
            return $r['due_now']
                ? __('Your subscription is active again. Your renewal is due now: we charge your saved payment method or email you a payment link.', 'reordere-lite-subcriptions-for-woocommerce')
                /* translators: %s: date */
                : sprintf(__('Your subscription is active again. Next payment on %s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($r['next']));
        case 'pause':
            return rorder_lite_pause_subscription($sub, isset($_POST['pause_until']) ? sanitize_text_field(wp_unslash($_POST['pause_until'])) : '');
        case 'resume':
            return rorder_lite_resume_subscription($sub);
    }
    // Actions added by other features through rorder_lite_portal_actions (already checked as allowed, under the lock).
    return apply_filters('rorder_lite_portal_run', new WP_Error('rorder_lite', __('This action is not available for this subscription.', 'reordere-lite-subcriptions-for-woocommerce')), $do, $sub);
}

/* ---------------------------------------------------------------- Templates */

function rorder_lite_status_badge($status) {
    return '<span class="rorder-status rorder-status--' . esc_attr(sanitize_html_class($status)) . '">' . esc_html(rorder_lite_status_label($status)) . '</span>';
}

function rorder_lite_schedule_label($count, $unit) {
    $count = max(1, (int) $count);
    switch ($unit) {
        case 'day':
            /* translators: %d: number of days */
            return 1 === $count ? __('Every day', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('Every %d day', 'Every %d days', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        case 'week':
            /* translators: %d: number of weeks */
            return 1 === $count ? __('Every week', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('Every %d week', 'Every %d weeks', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        case 'year':
            /* translators: %d: number of years */
            return 1 === $count ? __('Every year', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('Every %d year', 'Every %d years', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
        default:
            /* translators: %d: number of months */
            return 1 === $count ? __('Every month', 'reordere-lite-subcriptions-for-woocommerce') : sprintf(_n('Every %d month', 'Every %d months', $count, 'reordere-lite-subcriptions-for-woocommerce'), $count);
    }
}

function rorder_lite_product_name($sub) {
    $product = wc_get_product($sub->product_id);
    return $product ? $product->get_name() : __('Unknown product', 'reordere-lite-subcriptions-for-woocommerce');
}

/** Next payment text (escaped HTML). */
function rorder_lite_next_payment_html($sub) {
    $date = esc_html(rorder_lite_date($sub->subscription_end_date));
    switch ($sub->sub_status) {
        case 'active':
        case 'on-hold':
            return $date;
        case 'paused':
            if (rorder_lite_is_stock_paused($sub)) {
                return '<small>' . esc_html__('Paused until the product is back in stock', 'reordere-lite-subcriptions-for-woocommerce') . '</small>';
            }
            /* translators: %s: date */
            return $date . ($sub->paused_until ? '<br><small>' . esc_html(sprintf(__('Paused until %s', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($sub->paused_until))) . '</small>' : '');
        case 'pending-cancel':
            /* translators: %s: date */
            return esc_html(sprintf(__('Ends %s', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($sub->subscription_end_date)));
        default:
            return '&mdash;';
    }
}

function rorder_lite_payment_method_title($sub) {
    $order = wc_get_order((int) strtok((string) $sub->order_id, ','));
    if ($order && $order->get_payment_method_title()) {
        return $order->get_payment_method_title();
    }
    return $sub->payment_mode ? $sub->payment_mode : '-';
}

/** A one-button POST form for an action. */
function rorder_lite_action_form($sub, $do, $label, $args = array()) {
    $args = wp_parse_args($args, array('class' => 'button', 'confirm' => '', 'fields' => '', 'help' => ''));
    echo '<form method="post" class="rorder-portal-action rorder-portal-action--' . esc_attr($do) . '" action="' . esc_url(rorder_lite_view_url($sub->id)) . '"'
        . ($args['confirm'] ? ' onsubmit="return window.confirm(' . esc_attr(wp_json_encode($args['confirm'])) . ');"' : '') . '>';
    echo $args['fields']; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts by the caller
    wp_nonce_field('rorder_lite_portal_' . $do . '_' . $sub->id, '_wpnonce', false);
    echo '<input type="hidden" name="rorder_lite_action" value="' . esc_attr($do) . '"><input type="hidden" name="subscription_id" value="' . esc_attr($sub->id) . '">';
    echo '<button type="submit" class="' . esc_attr($args['class']) . '">' . esc_html($label) . '</button>';
    if ($args['help']) {
        echo '<span class="rorder-portal-help">' . esc_html($args['help']) . '</span>';
    }
    echo '</form>';
}

/** My Account > Subscriptions. */
function rorder_lite_render_list() {
    global $wpdb;
    $subs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}subscription_details WHERE user_id = %d ORDER BY id DESC", get_current_user_id()));
    if (!$subs) {
        wc_print_notice(esc_html__('You have no subscriptions yet.', 'reordere-lite-subcriptions-for-woocommerce'), 'notice');
        return;
    }
    echo '<table class="shop_table shop_table_responsive my_account_orders rorder-portal-list"><thead><tr>';
    foreach (array(__('Subscription', 'reordere-lite-subcriptions-for-woocommerce'), __('Status', 'reordere-lite-subcriptions-for-woocommerce'), __('Product', 'reordere-lite-subcriptions-for-woocommerce'), __('Next payment', 'reordere-lite-subcriptions-for-woocommerce'), __('Total', 'reordere-lite-subcriptions-for-woocommerce')) as $h) {
        echo '<th>' . esc_html($h) . '</th>';
    }
    echo '<th><span class="screen-reader-text">' . esc_html__('Actions', 'reordere-lite-subcriptions-for-woocommerce') . '</span></th></tr></thead><tbody>';
    foreach ($subs as $sub) {
        $url = rorder_lite_view_url($sub->id);
        $unpaid = in_array($sub->sub_status, array('active', 'on-hold', 'pending-cancel', 'expired'), true) ? rorder_lite_payable_renewal_order($sub) : null;
        echo '<tr>';
        echo '<td data-title="' . esc_attr__('Subscription', 'reordere-lite-subcriptions-for-woocommerce') . '"><a href="' . esc_url($url) . '">#' . esc_html($sub->id) . '</a></td>';
        echo '<td data-title="' . esc_attr__('Status', 'reordere-lite-subcriptions-for-woocommerce') . '">' . rorder_lite_status_badge($sub->sub_status) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper
        echo '<td data-title="' . esc_attr__('Product', 'reordere-lite-subcriptions-for-woocommerce') . '">' . esc_html(rorder_lite_product_name($sub)) . '</td>';
        echo '<td data-title="' . esc_attr__('Next payment', 'reordere-lite-subcriptions-for-woocommerce') . '">' . wp_kses_post(rorder_lite_next_payment_html($sub)) . '</td>';
        echo '<td data-title="' . esc_attr__('Total', 'reordere-lite-subcriptions-for-woocommerce') . '">' . wp_kses_post(wc_price($sub->subscription_price)) . ' <small>' . esc_html(rorder_lite_schedule_label($sub->subscription_period, $sub->subscription_duration)) . '</small></td>';
        echo '<td class="rorder-portal-row-actions"><a class="button" href="' . esc_url($url) . '">' . esc_html__('View', 'reordere-lite-subcriptions-for-woocommerce') . '</a>';
        if ($unpaid) {
            echo ' <a class="button alt" href="' . esc_url($unpaid->get_checkout_payment_url()) . '">' . esc_html__('Pay renewal', 'reordere-lite-subcriptions-for-woocommerce') . '</a>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
}

/** My Account > Subscriptions > View. */
function rorder_lite_render_detail($value) {
    $sub = rorder_lite_own_subscription(absint($value));
    if (!$sub) {
        wc_print_notice(esc_html__('Subscription not found.', 'reordere-lite-subcriptions-for-woocommerce'), 'error');
        echo '<p><a class="button" href="' . esc_url(wc_get_account_endpoint_url('subscriptions')) . '">' . esc_html__('Back to subscriptions', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
        return;
    }
    $actions = rorder_lite_portal_actions($sub);
    echo '<div class="rorder-portal">';
    echo '<p class="rorder-portal-back"><a href="' . esc_url(wc_get_account_endpoint_url('subscriptions')) . '">&larr; ' . esc_html__('All subscriptions', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';

    if (!empty($_GET['rorder_lite_cancel']) && in_array('cancel', $actions, true)) {
        rorder_lite_render_cancel_step($sub);
        echo '</div>';
        return;
    }

    /* translators: %d: subscription id */
    echo '<div class="rorder-portal-head"><h2>' . esc_html(sprintf(__('Subscription #%d', 'reordere-lite-subcriptions-for-woocommerce'), $sub->id)) . '</h2>' . rorder_lite_status_badge($sub->sub_status) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper

    $unpaid = 'cancelled' !== $sub->sub_status ? rorder_lite_payable_renewal_order($sub) : null;
    if ($unpaid) {
        /* translators: 1: order number, 2: amount */
        $text = sprintf(__('Renewal order #%1$s (%2$s) is waiting for payment.', 'reordere-lite-subcriptions-for-woocommerce'), $unpaid->get_order_number(), html_entity_decode(wp_strip_all_tags($unpaid->get_formatted_order_total()), ENT_QUOTES, 'UTF-8'));
        wc_print_notice(esc_html($text) . ' <a class="button" href="' . esc_url($unpaid->get_checkout_payment_url()) . '">' . esc_html__('Pay now', 'reordere-lite-subcriptions-for-woocommerce') . '</a>', 'notice');
    }
    if ('pending-cancel' === $sub->sub_status) {
        /* translators: %s: date */
        wc_print_notice(esc_html(sprintf(__('This subscription is cancelled and ends on %s. It will not renew.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($sub->subscription_end_date))), 'notice');
    }

    $product = wc_get_product($sub->product_id);
    $rows = array(
        __('Status', 'reordere-lite-subcriptions-for-woocommerce')  => rorder_lite_status_badge($sub->sub_status),
        __('Product', 'reordere-lite-subcriptions-for-woocommerce') => $product ? '<a href="' . esc_url($product->get_permalink()) . '">' . esc_html($product->get_name()) . '</a>' : esc_html__('Unknown product', 'reordere-lite-subcriptions-for-woocommerce'),
        __('Recurring total', 'reordere-lite-subcriptions-for-woocommerce') => wc_price($sub->subscription_price) . ' <small>' . esc_html(rorder_lite_schedule_label($sub->subscription_period, $sub->subscription_duration)) . '</small>',
        __('Start date', 'reordere-lite-subcriptions-for-woocommerce') => esc_html(rorder_lite_date($sub->subscription_start_date)),
        ('pending-cancel' === $sub->sub_status ? __('End date', 'reordere-lite-subcriptions-for-woocommerce') : __('Next payment', 'reordere-lite-subcriptions-for-woocommerce')) => rorder_lite_next_payment_html($sub),
        __('Payment method', 'reordere-lite-subcriptions-for-woocommerce') => esc_html(rorder_lite_payment_method_title($sub)),
    );
    echo '<table class="shop_table rorder-portal-summary"><tbody>';
    foreach ($rows as $label => $html) {
        echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . wp_kses_post($html) . '</td></tr>';
    }
    echo '</tbody></table>';

    ob_start();
    rorder_lite_render_actions($sub, $actions);
    do_action('rorder_lite_myaccount_subscription_actions', $sub);
    $buttons = trim(ob_get_clean());
    if ('' !== $buttons) {
        echo '<h3>' . esc_html__('Manage subscription', 'reordere-lite-subcriptions-for-woocommerce') . '</h3><div class="rorder-portal-actions">' . $buttons . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderers
    }
    rorder_lite_render_orders($sub);
    rorder_lite_render_activity($sub);
    echo '</div>';
}

function rorder_lite_render_actions($sub, $actions) {
    if (in_array('pause', $actions, true)) {
        $tomorrow = gmdate('Y-m-d', time() + DAY_IN_SECONDS);
        rorder_lite_action_form($sub, 'pause', __('Pause', 'reordere-lite-subcriptions-for-woocommerce'), array(
            'fields' => '<label class="rorder-portal-date"><span>' . esc_html__('Pause until', 'reordere-lite-subcriptions-for-woocommerce') . '</span> <input type="date" name="pause_until" required min="' . esc_attr($tomorrow) . '"></label>',
            'help'   => __('Your next payment moves by the length of the pause.', 'reordere-lite-subcriptions-for-woocommerce'),
        ));
    }
    if (in_array('resume', $actions, true)) {
        rorder_lite_action_form($sub, 'resume', __('Resume now', 'reordere-lite-subcriptions-for-woocommerce'), array('class' => 'button alt', 'help' => __('Unused pause days are added back to your current period.', 'reordere-lite-subcriptions-for-woocommerce')));
    }
    if (in_array('undo_cancel', $actions, true)) {
        rorder_lite_action_form($sub, 'undo_cancel', __('Keep my subscription', 'reordere-lite-subcriptions-for-woocommerce'), array(
            'class' => 'button alt',
            'help'  => __('Undo the cancellation; renewals continue as before.', 'reordere-lite-subcriptions-for-woocommerce'),
        ));
    }
    if (in_array('reactivate', $actions, true)) {
        $due_now = rorder_lite_ts($sub->subscription_end_date) <= time();
        $price = html_entity_decode(wp_strip_all_tags(wc_price($sub->subscription_price)), ENT_QUOTES, 'UTF-8');
        rorder_lite_action_form($sub, 'reactivate', __('Reactivate', 'reordere-lite-subcriptions-for-woocommerce'), array(
            'class'   => 'button alt',
            'help'    => $due_now
                /* translators: %s: price */
                ? sprintf(__('Your renewal (%s plus any tax or shipping) is due straight away.', 'reordere-lite-subcriptions-for-woocommerce'), $price)
                /* translators: %s: date */
                : sprintf(__('No payment now; next payment on %s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($sub->subscription_end_date)),
            /* translators: %s: price */
            'confirm' => $due_now ? sprintf(__('Reactivate and pay the renewal of %s now?', 'reordere-lite-subcriptions-for-woocommerce'), $price) : '',
        ));
    }
    if (in_array('cancel', $actions, true)) {
        echo '<p class="rorder-portal-action rorder-portal-action--cancel"><a class="button rorder-portal-cancel" href="' . esc_url(rorder_lite_view_url($sub->id, array('rorder_lite_cancel' => 1))) . '">' . esc_html__('Cancel subscription', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
    }
}

function rorder_lite_render_cancel_step($sub) {
    /* translators: %d: subscription id */
    echo '<h2>' . esc_html(sprintf(__('Cancel subscription #%d', 'reordere-lite-subcriptions-for-woocommerce'), $sub->id)) . '</h2>';
    $end = rorder_lite_ts($sub->subscription_end_date);
    if ('paused' === $sub->sub_status && $sub->paused_until) {
        $end = rorder_lite_pause_settled_end($end, rorder_lite_ts($sub->paused_until), time());
    }
    $ends = rorder_lite_cancel_effective($sub->sub_status, $end, time(), (bool) rorder_lite_unpaid_renewal_order($sub));
    echo '<p>' . esc_html(rorder_lite_product_name($sub)) . ' &middot; ' . esc_html(rorder_lite_schedule_label($sub->subscription_period, $sub->subscription_duration)) . '</p>';
    echo '<p>' . esc_html($ends
        /* translators: %s: date */
        ? ('' !== rorder_lite_razorpay_id($sub->id)
            /* translators: %s: date */
            ? sprintf(__('Your subscription stays active until %s and will not renew. It is also cancelled at Razorpay, so this cannot be undone.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($ends))
            /* translators: %s: date */
            : sprintf(__('Your subscription stays active until %s and will not renew. You can undo this until then.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($ends)))
        : __('Your subscription will be cancelled immediately and will not renew.', 'reordere-lite-subcriptions-for-woocommerce')) . '</p>';

    $fields = '';
    if (rorder_lite_customer_on('survey_enabled')) {
        $reasons = rorder_lite_parse_reasons(rorder_lite_customer_setting('survey_reasons'));
        $comment = rorder_lite_customer_on('survey_comment');
        if ($reasons || $comment) {
            $fields .= '<fieldset class="rorder-portal-survey"><legend>' . esc_html__('Why are you cancelling?', 'reordere-lite-subcriptions-for-woocommerce') . '</legend>';
            foreach ($reasons as $i => $r) {
                $fields .= '<label><input type="radio" name="cancel_reason" value="' . esc_attr((string) $i) . '"' . (0 === $i ? ' required' : '') . '> ' . esc_html($r) . '</label>';
            }
            if ($comment) {
                if ($reasons) {
                    $fields .= '<label><input type="radio" name="cancel_reason" value="other"> ' . esc_html__('Other', 'reordere-lite-subcriptions-for-woocommerce') . '</label>';
                }
                $fields .= '<label class="rorder-portal-comment"><span>' . esc_html__('Anything we could do better? (optional)', 'reordere-lite-subcriptions-for-woocommerce') . '</span><textarea name="cancel_comment" rows="3" maxlength="1000"></textarea></label>';
            }
            $fields .= '</fieldset>';
        }
    }
    rorder_lite_action_form($sub, 'cancel', __('Confirm cancellation', 'reordere-lite-subcriptions-for-woocommerce'), array('class' => 'button rorder-portal-cancel', 'fields' => $fields));
    echo '<p><a href="' . esc_url(rorder_lite_view_url($sub->id)) . '">' . esc_html__('Keep my subscription', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
}

function rorder_lite_render_orders($sub) {
    $ids = rorder_lite_order_ids($sub);
    if (!$ids) {
        return;
    }
    echo '<h3>' . esc_html__('Related orders', 'reordere-lite-subcriptions-for-woocommerce') . '</h3>';
    echo '<table class="shop_table shop_table_responsive rorder-portal-orders"><thead><tr><th>' . esc_html__('Order', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Type', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Date', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Status', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Total', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th><span class="screen-reader-text">' . esc_html__('Actions', 'reordere-lite-subcriptions-for-woocommerce') . '</span></th></tr></thead><tbody>';
    foreach (array_reverse($ids, true) as $i => $order_id) {
        $order = wc_get_order($order_id);
        if (!$order || (int) $order->get_customer_id() !== (int) $sub->user_id) {
            continue;
        }
        $created = $order->get_date_created();
        echo '<tr>';
        echo '<td data-title="' . esc_attr__('Order', 'reordere-lite-subcriptions-for-woocommerce') . '"><a href="' . esc_url($order->get_view_order_url()) . '">#' . esc_html($order->get_order_number()) . '</a></td>';
        echo '<td data-title="' . esc_attr__('Type', 'reordere-lite-subcriptions-for-woocommerce') . '">' . esc_html(0 === $i ? __('Original', 'reordere-lite-subcriptions-for-woocommerce') : __('Renewal', 'reordere-lite-subcriptions-for-woocommerce')) . '</td>';
        echo '<td data-title="' . esc_attr__('Date', 'reordere-lite-subcriptions-for-woocommerce') . '">' . esc_html($created ? wc_format_datetime($created) : '-') . '</td>';
        echo '<td data-title="' . esc_attr__('Status', 'reordere-lite-subcriptions-for-woocommerce') . '">' . esc_html(wc_get_order_status_name($order->get_status())) . '</td>';
        echo '<td data-title="' . esc_attr__('Total', 'reordere-lite-subcriptions-for-woocommerce') . '">' . wp_kses_post($order->get_formatted_order_total()) . '</td>';
        echo '<td class="rorder-portal-order-actions"><a class="button" href="' . esc_url($order->get_view_order_url()) . '">' . esc_html__('View', 'reordere-lite-subcriptions-for-woocommerce') . '</a>';
        if ($order->needs_payment() && 'cancelled' !== $sub->sub_status) {
            echo ' <a class="button alt" href="' . esc_url($order->get_checkout_payment_url()) . '">' . esc_html__('Pay', 'reordere-lite-subcriptions-for-woocommerce') . '</a>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
}

function rorder_lite_render_activity($sub) {
    $types = apply_filters('rorder_lite_customer_note_types', array('status', 'payment', 'customer', 'stock'));
    $notes = array_filter(rorder_lite_get_notes($sub->id, 50), function ($n) use ($types) {
        return in_array($n->type, $types, true);
    });
    if (!$notes) {
        return;
    }
    echo '<h3>' . esc_html__('Activity', 'reordere-lite-subcriptions-for-woocommerce') . '</h3><ul class="rorder-portal-activity">';
    foreach ($notes as $n) {
        $ts = strtotime($n->created_at); // site time
        echo '<li><time datetime="' . esc_attr(gmdate('Y-m-d\TH:i', $ts)) . '">' . esc_html(date_i18n(wc_date_format() . ' ' . wc_time_format(), $ts)) . '</time> ' . esc_html($n->note) . '</li>';
    }
    echo '</ul>';
}
