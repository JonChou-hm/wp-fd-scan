<?php
/**
 * Mozzeno Stock Cleanup Cron
 * Automatically releases expired stock reservations
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Run stock cleanup cron job
 */
function mozzeno_run_stock_cleanup() {
    if (!class_exists('Mozzeno_Stock_Manager')) {
        return;
    }
    
    $stock_manager = new Mozzeno_Stock_Manager();
    $cleaned_count = $stock_manager->clean_expired_reservations();
    
    Mozzeno_Logger::info('Stock cleanup cron executed', array('cleaned_count' => $cleaned_count));
    
    update_option('mozzeno_cron_last_execution', current_time('mysql'));
}

/**
 * Run logs cleanup cron job
 */
function mozzeno_run_logs_cleanup() {
    if (!class_exists('Mozzeno_Logger')) {
        return;
    }
    
    Mozzeno_Logger::clear_old_logs();
    Mozzeno_Logger::info('Logs cleanup cron executed - logs older than 30 days removed');
}

// Hook the cleanup functions to the cron events
add_action('mozzeno_cleanup_expired_stock', 'mozzeno_run_stock_cleanup');
add_action('mozzeno_cleanup_old_logs', 'mozzeno_run_logs_cleanup');