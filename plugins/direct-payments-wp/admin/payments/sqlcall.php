<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly



global $wpdb;

// Table name
$table_name = $wpdb->prefix . 'digages_direct_payment';

// Verify the nonce before processing form data
if (isset($_GET['_wpnonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'pagination_nonce')) {
    wp_die('Nonce verification failed');
}


// Get the number of days from the option
$cancel_pending_days = (int) get_option('digages_direct_payments_cancel_pending', 0);

// Perform status updates if the option value is greater than 0
if ($cancel_pending_days > 0) {
    // Current date and time
    $current_datetime = current_time('mysql');
    // Update the status for expired entries
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
   $rows_updated = $wpdb->query($wpdb->prepare("
        UPDATE %i
        SET status = 'Cancelled'
        WHERE status = 'Pending'
          AND TIMESTAMP(created_at) <= TIMESTAMP(DATE_SUB(%s, INTERVAL %d DAY))
    ",$table_name, $current_datetime, $cancel_pending_days));
    
}


// Fetch payment data
$current_status = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : 'any';

// Count entries by status
function digages_count_entries_by_status($status) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'digages_direct_payment';
    $query ='';
    if ($status === 'any') {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $allcount = $wpdb->query($wpdb->prepare("SELECT COUNT(*) FROM %i",$table_name));
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $allcount = $wpdb->query($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = %s",$table_name, $status));
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    return $wpdb->get_var($query);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    $allcount = $wpdb->get_var($query);
}

// Get counts for each status
$all_entries_count = digages_count_entries_by_status('any');
$processing_entries_count = digages_count_entries_by_status('processing');
$on_hold_entries_count = digages_count_entries_by_status('pending');
$completed_entries_count = digages_count_entries_by_status('confirmed');
$cancelled_entries_count = digages_count_entries_by_status('cancelled');

// Function to generate status link with active styling
function digages_get_status_link($status, $current_status, $count, $label) {
    $is_active = ($status === $current_status);
    $link_style = $is_active ? 'color: #000; text-decoration: none; font-weight: 600;' : 'color: #3858E9;';
    $count_style = 'color: #666666;'; // Lighter gray color for counts

    return sprintf(
        '<a href="%s" style="%s">%s <span style="%s">(%s)</span></a>',
        esc_url(add_query_arg(array('page' => 'direct-payment', 'status' => esc_attr($status)))),
        esc_attr($link_style),
        esc_html($label),
        esc_attr($count_style),
        esc_html($count)
    );
}

// Display status counts with links
echo '<p>';
echo wp_kses_post(digages_get_status_link('any', $current_status, $all_entries_count, 'All')) . ' | ';
echo wp_kses_post(digages_get_status_link('confirmed', $current_status, $completed_entries_count, 'Comfirmed')) . ' | ';
echo wp_kses_post(digages_get_status_link('pending', $current_status, $on_hold_entries_count, 'Pending')) . ' | ';
echo wp_kses_post(digages_get_status_link('cancelled', $current_status, $cancelled_entries_count, 'Cancelled'));
echo '</p>';

// Pagination
$items_per_page = 20;
$current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
$offset = ($current_page - 1) * $items_per_page;

// Fetch paginated data based on status
if ($current_status === 'any') {
    $query = $wpdb->prepare("SELECT * FROM %i ORDER BY created_at DESC LIMIT %d OFFSET %d",$table_name, $items_per_page, $offset);
} else {
    $query = $wpdb->prepare("SELECT * FROM %i WHERE status = %s ORDER BY created_at DESC LIMIT %d OFFSET %d",$table_name, $current_status, $items_per_page, $offset);
}
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
$results = $wpdb->get_results($query, ARRAY_A);

// Total entries count for pagination
$total_entries = ($current_status === 'any') ? $all_entries_count : digages_count_entries_by_status($current_status);
$total_pages = ceil($total_entries / $items_per_page);

// Display the entries
echo '<form method="post" id="digages-bulk-payment-form">';
wp_nonce_field('digages_desktop_form_submitted', 'digages_desktop_form_nonce');
include_once(plugin_dir_path(__FILE__) . 'headerpart.php');


// Pagination links
$pagination_nonce = wp_create_nonce('pagination_nonce');
// Note: </form> is intentionally closed in payments.php after desktopview.php and mobileview.php
// so that the payment checkboxes in those files are included inside the form.
?>
