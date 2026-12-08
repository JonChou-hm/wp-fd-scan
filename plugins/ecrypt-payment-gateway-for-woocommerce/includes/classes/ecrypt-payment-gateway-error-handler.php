<?php
/**
 * Ecrypt Payment Gateway
 *
 * @package WooEcryptCore
 */

namespace WooEcryptCore;

if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly.
}


/**
 * WooCommerce Ecrypt Error Handler Class.
 */
class Ecrypt_Payment_Gateway_Error_Handler {
  /**
   * The exception code.
   *
   * @var string
  */
  private $exceptionCode;

  /**
   * Constructor to initialize the exception code.
   *
   * @param string $exceptionCode Exception code to handle.
  */
  public function __construct( string $exceptionCode = '' ) {
      $this->exceptionCode = $exceptionCode;
  }

  /**
   * Gets the error message for the given exception code.
   *
   * @return string The error message corresponding to the exception code.
   */
  public function get_exception_error_message() {
      $error_messages = [
          'CreditCard.AccountNumber' => __( 'The card number seems invalid.', 'ecrypt-payment-gateway-for-woocommerce' ),
          'CreditCard.Expires' => __( 'The given card seems expired.', 'ecrypt-payment-gateway-for-woocommerce' ),
          'CreditCard.VerificationValue' => __( 'The CVC/CVV number seems invalid.', 'ecrypt-payment-gateway-for-woocommerce' ),
          'Payment.Token' => __( 'Your payment token seems invalid.', 'ecrypt-payment-gateway-for-woocommerce' ),
          'invalid_request_error' => __( 'Bad request. Unable to process your payment.', 'ecrypt-payment-gateway-for-woocommerce' ),
      ];

      $msg = isset( $error_messages[ $this->exceptionCode ] )
          ? $error_messages[ $this->exceptionCode ]
          : __( 'An unexpected error occurred. Please contact support.', 'ecrypt-payment-gateway-for-woocommerce' );

      return esc_html( $msg );
  }
}
