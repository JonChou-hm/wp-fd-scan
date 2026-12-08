<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * API authentication (P8).
 *
 * Two token types, both HMAC-signed with the site's secret key:
 * - access token:  1 hour. Sent as "Authorization: Bearer <token>" on every API call.
 * - refresh token: 30 days. Used only on POST /token/refresh to get a new access token.
 *
 * Every token carries the current "token generation". The "Revoke all tokens" button
 * in the settings increases the generation, which instantly invalidates every token
 * issued before. Regenerating the secret key also invalidates every token.
 */
class Dialogpay_API_Auth
{
    const ACCESS_TTL = HOUR_IN_SECONDS;
    const REFRESH_TTL = 30 * DAY_IN_SECONDS;
    const GENERATION_OPTION = 'dialogpay_token_generation';

    private $secret_key;

    public function __construct()
    {
        // C-1: Default to empty string — 'default-secret-key' is treated as
        // unconfigured so that a missing option never grants API access.
        $this->secret_key = get_option('dialogpay_auth_secret_key', '');
    }

    /**
     * POST /authenticate — exchange the secret key (request body only) for tokens.
     */
    public function authenticate_user(WP_REST_Request $request)
    {
        if (!self::is_configured($this->secret_key)) {
            return $this->not_configured();
        }

        // C-3: Read only from the request body — never from URL query params.
        $body_params  = $request->get_body_params();
        $json_params  = $request->get_json_params() ?: [];
        $provided_key = $body_params['secret_key'] ?? $json_params['secret_key'] ?? null;

        if (!is_string($provided_key) || $provided_key === '') {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'secret_key is required in the request body.',
                'data'    => null,
            ], 400);
        }

        // P8: constant-time comparison.
        if (!hash_equals($this->secret_key, $provided_key)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Authentication failed. Invalid secret key.',
                'data'    => null
            ], 401);
        }

        return $this->token_response();
    }

    /**
     * POST /token/refresh — exchange a valid refresh token for a new access token
     * (and a new refresh token).
     */
    public function refresh_token(WP_REST_Request $request)
    {
        if (!self::is_configured($this->secret_key)) {
            return $this->not_configured();
        }

        $json_params = $request->get_json_params() ?: [];
        $body_params = $request->get_body_params();
        $refresh     = $json_params['refresh_token'] ?? $body_params['refresh_token'] ?? '';

        if (!is_string($refresh) || self::decode_token($refresh, 'refresh', $this->secret_key) === null) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Invalid, expired or revoked refresh token.',
                'data'    => null,
            ], 401);
        }

        return $this->token_response();
    }

    /**
     * permission_callback for every protected route: requires a valid access token.
     */
    public function verify_token(WP_REST_Request $request)
    {
        // C-1: Reject requests when the API key has never been configured.
        if (!self::is_configured($this->secret_key)) {
            return new WP_Error(
                'rest_forbidden',
                'API not configured. Please generate a secret key in the DialogPay settings.',
                ['status' => 503]
            );
        }

        $header = isset($_SERVER['HTTP_AUTHORIZATION'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_AUTHORIZATION']))
            : (string) $request->get_header('authorization');

        if (!$header || !preg_match('/Bearer\s+(\S+)$/i', $header, $matches)) {
            return new WP_Error('rest_forbidden', __('Token is missing or malformed.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), ['status' => 401]);
        }

        if (self::decode_token($matches[1], 'access', $this->secret_key) === null) {
            return new WP_Error('rest_forbidden', __('Invalid, expired or revoked token.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), ['status' => 401]);
        }

        return true;
    }

    /* ------------------------------------------------------------------ */

    /**
     * Create a signed token of the given type ('access' or 'refresh').
     */
    public static function issue_token($type, $secret_key)
    {
        $ttl = $type === 'refresh' ? self::REFRESH_TTL : self::ACCESS_TTL;
        $payload = wp_json_encode([
            'typ' => $type,
            'gen' => self::current_generation(),
            'iat' => time(),
            'exp' => time() + $ttl,
            'jti' => bin2hex(random_bytes(8)),
        ]);
        return base64_encode(wp_json_encode([
            'payload'   => $payload,
            'signature' => hash_hmac('sha256', $payload, $secret_key),
        ]));
    }

    /**
     * Validate a token. Returns its payload, or null when invalid, expired,
     * revoked or of the wrong type. Old tokens (no type/generation) are refused.
     */
    public static function decode_token($token, $expected_type, $secret_key)
    {
        if (!self::is_configured($secret_key) || !is_string($token) || $token === '' || strlen($token) > 2048) {
            return null;
        }
        $outer = json_decode((string) base64_decode($token, true), true);
        if (!is_array($outer) || !isset($outer['payload'], $outer['signature']) || !is_string($outer['payload']) || !is_string($outer['signature'])) {
            return null;
        }
        if (!hash_equals(hash_hmac('sha256', $outer['payload'], $secret_key), $outer['signature'])) {
            return null;
        }
        $p = json_decode($outer['payload'], true);
        if (!is_array($p) || ($p['typ'] ?? '') !== $expected_type) {
            return null;
        }
        $max_ttl = $expected_type === 'refresh' ? self::REFRESH_TTL : self::ACCESS_TTL;
        $exp = (int) ($p['exp'] ?? 0);
        if ($exp < time() || $exp > time() + $max_ttl + 60) {
            return null;
        }
        if ((int) ($p['gen'] ?? -1) !== self::current_generation()) {
            return null;
        }
        return $p;
    }

    public static function current_generation()
    {
        return (int) get_option(self::GENERATION_OPTION, 1);
    }

    /**
     * Invalidate every token issued so far ("Revoke all tokens").
     */
    public static function revoke_all_tokens()
    {
        update_option(self::GENERATION_OPTION, self::current_generation() + 1, false);
    }

    private static function is_configured($secret_key)
    {
        return is_string($secret_key) && $secret_key !== '' && $secret_key !== 'default-secret-key';
    }

    private function token_response()
    {
        return new WP_REST_Response([
            'success' => true,
            'message' => 'Authentication successful.',
            'data'    => [
                'token'              => self::issue_token('access', $this->secret_key), // access token (same key name as before)
                'expires_in'         => self::ACCESS_TTL,
                'refresh_token'      => self::issue_token('refresh', $this->secret_key),
                'refresh_expires_in' => self::REFRESH_TTL,
            ]
        ], 200);
    }

    private function not_configured()
    {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'API not configured. Please generate a secret key in the DialogPay settings.',
            'data'    => null,
        ], 503);
    }
}
