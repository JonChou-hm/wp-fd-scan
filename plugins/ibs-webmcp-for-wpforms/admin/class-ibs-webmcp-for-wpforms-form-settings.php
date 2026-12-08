<?php

if (! defined('ABSPATH')) {
    exit;
}

class Ibs_Webmcp_For_Wpforms_Form_Settings
{
    public function __construct()
    {
        add_action(
            'wpforms_form_settings_general',
            array( $this, 'add_settings' )
        );

        add_action(
            'wp_ajax_ibs_webmcp_for_wpforms_evaluate_form',
            array($this, 'ajax_evaluate_form')
        );
    }


    public function add_settings($instance)
    {
        $form_data = $instance->form_data ?? [];

        $ai_check = Ibs_Webmcp_for_wpforms_AI_Form_Service::evaluate($form_data);
        $ai_supported = $ai_check['allowed'];

        $blocking_labels = [];

        if (! empty($ai_check['blocking_fields'])) {

            $blocking_labels = wp_list_pluck(
                $ai_check['blocking_fields'],
                'label'
            );
        }

        wpforms_panel_field(
            'checkbox',
            'settings',
            'ibs_webmcp_for_wpforms_enabled',
            $form_data,
            esc_html__('Allow AI agents to discover and submit this form via WebMCP.', 'ibs-webmcp-for-wpforms'),
            array(
                'tooltip' => esc_html__('When enabled, this form will be auto-converted into a WebMCP tool that AI assistants can call. Only enable this for forms intended for public AI access.', 'ibs-webmcp-for-wpforms'),
            )
        );

        if (!$ai_supported) {

            echo '<div id="webmcpfy-ai-warning">';
            echo '<div class="notice notice-error"  style="margin-top: -10px; padding: 10px; background: #fbeaea; border-left: 4px solid #dc3232; display: inline-block;"">';
            echo '<p style="margin: 0; color: #dc3232; font-weight: 600;">Cannot expose form to AI.</p>';
            echo '<p style="margin: 4px 0 0; font-size: 13px; color: #666; max-width: 500px; line-height:1.5;">';
            echo sprintf(
                'This form contains unsupported required fields: %s. Only Name, Email, Single Line Text, and Paragraph Text fields can be marked as required for AI exposure. Remove the required flag from those fields to enable AI exposure.',
                esc_html(
                    implode(', ', $blocking_labels)
                )
            );
            echo '</p>';
            echo '</div>';
            echo '</div>';
        }

        if (!$ai_supported) {
            add_filter('wpforms_form_data', function ($form_data) {
                $form_data['settings']['ibs_webmcp_for_wpforms_enabled'] = 0;
                return $form_data;
            });
        }
    }

    public function ajax_evaluate_form()
    {
        check_ajax_referer(
            'ibs_webmcp_for_wpforms_nonce',
            'nonce'
        );

        $form_id = absint($_POST['form_id'] ?? 0);

        if (!$form_id) {
            wp_send_json_error();
        }

        $ibs_webmcp_for_wpforms_form = wpforms()->form->get($form_id);

        if (!$ibs_webmcp_for_wpforms_form) {
            wp_send_json_error();
        }

        $form_data = wpforms_decode(
            $ibs_webmcp_for_wpforms_form->post_content
        );

        wp_send_json_success(
            Ibs_Webmcp_for_wpforms_AI_Form_Service::evaluate($form_data)
        );
    }
}
