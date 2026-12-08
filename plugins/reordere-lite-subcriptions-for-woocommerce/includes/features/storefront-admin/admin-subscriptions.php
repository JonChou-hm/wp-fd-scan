<?php
/**
 * ReordeRe > All Subscription: one row per subscription with status views, search, filters and
 * bulk status actions; the edit screen (status, next payment date, details, orders) with the
 * activity log and admin notes. Replaces the 1.0 list (grouped by order) and status-only screen.
 *
 * @package ReordeRe Lite
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', function () {
    $hook = get_plugin_page_hookname('subscriptions', RORDER_LITE_SA_MENU);
    remove_all_actions($hook);
    add_action($hook, 'rorder_lite_subscriptions_page');
    add_action('load-' . $hook, 'rorder_lite_subscriptions_handle');
}, 20);

function rorder_lite_edit_url($id) {
    return admin_url('admin.php?page=subscriptions&action=edit&subscription_id=' . (int) $id);
}

/** Message shown after a redirect. */
function rorder_lite_flash($text, $type = 'success') {
    set_transient('rorder_lite_flash_' . get_current_user_id(), array($text, $type), 60);
}

/** Gateways (enabled first) with whether Lite renews them automatically. */
function rorder_lite_gateways() {
    $out = array();
    if (!function_exists('WC') || !WC()->payment_gateways()) {
        return $out;
    }
    $stripe = get_option('woocommerce_stripe_settings', array());
    $stripe_saved = is_array($stripe) && (!isset($stripe['saved_cards']) || 'yes' === $stripe['saved_cards']);
    $auto = function_exists('rorder_lite_fp_auto_gateways') ? rorder_lite_fp_auto_gateways() : array('stripe', 'razorpay', 'ppcp-gateway', 'ppcp-credit-card-gateway');
    foreach (WC()->payment_gateways()->payment_gateways() as $id => $gw) {
        $out[$id] = array(
            'title'   => wp_strip_all_tags($gw->get_method_title() ? $gw->get_method_title() : $gw->get_title()),
            'enabled' => 'yes' === $gw->enabled,
            // What the renewal engine charges by itself (rorder_lite_fp_auto_gateways(): Stripe cards and SEPA, iDEAL,
            // Bancontact, PayPal Payments, Razorpay); others get a payment link per renewal.
            'auto'    => 'yes' === $gw->enabled && in_array($id, $auto, true) && ('stripe' !== $id || $stripe_saved)
                && ('ppcp-gateway' !== $id || Rorder_Paypal_Payment_Helper::saves_paypal())
                && ('ppcp-credit-card-gateway' !== $id || Rorder_Paypal_Payment_Helper::saves_paypal('save_card_details')),
        );
    }
    return $out;
}

/** Sanitised list filters. */
function rorder_lite_list_args($src) {
    $s = isset($src['s']) && is_string($src['s']) ? sanitize_text_field(wp_unslash($src['s'])) : '';
    $status = isset($src['sub_status']) && is_string($src['sub_status']) ? sanitize_key($src['sub_status']) : '';
    return array(
        'sub_status' => $status,
        's'          => $s,
        'due'        => isset($src['due']) && is_scalar($src['due']) ? min(366, absint($src['due'])) : 0,
        'gateway'    => isset($src['gateway']) && is_string($src['gateway']) ? sanitize_key(wp_unslash($src['gateway'])) : '',
        // Start date range (Y-m-d, site dates).
        'from'       => isset($src['from']) && is_string($src['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $src['from']) ? $src['from'] : '',
        'to'         => isset($src['to']) && is_string($src['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $src['to']) ? $src['to'] : '',
    );
}

/** @return array array(WHERE sql, params) (table alias sd, users alias u). */
function rorder_lite_list_where(array $args) {
    global $wpdb;
    $w = array('1=1');
    $p = array();
    if ('' !== $args['sub_status']) {
        if ('paused-or-on-hold' === $args['sub_status']) { // dashboard tile
            $w[] = "sd.sub_status IN ('paused', 'on-hold')";
        } else {
            $w[] = 'sd.sub_status = %s';
            $p[] = $args['sub_status'];
        }
    }
    if ($args['due']) {
        $w[] = 'sd.subscription_end_date >= %s AND sd.subscription_end_date <= %s';
        $p[] = gmdate('Y-m-d H:i:s');
        $p[] = gmdate('Y-m-d H:i:s', time() + $args['due'] * DAY_IN_SECONDS);
    }
    if ('' !== $args['gateway']) {
        $w[] = 'sd.payment_mode = %s';
        $p[] = $args['gateway'];
    }
    if ('' !== $args['from']) {
        $w[] = 'sd.subscription_start_date >= %s';
        $p[] = get_gmt_from_date($args['from'] . ' 00:00:00');
    }
    if ('' !== $args['to']) {
        $w[] = 'sd.subscription_start_date <= %s';
        $p[] = get_gmt_from_date($args['to'] . ' 23:59:59');
    }
    if ('' !== $args['s']) {
        $like = '%' . $wpdb->esc_like($args['s']) . '%';
        $w[] = '(sd.id = %d OR u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s OR p.post_title LIKE %s)';
        array_push($p, (int) ltrim($args['s'], '#'), $like, $like, $like, $like);
    }
    return array(implode(' AND ', $w), $p);
}

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

if (!class_exists('Rorder_Lite_Subscriptions_Table')) {
    class Rorder_Lite_Subscriptions_Table extends WP_List_Table {

        /** @var array */
        protected $args = array();

        /** @var array */
        protected $gateways = array();

        public function __construct() {
            parent::__construct(array('singular' => 'subscription', 'plural' => 'subscriptions', 'ajax' => false));
            $this->args = rorder_lite_list_args($_GET); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters
        }

        public function get_columns() {
            return array(
                'cb'         => '<input type="checkbox" />',
                'id'         => __('Subscription', 'reordere-lite-subcriptions-for-woocommerce'),
                'status'     => __('Status', 'reordere-lite-subcriptions-for-woocommerce'),
                'customer'   => __('Customer', 'reordere-lite-subcriptions-for-woocommerce'),
                'product'    => __('Product', 'reordere-lite-subcriptions-for-woocommerce'),
                'total'      => __('Recurring total', 'reordere-lite-subcriptions-for-woocommerce'),
                'next'       => __('Next payment', 'reordere-lite-subcriptions-for-woocommerce'),
                'payment'    => __('Payment method', 'reordere-lite-subcriptions-for-woocommerce'),
                'start'      => __('Start date', 'reordere-lite-subcriptions-for-woocommerce'),
            );
        }

        protected function get_sortable_columns() {
            return array('id' => array('id', true), 'total' => array('total', false), 'next' => array('next', false), 'start' => array('start', false));
        }

        protected function get_bulk_actions() {
            return array(
                'activate' => __('Change status to active', 'reordere-lite-subcriptions-for-woocommerce'),
                'on-hold'  => __('Change status to on hold', 'reordere-lite-subcriptions-for-woocommerce'),
                'inactive' => __('Change status to inactive', 'reordere-lite-subcriptions-for-woocommerce'),
                'cancel'   => __('Change status to cancelled', 'reordere-lite-subcriptions-for-woocommerce'),
            );
        }

        protected function column_cb($item) {
            /* translators: %d: subscription id */
            return sprintf('<label class="screen-reader-text" for="sub-%1$d">%2$s</label><input type="checkbox" id="sub-%1$d" name="subscription[]" value="%1$d" />', (int) $item->id, esc_html(sprintf(__('Select subscription #%d', 'reordere-lite-subcriptions-for-woocommerce'), $item->id)));
        }

        protected function column_id($item) {
            $url = rorder_lite_edit_url($item->id);
            return sprintf('<a href="%s"><strong>#%d</strong></a>', esc_url($url), (int) $item->id)
                . $this->row_actions(array('edit' => sprintf('<a href="%s">%s</a>', esc_url($url), esc_html__('View / edit', 'reordere-lite-subcriptions-for-woocommerce'))));
        }

        protected function column_status($item) {
            return sprintf('<span class="subscription-status-badge status-%s">%s</span>', esc_attr($item->sub_status), esc_html(rorder_lite_sa_status_label($item->sub_status)));
        }

        protected function column_customer($item) {
            if (!$item->customer_email) {
                return esc_html__('Unknown customer', 'reordere-lite-subcriptions-for-woocommerce');
            }
            return sprintf('<a href="%s">%s</a><br><small>%s</small>', esc_url(get_edit_user_link((int) $item->user_id)), esc_html($item->customer_name), esc_html($item->customer_email));
        }

        protected function column_product($item) {
            /* translators: %s: product id */
            $title = $item->product_title ? $item->product_title : sprintf(__('Product #%s', 'reordere-lite-subcriptions-for-woocommerce'), $item->product_id);
            return sprintf('<a href="%s">%s</a>', esc_url((string) get_edit_post_link((int) $item->product_id)), esc_html($title));
        }

        protected function column_total($item) {
            $units = rorder_lite_sf_units();
            $every = in_array($item->subscription_duration, $units, true) ? rorder_lite_sf_every((int) $item->subscription_period, $item->subscription_duration) : '';
            return wp_kses_post(wc_price($item->subscription_price)) . ($every ? '<br><small>' . esc_html($every) . '</small>' : '');
        }

        protected function column_next($item) {
            return in_array($item->sub_status, array('active', 'on-hold', 'pending', 'paused'), true) ? esc_html(rorder_lite_sa_date($item->subscription_end_date)) : '&ndash;';
        }

        protected function column_payment($item) {
            if (!$item->payment_mode) {
                return '&ndash;';
            }
            $g = isset($this->gateways[$item->payment_mode]) ? $this->gateways[$item->payment_mode] : array('title' => $item->payment_mode, 'auto' => false);
            // This subscription, as the renewal engine sees it (a PayPal subscription without a saved method renews by link).
            $auto = $g['auto'] && (!function_exists('rorder_lite_fp_is_auto') || rorder_lite_fp_is_auto($item));
            return esc_html($g['title']) . '<br><small>' . esc_html($auto ? __('automatic renewal', 'reordere-lite-subcriptions-for-woocommerce') : __('renewal by payment link', 'reordere-lite-subcriptions-for-woocommerce')) . '</small>';
        }

        protected function column_start($item) {
            return esc_html(rorder_lite_sa_date($item->subscription_start_date));
        }

        protected function column_default($item, $column_name) {
            return '';
        }

        /** Filters: payment method and start date range. */
        protected function extra_tablenav($which) {
            if ('top' !== $which) {
                return;
            }
            global $wpdb;
            $used = $wpdb->get_col("SELECT DISTINCT payment_mode FROM {$wpdb->prefix}subscription_details WHERE payment_mode <> ''");
            echo '<div class="alignleft actions"><label class="screen-reader-text" for="rl-gateway">' . esc_html__('Payment method', 'reordere-lite-subcriptions-for-woocommerce') . '</label><select id="rl-gateway" name="gateway"><option value="">' . esc_html__('All payment methods', 'reordere-lite-subcriptions-for-woocommerce') . '</option>';
            foreach ((array) $used as $id) {
                $title = isset($this->gateways[$id]) ? $this->gateways[$id]['title'] : $id;
                printf('<option value="%s" %s>%s</option>', esc_attr($id), selected($this->args['gateway'], $id, false), esc_html($title));
            }
            echo '</select> ';
            printf('<label>%1$s <input type="date" name="from" value="%2$s" style="width:auto;max-width:11em;display:inline-block"></label> <label>%3$s <input type="date" name="to" value="%4$s" style="width:auto;max-width:11em;display:inline-block"></label> ', esc_html__('Started from', 'reordere-lite-subcriptions-for-woocommerce'), esc_attr($this->args['from']), esc_html__('to', 'reordere-lite-subcriptions-for-woocommerce'), esc_attr($this->args['to']));
            submit_button(__('Filter', 'reordere-lite-subcriptions-for-woocommerce'), '', 'filter_action', false);
            echo '</div>';
        }

        public function no_items() {
            esc_html_e('No subscriptions found.', 'reordere-lite-subcriptions-for-woocommerce');
        }

        protected function get_views() {
            global $wpdb;
            $counts = array();
            foreach ($wpdb->get_results("SELECT sub_status, COUNT(*) AS n FROM {$wpdb->prefix}subscription_details GROUP BY sub_status") as $r) {
                $counts[$r->sub_status] = (int) $r->n;
            }
            $base = remove_query_arg(array('sub_status', 'paged', 'due', 's', 'gateway', 'from', 'to'));
            $cur = $this->args['sub_status'];
            $views = array('all' => sprintf('<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url($base), '' === $cur ? ' class="current" aria-current="page"' : '', esc_html__('All', 'reordere-lite-subcriptions-for-woocommerce'), array_sum($counts)));
            foreach ($counts as $status => $n) {
                $views[$status] = sprintf('<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url(add_query_arg('sub_status', $status, $base)), $status === $cur ? ' class="current" aria-current="page"' : '', esc_html(rorder_lite_sa_status_label($status)), $n);
            }
            return $views;
        }

        public function prepare_items() {
            global $wpdb;
            $this->gateways = rorder_lite_gateways();
            $per_page = 20;
            list($where, $params) = rorder_lite_list_where($this->args);
            $t = $wpdb->prefix . 'subscription_details';
            $from = "FROM $t sd LEFT JOIN {$wpdb->users} u ON u.ID = sd.user_id LEFT JOIN {$wpdb->posts} p ON p.ID = sd.product_id";
            $count_sql = "SELECT COUNT(*) $from WHERE $where";
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names and the WHERE built above; values are placeholders
            $total = (int) ($params ? $wpdb->get_var($wpdb->prepare($count_sql, $params)) : $wpdb->get_var($count_sql));
            $columns = array('id' => 'sd.id', 'total' => 'sd.subscription_price', 'next' => 'sd.subscription_end_date', 'start' => 'sd.subscription_start_date');
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $orderby_key = isset($_GET['orderby']) && is_string($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : '';
            $orderby = isset($columns[$orderby_key]) ? $columns[$orderby_key] : 'sd.id';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $order = isset($_GET['order']) && is_string($_GET['order']) && 'asc' === sanitize_key(wp_unslash($_GET['order'])) ? 'ASC' : 'DESC';
            $sql = "SELECT sd.*, u.display_name AS customer_name, u.user_email AS customer_email, p.post_title AS product_title $from WHERE $where ORDER BY $orderby $order, sd.id DESC LIMIT %d OFFSET %d";
            $this->items = $wpdb->get_results($wpdb->prepare($sql, array_merge($params, array($per_page, ($this->get_pagenum() - 1) * $per_page))));
            // phpcs:enable
            $this->set_pagination_args(array('total_items' => $total, 'per_page' => $per_page));
            $this->_column_headers = array($this->get_columns(), array(), $this->get_sortable_columns(), 'id');
        }
    }
}

/** POST handling before output: bulk actions, search/filter redirect, edit save, notes. */
function rorder_lite_subscriptions_handle() {
    if (!isset($_SERVER['REQUEST_METHOD']) || 'POST' !== $_SERVER['REQUEST_METHOD'] || !current_user_can('manage_woocommerce')) {
        return;
    }
    $who = wp_get_current_user()->user_login;
    // Edit screen.
    if (isset($_POST['rorder_lite_edit'])) {
        $id = absint($_POST['rorder_lite_edit']);
        check_admin_referer('rorder_lite_edit_' . $id);
        $sub = rorder_lite_sa_get_subscription($id);
        if (!$sub) {
            wp_die(esc_html__('Subscription not found.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        if (isset($_POST['add_note'])) {
            if ('' !== $note) {
                /* translators: 1: admin login, 2: note */
                rorder_lite_sa_add_note($id, sprintf(__('Note by %1$s: %2$s', 'reordere-lite-subcriptions-for-woocommerce'), $who, $note), 'note');
                rorder_lite_flash(__('Note added.', 'reordere-lite-subcriptions-for-woocommerce'));
            }
            wp_safe_redirect(rorder_lite_edit_url($id));
            exit;
        }
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : $sub->sub_status;
        $allowed = rorder_lite_sa_statuses() + array($sub->sub_status => '');
        $status = isset($allowed[$status]) ? $status : $sub->sub_status;
        $next = null;
        $raw = isset($_POST['next_payment']) ? sanitize_text_field(wp_unslash($_POST['next_payment'])) : '';
        $shown = isset($_POST['next_payment_shown']) ? sanitize_text_field(wp_unslash($_POST['next_payment_shown'])) : '';
        // The form shows minutes only: an untouched field must not rewrite the stored time (seconds) and requeue.
        if ('' !== $raw && $raw !== $shown) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $raw)) {
                rorder_lite_flash(__('Enter the next payment date as date and time.', 'reordere-lite-subcriptions-for-woocommerce'), 'error');
                wp_safe_redirect(rorder_lite_edit_url($id));
                exit;
            }
            $next = get_gmt_from_date(str_replace('T', ' ', $raw) . ':00'); // site time in the form, UTC in the table
        }
        /* translators: %s: admin login */
        $r = rorder_lite_sa_change($id, $status, $next, sprintf(__('by %s', 'reordere-lite-subcriptions-for-woocommerce'), $who));
        if (is_wp_error($r)) {
            rorder_lite_flash($r->get_error_message(), 'error');
        } else {
            $msg = $r ? __('Subscription updated.', 'reordere-lite-subcriptions-for-woocommerce') : __('Nothing changed.', 'reordere-lite-subcriptions-for-woocommerce');
            $fresh = rorder_lite_sa_get_subscription($id);
            if ($fresh && 'active' === $fresh->sub_status && !function_exists('rorder_lite_set_subscription_status') && strtotime($fresh->subscription_end_date . ' UTC') < time()) {
                $msg .= ' ' . __('The next payment date is in the past: an overdue renewal is queued only if its date is today or within the catch-up window (30 days, not before the update to 1.2.0); otherwise set a future date.', 'reordere-lite-subcriptions-for-woocommerce');
            }
            if ('' !== $note) {
                /* translators: 1: admin login, 2: note */
                rorder_lite_sa_add_note($id, sprintf(__('Note by %1$s: %2$s', 'reordere-lite-subcriptions-for-woocommerce'), $who, $note), 'note');
            }
            rorder_lite_flash($msg);
        }
        wp_safe_redirect(rorder_lite_edit_url($id));
        exit;
    }
    // List: bulk actions, or move search/filter values into the URL.
    $action = isset($_POST['action']) && '-1' !== $_POST['action'] ? sanitize_key(wp_unslash($_POST['action'])) : (isset($_POST['action2']) && '-1' !== $_POST['action2'] ? sanitize_key(wp_unslash($_POST['action2'])) : '');
    $back = add_query_arg(array_filter(array_merge(array('page' => 'subscriptions'), rorder_lite_list_args($_POST))), admin_url('admin.php'));
    $map = array('activate' => 'active', 'on-hold' => 'on-hold', 'inactive' => 'inactive', 'cancel' => 'cancelled');
    if ($action && isset($map[$action])) {
        check_admin_referer('bulk-subscriptions');
        $ids = isset($_POST['subscription']) ? array_filter(array_map('absint', (array) wp_unslash($_POST['subscription']))) : array();
        $done = 0;
        foreach ($ids as $id) {
            /* translators: %s: admin login */
            $r = rorder_lite_sa_change($id, $map[$action], null, sprintf(__('bulk action by %s', 'reordere-lite-subcriptions-for-woocommerce'), $who));
            $done += true === $r ? 1 : 0;
        }
        /* translators: 1: changed count, 2: selected count */
        rorder_lite_flash(sprintf(__('%1$d of %2$d subscriptions updated (the others already had that status or were renewing).', 'reordere-lite-subcriptions-for-woocommerce'), $done, count($ids)));
    }
    wp_safe_redirect($back);
    exit;
}

function rorder_lite_print_flash() {
    $flash = get_transient('rorder_lite_flash_' . get_current_user_id());
    if ($flash) {
        delete_transient('rorder_lite_flash_' . get_current_user_id());
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', 'error' === $flash[1] ? 'error' : 'success', esc_html($flash[0]));
    }
}

function rorder_lite_subscriptions_page() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen selection only
    if (isset($_GET['action'], $_GET['subscription_id']) && 'edit' === $_GET['action']) {
        rorder_lite_edit_screen(absint($_GET['subscription_id']));
        return;
    }
    $table = new Rorder_Lite_Subscriptions_Table();
    $table->prepare_items();
    echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__('Subscriptions', 'reordere-lite-subcriptions-for-woocommerce') . '</h1><hr class="wp-header-end">';
    rorder_lite_print_flash();
    $table->views();
    echo '<form method="post"><input type="hidden" name="sub_status" value="' . esc_attr(rorder_lite_list_args($_GET)['sub_status']) . '">'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $table->search_box(__('Search customer, product or #ID', 'reordere-lite-subcriptions-for-woocommerce'), 'rorder-lite-sub');
    $table->display();
    echo '</form></div>';
}

function rorder_lite_edit_screen($id) {
    $sub = rorder_lite_sa_get_subscription($id);
    echo '<div class="wrap rorder-lite-edit">';
    if (!$sub) {
        echo '<h1>' . esc_html__('Subscription not found', 'reordere-lite-subcriptions-for-woocommerce') . '</h1></div>';
        return;
    }
    /* translators: %d: subscription id */
    echo '<h1 class="wp-heading-inline">' . esc_html(sprintf(__('Subscription #%d', 'reordere-lite-subcriptions-for-woocommerce'), $id)) . '</h1> <a class="page-title-action" href="' . esc_url(admin_url('admin.php?page=subscriptions')) . '">' . esc_html__('All subscriptions', 'reordere-lite-subcriptions-for-woocommerce') . '</a><hr class="wp-header-end">';
    rorder_lite_print_flash();
    $user = get_userdata((int) $sub->user_id);
    $product = wc_get_product((int) $sub->product_id);
    $gateways = rorder_lite_gateways();
    $g = isset($gateways[$sub->payment_mode]) ? $gateways[$sub->payment_mode] : array('title' => $sub->payment_mode, 'auto' => false);
    $units = rorder_lite_sf_units();
    $every = in_array($sub->subscription_duration, $units, true) ? rorder_lite_sf_every((int) $sub->subscription_period, $sub->subscription_duration) : $sub->subscription_period . ' ' . $sub->subscription_duration;
    $next_local = $sub->subscription_end_date ? wp_date('Y-m-d\TH:i', strtotime($sub->subscription_end_date . ' UTC')) : '';

    echo '<div class="rorder-lite-cols"><div class="rorder-lite-main">';
    echo '<div class="card"><h2>' . esc_html__('Details', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><table class="widefat striped"><tbody>';
    $rows = array(
        __('Status', 'reordere-lite-subcriptions-for-woocommerce')         => esc_html(rorder_lite_sa_status_label($sub->sub_status)) . ($sub->paused_until ? ' ' . esc_html(sprintf(/* translators: %s: date */ __('(until %s)', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_sa_date($sub->paused_until))) : ''),
        __('Customer', 'reordere-lite-subcriptions-for-woocommerce')       => $user ? sprintf('<a href="%s">%s</a> &lt;%s&gt;', esc_url(get_edit_user_link($user->ID)), esc_html($user->display_name), esc_html($user->user_email)) : esc_html__('Unknown customer', 'reordere-lite-subcriptions-for-woocommerce'),
        __('Product', 'reordere-lite-subcriptions-for-woocommerce')        => $product ? sprintf('<a href="%s">%s</a>', esc_url((string) get_edit_post_link($product->get_id())), esc_html($product->get_name())) : esc_html('#' . $sub->product_id),
        __('Recurring total', 'reordere-lite-subcriptions-for-woocommerce') => wp_kses_post(wc_price($sub->subscription_price)) . ' ' . esc_html($every),
        __('Payment method', 'reordere-lite-subcriptions-for-woocommerce') => esc_html($g['title'] . ' (' . ($g['auto'] && (!function_exists('rorder_lite_fp_is_auto') || rorder_lite_fp_is_auto($sub)) ? __('automatic renewal', 'reordere-lite-subcriptions-for-woocommerce') : __('renewal by payment link', 'reordere-lite-subcriptions-for-woocommerce')) . ')'),
        __('Start date', 'reordere-lite-subcriptions-for-woocommerce')     => esc_html(rorder_lite_sa_date($sub->subscription_start_date, true)),
        __('Next payment', 'reordere-lite-subcriptions-for-woocommerce')   => esc_html(rorder_lite_sa_date($sub->subscription_end_date, true)),
    );
    foreach ($rows as $label => $html) {
        echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
    }
    $orders = array();
    foreach (rorder_lite_subscription_order_ids($sub) as $i => $oid) {
        $o = wc_get_order($oid);
        if ($o) {
            $orders[] = sprintf('<a href="%s">#%s</a> %s (%s, %s)', esc_url($o->get_edit_order_url()), esc_html($o->get_order_number()), esc_html(0 === $i ? __('first order', 'reordere-lite-subcriptions-for-woocommerce') : __('renewal', 'reordere-lite-subcriptions-for-woocommerce')), esc_html(wc_get_order_status_name($o->get_status())), wp_kses_post($o->get_formatted_order_total()));
        }
    }
    echo '<tr><th scope="row">' . esc_html__('Orders', 'reordere-lite-subcriptions-for-woocommerce') . '</th><td>' . ($orders ? implode('<br>', $orders) : '&ndash;') . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
    echo '</tbody></table></div>';

    echo '<div class="card"><h2>' . esc_html__('Edit', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><form method="post">';
    wp_nonce_field('rorder_lite_edit_' . $id);
    echo '<input type="hidden" name="rorder_lite_edit" value="' . (int) $id . '"><table class="form-table" role="presentation">';
    echo '<tr><th><label for="rl-status">' . esc_html__('Status', 'reordere-lite-subcriptions-for-woocommerce') . '</label></th><td><select id="rl-status" name="status">';
    foreach (rorder_lite_sa_statuses() + array($sub->sub_status => rorder_lite_sa_status_label($sub->sub_status)) as $k => $label) {
        printf('<option value="%s" %s>%s</option>', esc_attr($k), selected($sub->sub_status, $k, false), esc_html($label));
    }
    echo '</select><p class="description">' . esc_html__('Only active subscriptions renew. Changing the status or date drops a renewal that is queued but not yet charged, and queues it again from the new values.', 'reordere-lite-subcriptions-for-woocommerce') . '</p></td></tr>';
    // The customer feature's panel (below, on the rorder_admin_subscription_details hook) has its own
    // date editor and activity log: show them once.
    $panel = (bool) has_action('rorder_admin_subscription_details', 'rorder_lite_admin_panel');
    if (!$panel) {
        /* translators: %s: timezone */
        printf('<tr><th><label for="rl-next">%1$s</label></th><td><input type="datetime-local" id="rl-next" name="next_payment" value="%2$s"><input type="hidden" name="next_payment_shown" value="%2$s"><p class="description">%3$s</p></td></tr>', esc_html__('Next payment date', 'reordere-lite-subcriptions-for-woocommerce'), esc_attr($next_local), esc_html(sprintf(__('Site time (%s).', 'reordere-lite-subcriptions-for-woocommerce'), wp_timezone_string())));
    }
    echo '<tr><th><label for="rl-note">' . esc_html__('Note (optional)', 'reordere-lite-subcriptions-for-woocommerce') . '</label></th><td><textarea id="rl-note" name="note" rows="2" class="large-text"></textarea></td></tr>';
    echo '</table><p>';
    submit_button(__('Save subscription', 'reordere-lite-subcriptions-for-woocommerce'), 'primary', 'save', false);
    echo ' <button type="submit" class="button" name="add_note" value="1">' . esc_html__('Add note only', 'reordere-lite-subcriptions-for-woocommerce') . '</button></p></form></div>';
    echo '</div>';
    if (!$panel) {
        echo '<div class="rorder-lite-side"><div class="card"><h2>' . esc_html__('Activity log', 'reordere-lite-subcriptions-for-woocommerce') . '</h2>';
        $notes = rorder_lite_sa_get_notes($id);
        if (!$notes) {
            echo '<p>' . esc_html__('No activity recorded yet.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
        } else {
            echo '<ul class="rorder-lite-log">';
            foreach ($notes as $n) {
                printf('<li class="rorder-lite-log__%s"><p>%s</p><small>%s%s</small></li>', esc_attr($n['type']), esc_html($n['text']), esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $n['time'])), $n['user'] ? esc_html(' · ' . $n['user']) : '');
            }
            echo '</ul>';
        }
        echo '</div></div>';
    }
    echo '</div>';
    // Panels of other features (cancellation reason, status actions, ...).
    do_action('rorder_admin_subscription_details', (int) $id, (array) $sub);
    echo '</div>';
    echo '<style>.rorder-lite-cols{display:flex;gap:20px;flex-wrap:wrap;align-items:flex-start}.rorder-lite-main{flex:2 1 520px;min-width:0}.rorder-lite-side{flex:1 1 300px;min-width:0}.rorder-lite-edit .card{max-width:none;margin-top:16px}.rorder-lite-edit .widefat th{width:160px}.rorder-lite-log{margin:0}.rorder-lite-log li{padding:8px 10px;margin:0 0 8px;background:#f6f7f7;border-left:3px solid #c3c4c7}.rorder-lite-log li p{margin:0 0 4px}.rorder-lite-log__admin,.rorder-lite-log__note{border-left-color:#2271b1!important}.rorder-lite-log__renewal{border-left-color:#00a32a!important}.rorder-lite-log small{color:#646970}</style>';
}
