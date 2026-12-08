<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly


function digages_direct_payment_detect_original_string($input) {
    // Trim spaces
    $input = trim($input);
    $length = strlen($input);

    // Loop through possible substring lengths
    for ($i = 1; $i <= $length / 2; $i++) {
        $segment = substr($input, 0, $i);
        $repeat_count = intdiv($length, $i);

        if (str_repeat($segment, $repeat_count) === $input) {
            return $segment; // Found the repeated pattern
        }
    }

    // No repetition found, return as-is
    return $input;
}
 


// Save form data to the database
function digages_direct_payment_save_data() {
    // Check if the request method is POST and if the nonce is set
    
     if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nonce'])) {
   
        // Verify nonce for security
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'direct_payment_form')) {
            wp_send_json_error(['message' => 'Security check failed.']);
        }

        // Sanitize and retrieve input data
        $first_name = isset($_POST['first_name']) ? sanitize_text_field(wp_unslash($_POST['first_name'])) : '';
        $last_name = isset($_POST['last_name']) ? sanitize_text_field(wp_unslash($_POST['last_name'])) : '';
        $description = isset($_POST['description']) ? sanitize_text_field(wp_unslash($_POST['description'])) : '';
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;

        $account_providera = isset($_POST['account_provider']) ? sanitize_text_field(wp_unslash($_POST['account_provider'])) : '';
        $account_provider = digages_direct_payment_detect_original_string($account_providera); 

        $payment_methoda = isset($_POST['payment_method']) ? sanitize_text_field(wp_unslash($_POST['payment_method'])) : '';
        $payment_method = digages_direct_payment_detect_original_string($payment_methoda);

        $sort_codea = isset($_POST['sort_code']) ? sanitize_text_field(wp_unslash($_POST['sort_code'])) : '';
        $sort_code = digages_direct_payment_detect_original_string($sort_codea);

        $ibana = isset($_POST['iban']) ? sanitize_text_field(wp_unslash($_POST['iban'])) : '';
        $iban = digages_direct_payment_detect_original_string($ibana);

        $swifta = isset($_POST['swift']) ? sanitize_text_field(wp_unslash($_POST['swift'])) : '';
        $swift = digages_direct_payment_detect_original_string($swifta);

        $routinga = isset($_POST['routing']) ? sanitize_text_field(wp_unslash($_POST['routing'])) : '';
        $routing = digages_direct_payment_detect_original_string($routinga);

        $account_taga = isset($_POST['account_tag']) ? sanitize_text_field(wp_unslash($_POST['account_tag'])) : '';
        $account_tag = digages_direct_payment_detect_original_string($account_taga);

        $currency = isset($_POST['currency']) ? sanitize_text_field(wp_unslash($_POST['currency'])) : '';
        $transaction_id = isset($_POST['transaction_id']) ? sanitize_text_field(wp_unslash($_POST['transaction_id'])) : '';
        $account_numbera = isset($_POST['account_number']) ? sanitize_text_field(wp_unslash($_POST['account_number'])) : ''; 
        $account_number = digages_direct_payment_detect_original_string($account_numbera);

        $account_namea = isset($_POST['account_name']) ? sanitize_text_field(wp_unslash($_POST['account_name'])) : '';
        $account_name = digages_direct_payment_detect_original_string($account_namea);
        
        $digages_form_id = isset($_POST['digages_form_id']) ? sanitize_text_field(wp_unslash($_POST['digages_form_id'])) : '';

        // Validate mandatory fields
        if (empty($first_name) || empty($last_name) || empty($email) || $amount <= 0) {
            wp_send_json_error(['message' => 'Invalid input data.']);
        }

        // Insert data into the database
        global $wpdb;
        $table_name = $wpdb->prefix . 'digages_direct_payment';

        // Guard against duplicate transaction_id submissions
        if ( ! empty( $transaction_id ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $existing = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM `{$table_name}` WHERE transaction_id = %s LIMIT 1",
                $transaction_id
            ) );
            if ( $existing ) {
               // wp_send_json_error( [ 'message' => 'Duplicate transaction.' ] );
                return;
            }
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->insert(
            $table_name,
            [
                'first_name' => $first_name,
                'last_name' => $last_name,
                'description' => $description,
                'email' => $email,
                'phone' => $phone,
                'amount' => $amount,
                'account_number' => $account_number,
                'account_provider' => $account_provider,
                'sort_code' => $sort_code,
                'iban' => $iban,
                'swift' => $swift,
                'routing' => $routing,
                'account_tag' => $account_tag,
                'currency' => $currency,
                'transaction_id' => $transaction_id,
                'account_name' => $account_name,
                'digages_form_id' => $digages_form_id,
            ],
            [
                '%s', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s'
            ]
        );

        wp_send_json_success(['message' => 'Data saved successfully.']);
    } else {
        wp_send_json_error(['message' => 'Invalid request method or nonce missing.']);
    }
}

add_action('wp_ajax_digages_direct_payment_save_data', 'digages_direct_payment_save_data');
add_action('wp_ajax_nopriv_digages_direct_payment_save_data', 'digages_direct_payment_save_data');
?>