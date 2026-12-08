<?php
/**
 * WordPress Payment Data Handler with AJAX
 * Fixed for macOS / Safari compatibility
 */

// Enqueue and localise
add_action('wp_enqueue_scripts', 'digages_enqueue_payment_scripts');
function digages_enqueue_payment_scripts() {
    wp_enqueue_script('jquery');
    wp_localize_script('jquery', 'digagesdppaymenthandlerAjax', array(
        'ajaxurl'  => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('digages_payment_nonce'),
        'currency' => esc_html(get_option('digages_direct_payments_currencies'))
    ));
}

// ------------------------------------------------------------------
// digages_get_payment_data — stores to transient, used as side-save
// ------------------------------------------------------------------
add_action('wp_ajax_digages_get_payment_data',        'digages_get_payment_data');
add_action('wp_ajax_nopriv_digages_get_payment_data', 'digages_get_payment_data');

function digages_get_payment_data() {
    // Soft nonce check: return JSON error instead of dying with text "-1".
    // Dying with "-1" produces a non-JSON response that breaks $.ajax on
    // some macOS/Safari configurations where the auth cookie is not forwarded.
    if ( ! check_ajax_referer('digages_payment_nonce', 'nonce', false) ) {
        wp_send_json_error(array('message' => 'Invalid nonce'), 403);
        return;
    }

    $field = isset($_POST['field']) ? sanitize_text_field($_POST['field']) : '';
    $data  = isset($_POST['data'])  ? $_POST['data'] : array();

    $sanitized = digages_sanitize_payment_data($data);

    if ($sanitized['transaction_id']) {
        set_transient('digages_payment_' . $sanitized['transaction_id'], $sanitized, HOUR_IN_SECONDS);
    }

    if ($field && isset($sanitized[$field])) {
        wp_send_json_success(array('field' => $field, 'value' => $sanitized[$field]));
    } else {
        wp_send_json_success($sanitized);
    }
}

// ------------------------------------------------------------------
// digages_save_payment_session — stores to BOTH transient and session
// ------------------------------------------------------------------
add_action('wp_ajax_digages_save_payment_session',        'digages_save_payment_session');
add_action('wp_ajax_nopriv_digages_save_payment_session', 'digages_save_payment_session');

function digages_save_payment_session() {
    // Soft nonce check — same reason as above
    if ( ! check_ajax_referer('digages_payment_nonce', 'nonce', false) ) {
        wp_send_json_error(array('message' => 'Invalid nonce'), 403);
        return;
    }

    $data      = isset($_POST['data']) ? $_POST['data'] : array();
    $sanitized = digages_sanitize_payment_data($data);

    // PRIMARY: transient — works on every platform, no session needed
    if ($sanitized['transaction_id']) {
        set_transient('digages_payment_' . $sanitized['transaction_id'], $sanitized, HOUR_IN_SECONDS);
    }

    // SECONDARY: PHP session — kept for backward-compat; may be unavailable on
    // some macOS PHP-FPM setups (file-lock contention with concurrent requests)
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['digages_payment_data'] = $sanitized;
        session_write_close(); // release the file lock immediately
    }

    wp_send_json_success($sanitized);
}

// ------------------------------------------------------------------
// Shared sanitiser
// ------------------------------------------------------------------
function digages_sanitize_payment_data($data) {
    return array(
        'amount'         => isset($data['amount'])         ? floatval($data['amount'])                     : 0,
        'currencysymbol' => isset($data['currencysymbol']) ? sanitize_text_field($data['currencysymbol'])  : '',
        'currency'       => isset($data['currency'])       ? sanitize_text_field($data['currency'])        : '',
        'first_name'     => isset($data['first_name'])     ? sanitize_text_field($data['first_name'])      : '',
        'last_name'      => isset($data['last_name'])      ? sanitize_text_field($data['last_name'])       : '',
        'email'          => isset($data['email'])          ? sanitize_email($data['email'])                : '',
        'phone'          => isset($data['phone'])          ? sanitize_text_field($data['phone'])           : '',
        'description'    => isset($data['description'])    ? sanitize_textarea_field($data['description']) : '',
        'transaction_id' => isset($data['transaction_id']) ? sanitize_text_field($data['transaction_id'])  : '',
        'redirect_url'   => isset($data['redirect_url'])   ? esc_url_raw($data['redirect_url'])            : '',
    );
}

// ------------------------------------------------------------------
// digages_wp_payment — read a transient by transaction_id (for PHP templates)
// ------------------------------------------------------------------
function digages_wp_payment($field = null, $transaction_id = null) {
    if (!$transaction_id) return null;
    $data = get_transient('digages_payment_' . $transaction_id);
    if (!$data) return null;
    if ($field && isset($data[$field])) return $data[$field];
    return $data;
}

// ------------------------------------------------------------------
// Safe session start — macOS compatible
// ------------------------------------------------------------------
add_action('init', 'digages_start_session', 1);
function digages_start_session() {
    if (headers_sent()) return; // never call after output has started
    if (session_status() === PHP_SESSION_NONE) {
        @session_start(array(
            'cookie_secure'   => is_ssl(),
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
        ));
    }
}

// ------------------------------------------------------------------
// digages_wp_payment_session — read from session with transient fallback
// ------------------------------------------------------------------
function digages_wp_payment_session($field = null) {
    $data = null;

    if (!empty($_SESSION['digages_payment_data'])) {
        $data = $_SESSION['digages_payment_data'];
    }

    // Transient fallback when session is unavailable (macOS PHP-FPM)
    if (!$data && !empty($_SESSION['digages_payment_data']['transaction_id'])) {
        $data = get_transient('digages_payment_' . $_SESSION['digages_payment_data']['transaction_id']);
    }

    if (!$data) return null;
    if ($field && isset($data[$field])) return $data[$field];
    return $data;
}
