<?php
/**
 * Ecrypt Payment Gateway
 *
 * @package WooEcryptCore
 */

namespace WooEcryptCore;

if (!defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}

/**
 * Ecrypt Payment Gateway Class.
 *
 */

class Ecrypt_Payment_Gateway_Transaction_Api
{
  /**
   * @var WC_Order The WooCommerce Order object.
   */
  protected $order;

  /**
   * @var string The API key used for API authentication.
   */
  protected $api_key;

  /**
   * @var string The payment token associated with transactions.
   */
  protected $payment_token;

  /**
   * @var string The payment action.
   */
  protected $payment_action;

  /**
   * @var boolean Ecrypt id.
   */
  protected $id;

  /**
   * @var string The order ID.
   */
  protected $order_id;

  /**
   * @var boolean Wheter its a wallet token wallet.
   */
  protected $wallet;



  /**
   * Constructor for the Ecrypt_Payment_Gateway_Transaction_Api class.
   *
   * Initializes the class properties for processing Ecrypt sale transactions.
   *
   * @param WC_Order|null $order WooCommerce Order object.
   * @param string        $api_key API Key for Ecrypt API.
   * @param string        $payment_action Payment Action.
   * @param string        $payment_token Payment Token.
   * @param string        $id Gateway ID.
   * @param string        $order_id Order ID.
   * @param bool          $wallet Indicates if a wallet is being used.
   */
  public function __construct($order = null, $api_key = '', $payment_action = 'sale', $payment_token = '', $id = '', $order_id = '', $wallet = false)
  {
    $this->order = $order;
    $this->api_key = sanitize_text_field($api_key); // Sanitize API key
    $this->payment_action = sanitize_text_field($payment_action); // Sanitize transaction type
    $this->payment_token = sanitize_text_field($payment_token); // Sanitize payment token
    $this->id = sanitize_text_field($id); // Sanitize gateway ID
    $this->order_id = sanitize_text_field($order_id); // Sanitize order ID
    $this->wallet = (bool) $wallet; // Ensure $wallet is a boolean
  }

  /**
   * Processes the Ecrypt sale transaction.
   *
   * @return array Result and message about the transaction.
   */
  public function process_payment_transaction()
  {
    $validation_error = $this->validate_required_properties();
    if ($validation_error !== null) {
      return $validation_error;
    }

    if ($this->payment_action === 'authorize') {
      $response = $this->process_payment_transaction_authorize();
    } else {
      $response = $this->process_payment_transaction_sale();
    }

    // Handle the response
    return $this->handle_transaction_response($response);
  }

  /**
   * Processes the Ecrypt sale transaction.
   *
   * @return array Result and message about the transaction.
   */
  public function process_payment_transaction_sale()
  {
    $response = $this->create_request('sale');

    // Return the response
    return $response;
  }

  /**
   * Processes the Ecrypt authorize transaction.
   *
   * @return array Result and message about the transaction.
   */
  public function process_payment_transaction_authorize()
  {
    $response = $this->create_request('authorize');

    // Return the response
    return $response;
  }

  /**
   * Processes the Ecrypt capture transaction.
   *
   * @return array Result and message about the transaction.
   */
  public function process_payment_transaction_capture() {
    $validation_error = $this->validate_api_and_order();
    if ($validation_error !== null) {
      return $validation_error;
    }

    if (!$this->order->meta_exists('ecrypt_transaction_id')) {
      return $this->error_response(__('Transaction ID is missing.', 'ecrypt-payment-gateway-for-woocommerce'));
    }

    if (get_transient('ecrypt_capture_lock_' . $this->order->get_id())) {
      return $this->error_response(__('Capture is already in progress.', 'ecrypt-payment-gateway-for-woocommerce'));
    }
    set_transient('ecrypt_capture_lock_' . $this->order->get_id(), true, 2 * MINUTE_IN_SECONDS);

    $transaction_id = $this->order->get_meta('ecrypt_transaction_id');

    $body = [
      'transaction_id' => $transaction_id,
      'amount' => $this->order->get_total(),
    ];

    $body = apply_filters('woo_ecrypt_payment_capture_request_body', $body);

    $encoded_body = wp_json_encode($body);

    $response = $this->create_request('capture', $encoded_body);
    
    return $this->handle_transaction_response($response);
  }

  /**
   * Processes the Ecrypt void transaction.
   *
   * @return array Result and message about the transaction.
   */
  public function process_payment_transaction_void() {
    $validation_error = $this->validate_api_and_order();
    if ($validation_error !== null) {
      return $validation_error;
    }

    if (!$this->order->meta_exists('ecrypt_transaction_id')) {
      return $this->error_response(__('Transaction ID is missing.', 'ecrypt-payment-gateway-for-woocommerce'));
    }

    if (get_transient('ecrypt_void_lock_' . $this->order->get_id())) {
      return $this->error_response(__('Void is already in progress.', 'ecrypt-payment-gateway-for-woocommerce'));
    }
    set_transient('ecrypt_void_lock_' . $this->order->get_id(), true, 2 * MINUTE_IN_SECONDS);

    $transaction_id = $this->order->get_meta('ecrypt_transaction_id');

    $body = [
      'transaction_id' => $transaction_id,
    ];

    $body = apply_filters('woo_ecrypt_payment_void_request_body', $body);

    $encoded_body = wp_json_encode($body);

    $response = $this->create_request('void', $encoded_body);

    return $this->handle_transaction_response($response);
  }

  /**
   * Validates api and order properties.
   *
   * @return array|null Error response array if validation fails, null if valid.
   */
  private function validate_api_and_order()
  {
    if (empty($this->api_key)) {
      return $this->error_response(__('API key is missing.', 'ecrypt-payment-gateway-for-woocommerce'));
    }

    if (empty($this->order)) {
      return $this->error_response(__('missing order.', 'ecrypt-payment-gateway-for-woocommerce'));
    }

    return null;
  }

  /**
   * Validates required properties for transaction processing.
   *
   * @return array|null Error response array if validation fails, null if valid.
   */
  private function validate_required_properties()
  {
    if (empty($this->api_key)) {
      return $this->error_response(__('API key is missing.', 'ecrypt-payment-gateway-for-woocommerce'));
    }

    if (empty($this->payment_token)) {
      return $this->error_response(__('Payment token is missing.', 'ecrypt-payment-gateway-for-woocommerce'));
    }

    if (empty($this->order)) {
      return $this->error_response(__('missing order.', 'ecrypt-payment-gateway-for-woocommerce'));
    }

    return null;
  }

  private function create_request($endpoint, $body = null) {
    $url = 'https://api.ecrypt.com/v1/transactions/' . $endpoint;
    $headers = $this->get_request_headers();
    $body = $body ?? $this->prepare_transaction_body();
    $request_args = [
      'headers' => $headers,
      'body' => $body,
      'method' => 'POST',
      'timeout' => 45,
    ];
    
    return wp_safe_remote_post($url, $request_args);
  }

  /**
   * Prepare headers for the API request.
   *
   * @return array An array of HTTP headers.
   */
  private function get_request_headers()
  {
    $headers = [
      'X-Api-Key' => sanitize_text_field($this->api_key), // Sanitize API key
      'Accept' => 'application/json', // Use consistent casing
      'Content-Type' => 'application/*+json', // Use consistent casing
    ];

    /**
     * Filter the headers used for the API request.
     *
     * @param array $headers The prepared headers.
     */
    return apply_filters('woo_ecrypt_payment_trnsn_request_headers', $headers);
  }

  /**
   * Prepares the body for the transaction request.
   *
   * @return array|string JSON encoded request body or error response.
   */
  private function prepare_transaction_body()
  {
    // Ensure the order and payment token are valid
    if (empty($this->order)) {
      return $this->error_response(__('Invalid or missing order.', 'ecrypt-payment-gateway-for-woocommerce'));
    }

    if (empty($this->payment_token)) {
      return $this->error_response(__('Payment token is missing.', 'ecrypt-payment-gateway-for-woocommerce'));
    }

    // Prepare the payment object based on the wallet usage
    $paymentObj = $this->wallet
      ? ['stored' => ['wallet' => sanitize_text_field($this->payment_token)]]
      : ['token' => sanitize_text_field($this->payment_token)];

    // Build the transaction body
    $body = [
      'payment' => $paymentObj,
      'amount' => [
        'currency' => $this->order->get_currency(),
        'value' => $this->order->get_total(),
      ],
      'order' => [
        'bill_to' => [
          'name' => sanitize_text_field($this->order->get_billing_first_name() . ' ' . $this->order->get_billing_last_name()),
          'line1' => sanitize_text_field($this->order->get_billing_address_1()),
          'line2' => sanitize_text_field($this->order->get_billing_address_2()),
          'city' => sanitize_text_field($this->order->get_billing_city()),
          'state' => sanitize_text_field($this->order->get_billing_state()),
          'postal_code' => sanitize_text_field($this->order->get_billing_postcode()),
          'country' => sanitize_text_field($this->order->get_billing_country()),
        ],
        'ship_to' => [
          'name' => sanitize_text_field($this->order->get_shipping_first_name() . ' ' . $this->order->get_shipping_last_name()),
          'line1' => sanitize_text_field($this->order->get_shipping_address_1()),
          'line2' => sanitize_text_field($this->order->get_shipping_address_2()),
          'city' => sanitize_text_field($this->order->get_shipping_city()),
          'state' => sanitize_text_field($this->order->get_shipping_state()),
          'postal_code' => sanitize_text_field($this->order->get_shipping_postcode()),
          'country' => sanitize_text_field($this->order->get_shipping_country()),
        ],
        'metadata' => [
          'Order Number' => (string) sanitize_text_field($this->order_id),
        ],
        'tax' => $this->order->get_total_tax(),
        'shipping' => $this->order->get_total_shipping(),
        'total' => $this->order->get_total(),
        'email' => sanitize_email($this->order->get_billing_email()),
      ],
    ];

    // Allow developers to modify the request body via filter
    $body = apply_filters('woo_ecrypt_payment_transaction_request_body', $body);

    // Return the JSON-encoded body
    return wp_json_encode($body);
  }


  /**
   * Handles the transaction response from the API.
   *
   * @param array|WP_Error $response Response from wp_remote_post.
   * @return array Formatted response indicating success or error.
   */
  private function handle_transaction_response($response)
  {
    // Check if the response contains an error or invalid response code
    if (is_wp_error($response)) {
      $error_message = $response->get_error_message();
      return $this->error_response(__('Transaction failed: ', 'ecrypt-payment-gateway-for-woocommerce') . $error_message);
    }

    $http_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);

    // Decode the response body
    $response_data = json_decode($response_body, true);

    // Check for HTTP error code
    if ($http_code !== 200) {
      // Default error message
      $error_message = __('An unknown error occurred.', 'ecrypt-payment-gateway-for-woocommerce');

      // Retrieve the 'message' from the response if available
      if (isset($response_data['response']['message'])) {
        $error_message = $response_data['response']['message'];
      }

      // Return the simple error message
      return $this->error_response(
        sprintf(
          /* translators: %s is the error message describing the reason for the transaction failure */
          __('Transaction failed: %s', 'ecrypt-payment-gateway-for-woocommerce'),
          esc_html($error_message) // Ensure the error message is sanitized
        )
      );
    }

    // Validate and handle the API response
    if (isset($response_data['response_code']) && $response_data['response_code'] === 'APPROVED') {
      return [
        'result' => 'success',
        'transaction_id' => sanitize_text_field($response_data['transaction_id']),
      ];
    }

    // Extract and sanitize the error message
    $error_message = isset($response_data['error_message'])
      ? sanitize_text_field($response_data['error_message'])
      : __('Unable to process payment. Please try again.', 'ecrypt-payment-gateway-for-woocommerce');

    return $this->error_response($error_message);
  }

  /**
   * Returns a formatted error response.
   *
   * @param string $message Error message.
   * @return array Formatted error response.
   */
  private function error_response($message)
  {
    return [
      'result' => 'error',
      'message' => sanitize_text_field($message),
    ];
  }
}
