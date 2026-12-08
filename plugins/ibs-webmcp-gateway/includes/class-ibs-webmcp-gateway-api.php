<?php

if (! defined('ABSPATH')) {
    exit;
}
class Ibs_WebMCP_Gateway_API
{
    public function __construct()
    {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function public_api_permission($request)
    {
        $enabled = get_option('ibs_webmcp_gateway_enable', 0);

        if (! $enabled) {
            return new WP_Error(
                'ibs_webmcp_disabled',
                __(
                    'This WebMCP service is currently disabled.',
                    'ibs-webmcp-gateway'
                ),
                [
                    'status' => 403,
                ]
            );
        }

        return true;
    }

    private function get_tool_definition($tool_name)
    {
        $tools = Ibs_Webmcp_Gateway_Tools::register();

        foreach ($tools as $tool) {

            if (
                isset($tool['name']) &&
                $tool['name'] === $tool_name
            ) {
                return $tool;
            }
        }

        return null;
    }

    private function get_protected_commerce_tools()
    {
        return [
            'wc_add_to_cart',
            'wc_get_cart',
            'wc_remove_from_cart',
            'wc_update_cart_quantity',
            'wc_clear_cart',
            'wc_apply_coupon',
            'wc_remove_coupon',
        ];
    }

    public function execute_tool_permission($request)
    {
        $enabled = get_option('ibs_webmcp_gateway_enable', 0);

        if (! $enabled) {
            return new WP_Error(
                'ibs_webmcp_disabled',
                __('This WebMCP service is currently disabled.', 'ibs-webmcp-gateway'),
                [
                    'status' => 403,
                ]
            );
        }

        $raw_tool_name = $request->get_param('tool');

        if (
            !is_string($raw_tool_name) ||
            !preg_match('/\A[a-z0-9_-]{1,100}\z/', $raw_tool_name)
        ) {
            return new WP_Error(
                'ibs_webmcp_invalid_tool_name',
                __('Invalid tool name.', 'ibs-webmcp-gateway'),
                ['status' => 400]
            );
        }

        $tool_name = sanitize_key($raw_tool_name);

        $tool = $this->get_tool_definition($tool_name);

        if (! $tool) {
            return new WP_Error(
                'ibs_webmcp_tool_not_found',
                __('The requested tool is not available.', 'ibs-webmcp-gateway'),
                [
                    'status' => 404,
                ]
            );
        }

        if (in_array($tool_name, $this->get_protected_commerce_tools(), true)) {
            return true;
        }

        if (! empty($tool['public'])) {
            return true;
        }

        $capability = ! empty($tool['capability'])
            ? $tool['capability']
            : 'manage_options';

        if (! current_user_can($capability)) {
            return new WP_Error(
                'ibs_webmcp_permission_denied',
                __('You do not have permission to execute this tool.', 'ibs-webmcp-gateway'),
                [
                    'status' => 403,
                ]
            );
        }

        return true;
    }

    public function register_routes()
    {

        register_rest_route(
            IBS_WEBMCP_GATEWAY_REST_NAMESPACE,
            '/manifest',
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_manifest'],
                'permission_callback' => [$this, 'public_api_permission'],
            ]
        );


        register_rest_route(IBS_WEBMCP_GATEWAY_REST_NAMESPACE, '/tools', [
            'methods'  => 'GET',
            'callback' => [$this, 'get_tools'],
            'permission_callback' => [$this, 'public_api_permission'],
        ]);


        register_rest_route(IBS_WEBMCP_GATEWAY_REST_NAMESPACE, '/execute', [
            'methods'  => 'POST',
            'callback' => [$this, 'execute_tool'],
            'permission_callback' => [$this, 'execute_tool_permission'],
        ]);
    }



    public function get_manifest()
    {
        Ibs_Webmcp_Gateway_Logger::log(
            IBS_WEBMCP_GATEWAY_NAME . ' tools loaded successfully'
        );

        if (!$this->check_rate_limit()) {

            return new WP_REST_Response([
                "success" => false,
                "error" => "Rate limit exceeded. Try again later."
            ], 429);

        }

        $plugin_data = get_file_data(
            IBS_WEBMCP_GATEWAY_PLUGIN_FILE,
            [
                'Name'    => 'Plugin Name',
                'Version' => 'Version'
            ]
        );

        return [
            "name"        => $plugin_data['Name'],
            "version"     => $plugin_data['Version'],
            "description" => IBS_WEBMCP_GATEWAY_NAME . " plugin that exposes WordPress and WooCommerce tools to AI agents.",
            "tools"       => Ibs_Webmcp_Gateway_Tools::register()
        ];
    }


    public function get_tools()
    {
        Ibs_Webmcp_Gateway_Logger::log('Tools API requested');

        if (!$this->check_rate_limit()) {

            return new WP_REST_Response([
                "success" => false,
                "error" => "Rate limit exceeded. Try again later."
            ], 429);

        }

        return Ibs_Webmcp_Gateway_Tools::register();
    }


    public function execute_tool($request)
    {
        if (! $this->check_rate_limit()) {
            return new WP_REST_Response(
                [
                    'success' => false,
                    'error'   => 'Rate limit exceeded. Try again later.',
                    'code'    => 'ibs_webmcp_rate_limit_exceeded',
                ],
                429
            );
        }

        $raw_tool_name = $request->get_param('tool');

        if (
            !is_string($raw_tool_name) ||
            !preg_match('/\A[a-z0-9_-]{1,100}\z/', $raw_tool_name)
        ) {
            return new WP_REST_Response(
                [
                    'success' => false,
                    'error'   => 'Invalid tool name.',
                    'code'    => 'ibs_webmcp_invalid_tool_name',
                ],
                400
            );
        }

        $tool_name = sanitize_key($raw_tool_name);
        $ibs_webmcp_gateway_tool = $tool_name;

        if (in_array($tool_name, $this->get_protected_commerce_tools(), true)) {
            return new WP_REST_Response(
                [
                    'success' => false,
                    'error'   => 'This cart tool must be executed through the storefront WebMCP integration.',
                    'code'    => 'ibs_webmcp_storefront_execution_required',
                    'tool'    => $tool_name,
                ],
                400
            );
        }

        Ibs_Webmcp_Gateway_Logger::log('Execute endpoint hit');

        Ibs_Webmcp_Gateway_Logger::log(
            'Tool requested: ' . $tool_name
        );
        if ($request->has_param('params')) {
            $params = $request->get_param('params');
        } else {
            $params = $request->get_params();
            unset($params['tool']);
        }

        if (is_object($params)) {
            $params = (array) $params;
        }

        if (!is_array($params)) {
            return new WP_REST_Response(
                [
                    'success' => false,
                    'error'   => 'Tool parameters must be an object.',
                    'code'    => 'ibs_webmcp_invalid_params',
                ],
                400
            );
        }

        if (!$ibs_webmcp_gateway_tool) :

            Ibs_Webmcp_Gateway_Logger::log('Tool execution failed: tool name missing', 'ERROR');

            return [
                "success" => false,
                'error'   => __(
                    'Tool name is required.',
                    'ibs-webmcp-gateway'
                ),
            ];
        endif;


        Ibs_Webmcp_Gateway_Logger::log('Running tool: ' . $ibs_webmcp_gateway_tool);

        $allowed_tools = wp_list_pluck(
            Ibs_Webmcp_Gateway_Tools::register(),
            'name'
        );

        if (!in_array($ibs_webmcp_gateway_tool, $allowed_tools, true)) {

            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Tool not allowed'
            ], 403);
        }

        $result = Ibs_Webmcp_Gateway_Executor::run($ibs_webmcp_gateway_tool, $params);

        Ibs_Webmcp_Gateway_Logger::log(
            'Tool executed successfully: ' .
            $ibs_webmcp_gateway_tool
        );

        return new WP_REST_Response($result, 200);

    }

    private function check_rate_limit()
    {
        // Get and validate configured limits.
        $limit = absint(
            get_option('ibs_webmcp_gateway_rate_limit', 120)
        );

        $window = absint(
            get_option('ibs_webmcp_gateway_rate_window', 60)
        );

        // Apply safe defaults and maximum boundaries.
        $limit  = $limit > 0 ? min($limit, 1000) : 120;
        $window = $window > 0 ? min($window, 3600) : 60;

        // Identify the client.
        $user_id = get_current_user_id();

        if ($user_id) {
            $client = 'user_' . $user_id;
        } else {
            $remote_addr = isset($_SERVER['REMOTE_ADDR'])
                ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
                : 'unknown';

            $client = 'ip_' . $remote_addr;
        }

        // Generate a non-reversible transient key.
        $key = 'webmcp_connect_rate_limit_' . md5($client);

        $count = get_transient($key);

        // Reject requests after the configured limit.
        if (false !== $count && (int) $count >= $limit) {

            Ibs_Webmcp_Gateway_Logger::log(
                'Rate limit exceeded | Client: ' .
                substr(hash('sha256', $client), 0, 12) .
                ' | Limit: ' . $limit .
                ' | Window: ' . $window . 's'
            );

            return false;
        }

        // Increment the request count.
        $count = false === $count
            ? 1
            : (int) $count + 1;

        set_transient($key, $count, $window);

        return true;
    }

}
