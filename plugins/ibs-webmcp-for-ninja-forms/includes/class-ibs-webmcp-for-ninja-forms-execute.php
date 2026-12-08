<?php

if (! defined('ABSPATH')) {
    exit;
}

class IBS_Webmcp_For_Ninja_Forms_Execute
{
    private function make_validation_error($code, $message, $field_id, $key, $label, $ibs_webmcp_for_ninja_forms_field_type, $required)
    {
        return array(
            'code'    => $code,
            'message' => $message,
            'field'   => array(
                'id'       => absint($field_id),
                'key'      => $key,
                'label'    => $label,
                'type'     => $ibs_webmcp_for_ninja_forms_field_type,
                'required' => (bool) $required,
            ),
        );
    }

    public function submit_form($ibs_webmcp_for_ninja_forms_form_id, $params)
    {

        if (! function_exists('Ninja_Forms')) {
            return new WP_Error(
                'ninja_forms_missing',
                'Ninja Forms is not active.',
                array('status' => 500)
            );
        }

        $ibs_webmcp_for_ninja_forms_form_id = absint($ibs_webmcp_for_ninja_forms_form_id);
        $params  = is_array($params) ? $params : array();

        $form_model = Ninja_Forms()->form($ibs_webmcp_for_ninja_forms_form_id);
        $ibs_webmcp_for_ninja_forms_form       = $form_model->get();

        $ibs_webmcp_for_ninja_forms_form = Ninja_Forms()->form($ibs_webmcp_for_ninja_forms_form_id)->get();

        $ibs_webmcp_for_ninja_forms_form_title = $ibs_webmcp_for_ninja_forms_form ? $ibs_webmcp_for_ninja_forms_form->get_setting('title') : '';

        $ibs_webmcp_for_ninja_forms_form_title = str_replace('-', '_', sanitize_title($ibs_webmcp_for_ninja_forms_form_title));

        IBS_WebMCP_For_Ninja_Forms_Logger::start_request($params);

        IBS_WebMCP_For_Ninja_Forms_Logger::log(
            sprintf(
                'Submitting form "%s_%d"',
                $ibs_webmcp_for_ninja_forms_form_title,
                $ibs_webmcp_for_ninja_forms_form_id
            )
        );


        if (! $ibs_webmcp_for_ninja_forms_form) {

            IBS_WebMCP_For_Ninja_Forms_Logger::log(
                'Ninja Form not found.',
                'ERROR'
            );

            IBS_WebMCP_For_Ninja_Forms_Logger::log(
                'Ninja Form not found.',
                'RESPONSE'
            );

            return new WP_Error(
                'form_not_found',
                'Ninja Form not found.',
                array('status' => 404)
            );
        }

        $ibs_webmcp_for_ninja_forms_fields = $form_model->get_fields();

        if ($ibs_webmcp_for_ninja_forms_fields instanceof Traversable) {
            $ibs_webmcp_for_ninja_forms_fields = iterator_to_array($ibs_webmcp_for_ninja_forms_fields);
        }

        if (! is_array($ibs_webmcp_for_ninja_forms_fields)) {
            $ibs_webmcp_for_ninja_forms_fields = array();
        }

        /*
 * Build an allowlist of accepted WebMCP fields.
 */
        $allowed_input_keys = array();
        $captcha_input_keys = array();

        $supported_field_types =
            IBS_Webmcp_For_Ninja_Forms::get_supported_fields();

        foreach (
            $ibs_webmcp_for_ninja_forms_fields as $form_field
        ) {
            if (
                ! is_object($form_field)
                || ! method_exists($form_field, 'get_setting')
            ) {
                continue;
            }

            $field_key = sanitize_key(
                $form_field->get_setting('key')
            );

            $field_type = (string) $form_field->get_setting('type');

            $field_label = (string) $form_field->get_setting('label');

            if ('' === $field_key || 'submit' === $field_type) {
                continue;
            }

            /*
             * Recognized CAPTCHA fields may be omitted by WebMCP.
             */
            if (
                IBS_Webmcp_For_Ninja_Forms::is_captcha_or_antispam_field(
                    $field_type,
                    $field_key,
                    $field_label
                )
            ) {
                $captcha_input_keys[] = $field_key;
                continue;
            }

            if (
                in_array(
                    $field_type,
                    $supported_field_types,
                    true
                )
            ) {
                $allowed_input_keys[] = $field_key;
            }
        }

        $allowed_input_keys = array_unique($allowed_input_keys);
        $captcha_input_keys = array_unique($captcha_input_keys);

        /*
         * Reject unexpected input keys and discard CAPTCHA values.
         */
        foreach (array_keys($params) as $submitted_key) {
            if (
                ! is_string($submitted_key)
                || '' === $submitted_key
                || sanitize_key($submitted_key) !== $submitted_key
            ) {
                return new WP_Error(
                    'ibs_webmcp_invalid_field_key',
                    'The request contains an invalid field key.',
                    array('status' => 400)
                );
            }

            if (in_array($submitted_key, $captcha_input_keys, true)) {
                unset($params[$submitted_key]);
                continue;
            }

            if (! in_array($submitted_key, $allowed_input_keys, true)) {
                return new WP_Error(
                    'ibs_webmcp_unexpected_field',
                    'The request contains an unrecognized form field.',
                    array('status' => 400)
                );
            }
        }

        $field_values = array();
        $errors       = array();

        foreach ($ibs_webmcp_for_ninja_forms_fields as $ibs_webmcp_for_ninja_forms_field) {
            if (
                ! is_object($ibs_webmcp_for_ninja_forms_field)
                || ! method_exists($ibs_webmcp_for_ninja_forms_field, 'get_id')
                || ! method_exists($ibs_webmcp_for_ninja_forms_field, 'get_setting')
            ) {
                continue;
            }

            $field_id       = absint($ibs_webmcp_for_ninja_forms_field->get_id());
            $key            = sanitize_key($ibs_webmcp_for_ninja_forms_field->get_setting('key'));
            $label          = (string) $ibs_webmcp_for_ninja_forms_field->get_setting('label');
            $ibs_webmcp_for_ninja_forms_field_type     = (string) $ibs_webmcp_for_ninja_forms_field->get_setting('type');
            $field_required = (bool) $ibs_webmcp_for_ninja_forms_field->get_setting('required');

            if ($ibs_webmcp_for_ninja_forms_field_type === 'submit' || empty($key)) {
                continue;
            }

            /*
            * Skip CAPTCHA fields for WebMCP submissions.
            * Normal browser form behavior remains unchanged.
            */
            if (
                IBS_WebMCP_For_Ninja_Forms::is_captcha_or_antispam_field(
                    $ibs_webmcp_for_ninja_forms_field_type,
                    $key,
                    $label
                )
            ) {
                continue;
            }

            $display_label = $label ? $label : $key;
            $value         = isset($params[$key]) ? $params[$key] : '';

            if (is_array($value) || is_object($value)) {
                $value = wp_json_encode($value);
            }

            $value = (string) $value;

            /*
             * Required validation.
             */
            if ($field_required && '' === trim($value)) {
                $errors[] = $this->make_validation_error(
                    'required_field_missing',
                    sprintf('%s is required.', $display_label),
                    $field_id,
                    $key,
                    $display_label,
                    $ibs_webmcp_for_ninja_forms_field_type,
                    $field_required
                );

                continue;
            }

            /*
             * Skip optional empty fields.
             */
            if ('' === trim($value)) {
                continue;
            }

            /*
             * Email validation.
             */
            if ($ibs_webmcp_for_ninja_forms_field_type === 'email') {
                $value = sanitize_email($value);

                if (! is_email($value)) {
                    $errors[] = $this->make_validation_error(
                        'invalid_email',
                        sprintf(
                            '%s must contain a valid email address.',
                            $display_label
                        ),
                        $field_id,
                        $key,
                        $display_label,
                        $ibs_webmcp_for_ninja_forms_field_type,
                        $field_required
                    );

                    continue;
                }

                /*
                 * Phone validation.
                 */
            } elseif (in_array($ibs_webmcp_for_ninja_forms_field_type, array('phone', 'tel'), true)) {
                $value = sanitize_text_field($value);

                $phone_is_valid = preg_match(
                    '/^\+?[0-9\s().-]+$/',
                    $value
                );

                $digits_only = preg_replace('/\D+/', '', $value);
                $digit_count = strlen($digits_only);

                if (
                    ! $phone_is_valid
                    || $digit_count < 7
                    || $digit_count > 15
                ) {
                    $errors[] = $this->make_validation_error(
                        'invalid_phone',
                        sprintf(
                            '%s must contain a valid phone number.',
                            $display_label
                        ),
                        $field_id,
                        $key,
                        $display_label,
                        $ibs_webmcp_for_ninja_forms_field_type,
                        $field_required
                    );

                    continue;
                }

                /*
                 * Other field types.
                 */
            } else {
                $value = sanitize_textarea_field($value);
            }

            /*
            * Basic anti-spam check for text fields containing excessive links.
            */
            if (
                in_array(
                    $ibs_webmcp_for_ninja_forms_field_type,
                    array('textbox', 'textarea'),
                    true
                )
            ) {
                $url_count = preg_match_all(
                    '~(?:https?://|www\.)[^\s<>"\']+~i',
                    $value
                );

                if (false !== $url_count && $url_count >= 3) {
                    return new WP_Error(
                        'ibs_webmcp_suspicious_links',
                        'This message contains too many links.',
                        array('status' => 422)
                    );
                }
            }

            $field_values[$field_id] = $value;
        }

        /*
         * Return all validation errors together.
         */
        if (! empty($errors)) {

            $ibs_webmcp_for_ninja_forms_response = array(
                'success' => false,
                'message' => 'Please correct the highlighted fields and try again.',
                'errors'  => $errors,
            );

            foreach ($errors as $error) {
                IBS_WebMCP_For_Ninja_Forms_Logger::log(
                    $error['message'],
                    'ERROR'
                );
            }

            IBS_WebMCP_For_Ninja_Forms_Logger::log(
                $ibs_webmcp_for_ninja_forms_response['message'],
                'RESPONSE'
            );

            return $ibs_webmcp_for_ninja_forms_response;
        }

        if (empty($field_values)) {

            $ibs_webmcp_for_ninja_forms_response = array(
                'success' => false,
                'message' => 'No valid form fields were received.',
                'errors'  => array(
                    array(
                        'code'    => 'no_valid_fields',
                        'message' => 'No valid form fields were received.',
                    ),
                ),
            );

            IBS_WebMCP_For_Ninja_Forms_Logger::log(
                $ibs_webmcp_for_ninja_forms_response['message'],
                'ERROR'
            );

            IBS_WebMCP_For_Ninja_Forms_Logger::log(
                $ibs_webmcp_for_ninja_forms_response['message'],
                'RESPONSE'
            );


            return $ibs_webmcp_for_ninja_forms_response;
        }

        /*
        * Prevent identical repeat submissions for two minutes.
        */
        $duplicate_key = '';

        $source_ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : '';

        if (filter_var($source_ip, FILTER_VALIDATE_IP)) {
            $sorted_field_values = $field_values;
            ksort($sorted_field_values);

            $fingerprint_data = array(
                'form_id' => $ibs_webmcp_for_ninja_forms_form_id,
                'ip'      => $source_ip,
                'fields'  => $sorted_field_values,
            );

            $fingerprint_json = wp_json_encode($fingerprint_data);

            if (false !== $fingerprint_json) {
                $duplicate_key = 'ibs_webmcp_dup_' . hash_hmac(
                    'sha256',
                    $fingerprint_json,
                    wp_salt('auth')
                );

                if (get_transient($duplicate_key)) {
                    return array(
                        'success' => false,
                        'code'    => 'ibs_webmcp_duplicate_submission',
                        'message' => 'This form was already submitted recently. Please wait 2 minutes before submitting the same information again.',
                        'retry_after_seconds' => 120,
                    );
                }
            }
        }

        try {
            $submission = new NF_Database_Models_Submission('', $ibs_webmcp_for_ninja_forms_form_id);

            foreach ($field_values as $field_id => $value) {
                $submission->update_field_value($field_id, $value);
            }

            $submission->save();

            if (! empty($duplicate_key)) {
                set_transient(
                    $duplicate_key,
                    1,
                    2 * MINUTE_IN_SECONDS
                );
            }

            IBS_WebMCP_For_Ninja_Forms_Logger::log(
                sprintf(
                    'Form "%s_%d" submitted successfully.',
                    $ibs_webmcp_for_ninja_forms_form_title,
                    $ibs_webmcp_for_ninja_forms_form_id
                ),
                'SUCCESS'
            );

            $ibs_webmcp_for_ninja_forms_response = array(
                'success'       => true,
                'message'       => 'Form submitted successfully.',
                'form_id'       => $ibs_webmcp_for_ninja_forms_form_id,
                'submission_id' => $submission->get_id(),
            );

            IBS_WebMCP_For_Ninja_Forms_Logger::log($ibs_webmcp_for_ninja_forms_response, 'RESPONSE');

            return $ibs_webmcp_for_ninja_forms_response;

        } catch (Exception $e) {

            IBS_WebMCP_For_Ninja_Forms_Logger::log(
                sprintf(
                    '%s in %s:%d',
                    $e->getMessage(),
                    basename($e->getFile()),
                    $e->getLine()
                ),
                'ERROR'
            );


            return new WP_Error(
                'submission_failed',
                'Unable to submit the form. Please try again.',
                array('status' => 500)
            );
        }
    }
}
