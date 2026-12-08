<?php

if (! defined('ABSPATH')) {
    exit;
}

class Ibs_Webmcp_For_Wpforms_Execute
{
    public function __construct()
    {
        add_action(
            'rest_api_init',
            array( $this, 'register_routes' )
        );
    }

    public function register_routes()
    {
        register_rest_route(
            IBS_WEBMCP_FOR_WPFORMS_API_NAMESPACE,
            '/execute',
            array(
                'methods' => ['POST'],
                'callback' => array(
                    $this,
                    'execute_tool'
                ),
                'permission_callback' => '__return_true', // Public endpoint. Access is restricted by form exposure validation inside execute_tool().
            )
        );
    }

    public function execute_tool($request)
    {

        $params = $request->get_json_params();

        if (empty($params) || ! is_array($params)) {

            return new WP_Error(
                'invalid_request',
                'Invalid request body.',
                array(
                    'status' => 400,
                )
            );
        }

        $tool = $params['tool'] ?? '';

        $arguments = $params['arguments'] ?? array();

        if (empty($tool)) {

            return new WP_Error(
                'missing_tool',
                'Tool name missing',
                array(
                    'status' => 400,
                )
            );
        }


        $form_id = 0;

        $forms = wpforms()->form->get();

        if (! empty($forms)) {
            foreach ($forms as $form) {
                if (empty($form->ID) || empty($form->post_content)) {
                    continue;
                }

                $form_data = wpforms_decode($form->post_content);

                // Only consider forms enabled for WebMCP.
                if (
                    empty($form_data['settings']['ibs_webmcp_for_wpforms_enabled']) ||
                    empty($form_data['fields'])
                ) {
                    continue;
                }

                $ai_check =
                    Ibs_Webmcp_for_wpforms_AI_Form_Service::evaluate(
                        $form_data
                    );

                if (empty($ai_check['allowed'])) {
                    continue;
                }

                // Generate the tool name using the existing naming format.
                $candidate_name = str_replace(
                    '-',
                    '_',
                    sanitize_title($form->post_title)
                );

                if ($candidate_name !== $tool) {
                    continue;
                }

                // Do not guess if multiple forms have the same name.
                if ($form_id !== 0) {
                    return new WP_Error(
                        'ambiguous_tool',
                        'Multiple eligible forms have the same tool name.',
                        array('status' => 409)
                    );
                }

                $form_id = absint($form->ID);
            }
        }

        if (! $form_id) {
            return new WP_Error(
                'invalid_tool',
                'No eligible form matches this tool name.',
                array('status' => 404)
            );
        }


        if (! $this->is_form_exposed_to_ai($form_id)) {

            Ibs_Webmcp_For_Wpforms_Logger::log(
                '[error] Attempted submission of non-exposed form #' . $form_id
            );

            return new WP_Error(
                'form_not_exposed',
                'This form is not enabled for AI submission.',
                array(
                    'status' => 403,
                )
            );
        }



        return $this->submit_form(
            $form_id,
            $arguments
        );
    }

    private function is_form_exposed_to_ai($form_id)
    {
        $form = wpforms()->form->get($form_id);

        if (! $form) {
            return false;
        }

        $form_data = wpforms_decode(
            $form->post_content
        );

        return ! empty(
            $form_data['settings']['ibs_webmcp_for_wpforms_enabled']
        );
    }

    private function check_submission_rate_limit($form_id)
    {
        $ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : 'unknown';

        $key_base = 'webmcpfy_submit_' . md5($ip . '|' . absint($form_id));

        $cooldown_key = $key_base . '_cooldown';
        $attempt_key  = $key_base . '_attempts';

        if (get_transient($cooldown_key)) {
            return array(
                'success' => false,
                'code'    => 'submission_rate_limited',
                'message' => 'Please wait before submitting this form again.',
            );
        }

        $attempts = (int) get_transient($attempt_key);

        if ($attempts >= 5) {
            return array(
                'success' => false,
                'code'    => 'submission_rate_limited',
                'message' => 'Too many submission attempts. Please try again later.',
            );
        }

        set_transient(
            $attempt_key,
            $attempts + 1,
            5 * MINUTE_IN_SECONDS
        );

        return true;
    }


    public function submit_form($form_id, $arguments)
    {

        $rate_limit = $this->check_submission_rate_limit($form_id);

        if (is_array($rate_limit) && isset($rate_limit['success']) && false === $rate_limit['success']) {
            return $rate_limit;
        }

        $form = wpforms()->form->get($form_id);


        if (! $form) {

            return new WP_Error(
                'form_not_found',
                'Form not found',
                array(
                    'status' => 404,
                )
            );

        }


        $form_data = wpforms_decode(
            $form->post_content
        );


        $form_data['id'] = $form_id;

        Ibs_Webmcp_For_Wpforms_Logger::log(
            '[info] Form parameters before mapping: ' .
            wp_json_encode($arguments)
        );


        $missing_fields = array();
        $invalid_emails = array();

        /*
         * Validate fields
         */
        foreach ($form_data['fields'] as $field) {

            if (empty($field['label'])) {
                continue;
            }

            $key = sanitize_key(
                $field['label']
            );

            $type = $field['type'] ?? '';


            if (
                ! empty($field['required']) &&
                (
                    ! isset($arguments[$key]) ||
                    trim($arguments[$key]) === ''
                )
            ) {
                $missing_fields[] = $field['label'];
            }


            if (
                $type === 'email' &&
                isset($arguments[$key]) &&
                ! is_email($arguments[$key])
            ) {
                $invalid_emails[] = $field['label'];
            }
        }


        if (! empty($missing_fields)) {
            return new WP_Error(
                'required_fields_missing',
                'Required fields missing: ' . implode(', ', $missing_fields),
                array(
                    'status' => 400,
                )
            );
        }


        if (! empty($invalid_emails)) {
            return new WP_Error(
                'invalid_email',
                'Invalid email fields: ' . implode(', ', $invalid_emails),
                array(
                    'status' => 400,
                )
            );
        }


        /*
         * Prepare raw WPForms fields
         */
        $entry_fields = array();
        foreach ($form_data['fields'] as $field) {
            if (empty($field['label'])) {
                continue;
            }
            $key = sanitize_key(
                $field['label']
            );
            if (! isset($arguments[$key])) {
                continue;
            }
            $entry_fields[$field['id']] = $arguments[$key];
        }

        /*
         * Create WPForms entry
         */
        $entry = array(
            'id'     => $form_id,
            'fields' => $entry_fields,
        );

        /*
         * Format fields using WPForms
         */
        $process = wpforms()->process;

        $process->errors   = array();
        $process->fields   = array();
        $process->entry_id = 0;

        $form_data['created'] = $form->post_date;

        foreach ($form_data['fields'] as $field) {

            $field_id   = $field['id'];
            $field_type = $field['type'];

            $field_submit = isset(
                $entry['fields'][$field_id]
            )
                ? $entry['fields'][$field_id]
                : '';

            do_action(
                "wpforms_process_format_{$field_type}",
                $field_id,
                $field_submit,
                $form_data
            );
        }

        /*
         * Run WPForms processing hooks
         */
        $process->fields = apply_filters(
            'wpforms_process_filter',
            $process->fields,
            $entry,
            $form_data
        );

        do_action(
            'wpforms_process',
            $process->fields,
            $entry,
            $form_data
        );

        do_action(
            "wpforms_process_{$form_id}",
            $process->fields,
            $entry,
            $form_data
        );

        $process->fields = apply_filters(
            'wpforms_process_after_filter',
            $process->fields,
            $entry,
            $form_data
        );


        /*
         * Save entry
         */
        try {
            $result = $process->entry_save(
                $process->fields,
                $entry,
                $form_id,
                $form_data
            );

        } catch (Throwable $e) {

            Ibs_Webmcp_For_Wpforms_Logger::log(
                'Entry Save Error: ' . $e->getMessage()
            );

            return new WP_Error(
                'submission_failed',
                $e->getMessage(),
                array(
                    'status' => 500,
                )
            );
        }

        try {
            $process->entry_id = $result;
            $process->entry_email(
                $process->fields,
                $entry,
                $form_data,
                $result
            );
        } catch (Throwable $e) {

            Ibs_Webmcp_For_Wpforms_Logger::log(
                'Email Notification Error: ' . $e->getMessage()
            );

        }

        $ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(
                wp_unslash($_SERVER['REMOTE_ADDR'])
            )
            : 'unknown';

        $cooldown_key = 'webmcpfy_submit_' . md5(
            $ip . '|' . absint($form_id)
        ) . '_cooldown';

        set_transient(
            $cooldown_key,
            1,
            MINUTE_IN_SECONDS
        );

        $form_name = str_replace(
            ' ',
            '_',
            $form->post_title
        );

        Ibs_Webmcp_For_Wpforms_Logger::log(
            sprintf(
                '[info] WPForms "%s" submitted successfully.',
                $form_name
            )
        );

        $success_message = 'Form submitted successfully';

        if (
            ! empty($form_data['settings']['confirmations'])
        ) {

            $confirmation = reset(
                $form_data['settings']['confirmations']
            );


            if (! empty($confirmation['message'])) {

                $success_message = wp_strip_all_tags(
                    $confirmation['message']
                );

            }
        }

        return array(
            'success'   => true,
            'form_name' => $form_name,
            'message'   => $success_message,
        );

    }
}
