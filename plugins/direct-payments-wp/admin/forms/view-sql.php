<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

global $wpdb;

// Table name
$table_name = $wpdb->prefix . 'digages_direct_payment';

// Verify the nonce before processing form data
if (isset($_GET['_wpnonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'pagination_nonce')) {
    wp_die('Nonce verification failed');
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$total_amount = $wpdb->get_var($wpdb->prepare(
    "SELECT SUM(amount) FROM %i WHERE `digages_form_id` = %s",
    $table_name, 
    $form_id
));
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$total_records = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM %i WHERE `digages_form_id` = %s", 
    $table_name,
    $form_id
));


// Fetch payment data
$current_status = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : 'any';

// Count entries by status
function digages_count_entries_by_status($status) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'digages_direct_payment';
    if ($status === 'any') {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $query = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i",$table_name));
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $query = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE status = %s",$table_name, $status
        ));
    }
    return $query;
}


// Pagination
$items_per_page = 9;
$current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
$offset = ($current_page - 1) * $items_per_page;

// Fetch paginated data based on status
if ($current_status === 'any') {
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $results = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM %i WHERE `digages_form_id` = %s ORDER BY created_at DESC LIMIT %d OFFSET %d", 
        $table_name,
        $form_id, // Use %d for form_id as it's an integer
        $items_per_page, 
        $offset   
    ),
        ARRAY_A
    );
} else {

}

// Total entries count for pagination
$all_entries_count = '0';
$total_entries = ($current_status === 'any') ? $all_entries_count : digages_count_entries_by_status($current_status);
$total_pages = ceil($total_entries / $items_per_page);


// Pagination links
$pagination_nonce = wp_create_nonce('pagination_nonce'); 
?>
