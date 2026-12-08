<?php
/**
 * Uninstall Upkyk AssistantAI
 *
 * @package Upkyk_Assistant_AI
 */

// If uninstall is not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete options
$options = array(
    'upkyk_assistant_ai_client_id',
    'upkyk_assistant_ai_color',
    'upkyk_assistant_ai_user_color',
    'upkyk_assistant_ai_font',
    'upkyk_assistant_ai_position',
    'upkyk_assistant_ai_avatar',
    'upkyk_assistant_ai_welcome_message',
    'upkyk_assistant_ai_welcome_delay',
    'upkyk_assistant_ai_enabled',
    'upkyk_assistant_ai_quick_replies',
    'upkyk_assistant_ai_typing_animation'
);

foreach ($options as $option) {
    delete_option($option);
}

// Delete transients
delete_transient('upkyk_assistant_ai_usage_data'); 