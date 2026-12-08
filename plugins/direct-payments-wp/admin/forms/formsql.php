<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

function digages_direct_get_record_and_amount_totals( $form_id ) {

    global $wpdb; 

    // Table name with proper escaping
    $table_name = $wpdb->prefix . 'digages_direct_payment';

    // Prepare the SQL query using placeholders and wpdb->prepare()
// Generate a unique cache key
$cache_key = 'digages_paymentstats' . $form_id;

// Try to retrieve cached results first
$results = wp_cache_get($cache_key);

// If no cached results exist, query the database
if (false === $results) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'digages_direct_payment';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $results = $wpdb->get_row(
        $wpdb->prepare(
            "
            SELECT 
                COUNT(*) AS total_records, 
                SUM(amount) AS total_amount 
            FROM %s 
            WHERE digages_form_id = %s
            ",
            $table_name,
            $form_id
        )
    );

    // Cache the results
    // Use a reasonable timeout, e.g., 1 hour (3600 seconds)
    wp_cache_set($cache_key, $results, 'digages', 3600);
}


    // Return the results
    return [
        'total_records' => $results->total_records,
        'total_amount'  => $results->total_amount,
    ];
}

// Usage example
// $form_id = esc_attr($form_id);
$result = digages_direct_get_record_and_amount_totals( $form_id );
