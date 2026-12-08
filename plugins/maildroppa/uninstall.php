<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit opt-in uninstall removes only plugin-owned tables and transient rows.

/**
 * Removes data for the current site only after the administrator explicitly opted in.
 */
function maildroppa_uninstall_current_site(): bool
{
    if (! (bool) get_option('maildroppa_uninstall_cleanup', false)) {
        return false;
    }

    $subscriptions = get_option('maildroppa_account_webhook_subscriptions', []);
    $reconciliationItems = get_option('maildroppa_account_webhook_reconciliation', []);

    if ((is_array($subscriptions) && $subscriptions !== [])
        || (is_array($reconciliationItems) && $reconciliationItems !== [])) {
        return false;
    }

    wp_clear_scheduled_hook('maildroppa_deliver_wordpress_events');
    wp_clear_scheduled_hook('maildroppa_prune_wordpress_event_deliveries');
    wp_clear_scheduled_hook('maildroppa_prune_account_webhook_events');
    wp_clear_scheduled_hook('maildroppa_refresh_hosted_signup_forms');
    wp_clear_scheduled_hook('maildroppa_woocommerce_connection_check');
    wp_unschedule_hook('maildroppa_woocommerce_checkout_delivery');
    wp_unschedule_hook('maildroppa_woocommerce_revocation_expiry');

    global $wpdb;

    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'maildroppa_event_deliveries'));
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'maildroppa_webhook_events'));
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'maildroppa_woocommerce_checkouts'));
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like('maildroppa_shop_nonce_') . '%', $wpdb->esc_like('maildroppa_erasure_') . '%', $wpdb->esc_like('maildroppa_revocation_') . '%'));
    $transientPattern = $wpdb->esc_like('_transient_maildroppa_opt_in_') . '%';
    $transientTimeoutPattern = $wpdb->esc_like('_transient_timeout_maildroppa_opt_in_') . '%';
    $wpdb->query($wpdb->prepare(
        "DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->options,
        $transientPattern,
        $transientTimeoutPattern,
        $wpdb->esc_like('_transient_maildroppa_report_') . '%',
        $wpdb->esc_like('_transient_timeout_maildroppa_report_') . '%',
        $wpdb->esc_like('_transient_maildroppa_forms_report_') . '%',
        $wpdb->esc_like('_transient_timeout_maildroppa_forms_report_') . '%',
        $wpdb->esc_like('_transient_maildroppa_account_profile_') . '%',
        $wpdb->esc_like('_transient_timeout_maildroppa_account_profile_') . '%'
    ));

    delete_post_meta_by_key('_maildroppa_contact_form_signup');
    delete_post_meta_by_key('_maildroppa_wpforms_signup');
    delete_post_meta_by_key('_maildroppa_newsletter_request');
    delete_post_meta_by_key('_maildroppa_cart_id');
    delete_post_meta_by_key('_maildroppa_erasure_id');
    delete_post_meta_by_key('_maildroppa_erasure_credential_id');
    $checkoutConsentPattern = $wpdb->esc_like('_wc_other/maildroppa/newsletter-') . '%';
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $checkoutConsentPattern));
    $orderMetaTable = $wpdb->prefix . 'wc_orders_meta';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($orderMetaTable))) !== null) {
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE meta_key = %s OR meta_key = %s OR meta_key LIKE %s',
            $orderMetaTable, '_maildroppa_newsletter_request', '_maildroppa_cart_id', $checkoutConsentPattern));
    }

    $optionNames = [
        'widget_maildroppa_signup_form',
        'maildroppa_options',
        'maildroppa_setup_state',
        'maildroppa_connected_account',
        'maildroppa_last_cron_run',
        'maildroppa_global_forms',
        'maildroppa_form_display_rules',
        'maildroppa_website_signups',
        'maildroppa_uninstall_cleanup',
        'maildroppa_encryption_key_v1',
        'maildroppa_hosted_signup_forms_cache',
        'maildroppa_hosted_signup_forms_refresh_state',
        'maildroppa_hosted_signup_forms_refresh_lock',
        'maildroppa_wordpress_signup_forms',
        'maildroppa_wordpress_user_events',
        'maildroppa_undelivered_wordpress_user_event',
        'maildroppa_wordpress_event_delivery_schema',
        'maildroppa_account_webhook_subscriptions',
        'maildroppa_account_webhook_reconciliation',
        'maildroppa_account_webhook_event_schema',
        'maildroppa_woocommerce_connection',
        'maildroppa_woocommerce_connection_lock',
        'maildroppa_woocommerce_signup',
        'maildroppa_woocommerce_checkout_schema',
    ];

    foreach ($optionNames as $optionName) {
        delete_option($optionName);
    }
    return true;
}

$maildroppaAllSitesCleaned = true;
if (is_multisite()) {
    $maildroppaSiteIds = get_sites(['fields' => 'ids', 'number' => 0]);

    foreach ($maildroppaSiteIds as $maildroppaSiteId) {
        switch_to_blog((int) $maildroppaSiteId);
        try {
            if (! maildroppa_uninstall_current_site()) {
                $maildroppaAllSitesCleaned = false;
            }
        } finally {
            restore_current_blog();
        }
    }
} else {
    $maildroppaAllSitesCleaned = maildroppa_uninstall_current_site();
}

if ($maildroppaAllSitesCleaned) {
    delete_metadata('user', 0, 'maildroppa_hide_empty_fields', '', true);
    delete_metadata('user', 0, 'maildroppa_connection_notice_dismissed', '', true);
    delete_metadata('user', 0, 'maildroppa_subscribers_per_page', '', true);
}
