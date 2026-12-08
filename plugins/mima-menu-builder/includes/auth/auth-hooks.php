<?php
// includes/auth/auth-hooks.php

if (!defined('ABSPATH')) { exit; }

add_action('wp_ajax_mimamenu_auth_login', 'mimamenu_auth_login');
add_action('wp_ajax_nopriv_mimamenu_auth_login', 'mimamenu_auth_login');

add_action('wp_ajax_mimamenu_auth_register', 'mimamenu_auth_register');
add_action('wp_ajax_nopriv_mimamenu_auth_register', 'mimamenu_auth_register');

function mimamenu_auth_login() {
    check_ajax_referer('mimamenu_auth_nonce', 'nonce');

    $username = isset($_POST['username']) ? sanitize_text_field(wp_unslash($_POST['username'])) : '';
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized because it changes the user's password.
    $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';

    if ($username === '' || $password === '') {
        wp_send_json_error(['message' => 'Please enter your mobile/email and password.']);
    }

    $username = mimamenu_normalize_login_identifier($username);

    $creds = [
        'user_login'    => $username,
        'user_password' => $password,
        'remember'      => true,
    ];

    $user = wp_signon($creds, is_ssl());

    if (is_wp_error($user)) {
        wp_send_json_error(['message' => $user->get_error_message()]);
    }

    wp_send_json_success([
        'message' => 'Logged in successfully.',
        'user_id' => $user->ID,
    ]);
}

function mimamenu_auth_register() {
    check_ajax_referer('mimamenu_auth_nonce', 'nonce');

    $mobile   = isset($_POST['mobile']) ? sanitize_text_field(wp_unslash($_POST['mobile'])) : '';
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized because it changes the user's password.
    $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';
    $name     = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';

    if ($mobile === '' || $password === '') {
        wp_send_json_error(['message' => 'Please enter your mobile and password.']);
    }

    $mobile_norm = mimamenu_normalize_phone($mobile);
    if ($mobile_norm === '') {
        wp_send_json_error(['message' => 'Invalid mobile number.']);
    }

    $username = 'm_' . $mobile_norm;

    if (username_exists($username)) {
        wp_send_json_error(['message' => 'This mobile is already registered. Please login.']);
    }

    // Email is optional for now. Use a safe placeholder.
    $email = $username . '@example.local';

    $user_id = wp_create_user($username, $password, $email);

    if (is_wp_error($user_id)) {
        wp_send_json_error(['message' => $user_id->get_error_message()]);
    }

    if ($name !== '') {
        wp_update_user([
            'ID'           => $user_id,
            'display_name' => $name,
            'first_name'   => $name,
        ]);
    }

    update_user_meta($user_id, 'mimamenu_mobile', $mobile_norm);

    // Auto-login after registration
    $user = wp_signon([
        'user_login'    => $username,
        'user_password' => $password,
        'remember'      => true,
    ], is_ssl());

    if (is_wp_error($user)) {
        wp_send_json_error(['message' => 'Registered, but login failed. Please login manually.']);
    }

    wp_send_json_success([
        'message' => 'Registered successfully.',
        'user_id' => $user->ID,
    ]);
}

function mimamenu_normalize_phone($phone) {
    $digits = preg_replace('/\D+/', '', (string) $phone);
    if (!$digits) return '';

    // Remove Qatar country code if present
    if (strpos($digits, '974') === 0) {
        $digits = substr($digits, 3);
    }

    if (strlen($digits) < 7 || strlen($digits) > 12) {
        return '';
    }

    return $digits;
}

function mimamenu_normalize_login_identifier($input) {
    $input = trim((string) $input);

    if (strpos($input, '@') !== false) {
        return sanitize_email($input);
    }

    $digits = mimamenu_normalize_phone($input);
    if ($digits !== '') {
        return 'm_' . $digits;
    }

    return sanitize_user($input);
}
