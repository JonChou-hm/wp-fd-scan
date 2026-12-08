<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

add_action('wp_ajax_digages_dp_upload_screenshot_and_update_order', 'digages_dp_upload_screenshot_and_update_order');
add_action('wp_ajax_nopriv_digages_dp_upload_screenshot_and_update_order', 'digages_dp_upload_screenshot_and_update_order');  // For non-logged-in users

function digages_dp_upload_screenshot_and_update_order() {
    // Check if the required POST parameters are set
    if (isset($_POST['order_id'])) {        
        check_ajax_referer('digages_dp_send_p2p_confirmation', 'nonce'); 
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $uploaded_file = $_FILES['screenshot'] ?? null;
        //$order_id = intval($_POST['order_id']);
        $order_id = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : ''; 


        $order = $order_id;

        if ($order) {
            // Handle file upload
            if ($uploaded_file) {
                // Sanitize the file name
                $file_name = sanitize_file_name($uploaded_file['name']);
                $uploaded_file['name'] = $file_name;
            
                // Allowed file types
                $allowed_file_types = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];
            
                // Validate the file type
                $file_type = wp_check_filetype($file_name); 
            
                if (in_array($file_type['ext'], $allowed_file_types)) {
                    // Upload the file to the WordPress uploads directory
                    $uploaded = wp_handle_upload($uploaded_file, ['test_form' => false]);
            
                    if (!isset($uploaded['error']) && isset($uploaded['url'])) {
                        // File was uploaded successfully
                        global $wpdb;
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                        $wpdb->insert(
                            $wpdb->prefix . 'digages_screenshots',
                            [
                                'order_id' => $order_id,
                                'screenshot_url' => $uploaded['url']
                            ],
                            ['%s', '%s']
                        );
                        
                        //update_post_meta($order_id, '_screenshot_file', $uploaded['url']);
                        //error_log('Screenshot uploaded successfully: ' . $uploaded['url']);
                    } else {
                        // File upload failed
                        wp_send_json_error('File upload failed: ' . $uploaded['error']);
                    }
                } else {
                    // Invalid file type
                    wp_send_json_error('Invalid file type. Please upload a valid file (jpg, jpeg, png, gif, pdf).');
                }
            } else {
                wp_send_json_error('No file uploaded or an error occurred.');
            }
        
            wp_send_json_success(array(
                // 'redirect' => $redirect_url
            ));
        } else {
            //error_log('Order not found with ID: ' . $order_id);
            wp_send_json_error('Order not found');
        }
    } else {
        //error_log('Missing order ID or payment method title in request.');
        wp_send_json_error('Missing order ID or payment method title');
    }
}

 ?>