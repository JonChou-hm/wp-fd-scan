<?php
if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

// Include Supplier functionality and API URL
require_once plugin_dir_path(dirname(__FILE__)) . "config/config.php";

if (!function_exists('awsds_log_to_file')) {
	function awsds_log_to_file($message)
	{
		$timestamp = current_time('Y-m-d H:i:s');
		if (is_array($message) || is_object($message)) {
			$message = print_r($message, true);
		}
		$formatted = "[{$timestamp}] {$message}" . PHP_EOL;
		error_log($formatted, 3, WP_CONTENT_DIR . '/debug.log');
	}
}

// Hook into WooCommerce order status transitions at priority 20
// (runs AFTER WooCommerce's built-in wc_maybe_reduce_stock_levels at priority 10 to prevent double stock reduction)
add_action('woocommerce_order_status_on-hold', 'custom_log_order_details', 20, 3);
add_action('woocommerce_order_status_processing', 'custom_log_order_details', 20, 3);
add_action('woocommerce_order_status_completed', 'custom_log_order_details', 20, 3);

function custom_log_order_details($order_id, $arg2 = null, $arg3 = null)
{
	$live_order = null;
	if ($order_id instanceof WC_Order) {
		$live_order = $order_id;
		$order_id = $live_order->get_id();
	} elseif ($arg2 instanceof WC_Order) {
		$live_order = $arg2;
	} elseif ($arg3 instanceof WC_Order) {
		$live_order = $arg3;
	}

	if (!$order_id) {
		return;
	}

	static $processed_orders = [];
	if (isset($processed_orders[$order_id])) {
		return;
	}

	global $awsds_base_url;
	if (empty($awsds_base_url) && function_exists('awsds_get_base_url')) {
		$awsds_base_url = awsds_get_base_url();
	}

	$order = $live_order ?: wc_get_order($order_id);
	if (!$order) {
		error_log('Error: Order not found.');
		return;
	}

	// Prevent duplicate submission if this order was already sent to the supplier API
	$existing_supplier_order_id = function_exists('awsds_get_order_supplier_id')
		? awsds_get_order_supplier_id($order)
		: get_post_meta($order_id, 'supplier_order_id', true);
	if (!empty($existing_supplier_order_id)) {
		awsds_log_to_file("Order #{$order_id} already sent to supplier (Supplier Order ID: {$existing_supplier_order_id}). Skipping duplicate API call.");
		return;
	}

	$order_data = awsds_build_supplier_order_payload($order);
	if ($order_data === null) {
		error_log('No supplier products found in order. Skipping API call.');
		return;
	}

	$processed_orders[$order_id] = true;

	$json_data = wp_json_encode($order_data);
	awsds_log_to_file("Supplier Order #{$order_id} Data Payload: " . $json_data);
	$url = $awsds_base_url . '/api/orders/store';
	$response = wp_remote_post($url, [
		'headers' => [
			'Accept' => 'application/json',
			'Content-Type' => 'application/json',
			'App-ID' => get_option('awsds-app-id'),
			'Secret-Key' => get_option('awsds-secret-key'),
		],
		'body' => $json_data,
		'timeout' => 30,
	]);

	if (is_wp_error($response)) {
		$http_err_msg = 'WordPress HTTP Error: ' . $response->get_error_message();
		awsds_log_to_file($http_err_msg);
		error_log($http_err_msg);
		return;
	}

	$response_code = wp_remote_retrieve_response_code($response);
	$response_body = wp_remote_retrieve_body($response);
	$response_data = json_decode($response_body, true);

	awsds_log_to_file("Supplier API Response (Order #{$order_id}, HTTP {$response_code}): " . (!empty($response_body) ? $response_body : print_r($response_data, true)));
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

	// Sync WooCommerce product stock & log updated products (after order log or alongside it)
	global $wpdb;
	$table_name = $wpdb->prefix . 'awsds_logs';
	$log_url = $url;
	$date = current_time('mysql');

	if (function_exists('awsds_sync_stock_from_api_response')) {
		awsds_sync_stock_from_api_response(
			$response_data,
			$order,
			($is_success || $is_already_exists),
			true,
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
		$success_msg = $is_already_exists
			? 'Order already exists on supplier API. Synced ID: ' . $resolved_supplier_id
			: 'Supplier order created successfully. Order ID: ' . $resolved_supplier_id;
		awsds_log_to_file($success_msg);
		error_log($success_msg);

		// Log success
		$wpdb->insert(
			$table_name,
			[
				'url' => $log_url,
				'type' => 'info',
				'message' => $success_msg,
				'date' => $date
			]
		);
	} else {
		$fail_msg = awsds_format_api_error_message($response_data, 'Supplier order failed');
		awsds_log_to_file($fail_msg);
		error_log($fail_msg);
		if (function_exists('awsds_save_order_supplier_meta')) {
			awsds_save_order_supplier_meta($order_id, [
				'supplier' => AWSDS_DEFAULT_SUPPLIER,
				'supplier_order_status' => $fail_msg,
			], $order);
		} else {
			update_post_meta($order_id, 'supplier', AWSDS_DEFAULT_SUPPLIER);
			update_post_meta($order_id, 'supplier_order_status', $fail_msg);
		}
		// Log failure
		$wpdb->insert(
			$table_name,
			[
				'url' => $log_url,
				'type' => 'error',
				'message' => $fail_msg,
				'date' => $date
			]
		);
	}
}

