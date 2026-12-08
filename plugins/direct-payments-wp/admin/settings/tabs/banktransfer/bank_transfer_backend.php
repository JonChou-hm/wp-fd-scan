<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// phpcs:disable 

// Handle QR code file upload
add_action('wp_ajax_digages_dp_upload_qr_code', 'digages_dp_upload_qr_code');
function digages_dp_upload_qr_code() {
    // Ensure nonce verification
    check_ajax_referer('save_bank_transfer_settings', 'bank_transfer_nonce');

    // Check if file was uploaded and validate
    if (!isset($_FILES['qrcode']) || !is_array($_FILES['qrcode']) || $_FILES['qrcode']['error'] !== UPLOAD_ERR_OK) {
        wp_send_json_error(array('message' => 'No file uploaded or upload error occurred'));
    }

    $file = $_FILES['qrcode'];

    // Sanitize and validate file name
    $file['name'] = sanitize_file_name($file['name']);

    // Validate file type using WordPress's built-in function
    $allowed_types = array('image/jpeg', 'image/jpg', 'image/png', 'image/gif');
    $file_type = wp_check_filetype($file['name']);
    if (!in_array($file_type['type'], $allowed_types)) {
        wp_send_json_error(array('message' => 'Invalid file type. Please upload a valid image file.'));
    }

    // Validate file size (5MB max)
    if ($file['size'] > 5 * 1024 * 1024) {
        wp_send_json_error(array('message' => 'File size too large. Maximum size is 5MB.'));
    }

    // Set up the WordPress upload directory
    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    // Configure upload overrides
    $upload_overrides = array(
        'test_form' => false,
        'unique_filename_callback' => 'digages_dp_unique_qr_filename',
    );

    // Handle the upload
    $uploaded_file = wp_handle_upload($file, $upload_overrides);

    if (isset($uploaded_file['error'])) {
        wp_send_json_error(array('message' => $uploaded_file['error']));
    }

    // Return success with file information
    wp_send_json_success(array(
        'url' => esc_url_raw($uploaded_file['url']),
        'filename' => sanitize_file_name(basename($uploaded_file['file'])),
        'path' => $uploaded_file['file'], // Path is not exposed to front-end, so no sanitization needed
    ));
}

// Custom filename generator for QR codes
function digages_dp_unique_qr_filename($dir, $name, $ext) {
    // Generate unique filename with qr prefix
    $prefix = 'qr_code_';
    $timestamp = time();
    $random = wp_generate_password(6, false);
    return $prefix . $timestamp . '_' . $random . $ext;
}


// Update the save_bank_account function to handle QR code data
// Modify your existing save_bank_account function to include QR code fields:

add_action('wp_ajax_digages_dp_save_bank_account', 'digages_dp_save_bank_account');
// Modified save_bank_account function
function digages_dp_save_bank_account() {
    // Ensure nonce verification
    check_ajax_referer('save_bank_transfer_settings', 'bank_transfer_nonce');

    // Fetch bank accounts
    $bank_accounts = get_option('digages_dp_direct_bank_accounts', array());

    // Sanitize and prepare bank account data
    if (isset($_POST['bank_name']) && isset($_POST['account_name']) && isset($_POST['account_number']) &&
        isset($_POST['sort_code']) && isset($_POST['iban']) && isset($_POST['bic_swift']) && 
        isset($_POST['routing_number']) && isset($_POST['bank_currency']) && isset($_POST['bank_country'])) {

        // Prepare base account data
        $new_account = array(
            'bank_name'     => sanitize_text_field(wp_unslash($_POST['bank_name'])),
            'bank_currency' => sanitize_text_field(wp_unslash($_POST['bank_currency'])),
            'bank_country'  => array_map('sanitize_text_field', wp_unslash($_POST['bank_country'])),
            'account_name'  => sanitize_text_field(wp_unslash($_POST['account_name'])),
            'account_number'=> sanitize_text_field(wp_unslash($_POST['account_number'])),
            'sort_code'     => sanitize_text_field(wp_unslash($_POST['sort_code'])),
            'iban'          => sanitize_text_field(wp_unslash($_POST['iban'])),
            'bic_swift'     => sanitize_text_field(wp_unslash($_POST['bic_swift'])),
            'routing_number'=> sanitize_text_field(wp_unslash($_POST['routing_number'])),
            'enabled'       => 1 // Default enabled
        );

        // Add QR code data if provided
        if (isset($_POST['qr_code_url']) && !empty($_POST['qr_code_url'])) {
            $new_account['qr_code_url'] = esc_url_raw(wp_unslash($_POST['qr_code_url']));
            $new_account['qr_code_filename'] = isset($_POST['qr_code_filename']) ? 
                sanitize_text_field(wp_unslash($_POST['qr_code_filename'])) : '';
            $new_account['display'] = isset($_POST['display']) ? 
                sanitize_text_field(wp_unslash($_POST['display'])) : 'default';
        }

        // Add new account
        $bank_accounts[] = $new_account;
        update_option('digages_dp_direct_bank_accounts', $bank_accounts);

        wp_send_json_success();
    }

    wp_send_json_error('Missing required data');
}


add_action('wp_ajax_digages_dp_edit_bank_account', 'digages_dp_edit_bank_account');
// Modified edit_bank_account function
function digages_dp_edit_bank_account() {
    // Ensure nonce verification
    check_ajax_referer('save_bank_transfer_settings', 'bank_transfer_nonce');

    // Fetch existing bank accounts
    $bank_accounts = get_option('digages_dp_direct_bank_accounts', array());

    // Get the index of the account to be edited
    $index = isset($_POST['index']) ? intval($_POST['index']) : null;

    if ($index === null || !isset($bank_accounts[$index])) {
        wp_send_json_error(array('message' => 'Invalid account index'));
    }

    // Sanitize and prepare updated account data
    if (isset($_POST['bank_name']) && isset($_POST['account_name']) && isset($_POST['account_number']) &&
        isset($_POST['sort_code']) && isset($_POST['iban']) && isset($_POST['bic_swift']) && 
        isset($_POST['routing_number']) && isset($_POST['bank_currency']) && isset($_POST['bank_country'])) {

        // Prepare updated account data
        $updated_account = array(
            'bank_name'     => sanitize_text_field(wp_unslash($_POST['bank_name'])),
            'bank_currency' => sanitize_text_field(wp_unslash($_POST['bank_currency'])),
            'bank_country'  => array_map('sanitize_text_field', wp_unslash($_POST['bank_country'])),
            'account_name'  => sanitize_text_field(wp_unslash($_POST['account_name'])),
            'account_number'=> sanitize_text_field(wp_unslash($_POST['account_number'])),
            'sort_code'     => sanitize_text_field(wp_unslash($_POST['sort_code'])),
            'iban'          => sanitize_text_field(wp_unslash($_POST['iban'])),
            'bic_swift'     => sanitize_text_field(wp_unslash($_POST['bic_swift'])),
            'routing_number'=> sanitize_text_field(wp_unslash($_POST['routing_number'])),
            'enabled'       => isset($bank_accounts[$index]['enabled']) ? $bank_accounts[$index]['enabled'] : 1
        );

        // Add QR code data if provided
        if (isset($_POST['qr_code_url']) && !empty($_POST['qr_code_url'])) {
            $updated_account['qr_code_url'] = esc_url_raw(wp_unslash($_POST['qr_code_url']));
            $updated_account['qr_code_filename'] = isset($_POST['qr_code_filename']) ? 
                sanitize_text_field(wp_unslash($_POST['qr_code_filename'])) : '';
            $updated_account['display'] = isset($_POST['display']) ? 
                sanitize_text_field(wp_unslash($_POST['display'])) : 'default';
        } else {
            // Preserve existing QR code data if not updating
            if (isset($bank_accounts[$index]['qr_code_url'])) {
                $updated_account['qr_code_url'] = $bank_accounts[$index]['qr_code_url'];
                $updated_account['qr_code_filename'] = $bank_accounts[$index]['qr_code_filename'];
                $updated_account['display'] = $bank_accounts[$index]['display'];
            }
        }

        // Update the selected account
        $bank_accounts[$index] = $updated_account;
        update_option('digages_dp_direct_bank_accounts', $bank_accounts);

        wp_send_json_success();
    }

    wp_send_json_error('Missing required data');
}



// Delete bank account
add_action('wp_ajax_digages_dp_delete_bank_account', 'digages_dp_delete_bank_account');
function digages_dp_delete_bank_account() {
    // Ensure nonce verification
    check_ajax_referer('save_bank_transfer_settings', 'bank_transfer_nonce');

    // Fetch existing bank accounts
    $bank_accounts = get_option('digages_dp_direct_bank_accounts', array());

    // Get the index of the account to be deleted
    $index = isset($_POST['index']) ? intval($_POST['index']) : null;

    if ($index === null || !isset($bank_accounts[$index])) {
        wp_send_json_error(array('message' => 'Invalid account index'));
    }

    // Remove the selected account and re-index the array
    unset($bank_accounts[$index]);
    $bank_accounts = array_values($bank_accounts);

    // Save the updated list
    update_option('digages_dp_direct_bank_accounts', $bank_accounts);

    wp_send_json_success();
}



 
// Hook into WordPress AJAX for updating bank account status
add_action('wp_ajax_digages_dp_update_bank_account_status', 'digages_dp_update_bank_account_status_callback');

function digages_dp_update_bank_account_status_callback() {
    // Verify nonce for security
    if (!isset($_POST['_ajax_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_ajax_nonce'])), 'digages_ajax_nonce')) {
        wp_send_json_error('Invalid nonce');
        wp_die();
    }

    // Check if required data is provided
    if (!isset($_POST['account_id']) || !isset($_POST['enabled'])) {
        wp_send_json_error('Missing required data');
        wp_die();
    }

    // Sanitize input
    $account_id = absint($_POST['account_id']); // Ensure account_id is a non-negative integer
    $enabled = absint($_POST['enabled']); // Ensure enabled is 0 or 1

    // Validate enabled value
    if ($enabled !== 0 && $enabled !== 1) {
        wp_send_json_error('Invalid enabled value');
        wp_die();
    }

    // Fetch existing bank accounts
    $saved_bank_accounts = get_option('digages_dp_direct_bank_accounts', array());

    // Check if the account ID exists
    if (!isset($saved_bank_accounts[$account_id])) {
        wp_send_json_error('Invalid account ID');
        wp_die();
    }

    // Update the enabled status for the specified account
    $saved_bank_accounts[$account_id]['enabled'] = $enabled;

    // Save the updated bank accounts
    update_option('digages_dp_direct_bank_accounts', $saved_bank_accounts);

    // Send success response
    wp_send_json_success('Bank account status updated successfully');
    wp_die();
}

// phpcs:enable 

?>

