<?php
/**
 * Storefront and admin features (Lite 1.1.0): plan selector layouts and plan cards, one-time purchase
 * toggle, recurring totals (classic and block checkout), direct links with a plan, setup wizard,
 * overview dashboard, subscriptions list and edit screen with an activity log, checkout account
 * mode, role assignment by status, WPML/Polylang plan strings.
 *
 * Loaded by one require line in the main plugin file. Settings: ReordeRe > Storefront.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RORDER_LITE_SA_VERSION', '1.2.1');
define('RORDER_LITE_SA_DIR', __DIR__ . '/');
define('RORDER_LITE_SA_URL', plugin_dir_url(__FILE__));
define('RORDER_LITE_SA_MAIN', dirname(__DIR__, 3) . '/reordere-lite-subcriptions-for-woocommerce.php');
/** Slug of the ReordeRe top-level menu (the plugin name used by the admin class). */
define('RORDER_LITE_SA_MENU', 'reordere-lite-subcriptions-for-woocommerce');

/* ---------------------------------------------------------------- Settings */

/** Default value of every setting of this feature. */
function rorder_lite_settings_defaults() {
    return array(
        // Stores that already picked a 1.0 "Plan view" keep it until they choose a new layout.
        'layout'           => get_option('rorder_selected_plan_view') ? 'classic' : 'stacked',
        'default_choice'   => 'subscription',
        'heading'          => '',
        'accent'           => '#2563eb',
        'text'             => '#1f2937',
        'border'           => '#d1d5db',
        'badge'            => '#2563eb',
        'radius'           => 10,
        'show_savings'     => 'yes',
        'catalog_price'    => 'yes',
        'recurring_totals' => 'yes',
        'accounts'         => 'require',
        'role_active'      => '',
        'role_inactive'    => '',
    );
}

/** One setting (stored together in the rorder_lite_settings option). */
function rorder_lite_setting($key) {
    $all = get_option('rorder_lite_settings', array());
    $defaults = rorder_lite_settings_defaults();
    $value = is_array($all) && isset($all[$key]) ? $all[$key] : (isset($defaults[$key]) ? $defaults[$key] : '');
    if ('heading' === $key && '' === $value) {
        $value = __('Choose how you want to buy', 'reordere-lite-subcriptions-for-woocommerce');
    }
    return $value;
}

/** Roles that can be assigned (never administrator). */
function rorder_lite_assignable_roles() {
    $roles = array();
    foreach (wp_roles()->get_names() as $key => $name) {
        if (rorder_lite_role_is_safe($key)) {
            $roles[$key] = translate_user_role($name);
        }
    }
    return $roles;
}

/**
 * A role may be given by subscription status only when it grants nothing beyond customer-level
 * access: every granted capability must be read or level_0 (Customer and Subscriber qualify; Shop
 * Manager, Editor and custom roles with store or content capabilities do not). Checked on save and
 * again every time a role is applied, so a role that gains capabilities later is never handed out.
 */
function rorder_lite_role_is_safe($role) {
    $r = $role ? get_role($role) : null;
    if (!$r || 'administrator' === $role) {
        return false;
    }
    foreach ((array) $r->capabilities as $cap => $granted) {
        if ($granted && !in_array($cap, array('read', 'level_0'), true)) {
            return false;
        }
    }
    return true;
}

function rorder_lite_sanitize_settings($in) {
    $in = is_array($in) ? $in : array();
    $d = rorder_lite_settings_defaults();
    $out = array();
    $layouts = rorder_lite_sf_layouts();
    $out['layout'] = isset($in['layout'], $layouts[$in['layout']]) ? $in['layout'] : $d['layout'];
    $out['default_choice'] = isset($in['default_choice']) && 'one-time' === $in['default_choice'] ? 'one-time' : 'subscription';
    $out['heading'] = isset($in['heading']) ? sanitize_text_field($in['heading']) : '';
    foreach (array('accent', 'text', 'border', 'badge') as $k) {
        $c = isset($in[$k]) ? sanitize_hex_color($in[$k]) : '';
        $out[$k] = $c ? $c : $d[$k];
    }
    $out['radius'] = isset($in['radius']) ? max(0, min(40, absint($in['radius']))) : $d['radius'];
    foreach (array('show_savings', 'catalog_price', 'recurring_totals') as $k) {
        $out[$k] = empty($in[$k]) ? 'no' : 'yes';
    }
    $out['accounts'] = isset($in['accounts']) && 'auto' === $in['accounts'] ? 'auto' : 'require';
    $roles = rorder_lite_assignable_roles();
    foreach (array('role_active', 'role_inactive') as $k) {
        $out[$k] = isset($in[$k]) && isset($roles[$in[$k]]) ? $in[$k] : '';
    }
    return $out;
}

/** Save some settings, keeping the others. */
function rorder_lite_save_settings(array $changes) {
    $all = array();
    foreach (array_keys(rorder_lite_settings_defaults()) as $k) {
        $all[$k] = rorder_lite_setting($k);
    }
    $raw = get_option('rorder_lite_settings', array());
    $all['heading'] = is_array($raw) && isset($raw['heading']) ? $raw['heading'] : ''; // empty = translatable default
    update_option('rorder_lite_settings', rorder_lite_sanitize_settings(array_merge($all, $changes)));
}

/* ---------------------------------------------------------------- Subscriptions */

/**
 * Statuses an admin can set. The customer feature (includes/features/customer), when loaded, owns the
 * status list, status changes and activity log; this feature uses them and only falls back to its own.
 */
function rorder_lite_sa_statuses() {
    if (function_exists('rorder_lite_statuses')) {
        return rorder_lite_statuses();
    }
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

function rorder_lite_sa_status_label($status) {
    $all = rorder_lite_sa_statuses();
    return isset($all[$status]) ? $all[$status] : ucwords(str_replace('-', ' ', (string) $status));
}

function rorder_lite_sa_get_subscription($id) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}subscription_details WHERE id = %d", (int) $id));
}

/** Order ids of a subscription, original first ("original,renewal,..." column). */
function rorder_lite_subscription_order_ids($sub) {
    return array_values(array_filter(array_map('absint', explode(',', (string) $sub->order_id))));
}

/** Plain-text amount for the activity log. */
function rorder_lite_money($amount) {
    return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8');
}

/* ---------------------------------------------------------------- Activity log */

/** The customer feature's activity log (its own table) is loaded. */
function rorder_lite_sa_shared_log() {
    return function_exists('rorder_lite_add_note') && function_exists('rorder_lite_get_notes');
}

/**
 * Append a note to a subscription's activity log: the customer feature's log when loaded, else one row
 * per note in reordere_subscriptions_meta (unique meta_key per note, so writers never overwrite each other).
 */
function rorder_lite_sa_add_note($subscription_id, $text, $type = 'system') {
    global $wpdb;
    if (rorder_lite_sa_shared_log()) {
        rorder_lite_add_note($subscription_id, $text, $type);
        return;
    }
    $user = wp_get_current_user();
    $wpdb->insert($wpdb->prefix . 'reordere_subscriptions_meta', array(
        'subscription_id' => (int) $subscription_id,
        'meta_key'        => '_rorder_lite_note_' . gmdate('YmdHis') . '_' . wp_generate_password(8, false, false),
        'meta_value'      => wp_json_encode(array(
            'time' => time(),
            'type' => sanitize_key($type),
            'user' => $user && $user->exists() ? $user->user_login : '',
            'text' => wp_strip_all_tags((string) $text),
        )),
    ), array('%d', '%s', '%s'));
}

/** Notes of a subscription, newest first: array of time, type, user, text. */
function rorder_lite_sa_get_notes($subscription_id) {
    global $wpdb;
    $notes = array();
    if (rorder_lite_sa_shared_log()) {
        foreach ((array) rorder_lite_get_notes($subscription_id, 200) as $n) {
            $u = !empty($n->actor_id) ? get_userdata((int) $n->actor_id) : null;
            $notes[] = array('time' => (int) strtotime(get_gmt_from_date($n->created_at) . ' UTC'), 'type' => (string) $n->type, 'user' => $u ? $u->user_login : '', 'text' => (string) $n->note);
        }
        return $notes;
    }
    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT meta_value FROM {$wpdb->prefix}reordere_subscriptions_meta WHERE subscription_id = %d AND meta_key LIKE %s ORDER BY id DESC LIMIT 200",
        (int) $subscription_id,
        $wpdb->esc_like('_rorder_lite_note_') . '%'
    ));
    foreach ((array) $rows as $json) {
        $n = json_decode((string) $json, true);
        if (is_array($n) && isset($n['text'])) {
            $notes[] = $n;
        }
    }
    return $notes;
}

/* ---------------------------------------------------------------- Changes (locked, logged) */

/**
 * Drop the queued (not yet charged) renewal of a subscription and its scheduled run, so the queue
 * picks the subscription up again with its current status and date.
 */
function rorder_lite_requeue($id) {
    global $wpdb;
    $wpdb->delete($wpdb->prefix . 'subscription_cron_order_details', array('subscription_id' => (int) $id, 'sub_status' => 'pending'), array('%d', '%s'));
    if (function_exists('as_unschedule_all_actions')) {
        as_unschedule_all_actions('process_subscription_renewal', array((int) $id));
        as_unschedule_all_actions('process_subscription_renewal', array((string) $id));
    }
}

/**
 * Change status and/or next payment date under the subscription lock (never while a renewal runs).
 *
 * @param int         $id
 * @param string|null $status   New status, null to keep.
 * @param string|null $next_gmt New next payment date (UTC Y-m-d H:i:s), null to keep.
 * @param string      $source   Who made the change, for the log ("bulk action", "admin").
 * @return bool|WP_Error True when something changed.
 */
function rorder_lite_sa_change($id, $status = null, $next_gmt = null, $source = '') {
    global $wpdb;
    if (function_exists('rorder_lock_subscription') && !rorder_lock_subscription($id)) {
        return new WP_Error('locked', __('This subscription is being renewed right now. Please try again in a moment.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    try {
        $sub = rorder_lite_sa_get_subscription($id);
        if (!$sub) {
            return new WP_Error('missing', __('Subscription not found.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        $who = $source ? $source : __('admin', 'reordere-lite-subcriptions-for-woocommerce');
        // Razorpay bills native subscriptions on its own schedule: a local date would not move its charge.
        if (null !== $next_gmt && strtotime($next_gmt) !== strtotime((string) $sub->subscription_end_date)) {
            if (function_exists('rorder_lite_razorpay_date_refused')) {
                $refused = rorder_lite_razorpay_date_refused($sub, strtotime($next_gmt . ' UTC'));
                if (is_wp_error($refused)) {
                    return $refused;
                }
            } elseif (function_exists('reordere_get_subscription_meta') && reordere_get_subscription_meta($id, 'razorpay_subscription_id')) {
                return new WP_Error('razorpay', __('This subscription is billed by Razorpay on its own schedule, and Razorpay cannot move its payment date, so the date was not changed. To bill on another date, cancel it and have the customer subscribe again.', 'reordere-lite-subcriptions-for-woocommerce'));
            }
        }
        $changed = false;
        $old = $sub->sub_status;
        if (null !== $status && $status !== $old) {
            /* translators: 1: old status, 2: new status, 3: who */
            $note = sprintf(__('Status changed from %1$s to %2$s (%3$s).', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_sa_status_label($old), rorder_lite_sa_status_label($status), $who);
            if (function_exists('rorder_lite_set_subscription_status')) {
                // Customer feature: atomic change, logged, emails and its own follow-ups (requeue, end a pause, ...).
                if (!rorder_lite_set_subscription_status($id, $status, $note)) {
                    return new WP_Error('status', __('The status could not be changed. Please reload the page.', 'reordere-lite-subcriptions-for-woocommerce'));
                }
            } else {
                $data = array('sub_status' => $status);
                if ('paused' === $old) {
                    $data['paused_until'] = null;
                }
                if (!$wpdb->update($wpdb->prefix . 'subscription_details', $data, array('id' => (int) $id, 'sub_status' => $old))) {
                    return new WP_Error('db', __('The subscription could not be saved.', 'reordere-lite-subcriptions-for-woocommerce'));
                }
                rorder_lite_sa_add_note($id, $note, 'status');
                do_action('rorder_lite_subscription_status_changed', (int) $id, $old, $status, $note);
            }
            rorder_lite_requeue($id); // a queued renewal was copied from the old status
            $changed = true;
            $sub = rorder_lite_sa_get_subscription($id);
        }
        if (null !== $next_gmt && $sub && strtotime($next_gmt) !== strtotime((string) $sub->subscription_end_date)) {
            if (false === $wpdb->update($wpdb->prefix . 'subscription_details', array('subscription_end_date' => $next_gmt), array('id' => (int) $id))) {
                return new WP_Error('db', __('The subscription could not be saved.', 'reordere-lite-subcriptions-for-woocommerce'));
            }
            rorder_lite_requeue($id); // a queued renewal was copied from the old date
            /* translators: 1: old date, 2: new date, 3: who */
            rorder_lite_sa_add_note($id, sprintf(__('Next payment date changed from %1$s to %2$s (%3$s).', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_sa_date($sub->subscription_end_date, true), rorder_lite_sa_date($next_gmt, true), $who), 'change');
            $changed = true;
        }
        return $changed;
    } finally {
        if (function_exists('rorder_unlock_subscription')) {
            rorder_unlock_subscription($id);
        }
    }
}

/** UTC date from the table, shown in the site timezone. */
function rorder_lite_sa_date($gmt, $with_time = false) {
    if (!$gmt || '0000-00-00 00:00:00' === $gmt) {
        return '–';
    }
    $ts = strtotime($gmt . ' UTC');
    return wp_date(get_option('date_format') . ($with_time ? ' ' . get_option('time_format') : ''), $ts);
}

/* ---------------------------------------------------------------- Log subscriptions and renewals */

// Subscriptions created from an order: the 1.0 handler passes the rows it inserted, from whichever trigger
// (payment, order-received page) created them, so each is logged and announced exactly once.
add_action('rorder_lite_order_subscriptions_inserted', function ($order_id, $ids) {
    foreach ($ids as $id) {
        /* translators: %d: order number */
        rorder_lite_sa_add_note($id, sprintf(__('Subscription created from order #%d.', 'reordere-lite-subcriptions-for-woocommerce'), $order_id), 'created');
        do_action('rorder_lite_subscription_created', (int) $id, (int) $order_id);
    }
}, 10, 2);

// Renewal orders carry _subscription_id on their line: log their payment outcome on the subscription.
add_action('woocommerce_order_status_changed', function ($order_id, $from, $to, $order) {
    if (!$order instanceof WC_Order || !in_array($to, array('processing', 'completed', 'failed', 'cancelled', 'refunded'), true)) {
        return;
    }
    foreach ($order->get_items() as $item) {
        $sid = (int) $item->get_meta('_subscription_id');
        if ($sid) {
            /* translators: 1: order number, 2: old status, 3: new status, 4: amount */
            rorder_lite_sa_add_note($sid, sprintf(__('Renewal order #%1$d: %2$s to %3$s (%4$s).', 'reordere-lite-subcriptions-for-woocommerce'), $order_id, wc_get_order_status_name($from), wc_get_order_status_name($to), rorder_lite_money($order->get_total())), 'renewal');
            break;
        }
    }
}, 10, 4);

require_once __DIR__ . '/plans.php';
require_once __DIR__ . '/selector.php';
require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/links.php';
require_once __DIR__ . '/roles.php';
if (is_admin()) {
    require_once __DIR__ . '/admin-product.php';
    require_once __DIR__ . '/admin-settings.php';
    require_once __DIR__ . '/admin-dashboard.php';
    require_once __DIR__ . '/admin-subscriptions.php';
    require_once __DIR__ . '/wizard.php';
}
