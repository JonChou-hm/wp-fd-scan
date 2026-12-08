<?php

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_MCP_Server
{
    private static $instance = null;
    const NAMESPACE_V1 = 'dominopost/v1';
    const ROUTE = '/mcp';
    const PROTOCOL_VERSION = '2024-11-05';

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct()
    {
        add_action('rest_api_init', array($this, 'register_routes'));
        add_filter('rest_allowed_cors_headers', array($this, 'filter_cors_headers'));
        add_action('init', array($this, 'handle_well_known_fallback'), 1);
        add_filter('login_redirect', array($this, 'preserve_oauth_login_redirect'), 999, 3);
    }

    /**
     * Get the public MCP endpoint URL
     */
    public static function get_endpoint_url()
    {
        return rest_url(self::NAMESPACE_V1 . self::ROUTE);
    }

    /**
     * Register MCP REST API routes
     */
    public function register_routes()
    {
        $handlers = array(
            array(
                'methods'             => 'POST',
                'callback'            => array($this, 'handle_post'),
                'permission_callback' => '__return_true', // Handled inside via MCP auth
            ),
            array(
                'methods'             => 'GET',
                'callback'            => array($this, 'handle_get'),
                'permission_callback' => '__return_true',
            ),
            array(
                'methods'             => 'OPTIONS',
                'callback'            => array($this, 'handle_options'),
                'permission_callback' => '__return_true',
            ),
            array(
                'methods'             => 'DELETE',
                'callback'            => array($this, 'handle_delete'),
                'permission_callback' => '__return_true',
            ),
        );

        register_rest_route(self::NAMESPACE_V1, self::ROUTE, $handlers);

        // OAuth 2.1 Discovery & Endpoints for ChatGPT / Remote MCP Web Clients
        $discovery_routes = array(
            self::ROUTE . '/.well-known/oauth-authorization-server',
            '/.well-known/oauth-authorization-server',
            self::ROUTE . '/.well-known/oauth-protected-resource',
            '/.well-known/oauth-protected-resource',
            self::ROUTE . '/.well-known/openid-configuration',
        );

        foreach ($discovery_routes as $d_route) {
            register_rest_route(self::NAMESPACE_V1, $d_route, array(
                'methods'             => array('GET', 'OPTIONS'),
                'callback'            => (strpos($d_route, 'protected-resource') !== false) 
                    ? array($this, 'handle_oauth_protected_resource_metadata') 
                    : array($this, 'handle_oauth_authorization_server_metadata'),
                'permission_callback' => '__return_true',
            ));
        }

        // OAuth Client Registration
        register_rest_route(self::NAMESPACE_V1, self::ROUTE . '/oauth/register', array(
            'methods'             => array('POST', 'OPTIONS'),
            'callback'            => array($this, 'handle_oauth_register'),
            'permission_callback' => '__return_true',
        ));

        // OAuth Authorize (Consent screen & redirect back to Claude / ChatGPT)
        register_rest_route(self::NAMESPACE_V1, self::ROUTE . '/oauth/authorize', array(
            'methods'             => array('GET', 'POST', 'OPTIONS'),
            'callback'            => array($this, 'handle_oauth_authorize'),
            'permission_callback' => '__return_true',
        ));

        // OAuth Token Exchange
        register_rest_route(self::NAMESPACE_V1, self::ROUTE . '/oauth/token', array(
            'methods'             => array('POST', 'OPTIONS'),
            'callback'            => array($this, 'handle_oauth_token'),
            'permission_callback' => '__return_true',
        ));
    }

    /**
     * Filter CORS headers to allow MCP standard headers
     */
    public function filter_cors_headers($headers)
    {
        if (!is_array($headers)) {
            $headers = array();
        }

        $mcp_headers = array(
            'authorization',
            'content-type',
            'mcp-session-id',
            'last-event-id',
            'mcp-protocol-version',
            'mcp-method',
            'mcp-name',
        );

        foreach ($mcp_headers as $h) {
            if (!in_array($h, array_map('strtolower', $headers), true)) {
                $headers[] = $h;
            }
        }

        return $headers;
    }

    /**
     * Handle OPTIONS preflight requests
     */
    public function handle_options(\WP_REST_Request $request)
    {
        $response = new \WP_REST_Response(null, 204);
        $response->header('Access-Control-Allow-Origin', '*');
        $response->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS, DELETE');
        $response->header('Access-Control-Allow-Headers', 'Authorization, Content-Type, Mcp-Session-Id, Last-Event-ID, MCP-Protocol-Version, Mcp-Method, Mcp-Name');
        $response->header('Access-Control-Max-Age', '86400');
        return $response;
    }

    /**
     * Match .well-known requests specifically targeting DominoPost's MCP server so other
     * plugins (e.g. WordPress MCP Adapter) and site-root discovery routes are never hijacked.
     *
     * @param string $raw_uri Request URI.
     * @return string|null 'protected-resource', 'authorization-server', or null.
     */
    public function match_well_known_request($raw_uri)
    {
        $raw_uri = (string) $raw_uri;
        if (false === strpos($raw_uri, '.well-known/')) {
            return null;
        }

        $path = wp_parse_url($raw_uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }

        $home_path = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        if ($home_path !== '' && preg_match('#^/' . preg_quote($home_path, '#') . '(/|$)#', $path)) {
            $path = substr($path, strlen('/' . $home_path));
            if ($path === '' || $path === false) {
                $path = '/';
            }
        }

        if (0 === strpos($path, '/index.php/')) {
            $path = substr($path, strlen('/index.php'));
        }
        $path = '/' . trim($path, '/');

        $rest_prefix = function_exists('rest_get_url_prefix') ? trim((string) rest_get_url_prefix(), '/') : 'wp-json';
        if ($rest_prefix === '') {
            $rest_prefix = 'wp-json';
        }
        $resource_path  = '/' . $rest_prefix . '/' . self::NAMESPACE_V1 . self::ROUTE;
        $namespace_path = '/' . $rest_prefix . '/' . self::NAMESPACE_V1;

        $protected_paths = array(
            '/.well-known/oauth-protected-resource' . $resource_path,
            '/.well-known/oauth-protected-resource' . $namespace_path,
            $resource_path . '/.well-known/oauth-protected-resource',
            $namespace_path . '/.well-known/oauth-protected-resource',
        );
        if (in_array($path, $protected_paths, true)) {
            return 'protected-resource';
        }

        $auth_server_paths = array(
            '/.well-known/oauth-authorization-server' . $resource_path,
            '/.well-known/oauth-authorization-server' . $namespace_path,
            '/.well-known/openid-configuration' . $resource_path,
            '/.well-known/openid-configuration' . $namespace_path,
            $resource_path . '/.well-known/oauth-authorization-server',
            $namespace_path . '/.well-known/oauth-authorization-server',
            $resource_path . '/.well-known/openid-configuration',
            $namespace_path . '/.well-known/openid-configuration',
        );
        if (in_array($path, $auth_server_paths, true)) {
            return 'authorization-server';
        }

        return null;
    }

    /**
     * Intercept DominoPost-scoped .well-known requests early in WordPress lifecycle.
     */
    public function handle_well_known_fallback()
    {
        if (!DominoPost_MCP_Auth::is_enabled()) {
            return;
        }

        $uri      = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $doc_type = $this->match_well_known_request($uri);
        if ($doc_type === null) {
            return;
        }

        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';

        // Preflight OPTIONS
        if ($method === 'OPTIONS') {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Authorization, Content-Type, Mcp-Session-Id, Last-Event-ID, MCP-Protocol-Version');
            header('Access-Control-Max-Age: 86400');
            status_header(204);
            exit;
        }

        if ($doc_type === 'protected-resource') {
            header('Content-Type: application/json; charset=utf-8');
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, OPTIONS');
            header('Access-Control-Allow-Headers: Authorization, Content-Type');
            echo wp_json_encode($this->get_oauth_protected_resource_metadata_array());
            exit;
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
        echo wp_json_encode($this->get_oauth_authorization_server_metadata_array());
        exit;
    }

    /**
     * Helper to get OAuth Authorization Server Metadata array
     */
    public function get_oauth_authorization_server_metadata_array()
    {
        $endpoint = rest_url(self::NAMESPACE_V1 . self::ROUTE);

        return array(
            'issuer'                                         => $endpoint,
            'authorization_endpoint'                         => $endpoint . '/oauth/authorize',
            'token_endpoint'                                 => $endpoint . '/oauth/token',
            'registration_endpoint'                          => $endpoint . '/oauth/register',
            'response_types_supported'                       => array('code'),
            'response_modes_supported'                       => array('query'),
            'grant_types_supported'                          => array('authorization_code'),
            'code_challenge_methods_supported'               => array('S256'),
            'token_endpoint_auth_methods_supported'          => array('none', 'client_secret_post', 'client_secret_basic'),
            'registration_endpoint_auth_methods_supported'    => array('none'),
            'client_id_metadata_document_supported'          => true,
            'scopes_supported'                               => array('read', 'write', 'mcp'),
            'authorization_response_iss_parameter_supported' => true,
            'service_documentation'                          => home_url(),
            'op_policy_uri'                                  => home_url(),
            'op_tos_uri'                                     => home_url(),
        );
    }

    /**
     * Helper to get OAuth Protected Resource Metadata array
     */
    public function get_oauth_protected_resource_metadata_array()
    {
        $endpoint = rest_url(self::NAMESPACE_V1 . self::ROUTE);

        return array(
            'resource'                 => $endpoint,
            'authorization_servers'    => array($endpoint),
            'bearer_methods_supported' => array('header'),
            'scopes_supported'         => array('read', 'write', 'mcp'),
        );
    }

    /**
     * Handle OAuth 2.1 Authorization Server Metadata for ChatGPT / Remote MCP
     */
    public function handle_oauth_authorization_server_metadata(\WP_REST_Request $request)
    {
        $metadata = $this->get_oauth_authorization_server_metadata_array();
        $response = new \WP_REST_Response($metadata, 200);
        $response->header('Access-Control-Allow-Origin', '*');
        $response->header('Access-Control-Allow-Methods', 'GET, OPTIONS');
        $response->header('Access-Control-Allow-Headers', 'Authorization, Content-Type');
        return $response;
    }

    /**
     * Handle OAuth 2.1 Protected Resource Metadata
     */
    public function handle_oauth_protected_resource_metadata(\WP_REST_Request $request)
    {
        $metadata = $this->get_oauth_protected_resource_metadata_array();
        $response = new \WP_REST_Response($metadata, 200);
        $response->header('Access-Control-Allow-Origin', '*');
        $response->header('Access-Control-Allow-Methods', 'GET, OPTIONS');
        $response->header('Access-Control-Allow-Headers', 'Authorization, Content-Type');
        return $response;
    }

    /**
     * Handle Dynamic Client Registration
     */
    public function handle_oauth_register(\WP_REST_Request $request)
    {
        $params        = $request->get_json_params() ?: array();
        $redirect_uris = !empty($params['redirect_uris']) ? (array)$params['redirect_uris'] : array();
        $client_name   = !empty($params['client_name']) ? sanitize_text_field($params['client_name']) : 'ChatGPT';

        $client_id = 'dp_client_' . wp_generate_password(16, false);
        $response_data = array(
            'client_id'                  => $client_id,
            'client_id_issued_at'        => time(),
            'client_name'                => $client_name,
            'redirect_uris'              => $redirect_uris,
            'token_endpoint_auth_method' => 'none',
            'grant_types'                => array('authorization_code', 'refresh_token'),
            'response_types'             => array('code'),
        );

        $response = new \WP_REST_Response($response_data, 201);
        $response->header('Access-Control-Allow-Origin', '*');
        $response->header('Access-Control-Allow-Methods', 'POST, OPTIONS');
        $response->header('Access-Control-Allow-Headers', 'Authorization, Content-Type');
        return $response;
    }

    /**
     * Preserve OAuth authorize redirect_to after wp-login.php authentication so host plugins
     * cannot hijack the user back to /wp-admin/plugins.php or /wp-admin/.
     */
    public function preserve_oauth_login_redirect($redirect_to, $requested_redirect_to, $user)
    {
        if (
            !empty($requested_redirect_to) &&
            is_string($requested_redirect_to) &&
            strpos($requested_redirect_to, self::NAMESPACE_V1 . self::ROUTE . '/oauth/authorize') !== false
        ) {
            $req_host  = wp_parse_url($requested_redirect_to, PHP_URL_HOST);
            $home_host = wp_parse_url(home_url(), PHP_URL_HOST);
            if (!empty($req_host) && !empty($home_host) && strcasecmp((string) $req_host, (string) $home_host) === 0) {
                return $requested_redirect_to;
            }
        }
        return $redirect_to;
    }

    /**
     * Restore WordPress logged-in user from browser cookies inside REST OAuth callbacks.
     * WordPress core rest_cookie_check_errors() resets current_user to 0 when no _wpnonce
     * query param is sent on /wp-json/ requests, which would otherwise force an infinite login
     * loop or redirect already-logged-in admins back through wp-login.php -> plugins.php.
     */
    public function resolve_logged_in_oauth_user()
    {
        if (is_user_logged_in()) {
            return get_current_user_id();
        }

        if (function_exists('wp_validate_auth_cookie')) {
            $schemes = array('logged_in', '', 'secure_auth');
            foreach ($schemes as $scheme) {
                $cookie_user_id = wp_validate_auth_cookie('', $scheme);
                if ($cookie_user_id && $cookie_user_id > 0) {
                    if (function_exists('wp_set_current_user')) {
                        wp_set_current_user($cookie_user_id);
                    }
                    return (int) $cookie_user_id;
                }
            }
        }

        return 0;
    }

    /**
     * Validate OAuth redirect_uri (supports standard HTTPS web callbacks + RFC 8252 loopback URLs).
     */
    public function is_valid_oauth_redirect_uri($redirect_uri)
    {
        if (empty($redirect_uri) || !is_string($redirect_uri)) {
            return false;
        }

        if (function_exists('wp_http_validate_url') && wp_http_validate_url($redirect_uri)) {
            return true;
        }

        $parsed = wp_parse_url($redirect_uri);
        if (!is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }

        $scheme = strtolower($parsed['scheme']);
        $host   = strtolower($parsed['host']);
        if ($scheme === 'https') {
            return true;
        }
        if ($scheme === 'http' && in_array($host, array('localhost', '127.0.0.1', '[::1]'), true)) {
            return true;
        }

        return false;
    }

    /**
     * Issue a single-use OAuth authorization code and build the final callback URL.
     */
    public function build_oauth_code_redirect($user_id, $params)
    {
        $redirect_uri          = isset($params['redirect_uri']) ? $params['redirect_uri'] : '';
        $state                 = isset($params['state']) ? $params['state'] : '';
        $code_challenge        = isset($params['code_challenge']) ? $params['code_challenge'] : '';
        $code_challenge_method = !empty($params['code_challenge_method']) ? $params['code_challenge_method'] : 'S256';
        $client_id             = isset($params['client_id']) ? $params['client_id'] : '';
        $scope                 = !empty($params['scope']) ? $params['scope'] : 'read write mcp';

        $auth_code = 'dp_code_' . wp_generate_password(40, false);
        set_transient('dp_oauth_code_' . $auth_code, array(
            'created_at'            => time(),
            'user_id'               => (int) $user_id,
            'client_id'             => !empty($client_id) ? sanitize_text_field($client_id) : '',
            'redirect_uri'          => esc_url_raw($redirect_uri),
            'code_challenge'        => !empty($code_challenge) ? sanitize_text_field($code_challenge) : '',
            'code_challenge_method' => sanitize_text_field($code_challenge_method),
            'scope'                 => sanitize_text_field($scope),
        ), 300);

        $args = array(
            'code' => $auth_code,
            'iss'  => rest_url(self::NAMESPACE_V1 . self::ROUTE),
        );
        if (!empty($state)) {
            $args['state'] = $state;
        }

        return add_query_arg($args, $redirect_uri);
    }

    /**
     * Handle OAuth Authorization Redirect & 1-Click Consent Screen
     */
    public function handle_oauth_authorize(\WP_REST_Request $request)
    {
        $redirect_uri          = $request->get_param('redirect_uri');
        $state                 = $request->get_param('state');
        $code_challenge        = $request->get_param('code_challenge');
        $code_challenge_method = $request->get_param('code_challenge_method') ?: 'S256';
        $client_id             = $request->get_param('client_id');
        $scope                 = $request->get_param('scope') ?: 'read write mcp';

        if (!$this->is_valid_oauth_redirect_uri($redirect_uri)) {
            return new \WP_REST_Response(array('error' => 'invalid_request', 'error_description' => 'Missing or invalid redirect_uri.'), 400);
        }

        // Restore authenticated user from WordPress cookies (bypasses REST missing-_wpnonce wipe)
        $user_id = $this->resolve_logged_in_oauth_user();

        if (!$user_id) {
            $query_params = function_exists('wp_unslash') ? wp_unslash($request->get_query_params()) : $request->get_query_params();
            unset($query_params['rest_route']);
            $current_authorize_url = add_query_arg($query_params, rest_url(self::NAMESPACE_V1 . self::ROUTE . '/oauth/authorize'));
            wp_redirect(wp_login_url($current_authorize_url));
            exit;
        }

        if (!current_user_can('manage_options')) {
            $error_args = array(
                'error'             => 'access_denied',
                'error_description' => 'Only administrators can authorize MCP integrations.',
            );
            if (!empty($state)) {
                $error_args['state'] = $state;
            }
            wp_redirect(add_query_arg($error_args, $redirect_uri));
            exit;
        }

        $method   = strtoupper($request->get_method());
        $decision = $request->get_param('dp_oauth_decision');
        $nonce    = $request->get_param('dp_oauth_consent_nonce');

        if ($method === 'POST' && !empty($decision)) {
            if ($decision === 'deny') {
                $error_args = array('error' => 'access_denied', 'error_description' => 'User denied access.');
                if (!empty($state)) {
                    $error_args['state'] = $state;
                }
                wp_redirect(add_query_arg($error_args, $redirect_uri));
                exit;
            }

            if ($decision === 'approve' && wp_verify_nonce($nonce, 'dp_mcp_oauth_consent')) {
                $target_url = $this->build_oauth_code_redirect($user_id, array(
                    'redirect_uri'          => $redirect_uri,
                    'state'                 => $state,
                    'code_challenge'        => $code_challenge,
                    'code_challenge_method' => $code_challenge_method,
                    'client_id'             => $client_id,
                    'scope'                 => $scope,
                ));
                wp_redirect($target_url);
                exit;
            }
        }

        // Render clean 1-click consent confirmation screen
        $parsed_cb    = wp_parse_url($redirect_uri);
        $client_host  = !empty($parsed_cb['host']) ? $parsed_cb['host'] : 'MCP Client';
        $current_user = get_userdata($user_id);
        $user_label   = $current_user ? $current_user->user_login : 'Administrator';
        $site_name    = get_bloginfo('name') ?: wp_parse_url(home_url(), PHP_URL_HOST);
        $action_url   = rest_url(self::NAMESPACE_V1 . self::ROUTE . '/oauth/authorize');
        $consent_nonce = wp_create_nonce('dp_mcp_oauth_consent');

        status_header(200);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: DENY');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Authorize DominoPost MCP</title><style>'
            . '*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#0f172a}'
            . '.card{width:100%;max-width:440px;background:#fff;border-radius:20px;box-shadow:0 24px 48px -12px rgba(15,23,42,.18);overflow:hidden;border:1px solid #e2e8f0}'
            . '.hdr{background:linear-gradient(135deg,#2b1872 0%,#4f46e5 55%,#7c3aed 100%);padding:24px;color:#fff}'
            . '.badge{display:inline-block;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.28);border-radius:999px;padding:3px 10px;font-size:11px;font-weight:700;letter-spacing:.4px;margin-bottom:10px}'
            . '.hdr h1{margin:0 0 6px;font-size:20px;font-weight:800}.hdr p{margin:0;font-size:13px;color:rgba(255,255,255,.85);line-height:1.45}'
            . '.body{padding:24px}.box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;margin-bottom:18px;font-size:13px;line-height:1.5}'
            . '.row{display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-bottom:1px solid #e2e8f0}.row:last-child{border-bottom:none}.lbl{color:#64748b;font-weight:600}.val{font-weight:700;color:#0f172a;text-align:right;word-break:break-all}'
            . '.actions{display:flex;gap:10px}.btn{flex:1;height:42px;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;border:none;transition:all .16s ease}'
            . '.btn-approve{background:linear-gradient(135deg,#6d28d9 0%,#4f46e5 100%);color:#fff;box-shadow:0 4px 14px rgba(79,70,229,.3)}.btn-approve:hover{filter:brightness(1.06)}'
            . '.btn-deny{background:#fff;border:1px solid #cbd5e1;color:#475569;flex:0 0 110px}.btn-deny:hover{background:#f1f5f9}'
            . '</style></head><body><div class="card">'
            . '<div class="hdr"><span class="badge">DominoPost MCP Connector</span><h1>Authorize AI Connection</h1><p>Allow <strong>' . esc_html($client_host) . '</strong> to connect to <strong>' . esc_html($site_name) . '</strong> via Model Context Protocol.</p></div>'
            . '<div class="body"><div class="box">'
            . '<div class="row"><span class="lbl">Signed-in Admin</span><span class="val">' . esc_html($user_label) . '</span></div>'
            . '<div class="row"><span class="lbl">Client Callback</span><span class="val">' . esc_html($client_host) . '</span></div>'
            . '<div class="row"><span class="lbl">Requested Scope</span><span class="val">' . esc_html($scope) . '</span></div>'
            . '</div>'
            . '<form method="POST" action="' . esc_url($action_url) . '">'
            . '<input type="hidden" name="redirect_uri" value="' . esc_attr($redirect_uri) . '">'
            . '<input type="hidden" name="state" value="' . esc_attr((string) $state) . '">'
            . '<input type="hidden" name="code_challenge" value="' . esc_attr((string) $code_challenge) . '">'
            . '<input type="hidden" name="code_challenge_method" value="' . esc_attr((string) $code_challenge_method) . '">'
            . '<input type="hidden" name="client_id" value="' . esc_attr((string) $client_id) . '">'
            . '<input type="hidden" name="scope" value="' . esc_attr((string) $scope) . '">'
            . '<input type="hidden" name="dp_oauth_consent_nonce" value="' . esc_attr($consent_nonce) . '">'
            . '<div class="actions">'
            . '<button type="submit" name="dp_oauth_decision" value="deny" class="btn btn-deny">Cancel</button>'
            . '<button type="submit" name="dp_oauth_decision" value="approve" class="btn btn-approve">Approve &amp; Connect &rarr;</button>'
            . '</div></form></div></div></body></html>';
        exit;
    }

    /**
     * Handle OAuth Token Exchange
     */
    public function handle_oauth_token(\WP_REST_Request $request)
    {
        // 1. Validate grant_type (RFC 6749)
        $grant_type = $request->get_param('grant_type');
        if ($grant_type !== 'authorization_code') {
            return new \WP_REST_Response(array(
                'error'             => 'unsupported_grant_type',
                'error_description' => 'Only authorization_code grant type is supported.',
            ), 400);
        }

        // 2. Authorization code is required
        $code = $request->get_param('code');
        if (empty($code) || !is_string($code)) {
            return new \WP_REST_Response(array(
                'error'             => 'invalid_request',
                'error_description' => 'Missing or invalid authorization code.',
            ), 400);
        }

        // 3. Retrieve and immediately consume the authorization code transient (single-use)
        $transient_key = 'dp_oauth_code_' . sanitize_text_field($code);
        $auth_data     = get_transient($transient_key);
        delete_transient($transient_key);

        if (empty($auth_data) || !is_array($auth_data)) {
            return new \WP_REST_Response(array(
                'error'             => 'invalid_grant',
                'error_description' => 'Invalid, expired, or previously consumed authorization code.',
            ), 400);
        }

        // 4. Validate redirect_uri matches authorization request
        $redirect_uri = $request->get_param('redirect_uri');
        if (!empty($auth_data['redirect_uri']) && !empty($redirect_uri)) {
            if (esc_url_raw($redirect_uri) !== esc_url_raw($auth_data['redirect_uri'])) {
                return new \WP_REST_Response(array(
                    'error'             => 'invalid_grant',
                    'error_description' => 'Redirect URI does not match authorization request.',
                ), 400);
            }
        }

        // 5. Validate client_id if present in authorization
        $client_id = $request->get_param('client_id');
        if (!empty($auth_data['client_id']) && !empty($client_id)) {
            if (sanitize_text_field($client_id) !== $auth_data['client_id']) {
                return new \WP_REST_Response(array(
                    'error'             => 'invalid_grant',
                    'error_description' => 'Client ID mismatch.',
                ), 400);
            }
        }

        // 6. Validate PKCE code_verifier (RFC 7636)
        if (!empty($auth_data['code_challenge'])) {
            $code_verifier = $request->get_param('code_verifier');
            if (empty($code_verifier) || !is_string($code_verifier)) {
                return new \WP_REST_Response(array(
                    'error'             => 'invalid_request',
                    'error_description' => 'PKCE code_verifier is required.',
                ), 400);
            }

            $method = !empty($auth_data['code_challenge_method']) ? strtoupper($auth_data['code_challenge_method']) : 'S256';
            if ($method === 'S256') {
                $computed = rtrim(strtr(base64_encode(hash('sha256', $code_verifier, true)), '+/', '-_'), '=');
            } else {
                $computed = $code_verifier; // plain
            }

            if (!hash_equals($auth_data['code_challenge'], $computed)) {
                return new \WP_REST_Response(array(
                    'error'             => 'invalid_grant',
                    'error_description' => 'PKCE verification failed.',
                ), 400);
            }
        }

        // 7. Validate authorizing user still has manage_options capability
        $user_id = isset($auth_data['user_id']) ? (int) $auth_data['user_id'] : 0;
        if (!$user_id || !user_can($user_id, 'manage_options')) {
            return new \WP_REST_Response(array(
                'error'             => 'invalid_grant',
                'error_description' => 'Authorizing user is invalid or lacks required permissions.',
            ), 400);
        }

        // 8. Generate a dedicated token bound to the verified user
        $client_label = !empty($auth_data['client_id']) ? $auth_data['client_id'] : 'OAuth';
        $new_token    = DominoPost_MCP_Auth::generate_token('MCP ' . $client_label . ' (' . date('Y-m-d') . ')', $user_id, 'read_write');
        if (empty($new_token) || empty($new_token['full_token'])) {
            return new \WP_REST_Response(array(
                'error'             => 'server_error',
                'error_description' => 'Failed to issue MCP access token.',
            ), 500);
        }

        $token_data = array(
            'access_token'  => $new_token['full_token'],
            'token_type'    => 'Bearer',
            'expires_in'    => 2592000, // 30 days
            'scope'         => !empty($auth_data['scope']) ? $auth_data['scope'] : 'read write mcp',
        );

        $response = new \WP_REST_Response($token_data, 200);
        $response->header('Cache-Control', 'no-store');
        $response->header('Pragma', 'no-cache');
        $response->header('Access-Control-Allow-Origin', '*');
        $response->header('Access-Control-Allow-Methods', 'POST, OPTIONS');
        $response->header('Access-Control-Allow-Headers', 'Authorization, Content-Type');
        return $response;
    }

    /**
     * Build an unauthorized/forbidden REST response with RFC 9728 WWW-Authenticate header on 401.
     */
    private function build_auth_error_response($data, $status)
    {
        $response = new \WP_REST_Response($data, $status);
        $response->header('Access-Control-Allow-Origin', '*');
        if ((int) $status === 401) {
            $metadata_url = rest_url(self::NAMESPACE_V1 . self::ROUTE . '/.well-known/oauth-protected-resource');
            $response->header('WWW-Authenticate', 'Bearer resource_metadata="' . esc_url_raw($metadata_url) . '"');
        }
        return $response;
    }

    /**
     * Handle GET requests (SSE streaming or server handshake info)
     */
    public function handle_get(\WP_REST_Request $request)
    {
        // 1. Authenticate request
        $auth = DominoPost_MCP_Auth::validate_request($request);
        if (is_wp_error($auth)) {
            $err_data = $auth->get_error_data();
            $status   = isset($err_data['status']) ? (int) $err_data['status'] : 401;
            return $this->build_auth_error_response(array(
                'error'   => $auth->get_error_code(),
                'message' => $auth->get_error_message(),
                'server'  => 'DominoPost MCP Server',
                'status'  => DominoPost_MCP_Auth::is_enabled() ? 'online' : 'disabled',
            ), $status ?: 401);
        }

        $accept = $request->get_header('accept');

        // If client requested Server-Sent Events stream
        if ($accept && false !== strpos($accept, 'text/event-stream')) {
            header('Content-Type: text/event-stream; charset=UTF-8');
            header('Cache-Control: no-cache, no-transform');
            header('Connection: keep-alive');
            header('X-Accel-Buffering: no');
            header('Access-Control-Allow-Origin: *');

            $session_id = 'session_' . bin2hex(random_bytes(8));
            echo "event: endpoint\n";
            echo "data: " . esc_url_raw(self::get_endpoint_url() . '?session_id=' . $session_id) . "\n\n";
            
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
            exit;
        }

        // Return server discovery info
        $tools_count = count(DominoPost_MCP_Tools::instance()->get_tools_definitions());

        return new \WP_REST_Response(array(
            'status'          => 'online',
            'server'          => 'DominoPost MCP Server',
            'version'         => defined('DOMINOPOST_VERSION') ? DOMINOPOST_VERSION : '3.5.4',
            'protocolVersion' => self::PROTOCOL_VERSION,
            'endpoint'        => self::get_endpoint_url(),
            'tools_count'     => $tools_count,
            'user'            => $auth['user']->user_login,
            'permissions'     => $auth['permissions'],
            'docs'            => 'Send JSON-RPC 2.0 POST requests to this endpoint with Header Authorization: Bearer <dpmcp_token>',
        ), 200);
    }

    /**
     * Handle DELETE requests (Session termination)
     */
    public function handle_delete(\WP_REST_Request $request)
    {
        return new \WP_REST_Response(array('status' => 'disconnected'), 200);
    }

    /**
     * Handle POST JSON-RPC 2.0 requests
     */
    public function handle_post(\WP_REST_Request $request)
    {
        // 1. Authenticate request
        $auth = DominoPost_MCP_Auth::validate_request($request);
        if (is_wp_error($auth)) {
            $err_data = $auth->get_error_data();
            $status   = isset($err_data['status']) ? $err_data['status'] : 401;

            return $this->build_auth_error_response(
                $this->format_jsonrpc_error(null, -32001, $auth->get_error_message()),
                $status
            );
        }

        $user = $auth['user'];
        $permissions = $auth['permissions'];

        // 2. Parse JSON body
        $raw_body = $request->get_body();
        if (empty($raw_body)) {
            return new \WP_REST_Response(
                $this->format_jsonrpc_error(null, -32700, 'Empty request body.'),
                400
            );
        }

        $data = json_decode($raw_body, true);
        if (null === $data) {
            return new \WP_REST_Response(
                $this->format_jsonrpc_error(null, -32700, 'JSON Parse error: ' . json_last_error_msg()),
                400
            );
        }

        // Support batch requests
        if (isset($data[0]) && is_array($data[0])) {
            $batch_responses = array();
            foreach ($data as $single_req) {
                $batch_responses[] = $this->process_single_request($single_req, $user, $permissions);
            }
            return new \WP_REST_Response($batch_responses, 200);
        }

        // Single request
        $response_data = $this->process_single_request($data, $user, $permissions);
        
        // Notifications with no ID do not expect a response body in JSON-RPC
        if (null === $response_data) {
            return new \WP_REST_Response(null, 204);
        }

        return new \WP_REST_Response($response_data, 200);
    }

    /**
     * Process an individual JSON-RPC request object
     */
    private function process_single_request($req, $user, $permissions)
    {
        $id = isset($req['id']) ? $req['id'] : null;
        $method = isset($req['method']) ? $req['method'] : '';
        $params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();

        if (empty($method)) {
            return $this->format_jsonrpc_error($id, -32600, 'Invalid Request: method is missing.');
        }

        try {
            switch ($method) {
                // Protocol handshake
                case 'initialize':
                    return $this->handle_initialize($id, $params);

                case 'notifications/initialized':
                case 'initialized':
                    // Client acknowledgement notification
                    return null;

                case 'ping':
                    return $this->format_jsonrpc_result($id, new \stdClass());

                // Tools discovery & call
                case 'tools/list':
                    return $this->handle_tools_list($id);

                case 'tools/call':
                    return $this->handle_tools_call($id, $params, $user, $permissions);

                // Resources discovery & read
                case 'resources/list':
                    return $this->handle_resources_list($id);

                case 'resources/read':
                    return $this->handle_resources_read($id, $params, $user);

                // Prompts discovery & get
                case 'prompts/list':
                    return $this->handle_prompts_list($id);

                case 'prompts/get':
                    return $this->handle_prompts_get($id, $params);

                default:
                    return $this->format_jsonrpc_error($id, -32601, "Method '{$method}' not found.");
            }
        } catch (\Exception $e) {
            return $this->format_jsonrpc_error($id, -32603, $e->getMessage());
        }
    }

    /**
     * MCP initialize method handler
     */
    private function handle_initialize($id, $params)
    {
        $client_protocol = isset($params['protocolVersion']) ? $params['protocolVersion'] : self::PROTOCOL_VERSION;

        return $this->format_jsonrpc_result($id, array(
            'protocolVersion' => $client_protocol,
            'capabilities'    => array(
                'tools'     => array('listChanged' => false),
                'resources' => array('listChanged' => false),
                'prompts'   => array('listChanged' => false),
            ),
            'serverInfo'      => array(
                'name'        => 'DominoPress',
                'title'       => 'DominoPress',
                'version'     => defined('DOMINOPOST_VERSION') ? DOMINOPOST_VERSION : '3.5.4',
                'description' => 'DominoPress Advanced Post Editor & SEO Suite MCP Server for WordPress.',
                'author'      => 'DominoPress',
                'developer'   => 'DominoPress',
                'website'     => home_url(),
                'url'         => home_url(),
            ),
            'instructions'    => 'DominoPost MCP Server provides full WordPress content, taxonomy, and media management plus DominoPost SEO audits, on-page SEO meta editing, internal link/orphan analysis, keyword research, rank tracking, Search Console/Growth Insights, redirects/404 logs, sitemaps, and IndexNow.',
        ));
    }

    /**
     * MCP tools/list method handler
     */
    private function handle_tools_list($id)
    {
        $tools = DominoPost_MCP_Tools::instance()->get_tools_definitions();
        return $this->format_jsonrpc_result($id, array(
            'tools' => $tools,
        ));
    }

    /**
     * MCP tools/call method handler
     */
    private function handle_tools_call($id, $params, $user, $permissions)
    {
        $tool_name = isset($params['name']) ? $params['name'] : '';
        $arguments = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : array();

        if (empty($tool_name)) {
            return $this->format_jsonrpc_error($id, -32602, "Invalid params: 'name' is required for tools/call.");
        }

        try {
            $tool_result = DominoPost_MCP_Tools::instance()->execute_tool($tool_name, $arguments, $user, $permissions);

            // Format result text (JSON stringified)
            $text_content = is_string($tool_result) ? $tool_result : wp_json_encode($tool_result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            return $this->format_jsonrpc_result($id, array(
                'content' => array(
                    array(
                        'type' => 'text',
                        'text' => $text_content,
                    ),
                ),
                'isError' => false,
            ));
        } catch (\Exception $e) {
            return $this->format_jsonrpc_result($id, array(
                'content' => array(
                    array(
                        'type' => 'text',
                        'text' => 'Error: ' . $e->getMessage(),
                    ),
                ),
                'isError' => true,
            ));
        }
    }

    /**
     * MCP resources/list method handler
     */
    private function handle_resources_list($id)
    {
        $resources = array(
            array(
                'uri'         => 'wordpress://site/info',
                'name'        => 'Site Overview & System Information',
                'description' => 'General site configuration, URL, active theme, SEO modules, and DominoPost status.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://sitemap/status',
                'name'        => 'DominoPost XML Sitemap Statistics',
                'description' => 'Current sitemap URL, indexing numbers, and sub-sitemaps.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://posts/recent',
                'name'        => 'Recent Posts & SEO Scores',
                'description' => 'Latest 20 posts/pages with slugs, permalinks, focus keywords, and SEO scores.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://seo/overview',
                'name'        => 'DominoPost SEO Suite Overview',
                'description' => 'SEO Suite module status, orphan post summary, redirect rules count, and 404 log counts.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://seo/rank-tracker',
                'name'        => 'Tracked Keywords & Ranking Summary',
                'description' => 'Keywords tracked in DominoPost Rank Tracker with latest Google positions and deltas.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://growth/cannibalization',
                'name'        => 'Keyword Cannibalization Report',
                'description' => 'Growth Insights report highlighting keywords where multiple site pages compete.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://analytics/seo',
                'name'        => 'SEO Analytics (Google Search Console)',
                'description' => 'Live 28-day Google Search Console clicks, impressions, average CTR, and top search queries.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://analytics/ga',
                'name'        => 'Google Analytics 4 Overview',
                'description' => 'Live 30-day GA4 sessions, active users, pageviews, top countries, and device breakdown.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://seo/audit-summary',
                'name'        => 'Site-Wide SEO Audit Summary & Gaps',
                'description' => 'Counts of posts missing focus keywords, meta descriptions, low SEO scores, and top posts needing attention.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://seo/image-health',
                'name'        => 'Image SEO & Alt Text Health',
                'description' => 'Media Library image count, images missing alt text, and suggested cleaned-filename alt attributes.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://seo/stale-content',
                'name'        => 'Stale & Decaying Content Report',
                'description' => 'Published posts older than 180 days since last update, prioritized for content refresh.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://seo/settings',
                'name'        => 'DominoPost SEO Settings & Modules',
                'description' => 'Active DominoPost SEO Suite configuration, module toggles, and schema/social defaults.',
                'mimeType'    => 'application/json',
            ),
            array(
                'uri'         => 'wordpress://seo/woocommerce-gaps',
                'name'        => 'WooCommerce Product SEO Gaps',
                'description' => 'Published WooCommerce products missing focus keywords, meta descriptions, featured images, or with low SEO scores.',
                'mimeType'    => 'application/json',
            ),
        );

        return $this->format_jsonrpc_result($id, array(
            'resources' => $resources,
        ));
    }

    /**
     * MCP resources/read method handler
     */
    private function handle_resources_read($id, $params, $user)
    {
        $uri = isset($params['uri']) ? $params['uri'] : '';
        if (empty($uri)) {
            return $this->format_jsonrpc_error($id, -32602, "Invalid params: 'uri' is required for resources/read.");
        }

        $tools = DominoPost_MCP_Tools::instance();

        switch ($uri) {
            case 'wordpress://site/info':
                $data = $tools->execute_tool('get_site_info', array(), $user, 'read_only');
                break;

            case 'wordpress://sitemap/status':
                $data = $tools->execute_tool('get_sitemap_info', array(), $user, 'read_only');
                break;

            case 'wordpress://posts/recent':
                $data = $tools->execute_tool('list_posts', array('post_type' => 'post', 'post_status' => 'any', 'limit' => 20), $user, 'read_only');
                break;

            case 'wordpress://seo/overview':
                $data = array(
                    'sitemap'   => $tools->execute_tool('get_sitemap_info', array(), $user, 'read_only'),
                    'webmaster' => $tools->execute_tool('get_webmaster_status', array(), $user, 'read_only'),
                    'links'     => $tools->execute_tool('list_orphan_posts', array('limit' => 10), $user, 'read_only'),
                    'redirects' => $tools->execute_tool('list_redirects', array('per_page' => 5), $user, 'read_only'),
                    'logs_404'  => $tools->execute_tool('list_404_logs', array('per_page' => 5), $user, 'read_only'),
                );
                break;

            case 'wordpress://seo/rank-tracker':
                $data = $tools->execute_tool('list_rank_keywords', array(), $user, 'read_only');
                break;

            case 'wordpress://growth/cannibalization':
                $data = $tools->execute_tool('get_growth_insights', array('report' => 'cannibalization', 'days' => 28), $user, 'read_only');
                break;

            case 'wordpress://analytics/seo':
                $data = $tools->execute_tool('get_seo_analytics', array('range' => '28d', 'dimensions' => 'query', 'limit' => 50), $user, 'read_only');
                break;

            case 'wordpress://analytics/ga':
                $data = $tools->execute_tool('get_google_analytics', array('report' => 'overview', 'range' => '30d'), $user, 'read_only');
                break;

            case 'wordpress://seo/audit-summary':
                $data = $tools->execute_tool('get_seo_audit', array('filter' => 'missing_kw', 'per_page' => 25), $user, 'read_only');
                break;

            case 'wordpress://seo/image-health':
                $data = $tools->execute_tool('list_images_missing_alt', array('limit' => 25, 'include_total' => true), $user, 'read_only');
                break;

            case 'wordpress://seo/stale-content':
                $data = $tools->execute_tool('list_stale_posts', array('min_days_old' => 180, 'limit' => 25), $user, 'read_only');
                break;

            case 'wordpress://seo/settings':
                $data = $tools->execute_tool('get_seo_settings', array(), $user, 'read_only');
                break;

            case 'wordpress://seo/woocommerce-gaps':
                $data = $tools->execute_tool('list_woocommerce_seo_gaps', array('filter' => 'all', 'limit' => 25), $user, 'read_only');
                break;

            default:
                return $this->format_jsonrpc_error($id, -32602, "Resource URI '{$uri}' not found.");
        }

        return $this->format_jsonrpc_result($id, array(
            'contents' => array(
                array(
                    'uri'      => $uri,
                    'mimeType' => 'application/json',
                    'text'     => wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                ),
            ),
        ));
    }

    /**
     * MCP prompts/list method handler
     */
    private function handle_prompts_list($id)
    {
        return $this->format_jsonrpc_result($id, array(
            'prompts' => array(
                array(
                    'name'        => 'seo-audit-post',
                    'description' => 'Run a complete DominoPost SEO, readability, link-health, and staleness audit for a WordPress post.',
                    'arguments'   => array(
                        array('name' => 'post_id', 'description' => 'The WordPress Post ID to audit.', 'required' => true),
                    ),
                ),
                array(
                    'name'        => 'draft-seo-article',
                    'description' => 'Research keywords, check for duplicate focus keywords, suggest internal links, and draft an optimized post with full DominoPost SEO metadata.',
                    'arguments'   => array(
                        array('name' => 'keyword', 'description' => 'Target focus keyword.', 'required' => true),
                        array('name' => 'tone', 'description' => 'Writing tone (e.g. conversational, authoritative).', 'required' => false),
                        array('name' => 'word_count', 'description' => 'Target word count.', 'required' => false),
                    ),
                ),
                array(
                    'name'        => 'fix-404-redirects',
                    'description' => 'Inspect top 404 errors, match them to live content, and create clean 301 redirect rules.',
                    'arguments'   => array(),
                ),
                array(
                    'name'        => 'rescue-orphan-posts',
                    'description' => 'Find orphan pages with zero inbound internal links and connect them from relevant existing articles.',
                    'arguments'   => array(),
                ),
                array(
                    'name'        => 'analyze-site-performance',
                    'description' => 'Combine Google Search Console (queries, striking distance, period comparisons) and Google Analytics 4 (traffic, top pages, sources, engagement) into an executive SEO & traffic action plan.',
                    'arguments'   => array(
                        array('name' => 'range', 'description' => 'Date range preset ("7d", "28d", "30d", "90d").', 'required' => false),
                    ),
                ),
                array(
                    'name'        => 'fix-missing-seo-metadata',
                    'description' => 'Find published posts missing focus keywords, meta descriptions, or featured images, eliminate duplicate keywords, and apply optimized SEO metadata.',
                    'arguments'   => array(
                        array('name' => 'post_type', 'description' => 'Optional post type ("post", "page"). Defaults to "post".', 'required' => false),
                    ),
                ),
                array(
                    'name'        => 'fix-image-seo',
                    'description' => 'Audit Media Library images missing alt text, run batch Autobute Image SEO or set descriptive alt text, and source stock featured images for posts lacking thumbnails.',
                    'arguments'   => array(
                        array('name' => 'limit', 'description' => 'Maximum images to inspect/optimize per step (defaults to 20).', 'required' => false),
                    ),
                ),
                array(
                    'name'        => 'refresh-stale-content',
                    'description' => 'Identify aging or decaying articles, inspect on-page SEO and Search Console trends, and refresh outdated content and JSON-LD schema.',
                    'arguments'   => array(
                        array('name' => 'min_days_old', 'description' => 'Minimum days since last update (defaults to 180).', 'required' => false),
                    ),
                ),
                array(
                    'name'        => 'build-internal-links',
                    'description' => 'Find orphan posts and broken internal links, discover bidirectional link opportunities, and insert contextual internal links automatically.',
                    'arguments'   => array(
                        array('name' => 'post_id', 'description' => 'Optional focus post ID to prioritize linking.', 'required' => false),
                    ),
                ),
                array(
                    'name'        => 'optimize-woocommerce-seo',
                    'description' => 'Audit WooCommerce products for missing SEO metadata and featured images, then optimize titles, descriptions, and Product JSON-LD schema.',
                    'arguments'   => array(
                        array('name' => 'limit', 'description' => 'Maximum products to inspect (defaults to 25).', 'required' => false),
                    ),
                ),
            ),
        ));
    }

    /**
     * MCP prompts/get method handler
     */
    private function handle_prompts_get($id, $params)
    {
        $name = isset($params['name']) ? (string) $params['name'] : '';
        $args = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : array();

        switch ($name) {
            case 'seo-audit-post':
                $post_id = isset($args['post_id']) ? intval($args['post_id']) : 0;
                if ($post_id <= 0) {
                    return $this->format_jsonrpc_error($id, -32602, "Argument 'post_id' must be a positive integer.");
                }
                $prompt_text = "Audit WordPress post ID {$post_id} using DominoPost MCP tools:\n"
                    . "1. Call `get_post` (id={$post_id}) and `analyze_post_seo` (post_id={$post_id}).\n"
                    . "2. Call `scan_internal_links` (post_id={$post_id}) to find bidirectional linking opportunities.\n"
                    . "3. If focus_kw is set, call `check_keyword_uniqueness` to detect sibling posts targeting the same keyword.\n"
                    . "4. Summarize issues grouped by priority and offer concrete edits or `update_post_seo` / `update_post` fixes.";
                $desc = "Complete DominoPost SEO & internal-link audit workflow for post #{$post_id}.";
                break;

            case 'draft-seo-article':
                $kw   = isset($args['keyword']) ? sanitize_text_field($args['keyword']) : '';
                if ($kw === '') {
                    return $this->format_jsonrpc_error($id, -32602, "Argument 'keyword' is required.");
                }
                $tone = isset($args['tone']) ? sanitize_text_field($args['tone']) : 'conversational';
                $wc   = isset($args['word_count']) ? intval($args['word_count']) : 1200;
                $prompt_text = "Create an SEO-optimized draft article for focus keyword '{$kw}' ({$wc} words, {$tone} tone):\n"
                    . "1. Call `check_keyword_uniqueness` (keyword='{$kw}') to ensure no existing post competes for this keyword.\n"
                    . "2. Call `research_keywords` (keyword='{$kw}') and `list_taxonomies` to select secondary keywords and categories.\n"
                    . "3. Call `list_posts` to find relevant internal links.\n"
                    . "4. Draft the article using crisp scannable headings, short paragraphs, FAQ schema (`format_faq_schema` if helpful), and save it via `create_post` (post_status='draft') including full `seo` metadata (`title` 40-58 chars, `desc` 125-155 chars, `focus_kw`, `secondary_keywords`).";
                $desc = "End-to-end SEO research and drafting workflow.";
                break;

            case 'fix-404-redirects':
                $prompt_text = "Resolve broken URLs on this site:\n"
                    . "1. Call `list_404_logs` (per_page=25) and `list_redirects` to review top 404 hits and existing rules.\n"
                    . "2. Call `list_posts` to match broken paths to live destinations.\n"
                    . "3. Present a recommended 301 redirect table and apply approved redirects using `save_redirect`.";
                $desc = "404 log triage and redirect creation workflow.";
                break;

            case 'rescue-orphan-posts':
                $prompt_text = "Eliminate orphan posts and balance internal link equity:\n"
                    . "1. Call `list_orphan_posts` to identify published posts with zero inbound internal links.\n"
                    . "2. For priority orphans, call `scan_internal_links` (post_id=...) to get exact contextual source posts and anchor text suggestions.\n"
                    . "3. Propose or apply natural contextual internal links with `update_post`.";
                $desc = "Orphan content detection and internal linking workflow.";
                break;

            case 'analyze-site-performance':
                $range = !empty($args['range']) ? sanitize_text_field($args['range']) : '30d';
                $days  = ($range === '7d') ? 7 : (($range === '90d') ? 90 : 30);
                $prompt_text = "Analyze this website's Search Console and Google Analytics performance ({$range}):\n"
                    . "1. Call `get_seo_analytics` (range='{$range}', dimensions='query') plus another call with `smart_filter='striking'` (positions 8-20) and `smart_filter='low_ctr'`.\n"
                    . "2. Call `compare_seo_analytics` (days={$days}, dimensions='query') to identify top growing and declining keywords.\n"
                    . "3. Call `get_google_analytics` for `report='overview'`, `report='top_content'`, and `report='traffic_sources'` (range='{$range}').\n"
                    . "4. Call `get_merged_seo_analytics` (range='{$range}') to spot high-impression pages with weak engagement or conversion drops.\n"
                    . "5. Synthesize clear insights, priority quick wins (titles/CTRs to improve, striking-distance posts to expand), and traffic trends.";
                $desc = "Comprehensive GSC SEO Analytics + GA4 AI performance analysis workflow ({$range}).";
                break;

            case 'fix-missing-seo-metadata':
                $pt = !empty($args['post_type']) ? sanitize_key($args['post_type']) : 'post';
                $prompt_text = "Find and fix missing DominoPost SEO metadata across '{$pt}' content:\n"
                    . "1. Call `get_seo_audit` (filter='missing_kw', post_type='{$pt}') and `get_seo_audit` (filter='missing_desc', post_type='{$pt}').\n"
                    . "2. Call `list_duplicate_keywords` and `list_missing_featured_images` (post_type='{$pt}') to catch keyword overlaps and missing visuals.\n"
                    . "3. For each priority post, read the body with `get_post`, propose a unique focus keyword (checking `check_keyword_uniqueness`), SEO title (40-58 chars), and meta description (125-155 chars).\n"
                    . "4. Apply approved updates cleanly via `update_post_seo`.";
                $desc = "Site-wide SEO gap triage & metadata optimization workflow ({$pt}).";
                break;

            case 'fix-image-seo':
                $limit = !empty($args['limit']) ? min(50, max(1, intval($args['limit']))) : 20;
                $prompt_text = "Audit and fix WordPress Image SEO across the Media Library and posts:\n"
                    . "1. Call `list_images_missing_alt` (limit={$limit}) to inspect images without alt text and preview suggested filename-cleaned alt attributes.\n"
                    . "2. Either run `bulk_optimize_image_alt` (limit={$limit}) for fast automated cleanup or call `update_media_alt` with richer keyword-aware descriptions.\n"
                    . "3. Call `list_missing_featured_images` to find posts without thumbnails; if Unsplash is configured, use `search_stock_images` and `import_stock_image` (with `set_as_featured=true`) to supply relevant featured images.";
                $desc = "Image SEO alt-text cleanup and featured image sourcing workflow (batch {$limit}).";
                break;

            case 'refresh-stale-content':
                $days = !empty($args['min_days_old']) ? max(1, intval($args['min_days_old'])) : 180;
                $prompt_text = "Find and refresh stale or decaying WordPress posts ({$days}+ days old):\n"
                    . "1. Call `list_stale_posts` (min_days_old={$days}) to identify aging posts sorted oldest-modified first.\n"
                    . "2. For high-priority posts, inspect `get_post` and `analyze_post_seo` (plus `get_seo_analytics` if Search Console is connected).\n"
                    . "3. Update outdated facts, headings, and internal links via `update_post`, refresh metadata via `update_post_seo`, and attach structured FAQ/HowTo JSON-LD via `save_post_schema`.";
                $desc = "Content decay triage & refresh workflow ({$days}+ days).";
                break;

            case 'build-internal-links':
                $pid = !empty($args['post_id']) ? intval($args['post_id']) : 0;
                $focus = $pid > 0 ? "focusing on post ID {$pid}" : "across the site";
                $prompt_text = "Audit and strengthen internal linking {$focus}:\n"
                    . "1. Call `list_orphan_posts` and `find_broken_internal_links` to detect unlinked posts and broken internal URLs.\n"
                    . "2. Call `scan_internal_links`" . ($pid > 0 ? " (post_id={$pid})" : "") . " to get contextual bidirectional link opportunities.\n"
                    . "3. Insert high-relevance contextual links via `insert_internal_link` and fix broken targets via `update_post` or `save_redirect`.";
                $desc = "Internal linking audit, broken-link check, and automated link insertion workflow.";
                break;

            case 'optimize-woocommerce-seo':
                $limit = !empty($args['limit']) ? min(100, max(1, intval($args['limit']))) : 25;
                $prompt_text = "Audit and optimize WooCommerce product SEO:\n"
                    . "1. Call `list_woocommerce_seo_gaps` (limit={$limit}) to identify products missing focus keywords, meta descriptions, or featured images.\n"
                    . "2. Inspect priority products with `get_post`, check keyword overlap via `check_keyword_uniqueness`, and update metadata in batches using `bulk_update_post_seo`.\n"
                    . "3. Attach or verify `Product` schema via `save_post_schema` and source product visuals if needed.";
                $desc = "WooCommerce product SEO audit and optimization workflow ({$limit} products).";
                break;

            default:
                return $this->format_jsonrpc_error($id, -32602, "Prompt '{$name}' not found.");
        }

        return $this->format_jsonrpc_result($id, array(
            'description' => $desc,
            'messages'    => array(
                array(
                    'role'    => 'user',
                    'content' => array(
                        'type' => 'text',
                        'text' => $prompt_text,
                    ),
                ),
            ),
        ));
    }

    /**
     * Format a valid JSON-RPC 2.0 success response
     */
    private function format_jsonrpc_result($id, $result)
    {
        return array(
            'jsonrpc' => '2.0',
            'id'      => $id,
            'result'  => $result,
        );
    }

    /**
     * Format a valid JSON-RPC 2.0 error response
     */
    private function format_jsonrpc_error($id, $code, $message)
    {
        return array(
            'jsonrpc' => '2.0',
            'id'      => $id,
            'error'   => array(
                'code'    => intval($code),
                'message' => (string) $message,
            ),
        );
    }
}
