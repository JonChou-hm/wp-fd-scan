<?php

if (!defined('ABSPATH')) {
    exit;
}

class Ibs_Webmcp_For_Wpforms_API
{
    public function __construct()
    {
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    public function can_access_tools($request)
    {
        if (!function_exists('wpforms')) {
            return new WP_Error(
                'wpforms_missing',
                __('WPForms is not active.', 'ibs-webmcp-for-wpforms'),
                ['status' => 500]
            );
        }

        return true;
    }

    public function register_routes()
    {

        register_rest_route(
            IBS_WEBMCP_FOR_WPFORMS_API_NAMESPACE,
            '/tools',
            array(
                'methods' => 'GET',
                'callback' => array(
                    $this,
                    'get_tools'
                ),
                'permission_callback' => [$this, 'can_access_tools'],
            )
        );

        register_rest_route(
            IBS_WEBMCP_FOR_WPFORMS_API_NAMESPACE,
            '/manifest',
            array(
                'methods' => 'GET',
                'callback' => array(
                    $this,
                    'get_manifest'
                ),
                'permission_callback' => [$this, 'can_access_tools'],
            )
        );

        register_rest_route(
            IBS_WEBMCP_FOR_WPFORMS_API_NAMESPACE,
            '/tools/(?P<tool_name>[a-zA-Z0-9_-]+)',
            [
                'methods' => 'GET',
                'callback' => [$this, 'get_tool'],
                'permission_callback' => [$this, 'can_access_tools'],
            ]
        );



        register_rest_route(
            IBS_WEBMCP_FOR_WPFORMS_API_NAMESPACE,
            '/tools/(?P<tool_name>[a-zA-Z0-9_-]+)/run',
            [
                'methods' => 'POST',
                'callback' => [$this, 'run_tool'],
                'permission_callback' => [$this, 'can_run_tool'],
            ]
        );

    }

    public function get_tool($request)
    {
        $ibs_webmcp_for_wpforms_tool_name = sanitize_text_field(
            $request['tool_name']
        );

        $tools_response = $this->get_tools();

        $tools_data = $tools_response->get_data();

        if (empty($tools_data['tools'])) {

            return new WP_Error(
                'tool_not_found',
                'No tools found.',
                array(
                    'status' => 404,
                )
            );
        }

        foreach ($tools_data['tools'] as $tool) {

            if ($tool['name'] === $ibs_webmcp_for_wpforms_tool_name) {

                return rest_ensure_response(
                    $tool
                );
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


    public function run_tool($request)
    {
        $ibs_webmcp_for_wpforms_tool_name = sanitize_text_field(
            $request['tool_name']
        );

        $params = $request->get_json_params();


        $form_id = 0;

        $forms = wpforms()->form->get();

        if (!empty($forms)) {
            foreach ($forms as $form) {
                if (empty($form->ID) || empty($form->post_content)) {
                    continue;
                }

                $form_data = wpforms_decode($form->post_content);

                if (
                    empty($form_data['settings']['ibs_webmcp_for_wpforms_enabled']) ||
                    empty($form_data['fields'])
                ) {
                    continue;
                }

                $ai_check =
                    Ibs_Webmcp_for_Wpforms_AI_Form_Service::evaluate(
                        $form_data
                    );

                if (empty($ai_check['allowed'])) {
                    continue;
                }

                $candidate_name = str_replace(
                    '-',
                    '_',
                    sanitize_title($form->post_title)
                );

                if ($candidate_name !== $ibs_webmcp_for_wpforms_tool_name) {
                    continue;
                }

                if ($form_id !== 0) {
                    return new WP_Error(
                        'ambiguous_tool',
                        'Multiple forms have the same tool name.',
                        array('status' => 409)
                    );
                }

                $form_id = absint($form->ID);
            }
        }

        if (!$form_id) {
            return new WP_Error(
                'invalid_tool',
                'No eligible form matches this tool name.',
                array('status' => 404)
            );
        }


        $executor = new Ibs_Webmcp_For_Wpforms_Execute();

        return $executor->submit_form(
            $form_id,
            $params
        );
    }

    public function can_run_tool($_request)
    {
        $ibs_webmcp_for_wpforms_tool_name = sanitize_text_field(
            $_request['tool_name'] ?? ''
        );


        $ibs_webmcp_for_wpforms_form = null;

        $forms = wpforms()->form->get();

        if (!empty($forms)) {
            foreach ($forms as $form) {
                if (empty($form->ID) || empty($form->post_content)) {
                    continue;
                }

                $form_data = wpforms_decode($form->post_content);

                // Only consider forms enabled for WebMCP.
                if (
                    empty(
                    $form_data['settings']['ibs_webmcp_for_wpforms_enabled']
                ) ||
                    empty($form_data['fields'])
                ) {
                    continue;
                }

                $ai_check =
                    Ibs_Webmcp_For_Wpforms_AI_Form_Service::evaluate(
                        $form_data
                    );

                if (empty($ai_check['allowed'])) {
                    continue;
                }

                // Generate the same name used in get_tools().
                $candidate_name = str_replace(
                    '-',
                    '_',
                    sanitize_title($form->post_title)
                );

                if ($candidate_name !== $ibs_webmcp_for_wpforms_tool_name) {
                    continue;
                }

                // Avoid selecting the wrong form if names are duplicated.
                if ($ibs_webmcp_for_wpforms_form !== null) {
                    return new WP_Error(
                        'ambiguous_tool',
                        'Multiple forms have this tool name. Please use unique form titles.',
                        ['status' => 409]
                    );
                }

                $ibs_webmcp_for_wpforms_form = $form;
            }
        }

        if ($ibs_webmcp_for_wpforms_form === null) {
            return new WP_Error(
                'form_not_found',
                'No eligible form matches this tool name.',
                ['status' => 404]
            );
        }

        $form_id = absint($ibs_webmcp_for_wpforms_form->ID);


        if (!$ibs_webmcp_for_wpforms_form) {
            return new WP_Error(
                'form_not_found',
                'Form not found',
                ['status' => 404]
            );
        }

        $form_data = wpforms_decode(
            $ibs_webmcp_for_wpforms_form->post_content
        );

        if (
            empty(
            $form_data['settings']['ibs_webmcp_for_wpforms_enabled']
        )
        ) {
            return new WP_Error(
                'form_not_exposed',
                'This form is not exposed as a tool.',
                ['status' => 403]
            );
        }

        return true;
    }

    private function get_field_description($ibs_webmcp_for_wpforms_field)
    {
        // Use WPForms field description first if available.
        if (!empty($ibs_webmcp_for_wpforms_field['description'])) {
            return wp_strip_all_tags($ibs_webmcp_for_wpforms_field['description']);
        }

        $type = strtolower($ibs_webmcp_for_wpforms_field['type'] ?? '');
        $label = strtolower(trim($ibs_webmcp_for_wpforms_field['label'] ?? ''));
        $format = strtolower($ibs_webmcp_for_wpforms_field['format'] ?? '');

        // WPForms field type based descriptions.
        switch ($type) {

            case 'name':
                if ($format === 'simple') {
                    return 'The person\'s full name.';
                }

                return 'The person\'s first and last name.';

            case 'email':
                return 'A valid email address for communication and follow-up.';

            case 'phone':
                return 'A contact phone number, including country code if available.';

            case 'website':
                return 'A website URL, including https:// if applicable.';

            case 'address':
                return 'A complete mailing or business address.';

            case 'textarea':
                return 'Detailed message, inquiry, feedback, or request.';

            case 'number':
                return 'A numeric value.';

            case 'date-time':
                return 'A valid date and/or time value.';
        }

        // Label based fallback.
        if (str_contains($label, 'email')) {
            return 'A valid email address for communication and follow-up.';
        }

        if (str_contains($label, 'first name')) {
            return 'First name of the person.';
        }

        if (str_contains($label, 'last name')) {
            return 'Last name of the person.';
        }

        if (str_contains($label, 'name')) {
            return 'Full name of the person submitting the form.';
        }

        if (
            str_contains($label, 'phone') ||
            str_contains($label, 'mobile')
        ) {
            return 'A contact phone number, including country code if available.';
        }

        if (
            str_contains($label, 'company') ||
            str_contains($label, 'organization')
        ) {
            return 'The company or organization name.';
        }

        if (
            str_contains($label, 'message') ||
            str_contains($label, 'comment')
        ) {
            return 'The main message, inquiry, or request being submitted.';
        }

        if (
            str_contains($label, 'website') ||
            str_contains($label, 'url')
        ) {
            return 'A website URL, including https:// if applicable.';
        }

        if (str_contains($label, 'address')) {
            return 'A complete mailing or business address.';
        }

        if (str_contains($label, 'subject')) {
            return 'The subject or reason for the inquiry.';
        }

        return sprintf(
            'The value for the %s field.',
            $ibs_webmcp_for_wpforms_field['label'] ?? 'field'
        );
    }

    private function get_form_description($ibs_webmcp_for_wpforms_form, $form_data)
    {
        // Use form description if available.
        if (!empty($form_data['settings']['description'])) {

            return sprintf(
                'Use this tool to submit the %s. %s',
                sanitize_text_field($ibs_webmcp_for_wpforms_form->post_title),
                wp_strip_all_tags(
                    $form_data['settings']['description']
                )
            );
        }

        $field_labels = array();

        $ibs_webmcp_for_wpforms_supported_fields = [
            'name',
            'email',
            'text',
            'textarea',
        ];

        if (empty($form_data['fields'])) {
            return sprintf(
                'Use this tool to submit the %s.',
                sanitize_text_field($ibs_webmcp_for_wpforms_form->post_title)
            );
        }

        foreach ($form_data['fields'] as $ibs_webmcp_for_wpforms_field) {

            if (
                !in_array(
                    $ibs_webmcp_for_wpforms_field['type'] ?? '',
                    $ibs_webmcp_for_wpforms_supported_fields,
                    true
                )
            ) {
                continue;
            }

            $label = trim(
                $ibs_webmcp_for_wpforms_field['label'] ?? ''
            );

            if (empty($label)) {
                continue;
            }

            $field_labels[] = sanitize_text_field(
                $label
            );
        }

        if (empty($field_labels)) {
            return sprintf(
                'Use this tool to submit the %s.',
                sanitize_text_field($ibs_webmcp_for_wpforms_form->post_title)
            );
        }

        return sprintf(
            'Use this tool to submit the %s. This form collects: %s.',
            sanitize_text_field($ibs_webmcp_for_wpforms_form->post_title),
            implode(', ', array_slice($field_labels, 0, 10))
        );
    }

    public function get_tools()
    {
        $tools = array();
        $forms = wpforms()->form->get();
        if (empty($forms)) {
            return rest_ensure_response(
                array(
                    'schema_version' => '1.0',
                    'name' => get_bloginfo('name'),
                    'description' => get_bloginfo('description'),
                    'tools' => array(),
                )
            );
        }

        foreach ($forms as $ibs_webmcp_for_wpforms_form) {

            $form_data = wpforms_decode(
                $ibs_webmcp_for_wpforms_form->post_content
            );

            if (
                empty(
                $form_data['settings']['ibs_webmcp_for_wpforms_enabled']
            )
            ) {
                continue;
            }

            if (empty($form_data['fields'])) {
                continue;
            }

            $ai_check = Ibs_Webmcp_for_wpforms_AI_Form_Service::evaluate($form_data);

            if (!$ai_check['allowed']) {
                continue;
            }

            $properties = array();
            $required = array();

            $ibs_webmcp_for_wpforms_supported_fields = [
                'name',
                'email',
                'text',
                'textarea',
            ];

            foreach ($form_data['fields'] as $ibs_webmcp_for_wpforms_field) {

                if (
                    !in_array(
                        $ibs_webmcp_for_wpforms_field['type'] ?? '',
                        $ibs_webmcp_for_wpforms_supported_fields,
                        true
                    )
                ) {
                    continue;
                }

                if (empty($ibs_webmcp_for_wpforms_field['id'])) {
                    continue;
                }

                $field_name = sanitize_key(
                    $ibs_webmcp_for_wpforms_field['label'] ?? ('field_' . $ibs_webmcp_for_wpforms_field['id'])
                );

                if (empty($field_name)) {
                    $field_name = 'field_' . $ibs_webmcp_for_wpforms_field['id'];
                }

                if (isset($properties[$field_name])) {
                    $field_name .= '_' . $ibs_webmcp_for_wpforms_field['id'];
                }

                $property = array(
                    'type' => 'string',
                    'title' => sanitize_text_field($ibs_webmcp_for_wpforms_field['label'] ?? ''),
                    'description' => $this->get_field_description($ibs_webmcp_for_wpforms_field),
                );

                // Prefer WPForms field type.
                if (!empty($ibs_webmcp_for_wpforms_field['type'])) {

                    switch ($ibs_webmcp_for_wpforms_field['type']) {

                        case 'email':
                            $property['format'] = 'email';
                            break;

                        case 'phone':
                            $property['format'] = 'tel';
                            break;

                        case 'website':
                            $property['format'] = 'uri';
                            break;
                    }
                }

                // Fallback to label detection if type is unavailable.
                $label = strtolower($ibs_webmcp_for_wpforms_field['label'] ?? '');

                if (
                    empty($property['format']) &&
                    str_contains($label, 'email')
                ) {
                    $property['format'] = 'email';
                }

                if (
                    empty($property['format']) &&
                    (
                        str_contains($label, 'phone') ||
                        str_contains($label, 'mobile')
                    )
                ) {
                    $property['format'] = 'tel';
                }

                if (
                    empty($property['format']) &&
                    (
                        str_contains($label, 'website') ||
                        str_contains($label, 'url')
                    )
                ) {
                    $property['format'] = 'uri';
                }

                $properties[$field_name] = $property;

                if (!empty($ibs_webmcp_for_wpforms_field['required'])) {
                    $required[] = $field_name;
                }
            }

            $tools[] = array(
                'name' => str_replace(
                    '-',
                    '_',
                    sanitize_title(
                        $ibs_webmcp_for_wpforms_form->post_title
                    )
                ),
                'description' => $this->get_form_description(
                    $ibs_webmcp_for_wpforms_form,
                    $form_data
                ),
                'inputSchema' => array(
                    'type' => 'object',
                    'properties' => $properties,
                    'required' => $required,
                ),
            );
        }

        return rest_ensure_response(
            array(
                'schema_version' => '1.0',
                'name' => get_bloginfo('name'),
                'description' => get_bloginfo('description'),
                'tools' => $tools,
            )
        );
    }

    public function get_exposed_forms_count()
    {
        $count = 0;

        $forms = wpforms()->form->get();

        if (empty($forms)) {
            return 0;
        }

        foreach ($forms as $ibs_webmcp_for_wpforms_form) {

            $form_data = wpforms_decode(
                $ibs_webmcp_for_wpforms_form->post_content
            );

            if (
                empty(
                $form_data['settings']['ibs_webmcp_for_wpforms_enabled']
            )
            ) {
                continue;
            }

            if (empty($form_data['fields'])) {
                continue;
            }

            $ai_check = Ibs_Webmcp_for_wpforms_AI_Form_Service::evaluate(
                $form_data
            );

            if (!$ai_check['allowed']) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    public function get_exposed_forms()
    {
        $results = [];

        $forms = wpforms()->form->get();

        if (empty($forms)) {
            return $results;
        }

        foreach ($forms as $ibs_webmcp_for_wpforms_form) {

            $form_data = wpforms_decode(
                $ibs_webmcp_for_wpforms_form->post_content
            );

            $ai_check = Ibs_Webmcp_for_wpforms_AI_Form_Service::evaluate(
                $form_data
            );

            if (!$ai_check['allowed']) {
                continue;
            }

            if (
                empty(
                $form_data['settings']['ibs_webmcp_for_wpforms_enabled']
            )
            ) {
                continue;
            }

            $fields = [];

            if (!empty($form_data['fields'])) {

                foreach ($form_data['fields'] as $ibs_webmcp_for_wpforms_field) {

                    $fields[] = [
                        'label' => $ibs_webmcp_for_wpforms_field['label'] ?? '',
                        'type' => $ibs_webmcp_for_wpforms_field['type'] ?? '',
                        'required' => $ibs_webmcp_for_wpforms_field['required'] ?? '',
                    ];
                }
            }

            $results[] = [
                'id' => $ibs_webmcp_for_wpforms_form->ID,
                'title' => $ibs_webmcp_for_wpforms_form->post_title,
                'fields' => $fields,
            ];
        }

        return $results;
    }

    public function refresh_cache()
    {
        // delete_transient('ibs_webmcp_for_wpforms_cache');
        $ibs_webmcp_for_wpforms_cache = false;

        $page = isset($_GET['page'])
            ? sanitize_text_field(wp_unslash($_GET['page']))
            : '';

        $refreshed = isset($_GET['refreshed']);

        if (
            'ibs-webmcp-for-wpforms' === $page &&
            $refreshed
        ) {

            check_admin_referer(
                'webmcpfy_refresh_cache'
            );

            $forms = $this->get_exposed_forms();


            $ibs_webmcp_for_wpforms_cache = set_transient(
                'ibs_webmcp_for_wpforms_cache',
                $forms,
                DAY_IN_SECONDS
            );

        }
        return $ibs_webmcp_for_wpforms_cache;
    }

    public function get_manifest()
    {
        $tools_response = $this->get_tools();

        $tools_data = $tools_response->get_data();

        return rest_ensure_response(
            array(
                'name' => 'IBS WebMCP for WPForms',
                'version' => '1.0.8',
                'description' => 'WPForms tools exposed for AI agents.',
                'tools' => $tools_data['tools'],
            )
        );
    }
}
