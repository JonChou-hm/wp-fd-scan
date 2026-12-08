<?php
/**
 * ReordeRe > Dashboard: overview tiles (active, paused/on hold, renewals due in 7 days, failed
 * renewals in the last 24 hours, new this month), a 6-month subscription revenue chart and an
 * attention card. Orders are read through WooCommerce CRUD only (HPOS-safe).
 *
 * @package ReordeRe Lite
 */

if (!defined('ABSPATH')) {
    exit;
}

// Replace the 1.0 landing page (feature cards) with the overview.
add_action('admin_menu', function () {
    $hook = get_plugin_page_hookname(RORDER_LITE_SA_MENU, '');
    remove_all_actions($hook);
    add_action($hook, 'rorder_lite_dashboard_page');
}, 20);

/** Subscription ids with a failed renewal in the last 24 hours. */
function rorder_lite_failed_renewals_24h() {
    global $wpdb;
    $since = time() - DAY_IN_SECONDS;
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT subscription_id FROM {$wpdb->prefix}subscription_cron_order_details WHERE sub_status = 'failed' AND order_renewal_date >= %s",
        gmdate('Y-m-d H:i:s', $since)
    ));
    $orders = wc_get_orders(array('status' => array('failed'), 'date_modified' => '>=' . $since, 'limit' => 200, 'type' => 'shop_order'));
    foreach ($orders as $order) {
        foreach ($order->get_items() as $item) {
            $sid = (int) $item->get_meta('_subscription_id');
            if ($sid) {
                $ids[] = $sid;
            }
        }
    }
    return array_values(array_unique(array_map('intval', $ids)));
}

/**
 * Paid subscription revenue (originals and renewals) per month, last 6 months, oldest first.
 *
 * @return array 'Y-m' => amount
 */
function rorder_lite_revenue_by_month() {
    global $wpdb;
    $cached = get_transient('rorder_lite_dash_revenue');
    if (is_array($cached)) {
        return $cached;
    }
    $months = array();
    $first = strtotime(wp_date('Y-m-01 00:00:00') . ' ' . wp_timezone_string());
    for ($i = 5; $i >= 0; $i--) {
        $months[wp_date('Y-m', strtotime("-$i month", $first))] = 0.0;
    }
    $start = strtotime('-5 month', $first);
    // Every order of a subscription is listed in its order_id column ("original,renewal,...").
    $sub_orders = array();
    foreach ($wpdb->get_col("SELECT order_id FROM {$wpdb->prefix}subscription_details") as $csv) {
        foreach (explode(',', (string) $csv) as $oid) {
            if ((int) $oid) {
                $sub_orders[(int) $oid] = true;
            }
        }
    }
    if ($sub_orders) {
        // ponytail: lists the window's paid order ids, then loads only the subscription ones; cache covers busy stores.
        $paid = wc_get_orders(array('status' => wc_get_is_paid_statuses(), 'date_created' => '>=' . $start, 'limit' => -1, 'return' => 'ids', 'type' => 'shop_order'));
        foreach ($paid as $oid) {
            if (!isset($sub_orders[(int) $oid])) {
                continue;
            }
            $order = wc_get_order($oid);
            $date = $order ? ($order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created()) : null;
            if (!$date) {
                continue;
            }
            $m = wp_date('Y-m', $date->getTimestamp());
            if (isset($months[$m])) {
                $months[$m] += rorder_lite_order_subscription_revenue($order);
            }
        }
    }
    set_transient('rorder_lite_dash_revenue', $months, 10 * MINUTE_IN_SECONDS);
    return $months;
}
/**
 * Subscription revenue of one order: only its subscription lines (checkout and renewals write
 * _subscription_period on them), before tax and shipping, minus what was refunded on those lines.
 * One-time items bought in the same order are not counted.
 */
function rorder_lite_order_subscription_revenue($order) {
    $sum = 0.0;
    foreach ($order->get_items() as $item_id => $item) {
        if ('' === (string) $item->get_meta('_subscription_period') && !$item->get_meta('_subscription_id')) {
            continue;
        }
        $sum += (float) $item->get_total() - (float) $order->get_total_refunded_for_item($item_id);
    }
    return $sum;
}

add_action('woocommerce_order_status_changed', function () {
    delete_transient('rorder_lite_dash_revenue');
});

/** Counts for the tiles. */
function rorder_lite_dashboard_counts() {
    global $wpdb;
    $t = $wpdb->prefix . 'subscription_details';
    $by = array();
    foreach ($wpdb->get_results("SELECT sub_status, COUNT(*) AS n FROM $t GROUP BY sub_status") as $r) {
        $by[$r->sub_status] = (int) $r->n;
    }
    $now = time();
    $month_start = get_gmt_from_date(wp_date('Y-m-01 00:00:00'));
    return array(
        'active'  => isset($by['active']) ? $by['active'] : 0,
        'on_hold' => (isset($by['on-hold']) ? $by['on-hold'] : 0) + (isset($by['paused']) ? $by['paused'] : 0),
        'due'     => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE sub_status = 'active' AND subscription_end_date >= %s AND subscription_end_date <= %s", gmdate('Y-m-d H:i:s', $now), gmdate('Y-m-d H:i:s', $now + 7 * DAY_IN_SECONDS))),
        'failed'  => count(rorder_lite_failed_renewals_24h()),
        'new'     => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE subscription_start_date >= %s", $month_start)),
        'total'   => array_sum($by),
    );
}

function rorder_lite_has_subscription_products() {
    return (bool) get_posts(array('post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_enable_subscription', 'meta_value' => 'yes'));
}

function rorder_lite_dashboard_page() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    $c = rorder_lite_dashboard_counts();
    $list = admin_url('admin.php?page=subscriptions');
    $tiles = array(
        array(__('Active', 'reordere-lite-subcriptions-for-woocommerce'), $c['active'], add_query_arg('sub_status', 'active', $list)),
        array(__('Paused / on hold', 'reordere-lite-subcriptions-for-woocommerce'), $c['on_hold'], add_query_arg('sub_status', 'paused-or-on-hold', $list)),
        array(__('Renewals due in 7 days', 'reordere-lite-subcriptions-for-woocommerce'), $c['due'], add_query_arg(array('sub_status' => 'active', 'due' => 7), $list)),
        array(__('Failed renewals (24 h)', 'reordere-lite-subcriptions-for-woocommerce'), $c['failed'], class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? admin_url('admin.php?page=wc-orders&status=wc-failed') : admin_url('edit.php?post_type=shop_order&post_status=wc-failed')),
        array(__('New this month', 'reordere-lite-subcriptions-for-woocommerce'), $c['new'], $list),
    );
    echo '<div class="wrap rorder-lite-dash"><h1>' . esc_html__('Subscriptions overview', 'reordere-lite-subcriptions-for-woocommerce') . '</h1>';

    // Attention card.
    $gateways = rorder_lite_gateways();
    $auto = array_filter(wp_list_pluck($gateways, 'auto'));
    if (!rorder_lite_has_subscription_products()) {
        $card = array('warning', __('Finish setup: you have no subscription product yet.', 'reordere-lite-subcriptions-for-woocommerce'), admin_url('admin.php?page=rorder-lite-setup'), __('Run the setup wizard', 'reordere-lite-subcriptions-for-woocommerce'));
    } elseif (!$auto) {
        $card = array('warning', __('No enabled payment method renews automatically (Stripe with saved cards, or Razorpay). Customers get a payment link for each renewal.', 'reordere-lite-subcriptions-for-woocommerce'), admin_url('admin.php?page=wc-settings&tab=checkout'), __('Payment settings', 'reordere-lite-subcriptions-for-woocommerce'));
    } elseif ($c['failed'] || $c['on_hold']) {
        /* translators: 1: failed renewals, 2: paused or on-hold subscriptions */
        $card = array('warning', sprintf(__('%1$d failed renewals in the last 24 hours and %2$d paused or on-hold subscriptions need a look.', 'reordere-lite-subcriptions-for-woocommerce'), $c['failed'], $c['on_hold']), add_query_arg('sub_status', 'paused-or-on-hold', $list), __('View subscriptions', 'reordere-lite-subcriptions-for-woocommerce'));
    } else {
        $card = array('success', __('All good: renewals are running and nothing needs your attention.', 'reordere-lite-subcriptions-for-woocommerce'), $list, __('View subscriptions', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    printf('<div class="notice notice-%1$s inline"><p>%2$s <a href="%3$s">%4$s</a></p></div>', esc_attr($card[0]), esc_html($card[1]), esc_url($card[2]), esc_html($card[3]));

    echo '<div class="rorder-lite-tiles">';
    foreach ($tiles as $t) {
        printf('<a class="rorder-lite-tile" href="%s"><span class="rorder-lite-tile__n">%s</span><span class="rorder-lite-tile__l">%s</span></a>', esc_url($t[2]), esc_html(number_format_i18n($t[1])), esc_html($t[0]));
    }
    echo '</div>';

    // Revenue chart: inline SVG bars plus the same numbers as a table for screen readers.
    $rev = rorder_lite_revenue_by_month();
    $max = max(1.0, max($rev));
    $w = 600;
    $h = 220;
    $bw = 60;
    $gap = ($w - 6 * $bw) / 7;
    echo '<div class="card rorder-lite-chart"><h2>' . esc_html__('Subscription revenue, last 6 months', 'reordere-lite-subcriptions-for-woocommerce') . '</h2>';
    printf('<svg viewBox="0 0 %d %d" width="100%%" role="img" aria-label="%s">', (int) $w, (int) ($h + 40), esc_attr__('Subscription revenue per month', 'reordere-lite-subcriptions-for-woocommerce'));
    $i = 0;
    foreach ($rev as $month => $amount) {
        $bh = (int) round($amount / $max * ($h - 24));
        $x = (int) round($gap + $i * ($bw + $gap));
        $label = wp_date('M Y', strtotime($month . '-15'));
        printf('<rect x="%d" y="%d" width="%d" height="%d" rx="3" fill="#2271b1"><title>%s</title></rect>', (int) $x, (int) ($h - $bh), (int) $bw, (int) max(1, $bh), esc_html($label . ': ' . rorder_lite_money($amount)));
        printf('<text x="%d" y="%d" text-anchor="middle" font-size="12" fill="#1d2327">%s</text>', (int) ($x + $bw / 2), (int) max(12, $h - $bh - 6), esc_html(rorder_lite_money($amount)));
        printf('<text x="%d" y="%d" text-anchor="middle" font-size="12" fill="#50575e">%s</text>', (int) ($x + $bw / 2), (int) ($h + 20), esc_html(wp_date('M', strtotime($month . '-15'))));
        $i++;
    }
    echo '</svg><table class="screen-reader-text"><caption>' . esc_html__('Subscription revenue per month', 'reordere-lite-subcriptions-for-woocommerce') . '</caption><tbody>';
    foreach ($rev as $month => $amount) {
        printf('<tr><th>%s</th><td>%s</td></tr>', esc_html(wp_date('F Y', strtotime($month . '-15'))), esc_html(rorder_lite_money($amount)));
    }
    echo '</tbody></table><p class="description">' . esc_html__('Subscription lines of paid first and renewal orders, by payment date, before tax and shipping, minus refunds. One-time items in the same orders are not counted.', 'reordere-lite-subcriptions-for-woocommerce') . '</p></div>';

    echo '<p><a class="button button-primary" href="' . esc_url($list) . '">' . esc_html__('All subscriptions', 'reordere-lite-subcriptions-for-woocommerce') . '</a> <a class="button" href="' . esc_url(admin_url('admin.php?page=rorder-lite-storefront')) . '">' . esc_html__('Storefront settings', 'reordere-lite-subcriptions-for-woocommerce') . '</a> <a class="button" href="' . esc_url(admin_url('admin.php?page=rorder-lite-setup')) . '">' . esc_html__('Setup wizard', 'reordere-lite-subcriptions-for-woocommerce') . '</a> <a class="button-link" href="https://reordere.com/" target="_blank" rel="noopener noreferrer">' . esc_html__('Upgrade to ReordeRe Pro', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
    echo '</div>';
    echo '<style>.rorder-lite-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:16px 0}.rorder-lite-tile{display:flex;flex-direction:column;gap:4px;padding:16px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;text-decoration:none;color:#1d2327}.rorder-lite-tile:hover,.rorder-lite-tile:focus{border-color:#2271b1}.rorder-lite-tile__n{font-size:28px;font-weight:600;line-height:1.1}.rorder-lite-tile__l{color:#50575e}.rorder-lite-chart{max-width:760px}</style>';
}
