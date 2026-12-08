<?php
/**
 * Google OAuth Class
 *
 * @package RuxoSEO\API
 * @since 16.1.0
 */

namespace RuxoSEO\API;

use RuxoSEO\Security\Encryption;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Google OAuth class
 *
 * Handles Google OAuth 2.0 authentication
 */
class Google_OAuth
{
    /**
     * OAuth endpoints
     */
    const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    /**
     * Scopes required
     *
     * @var array
     */
    private $scopes = [
        'https://www.googleapis.com/auth/webmasters.readonly',
        'https://www.googleapis.com/auth/webmasters',
        'https://www.googleapis.com/auth/analytics.readonly',
        'https://www.googleapis.com/auth/indexing',
        'https://www.googleapis.com/auth/business.manage'
    ];

    /**
     * Encryption instance
     *
     * @var Encryption
     */
    private $encryption;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->encryption = new Encryption();

        // Handle OAuth callback
        add_action('admin_init', [$this, 'handle_oauth_callback']);
    }

    /**
     * Get authorization URL
     *
     * @return string|false Authorization URL or false if client not configured
     */
    public function get_auth_url()
    {
        $client_id = get_option('ruxoseo_google_client_id');

        if (empty($client_id)) {
            return false;
        }

        $redirect_uri = $this->get_redirect_uri();
        $state = $this->generate_state();

        $params = [
            'client_id' => $client_id,
            'redirect_uri' => $redirect_uri,
            'response_type' => 'code',
            'scope' => implode(' ', $this->scopes),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state
        ];

        return self::AUTH_URL . '?' . http_build_query($params);
    }

    /**
     * Handle OAuth callback
     *
     * @return void
     */
    public function handle_oauth_callback()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!isset($_GET['code']) || !isset($_GET['state'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $code = sanitize_text_field(wp_unslash($_GET['code']));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $state = sanitize_text_field(wp_unslash($_GET['state']));

        // Verify state
        if (!$this->verify_state($state)) {
            wp_die('Invalid state parameter', 'OAuth Error');
        }

        // Exchange code for tokens
        $tokens = $this->exchange_code($code);

        if ($tokens) {
            // Save tokens
            $this->save_tokens($tokens);

            // Redirect to settings page
            wp_safe_redirect(admin_url('admin.php?page=ruxoseo-settings&oauth=success'));
            exit;
        } else {
            wp_safe_redirect(admin_url('admin.php?page=ruxoseo-settings&oauth=error'));
            exit;
        }
    }

    /**
     * Exchange authorization code for tokens
     *
     * @param string $code Authorization code
     * @return array|false Tokens or false on failure
     */
    private function exchange_code($code)
    {
        $client_id = get_option('ruxoseo_google_client_id');
        $client_secret = $this->encryption->decrypt(get_option('ruxoseo_google_client_secret'));

        if (empty($client_id) || empty($client_secret)) {
            return false;
        }

        $response = wp_remote_post(self::TOKEN_URL, [
            'timeout' => 15,
            'body' => [
                'code' => $code,
                'client_id' => $client_id,
                'client_secret' => $client_secret,
                'redirect_uri' => $this->get_redirect_uri(),
                'grant_type' => 'authorization_code'
            ]
        ]);

        if (is_wp_error($response)) {
            // error_log('Ruxo SEO: OAuth token exchange failed - ' . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['access_token'])) {
            return $body;
        }

        return false;
    }

    /**
     * Refresh access token
     *
     * @return string|false New access token or false
     */
    public function refresh_token()
    {
        $refresh_token = $this->encryption->decrypt(get_option('ruxoseo_google_refresh_token'));
        $client_id = get_option('ruxoseo_google_client_id');
        $client_secret = $this->encryption->decrypt(get_option('ruxoseo_google_client_secret'));

        if (empty($refresh_token) || empty($client_id) || empty($client_secret)) {
            return false;
        }

        $response = wp_remote_post(self::TOKEN_URL, [
            'timeout' => 15,
            'body' => [
                'refresh_token' => $refresh_token,
                'client_id' => $client_id,
                'client_secret' => $client_secret,
                'grant_type' => 'refresh_token'
            ]
        ]);

        if (is_wp_error($response)) {
            // error_log('Ruxo SEO: Token refresh failed - ' . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $code = wp_remote_retrieve_response_code($response);

        if (isset($body['access_token'])) {
            // Update access token
            update_option('ruxoseo_google_access_token', $this->encryption->encrypt($body['access_token']));
            update_option('ruxoseo_google_token_expires', time() + $body['expires_in']);

            return $body['access_token'];
        }

        // If Google explicitly says 'invalid_grant' or returns a 400/401 auth error, clear local tokens so user can reconnect
        if ($code === 400 || $code === 401 || (isset($body['error']) && $body['error'] === 'invalid_grant')) {
            delete_option('ruxoseo_google_access_token');
            delete_option('ruxoseo_google_refresh_token');
            delete_option('ruxoseo_google_token_expires');
            delete_option('ruxoseo_gsc_property');
        }

        return false;
    }

    /**
     * Get valid access token
     *
     * @return string|false Access token or false
     */
    public function get_access_token()
    {
        $access_token = $this->encryption->decrypt(get_option('ruxoseo_google_access_token'));
        $expires = get_option('ruxoseo_google_token_expires', 0);

        // Check if token is expired (with 5 minute buffer)
        if (time() >= ($expires - 300)) {
            // Try to refresh
            $access_token = $this->refresh_token();
        }

        return $access_token;
    }

    /**
     * Revoke access
     *
     * @return bool Success
     */
    public function revoke_access()
    {
        $access_token = $this->get_access_token();

        if ($access_token) {
            wp_remote_post(self::REVOKE_URL, [
                'timeout' => 15,
                'body' => [
                    'token' => $access_token
                ]
            ]);
        }

        // ALWAYS clear stored tokens to prevent lockout
        delete_option('ruxoseo_google_access_token');
        delete_option('ruxoseo_google_refresh_token');
        delete_option('ruxoseo_google_token_expires');
        delete_option('ruxoseo_gsc_property');
        delete_transient('ruxoseo_gsc_detect_attempted');

        return true;
    }

    /**
     * Check if authenticated
     *
     * @return bool Authenticated
     */
    public function is_authenticated()
    {
        $refresh_token = get_option('ruxoseo_google_refresh_token');
        return !empty($refresh_token);
    }

    /**
     * Save tokens
     *
     * @param array $tokens Tokens from OAuth
     * @return void
     */
    private function save_tokens($tokens)
    {
        if (isset($tokens['access_token'])) {
            update_option('ruxoseo_google_access_token', $this->encryption->encrypt($tokens['access_token']));
        }

        if (isset($tokens['refresh_token'])) {
            update_option('ruxoseo_google_refresh_token', $this->encryption->encrypt($tokens['refresh_token']));
        }

        if (isset($tokens['expires_in'])) {
            update_option('ruxoseo_google_token_expires', time() + $tokens['expires_in']);
        }

        delete_transient('ruxoseo_gsc_detect_attempted');
    }

    /**
     * Generate state parameter
     *
     * @return string State
     */
    private function generate_state()
    {
        $state = bin2hex(random_bytes(16));
        set_transient('ruxoseo_oauth_state', $state, 600); // 10 minutes
        return $state;
    }

    /**
     * Verify state parameter
     *
     * @param string $state State to verify
     * @return bool Valid
     */
    private function verify_state($state)
    {
        $saved_state = get_transient('ruxoseo_oauth_state');
        delete_transient('ruxoseo_oauth_state');

        return $saved_state === $state;
    }

    /**
     * Get redirect URI
     *
     * @return string Redirect URI
     */
    private function get_redirect_uri()
    {
        return admin_url('admin.php?page=ruxoseo-settings');
    }
}
