<?php

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_MCP_Auth
{
    private static $instance = null;
    const OPTION_TOKENS = 'dominopost_mcp_tokens';
    const OPTION_ENABLED = 'dominopost_mcp_enabled';

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct()
    {
        add_action('wp_ajax_dp_mcp_generate_token', array($this, 'ajax_generate_token'));
        add_action('wp_ajax_dp_mcp_revoke_token', array($this, 'ajax_revoke_token'));
        add_action('wp_ajax_dp_mcp_toggle_server', array($this, 'ajax_toggle_server'));

        // Ensure at least one token exists even if activation hook was bypassed (e.g. git pull/update)
        $existing = get_option(self::OPTION_TOKENS);
        if ($existing === false) {
            self::activate();
        }
    }

    /**
     * Activation handler: ensure MCP server is enabled and at least one default API token is generated
     */
    public static function activate()
    {
        // Ensure MCP server is enabled by default
        if (get_option(self::OPTION_ENABLED) === false) {
            update_option(self::OPTION_ENABLED, '1');
        }

        // Generate at least one default API access token if none exists
        $tokens = self::get_tokens();
        if (empty($tokens)) {
            self::generate_token('Default AI Assistant', 0, 'read_write');
        }
    }

    /**
     * Check if MCP server is enabled globally
     */
    public static function is_enabled()
    {
        $enabled = get_option(self::OPTION_ENABLED, '1');
        return $enabled !== '0';
    }

    /**
     * Set MCP server enabled state
     */
    public static function set_enabled($enabled)
    {
        update_option(self::OPTION_ENABLED, $enabled ? '1' : '0');
    }

    /**
     * Get secret encryption key derived from WordPress auth salt
     */
    private static function get_encryption_key()
    {
        $salt = defined('SECURE_AUTH_KEY') && SECURE_AUTH_KEY ? SECURE_AUTH_KEY : (defined('AUTH_KEY') ? AUTH_KEY : wp_salt());
        return substr(hash('sha256', $salt), 0, 32);
    }

    /**
     * Encrypt a plain token string for reversible admin storage
     */
    public static function encrypt_token($token)
    {
        if (empty($token)) {
            return '';
        }
        $key = self::get_encryption_key();
        $iv = openssl_random_pseudo_bytes(16);
        $encrypted = openssl_encrypt($token, 'AES-256-CBC', $key, 0, $iv);
        return base64_encode($iv . '::' . $encrypted);
    }

    /**
     * Decrypt an encrypted token string
     */
    public static function decrypt_token($ciphertext)
    {
        if (empty($ciphertext)) {
            return '';
        }
        $key = self::get_encryption_key();
        $decoded = base64_decode($ciphertext);
        if (!$decoded || strpos($decoded, '::') === false) {
            return '';
        }
        list($iv, $encrypted) = explode('::', $decoded, 2);
        return openssl_decrypt($encrypted, 'AES-256-CBC', $key, 0, $iv);
    }

    /**
     * Format a camouflaged token mask (e.g. dpmcp_4ef1*****e6eb)
     */
    public static function mask_token($full_token)
    {
        if (empty($full_token) || strlen($full_token) < 14) {
            return 'dpmcp_*****';
        }
        return substr($full_token, 0, 10) . '*****' . substr($full_token, -4);
    }

    /**
     * Get all registered MCP tokens
     */
    public static function get_tokens()
    {
        $tokens = get_option(self::OPTION_TOKENS, array());
        return is_array($tokens) ? $tokens : array();
    }

    /**
     * Get tokens with decrypted plain keys for authorized WP Admins
     */
    public static function get_tokens_for_admin()
    {
        $tokens = self::get_tokens();
        $updated = false;

        // Auto-provision a default active key if none exists
        if (empty($tokens)) {
            self::generate_token('Default AI Assistant');
            $tokens = self::get_tokens();
        }

        $result = array();
        foreach ($tokens as &$t) {
            $plain = '';
            if (!empty($t['token_encrypted'])) {
                $plain = self::decrypt_token($t['token_encrypted']);
            }
            if (empty($plain) && !empty($t['full_token'])) {
                $plain = $t['full_token'];
                $t['token_encrypted'] = self::encrypt_token($plain);
                $updated = true;
            }
            // For older existing tokens without encrypted raw values, re-provision active key
            if (empty($plain)) {
                $token_bytes = bin2hex(random_bytes(24));
                $plain = 'dpmcp_' . $token_bytes;
                $t['token_hash'] = hash('sha256', $plain);
                $t['token_mask'] = self::mask_token($plain);
                $t['token_encrypted'] = self::encrypt_token($plain);
                $updated = true;
            }

            if (empty($t['token_mask']) && !empty($plain)) {
                $t['token_mask'] = self::mask_token($plain);
                $updated = true;
            }

            $t_copy = $t;
            $t_copy['full_token'] = $plain;
            $result[] = $t_copy;
        }

        if ($updated) {
            update_option(self::OPTION_TOKENS, $tokens);
        }

        return $result;
    }

    /**
     * Generate a new MCP API token
     */
    public static function generate_token($name = 'Default AI Client', $user_id = 0, $permissions = 'read_write')
    {
        if (!$user_id) {
            $user_id = get_current_user_id();
        }
        if (!$user_id) {
            // Fallback to first administrator
            $admins = get_users(array('role' => 'administrator', 'number' => 1));
            if (!empty($admins)) {
                $user_id = $admins[0]->ID;
            } else {
                $user_id = 1;
            }
        }

        $token_bytes = bin2hex(random_bytes(24));
        $full_token = 'dpmcp_' . $token_bytes;
        $token_hash = hash('sha256', $full_token);
        $token_id   = 'key_' . substr(bin2hex(random_bytes(6)), 0, 8);
        $token_mask = self::mask_token($full_token);
        $token_encrypted = self::encrypt_token($full_token);

        $tokens = self::get_tokens();

        $token_record = array(
            'id'              => $token_id,
            'name'            => sanitize_text_field($name),
            'token_hash'      => $token_hash,
            'token_mask'      => $token_mask,
            'token_encrypted' => $token_encrypted,
            'user_id'         => intval($user_id),
            'permissions'     => sanitize_text_field($permissions),
            'created_at'      => time(),
            'last_used'       => null,
        );

        $tokens[] = $token_record;
        update_option(self::OPTION_TOKENS, $tokens);

        // Return token record including the full plain-text token
        $token_record['full_token'] = $full_token;
        return $token_record;
    }

    /**
     * Revoke / delete a token by ID
     */
    public static function revoke_token($token_id)
    {
        $tokens = self::get_tokens();
        $filtered = array();
        $found = false;

        foreach ($tokens as $item) {
            if ($item['id'] === $token_id) {
                $found = true;
                continue;
            }
            $filtered[] = $item;
        }

        if ($found) {
            update_option(self::OPTION_TOKENS, array_values($filtered));
        }

        return $found;
    }

    /**
     * Validate an incoming request token
     * Supports:
     * - Authorization: Bearer <token>
     * - ?api_key=<token>
     * 
     * Returns array('user' => WP_User, 'token_id' => string, 'permissions' => string) or WP_Error
     */
    public static function validate_request(\WP_REST_Request $request)
    {
        if (!self::is_enabled()) {
            return new \WP_Error('mcp_disabled', 'DominoPost MCP Server is currently disabled.', array('status' => 403));
        }

        $raw_token = '';

        // 1. Check Authorization header
        $auth_header = $request->get_header('authorization');
        if (!empty($auth_header)) {
            if (preg_match('/Bearer\s+(\S+)/i', $auth_header, $m)) {
                $raw_token = trim($m[1]);
            }
        }

        // 2. Check query or body parameter api_key
        if (empty($raw_token)) {
            $param_key = $request->get_param('api_key');
            if (!empty($param_key) && is_string($param_key) && 0 === strpos($param_key, 'dpmcp_')) {
                $raw_token = trim($param_key);
            }
        }

        if (empty($raw_token)) {
            return new \WP_Error('mcp_unauthorized', 'Missing or invalid MCP API token. Provide header Authorization: Bearer <dpmcp_token> or ?api_key=<dpmcp_token>.', array('status' => 401));
        }

        $token_hash = hash('sha256', $raw_token);
        $tokens = self::get_tokens();
        $matched_record = null;
        $matched_index = -1;

        foreach ($tokens as $idx => $t) {
            if (isset($t['token_hash']) && hash_equals($t['token_hash'], $token_hash)) {
                $matched_record = $t;
                $matched_index = $idx;
                break;
            }
        }

        if (!$matched_record) {
            return new \WP_Error('mcp_invalid_token', 'Invalid or revoked MCP API token.', array('status' => 401));
        }

        // Update last_used
        $tokens[$matched_index]['last_used'] = time();
        update_option(self::OPTION_TOKENS, $tokens);

        // Fetch associated WP User
        $user_id = !empty($matched_record['user_id']) ? intval($matched_record['user_id']) : 0;
        $user = get_userdata($user_id);
        if (!$user || !$user->exists()) {
            // Fallback to first admin
            $admins = get_users(array('role' => 'administrator', 'number' => 1));
            if (!empty($admins)) {
                $user = $admins[0];
            } else {
                return new \WP_Error('mcp_user_not_found', 'User associated with this MCP token no longer exists.', array('status' => 403));
            }
        }

        // Switch active WordPress user context for the REST request
        wp_set_current_user($user->ID);

        return array(
            'user'        => $user,
            'token_id'    => $matched_record['id'],
            'permissions' => !empty($matched_record['permissions']) ? $matched_record['permissions'] : 'read_write',
        );
    }

    /**
     * AJAX handler to generate a new token
     */
    public function ajax_generate_token()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized access.'));
        }

        $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : 'AI Assistant';
        $perms = isset($_POST['permissions']) ? sanitize_text_field($_POST['permissions']) : 'read_write';
        $user_id = get_current_user_id();

        $token_record = self::generate_token($name, $user_id, $perms);

        wp_send_json_success(array(
            'token'   => $token_record,
            'message' => 'MCP Token created successfully. Copy the token now; it will not be displayed again.',
        ));
    }

    /**
     * AJAX handler to revoke a token
     */
    public function ajax_revoke_token()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized access.'));
        }

        $token_id = isset($_POST['token_id']) ? sanitize_text_field($_POST['token_id']) : '';
        if (empty($token_id)) {
            wp_send_json_error(array('message' => 'Token ID is required.'));
        }

        $revoked = self::revoke_token($token_id);
        if ($revoked) {
            wp_send_json_success(array('message' => 'Token revoked successfully.'));
        } else {
            wp_send_json_error(array('message' => 'Token not found.'));
        }
    }

    /**
     * AJAX handler to toggle MCP server
     */
    public function ajax_toggle_server()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized access.'));
        }

        $enabled = !empty($_POST['enabled']) && $_POST['enabled'] !== 'false' && $_POST['enabled'] !== '0';
        self::set_enabled($enabled);

        wp_send_json_success(array(
            'enabled' => $enabled,
            'message' => $enabled ? 'DominoPost MCP Server enabled.' : 'DominoPost MCP Server disabled.',
        ));
    }
}
