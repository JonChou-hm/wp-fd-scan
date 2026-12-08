<?php

if (! defined('ABSPATH')) {
    exit;
}

class IBS_Webmcp_For_Ninja_Forms_AI_Form_Service
{
    public static function evaluate($ibs_webmcp_for_ninja_forms_form)
    {

        $allowed_required_types = IBS_Webmcp_For_Ninja_Forms::get_supported_fields();

        $blocking_fields = array();

        $ibs_webmcp_for_ninja_forms_form_id = $ibs_webmcp_for_ninja_forms_form->get_id();

        $ibs_webmcp_for_ninja_forms_fields = Ninja_Forms()->form($ibs_webmcp_for_ninja_forms_form_id)->get_fields();

        foreach ($ibs_webmcp_for_ninja_forms_fields as $ibs_webmcp_for_ninja_forms_field) {

            $settings = $ibs_webmcp_for_ninja_forms_field->get_settings();

            $type = isset($settings['type'])
                ? $settings['type']
                : '';

            $required = ! empty($settings['required']);

            $label = isset($settings['label'])
                ? $settings['label']
                : $type;

            $key = isset($settings['key'])
                ? $settings['key']
                : '';

            /*
             * Skip CAPTCHA fields when evaluating WebMCP readiness.
             */
            if (
                IBS_Webmcp_For_Ninja_Forms::is_captcha_or_antispam_field(
                    $type,
                    $key,
                    $label
                )
            ) {
                continue;
            }

            if ($required && ! in_array($type, $allowed_required_types, true)) {
                $blocking_fields[] = array(
                    'label' => $label,
                    'type'  => $type,
                );
            }
        }

        return array(
            'allowed' => empty($blocking_fields),
            'blocking_fields' => $blocking_fields,
        );
    }
}
