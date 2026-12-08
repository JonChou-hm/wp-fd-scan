<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Include Supplier functionality and helpers
require_once plugin_dir_path(dirname(__FILE__)) . "config/config.php";

// Register AJAX action
add_action('wp_ajax_awsds_resend_order', 'awsds_resend_order_handler');

function awsds_resend_order_handler()
{
    check_ajax_referer('resend_order_nonce');

    if (!current_user_can('manage_options')) {
        if (function_exists('awsds_log_to_file')) {
            awsds_log_to_file('[Resend Order] Permission denied for user ID: ' . get_current_user_id());
        }
        wp_send_json_error(['message' => 'Permission denied']);
    }

    $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
    if (function_exists('awsds_log_to_file')) {
        awsds_log_to_file("[Resend Order] Starting re-send for WC Order #{$order_id}");
    }

    $order = wc_get_order($order_id);

    if (!$order) {
        if (function_exists('awsds_log_to_file')) {
            awsds_log_to_file("[Resend Order] Error: Order #{$order_id} not found.");
        }
        wp_send_json_error(['message' => 'Order not found']);
    }

    global $wpdb, $awsds_base_url;
    if (empty($awsds_base_url) && function_exists('awsds_get_base_url')) {
        $awsds_base_url = awsds_get_base_url();
    }

    $order_data = awsds_build_supplier_order_payload($order);
    if ($order_data === null) {
        $msg = 'No supplier products found in order. Skipping API call.';
        if (function_exists('awsds_log_to_file')) {
            awsds_log_to_file("[Resend Order] Order #{$order_id}: {$msg}");
        }
        error_log($msg);
        wp_send_json_error(['message' => 'No supplier products found in order.']);
    }

    $json_data = wp_json_encode($order_data);
    if (function_exists('awsds_log_to_file')) {
        awsds_log_to_file("[Resend Order] Order #{$order_id} Payload: " . $json_data);
    }

    $log_url = $awsds_base_url . '/api/orders/store';
    $response = wp_remote_post($log_url, [
        'headers' => [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'App-ID' => get_option('awsds-app-id'),
            'Secret-Key' => get_option('awsds-secret-key'),
        ],
        'body' => $json_data,
        'timeout' => 30,
    ]);

    $date = current_time('mysql');

    if (is_wp_error($response)) {
        $api_err = 'API error: ' . $response->get_error_message();
        if (function_exists('awsds_log_to_file')) {
            awsds_log_to_file("[Resend Order] Order #{$order_id} HTTP Error: {$api_err}");
        }
        error_log('Supplier API Error: ' . $response->get_error_message());
        $wpdb->insert($wpdb->prefix . 'awsds_logs', [
            'url' => $log_url,
            'type' => 'error',
            'message' => $api_err,
            'date' => $date,
        ]);
        wp_send_json_error(['message' => $api_err]);
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);
    $response_data = json_decode($response_body, true);

    if (function_exists('awsds_log_to_file')) {
        awsds_log_to_file("[Resend Order] Order #{$order_id} API Response (HTTP {$response_code}): " . (!empty($response_body) ? $response_body : print_r($response_data, true)));
    }
    error_log('API Response: ' . print_r($response_data, true));

    $supplier_order_id = $response_data['data']['order_id'] ?? ($response_data['order_id'] ?? null);
    $attachment_url = $response_data['data']['attachment_url'] ?? ($response_data['attachment_url'] ?? null);
    $is_already_exists = (int) $response_code === 409
        || (isset($response_data['status']) && (int) $response_data['status'] === 409)
        || (isset($response_data['message']) && stripos((string) $response_data['message'], 'Order already exists') !== false);
    $is_success = is_array($response_data) && !empty($supplier_order_id) && (
        (isset($response_data['success']) && filter_var($response_data['success'], FILTER_VALIDATE_BOOLEAN)) ||
        (!isset($response_data['success']) && isset($response_data['message']) && $response_data['message'] === 'Order created successfully')
    );

    // Sync WooCommerce product stock from API response `stock_update` and log updated products
    if (function_exists('awsds_sync_stock_from_api_response')) {
        awsds_sync_stock_from_api_response(
            $response_data,
            $order,
            ($is_success || $is_already_exists),
            false,
            $log_url
        );
    }

    if ($is_success || $is_already_exists) {
        $resolved_supplier_id = !empty($supplier_order_id) ? $supplier_order_id : 'Submitted';
        $status_message = $response_data['message'] ?? ($is_already_exists ? 'Order already exists' : 'Order created successfully');
        $meta_to_save = [
            'supplier_order_id' => $resolved_supplier_id,
            'supplier' => AWSDS_DEFAULT_SUPPLIER,
            'supplier_order_status' => $status_message,
        ];
        if (!empty($attachment_url)) {
            $meta_to_save['supplier_attachment_url'] = esc_url_raw($attachment_url);
        }

        if (function_exists('awsds_save_order_supplier_meta')) {
            awsds_save_order_supplier_meta($order_id, $meta_to_save, $order);
        } else {
            foreach ($meta_to_save as $m_key => $m_val) {
                update_post_meta($order_id, $m_key, $m_val);
            }
        }

        $success_log = $is_already_exists
            ? 'Order already exists on supplier API. Synced ID: ' . $resolved_supplier_id
            : 'Order re-send successfully. ID: ' . $resolved_supplier_id;
        if (function_exists('awsds_log_to_file')) {
            awsds_log_to_file("[Resend Order] Order #{$order_id}: {$success_log}");
        }

        $wpdb->insert($wpdb->prefix . 'awsds_logs', [
            'url' => $log_url,
            'type' => 'info',
            'message' => $success_log,
            'date' => $date,
        ]);

        wp_send_json_success([
            'message' => $is_already_exists ? 'Order already submitted to supplier (status synced)' : 'Order re-send successfully',
            'order_id' => $resolved_supplier_id,
            'attachment_url' => $attachment_url,
            'already_exists' => $is_already_exists,
        ]);
    } else {
        $fail_msg = function_exists('awsds_format_api_error_message')
            ? awsds_format_api_error_message($response_data, 'Supplier order failed')
            : 'Supplier order failed: ' . print_r($response_data, true);

        if (function_exists('awsds_log_to_file')) {
            awsds_log_to_file("[Resend Order] Order #{$order_id} Failed (HTTP {$response_code}): {$fail_msg}");
        }

        if (function_exists('awsds_save_order_supplier_meta')) {
            awsds_save_order_supplier_meta($order_id, ['supplier_order_status' => $fail_msg], $order);
        } else {
            update_post_meta($order_id, 'supplier_order_status', $fail_msg);
        }

        $wpdb->insert($wpdb->prefix . 'awsds_logs', [
            'url' => $log_url,
            'type' => 'error',
            'message' => $fail_msg,
            'date' => $date,
        ]);

        wp_send_json_error(['message' => $fail_msg]);
    }
}
