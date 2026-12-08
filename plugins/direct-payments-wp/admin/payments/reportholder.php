<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

global $wpdb;

// Get today's date and currency for filtering
$today = gmdate('Y-m-d');
$currencyreport = wp_kses_post(get_option('digages_direct_payments_currencies'));

// Function to get cached total amount and record count
function digages_get_total_amount($currency, $status, $date) {
    global $wpdb;

    // Generate cache keys
    $cache_key_amount = 'digages_direct_' . strtolower($status) . '_total_' . $currency . '_' . $date;
    $cache_key_count = 'digages_direct_' . strtolower($status) . '_count_' . $currency . '_' . $date;

    // Attempt to retrieve cached values
    $total_amount = wp_cache_get($cache_key_amount, 'digages_direct');
    $total_count = wp_cache_get($cache_key_count, 'digages_direct');

    if (false === $total_amount || false === $total_count) {
        // Prepare and execute the query
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $result = $wpdb->get_row($wpdb->prepare(
            "
            SELECT SUM(amount) as total_amount, COUNT(*) as total_count
            FROM {$wpdb->prefix}digages_direct_payment
            WHERE currency = %s
            AND status = %s
            AND DATE(created_at) = %s
            ",
            $currency,
            $status,
            $date
        ));

        // Cache the results for 10 minutes
        $total_amount = $result->total_amount ? $result->total_amount : 0;
        $total_count = $result->total_count ? $result->total_count : 0;

        wp_cache_set($cache_key_amount, $total_amount, 'digages_direct', 600);
        wp_cache_set($cache_key_count, $total_count, 'digages_direct', 600);
    }

    return [
        'total_amount' => $total_amount,
        'total_count' => $total_count,
    ];
}

// Fetch confirmed and pending totals and counts
$confirmed_data = digages_get_total_amount($currencyreport, 'Confirmed', $today);
$pending_data = digages_get_total_amount($currencyreport, 'Pending', $today);

// Combine totals
$total_amount = $confirmed_data['total_amount'] + $pending_data['total_amount'];
$total_records = $confirmed_data['total_count'] + $pending_data['total_count'];
?>