<?php
/**
 * Role assignment by subscription status (ReordeRe > Storefront > Customer roles): one role while
 * the customer has an active subscription, another once none is active. Only those two roles are
 * added or removed; other roles stay, administrators are never changed.
 *
 * @package ReordeRe Lite
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Statuses that count as "has an active subscription". */
function rorder_lite_access_statuses() {
    return (array) apply_filters('rorder_lite_access_statuses', array('active', 'pending-cancel', 'on-hold'));
}

/**
 * Pure decision: role to add and role to remove.
 *
 * @param string[] $statuses Statuses of all the customer's subscriptions.
 * @return array array(add, remove), '' for none.
 */
function rorder_lite_roles_decide(array $statuses, $active_role, $inactive_role) {
    $has_active = (bool) array_intersect($statuses, rorder_lite_access_statuses());
    // Inactive role only once the customer had a subscription past checkout (not for pending ones).
    $lapsed = !$has_active && (bool) array_diff($statuses, array('pending'));
    $add = $has_active ? $active_role : ($lapsed ? $inactive_role : '');
    $remove = $has_active ? $inactive_role : $active_role;
    return array((string) $add, $remove !== $add ? (string) $remove : '');
}

function rorder_lite_sync_roles($user_id, $subscription_id = 0) {
    global $wpdb;
    // A saved role that is not customer-level (saved before this check, or changed since) is ignored.
    $active_role = rorder_lite_role_is_safe((string) rorder_lite_setting('role_active')) ? (string) rorder_lite_setting('role_active') : '';
    $inactive_role = rorder_lite_role_is_safe((string) rorder_lite_setting('role_inactive')) ? (string) rorder_lite_setting('role_inactive') : '';
    $user = $user_id ? get_userdata((int) $user_id) : false;
    if ((!$active_role && !$inactive_role) || !$user || in_array('administrator', (array) $user->roles, true) || is_super_admin($user->ID)
        || in_array('administrator', array($active_role, $inactive_role), true)) {
        return;
    }
    $statuses = $wpdb->get_col($wpdb->prepare("SELECT sub_status FROM {$wpdb->prefix}subscription_details WHERE user_id = %d", $user->ID));
    if (!$statuses) {
        return;
    }
    list($add, $remove) = rorder_lite_roles_decide($statuses, $active_role, $inactive_role);
    $changes = array();
    if ($remove && in_array($remove, (array) $user->roles, true)) {
        $user->remove_role($remove);
        $changes[] = '-' . $remove;
    }
    if ($add && !in_array($add, (array) $user->roles, true) && get_role($add)) {
        $user->add_role($add);
        $changes[] = '+' . $add;
    }
    if (!$user->roles) {
        $user->add_role(get_role('customer') ? 'customer' : get_option('default_role', 'subscriber'));
    }
    if ($changes && $subscription_id) {
        /* translators: 1: user login, 2: role changes such as +member */
        rorder_lite_sa_add_note($subscription_id, sprintf(__('Roles of %1$s updated: %2$s.', 'reordere-lite-subcriptions-for-woocommerce'), $user->user_login, implode(', ', $changes)), 'roles');
    }
}

function rorder_lite_sync_roles_for_subscription($id) {
    $sub = rorder_lite_sa_get_subscription($id);
    if ($sub) {
        rorder_lite_sync_roles((int) $sub->user_id, (int) $id);
    }
}
add_action('rorder_lite_subscription_status_changed', 'rorder_lite_sync_roles_for_subscription', 20);
add_action('rorder_lite_subscription_created', 'rorder_lite_sync_roles_for_subscription', 20);
add_action('rorder_subscription_status_changed', 'rorder_lite_sync_roles_for_subscription', 20); // fired by other features when present

// Status changes made elsewhere (pause/resume, the hourly reactivation, other features) are picked up
// at the customer's next login and by an hourly sweep.
add_action('wp_login', function ($login, $user) {
    rorder_lite_sync_roles($user->ID);
}, 10, 2);

// Tell the admins when a saved role is ignored.
add_action('admin_notices', function () {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    foreach (array('role_active', 'role_inactive') as $key) {
        $role = (string) rorder_lite_setting($key);
        if ('' !== $role && !rorder_lite_role_is_safe($role)) {
            printf('<div class="notice notice-warning"><p>%s</p></div>', esc_html(sprintf(
                /* translators: %s: role key */
                __('ReordeRe: the role "%s" chosen for subscribers grants more than customer-level access, so it is ignored and never assigned. Choose a customer-level role under ReordeRe > Storefront.', 'reordere-lite-subcriptions-for-woocommerce'),
                $role
            )));
        }
    }
});

add_action('rorder_lite_roles_sweep', function () {
    global $wpdb;
    if (!rorder_lite_setting('role_active') && !rorder_lite_setting('role_inactive')) {
        return;
    }
    // ponytail: one pass over every subscriber per hour; batch with an offset if stores reach many thousands.
    foreach ($wpdb->get_col("SELECT DISTINCT user_id FROM {$wpdb->prefix}subscription_details WHERE user_id > 0") as $uid) {
        rorder_lite_sync_roles((int) $uid);
    }
});
add_action('init', function () {
    if (!wp_next_scheduled('rorder_lite_roles_sweep')) {
        wp_schedule_event(time() + 300, 'hourly', 'rorder_lite_roles_sweep');
    }
});
register_deactivation_hook(RORDER_LITE_SA_MAIN, function () {
    wp_clear_scheduled_hook('rorder_lite_roles_sweep');
});
