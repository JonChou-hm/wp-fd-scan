<?php
/**
 * API Key Authentication Handler for StaticForm
 *
 * Handles API key storage, validation, and encryption for authenticating
 * with the StaticForm API.
 *
 * @package StaticForm
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StaticForm_API_Key_Auth {

    /**
     * Check if site has configured API key
     *
     * @return bool True if site has valid API key
     */
    public function is_authenticated() {
        $api_key = $this->get_api_key();
        return !empty($api_key);
    }

    /**
     * Get stored API key for the site
     *
     * @return string|null The decrypted API key or null if not found
     */
    public function get_api_key() {
        $encrypted_key = get_option('staticform_api_key', '');
        if (empty($encrypted_key)) {
            return null;
        }

        // Decrypt API key
        return $this->decrypt_api_key($encrypted_key);
    }

    /**
     * Save API key for the site (requires admin privileges)
     *
     * @param string $api_key The API key to save
     * @return bool True on success, false on failure
     */
    public function save_api_key($api_key) {
        // Only admins can save API keys
        if (!current_user_can('manage_options')) {
            return false;
        }

        // Validate API key format
        if (!$this->validate_api_key_format($api_key)) {
            return false;
        }

        // Encrypt API key
        $encrypted_key = $this->encrypt_api_key($api_key);
        update_option('staticform_api_key', $encrypted_key);

        return true;
    }

    /**
     * Clear API key for the site (requires admin privileges)
     *
     * @return bool True on success, false on failure
     */
    public function clear_api_key() {
        // Only admins can clear API keys
        if (!current_user_can('manage_options')) {
            return false;
        }

        delete_option('staticform_api_key');
        delete_option('staticform_user_email');
        return true;
    }

    /**
     * Validate API key format
     *
     * API keys should start with sf_live_ or sf_test_ followed by base64url characters
     *
     * @param string $api_key The API key to validate
     * @return bool True if valid format, false otherwise
     */
    private function validate_api_key_format($api_key) {
        // Should start with sf_live_ or sf_test_
        return preg_match('/^sf_(live|test)_[A-Za-z0-9_-]+$/', $api_key) === 1;
    }

    /**
     * Test API key by making a test request to the API
     *
     * @param string $api_key The API key to test
     * @return array|WP_Error Array with 'valid' => true and 'email' on success, WP_Error on failure
     */
    public function test_api_key($api_key) {
        // Make a test request to /users/me endpoint
        $response = wp_remote_get(STATICFORM_API_URL . '/users/me', [
            'headers' => [
                'X-API-Key' => $api_key,
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('api_error', $response->get_error_message());
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body_text = wp_remote_retrieve_body($response);

        if ($status_code !== 200) {
            $body = json_decode($body_text, true);

            // Provide more detailed error message based on status code
            if ($status_code === 401 || $status_code === 403) {
                $message = isset($body['message']) ? $body['message'] : __('Invalid API key', 'staticform-app');
            } else if ($status_code >= 500) {
                $message = __('API server error. Please try again later.', 'staticform-app');
                // Log the actual error for debugging
                error_log('StaticForm API Error ' . $status_code . ': ' . $body_text); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            } else {
                $message = isset($body['message']) ? $body['message'] : sprintf(
                    // translators: %d is the HTTP status code
                    __('API error (status %d)', 'staticform-app'),
                    $status_code
                );
            }

            return new WP_Error('api_error', $message);
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        return [
            'valid' => true,
            'email' => isset($body['email']) ? $body['email'] : null,
        ];
    }

    /**
     * Encrypt API key for secure storage
     *
     * Uses AES-256-CBC encryption with a key derived from WordPress salt
     *
     * @param string $api_key The plain API key
     * @return string The base64-encoded encrypted key with IV prepended
     */
    private function encrypt_api_key($api_key) {
        $key = hash('sha256', wp_salt('auth'), true);
        $cipher = 'aes-256-cbc';
        $iv_length = openssl_cipher_iv_length($cipher);
        $iv = openssl_random_pseudo_bytes($iv_length);

        $encrypted = openssl_encrypt($api_key, $cipher, $key, 0, $iv);

        // Combine IV and encrypted data
        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypt API key from storage
     *
     * @param string $encrypted_data The base64-encoded encrypted key with IV
     * @return string|null The decrypted API key or null on failure
     */
    private function decrypt_api_key($encrypted_data) {
        try {
            $data = base64_decode($encrypted_data);
            $key = hash('sha256', wp_salt('auth'), true);
            $cipher = 'aes-256-cbc';
            $iv_length = openssl_cipher_iv_length($cipher);

            $iv = substr($data, 0, $iv_length);
            $encrypted = substr($data, $iv_length);

            $api_key = openssl_decrypt($encrypted, $cipher, $key, 0, $iv);

            if ($api_key === false) {
                return null;
            }

            return $api_key;
        } catch (Exception $e) {
            error_log('StaticForm: Failed to decrypt API key: ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return null;
        }
    }

    /**
     * Short identifier of the stored key, used to scope cached API responses.
     *
     * Derived from the encrypted option, which gets a fresh IV on every save,
     * so reconnecting (with any key) starts a new cache scope.
     *
     * @return string
     */
    public static function cache_scope() {
        return substr( md5( (string) get_option( 'staticform_api_key', '' ) ), 0, 12 );
    }

    /**
     * Get email associated with the site's API key
     *
     * @return string|null The email or null if not available
     */
    public function get_user_email() {
        return get_option('staticform_user_email', '');
    }

    /**
     * Disconnect and clear all stored authentication data
     *
     * @return bool True on success, false on failure
     */
    public function disconnect() {
        return $this->clear_api_key();
    }
}
