<?php
/**
 * Admin: settings page (ReordeRe > Customer & emails), per-product cancellation toggle, and the panel on the
 * subscription screen (cancellation reason, change next payment date, status actions, activity log).
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------------------------------------------------------------- Settings page */

function rorder_lite_customer_fields() {
    return array(
        array('allow_cancel', 'checkbox', __('Customers can cancel', 'reordere-lite-subcriptions-for-woocommerce'), __('Show a Cancel button in My Account. The subscription stays active until the end of the paid period, then ends. Override per product under Product data > Inventory.', 'reordere-lite-subcriptions-for-woocommerce')),
        array('survey_enabled', 'checkbox', __('Ask for a cancellation reason', 'reordere-lite-subcriptions-for-woocommerce'), __('The answer is saved on the subscription and shown on its admin screen and in the admin email.', 'reordere-lite-subcriptions-for-woocommerce')),
        array('survey_reasons', 'textarea', __('Cancellation reasons', 'reordere-lite-subcriptions-for-woocommerce'), __('One reason per line, in the order shown to customers. "Other" is added when comments are on.', 'reordere-lite-subcriptions-for-woocommerce')),
        array('survey_comment', 'checkbox', __('Allow an optional comment', 'reordere-lite-subcriptions-for-woocommerce'), ''),
        array('allow_reactivate', 'checkbox', __('Customers can reactivate cancelled subscriptions', 'reordere-lite-subcriptions-for-woocommerce'), __('If the paid period is over, the renewal is due immediately (charged automatically or a payment link is emailed).', 'reordere-lite-subcriptions-for-woocommerce')),
        array('expire_unpaid_days', 'number', __('Expire after an unpaid renewal (days)', 'reordere-lite-subcriptions-for-woocommerce'), __('For manual and offline payment methods: when a renewal order stays unpaid this many days, the subscription expires. Paying that order later reactivates it; a subscription the store expired or cancelled is not restarted by a late payment. 0 = never.', 'reordere-lite-subcriptions-for-woocommerce')),
        array('stock_pause', 'checkbox', __('Pause subscriptions when stock runs low', 'reordere-lite-subcriptions-for-woocommerce'), __('Active subscriptions to a simple product are paused (no renewals) when it is out of stock or at the threshold below, and resume with their remaining paid time when stock is back. The customer is emailed both times.', 'reordere-lite-subcriptions-for-woocommerce')),
        array('stock_threshold', 'number', __('Low stock threshold', 'reordere-lite-subcriptions-for-woocommerce'), __('For products that manage stock: pause at this quantity or below. 0 = only when out of stock.', 'reordere-lite-subcriptions-for-woocommerce')),
    );
}

add_action('admin_menu', function () {
    add_submenu_page(
        'reordere-lite-subcriptions-for-woocommerce',
        __('Customer & emails', 'reordere-lite-subcriptions-for-woocommerce'),
        __('Customer & emails', 'reordere-lite-subcriptions-for-woocommerce'),
        'manage_woocommerce',
        'rorder-lite-customer',
        'rorder_lite_render_settings'
    );
}, 20);

function rorder_lite_render_settings() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    $fields = rorder_lite_customer_fields();
    if (isset($_POST['rorder_lite_settings_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rorder_lite_settings_nonce'])), 'rorder_lite_settings')) {
        $in = isset($_POST['rorder_lite']) && is_array($_POST['rorder_lite']) ? wp_unslash($_POST['rorder_lite']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized per field below
        $save = array();
        foreach ($fields as $f) {
            $raw = isset($in[$f[0]]) ? $in[$f[0]] : '';
            if ('checkbox' === $f[1]) {
                $save[$f[0]] = $raw ? 'yes' : 'no';
            } elseif ('number' === $f[1]) {
                $save[$f[0]] = max(0, absint($raw));
            } else {
                $save[$f[0]] = sanitize_textarea_field((string) $raw);
            }
        }
        update_option('rorder_lite_customer_settings', $save, false);
        if ('yes' !== $save['stock_pause']) {
            rorder_lite_stock_reconcile(); // release subscriptions the low-stock pause is still holding
        }
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved.', 'reordere-lite-subcriptions-for-woocommerce') . '</p></div>';
    }
    echo '<div class="wrap"><h1>' . esc_html__('Customer & emails', 'reordere-lite-subcriptions-for-woocommerce') . '</h1>';
    echo '<p>' . wp_kses_post(sprintf(
        /* translators: %s: link to WooCommerce email settings */
        __('Renewal reminder, cancelled, expired, low-stock and admin status emails are WooCommerce emails: edit their text, timing and recipients under %s.', 'reordere-lite-subcriptions-for-woocommerce'),
        '<a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=email')) . '">' . esc_html__('WooCommerce > Settings > Emails', 'reordere-lite-subcriptions-for-woocommerce') . '</a>'
    )) . '</p>';
    echo '<form method="post"><table class="form-table" role="presentation">';
    wp_nonce_field('rorder_lite_settings', 'rorder_lite_settings_nonce');
    foreach ($fields as $f) {
        list($key, $type, $label, $desc) = $f;
        $v = rorder_lite_customer_setting($key);
        $name = 'rorder_lite[' . $key . ']';
        echo '<tr><th scope="row"><label for="rorder-lite-' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>';
        if ('checkbox' === $type) {
            echo '<input type="checkbox" id="rorder-lite-' . esc_attr($key) . '" name="' . esc_attr($name) . '" value="1" ' . checked('yes', $v, false) . '>';
        } elseif ('textarea' === $type) {
            echo '<textarea id="rorder-lite-' . esc_attr($key) . '" name="' . esc_attr($name) . '" rows="6" class="large-text">' . esc_textarea((string) $v) . '</textarea>';
        } else {
            echo '<input type="number" min="0" step="1" class="small-text" id="rorder-lite-' . esc_attr($key) . '" name="' . esc_attr($name) . '" value="' . esc_attr((string) $v) . '">';
        }
        if ($desc) {
            echo '<p class="description">' . esc_html($desc) . '</p>';
        }
        echo '</td></tr>';
    }
    echo '</table>';
    submit_button();
    echo '</form></div>';
}

/* ---------------------------------------------------------------- Per-product cancellation */

add_action('woocommerce_product_options_inventory_product_data', function () {
    woocommerce_wp_select(array(
        'id'          => '_rorder_lite_allow_cancel',
        'label'       => __('Customer cancellation', 'reordere-lite-subcriptions-for-woocommerce'),
        'options'     => array(
            ''    => __('Use the global setting', 'reordere-lite-subcriptions-for-woocommerce'),
            'yes' => __('Allow', 'reordere-lite-subcriptions-for-woocommerce'),
            'no'  => __('Do not allow', 'reordere-lite-subcriptions-for-woocommerce'),
        ),
        'desc_tip'    => true,
        'description' => __('Whether customers can cancel subscriptions to this product from My Account.', 'reordere-lite-subcriptions-for-woocommerce'),
    ));
}, 30);

add_action('woocommerce_admin_process_product_object', function ($product) {
    // WooCommerce verified the product edit nonce and capability before this hook.
    if (!isset($_POST['_rorder_lite_allow_cancel'])) { // phpcs:ignore WordPress.Security.NonceVerification
        return;
    }
    $v = sanitize_key(wp_unslash($_POST['_rorder_lite_allow_cancel'])); // phpcs:ignore WordPress.Security.NonceVerification
    if (in_array($v, array('yes', 'no'), true)) {
        $product->update_meta_data('_rorder_lite_allow_cancel', $v);
    } else {
        $product->delete_meta_data('_rorder_lite_allow_cancel');
    }
});

/* ---------------------------------------------------------------- Subscription screen panel */

function rorder_lite_admin_sub_url($id, $args = array()) {
    return add_query_arg($args, admin_url('admin.php?page=subscriptions&action=edit&subscription_id=' . (int) $id));
}

add_action('rorder_admin_subscription_details', 'rorder_lite_admin_panel', 10, 1);

function rorder_lite_admin_panel($subscription_id) {
    $sub = rorder_lite_get_subscription($subscription_id);
    if (!$sub || !current_user_can('manage_woocommerce')) {
        return;
    }
    $id = (int) $sub->id;
    $msg = isset($_GET['rorder_lite_msg']) ? sanitize_text_field(wp_unslash($_GET['rorder_lite_msg'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- display only
    $err = !empty($_GET['rorder_lite_err']); // phpcs:ignore WordPress.Security.NonceVerification
    if ('' !== $msg) {
        echo '<div class="notice ' . ($err ? 'notice-error' : 'notice-success') . ' is-dismissible"><p>' . esc_html($msg) . '</p></div>';
    }
    echo '<div class="postbox rorder-lite-admin-panel" style="margin-top:20px;max-width:1100px"><h2 class="hndle" style="padding:8px 12px;margin:0">' . esc_html__('Subscription management', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><div class="inside">';

    $rows = array(__('Status', 'reordere-lite-subcriptions-for-woocommerce') => rorder_lite_status_label($sub->sub_status));
    $rows['pending-cancel' === $sub->sub_status ? __('Ends on', 'reordere-lite-subcriptions-for-woocommerce') : __('Next payment', 'reordere-lite-subcriptions-for-woocommerce')] = rorder_lite_date($sub->subscription_end_date);
    $reason = (string) reordere_get_subscription_meta($id, 'rorder_lite_cancel_reason', '');
    $comment = (string) reordere_get_subscription_meta($id, 'rorder_lite_cancel_comment', '');
    if ('' !== $reason || '' !== $comment) {
        $rows[__('Cancellation reason', 'reordere-lite-subcriptions-for-woocommerce')] = '' !== $reason ? $reason : '-';
        $rows[__('Cancellation comment', 'reordere-lite-subcriptions-for-woocommerce')] = '' !== $comment ? $comment : '-';
    }
    if (rorder_lite_is_stock_paused($sub)) {
        $rows[__('Paused', 'reordere-lite-subcriptions-for-woocommerce')] = __('Automatically, low stock. Resumes when the product is back in stock.', 'reordere-lite-subcriptions-for-woocommerce');
    }
    $unpaid = rorder_lite_unpaid_renewal_order($sub);
    if ($unpaid) {
        /* translators: %s: order number */
        $rows[__('Unpaid renewal', 'reordere-lite-subcriptions-for-woocommerce')] = sprintf(__('Order #%s is waiting for payment', 'reordere-lite-subcriptions-for-woocommerce'), $unpaid->get_order_number());
    }
    $razorpay = rorder_lite_razorpay_id($id);
    if ($razorpay) {
        /* translators: %s: Razorpay subscription id */
        $rows[__('Billing', 'reordere-lite-subcriptions-for-woocommerce')] = sprintf(__('Razorpay bills this subscription itself (%s) on its own schedule, so its payment date cannot be changed here.', 'reordere-lite-subcriptions-for-woocommerce'), $razorpay);
    }
    echo '<table class="widefat striped" style="margin-bottom:16px"><tbody>';
    foreach ($rows as $k => $v) {
        echo '<tr><th style="width:220px">' . esc_html($k) . '</th><td>' . esc_html($v) . '</td></tr>';
    }
    echo '</tbody></table>';

    $form = function ($do, $inner, $button, $confirm = '') use ($id) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:0 16px 12px 0;vertical-align:bottom"' . ($confirm ? ' onsubmit="return window.confirm(' . esc_attr(wp_json_encode($confirm)) . ');"' : '') . '>';
        echo '<input type="hidden" name="action" value="rorder_lite_admin_subscription"><input type="hidden" name="do" value="' . esc_attr($do) . '"><input type="hidden" name="subscription_id" value="' . esc_attr($id) . '">';
        wp_nonce_field('rorder_lite_admin_' . $do . '_' . $id);
        echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts below
        submit_button($button, 'secondary', 'submit', false);
        echo '</form>';
    };
    if (!$razorpay && in_array($sub->sub_status, array('active', 'on-hold', 'paused', 'pending-cancel'), true)) {
        $end = rorder_lite_ts($sub->subscription_end_date);
        $form('next_date', '<label style="display:block;margin-bottom:4px"><strong>' . esc_html('pending-cancel' === $sub->sub_status ? __('Change end date', 'reordere-lite-subcriptions-for-woocommerce') : __('Change next payment date', 'reordere-lite-subcriptions-for-woocommerce')) . '</strong></label>'
            . '<input type="date" name="next_date" required min="' . esc_attr(gmdate('Y-m-d')) . '" value="' . esc_attr($end ? gmdate('Y-m-d', $end) : '') . '"> ', __('Save date', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    if (in_array($sub->sub_status, array('active', 'on-hold', 'paused', 'pending-cancel', 'pending'), true)) {
        $form('cancel_now', '', __('Cancel now', 'reordere-lite-subcriptions-for-woocommerce'), __('Cancel this subscription immediately? No refund is made.', 'reordere-lite-subcriptions-for-woocommerce'));
        $form('expire', '', __('Mark as expired', 'reordere-lite-subcriptions-for-woocommerce'), __('Mark this subscription as expired? It will not renew.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    if (in_array($sub->sub_status, array('cancelled', 'pending-cancel'), true)) {
        $form('reactivate', '', __('Reactivate', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_ts($sub->subscription_end_date) <= time() ? __('The paid period is over: a renewal will be due immediately. Reactivate?', 'reordere-lite-subcriptions-for-woocommerce') : '');
    }

    $notes = rorder_lite_get_notes($id, 100);
    echo '<h3>' . esc_html__('Activity log', 'reordere-lite-subcriptions-for-woocommerce') . '</h3>';
    if (!$notes) {
        echo '<p>' . esc_html__('No activity yet.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    } else {
        echo '<table class="widefat striped"><thead><tr><th style="width:170px">' . esc_html__('Date', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th style="width:90px">' . esc_html__('Type', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Note', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th style="width:140px">' . esc_html__('By', 'reordere-lite-subcriptions-for-woocommerce') . '</th></tr></thead><tbody>';
        foreach ($notes as $n) {
            $user = $n->actor_id ? get_userdata($n->actor_id) : null;
            echo '<tr><td>' . esc_html(date_i18n(wc_date_format() . ' ' . wc_time_format(), strtotime($n->created_at))) . '</td><td>' . esc_html($n->type) . '</td><td>' . esc_html($n->note) . '</td><td>' . esc_html($user ? $user->display_name : __('System', 'reordere-lite-subcriptions-for-woocommerce')) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div></div>';
}

add_action('admin_post_rorder_lite_admin_subscription', function () {
    $id = isset($_POST['subscription_id']) ? absint($_POST['subscription_id']) : 0;
    $do = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';
    if (!current_user_can('manage_woocommerce') || !$id || !check_admin_referer('rorder_lite_admin_' . $do . '_' . $id)) {
        wp_die(esc_html__('You are not allowed to do this.', 'reordere-lite-subcriptions-for-woocommerce'), 403);
    }
    $result = rorder_lite_admin_run($do, $id);
    $args = is_wp_error($result) ? array('rorder_lite_msg' => $result->get_error_message(), 'rorder_lite_err' => 1) : array('rorder_lite_msg' => $result);
    wp_safe_redirect(rorder_lite_admin_sub_url($id, array_map('rawurlencode', $args)));
    exit;
});

/** @return string|WP_Error */
function rorder_lite_admin_run($do, $id) {
    if (!rorder_lock_subscription($id)) {
        return new WP_Error('rorder_lite', __('This subscription is being renewed right now. Please try again in a moment.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    try {
        $sub = rorder_lite_get_subscription($id);
        if (!$sub) {
            return new WP_Error('rorder_lite', __('Subscription not found.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        if (rorder_lite_renewal_running($id)) {
            return new WP_Error('rorder_lite', __('This subscription is being renewed right now. Please try again in a moment.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        switch ($do) {
            case 'next_date':
                $date = isset($_POST['next_date']) ? sanitize_text_field(wp_unslash($_POST['next_date'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked by the caller
                $new = rorder_lite_admin_next_date($sub, $date);
                if (is_wp_error($new)) {
                    return $new;
                }
                return __('Date saved.', 'reordere-lite-subcriptions-for-woocommerce');
            case 'cancel_now':
                $r = rorder_lite_cancel_subscription($sub, 'admin', '', '', true);
                return is_wp_error($r) ? $r : __('Subscription cancelled.', 'reordere-lite-subcriptions-for-woocommerce');
            case 'expire':
                $razorpay = rorder_lite_razorpay_id($id);
                if ($razorpay) {
                    $r = rorder_lite_razorpay_cancel($razorpay, false); // never expire locally while Razorpay keeps billing
                    if (is_wp_error($r)) {
                        return $r;
                    }
                    /* translators: %s: Razorpay subscription id */
                    rorder_lite_add_note($id, sprintf(__('Razorpay subscription %s cancelled.', 'reordere-lite-subcriptions-for-woocommerce'), $razorpay), 'payment');
                }
                if (!rorder_lite_set_subscription_status($id, 'expired', __('Marked as expired by the store.', 'reordere-lite-subcriptions-for-woocommerce'), array('active', 'on-hold', 'paused', 'pending-cancel', 'pending'))) {
                    return new WP_Error('rorder_lite', __('The status could not be changed. Please reload the page.', 'reordere-lite-subcriptions-for-woocommerce'));
                }
                rorder_lite_drop_queued_renewals($id);
                reordere_delete_subscription_meta($id, 'rorder_lite_stock_paused');
                return __('Subscription marked as expired.', 'reordere-lite-subcriptions-for-woocommerce');
            case 'reactivate':
                $r = rorder_lite_reactivate_subscription($sub, 'admin');
                return is_wp_error($r) ? $r : __('Subscription reactivated.', 'reordere-lite-subcriptions-for-woocommerce');
        }
        return new WP_Error('rorder_lite', __('Unknown action.', 'reordere-lite-subcriptions-for-woocommerce'));
    } finally {
        rorder_unlock_subscription($id);
    }
}

/** Move the next payment (or end) date to a day from today on, keeping the time of day; requeues renewals. */
function rorder_lite_admin_next_date($sub, $date) {
    if (!in_array($sub->sub_status, array('active', 'on-hold', 'paused', 'pending-cancel'), true)) {
        return new WP_Error('rorder_lite', __('The date can only be changed on a running subscription.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    $old = rorder_lite_ts($sub->subscription_end_date);
    $time = $old ? gmdate('H:i:s', $old) : '00:00:00';
    $ts = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? strtotime($date . ' ' . $time . ' UTC') : false;
    if (!$ts || gmdate('Y-m-d', $ts) < gmdate('Y-m-d')) {
        return new WP_Error('rorder_lite', __('Please choose today or a later date.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    if ($ts === $old) {
        return $ts;
    }
    $refused = rorder_lite_razorpay_date_refused($sub, $ts);
    if (is_wp_error($refused)) {
        return $refused;
    }
    global $wpdb;
    // Only from the date shown; on failure nothing else changes (the queued renewal stays).
    $ok = $wpdb->update($wpdb->prefix . 'subscription_details', array('subscription_end_date' => rorder_lite_mysql($ts)), array('id' => (int) $sub->id, 'subscription_end_date' => $sub->subscription_end_date), array('%s'), array('%d', '%s'));
    if (!$ok) {
        return new WP_Error('rorder_lite', __('The date could not be saved. Please reload the page and try again.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    rorder_lite_drop_queued_renewals($sub->id);
    /* translators: 1: old date, 2: new date */
    rorder_lite_add_note($sub->id, sprintf(__('Next payment date changed by the store from %1$s to %2$s.', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($old), rorder_lite_date($ts)), 'admin');
    return $ts;
}
