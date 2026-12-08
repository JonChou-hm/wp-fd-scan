<?php
/**
 * AJAX Handler Trait
 *
 * @package RuxoSEO\Traits
 * @since 16.1.0
 */

namespace RuxoSEO\Traits;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AJAX Handler trait
 *
 * Provides helper methods for AJAX request handling
 */
trait AJAX_Handler
{
    /**
     * Nonce verified flag
     *
     * @var bool
     */
    protected $nonce_verified = false;

    /**
     * Auto verification of nonce
     */
    private function auto_verify_nonce()
    {
        if (!$this->nonce_verified) {
            // Check for nonce presence
            if (!isset($_POST['nonce'])) {
                // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                wp_send_json_error(__('Security check failed: No nonce', 'ruxoseo'));
            }

            // Verify standard nonce
            if (!wp_verify_nonce(sanitize_key(wp_unslash($_POST['nonce'])), 'ruxoseo_ajax')) {
                // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                wp_send_json_error(__('Security check failed: Invalid nonce', 'ruxoseo'));
            }

            $this->nonce_verified = true;
        }
    }

    /**
     * Verify AJAX nonce
     *
     * @param string $action Nonce action name
     * @param string $nonce_field Nonce field name (default: 'nonce')
     * @return bool True if valid
     */
    /**
     * Verify AJAX nonce
     *
     * @param string $action Nonce action name
     * @param string $nonce_field Nonce field name (default: 'nonce')
     * @return bool True if valid
     */
    protected function verify_ajax($action, $nonce_field = 'nonce', $die = true)
    {
        if (!check_ajax_referer($action, $nonce_field, false)) {
            if ($die) {
                // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
                wp_send_json_error(__('Nonce verification failed', 'ruxoseo'));
            }
            return false;
        }

        // Mark as verified so auto_verify_nonce() doesn't run again
        $this->nonce_verified = true;
        return true;
    }

    // ... (mid file unchanged)

    /**
     * Get POST variable (unsanitized, use with care)
     *
     * @param string $key Key
     * @param mixed $default Default
     * @return mixed Value
     */
    protected function get_post_raw($key, $default = null)
    {
        // Only unslash, caller MUST sanitize
        $this->auto_verify_nonce();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        return isset($_POST[$key]) ? wp_unslash($_POST[$key]) : $default;
    }

    /**
     * Get sanitized integer from POST
     *
     * @param string $key Key
     * @param int $default Default
     * @return int Integer value
     */
    protected function get_post_int($key, $default = 0)
    {
        $this->auto_verify_nonce();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return isset($_POST[$key]) ? intval(wp_unslash($_POST[$key])) : $default;
    }

    /**
     * Get sanitized text field from POST
     *
     * @param string $key Key
     * @param string $default Default
     * @return string Sanitized text
     */
    protected function get_post_text($key, $default = '')
    {
        $this->auto_verify_nonce();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : $default;
    }

    /**
     * Send JSON success response
     *
     * @param mixed $data Response data
     * @return void
     */
    protected function send_success($data = null)
    {
        wp_send_json_success($data);
    }

    /**
     * Send JSON error response
     *
     * @param string $message Error message
     * @return void
     */
    protected function send_error($message)
    {
        wp_send_json_error($message);
    }
}
