<?php
/**
 * IDOR Guard Class
 *
 * @package RuxoSEO\Security
 * @since 16.1.0
 */

namespace RuxoSEO\Security;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * IDOR (Insecure Direct Object Reference) Guard
 *
 * Prevents unauthorized access to products/posts
 */
class IDOR_Guard
{

    /**
     * Check if current user can edit product
     *
     * @param int $post_id Product/Post ID
     * @return bool True if user can edit
     */
    public function can_edit_product($post_id)
    {
        // Check if post exists
        $post = get_post($post_id);
        if (!$post) {
            return false;
        }

        // Check if it's a product
        if ($post->post_type !== 'product') {
            return false;
        }

        // Check if user can edit this specific post
        if (!current_user_can('edit_post', $post_id)) {
            return false;
        }

        return true;
    }

    /**
     * Verify user has capability
     *
     * @param string $capability Required capability
     * @return bool True if user has capability
     */
    public function verify_capability($capability)
    {
        return current_user_can($capability);
    }

    /**
     * Check if user owns post
     *
     * @param int $post_id Post ID
     * @param int|null $user_id User ID (defaults to current user)
     * @return bool True if user owns post
     */
    public function is_post_owner($post_id, $user_id = null)
    {
        if ($user_id === null) {
            $user_id = get_current_user_id();
        }

        $post = get_post($post_id);
        if (!$post) {
            return false;
        }

        return (int) $post->post_author === (int) $user_id;
    }

    /**
     * Verify user can perform action on post
     *
     * @param int $post_id Post ID
     * @param string $action Action name (edit, delete, publish)
     * @return bool True if allowed
     */
    public function can_perform_action($post_id, $action = 'edit')
    {
        $post = get_post($post_id);
        if (!$post) {
            return false;
        }

        $capability_map = [
            'edit' => 'edit_post',
            'delete' => 'delete_post',
            'publish' => 'publish_post',
        ];

        $capability = isset($capability_map[$action]) ? $capability_map[$action] : 'edit_post';

        return current_user_can($capability, $post_id);
    }

    /**
     * Get error message for unauthorized access
     *
     * @param string $context Context of the error
     * @return string Error message
     */
    public function get_error_message($context = 'general')
    {
        $messages = [
            'general' => 'Nu ai permisiunea să accesezi această resursă.',
            'edit' => 'Nu ai permisiunea să editezi acest produs.',
            'delete' => 'Nu ai permisiunea să ștergi acest produs.',
            'publish' => 'Nu ai permisiunea să publici acest produs.',
        ];

        return isset($messages[$context]) ? $messages[$context] : $messages['general'];
    }

    /**
     * Verify nonce and capability together
     *
     * @param string $nonce Nonce value
     * @param string $action Nonce action
     * @param string $capability Required capability
     * @return bool True if both valid
     */
    public function verify_request($nonce, $action, $capability = 'edit_posts')
    {
        if (!wp_verify_nonce($nonce, $action)) {
            return false;
        }

        if (!current_user_can($capability)) {
            return false;
        }

        return true;
    }
    /**
     * Backward compatibility wrapper for can_access_product
     *
     * @param int $post_id Product/Post ID
     * @return bool True if accessible
     */
    public function can_access_product($post_id)
    {
        return $this->can_edit_product($post_id);
    }
}
