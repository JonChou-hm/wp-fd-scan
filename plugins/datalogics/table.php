<?php
if ( ! defined( 'ABSPATH' ) ) exit; 

function datalogics_create_shipping_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'datalogics_shipping_locations';

    // Check if table exists using the WordPress function
    $table_exists = $wpdb->get_results(
        $wpdb->prepare("SHOW TABLES LIKE %s", $table_name)
    );

    // If table doesn't exist, create it
    if (empty($table_exists)) {
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            locations LONGTEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) $charset_collate;";

        // Include the necessary upgrade file to run dbDelta
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // Use dbDelta to create or update the table structure
        dbDelta($sql);
    }
}

register_activation_hook(__FILE__, 'datalogics_create_shipping_table');


function datalogics_save_shipping_locations($locations) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'datalogics_shipping_locations';

    datalogics_create_shipping_table();

    // Serialize to store arrays/objects safely
    $locations_serialized = maybe_serialize($locations);

    // Check if there's already an entry
    $existing = $wpdb->get_var("SELECT id FROM $table_name LIMIT 1");

    if ($existing) {
        // Update if exists
        $wpdb->update(
            $table_name,
            ['locations' => $locations_serialized],
            ['id' => $existing],
            ['%s'],
            ['%d']
        );
    } else {
        // Insert new record if none exists
        $wpdb->insert(
            $table_name,
            ['locations' => $locations_serialized],
            ['%s']
        );
    }
}


function datalogics_get_shipping_locations() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'datalogics_shipping_locations';

    datalogics_create_shipping_table();

    $result = $wpdb->get_var("SELECT locations FROM $table_name LIMIT 1");

    return $result ? maybe_unserialize($result) : [];
}

