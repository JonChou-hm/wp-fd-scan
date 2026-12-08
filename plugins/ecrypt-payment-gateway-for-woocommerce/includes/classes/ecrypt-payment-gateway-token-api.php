<?php
/**
 * Ecrypt Payment Gateway
 *
 * @package WooEcryptCore
 */

namespace WooEcryptCore;

use WooEcryptCore\Ecrypt_Payment_Gateway_Exception;

if (!defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}

/**
 * Ecrypt Token Api Class.
 *
 */

class Ecrypt_Payment_Gateway_Token_Api
{
  protected $payment_api_url;
  protected $api_key;

  /**
   * Constructor to initialize the payment API URL and API key.
   *
   * @param string $payment_api_url
   * @param string $api_key
   */
  public function __construct($payment_api_url, $api_key)
  {
    $this->payment_api_url = $payment_api_url;
    $this->api_key = $api_key;
  }

  /**
   * Generates token for the given Card for payment.
   *
   * @return array|string|boolean
   */
  public function validate_card_and_generate_token()
  {
    try {
      $headers = apply_filters(
        'woo_ecrypt_payment_token_request_headers',
        array(
          'X-Api-Key' => $this->api_key,
          'accept' => 'application/json',
          'content-type' => 'application/*+json'
        )
      );
      if (!isset($_POST['ecrypt_payment_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ecrypt_payment_nonce'])), 'ecrypt_payment_nonce_action')) {
        throw new Ecrypt_Payment_Gateway_Exception('Nonce verification failed. Please try again.');
      }
      // Sanitize input fields
      $name_on_card = $this->sanitize_card_inputs($_POST, 'ecrypt_payment_gateway-card-name');
  
      $card_number = $this->sanitize_card_inputs($_POST, 'ecrypt_payment_gateway-card-number');
  
      $card_expiry = $this->sanitize_card_inputs($_POST, 'ecrypt_payment_gateway-card-expiry');
  
      $card_cvc = $this->sanitize_card_inputs($_POST, 'ecrypt_payment_gateway-card-cvc');
  
      $card_zipcode = $this->sanitize_card_inputs($_POST, 'ecrypt_payment_gateway-card-zipcode');
  
      if (empty($name_on_card) || empty($card_number) || empty($card_expiry) || empty($card_cvc) || empty($card_zipcode)) {
        throw new Ecrypt_Payment_Gateway_Exception('All fields are required.');
      }
  
      $whitespace_regex = '/\s+/';
      $body = wp_json_encode(
        apply_filters(
          'woo_ecrypt_payment_token_request_body',
          array(
            'credit_card' => array(
              'name_on_card' => $name_on_card,
              'account_number' => preg_replace($whitespace_regex, '', $card_number),
              'expires' => str_replace(" / ", "", $card_expiry),
              'verification_value' => $card_cvc,
              'postal_code' => $card_zipcode
            )
          )
        )
      );
  
      $args = array(
        'headers' => $headers,
        'body' => $body
      );
  
      $token_url = $this->payment_api_url . '/tokens';
      $response = wp_safe_remote_post($token_url, $args);
  
      if (is_wp_error($response)) {
        $error_message = $response->get_error_message();
        throw new Ecrypt_Payment_Gateway_Exception($error_message);
      }
  
      $status_code = $response['response']['code'];
      $response_body = wp_remote_retrieve_body($response);
  
      if (!$response_body || empty($response_body)) {
        throw new Ecrypt_Payment_Gateway_Exception('Error processing the payment. Please contact site administrator.');
      }
  
      $response_body = json_decode($response_body);
  
      $this->check_status_code($status_code, $response_body);
      if (!isset($response_body->token)) {
        throw new Ecrypt_Payment_Gateway_Exception('Unable to generate token. Please try again.');
      }
  
      // Sanitize and process the expiration date
      $cleanExp = $this->sanitize_card_inputs($_POST, 'ecrypt_payment_gateway-card-expiry');
      $grabExp = explode("/", $cleanExp);
  
      // Extract the month and year safely
      $month = isset($grabExp[0]) ? preg_replace($whitespace_regex, '', $grabExp[0]) : '';
      $year = isset($grabExp[1]) ? preg_replace($whitespace_regex, '', "20" . $grabExp[1]) : '';
  
      // Extract the last four digits of the credit card number
      $getLast4 = isset($response_body->metadata->credit_card_number)
        ? substr(sanitize_text_field($response_body->metadata->credit_card_number), -4)
        : '';
      return array(
        'result' => 'success',
        'token' => isset($response_body->token)
          ? sanitize_text_field($response_body->token)
          : '',
        'card_type' => isset($response_body->metadata->credit_card_network)
          ? sanitize_text_field($response_body->metadata->credit_card_network)
          : '',
        'card_number' => $this->verify_and_sanitize($getLast4),
        'exp_m' => $this->verify_and_sanitize($month),
        'exp_y' => $this->verify_and_sanitize($year),
        'meta_data' => isset($response_body->metadata)
          ? wp_json_encode($response_body->metadata)
          : '',
      );
    } catch(Ecrypt_Payment_Gateway_Exception $e) {
      return $this->error_response(sprintf(
        /* translators: %s: the message thrown by the exception*/
          esc_html__('Error: %s', 'ecrypt-payment-gateway-for-woocommerce'),
          $e->getMessage()
        )
      );
    }
  }
  /**
   * Summary of check_status_code
   * @param mixed $status_code
   * @param mixed $response_body
   * @throws \WooEcryptCore\Ecrypt_Payment_Gateway_Exception
   * @return void
   */
  protected function check_status_code($status_code, $response_body) {
    if ($status_code !== 200) {
      $errors = $response_body->errors;
      $msg = $this->gather_errors_msg($errors);

      if ($msg) {
        throw new Ecrypt_Payment_Gateway_Exception(sprintf(
          /* translators: %s: the message thrown by the exception*/
          esc_html__('Error: %s', 'ecrypt-payment-gateway-for-woocommerce'),
          esc_html($msg)
        ));
      }
    }
  }
  /**
   * check for key in post and sanitize it or return empty string
   * @param mixed $post
   * @param string $input
   * @return string
   */
  protected function sanitize_card_inputs($post, $input) {
    return isset($post[$input]) ? sanitize_text_field(wp_unslash($post[$input])) : '';
  }
  /**
   * verify value is set and sanitize it, otherwise return empty string
   * @param string $value
   * @return string
   */
  protected function verify_and_sanitize($value) {
    return isset($value) ? sanitize_text_field($value) : '';
  }
  /**
   * Returns a formatted error response.
   *
   * @param string $message Error message.
   * @return array
   */
  protected function error_response($message)
  {
    return ['result' => 'error', 'message' => $message];
  }

  /**
   * Concatenates all error messages in Ecrypt Payment responses into a string.
   * 
   * @param array $errors
   * 
   * @return string
   */
  protected function gather_errors_msg($errors = array())
  {
    $msg = '';
    if (count($errors)) {
      $messages = array();
      foreach ($errors as $error) {
        $code = $error->type;

        $ecryptException = new Ecrypt_Payment_Gateway_Error_Handler($code);
        $messages[] = $ecryptException->get_exception_error_message();
      }

      $msg = implode('<br/>', $messages);
    }

    return $msg;
  }
}
