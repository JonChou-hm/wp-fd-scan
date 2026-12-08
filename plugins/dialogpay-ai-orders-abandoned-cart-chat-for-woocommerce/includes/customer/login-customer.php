<?php

// Ensure this script is accessed via WordPress REST API
if (!defined('ABSPATH')) {
    exit;
}

class Dialogpay_API_Login
{
    /** Session token lifetime in seconds (1 hour). Filter: dialogpay_customer_token_ttl. */
    const TOKEN_TTL = HOUR_IN_SECONDS;

    /** Failed attempts allowed per window, per IP and per identifier. */
    const MAX_ATTEMPTS = 5;

    /** Rate-limit window in seconds (15 minutes). */
    const ATTEMPT_WINDOW = 15 * MINUTE_IN_SECONDS;

    /** User meta keys. The token itself is never stored, only its hash. */
    const META_TOKEN_HASH = 'dialogpay_session_token_hash';
    const META_TOKEN_EXPIRES = 'dialogpay_session_token_expires';

    /** Legacy meta key (plain, never-expiring token). No longer accepted. */
    const META_LEGACY_TOKEN = 'dialogpay_session_token';

    /**
     * Capabilities that mark a user as staff. Such users can never log in through this API.
     */
    private static $blocked_caps = ['edit_posts', 'manage_woocommerce', 'list_users', 'manage_options'];

    /**
     * Handle customer login request (accepts username or email).
     *
     * P7 security rules:
     * - Only users with the "customer" role and no staff capabilities may log in.
     * - Max 5 failed attempts per 15 minutes per IP and per identifier.
     * - One generic error message for every failure (no user enumeration).
     * - No WordPress auth cookie is set; a short-lived customer token is returned instead.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function customer_login(WP_REST_Request $request)
    {
        $identifier = sanitize_text_field((string) $request->get_param('identifier')); // Username or email
        // C-4: Do NOT sanitize the password; pass the raw value to wp_check_password().
        $password = (string) $request->get_param('password');

        if ($identifier === '' || $password === '') {
            return $this->login_failed_response();
        }

        $ip_key = 'dialogpay_login_ip_' . md5(self::get_client_ip());
        $id_key = 'dialogpay_login_id_' . md5(strtolower($identifier));

        if (self::attempts($ip_key) >= self::max_attempts() || self::attempts($id_key) >= self::max_attempts()) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Too many login attempts. Please try again later.',
                'data' => null
            ], 429);
        }

        $user = is_email($identifier)
            ? get_user_by('email', $identifier)
            : get_user_by('login', $identifier);

        if (
            !$user
            || !wp_check_password($password, $user->user_pass, $user->ID)
            || !self::is_allowed_customer($user)
        ) {
            self::add_attempt($ip_key);
            self::add_attempt($id_key);
            return $this->login_failed_response();
        }

        delete_transient($id_key);

        // Issue a short-lived customer token. No WordPress session or cookie is created.
        $session_token = bin2hex(random_bytes(32));
        $expires = time() + (int) apply_filters('dialogpay_customer_token_ttl', self::TOKEN_TTL);
        update_user_meta($user->ID, self::META_TOKEN_HASH, self::hash_token($session_token));
        update_user_meta($user->ID, self::META_TOKEN_EXPIRES, $expires);
        delete_user_meta($user->ID, self::META_LEGACY_TOKEN);

        return new WP_REST_Response([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'user' => [
                    'id' => $user->ID,
                    'email' => $user->user_email,
                    'username' => $user->user_login,
                    'display_name' => $user->display_name,
                    'session_token' => $session_token,
                    'expires_at' => gmdate('c', $expires),
                ]
            ]
        ], 200);
    }

    /**
     * Find the customer for a session token. Returns null when the token is
     * unknown, expired, or the user is no longer an allowed customer.
     *
     * @param string $session_token
     * @return WP_User|null
     */
    public static function get_user_by_session_token($session_token)
    {
        $session_token = is_string($session_token) ? trim($session_token) : '';
        if ($session_token === '' || !preg_match('/^[a-f0-9]{64}$/', $session_token)) {
            return null;
        }

        $users = get_users([
            'meta_key' => self::META_TOKEN_HASH,
            'meta_value' => self::hash_token($session_token),
            'number' => 1,
        ]);
        if (empty($users)) {
            return null;
        }
        $user = $users[0];

        $expires = (int) get_user_meta($user->ID, self::META_TOKEN_EXPIRES, true);
        if ($expires < time() || !self::is_allowed_customer($user)) {
            self::clear_session_token($user->ID);
            return null;
        }
        return $user;
    }

    /**
     * Remove a user's customer session token.
     */
    public static function clear_session_token($user_id)
    {
        delete_user_meta($user_id, self::META_TOKEN_HASH);
        delete_user_meta($user_id, self::META_TOKEN_EXPIRES);
        delete_user_meta($user_id, self::META_LEGACY_TOKEN);
    }

    /**
     * Only plain customers: must have the "customer" role and no staff capability.
     */
    private static function is_allowed_customer($user)
    {
        if (!$user instanceof WP_User || !in_array('customer', (array) $user->roles, true)) {
            return false;
        }
        if (is_multisite() && is_super_admin($user->ID)) {
            return false;
        }
        foreach (self::$blocked_caps as $cap) {
            if (user_can($user, $cap)) {
                return false;
            }
        }
        return true;
    }

    private static function hash_token($token)
    {
        return hash_hmac('sha256', $token, wp_salt('auth'));
    }

    private static function max_attempts()
    {
        return (int) apply_filters('dialogpay_customer_login_max_attempts', self::MAX_ATTEMPTS);
    }

    private static function attempts($key)
    {
        return (int) get_transient($key);
    }

    private static function add_attempt($key)
    {
        set_transient($key, self::attempts($key) + 1, self::ATTEMPT_WINDOW);
    }

    /**
     * Client IP from REMOTE_ADDR only. Proxy headers are not trusted because
     * anyone can set them; sites behind a proxy can use the filter.
     */
    private static function get_client_ip()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $ip = filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
        return (string) apply_filters('dialogpay_customer_login_client_ip', $ip);
    }

    private function login_failed_response()
    {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Invalid login details.',
            'data' => null
        ], 401);
    }

    /**
     * Check if a user is currently logged in.
     *
     * @return WP_REST_Response
     */
    public function check_customer_login_status(WP_REST_Request $request)
    {
        $session_token = (string) $request->get_header('session_token');
        $user = self::get_user_by_session_token($session_token);

        if (!$user) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Invalid or expired session token.',
                'data' => null
            ], 401);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => 'User is logged in.',
            'data' => [
                'user' => [
                    'id' => $user->ID,
                    'email' => $user->user_email,
                    'username' => $user->user_login,
                    'display_name' => $user->display_name,
                    'expires_at' => gmdate('c', (int) get_user_meta($user->ID, self::META_TOKEN_EXPIRES, true)),
                ]
            ]
        ], 200);
    }

    public function customer_logout(WP_REST_Request $request)
    {
        $session_token = (string) $request->get_header('session_token');
        $user = self::get_user_by_session_token($session_token);

        if (!$user) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Invalid or expired session token.',
                'data' => null
            ], 401);
        }

        self::clear_session_token($user->ID);

        return new WP_REST_Response([
            'success' => true,
            'message' => 'User logged out successfully.',
            'data' => null
        ], 200);
    }
}

