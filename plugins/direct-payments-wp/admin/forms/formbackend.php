<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

function digages_dp_save_tumaz_form() { 

    // Check if the request is an AJAX request
    if (!defined('DOING_AJAX') || !DOING_AJAX) {
        wp_send_json_error('Not an AJAX request', 400);
        exit;
    }

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized', 403 );
        exit;
    }

    // Verify nonce for security
    if (!check_ajax_referer('form-builder-save', 'nonce', false)) { 
        wp_send_json_error('Invalid nonce', 403);
        exit;
    }

    // Verify required fields
    $required_fields = ['name', 'amount', 'submit_text', 'redirect_url', 'phone', 'description'];
    foreach ($required_fields as $field) {
        if (!isset($_POST[$field])) { 
            wp_send_json_error("Missing required field: $field", 400);
            exit;
        }
    }

// Validate and sanitize POST data
$form_name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
$amount = isset($_POST['amount']) ? floatval(wp_unslash($_POST['amount'])) : 0;
$submit_text = isset($_POST['submit_text']) ? sanitize_text_field(wp_unslash($_POST['submit_text'])) : '';
$currency_val = isset($_POST['currency']) ? sanitize_text_field(wp_unslash($_POST['currency'])) : '';
$redirect_url = isset($_POST['redirect_url']) ? esc_url_raw(wp_unslash($_POST['redirect_url'])) : '';
$phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
$description = isset($_POST['description']) ? sanitize_text_field(wp_unslash($_POST['description'])) : '';
$form_id = isset($_POST['form_id']) ? intval(wp_unslash($_POST['form_id'])) : null;

    // Retrieve existing forms
    $forms = get_option('digages_dp_saved_forms', []);

    // Update if form_id exists
    if ($form_id && array_key_exists($form_id, $forms)) {
        $forms[$form_id] = [
            'name' => $form_name,
            'fields' => [
                'amount' => $amount,
                'submit_text' => $submit_text,
                'currency' => $currency_val,
                'redirect_url' => $redirect_url,
                'phone' => $phone,
                'description' => $description,
            ],
        ];
    } else {
        // Otherwise, create a new form
        $next_form_id = count($forms) > 0 ? max(array_keys($forms)) + 1 : 1;
        $forms[$next_form_id] = [
            'name' => $form_name,
            'fields' => [
                'amount' => $amount,
                'submit_text' => $submit_text,
                'currency' => $currency_val,
                'redirect_url' => $redirect_url,
                'phone' => $phone,
                'description' => $description,
            ],
        ];
        $form_id = $next_form_id;
    }

    $existing_forms = get_option('digages_dp_saved_forms', []);

    // Save forms back to the database. update_option() returns false when the
    // value is unchanged, which should still be treated as a successful save.
    $result = update_option('digages_dp_saved_forms', $forms);

    if ($result === false && $existing_forms !== $forms) {
        wp_send_json_error('Failed to save form', 500);
        exit;
    }

    // Return success response with form ID
    wp_send_json_success(['id' => $form_id]);
    exit;
}


// Change this line:
add_action('wp_ajax_digages_dp_save_tumaz_form', 'digages_dp_save_tumaz_form');
//add_action('wp_ajax_nopriv_digages_dp_save_tumaz_form', 'digages_dp_save_tumaz_form');


function digages_dp_tumaz_edit_form() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized', 403 );
        exit;
    }

    // Verify nonce for security
    if (!check_ajax_referer('form-builder-save', 'nonce', false)) {
        wp_send_json_error('Invalid nonce', 403);
        exit;
    }

    // Sanitize and validate form ID
    $form_id = isset($_POST['form_id']) ? intval(wp_unslash($_POST['form_id'])) : null;
    $forms = get_option('digages_dp_saved_forms', []);

    // Check if form exists
    if (!isset($forms[$form_id])) {
        wp_send_json_error('Form not found', 404);
        exit;
    }

    // Return the specific form data
    wp_send_json_success($forms[$form_id]);
}
add_action('wp_ajax_digages_dp_tumaz_edit_form', 'digages_dp_tumaz_edit_form');


function digages_dp_tumaz_delete_form() {
    if (!current_user_can('manage_options') || !check_ajax_referer('form-builder-save', 'nonce')) {
        wp_send_json_error('Unauthorized', 403);
    }
    
    $form_id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
    $forms = get_option('digages_dp_saved_forms', []);

    if (isset($forms[$form_id])) {
        unset($forms[$form_id]);
        update_option('digages_dp_saved_forms', $forms);
        wp_send_json_success();
    } else {
        wp_send_json_error('Form not found', 404);
    }
}
add_action('wp_ajax_delete_tumaz_form', 'digages_dp_tumaz_delete_form');

?>
