<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// phpcs:disable 

// Handle QR code file upload
add_action('wp_ajax_digages_dp_p2p_upload_qr_code', 'p2p_digages_dp_upload_qr_code');
function p2p_digages_dp_upload_qr_code() {
    // Ensure nonce verification
    check_ajax_referer('save_p2p_transfer_settings', 'p2p_transfer_nonce');

    // Check if file was uploaded and validate
    if (!isset($_FILES['p2p_qrcode']) || !is_array($_FILES['p2p_qrcode']) || $_FILES['p2p_qrcode']['error'] !== UPLOAD_ERR_OK) {
        wp_send_json_error(array('message' => 'No file uploaded or upload error occurred'));
    }

    $file = $_FILES['p2p_qrcode'];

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
        'unique_filename_callback' => 'p2p_digages_dp_unique_qr_filename',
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
function p2p_digages_dp_unique_qr_filename($dir, $name, $ext) {
    // Generate unique filename with p2p qr prefix
    $prefix = 'p2p_qr_code_';
    $timestamp = time();
    $random = wp_generate_password(6, false);
    return $prefix . $timestamp . '_' . $random . $ext;
}


// Save new p2p account
// Save new p2p account
add_action('wp_ajax_digages_dp_save_p2p_account', 'digages_dp_save_p2p_account');
function digages_dp_save_p2p_account() {
    // Ensure nonce verification
    check_ajax_referer('save_p2p_transfer_settings', 'p2p_transfer_nonce');

    // Fetch p2p accounts
    $p2p_accounts = get_option('digages_dp_direct_p2p_accounts', array());

    // Sanitize and prepare p2p account data
    if (isset($_POST['p2p_name']) && isset($_POST['account_name']) && isset($_POST['account_id']) && isset($_POST['p2p_currency']) && isset($_POST['p2p_country']) ) {

        // Unsplash before sanitizing
        $new_account = array(
            'p2p_name'     => sanitize_text_field(wp_unslash($_POST['p2p_name'])),
            'account_name'  => sanitize_text_field(wp_unslash($_POST['account_name'])),
            'account_id'=> sanitize_text_field(wp_unslash($_POST['account_id'])),
            'p2p_currency'     => sanitize_text_field(wp_unslash($_POST['p2p_currency'])),
            'p2p_country' => array_map('sanitize_text_field', wp_unslash($_POST['p2p_country'])),
            'account_type' => isset($_POST['account_type']) ? sanitize_text_field(wp_unslash($_POST['account_type'])) : '',
            'enabled'       => 1 // Default enabled
        );
 

        // Add QR code data if provided
        if (isset($_POST['p2p_qr_code_url']) && !empty($_POST['p2p_qr_code_url'])) {
            $new_account['p2p_qr_code_url'] = esc_url_raw(wp_unslash($_POST['p2p_qr_code_url']));
            $new_account['p2p_qr_code_filename'] = isset($_POST['p2p_qr_code_filename']) ? 
                sanitize_text_field(wp_unslash($_POST['p2p_qr_code_filename'])) : '';
            $new_account['p2p_display'] = isset($_POST['p2p_display']) ? 
                sanitize_text_field(wp_unslash($_POST['p2p_display'])) : 'default';
        }

        // Add new account
        $p2p_accounts[] = $new_account;
        update_option('digages_dp_direct_p2p_accounts', $p2p_accounts);

        wp_send_json_success();
    }

    wp_send_json_error('Missing required data');
}


// Edit existing p2p account
// Edit existing p2p account
add_action('wp_ajax_digages_dp_edit_p2p_account', 'digages_dp_edit_p2p_account');
function digages_dp_edit_p2p_account() {
    // Ensure nonce verification
    check_ajax_referer('save_p2p_transfer_settings', 'p2p_transfer_nonce');

    // Fetch existing p2p accounts
    $p2p_accounts = get_option('digages_dp_direct_p2p_accounts', array());

    // Get the index of the account to be edited
    $index = isset($_POST['index']) ? intval($_POST['index']) : null;

    if ($index === null || !isset($p2p_accounts[$index])) {
        wp_send_json_error(array('message' => 'Invalid account index'));
    }

    // Sanitize and prepare updated account data
    if (isset($_POST['p2p_name']) && isset($_POST['account_name']) && isset($_POST['account_id']) && isset($_POST['p2p_currency']) && isset($_POST['p2p_country']) ) {

        // Unsplash before sanitizing
        $updated_account = array(
            'p2p_name'     => sanitize_text_field(wp_unslash($_POST['p2p_name'])),
            'account_name'  => sanitize_text_field(wp_unslash($_POST['account_name'])),
            'p2p_currency'     => sanitize_text_field(wp_unslash($_POST['p2p_currency'])),
            'p2p_country' => array_map('sanitize_text_field', wp_unslash($_POST['p2p_country'])),
            'account_id'=> sanitize_text_field(wp_unslash($_POST['account_id'])),'account_type' => isset($_POST['account_type']) ? sanitize_text_field(wp_unslash($_POST['account_type'])) : '',
            'enabled'       => isset($p2p_accounts[$index]['enabled']) ? $p2p_accounts[$index]['enabled'] : 1
        );


        // Add QR code data if provided
        if (isset($_POST['p2p_qr_code_url']) && !empty($_POST['p2p_qr_code_url'])) {
            $updated_account['p2p_qr_code_url'] = esc_url_raw(wp_unslash($_POST['p2p_qr_code_url']));
            $updated_account['p2p_qr_code_filename'] = isset($_POST['p2p_qr_code_filename']) ? 
                sanitize_text_field(wp_unslash($_POST['p2p_qr_code_filename'])) : '';
            $updated_account['p2p_display'] = isset($_POST['p2p_display']) ? 
                sanitize_text_field(wp_unslash($_POST['p2p_display'])) : 'default';
        } else {
            // Preserve existing QR code data if not updating
            if (isset($p2p_accounts[$index]['p2p_qr_code_url'])) {
                $updated_account['p2p_qr_code_url'] = $p2p_accounts[$index]['p2p_qr_code_url'];
                $updated_account['p2p_qr_code_filename'] = $p2p_accounts[$index]['p2p_qr_code_filename'];
                $updated_account['p2p_display'] = $p2p_accounts[$index]['p2p_display'];
            }
        }

        
        // Update the selected account
        $p2p_accounts[$index] = $updated_account;
        update_option('digages_dp_direct_p2p_accounts', $p2p_accounts);

        wp_send_json_success();
    }

    wp_send_json_error('Missing required data');
}


// Delete p2p account
add_action('wp_ajax_digages_dp_delete_p2p_account', 'digages_dp_delete_p2p_account');
function digages_dp_delete_p2p_account() {
    // Ensure nonce verification
    check_ajax_referer('save_p2p_transfer_settings', 'p2p_transfer_nonce');

    // Fetch existing p2p accounts
    $p2p_accounts = get_option('digages_dp_direct_p2p_accounts', array());

    // Get the index of the account to be deleted
    $index = isset($_POST['index']) ? intval($_POST['index']) : null;

    if ($index === null || !isset($p2p_accounts[$index])) {
        wp_send_json_error(array('message' => 'Invalid account index'));
    }

    // Remove the selected account and re-index the array
    unset($p2p_accounts[$index]);
    $p2p_accounts = array_values($p2p_accounts);

    // Save the updated list
    update_option('digages_dp_direct_p2p_accounts', $p2p_accounts);

    wp_send_json_success();
}


 
// Hook into WordPress AJAX for updating p2p account status
add_action('wp_ajax_digages_dp_update_p2p_account_status', 'digages_dp_update_p2p_account_status_callback');

function digages_dp_update_p2p_account_status_callback() {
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

    // Fetch existing p2p accounts
    $saved_p2p_accounts = get_option('digages_dp_direct_p2p_accounts', array());

    // Check if the account ID exists
    if (!isset($saved_p2p_accounts[$account_id])) {
        wp_send_json_error('Invalid account ID');
        wp_die();
    }

    // Update the enabled status for the specified account
    $saved_p2p_accounts[$account_id]['enabled'] = $enabled;

    // Save the updated p2p accounts
    update_option('digages_dp_direct_p2p_accounts', $saved_p2p_accounts);

    // Send success response
    wp_send_json_success('p2p account status updated successfully');
    wp_die();
}


// phpcs:enable 

?>