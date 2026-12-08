<?php

if (! defined('ABSPATH')) {
    exit;
}

class IBS_Webmcp_For_Ninja_Forms_API
{
    public function get_exposed_forms()
    {
        $results = [];

        if (! class_exists('Ninja_Forms')) {
            return $results;
        }

        $ibs_webmcp_for_ninja_forms = Ninja_Forms()->form()->get_forms();

        if (empty($ibs_webmcp_for_ninja_forms)) {
            return $results;
        }

        $ibs_webmcp_for_ninja_forms_enabled_forms = get_option(
            IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ENABLED_FORMS,
            []
        );

        foreach ($ibs_webmcp_for_ninja_forms as $ibs_webmcp_for_ninja_forms_form) {

            $ibs_webmcp_for_ninja_forms_form_id = (int) $ibs_webmcp_for_ninja_forms_form->get_id();

            if (
                ! empty($ibs_webmcp_for_ninja_forms_enabled_forms)
                && ! in_array($ibs_webmcp_for_ninja_forms_form_id, $ibs_webmcp_for_ninja_forms_enabled_forms, true)
            ) {
                continue;
            }

            $results[] = [
                'id'    => $ibs_webmcp_for_ninja_forms_form_id,
                'title' => $ibs_webmcp_for_ninja_forms_form->get_setting('title'),
            ];
        }

        return $results;
    }

    /**
 * Refresh the registry cache from the standalone dashboard.
 */
    public function refresh_cache()
    {
        $page = isset($_GET['page'])
            ? sanitize_text_field(wp_unslash($_GET['page']))
            : '';

        if (
            IBS_WEBMCP_FOR_NINJA_FORMS_SLUG === $page
            && isset($_GET['refreshed'])
        ) {
            check_admin_referer(
                'ibs_webmcp_for_ninja_forms_refresh_cache'
            );

            return $this->rebuild_cache();
        }

        return false;
    }

    /**
     * Rebuild the exposed Ninja Forms registry cache.
     *
     * Can be called by standalone dashboard and Gateway.
     */
    public function rebuild_cache()
    {
        $forms = $this->get_exposed_forms();

        set_transient(
            IBS_WEBMCP_FOR_NINJA_FORMS_CACHE_KEY,
            $forms,
            DAY_IN_SECONDS
        );

        update_option(
            'ibs_webmcp_for_ninja_forms_last_refresh',
            current_time('timestamp')
        );

        return true;
    }


    public function get_manifest()
    {
        $tools_response = $this->get_tools();

        $tools_data = $tools_response->get_data();

        return rest_ensure_response(
            array(
                'name'        => IBS_WEBMCP_FOR_NINJA_FORMS_NAME,
                'version'     => IBS_WEBMCP_FOR_NINJA_FORMS_VERSION,
                'description' => 'Ninja Forms tools exposed for AI agents.',
                'tools'       => $tools_data['tools'],
            )
        );
    }

    public function get_tools()
    {
        if (! function_exists('Ninja_Forms')) {
            return rest_ensure_response(
                array(
                    'tools' => array(),
                )
            );
        }

        $ibs_webmcp_for_ninja_forms_enabled_forms = get_option(
            IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ENABLED_FORMS,
            array()
        );

        $ibs_webmcp_for_ninja_forms_enabled_forms = array_map('absint', (array) $ibs_webmcp_for_ninja_forms_enabled_forms);

        $tools = array();

        foreach ($ibs_webmcp_for_ninja_forms_enabled_forms as $ibs_webmcp_for_ninja_forms_form_id) {

            $ibs_webmcp_for_ninja_forms_form = Ninja_Forms()->form($ibs_webmcp_for_ninja_forms_form_id)->get();

            if (! $ibs_webmcp_for_ninja_forms_form) {
                continue;
            }

            $ibs_webmcp_for_ninja_forms_form_title = $ibs_webmcp_for_ninja_forms_form->get_setting('title');

            $ibs_webmcp_for_ninja_forms_tool_name = sanitize_title($ibs_webmcp_for_ninja_forms_form_title);
            $ibs_webmcp_for_ninja_forms_tool_name = str_replace('-', '_', $ibs_webmcp_for_ninja_forms_tool_name);
            $ibs_webmcp_for_ninja_forms_tool_name = $ibs_webmcp_for_ninja_forms_tool_name . '_' . $ibs_webmcp_for_ninja_forms_form_id;

            $ibs_webmcp_for_ninja_forms_fields = Ninja_Forms()
                ->form($ibs_webmcp_for_ninja_forms_form_id)
                ->get_fields();

            if ($ibs_webmcp_for_ninja_forms_fields instanceof Traversable) {
                $ibs_webmcp_for_ninja_forms_fields = iterator_to_array($ibs_webmcp_for_ninja_forms_fields);
            }

            if (! is_array($ibs_webmcp_for_ninja_forms_fields)) {
                $ibs_webmcp_for_ninja_forms_fields = array();
            }

            $properties = array();
            $required   = array();

            $supported_fields = IBS_Webmcp_For_Ninja_Forms::get_supported_fields();

            foreach ($ibs_webmcp_for_ninja_forms_fields as $ibs_webmcp_for_ninja_forms_field) {

                if (! is_object($ibs_webmcp_for_ninja_forms_field) || ! method_exists($ibs_webmcp_for_ninja_forms_field, 'get_settings')) {
                    continue;
                }

                $field_settings = $ibs_webmcp_for_ninja_forms_field->get_settings();

                if (! is_array($field_settings)) {
                    continue;
                }

                $ibs_webmcp_for_ninja_forms_field_type = isset($field_settings['type'])
                    ? (string) $field_settings['type']
                    : '';

                if (! in_array($ibs_webmcp_for_ninja_forms_field_type, $supported_fields, true)) {
                    continue;
                }

                $original_field_key = ! empty($field_settings['key'])
                ? sanitize_key($field_settings['key'])
                : '';

                if (empty($original_field_key)) {
                    continue;
                }

                $ibs_webmcp_for_ninja_forms_field_label = ! empty($field_settings['label'])
                    ? (string) $field_settings['label']
                    : $original_field_key;

                if (
                    IBS_Webmcp_For_Ninja_Forms::is_captcha_or_antispam_field(
                        $ibs_webmcp_for_ninja_forms_field_type,
                        $original_field_key,
                        $ibs_webmcp_for_ninja_forms_field_label
                    )
                ) {
                    continue;
                }


                $field_key = $original_field_key;

                $properties[$field_key] = array(
                    'type'        => 'string',
                    'description' => $ibs_webmcp_for_ninja_forms_field_label,
                );

                if (! empty($field_settings['required'])) {
                    $required[] = $field_key;
                }
            }

            if (empty($properties)) {
                continue;
            }

            $tools[] = array(
                'name'        => $ibs_webmcp_for_ninja_forms_tool_name,
                'description' => sprintf(
                    'Submit the "%s" Ninja Form.',
                    $ibs_webmcp_for_ninja_forms_form_title
                ),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => $properties,
                    'required'   => $required,
                ),
            );
        }

        return rest_ensure_response(
            array(
                'tools' => $tools,
            )
        );
    }

    /**
     * Register Ninja Forms tools inside IBS WebMCP Gateway.
     *
     * @param object $gateway_registry Gateway tool registry instance.
     */
    public function register_gateway_tools($gateway_registry)
    {
        if (
            !is_object($gateway_registry) ||
            !method_exists($gateway_registry, 'register')
        ) {
            return;
        }

        if (!function_exists('Ninja_Forms')) {
            return;
        }

        // Get existing Ninja Forms tool definitions.
        $tools_response = $this->get_tools();

        if ($tools_response instanceof WP_REST_Response) {
            $tools_data = $tools_response->get_data();
        } else {
            return;
        }

        $tools = $tools_data['tools'] ?? [];

        if (empty($tools) || !is_array($tools)) {
            return;
        }

        foreach ($tools as $tool) {

            $tool_name = sanitize_key($tool['name'] ?? '');

            $description = sanitize_text_field(
                $tool['description'] ?? ''
            );

            $input_schema = $tool['inputSchema'] ?? [];

            if (
                empty($tool_name) ||
                empty($description) ||
                !is_array($input_schema)
            ) {
                continue;
            }

            $gateway_registry->register(
                $tool_name,
                [
                    'description' => $description,
                    // Integration source information.
                    'source_plugin' => 'contact_form_7',
                    'source_label'  => 'Contact Form 7',
                    'public' => true,
                    'capability' => 'read',
                    'group' => 'forms',

                    'inputSchema' => $input_schema,

                    'annotations' => [
                        'readOnlyHint' => false,
                        'consequentialHint' => true,
                        'untrustedContentHint' => false,
                    ],

                    // Reuse existing Ninja Forms execution handler.
                    'callback' => function ($params) use ($tool_name) {

                        if (!is_array($params)) {
                            return [
                                'success' => false,
                                'error' => 'Invalid form parameters.',
                            ];
                        }

                        $request = new WP_REST_Request('POST');

                        $request->set_param(
                            'tool_name',
                            $tool_name
                        );

                        $request->set_header(
                            'Content-Type',
                            'application/json'
                        );

                        $request->set_body(
                            wp_json_encode($params)
                        );

                        // Preserve Ninja Forms exposure permissions.
                        $permission = $this->can_run_tool($request);

                        if (is_wp_error($permission)) {
                            return [
                                'success' => false,
                                'error' => $permission->get_error_message(),
                                'code' => $permission->get_error_code(),
                            ];
                        }

                        // Execute through the existing API.
                        $result = $this->run_tool($request);

                        if ($result instanceof WP_REST_Response) {
                            return $result->get_data();
                        }

                        if (is_wp_error($result)) {
                            return [
                                'success' => false,
                                'error' => $result->get_error_message(),
                                'code' => $result->get_error_code(),
                            ];
                        }

                        return $result;
                    },
                ]
            );
        }
    }

    public function register_routes()
    {
        register_rest_route(
            IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE,
            '/tools',
            array(
                'methods'             => 'GET',
                'callback'            => array($this, 'get_tools'),
                'permission_callback' => array($this, 'can_access_tools'),
            )
        );

        register_rest_route(
            IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE,
            '/manifest',
            array(
                'methods'             => 'GET',
                'callback'            => array($this, 'get_manifest'),
                'permission_callback' => array($this, 'can_access_tools'),
            )
        );

        register_rest_route(
            IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE,
            '/tools/(?P<tool_name>[a-zA-Z0-9_-]+)',
            array(
                'methods'             => 'GET',
                'callback'            => array($this, 'get_tool'),
                'permission_callback' => array($this, 'can_access_tools'),
            )
        );

        register_rest_route(
            IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE,
            '/tools/(?P<tool_name>[a-zA-Z0-9_-]+)/run',
            array(
                'methods'             => 'POST',
                'callback'            => array($this, 'run_tool'),
                'permission_callback' => array($this, 'can_run_tool'),
            )
        );
    }

    public function can_run_tool($_request)
    {
        $ibs_webmcp_for_ninja_forms_tool_name = sanitize_text_field(
            $_request['tool_name'] ?? ''
        );

        if (
            ! preg_match(
                '/_(\d+)$/',
                $ibs_webmcp_for_ninja_forms_tool_name,
                $matches
            )
        ) {
            return new WP_Error(
                'invalid_tool',
                'Invalid tool name',
                array('status' => 400)
            );
        }

        $ibs_webmcp_for_ninja_forms_form_id = absint($matches[1]);

        $ibs_webmcp_for_ninja_forms_enabled_forms = get_option(
            IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ENABLED_FORMS,
            array()
        );

        $ibs_webmcp_for_ninja_forms_enabled_forms = array_map(
            'absint',
            (array) $ibs_webmcp_for_ninja_forms_enabled_forms
        );

        if (! in_array($ibs_webmcp_for_ninja_forms_form_id, $ibs_webmcp_for_ninja_forms_enabled_forms, true)) {
            return new WP_Error(
                'form_not_exposed',
                'This form is not exposed as a tool.',
                array('status' => 403)
            );
        }

        return true;
    }

    /**
     * Limit repeated WebMCP submissions by IP and form.
     *
     * @param int $form_id Ninja Forms form ID.
     * @return bool|WP_Error
     */
    private function check_submission_rate_limit($form_id)
    {
        $ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : '';

        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return new WP_Error(
                'ibs_webmcp_invalid_request_source',
                'Unable to verify the request source.',
                array('status' => 400)
            );
        }

        $key = 'ibs_wm_nf_rl_' . hash_hmac(
            'sha256',
            absint($form_id) . '|' . $ip,
            wp_salt('auth')
        );

        $count = (int) get_transient($key);

        if ($count >= 5) {
            return new WP_Error(
                'ibs_webmcp_rate_limit_exceeded',
                'Too many submission attempts. Please try again in 10 minutes.',
                array(
                    'status'      => 429,
                    'retry_after' => 600,
                )
            );
        }

        set_transient(
            $key,
            $count + 1,
            10 * MINUTE_IN_SECONDS
        );

        return true;
    }

    public function run_tool($request)
    {
        $ibs_webmcp_for_ninja_forms_tool_name = sanitize_text_field(
            $request['tool_name']
        );

        preg_match(
            '/_(\d+)$/',
            $ibs_webmcp_for_ninja_forms_tool_name,
            $matches
        );

        $ibs_webmcp_for_ninja_forms_form_id = absint($matches[1] ?? 0);

        if (! $ibs_webmcp_for_ninja_forms_form_id) {
            return new WP_Error(
                'invalid_tool',
                'Invalid tool name',
                array('status' => 400)
            );
        }

        $rate_limit_check = $this->check_submission_rate_limit(
            $ibs_webmcp_for_ninja_forms_form_id
        );

        if (is_wp_error($rate_limit_check)) {
            if (
                'ibs_webmcp_rate_limit_exceeded'
                === $rate_limit_check->get_error_code()
            ) {
                return rest_ensure_response(array(
                    'success' => false,
                    'code'    => 'ibs_webmcp_rate_limit_exceeded',
                    'message' => 'Too many submission attempts. Please wait 10 minutes before trying again.',
                    'retry_after_seconds' => 600,
                ));
            }

            return $rate_limit_check;
        }

        // Reject oversized request bodies before parsing JSON.
        $raw_body = $request->get_body();

        if (strlen($raw_body) > 20 * 1024) {
            return new WP_Error(
                'ibs_webmcp_payload_too_large',
                'Request payload is too large.',
                array('status' => 413)
            );
        }

        $params = $request->get_json_params();

        // A valid request must contain a JSON object.
        if (! is_array($params) || empty($params)) {
            return new WP_Error(
                'ibs_webmcp_invalid_payload',
                'A valid, non-empty JSON object is required.',
                array('status' => 400)
            );
        }

        // Limit the number of submitted properties.
        if (count($params) > 50) {
            return new WP_Error(
                'ibs_webmcp_too_many_fields',
                'Too many submitted fields.',
                array('status' => 413)
            );
        }

        // Reject malformed keys, nested values and excessively long strings.
        foreach ($params as $key => $value) {
            if (
                ! is_string($key)
                || '' === $key
                || sanitize_key($key) !== $key
            ) {
                return new WP_Error(
                    'ibs_webmcp_invalid_field_key',
                    'Invalid form field key.',
                    array('status' => 400)
                );
            }

            if (! is_scalar($value) && null !== $value) {
                return new WP_Error(
                    'ibs_webmcp_invalid_field_value',
                    'Form field values must be simple values.',
                    array('status' => 400)
                );
            }

            if (is_string($value) && strlen($value) > 5000) {
                return new WP_Error(
                    'ibs_webmcp_field_too_long',
                    'A submitted field exceeds the maximum length.',
                    array('status' => 413)
                );
            }
        }

        $executor = new IBS_Webmcp_For_Ninja_Forms_Execute();

        $ibs_webmcp_for_ninja_forms_response = $executor->submit_form(
            $ibs_webmcp_for_ninja_forms_form_id,
            $params
        );

        return rest_ensure_response($ibs_webmcp_for_ninja_forms_response);
    }

    public function can_access_tools($_request)
    {
        return true;
    }

    public function get_tool($request)
    {
        $ibs_webmcp_for_ninja_forms_tool_name = sanitize_text_field(
            $request['tool_name'] ?? ''
        );

        $tools_response = $this->get_tools();
        $tools_data     = $tools_response->get_data();

        $tools = ! empty($tools_data['tools'])
            ? $tools_data['tools']
            : array();

        foreach ($tools as $tool) {
            if (
                ! empty($tool['name'])
                && $tool['name'] === $ibs_webmcp_for_ninja_forms_tool_name
            ) {
                return rest_ensure_response($tool);
            }
        }

        return new WP_Error(
            'tool_not_found',
            'Tool not found.',
            array(
                'status' => 404,
            )
        );
    }


}
