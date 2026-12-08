<?php

if (!defined('ABSPATH')) {
    exit;
}

class Ibs_Webmcp_for_wpforms_AI_Form_Service
{
    public static function evaluate($form_data)
    {
        $result = [
            'allowed' => true,
            'reason' => '',
            'blocking_fields' => []
        ];

        if (empty($form_data['fields'])) {
            return [
                'allowed' => false,
                'reason' => 'No fields found',
                'blocking_fields' => []
            ];
        }

        $allowed_required_fields = [
            'text',      // Single Line Text
            'textarea',  // Paragraph Text
            'name',
            'email',
        ];

        foreach ($form_data['fields'] as $ibs_webmcp_for_wpforms_field) {

            $type = $ibs_webmcp_for_wpforms_field['type']
                ?? ($ibs_webmcp_for_wpforms_field['input_type'] ?? '');

            $required = ! empty(
                $ibs_webmcp_for_wpforms_field['required']
            );

            if (
                $required &&
                ! in_array(
                    $type,
                    $allowed_required_fields,
                    true
                )
            ) {

                $result['allowed'] = false;

                $result['blocking_fields'][] = [
                    'label' => $ibs_webmcp_for_wpforms_field['label'] ?? 'Unknown',
                    'type'  => $type,
                ];
            }
        }

        if (! $result['allowed']) {

            $result['reason'] =
                'Only Name, Email, Single Line Text, and Paragraph Text fields can be marked as required for AI exposure.';
        }

        return $result;
    }
}
