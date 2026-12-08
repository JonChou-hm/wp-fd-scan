<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Hook on plugin activation
//register_activation_hook(__FILE__, 'digages_direct_payment_create_table');

// Create or update database tables
function digages_direct_payment_create_table() {
    global $wpdb;

    $payment_table_name = $wpdb->prefix . 'digages_direct_payment';
    $screenshot_table_name = $wpdb->prefix . 'digages_screenshots';
    $charset_collate = $wpdb->get_charset_collate();

    // Payment table schema with 'routing' column added
    $sql_payment_table = "CREATE TABLE $payment_table_name (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        first_name VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        last_name VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        email VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        phone VARCHAR(20) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        amount DECIMAL(10, 2) NOT NULL,
        account_number VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        account_provider VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        account_name VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        sort_code VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        iban VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        swift VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        routing VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        account_tag VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        payment_method VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        currency VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        transaction_id VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        digages_form_id VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        description VARCHAR(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
        status VARCHAR(255) COLLATE utf8mb4_unicode_520_ci DEFAULT 'Pending' NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
        PRIMARY KEY (id)
    ) $charset_collate;";

    // Screenshot table schema
    $sql_screenshot_table = "CREATE TABLE $screenshot_table_name (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        order_id VARCHAR(255) NOT NULL,
        screenshot_url TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
        PRIMARY KEY (id)
    ) $charset_collate;";

    // Load upgrade functions
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    // Create or update tables
    dbDelta($sql_payment_table);
    dbDelta($sql_screenshot_table);

    // Save current DB schema version
    update_option('digages_direct_db_version', '1.2.2');
}

function digages_direct_maybe_upgrade_table() {
    $current_version = get_option('digages_direct_db_version');

    // If the saved version is not the latest, re-run table creation to apply new schema
    if ($current_version !== '1.2.2') {
        digages_direct_payment_create_table();
    }
}
