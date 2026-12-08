<?php
/**
 * Ecrypt Payment Gateway
 *
 * @package WooEcryptCore
 */

namespace WooEcryptCore;

use WooEcryptCore\Ecrypt_Payment_Gateway_Exception;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}



/**
 * Ecrypt Payment Gateway Class.
 *
 */
class Ecrypt_Payment_Gateway_Customer_Wallet {

    /**
     * @var string The API key used for API authentication.
    */
    protected $api_key;

    /**
     * @var string The payment token associated with transactions.
    */
    protected $payment_token;

    /**
     * @var string The customer ID in the Ecrypt system.
    */
    protected $customer_id;


    /**
     * @var array The response from the token creation.
    */
    protected $meta_data;


    /**
     * @var bool Whether the current page is the account page.
    */
    protected $is_it_account_page;

    

    /**
     * Constructor for Ecrypt_Payment_Gateway_Customer_Wallet.
     *
     * @param string $api_key The API key for accessing Ecrypt services.
     * @param string $payment_token_id The payment token used for transactions.
     * @param string $customer_id The customer's ID in the Ecrypt system.
    */

    public function __construct($api_key= '', $payment_token_id= '', $customer_id= '', $meta_data =[], $is_it_account_page = false) {
        $this->api_key = $api_key;
        $this->payment_token = $payment_token_id;
        $this->customer_id = $customer_id;
        $this->meta_data = $meta_data;
        $this->is_it_account_page = $is_it_account_page;
    }

    /**
     * Main function to create or retrieve a customer wallet.
     *
     * @return array Returns the API response indicating success or error with relevant messages.
     */
    public function create_customer_wallet() {

        try {
            if ( ! isset( $_POST['ecrypt_payment_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ecrypt_payment_nonce'] ) ), 'ecrypt_payment_nonce_action' ) ) {
                throw new Ecrypt_Payment_Gateway_Exception('Nonce verification failed. Please try again.');
            }

            $this->check_api_key_and_payment_token();

            $this->check_customer_exist($this->customer_id);

            // Create customer if no ID exists
            if ( empty( $this->customer_id ) ) {
                $customer_response = $this->create_customer();

                if ( isset( $customer_response['result'] ) && $customer_response['result'] !== 'success' ) {
                    // return $customer_response; // Return error if customer creation failed
                    throw new Ecrypt_Payment_Gateway_Exception('Customer ID could not be created');
                }
                update_user_meta(get_current_user_id(), 'ecrypt_cid', $customer_response['customer_id'], get_user_meta(get_current_user_id(), 'ecrypt_cid', true));
                $this->customer_id = $customer_response['customer_id'] ?? '';
            }

            // Check if customer ID was actually created
            if ( empty( $this->customer_id ) ) {
                $this->error_response( esc_html__( 'Customer ID could not be created.', 'ecrypt-payment-gateway-for-woocommerce' ) );
            }

            // Check if wallet already exists
            if ( $this->check_wallet_exist( $this->customer_id ) ) {
                return $this->check_page_for_return();
            }
            
            // Create wallet
            $wallet_response = $this->create_wallet( $this->customer_id );

            if ( isset( $wallet_response['result'] ) && $wallet_response['result'] !== 'success' ) {
                throw new Ecrypt_Payment_Gateway_Exception('Wallet could not be created. Please try again.');
            }

            // Ensure a wallet token is actually returned
            if ( empty( $wallet_response['token'] ) ) {
                $this->error_response( esc_html__( 'Wallet token could not be created.', 'ecrypt-payment-gateway-for-woocommerce' ) );
            }

            // Return success with token and customer ID
            return array(
                'result'      => 'success',
                'same_wallet' => false,
                'token'       => sanitize_text_field( $wallet_response['token'] ),
                'customer_id' => sanitize_text_field( $this->customer_id ),
            );
        } catch(Ecrypt_Payment_Gateway_Exception $e) {
            return $this->error_response(
                sprintf(
                    /* translators: %s: The message from the exception thrown */
                    esc_html__('Error: %s', 'ecrypt-payment-gateway-for-woocommerce'),
                    $e->getMessage()
                )
            );
        }
    }
    /**
     * ensure api key and payment token are not empty
     * @throws \WooEcryptCore\Ecrypt_Payment_Gateway_Exception
     * @return void
     */
    protected function check_api_key_and_payment_token() {
        if ( empty( $this->api_key ) || empty( $this->payment_token ) ) {
            $missing_fields = array();

            if ( empty( $this->api_key ) ) {
                $missing_fields[] = esc_html__( 'API key', 'ecrypt-payment-gateway-for-woocommerce' );
            }

            if ( empty( $this->payment_token ) ) {
                $missing_fields[] = esc_html__( 'payment token', 'ecrypt-payment-gateway-for-woocommerce' );
            }

            $message = sprintf('Required field(s) missing: %s', implode(',', $missing_fields));

            throw new Ecrypt_Payment_Gateway_Exception(sprintf(
                    /* translators: %s: the message thrown by the exception*/
                    esc_html__('Error: %s', 'ecrypt-payment-gateway-for-woocommerce'),
                    esc_html($message)
                )
            );
        }
    }
    /**
     * Check if its the account page, where the return would be different
     * @return array{customer_id: string, result: string, same_wallet: bool, token: string|array{message: string, result: string}}
     */
    protected function check_page_for_return() {
        if ( $this->is_it_account_page ) {
            // Wallet exists, return error on the account page
            return array(
                'result'  => 'error',
                'message' => esc_html__( 'Wallet already exists for this customer.', 'ecrypt-payment-gateway-for-woocommerce' ),
            );
        } else {
            // Wallet exists, return success with token and customer ID
            return array(
                'result'      => 'success',
                'same_wallet' => true, // Indicate that the wallet already exists
                'token'       => $this->payment_token,
                'customer_id' => $this->customer_id,
            );
        }
    }
    /**
     * Creates a customer using the API.
     *
     * @return array Result of the API call with 'result' and 'customer_id' keys.
    */
    protected function create_customer() {
        $url     = 'https://api.ecrypt.com/v1/customers';
        $body    = $this->prepare_customer_data();
        $headers = $this->prepare_headers();

        $args = $this->prepare_request_args( $body, $headers );

        // Make the API request
        $response = wp_safe_remote_post( $url, $args );

        // Check for network errors
        if ( is_wp_error( $response ) ) {
            $error_message = $response->get_error_message();
            $this->error_response( esc_html__( 'Failed to create customer: ', 'ecrypt-payment-gateway-for-woocommerce' ) . esc_html( $error_message ) );
        }

        // Retrieve HTTP status code and response body
        $status_code     = wp_remote_retrieve_response_code( $response );
        $response_body   = wp_remote_retrieve_body( $response );
        $response_object = json_decode( $response_body );

        // Validate JSON decoding
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            $this->error_response( esc_html__( 'Invalid JSON response from the API.', 'ecrypt-payment-gateway-for-woocommerce' ) );
        }

        // Handle non-200 status codes
        if ( $status_code !== 200 ) {
            $error_message = isset( $response_object->errors ) ? implode( ', ', (array) $response_object->errors ) : esc_html__( 'An unknown error occurred.', 'ecrypt-payment-gateway-for-woocommerce' );
            $this->error_response( esc_html__( 'Failed to create customer: ', 'ecrypt-payment-gateway-for-woocommerce' ) . esc_html( $error_message ) );
        }

        // Ensure customer ID exists in the response
        if ( empty( $response_object->customer->id ) ) {
            $this->error_response( esc_html__( 'Customer ID is missing from the API response.', 'ecrypt-payment-gateway-for-woocommerce' ) );
        }

        // Return success response with customer ID
        return array(
            'result'      => 'success',
            'customer_id' => sanitize_text_field( $response_object->customer->id ),
        );
    }

    /**
     * Creates a wallet for the customer.
     *
     * @param string $customer_id Customer ID.
     * @return array Result of the API call with 'result' and 'token' keys.
    */
    protected function create_wallet( $customer_id ) {
        // Construct the API endpoint URL
        $url     = sprintf( 'https://api.ecrypt.com/v1/customers/%s/wallet', urlencode( $customer_id ) );
        $body    = wp_json_encode( array( 'token' => $this->payment_token ) );
        $headers = $this->prepare_headers();

        // Prepare request arguments
        $args = $this->prepare_request_args( $body, $headers );

        // Make the API request
        $response = wp_safe_remote_post( $url, $args );

        // Check for network errors
        if ( is_wp_error( $response ) ) {
            $error_message = $response->get_error_message();
            $this->error_response( esc_html__( 'Failed to create wallet: ', 'ecrypt-payment-gateway-for-woocommerce' ) . esc_html( $error_message ) );
        }

        // Retrieve HTTP status code and response body
        $status_code     = wp_remote_retrieve_response_code( $response );
        $response_body   = wp_remote_retrieve_body( $response );
        $response_object = json_decode( $response_body );

        // Validate JSON decoding
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return $this->error_response( esc_html__( 'Invalid JSON response from the API.', 'ecrypt-payment-gateway-for-woocommerce' ) );
        }

        // Handle non-200 status codes
        if ( $status_code !== 200 ) {
            $error_message = isset( $response_object->errors )
                ? implode( ', ', (array) $response_object->errors[0]->message )
                : esc_html__( 'An unknown error occurred.', 'ecrypt-payment-gateway-for-woocommerce' );

            return $this->error_response( esc_html__( 'Unable to create wallet: ', 'ecrypt-payment-gateway-for-woocommerce' ) . esc_html( $error_message ) );
        }

        // Ensure wallet ID exists in the response
        if ( empty( $response_object->wallet->id ) ) {
            return $this->error_response( esc_html__( 'Wallet ID is missing from the API response.', 'ecrypt-payment-gateway-for-woocommerce' ) );
        }

        // Return success response with wallet token
        return array(
            'result' => 'success',
            'token'  => sanitize_text_field( $response_object->wallet->id ),
        );
    }

    /**
     * Prepares the customer data from POST request.
     *
     * @return string JSON encoded body data.
     * @throws Exception If required fields are missing.
    */
    protected function prepare_customer_data() {
        // Define a list of fields and their respective fallbacks
        $fields = array(
            'first_name' => array(
                'primary'  => 'billing_first_name',
                'fallback' => 'ecrypt_payment_gateway-card-first-name',
            ),
            'last_name' => array(
                'primary'  => 'billing_last_name',
                'fallback' => 'ecrypt_payment_gateway-card-last-name',
            ),
            'phone' => array(
                'primary'  => 'billing_phone',
                'fallback' => 'ecrypt_payment_gateway-card-phone',
            ),
            'email' => array(
                'primary'  => 'billing_email',
                'fallback' => 'ecrypt_payment_gateway-card-email',
            ),
        );

        // Initialize an array to hold the sanitized data
        $customer_data = array();

        // Iterate over each field and attempt to fetch the primary data; use fallback if necessary
        foreach ( $fields as $key => $field_names ) {
            $customer_data[ $key ] = $this->getPostData( $field_names['primary'], $key === 'email' )
                ?: $this->getPostData( $field_names['fallback'], $key === 'email' );
        }

        // Validate essential information (first name and last name)
        if ( empty( $customer_data['first_name'] ) || empty( $customer_data['last_name'] ) ) {
            $this->error_response( esc_html__( 'First name and last name are required.', 'ecrypt-payment-gateway-for-woocommerce' ) );
        }

        // All data is valid, return JSON encoded string
        return wp_json_encode( array_map( 'sanitize_text_field', $customer_data ) );
    }

    /**
     * Retrieve and sanitize data from the POST request.
     *
     * @param string $key     The key to retrieve from the $_POST array.
     * @param bool   $isEmail Whether the data should be sanitized as an email.
     * @return string|null    Sanitized data or null if an error occurs.
     */
    private function getPostData( $key, $isEmail = false ) {
        // Verify nonce to ensure request validity
        if (
            ! isset( $_POST['ecrypt_payment_nonce'] ) ||
            ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ecrypt_payment_nonce'] ) ), 'ecrypt_payment_nonce_action' )
        ) {
            $this->error_response( esc_html__( 'Nonce verification failed. Please try again.', 'ecrypt-payment-gateway-for-woocommerce' ) );
            return null; // Return null explicitly to indicate failure
        }

        // Ensure the key exists in the POST request
        if ( ! isset( $_POST[ $key ] ) ) {
            $this->error_response( esc_html__( 'Missing required data.', 'ecrypt-payment-gateway-for-woocommerce' ) );
            return null; // Return null explicitly to indicate failure
        }

        // Sanitize and return the data
        $data = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
        return $isEmail ? sanitize_email( $data ) : sanitize_text_field( $data );
    }
    


    /**
     * Prepares headers for the API request.
     *
     * @return array Array of HTTP headers.
    */
    protected function prepare_headers() {
        // Ensure the API key is set
        if ( empty( $this->api_key ) ) {
            $this->error_response( esc_html__( 'API key is missing.', 'ecrypt-payment-gateway-for-woocommerce' ) );
        }

        // Return headers
        return array(
            'X-Api-Key'    => sanitize_text_field( $this->api_key ), // Sanitize the API key
            'Accept'       => 'application/json',
            'Content-Type' => 'application/*+json',
        );
    }

    /**
     * Prepares the arguments for a WP HTTP API request.
     *
     * @param string $body JSON encoded body data.
     * @param array  $headers HTTP headers.
     * @return array Array of request arguments.
    */
    protected function prepare_request_args( $body, $headers ) {
        return array(
            'body'        => $body,
            'headers'     => $headers,
            'timeout'     => 60, // Timeout in seconds
            'redirection' => 5,  // Number of allowed redirects
            'httpversion' => '1.1', // HTTP version
            'blocking'    => true,  // Block until request completes
            'data_format' => 'body', // Format of the data (body or query string)
        );
    }

   
    
    /**
     * Check if wallet already exists for a customer.
     *
     * @param string $customer_id Customer ID.
     * @return bool True if wallet exists, false otherwise.
     */
    protected function check_wallet_exist( $customer_id ) {
        // Construct the API endpoint URL
        $url = sprintf( 'https://api.ecrypt.com/v1/customers/%s/wallet', urlencode( $customer_id ) );
        $headers = $this->prepare_headers();
        $args = $this->prepare_request_args( '', $headers );

        // Make the API request
        $response = wp_safe_remote_get( $url, $args );

        // Check for network errors
        if ( is_wp_error( $response ) ) {
            // Log error (if logging is implemented) and return false
            return false;
        }

        // Retrieve and decode response body
        $response_body = wp_remote_retrieve_body( $response );
        $response_data = json_decode( $response_body, true );

        // Validate JSON response
        if ( json_last_error() !== JSON_ERROR_NONE || empty( $response_data['wallet'] ) ) {
            // Log error or return false if wallet data is not available
            return false;
        }

        $wallets = $response_data['wallet'];

        // Ensure metadata exists before using it
        if ( empty( $this->meta_data->credit_card_network ) || empty( $this->meta_data->credit_card_number ) ) {
            // Log error or handle appropriately
            return false;
        }

        $credit_card_network = sanitize_text_field( $this->meta_data->credit_card_network );
        $credit_card_number  = sanitize_text_field( $this->meta_data->credit_card_number );

        // Iterate through wallets and check for a match
        foreach ( $wallets as $wallet ) {
            $check_card    = isset( $wallet['account_number'] ) && $wallet['account_number'] === $credit_card_number;
            $check_network = isset( $wallet['network'] ) && $wallet['network'] === $credit_card_network;

            if ( $check_card && $check_network ) {
                $this->payment_token = sanitize_text_field( $wallet['id'] );
                return true;
            }
        }

        // No matching wallet found
        return false;
    }
    
    /**
     * Check if customer actually exists before doing wallet stuff.
     *
     * @param string $customer_id Customer ID.
     * @return void 
     */
    protected function check_customer_exist( $customer_id ) {
        if(!$customer_id){
            return;
        }

        // Construct the API endpoint URL
        $url = sprintf( 'https://api.ecrypt.com/v1/customers/%s/', urlencode( $customer_id ) );
        $headers = $this->prepare_headers();
        $args = $this->prepare_request_args( '', $headers );

        // Make the API request
        $response = wp_safe_remote_get( $url, $args );

        // Check for network errors
        if ( is_wp_error( $response ) ) {
            // Log error (if logging is implemented) and return false
            return;
        }

        // Retrieve and decode response body
        $response_body = wp_remote_retrieve_body( $response );
        $response_data = json_decode( $response_body, true );
        $not_found = isset($response_data['title']) && $response_data['title'] === 'Not Found';
        // Validate JSON response
        if ( json_last_error() !== JSON_ERROR_NONE || $not_found ) {
            // if customer data is not available, set customer id back to null
            // like originally set in process_payment before meta lookup
            $this->customer_id = null;
            // remove the meta key from user meta
            delete_user_meta(get_current_user_id(), 'ecrypt_cid');
        }
    }

    /**
     * Returns a formatted error response.
     *
     * @param string $message Error message.
     * @return array Formatted error response.
    */
    protected function error_response( $message ) {
        return array(
            'result'  => 'error',
            'message' => esc_html( $message ),
        );
    }
    
}
