<?php
if (!defined('ABSPATH'))
    exit;

class CF7_Authyo_Google_Sheets
{
    public function __construct()
    {
        add_action('wpcf7_before_send_mail', [$this, 'send_to_google_sheets'], 10, 1);
    }

    /**
     * Capture CF7 submission and send to Google Sheets
     * 
     * @param WPCF7_ContactForm $contact_form
     */
    public function send_to_google_sheets($contact_form)
    {
        $settings = function_exists('authyo_cf7_get_settings') ? authyo_cf7_get_settings() : [];
        $gs_settings = $settings['google_sheets'] ?? [];



        // Check if global integration is enabled
        if (empty($gs_settings['enabled'])) {
            return;
        }

        if (empty($gs_settings['webapp_url'])) {
            return;
        }

        $form_id = $contact_form->id();

        // Check if integration is enabled for this specific form
        if (empty($gs_settings['forms'][$form_id])) {
            return;
        }

        $submission = WPCF7_Submission::get_instance();
        if (!$submission) {
            return;
        }

        $posted_data = $submission->get_posted_data();

        // Remove OTP internal fields
        $exclude_keys = ['cf7_authyo_token', 'cf7_authyo_verified'];
        foreach ($exclude_keys as $key) {
            unset($posted_data[$key]);
        }

        // Add metadata
        $sheet_name = !empty($gs_settings['sheet_names'][$form_id]) ? $gs_settings['sheet_names'][$form_id] : $contact_form->title();
        $metadata = [
            '_sheet_name' => $sheet_name,
            'Form ID' => $form_id,
            'Form Title' => $contact_form->title(),
            'Submission Date' => date_i18n(get_option('date_format')),
            'Submission Time' => date_i18n(get_option('time_format')),
            'Page URL' => isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '',
        ];

        // Build payload: Metadata first, then posted data (mapped or raw)
        $payload = ['_sheet_name' => $sheet_name];
        foreach ($metadata as $k => $v) {
            if ($k !== '_sheet_name')
                $payload[$k] = $v;
        }

        // Apply Field Mapping if available
        $mappings = $gs_settings['mappings'][$form_id] ?? [];
        if (!empty($mappings)) {
            foreach ($posted_data as $key => $val) {
                $new_key = isset($mappings[$key]) && !empty($mappings[$key]) ? $mappings[$key] : $key;
                $payload[$new_key] = $val;
            }
        } else {
            foreach ($posted_data as $key => $val) {
                $payload[$key] = $val;
            }
        }



        // Send to Google Apps Script
        $response = wp_remote_post($gs_settings['webapp_url'], [
            'method' => 'POST',
            'timeout' => 15,
            'redirection' => 5,
            'httpversion' => '1.0',
            'blocking' => true,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'cookies' => [],
        ]);

        if (is_wp_error($response)) {
            // Handle error silently or through plugin logging if added later
        } else {
            $code = wp_remote_retrieve_response_code($response);
            if ($code !== 200) {
                // Handle non-200 code
            }
        }
    }
}
