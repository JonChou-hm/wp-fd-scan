<?php
// uninstall.php
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}


if (is_multisite()) {
    $sites = get_sites(['number' => 0]);
    foreach ($sites as $site) {
        switch_to_blog((int) $site->blog_id);
        eaee_cleanup_site();
        restore_current_blog();
    }
} else {
    eaee_cleanup_site();
}


function eaee_cleanup_site()
{
    global $wpdb;

    delete_transient('eaee_customer_data_cache');
    delete_site_transient('eaee_customer_data_cache');
    delete_option('_transient_eaee_customer_data_cache');
    delete_option('_site_transient_eaee_customer_data_cache');
    delete_transient('eaee_last_api_update_time');
    delete_transient('eaee_product_trends_backoff');
    wp_clear_scheduled_hook('eaee_product_trends_refresh');
    wp_clear_scheduled_hook('eaee_product_trends_refresh_now');

    $specific_options = [
        'eaee_license_id',
        'eafatura_uuid',
        'eaee_manual_invoice_kargo_enabled',
        'eaee_log_tracking_enabled',
        'eaee_logging_enabled',
        'eaee_default_vat_rate',
        'eaee_vat_exemption_note',
        'eaee_auto_invoice',
        'eaee_invoice_trigger',
        'eaee_pos_provider',
        'eaee_hezarfen_key',
        'eaee_plugin_version',
        'eaee_do_onboarding_redirect',
        'eaee_integration',
        'eaee_shipping_company',
        'eaee_yurtici_normal_saved',
        'eaee_yurtici_tahsilatli_saved',
        'eaee_mng_normal_saved',
        'eaee_mng_tahsilatli_saved',
        'eaee_aras_normal_saved',
        'eaee_aras_tahsilatli_saved',
        'eaee_enable_shipped_status',
        'eaee_enable_shipped_email',
        'eaee_shipped_email_message'
    ];

    foreach ($specific_options as $opt) {
        delete_option($opt);
    }
    $like = $wpdb->esc_like('eaee_') . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup requires direct DB query; not cacheable.
    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
        $like
    ));
    if ($rows) {
        foreach ($rows as $name) {
            delete_option($name);
        }
    }

    // 3) Özel DB tabloları (loglar)
    $logs_table = $wpdb->prefix . 'eaee_logs';
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier; DROP cannot use placeholders.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Intentional schema cleanup on uninstall.
    $wpdb->query("DROP TABLE IF EXISTS {$logs_table}");

    $descriptions = ['Eafatura Otomatik Entegrasyon Anahtarı', 'Eafatura.com'];
    if (isset($wpdb->prefix)) {
        $api_table = $wpdb->prefix . 'woocommerce_api_keys';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall cleanup; direct query is intentional and not cacheable. Table name is an internal identifier; values are prepared.
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$api_table} WHERE description IN (%s, %s)",
            $descriptions[0],
            $descriptions[1]
        ));
    }
}

/**
 * Basit, güvenli dizin silici (kullanıyorsan aç).
 */
function eaee_rrmdir($dir)
{
    // Prefer WP_Filesystem for directory operations
    if (! function_exists('WP_Filesystem')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    global $wp_filesystem;
    if (! $wp_filesystem) {
        WP_Filesystem();
    }
    if ($wp_filesystem) {
        if ($wp_filesystem->is_dir($dir)) {
            // Recursive remove via WP API
            $wp_filesystem->rmdir($dir, true);
        }
        return;
    }

    // Fallback (should rarely happen). Use wp_delete_file for files.
    if (! is_dir($dir)) {
        return;
    }
    $items = @scandir($dir);
    if (! is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ('.' === $item || '..' === $item) {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            eaee_rrmdir($path);
        } else {
            // Use core helper rather than unlink
            wp_delete_file($path);
        }
    }
    // phpcs:ignore WordPressVIPMinimum.FilesystemOperations.RmdirDirectory -- Fallback when WP_Filesystem is unavailable.
    @rmdir($dir);
}
