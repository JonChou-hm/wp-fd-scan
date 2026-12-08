<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

function neuroon_uninstall_cleanup() {
    neuroon_remove_connector_lifecycle();
    neuroon_delete_search_options();
    neuroon_delete_transients();
    neuroon_sweep_search_options();
    neuroon_drop_custom_tables();
    neuroon_unschedule_search_hooks();
    neuroon_clear_conversion_data();
    delete_metadata('user', 0, 'neuroon_tips_dismissed', '', true);

    if (defined('WP_DEBUG') && WP_DEBUG) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Guarded by WP_DEBUG
        error_log('Neuroon: Plugin data cleaned up successfully');
    }
}

function neuroon_remove_connector_lifecycle() {
    $neuroon_connector_autoload = plugin_dir_path( __FILE__ ) . 'vendor/autoload_packages.php';
    if ( ! is_readable( $neuroon_connector_autoload ) ) {
        return;
    }
    require_once $neuroon_connector_autoload;
    if ( ! class_exists( '\Neuroon\Connector\Lifecycle\Lifecycle' ) ) {
        return;
    }
    try {
        \Neuroon\Connector\Lifecycle\Lifecycle::uninstall( WP_UNINSTALL_PLUGIN );
    } catch ( \Throwable $error ) {
        do_action( 'neuroon_connector_uninstall_failed', $error );
    }
}

function neuroon_delete_search_options() {
    delete_option('neuroon_verification_code');

    delete_option('neuroon_data_processing_consent');
    delete_option('neuroon_data_processing_consent_at');
    delete_option('neuroon_data_processing_consent_origin');
    delete_option('neuroon_tracking_consent');
    delete_option('neuroon_tracking_consent_at');
    delete_option('neuroon_tracking_prompt_dismissed');
    delete_option('neuroon_autosync_enabled');
    delete_option('neuroon_autosync_interval');
    delete_option('neuroon_autosync_frequency');
    delete_option('neuroon_autosync_notified');
    delete_option('neuroon_autosync_consecutive_failures');
    delete_option('neuroon_product_sync_db_version');
    delete_option('neuroon_db_version');
    delete_option('neuroon_analytics_history');
    delete_option('neuroon_upgrade_attempts');
    delete_option('neuroon_last_sync_time');
    delete_option('neuroon_reconciliation_done');
    delete_option('neuroon_reconciliation_discarded');
    delete_option('neuroon_reconciliation_first_detected');
    delete_option('neuroon_last_drift_detection_date');
    delete_option('neuroon_remote_audit_last');
    delete_option('neuroon_disconnected_shop_id');
    delete_option('neuroon_disconnected_at');
    delete_option('neuroon_gem_last_state');
    delete_option('neuroon_credential_revoked');
    delete_option('neuroon_plugin_version');
    delete_option('neuroon_shop_created_at_requeued');
    delete_option('neuroon_shop_created_at_requeue_cursor');
    delete_option('neuroon_shop_created_at_requeue_scheduled_for');
    delete_option('neuroon_shop_created_at_requeue_checked_at');
    delete_option('neuroon_shop_created_at_requeue_failures');
    delete_option('neuroon_activated_at');
    delete_option('neuroon_deactivated_at');
    delete_option('neuroon_debug_mode');
    delete_option('neuroon_search_page_id');
    delete_option('neuroon_global_bubble_enabled');
    delete_option('neuroon_menu_block_hooks_enabled');
    delete_option('neuroon_batch_size');
    delete_option('neuroon_sync_fields');
    delete_option('neuroon_sync_prices_with_tax');

    delete_option('neuroon_orphan_detection_pending');
    delete_option('neuroon_orphan_detection_started_at');
    delete_option('neuroon_orphan_detection_completed_at');
    delete_option('neuroon_last_drift_detection');
    delete_option('neuroon_price_rules_fingerprint');
    delete_option('neuroon_full_review_state');
    delete_option('neuroon_widget_theme');
    delete_option('neuroon_widget_locale');
    delete_option('neuroon_widget_layout');
    delete_option('neuroon_widget_display_mode');
    delete_option('neuroon_widget_placeholder');
    delete_option('neuroon_widget_primary_color');
    delete_option('neuroon_widget_results_per_page');
    delete_option('neuroon_widget_show_suggestions');
    delete_option('neuroon_widget_show_filters');
    delete_option('neuroon_widget_show_voice');
    delete_option('neuroon_widget_show_image');
    delete_option('neuroon_widget_show_ai');
    delete_option('neuroon_widget_show_comparison');
    delete_option('neuroon_widget_show_prices');
    delete_option('neuroon_widget_show_brands');
    delete_option('neuroon_widget_click_tracking');
    delete_option('neuroon_widget_show_cart');
    delete_option('neuroon_widget_styles');
    delete_option('neuroon_widget_dimensions');
    delete_option('neuroon_widget_debug');
    delete_option('neuroon_widget_custom_css');
    delete_option('neuroon_dev_api_url');
    delete_option('neuroon_seamless_enabled');
    delete_option('neuroon_seamless_mode');
    delete_option('neuroon_seamless_custom_selectors');
    delete_option('neuroon_seamless_exclude_selectors');
    delete_option('neuroon_seamless_layout');
    delete_option('neuroon_seamless_theme');
    delete_option('neuroon_menu_enabled');
    delete_option('neuroon_menu_locations');
    delete_option('neuroon_menu_position');
    delete_option('neuroon_menu_layout');
    delete_option('neuroon_menu_placeholder');
    delete_option('neuroon_menu_theme');
    delete_option('widget_neuroon_search_widget');
}

function neuroon_delete_transients() {
    delete_transient('neuroon_admin_notice');
    delete_transient('neuroon_autosync_last_result');
    delete_transient('neuroon_last_drift_check_stats');
    delete_transient('neuroon_last_autoretry_stats');
    delete_transient('neuroon_last_autosync_stats');
    delete_transient('neuroon_autosync_checked');
    delete_transient('neuroon_reconciliation_notice');
    delete_transient('neuroon_orphan_detection_result');
}

function neuroon_sweep_search_options() {
    global $wpdb;

    $swept_names = array();
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    foreach (array(
        $wpdb->esc_like('neuroon_') . '%',
        $wpdb->esc_like('_transient_neuroon_') . '%',
        $wpdb->esc_like('_transient_timeout_neuroon_') . '%',
    ) as $pattern) {
        $swept_names = array_merge($swept_names, $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
            $pattern
        )));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $pattern
        ));
    }
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

    foreach (array_unique($swept_names) as $option_name) {
        wp_cache_delete($option_name, 'options');
    }
    wp_cache_delete('alloptions', 'options');
    wp_cache_delete('notoptions', 'options');
}

function neuroon_drop_custom_tables() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'neuroon_product_sync';
    // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query("DROP TABLE IF EXISTS {$table_name}");
    // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    $locks_table_name = $wpdb->prefix . 'neuroon_locks';
    // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query("DROP TABLE IF EXISTS {$locks_table_name}");
    // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    $activity_log_table = $wpdb->prefix . 'neuroon_activity_log';
    // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query("DROP TABLE IF EXISTS {$activity_log_table}");
    // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

}

function neuroon_unschedule_search_hooks() {
    $cron_hooks = array(
        'neuroon_auto_sync_cron',
        'neuroon_drift_detection_cron',
        'neuroon_auto_retry_cron',
        'neuroon_post_activation_reconciliation',
        'neuroon_async_orphan_detection',
        'neuroon_retry_conversion',
        'neuroon_gem_observation_cron',
        'neuroon_shop_created_at_requeue_batch',
    );
    foreach ($cron_hooks as $hook) {
        wp_unschedule_hook($hook);
    }
    if (function_exists('as_unschedule_all_actions')) {
        foreach ($cron_hooks as $hook) {
            as_unschedule_all_actions($hook);
        }
    }
    wp_unschedule_hook('neuroon_families_drain_cron');
}

function neuroon_clear_conversion_data() {
    global $wpdb;
    delete_option('neuroon_tracked_conversions');
    delete_option('neuroon_conversion_log');
    delete_option('neuroon_failed_conversions');
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_neuroon_conversion_tracked', '_neuroon_attributed_products', '_neuroon_conversion_attributed', '_neuroon_attributed_value', '_neuroon_rejected_lines', '_neuroon_delivered_lines', '_neuroon_clicks_raw', '_neuroon_clicks_source', '_neuroon_visitor_consent')");
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wc_orders_meta_table = $wpdb->prefix . 'wc_orders_meta';
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wc_orders_meta_table))) === $wc_orders_meta_table) {
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("DELETE FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key IN ('_neuroon_conversion_tracked', '_neuroon_attributed_products', '_neuroon_conversion_attributed', '_neuroon_attributed_value', '_neuroon_rejected_lines', '_neuroon_delivered_lines', '_neuroon_clicks_raw', '_neuroon_clicks_source', '_neuroon_visitor_consent')");
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

neuroon_uninstall_cleanup();
