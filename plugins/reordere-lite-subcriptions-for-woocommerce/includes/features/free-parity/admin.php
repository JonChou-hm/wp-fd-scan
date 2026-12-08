<?php
/**
 * Admin: ReordeRe > Billing & renewals (settings), ReordeRe > Integrations, and the "Billing" panel on the
 * subscription screen (trial, renewals, retries, card; change the price and billing interval; renew now).
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', function () {
    add_submenu_page(RORDER_LITE_SA_MENU, __('Billing & renewals', 'reordere-lite-subcriptions-for-woocommerce'), __('Billing & renewals', 'reordere-lite-subcriptions-for-woocommerce'), 'manage_woocommerce', 'rorder-lite-billing', 'rorder_lite_fp_settings_page');
    add_submenu_page(RORDER_LITE_SA_MENU, __('Integrations', 'reordere-lite-subcriptions-for-woocommerce'), __('Integrations', 'reordere-lite-subcriptions-for-woocommerce'), 'manage_woocommerce', 'rorder-lite-integrations', 'rorder_lite_fp_integrations_page');
}, 22);

/* ---------------------------------------------------------------- Settings page */

function rorder_lite_fp_settings_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    if (isset($_POST['rorder_lite_fp_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rorder_lite_fp_nonce'])), 'rorder_lite_fp_settings')) {
        $in = isset($_POST['rorder_lite_fp']) && is_array($_POST['rorder_lite_fp']) ? array_map('sanitize_text_field', wp_unslash($_POST['rorder_lite_fp'])) : array();
        update_option('rorder_lite_fp_settings', rorder_lite_fp_sanitize($in), false);
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved.', 'reordere-lite-subcriptions-for-woocommerce') . '</p></div>';
        global $wpdb;
        $native = 'manual' === rorder_lite_fp_setting('renewal_mode') ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}reordere_subscriptions_meta m INNER JOIN {$wpdb->prefix}subscription_details s ON s.id = m.subscription_id WHERE m.meta_key = 'razorpay_subscription_id' AND m.meta_value <> '' AND s.sub_status IN ('active', 'on-hold', 'paused', 'pending-cancel')") : 0;
        if ($native) {
            /* translators: %d: number of subscriptions */
            echo '<div class="notice notice-warning"><p>' . esc_html(sprintf(_n('%d running subscription is a native Razorpay subscription: Razorpay keeps debiting it automatically. Manual renewals do not apply to it; cancel it at Razorpay (or from its subscription screen) to stop the debits.', '%d running subscriptions are native Razorpay subscriptions: Razorpay keeps debiting them automatically. Manual renewals do not apply to them; cancel them at Razorpay (or from their subscription screens) to stop the debits.', $native, 'reordere-lite-subcriptions-for-woocommerce'), $native)) . '</p></div>';
        }
    }
    $v = 'rorder_lite_fp_setting';
    $select = function ($key, array $options) use ($v) {
        $html = '<select id="rl-fp-' . esc_attr($key) . '" name="rorder_lite_fp[' . esc_attr($key) . ']">';
        foreach ($options as $value => $label) {
            $html .= '<option value="' . esc_attr($value) . '" ' . selected((string) $v($key), (string) $value, false) . '>' . esc_html($label) . '</option>';
        }
        return $html . '</select>';
    };
    echo '<div class="wrap"><h1>' . esc_html__('Billing & renewals', 'reordere-lite-subcriptions-for-woocommerce') . '</h1>';
    echo '<p>' . esc_html__('Free trials are set per plan in the product editor (subscription plans > "Free trial, plan card and links"). The subscription limit per customer is under Product data > Inventory.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    echo '<form method="post">';
    wp_nonce_field('rorder_lite_fp_settings', 'rorder_lite_fp_nonce');
    echo '<h2>' . esc_html__('Renewals', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><table class="form-table" role="presentation">';
    $row = function ($key, $label, $control, $desc) {
        echo '<tr><th scope="row"><label for="rl-fp-' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>' . $control . '<p class="description">' . esc_html($desc) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls built from escaped parts
    };
    $row('renewal_mode', __('Renewal process', 'reordere-lite-subcriptions-for-woocommerce'), $select('renewal_mode', array('auto' => __('Automatic: charge the saved payment method (Stripe cards, SEPA Direct Debit, iDEAL and Bancontact; PayPal Payments; Razorpay)', 'reordere-lite-subcriptions-for-woocommerce'), 'manual' => __('Manual: email a payment link for every renewal', 'reordere-lite-subcriptions-for-woocommerce'))),
        __('Other payment methods (for example bank transfer, cash on delivery, PayPal Standard, or PayPal Payments without saved PayPal accounts or cards) always renew by payment link. Native Razorpay subscriptions are billed by Razorpay on its own schedule and are not affected by this setting: cancel them at Razorpay to stop their automatic debits.', 'reordere-lite-subcriptions-for-woocommerce'));
    $row('auto_renew_toggle', __('Customers can turn automatic renewal off', 'reordere-lite-subcriptions-for-woocommerce'), '<input type="checkbox" id="rl-fp-auto_renew_toggle" name="rorder_lite_fp[auto_renew_toggle]" value="1" ' . checked('yes', $v('auto_renew_toggle'), false) . '>',
        __('Shows an on/off switch on automatically renewing subscriptions in My Account. With it off, the customer gets a payment link for each renewal.', 'reordere-lite-subcriptions-for-woocommerce'));
    $row('renewal_price', __('Renewal price', 'reordere-lite-subcriptions-for-woocommerce'), $select('renewal_price', array('subscribed' => __('Price the customer subscribed at', 'reordere-lite-subcriptions-for-woocommerce'), 'current' => __("Product's current price for the plan", 'reordere-lite-subcriptions-for-woocommerce'))),
        __('With the current price, a subscription takes a changed plan price 2 to 8 days before it renews and the customer gets the "Subscription price change" email first. Subscriptions started before 1.2.0, and plans billed more often than every 3 days, keep their price. Works with every payment method except native Razorpay subscriptions.', 'reordere-lite-subcriptions-for-woocommerce'));
    echo '</table><h2>' . esc_html__('Failed payments', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><table class="form-table" role="presentation">';
    $row('retry_count', __('Payment retries', 'reordere-lite-subcriptions-for-woocommerce'), '<input type="number" min="0" max="10" step="1" class="small-text" id="rl-fp-retry_count" name="rorder_lite_fp[retry_count]" value="' . esc_attr((string) $v('retry_count')) . '">',
        __('When an automatic Stripe or PayPal renewal payment fails, charge the same renewal order again this many times (0 = no retries). The subscription stays active meanwhile and the customer is emailed a pay link after each failure. After the last attempt it goes on hold until the order is paid.', 'reordere-lite-subcriptions-for-woocommerce'));
    $row('retry_interval', __('Time between attempts', 'reordere-lite-subcriptions-for-woocommerce'), '<input type="number" min="1" max="30" step="1" class="small-text" id="rl-fp-retry_interval" name="rorder_lite_fp[retry_interval]" value="' . esc_attr((string) $v('retry_interval')) . '"> ' . $select('retry_unit', array('day' => __('days', 'reordere-lite-subcriptions-for-woocommerce'), 'hour' => __('hours', 'reordere-lite-subcriptions-for-woocommerce'))),
        __('To end a subscription that stays unpaid after that, set "Expire after an unpaid renewal" under ReordeRe > Customer & emails.', 'reordere-lite-subcriptions-for-woocommerce'));
    echo '</table>';
    submit_button();
    echo '</form></div>';
}

/* ---------------------------------------------------------------- Integrations */

function rorder_lite_fp_integrations() {
    return array(
        array('woocommerce-gateway-stripe', 'woocommerce-gateway-stripe/woocommerce-gateway-stripe.php', 'WooCommerce Stripe Gateway', __('Payments', 'reordere-lite-subcriptions-for-woocommerce'), __('Automatic renewals by card, Apple Pay and Google Pay. Cards are saved for subscriptions, also on free trials.', 'reordere-lite-subcriptions-for-woocommerce'), ''),
        array('woo-razorpay', 'woo-razorpay/woo-razorpay.php', 'Razorpay for WooCommerce', __('Payments', 'reordere-lite-subcriptions-for-woocommerce'), __('Automatic renewals in India, with saved tokens or native Razorpay subscriptions.', 'reordere-lite-subcriptions-for-woocommerce'), ''),
        array('woocommerce-paypal-payments', 'woocommerce-paypal-payments/woocommerce-paypal-payments.php', 'WooCommerce PayPal Payments', __('Payments', 'reordere-lite-subcriptions-for-woocommerce'), __('Automatic renewals with the saved PayPal account, Venmo or card ("Save PayPal and Venmo" on); otherwise renewals are paid from an emailed payment link.', 'reordere-lite-subcriptions-for-woocommerce'), ''),
        array('polylang', 'polylang/polylang.php', 'Polylang', __('Translation', 'reordere-lite-subcriptions-for-woocommerce'), __('Translate plan names, badges and benefits; emails go out in the customer\'s language.', 'reordere-lite-subcriptions-for-woocommerce'), ''),
        array('', 'sitepress-multilingual-cms/sitepress.php', 'WPML', __('Translation', 'reordere-lite-subcriptions-for-woocommerce'), __('Translate plan texts with WPML String Translation; emails go out in the customer\'s language.', 'reordere-lite-subcriptions-for-woocommerce'), 'https://wpml.org/'),
    );
}

function rorder_lite_fp_integrations_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $installed = get_plugins();
    echo '<div class="wrap"><h1>' . esc_html__('Integrations', 'reordere-lite-subcriptions-for-woocommerce') . '</h1>';
    echo '<p>' . esc_html__('Plugins ReordeRe Lite works with. ReordeRe Pro adds Square, Mollie, MultiSafepay, Payfast, PayHere and eWAY renewals and more integrations.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    echo '<div class="rorder-lite-integrations" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;max-width:1100px">';
    foreach (rorder_lite_fp_integrations() as $i) {
        list($slug, $file, $name, $group, $desc, $external) = $i;
        $active = is_plugin_active($file);
        $is_installed = isset($installed[$file]);
        if ($active) {
            $status = '<span style="color:#008a20;font-weight:600">' . esc_html__('Active', 'reordere-lite-subcriptions-for-woocommerce') . '</span>';
            $button = '';
        } elseif ($is_installed) {
            $status = '<span style="color:#996800;font-weight:600">' . esc_html__('Installed, not active', 'reordere-lite-subcriptions-for-woocommerce') . '</span>';
            $button = current_user_can('activate_plugins') ? '<a class="button button-primary" href="' . esc_url(wp_nonce_url(self_admin_url('plugins.php?action=activate&plugin=' . rawurlencode($file)), 'activate-plugin_' . $file)) . '">' . esc_html__('Activate', 'reordere-lite-subcriptions-for-woocommerce') . '</a>' : '';
        } else {
            $status = '<span style="color:#646970">' . esc_html__('Not installed', 'reordere-lite-subcriptions-for-woocommerce') . '</span>';
            if ($slug && current_user_can('install_plugins')) {
                $button = '<a class="button" href="' . esc_url(wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=' . $slug), 'install-plugin_' . $slug)) . '">' . esc_html__('Install', 'reordere-lite-subcriptions-for-woocommerce') . '</a>';
            } else {
                $button = $external ? '<a class="button" href="' . esc_url($external) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Get it', 'reordere-lite-subcriptions-for-woocommerce') . '</a>' : '';
            }
        }
        echo '<div class="card" style="margin:0;max-width:none"><p style="margin:0 0 4px;color:#646970;text-transform:uppercase;font-size:11px">' . esc_html($group) . '</p><h2 style="margin:0 0 8px">' . esc_html($name) . '</h2><p>' . esc_html($desc) . '</p><p>' . $status . ($button ? ' &nbsp; ' . $button : '') . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
    }
    echo '</div></div>';
}

/* ---------------------------------------------------------------- Subscription screen: Billing panel */

add_action('rorder_admin_subscription_details', 'rorder_lite_fp_admin_panel', 20, 1);

function rorder_lite_fp_admin_panel($subscription_id) {
    $sub = rorder_lite_get_subscription($subscription_id);
    if (!$sub || !current_user_can('manage_woocommerce')) {
        return;
    }
    $id = (int) $sub->id;
    $rows = array();
    $trial = rorder_lite_ts((string) reordere_get_subscription_meta($id, 'rorder_lite_trial_end', ''));
    if ($trial) {
        /* translators: %s: date */
        $rows[__('Free trial', 'reordere-lite-subcriptions-for-woocommerce')] = sprintf($trial > time() ? __('Until %s', 'reordere-lite-subcriptions-for-woocommerce') : __('Ended %s', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($trial));
    }
    if ('' !== rorder_lite_razorpay_id($id)) {
        $renewal = __('Billed by Razorpay (native subscription)', 'reordere-lite-subcriptions-for-woocommerce');
    } elseif (!rorder_lite_fp_is_auto($sub)) {
        $renewal = __('Payment link by email', 'reordere-lite-subcriptions-for-woocommerce');
    } elseif ('manual' === rorder_lite_fp_renewal_mode($sub)) {
        $renewal = 'manual' === rorder_lite_fp_setting('renewal_mode') ? __('Payment link by email (store setting: manual renewals)', 'reordere-lite-subcriptions-for-woocommerce') : __('Payment link by email (the customer turned automatic renewal off)', 'reordere-lite-subcriptions-for-woocommerce');
    } else {
        $renewal = __('Charged automatically', 'reordere-lite-subcriptions-for-woocommerce');
    }
    $rows[__('Renewals', 'reordere-lite-subcriptions-for-woocommerce')] = $renewal;
    $card = rorder_lite_fp_sub_card($id);
    if ('' !== $card) {
        foreach (rorder_lite_fp_stripe_tokens($sub->user_id) as $token) {
            if ($token->get_token() === $card) {
                $card = rorder_lite_fp_token_label($token);
            }
        }
        $rows[__('Renewal card', 'reordere-lite-subcriptions-for-woocommerce')] = $card;
    }
    $next_retry = rorder_lite_fp_next_retry($sub);
    if ($next_retry) {
        /* translators: %s: date and time */
        $rows[__('Payment retry', 'reordere-lite-subcriptions-for-woocommerce')] = sprintf(__('Next attempt %s', 'reordere-lite-subcriptions-for-woocommerce'), wp_date(wc_date_format() . ' ' . wc_time_format(), $next_retry));
    }
    $hold = (int) reordere_get_subscription_meta($id, 'rorder_lite_hold_order', 0);
    if ($hold && 'on-hold' === $sub->sub_status) {
        /* translators: %d: order id */
        $rows[__('On hold', 'reordere-lite-subcriptions-for-woocommerce')] = sprintf(__('Renewal order #%d failed after every attempt; paying it makes the subscription active again.', 'reordere-lite-subcriptions-for-woocommerce'), $hold);
    }
    echo '<div class="postbox rorder-lite-fp-panel" style="margin-top:20px;max-width:1100px"><h2 class="hndle" style="padding:8px 12px;margin:0">' . esc_html__('Billing', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><div class="inside">';
    echo '<table class="widefat striped" style="margin-bottom:16px"><tbody>';
    foreach ($rows as $k => $v) {
        echo '<tr><th style="width:220px">' . esc_html($k) . '</th><td>' . esc_html($v) . '</td></tr>';
    }
    echo '</tbody></table>';
    $running = in_array($sub->sub_status, array('active', 'on-hold', 'paused', 'pending-cancel'), true);
    if ($running && '' === rorder_lite_razorpay_id($id)) {
        $units = array('day' => __('days', 'reordere-lite-subcriptions-for-woocommerce'), 'week' => __('weeks', 'reordere-lite-subcriptions-for-woocommerce'), 'month' => __('months', 'reordere-lite-subcriptions-for-woocommerce'), 'year' => __('years', 'reordere-lite-subcriptions-for-woocommerce'));
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-bottom:12px">';
        echo '<input type="hidden" name="action" value="rorder_lite_fp_admin"><input type="hidden" name="do" value="billing"><input type="hidden" name="subscription_id" value="' . esc_attr($id) . '">';
        wp_nonce_field('rorder_lite_fp_billing_' . $id);
        echo '<p><strong>' . esc_html__('Renewal price and billing interval', 'reordere-lite-subcriptions-for-woocommerce') . '</strong></p><p>';
        echo '<label>' . esc_html__('Price', 'reordere-lite-subcriptions-for-woocommerce') . ' <input type="number" name="price" min="0.01" step="0.01" class="small-text" style="width:7em" required value="' . esc_attr(wc_format_decimal($sub->subscription_price, wc_get_price_decimals())) . '"></label> &nbsp; ';
        echo '<label>' . esc_html__('every', 'reordere-lite-subcriptions-for-woocommerce') . ' <input type="number" name="count" min="1" max="999" step="1" class="small-text" required value="' . esc_attr((int) $sub->subscription_period) . '"></label> ';
        echo '<select name="unit" aria-label="' . esc_attr__('Billing period', 'reordere-lite-subcriptions-for-woocommerce') . '">';
        foreach ($units as $u => $label) {
            echo '<option value="' . esc_attr($u) . '" ' . selected($sub->subscription_duration, $u, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></p><p><label><input type="checkbox" name="notify" value="1" checked> ' . esc_html__('Email the customer about a price change', 'reordere-lite-subcriptions-for-woocommerce') . '</label></p>';
        echo '<p class="description">' . esc_html__('Applies from the next renewal. The next payment date stays as it is; change it in the panel above.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
        submit_button(__('Save billing', 'reordere-lite-subcriptions-for-woocommerce'), 'secondary', 'submit', false);
        echo '</form>';
    }
    if ('active' === $sub->sub_status && '' === rorder_lite_razorpay_id($id)) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return window.confirm(' . esc_attr(wp_json_encode(__('Create the renewal order now and charge it (or email a payment link)? The billing schedule then starts again from today.', 'reordere-lite-subcriptions-for-woocommerce'))) . ');">';
        echo '<input type="hidden" name="action" value="rorder_lite_fp_admin"><input type="hidden" name="do" value="renew_now"><input type="hidden" name="subscription_id" value="' . esc_attr($id) . '">';
        wp_nonce_field('rorder_lite_fp_renew_now_' . $id);
        submit_button(__('Renew now', 'reordere-lite-subcriptions-for-woocommerce'), 'secondary', 'submit', false);
        echo '</form>';
    }
    echo '</div></div>';
}

add_action('admin_post_rorder_lite_fp_admin', function () {
    $id = isset($_POST['subscription_id']) ? absint($_POST['subscription_id']) : 0;
    $do = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';
    if (!current_user_can('manage_woocommerce') || !$id || !in_array($do, array('billing', 'renew_now'), true) || !check_admin_referer('rorder_lite_fp_' . $do . '_' . $id)) {
        wp_die(esc_html__('You are not allowed to do this.', 'reordere-lite-subcriptions-for-woocommerce'), 403);
    }
    $result = rorder_lite_fp_admin_run($do, $id);
    $args = is_wp_error($result) ? array('rorder_lite_msg' => $result->get_error_message(), 'rorder_lite_err' => 1) : array('rorder_lite_msg' => $result);
    wp_safe_redirect(rorder_lite_admin_sub_url($id, array_map('rawurlencode', $args)));
    exit;
});

/** @return string|WP_Error */
function rorder_lite_fp_admin_run($do, $id) {
    if (!rorder_lock_subscription($id)) {
        return new WP_Error('rorder_lite', __('This subscription is being renewed right now. Please try again in a moment.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    try {
        $sub = rorder_lite_get_subscription($id);
        if (!$sub || rorder_lite_renewal_running($id) || '' !== rorder_lite_razorpay_id($id)) {
            return new WP_Error('rorder_lite', __('This subscription cannot be changed right now.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        $who = wp_get_current_user()->user_login;
        if ('renew_now' === $do) {
            if ('active' !== $sub->sub_status) {
                return new WP_Error('rorder_lite', __('Only active subscriptions can be renewed now.', 'reordere-lite-subcriptions-for-woocommerce'));
            }
            /* translators: %s: admin login */
            rorder_lite_update_subscription($id, array('subscription_end_date' => rorder_lite_mysql(time())), sprintf(__('Renewal requested now by %s.', 'reordere-lite-subcriptions-for-woocommerce'), $who));
            rorder_lite_drop_queued_renewals($id);
            // The queue functions cache their query per request; this request already ran them on init.
            wp_cache_delete('subscriptions_near_end_' . gmdate('Y-m-d'));
            rorder_insert_near_enddate_subscriptions_to_cron();
            rorder_schedule_action_based_on_cron_table();
            return __('Renewal queued: the order is created and charged within a few minutes (by the WooCommerce scheduled actions).', 'reordere-lite-subcriptions-for-woocommerce');
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller
        $price = isset($_POST['price']) ? (float) wc_format_decimal(sanitize_text_field(wp_unslash($_POST['price']))) : 0.0;
        $count = isset($_POST['count']) ? absint($_POST['count']) : 0;
        $unit = isset($_POST['unit']) ? sanitize_key(wp_unslash($_POST['unit'])) : '';
        $notify = !empty($_POST['notify']);
        // phpcs:enable
        if ($price <= 0 || $count < 1 || $count > 999 || !in_array($unit, rorder_lite_sf_units(), true)) {
            return new WP_Error('rorder_lite', __('Enter a price above zero and a billing interval.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        $changed = false;
        if ($count !== (int) $sub->subscription_period || $unit !== $sub->subscription_duration) {
            rorder_lite_update_subscription($id, array('subscription_period' => $count, 'subscription_duration' => $unit), sprintf(
                /* translators: 1: old interval, 2: new interval, 3: admin login */
                __('Billing interval changed from %1$s to %2$s by %3$s.', 'reordere-lite-subcriptions-for-woocommerce'),
                rorder_lite_schedule_label($sub->subscription_period, $sub->subscription_duration),
                rorder_lite_schedule_label($count, $unit),
                $who
            ));
            rorder_lite_drop_queued_renewals($id);
            $changed = true;
        }
        if (round($price, 2) !== round((float) $sub->subscription_price, 2)) {
            /* translators: %s: admin login */
            rorder_lite_fp_set_price(rorder_lite_get_subscription($id), round($price, 2), sprintf(__('edited by %s', 'reordere-lite-subcriptions-for-woocommerce'), $who), $notify);
            $changed = true;
        }
        return $changed ? __('Billing saved.', 'reordere-lite-subcriptions-for-woocommerce') : __('Nothing changed.', 'reordere-lite-subcriptions-for-woocommerce');
    } finally {
        rorder_unlock_subscription($id);
    }
}
