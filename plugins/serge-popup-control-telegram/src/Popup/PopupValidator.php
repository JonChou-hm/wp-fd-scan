<?php

namespace PopupControl\Popup;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validates and sanitizes raw popup input before it reaches the database.
 * Keeps the "never trust input" boundary in one place.
 */
class PopupValidator
{
    private const ALLOWED_STATUSES = ['draft', 'active', 'inactive'];

    /**
     * @param array $input Raw, untrusted input (e.g. decoded JSON body).
     * @return array|\WP_Error Sanitized data or a WP_Error describing what is wrong.
     */
    public static function validate(array $input)
    {
        $name = isset($input['name']) ? sanitize_text_field((string) $input['name']) : '';
        $title = isset($input['title']) ? sanitize_text_field((string) $input['title']) : '';

        if ($name === '') {
            return new \WP_Error(
                'popup_control_invalid_name',
                __('The field "name" is required.', 'serge-popup-control-telegram'),
                ['status' => 400]
            );
        }

        if ($title === '') {
            return new \WP_Error(
                'popup_control_invalid_title',
                __('The field "title" is required.', 'serge-popup-control-telegram'),
                ['status' => 400]
            );
        }

        $status = (isset($input['status']) && in_array($input['status'], self::ALLOWED_STATUSES, true))
            ? $input['status']
            : 'draft';

        $content_in = (isset($input['content']) && is_array($input['content'])) ? $input['content'] : [];
        $content = [
            'body' => isset($content_in['body']) ? wp_kses_post((string) $content_in['body']) : '',
            'button_text' => isset($content_in['button_text']) ? sanitize_text_field((string) $content_in['button_text']) : '',
            'button_url' => isset($content_in['button_url']) ? esc_url_raw((string) $content_in['button_url']) : '',
        ];

        $rules_in = (isset($input['display_rules']) && is_array($input['display_rules'])) ? $input['display_rules'] : [];
        $pages = [];
        if (isset($rules_in['pages']) && is_array($rules_in['pages'])) {
            foreach ($rules_in['pages'] as $page) {
                $page = sanitize_text_field((string) $page);
                if ($page !== '') {
                    $pages[] = $page;
                }
            }
        }

        $display_rules = [
            'pages' => $pages,
            'delay_seconds' => isset($rules_in['delay_seconds']) ? max(0, (int) $rules_in['delay_seconds']) : 0,
            'exit_intent' => !empty($rules_in['exit_intent']),
        ];

        return compact('name', 'title', 'status', 'content', 'display_rules');
    }
}
