<?php

namespace WooEcryptCore\Core;

use Exception;
use WooEcryptCore\Ecrypt_Payment_Gateway_Exception;

if (! defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use WooEcryptCore\Ecrypt_Payment_Gateway_Blocks_Support;

add_action(
  'woocommerce_blocks_payment_method_type_registration',
  static function (PaymentMethodRegistry $registry) {
    $registry->register(new Ecrypt_Payment_Gateway_Blocks_Support());
  },
  10
);

/**
 * Core plugin functionality.
 *
 * @package WooEcryptCore
 */

use WooEcryptCore\WooEcryptCore as WooEcryptCore;


/**
 * Default setup routine
 *
 * @return void
 */
function setup()
{
  $n = function ($function) {
    return __NAMESPACE__ . "\\$function";
  };

  add_action('init', $n('i18n'), 10);
  add_action('plugins_loaded', $n('check_for_updates'));
  add_action('plugins_loaded', $n('woocommerce_gateway_method_initialisation'));

  add_filter('plugin_action_links_' . WOO_ECRYPT_PLUGIN_BASE, $n('plugin_action_links'));

  add_action('woocommerce_admin_order_data_after_billing_address', $n('my_custom_checkout_field_display_admin_order_meta'), 10, 1);

  add_filter('woocommerce_account_payment_methods_columns', $n('add_delete_payment_method_column'));

  add_action('woocommerce_account_payment_methods_column_delete', $n('add_delete_payment_method_column_content'));
  add_action('woocommerce_account_payment_methods_column_actions', $n('add_actions_payment_method_column_content'));

  add_action('template_redirect', $n('handle_actions'));
  add_filter('woocommerce_payment_methods_list_item', $n('append_token_id_to_payment_methods_list'), 10, 2);


  add_action('admin_enqueue_scripts', $n('enqueue_custom_wc_orders_script'));

  add_action('wp_ajax_ecrypt_refund', $n('ecrypt_refund_callback'));

  add_filter('woocommerce_order_actions', $n('add_ecrypt_capture_order_action'), 10, 2);
  add_action('woocommerce_order_action_ecrypt_capture_authorized_payment', $n('handle_ecrypt_capture_authorized_payment'), 10, 1);

  add_filter('woocommerce_order_actions', $n('add_ecrypt_void_order_action'), 10, 2);
  add_action('woocommerce_order_action_ecrypt_void_authorized_payment', $n('handle_ecrypt_void_authorized_payment'), 10, 1);
  add_action('woocommerce_order_status_cancelled', $n('handle_ecrypt_void_authorized_payment_on_cancel'), 10, 2);
  add_action('load-woocommerce_page_wc-orders', $n('handle_ecrypt_order_status_sync'));
  // Late priority so WooCommerce's legacy order boxes (priority 30) exist before reordering.
  add_action('add_meta_boxes', $n('add_ecrypt_transaction_meta_box'), 50, 2);

  //Include required classes
  include WOO_ECRYPT_CORE_INC . 'classes/ecrypt-payment-gateway-error-handler.php';
  include WOO_ECRYPT_CORE_INC . 'classes/ecrypt-payment-gateway-customer-wallet.php';
  include WOO_ECRYPT_CORE_INC . 'classes/ecrypt-payment-gateway-transaction-api.php';
  include WOO_ECRYPT_CORE_INC . 'classes/ecrypt-payment-gateway-token-api.php';
  include WOO_ECRYPT_CORE_INC . 'classes/ecrypt-payment-gateway-reporting-api.php';
}

function check_for_updates() {
  $installed_version = get_option(WOO_ECRYPT_CORE_OPTION);
  if(!$installed_version || version_compare($installed_version, WOO_ECRYPT_CORE_VERSION, '<')) {
    upgrade_to_1_1_0();
    update_option(WOO_ECRYPT_CORE_OPTION, WOO_ECRYPT_CORE_VERSION);
  }
}

function upgrade_to_1_1_0() {
  $installed_version = get_option(WOO_ECRYPT_CORE_OPTION);
  // Only run this upgrade if the installed version is less than 1.1.0
  if (version_compare($installed_version, '1.1.0', '<') ) {
    $settings = get_option('woocommerce_ecrypt_payment_gateway_settings', array());
    if (!isset($settings['payment_action'])) {
      $settings['payment_action'] = 'sale';
      update_option('woocommerce_ecrypt_payment_gateway_settings', $settings);
    }
    if (!isset($settings['reporting_api_key'])) {
      $settings['reporting_api_key'] = '';
      update_option('woocommerce_ecrypt_payment_gateway_settings', $settings);
    }
  }
}

function handle_actions() {
  handle_delete_payment_method();
  handle_update_payment_method();
}

/**
 * Registers the default textdomain to make the plugin translation ready.
 *
 * @return void
 */
function i18n()
{
  $locale = apply_filters('plugin_locale', get_locale(), 'ecrypt-payment-gateway-for-woocommerce');
  load_textdomain('blackstone', WP_LANG_DIR . '/woocommerce-ecrypt-paymewant-gateway/ecrypt-' . $locale . '.mo');
}

/**
 * Add the Ecrypt Payment Gateway class in WooCommerce Payment Methods.
 *
 * @return void
 */
function woocommerce_gateway_method_initialisation()
{
  $n = function ($function) {
    return __NAMESPACE__ . "\\$function";
  };

  if (! class_exists('\WC_Payment_Gateway_CC')) {
    return;
  }

  include WOO_ECRYPT_CORE_INC . 'classes/ecrypt-payment-gateway-method.php';

  add_filter('woocommerce_payment_gateways', $n('register_ecrypt_payment_gateway'));
}

/**
 * Register Ecrypt Payment Gateway Method.
 *
 * @return array
 */
function register_ecrypt_payment_gateway($methods)
{
  $ecryptMethod = 'WooEcryptCore\WooCommerceEcrypt';

  $methods[] = $ecryptMethod;

  return $methods;
}



/**
 * Show action links on the plugin screen.
 *
 * @param array $links Plugin Action links.
 * @return array Updated plugin action links.
 */
function plugin_action_links($links)
{
  $action_links = array(
    /* translators: This is the aria-label for the settings link */
    'settings' => sprintf(
      '<a href="%s" aria-label="%s">%s</a>',
      esc_url(admin_url('admin.php?page=wc-settings&tab=checkout&section=ecrypt_payment_gateway')),
      esc_attr__('View WooCommerce Ecrypt Payment Settings', 'ecrypt-payment-gateway-for-woocommerce'),
      esc_html__('Settings', 'ecrypt-payment-gateway-for-woocommerce')
    ),
  );

  return array_merge($action_links, $links);
}

/**
 * Display custom checkout fields in the admin order meta.
 *
 * @param WC_Order $order The order object.
 */
function my_custom_checkout_field_display_admin_order_meta($order)
{
  // Get the transaction ID
  $transaction_id = $order->get_meta('ecrypt_transaction_id', true);
  if ($transaction_id) {
    /* translators: Label for the transaction ID display in the admin order meta */
    echo sprintf(
      '<span>%s: </span><span id="ecrypt_transaction_id">%s</span><br><br>',
      esc_html__('Ecrypt Transaction ID', 'ecrypt-payment-gateway-for-woocommerce'),
      esc_html($transaction_id)
    );
  }

  // Get the order ID
  $order_id = $order->get_id();
  if ($order_id) {
    /* translators: Label for the order ID display in the admin order meta */
    echo sprintf(
      '<span>%s: </span><span id="woo_order_id">%s</span>',
      esc_html__('Order ID', 'ecrypt-payment-gateway-for-woocommerce'),
      esc_html($order_id)
    );
  }
}


/**
 * Add a delete column to the payment methods list.
 */
function add_delete_payment_method_column($columns)
{
  $columns['delete'] = __('Delete', 'ecrypt-payment-gateway-for-woocommerce');
  return $columns;
}

/**
 * Add content to the delete column.
 *
 * @param array $method The payment method data.
 */
function add_actions_payment_method_column_content($method)
{
  // Ensure the token exists in the provided method data
  if (empty($method['token']) || $method['is_default'] === true) {
    return;
  }
  // Get the base URL for the payment methods endpoint
  $url = wc_get_account_endpoint_url('payment-methods');

  // Append the token parameter to the URL after sanitization
  $url = add_query_arg('update-method', sanitize_text_field($method['token']), $url);

  // Generate the nonce-protected URL
  $url = wp_nonce_url($url, 'update_payment_method');

  // Output the delete link
  /* translators: Text for the delete button in the payment methods table */
  printf(
    '<a href="%s" class="button default">%s</a>',
    esc_url($url),
    esc_html__('Make default', 'ecrypt-payment-gateway-for-woocommerce')
  );
}

/**
 * Add content to the delete column.
 *
 * @param array $method The payment method data.
 */
function add_delete_payment_method_column_content($method)
{
  // Ensure the token exists in the provided method data
  if (empty($method['token'])) {
    return;
  }

  // Get the base URL for the payment methods endpoint
  $url = wc_get_account_endpoint_url('payment-methods');

  // Append the token parameter to the URL after sanitization
  $url = add_query_arg('delete-method', sanitize_text_field($method['token']), $url);

  // Generate the nonce-protected URL
  $url = wp_nonce_url($url, 'delete_payment_method');

  // Output the delete link
  /* translators: Text for the delete button in the payment methods table */
  printf(
    '<a href="%s" class="button delete">%s</a>',
    esc_url($url),
    esc_html__('Delete', 'ecrypt-payment-gateway-for-woocommerce')
  );
}


/**
 * Handle the delete payment method action.
 */
function handle_update_payment_method()
{
  // need to check if the endpoint is correct
  if (! is_wc_endpoint_url('payment-methods')) {
    return;
  }

  if (
    isset($_GET['update-method']) &&
    isset($_GET['_wpnonce']) &&
    wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'update_payment_method')
  ) {
    $payment_method_id = sanitize_text_field(wp_unslash($_GET['update-method']));

    $token = '';
    $tokens = \WC_Payment_Tokens::get_customer_tokens(get_current_user_id(), 'ecrypt_payment_gateway');
    foreach($tokens as $stored_token) {
      if(strval($stored_token->get_id()) === $payment_method_id) {
        $token = $stored_token;
        break;
      }
    }
    $api_key = get_option('woocommerce_ecrypt_payment_gateway_settings')['api_key'];

    if (empty($token) || $token->get_user_id() !== get_current_user_id()) {
      return;
    }

    if (empty($api_key)) {
      wc_add_notice(__('API key is missing.', 'ecrypt-payment-gateway-for-woocommerce'), 'error');
      return;
    }


    $token_value = $token->get_token();
    // Split the token into parts
    $token_parts = explode('_', $token_value);

    if (count($token_parts) !== 2) {
      wc_add_notice(__('Invalid payment token.', 'ecrypt-payment-gateway-for-woocommerce'), 'error');
      return;
    }

    $wallet_id = $token_parts[0];
    $customer_id = $token_parts[1];

    try {
      updateWalletDefault($api_key, $customer_id, $wallet_id);
      wc_add_notice(__('Default payment method updated.', 'ecrypt-payment-gateway-for-woocommerce'), 'success');
    } catch (\Exception $e) {
      wc_add_notice(__('Failed to update default payment method.', 'ecrypt-payment-gateway-for-woocommerce'), 'error');
    }

    wp_safe_redirect(wc_get_endpoint_url('payment-methods'));

    exit;
  }
}


/**
 * Handle the delete payment method action.
 */
function handle_delete_payment_method()
{
  // need to check if the endpoint is correct
  if (! is_wc_endpoint_url('payment-methods')) {
    return;
  }

  if (
    isset($_GET['delete-method']) &&
    isset($_GET['_wpnonce']) &&
    wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'delete_payment_method')
  ) {
    $payment_method_id = sanitize_text_field(wp_unslash($_GET['delete-method']));

    $token = '';
    $tokens = \WC_Payment_Tokens::get_customer_tokens(get_current_user_id(), 'ecrypt_payment_gateway');
    foreach($tokens as $stored_token) {
      if(strval($stored_token->get_id()) === $payment_method_id) {
        $token = $stored_token;
        break;
      }
    }
    $api_key = get_option('woocommerce_ecrypt_payment_gateway_settings')['api_key'];

    if (empty($token) || $token->get_user_id() !== get_current_user_id()) {
      return;
    }

    if (empty($api_key)) {
      wc_add_notice(__('API key is missing.', 'ecrypt-payment-gateway-for-woocommerce'), 'error');
      return;
    }


    $token_value = $token->get_token();
    // Split the token into parts
    $token_parts = explode('_', $token_value);

    if (count($token_parts) !== 2) {
      wc_add_notice(__('Invalid payment token.', 'ecrypt-payment-gateway-for-woocommerce'), 'error');
      return;
    }

    $wallet_id = $token_parts[0];
    $customer_id = $token_parts[1];


    try {
      deleteWallet($api_key, $customer_id, $wallet_id);
      wc_add_notice(__('Payment method deleted', 'ecrypt-payment-gateway-for-woocommerce'), 'success');
    } catch (\Exception $e) {
      wc_add_notice(__('Failed to delete payment method.', 'ecrypt-payment-gateway-for-woocommerce'), 'error');
    }

    wp_safe_redirect(wc_get_endpoint_url('payment-methods'));

    exit;
  }
}

/**
 * Append the token id to the payment methods list.
 */
function append_token_id_to_payment_methods_list($item, $payment_token)
{
  if ('cc' !== strtolower($payment_token->get_type())) {
    return $item;
  }

  if (isset($item['actions']['delete'])) {
    unset($item['actions']['delete']);
  }

  $item['token']         =  $payment_token->get_id();
  return $item;
}



/**
 * Update a wallet.
 *
 * @param string $api_key
 * @param string $customer_id
 * @param string $wallet_id
 * @return array
 */
function updateWalletDefault($api_key, $customer_id, $wallet_id)
{
  $url = 'https://api.ecrypt.com/v1/customers/' . $customer_id . '/wallet/' . $wallet_id;
  $body = array(
    "default" => true
  );

  $args = array(
    'method'  => 'PUT',
    'headers' => array(
      'X-Api-Key' => $api_key,
      'Accept'    => 'application/json',
      'Content-Type' => 'application/*+json'
    ),
    'body' => wp_json_encode($body)
  );
  $response = wp_remote_request($url, $args);

  if (is_wp_error($response)) {
    // Handle error appropriately
    $error_message = $response->get_error_message();
    return array(
      'response' => $error_message,
      'http_code' => 0,
    );
  }

  $http_code = wp_remote_retrieve_response_code($response);
  $body = wp_remote_retrieve_body($response);

  if($http_code !== 200) {
    throw new Exception();
  }

  return array(
    'response' => $body,
    'http_code' => $http_code,
  );
}

/**
 * Delete a wallet.
 *
 * @param string $api_key
 * @param string $customer_id
 * @param string $wallet_id
 * @return array
 */
function deleteWallet($api_key, $customer_id, $wallet_id)
{
  $url = 'https://api.ecrypt.com/v1/customers/' . $customer_id . '/wallet/' . $wallet_id;

  $args = array(
    'method'  => 'DELETE',
    'headers' => array(
      'X-Api-Key' => $api_key,
      'Accept'    => 'application/json',
    ),
  );

  $response = wp_remote_request($url, $args);

  if (is_wp_error($response)) {
    // Handle error appropriately
    $error_message = $response->get_error_message();
    return array(
      'response' => $error_message,
      'http_code' => 0,
    );
  }

  $http_code = wp_remote_retrieve_response_code($response);
  $body = wp_remote_retrieve_body($response);

  return array(
    'response' => $body,
    'http_code' => $http_code,
  );
}


/**
 * Enqueue custom JavaScript for WooCommerce Orders edit page
 */
function enqueue_custom_wc_orders_script($hook)
{
  // Check if we are on the WooCommerce Orders edit page
  if ($hook === 'woocommerce_page_wc-orders') {
    // Enqueue the custom JavaScript file
    wp_enqueue_script(
      'custom-wc-orders-script', // Handle for the script
      WOO_ECRYPT_CORE_URL . 'assets/js/custom-wc-orders.js', // Path to the JavaScript file
      array('jquery'), // Dependencies
      WOO_ECRYPT_CORE_VERSION, // Version
      true // Load in footer
    );

    wp_enqueue_style(
      'woo-ecrypt-style',
      WOO_ECRYPT_CORE_URL . '/assets/css/custom-wc-orders.css',
      [],
      WOO_ECRYPT_CORE_VERSION,
    );
  }

  // Localize the script with new data
  wp_localize_script('custom-wc-orders-script', 'ecryptRefund', array(
    'ajax_url' => admin_url('admin-ajax.php'),
    'nonce'    => wp_create_nonce('ecrypt_refund_nonce')
  ));
}

/**
 * Add "Capture authorized payment" to the Order actions dropdown for eligible orders.
 *
 * @param array $actions Existing order actions.
 * @return array Modified order actions.
 */
function add_ecrypt_capture_order_action($actions, $order)
{
  if ($order->get_payment_method() !== 'ecrypt_payment_gateway' || $order->get_meta('_ecrypt_transaction_status') !== 'authorized' || $order->get_status() !== 'on-hold') {
    return $actions;
  }
  $actions['ecrypt_capture_authorized_payment'] = __('Capture payment (ECRYPT)', 'ecrypt-payment-gateway-for-woocommerce');
  return $actions;
}

/**
 * Handle manual capture of an authorized Ecrypt payment from Order actions.
 *
 * @param \WC_Order $order The order.
 */
function handle_ecrypt_capture_authorized_payment($order)
{
  if (! $order instanceof \WC_Order || !current_user_can('edit_shop_orders')) {
    return;
  }

  if ($order->get_payment_method() !== 'ecrypt_payment_gateway') {
    $order->add_order_note(__('Capture skipped: order is not paid via Ecrypt.', 'ecrypt-payment-gateway-for-woocommerce'));
    return;
  }

  if ($order->get_meta('_ecrypt_transaction_status') !== 'authorized') {
    $order->add_order_note(__('Capture skipped: payment is not in authorized state.', 'ecrypt-payment-gateway-for-woocommerce'));
    return;
  }

  $settings = get_option('woocommerce_ecrypt_payment_gateway_settings', array());
  $api_key  = isset($settings['api_key']) ? sanitize_text_field($settings['api_key']) : '';

  if (empty($api_key)) {
    $order->add_order_note(__('Capture failed: API key is missing in settings.', 'ecrypt-payment-gateway-for-woocommerce'), false);
    return;
  }

  $payment_api = new \WooEcryptCore\Ecrypt_Payment_Gateway_Transaction_Api($order, $api_key);
  $result      = $payment_api->process_payment_transaction_capture();

  if (isset($result['result']) && $result['result'] === 'success') {
    $order->update_meta_data('_ecrypt_transaction_status', 'captured');
    $order->payment_complete();
    $order->add_order_note(__('Payment captured successfully.', 'ecrypt-payment-gateway-for-woocommerce'), true);
  } else {
    $message = isset($result['message']) ? $result['message'] : __('Capture request failed.', 'ecrypt-payment-gateway-for-woocommerce');
    $order->add_order_note(sprintf(/* translators: %s error message */ __('Capture failed: %s', 'ecrypt-payment-gateway-for-woocommerce'), $message), false);
  }

  $order->save_meta_data();
}

/**
 * Add "Void authorized payment" to the Order actions dropdown for eligible orders.
 *
 * @param array $actions Existing order actions.
 * @return array Modified order actions.
 */
function add_ecrypt_void_order_action($actions, $order)
{
  $excluded_statuses = [
    'settled',
    'voided',
    'cancelled',
    'refunded',
    'partially-refunded',
    'failed',
    'completed'
  ];
  if (
    $order->get_payment_method() !== 'ecrypt_payment_gateway' ||
    in_array($order->get_meta('_ecrypt_transaction_status'), $excluded_statuses, true) ||
    in_array($order->get_status(), $excluded_statuses, true)
  ) {
    return $actions;
  }
  $actions['ecrypt_void_authorized_payment'] = __('Void payment (ECRYPT)', 'ecrypt-payment-gateway-for-woocommerce');
  return $actions;
}

/**
 * Handle manual void of an authorized Ecrypt payment from Order actions.
 *
 * @param \WC_Order $order The order.
 */
function handle_ecrypt_void_authorized_payment($order)
{
  if (! $order instanceof \WC_Order || !current_user_can('edit_shop_orders')) {
    return;
  }

  if ($order->get_payment_method() !== 'ecrypt_payment_gateway') {
    $order->add_order_note(__('Void skipped: order is not paid via Ecrypt.', 'ecrypt-payment-gateway-for-woocommerce'));
    return;
  }

  if ($order->get_meta('_ecrypt_transaction_status') === 'voided') {
    return;
  }

  $ecrypt_transaction_status = $order->get_meta('_ecrypt_transaction_status');
  // For legacy orders with no _ecrypt_transaction_status, fall back to checking order status
  // since only sale was supported before 1.1.0 status would be 'processing'
  if(!empty($ecrypt_transaction_status)) {
    if (!in_array($ecrypt_transaction_status, ['authorized', 'captured'], true)) {
      $order->add_order_note(__('Void skipped: payment is not in a voidable state.', 'ecrypt-payment-gateway-for-woocommerce'));
      return;
    }
  } else {
    if(!in_array($order->get_status(), ['processing'], true)) {
      $order->add_order_note(__('Void skipped: payment is not in a voidable state.', 'ecrypt-payment-gateway-for-woocommerce'));
      return;
    }
  }


  $settings = get_option('woocommerce_ecrypt_payment_gateway_settings', array());
  $api_key  = isset($settings['api_key']) ? sanitize_text_field($settings['api_key']) : '';

  if (empty($api_key)) {
    $order->add_order_note(__('Void failed: API key is missing in settings.', 'ecrypt-payment-gateway-for-woocommerce'), false);
    return;
  }

  $payment_api = new \WooEcryptCore\Ecrypt_Payment_Gateway_Transaction_Api($order, $api_key);
  $result      = $payment_api->process_payment_transaction_void();

  if (isset($result['result']) && $result['result'] === 'success') {
    $order->update_meta_data('_ecrypt_transaction_status', 'voided');
    $order->update_status('cancelled');
    $order->add_order_note(__('Payment voided successfully.', 'ecrypt-payment-gateway-for-woocommerce'), true);
  } else {
    $message = isset($result['message']) ? $result['message'] : __('Void request failed.', 'ecrypt-payment-gateway-for-woocommerce');
    $order->add_order_note(sprintf(/* translators: %s error message */ __('Void failed: %s', 'ecrypt-payment-gateway-for-woocommerce'), $message), false);
  }

  $order->save_meta_data();
}

/**
 * Handle void of an authorized Ecrypt payment when order is cancelled.
 *
 * @param int $order_id The order ID.
 * @param \WC_Order $order The order object.
 */
function handle_ecrypt_void_authorized_payment_on_cancel($order_id, $order)
{
  handle_ecrypt_void_authorized_payment($order);
}

/**
 * AJAX callback function to handle the ecrypt refund
 */
function ecrypt_refund_callback()
{
  // Check nonce for security
  check_ajax_referer('ecrypt_refund_nonce', 'security');
  if (!current_user_can('edit_shop_orders')) {
    wp_send_json_error(array('message' => esc_html__('You are not authorized to process refunds.', 'ecrypt-payment-gateway-for-woocommerce')));
  }

  // Sanitize and retrieve refund data from the request
  $refund_amount   = isset($_POST['refund_amount']) ? sanitize_text_field(wp_unslash($_POST['refund_amount'])) : '';
  $transaction_id  = isset($_POST['transaction_id']) ? sanitize_text_field(wp_unslash($_POST['transaction_id'])) : '';
  $order_id        = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';

  // Validate required fields
  if (empty($refund_amount) || empty($transaction_id) || empty($order_id)) {
    wp_send_json_error(array('message' => esc_html__('Refund amount, transaction ID, or order ID is missing.', 'ecrypt-payment-gateway-for-woocommerce')));
  }

  // Retrieve the API key from settings
  $settings = get_option('woocommerce_ecrypt_payment_gateway_settings', array());
  $api_key  = isset($settings['api_key']) ? sanitize_text_field($settings['api_key']) : '';

  // Validate API key
  if (empty($api_key)) {
    wp_send_json_error(array('message' => esc_html__('API key is missing. Please check your settings.', 'ecrypt-payment-gateway-for-woocommerce')));
  }

  // Prepare the API request
  $url = 'https://api.ecrypt.com/v1/transactions/refund';
  $args = array(
    'method'  => 'POST',
    'headers' => array(
      'X-Api-Key'    => $api_key,
      'Accept'       => 'application/json',
      'Content-Type' => 'application/*+json',
    ),
    'body' => wp_json_encode(array(
      'amount'         => $refund_amount,
      'transaction_id' => $transaction_id,
    )),
  );

  $response = wp_remote_post($url, $args);

  if (is_wp_error($response)) {
    // Retrieve the error message from the WP_Error object
    $error_message = $response->get_error_message();
    wp_send_json_error(array(
      'message' => esc_html__('Error processing refund: ', 'ecrypt-payment-gateway-for-woocommerce') . esc_html($error_message),
    ));
  }

  // Retrieve HTTP response code
  $http_code = wp_remote_retrieve_response_code($response);

  // Check for non-2xx HTTP status codes
  if ($http_code < 200 || $http_code >= 300) {
    wp_send_json_error(array(
      'message' => esc_html__('The refund request failed with status code: ', 'ecrypt-payment-gateway-for-woocommerce') . intval($http_code),
    ));
  }

  // Retrieve and decode the response body
  $body = wp_remote_retrieve_body($response);
  $body = json_decode($body, true);

  if ($http_code === 200) {
    // Retrieve the order object
    $order = wc_get_order($order_id);

    if ($order) {
      // Create the refund
      $refund = wc_create_refund(array(
        'amount'         => $refund_amount,
        'reason'         => esc_html__('Refunded via Ecrypt', 'ecrypt-payment-gateway-for-woocommerce'),
        'order_id'       => $order_id,
        'refund_payment' => false,
        'restock_items'  => false,
      ));

      // Handle refund creation errors
      if (is_wp_error($refund)) {
        wp_send_json_error(array(
          'message' => esc_html__('Failed to create refund: ', 'ecrypt-payment-gateway-for-woocommerce') . esc_html($refund->get_error_message()),
        ));
      }

      // Add an order note
      $order->add_order_note(
        sprintf(
          /* translators: %1$s is the refunded amount, %2$s is the transaction ID. */
          esc_html__('Refunded amount: %1$s. Transaction ID: %2$s', 'ecrypt-payment-gateway-for-woocommerce'),
          wc_price($refund_amount),
          esc_html($transaction_id)
        )
      );

      // Check if the order is fully refunded
      $total_refunded = $order->get_total_refunded();
      $order_total    = $order->get_total();

      if (wc_format_decimal($total_refunded) === wc_format_decimal($order_total)) {
        // Mark the order as fully refunded
        $order->update_status('refunded', esc_html__('Order has been fully refunded via Ecrypt.', 'ecrypt-payment-gateway-for-woocommerce'));
      } else {
        // Mark the order as partially refunded
        $order->update_status('partially-refunded', esc_html__('Order has been partially refunded via Ecrypt.', 'ecrypt-payment-gateway-for-woocommerce'));
      }

      // Return success response
      wp_send_json_success(array(
        'message' => esc_html__('Refund processed successfully.', 'ecrypt-payment-gateway-for-woocommerce'),
      ));
    } else {
      // Handle invalid order ID
      wp_send_json_error(array(
        'message' => esc_html__('Invalid order ID.', 'ecrypt-payment-gateway-for-woocommerce'),
      ));
    }
  } else {
    // Handle API errors
    $api_error_message = $body['Errors'][0]['Message'] ?? esc_html__('An unknown error occurred while processing the refund.', 'ecrypt-payment-gateway-for-woocommerce');
    wp_send_json_error(array(
      'message' => esc_html__('Failed to process refund: ', 'ecrypt-payment-gateway-for-woocommerce') . esc_html($api_error_message),
    ));
  }

  wp_die(); // This is required to terminate immediately and return a proper response
}

/**
 * Handle ECRYPT transaction status sync with individual WooCommerce order.
 *
 * @return void
 */
function handle_ecrypt_order_status_sync() {
  $action = isset($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : '';
  $id = isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '';
  if($action !== 'edit') return;
  if(empty($id)) return;

  if (!current_user_can('manage_woocommerce')) {
    return;
  }

  $order_id = absint($id);
  $order = wc_get_order($order_id);

  if(!$order instanceof \WC_Order || $order->get_payment_method() !== 'ecrypt_payment_gateway') {
    return;
  }

  $cache_key = 'ecrypt_order_status_sync_' . $order_id;
  if(false === get_transient($cache_key)) {
    $reporting_api = new \WooEcryptCore\Ecrypt_Payment_Gateway_Reporting_Api($order);
    $reporting_api->update_order_status();
    set_transient($cache_key, true, 5 * MINUTE_IN_SECONDS);
  }
}

/**
 * Get the screen ID of the WooCommerce order edit screen (HPOS or legacy post storage).
 *
 * @return string
 */
function get_ecrypt_order_screen_id()
{
  return function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order';
}

/**
 * Resolve a WC_Order from the object WordPress passes to meta box hooks and callbacks.
 *
 * @param \WP_Post|\WC_Order|null $post_or_order The post (legacy storage) or order (HPOS).
 * @return \WC_Order|false
 */
function get_ecrypt_order_from_post_or_order($post_or_order)
{
  if ($post_or_order instanceof \WP_Post) {
    return wc_get_order($post_or_order->ID);
  }

  if ($post_or_order instanceof \WC_Order) {
    // Reload so meta written by the status sync earlier in the request is included.
    return wc_get_order($post_or_order->get_id());
  }

  return false;
}

/**
 * Register the ECRYPT Transaction meta box on the order edit screen for ECRYPT orders.
 *
 * @param string                  $screen_id     The current screen or post type ID.
 * @param \WP_Post|\WC_Order|null $post_or_order The post (legacy storage) or order (HPOS).
 * @return void
 */
function add_ecrypt_transaction_meta_box($screen_id, $post_or_order = null)
{
  $order_screen_id = get_ecrypt_order_screen_id();

  if ($screen_id !== $order_screen_id) {
    return;
  }

  $order = get_ecrypt_order_from_post_or_order($post_or_order);

  if (!$order instanceof \WC_Order || $order->get_payment_method() !== 'ecrypt_payment_gateway') {
    return;
  }

  add_meta_box(
    'ecrypt-transaction',
    __('ECRYPT', 'ecrypt-payment-gateway-for-woocommerce'),
    __NAMESPACE__ . '\\render_ecrypt_transaction_meta_box',
    $order_screen_id,
    'side',
    'high'
  );

  move_ecrypt_transaction_meta_box_up($order_screen_id);
}

/**
 * Move the ECRYPT Transaction meta box directly below WooCommerce's Order actions box.
 *
 * WooCommerce registers several 'side' / 'high' boxes (Order actions, Order attribution,
 * Customer history) before plugins get a chance, and boxes of equal priority render in
 * registration order. A layout the admin has saved by dragging boxes still takes precedence.
 *
 * @param string $screen_id The order edit screen ID.
 * @return void
 */
function move_ecrypt_transaction_meta_box_up($screen_id)
{
  global $wp_meta_boxes;

  if (empty($wp_meta_boxes[$screen_id]['side']['high']['ecrypt-transaction'])) {
    return;
  }

  $boxes = $wp_meta_boxes[$screen_id]['side']['high'];
  $ecrypt_box = $boxes['ecrypt-transaction'];
  unset($boxes['ecrypt-transaction']);

  $reordered = array();

  // Put the box first when Order actions is absent.
  if (!isset($boxes['woocommerce-order-actions'])) {
    $reordered['ecrypt-transaction'] = $ecrypt_box;
  }

  foreach ($boxes as $id => $box) {
    $reordered[$id] = $box;
    if ($id === 'woocommerce-order-actions') {
      $reordered['ecrypt-transaction'] = $ecrypt_box;
    }
  }

  $wp_meta_boxes[$screen_id]['side']['high'] = $reordered;
}

/**
 * Format a transaction status for display, e.g. "PARTIALLY_SETTLED" becomes "Partially Settled".
 *
 * @param string $status Raw status value.
 * @return string
 */
function format_ecrypt_transaction_status($status)
{
  return ucwords(strtolower(str_replace(array('_', '-'), ' ', (string) $status)));
}

/**
 * Render the ECRYPT Transaction meta box.
 *
 * @param \WP_Post|\WC_Order $post_or_order The post (legacy storage) or order (HPOS).
 * @return void
 */
function render_ecrypt_transaction_meta_box($post_or_order)
{
  $order = get_ecrypt_order_from_post_or_order($post_or_order);

  if (!$order instanceof \WC_Order) {
    return;
  }

  $transaction_id  = $order->get_meta('ecrypt_transaction_id');
  $reported_status = $order->get_meta(\WooEcryptCore\Ecrypt_Payment_Gateway_Reporting_Api::REPORTED_STATUS_META_KEY);

  // Fall back to the status recorded by the gateway when the reporting API has not been checked.
  $status = $reported_status ? $reported_status : $order->get_meta('_ecrypt_transaction_status');

  $unavailable = __('Unavailable', 'ecrypt-payment-gateway-for-woocommerce');

  printf(
    '<p><strong>%s</strong><br>%s</p>',
    esc_html__('Transaction ID', 'ecrypt-payment-gateway-for-woocommerce'),
    esc_html($transaction_id ? $transaction_id : $unavailable)
  );

  printf(
    '<p><strong>%s</strong><br>%s</p>',
    esc_html__('Transaction Status', 'ecrypt-payment-gateway-for-woocommerce'),
    esc_html($status ? format_ecrypt_transaction_status($status) : $unavailable)
  );

  if ($transaction_id) {
    $settings = get_option('woocommerce_ecrypt_payment_gateway_settings', array());
    if (empty($settings['reporting_api_key'])) {
      printf(
        '<p class="description">%s</p>',
        esc_html__('Add a Reporting API Key in the ECRYPT gateway settings to see the live transaction status.', 'ecrypt-payment-gateway-for-woocommerce')
      );
    }
  }
}
