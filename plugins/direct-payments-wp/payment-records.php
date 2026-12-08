<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

function digages_direct_payment_register_ajax() {
    add_action('wp_ajax_digages_direct_payment_report', 'digages_direct_payment_ajax_report');
    add_action('wp_ajax_nopriv_digages_direct_payment_report', 'digages_direct_payment_ajax_report');
}
add_action('init', 'digages_direct_payment_register_ajax');

function digages_direct_payment_ajax_report() {
    global $wpdb;

    $table_name = $wpdb->prefix . 'digages_direct_payment';
    
    // Verify the nonce
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'payment_records')) {
        wp_send_json_error(array('message' => 'Nonce verification failed.'));
        return;
    }

    // Get parameters from AJAX request
    $time_range = isset($_POST['time_range']) ? sanitize_text_field(wp_unslash($_POST['time_range'])) : 'All';
    $currency = isset($_POST['currency']) ? sanitize_text_field(wp_unslash($_POST['currency'])) : 'All';

    // Query conditions
    $conditions = [];
    $query_args = [];
    $current_time = current_time('Y-m-d H:i:s');
    
    switch ($time_range) {
        case 'today':
            $conditions[] = "DATE(created_at) = %s";
            $query_args[] = gmdate('Y-m-d', strtotime($current_time));
            break;
        case 'yesterday':
            $conditions[] = "DATE(created_at) = %s";
            $query_args[] = gmdate('Y-m-d', strtotime('-1 day', strtotime($current_time)));
            break;
        case 'last_7_days':
            $conditions[] = "DATE(created_at) BETWEEN %s AND %s";
            $query_args[] = gmdate('Y-m-d', strtotime('-7 days', strtotime($current_time)));
            $query_args[] = gmdate('Y-m-d', strtotime($current_time));
            break;
        case 'this_month':
            $conditions[] = "MONTH(created_at) = MONTH(%s) AND YEAR(created_at) = YEAR(%s)";
            $query_args[] = $current_time;
            $query_args[] = $current_time;
            break;
        case 'this_year':
            $conditions[] = "YEAR(created_at) = YEAR(%s)";
            $query_args[] = $current_time;
            break;
        case 'all_time':
            // No conditions
            break;
        default:
            wp_send_json_error(array('message' => 'Invalid time range.'));
            return;
    }

    if ($currency !== 'All') {
        $conditions[] = "currency = %s";
        $query_args[] = $currency;
    }

    // Combine conditions
    $where_clause = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : ''; 

    // Use placeholders for `status`
    $query_confirmed = "SELECT SUM(amount) FROM $table_name $where_clause AND status = %s";
    $query_pending = "SELECT SUM(amount) FROM $table_name $where_clause AND status = %s";
    $query_count = "SELECT COUNT(*) FROM $table_name $where_clause";

    // Append status conditions
    $query_args_confirmed = array_merge($query_args, ['Confirmed']);
    $query_args_pending = array_merge($query_args, ['Pending']);

    // Secure database calls
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    $total_confirmed = $wpdb->get_var($wpdb->prepare($query_confirmed, $query_args_confirmed));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    $total_pending = $wpdb->get_var($wpdb->prepare($query_pending, $query_args_pending));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    $total_records = $wpdb->get_var($wpdb->prepare($query_count, $query_args));

    wp_send_json([
        'confirmed' => number_format((float)$total_confirmed, 2),
        'pending' => number_format((float)$total_pending, 2),
        'records' => (int)$total_records,
    ]);

    wp_die();
}
?>
