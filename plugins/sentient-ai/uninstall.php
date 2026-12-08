<?php
/**
 * Uninstall script for sentientai Assistant plugin
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Only delete data if the user explicitly opted in via the General settings.
// Default (unchecked) preserves all plugin data on uninstall.
// The script ends naturally (no exit) so WordPress can complete plugin file deletion.
if (get_option('sentient_ai_delete_data_on_uninstall', false)) {

global $wpdb;

// Delete custom tables
$sentient_ai_table_name = $wpdb->prefix . 'sentient_ai_logs';
$wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($sentient_ai_table_name) . "`");

$sentient_ai_conversations_table = $wpdb->prefix . 'sentient_ai_conversations';
$wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($sentient_ai_conversations_table) . "`");

$sentient_ai_interactions_table = $wpdb->prefix . 'sentient_ai_interactions';
$wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($sentient_ai_interactions_table) . "`");

$sentient_ai_topics_table = $wpdb->prefix . 'sentient_ai_topics';
$wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($sentient_ai_topics_table) . "`");

$sentient_ai_quality_table = $wpdb->prefix . 'sentient_ai_answer_quality';
$wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($sentient_ai_quality_table) . "`");

$sentient_ai_autopilot_table = $wpdb->prefix . 'sentient_ai_autopilot_log';
$wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($sentient_ai_autopilot_table) . "`");

$sentient_ai_kb_files_table = $wpdb->prefix . 'sentient_ai_kb_files';
$wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($sentient_ai_kb_files_table) . "`");

$sentient_ai_kb_chunks_table = $wpdb->prefix . 'sentient_ai_kb_chunks';
$wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($sentient_ai_kb_chunks_table) . "`");

// Delete KB uploads directory.
$upload_dir = wp_upload_dir();
$kb_dir     = trailingslashit($upload_dir['basedir']) . 'sentientai-kb';
if (is_dir($kb_dir)) {
    $kb_files = glob($kb_dir . '/*');
    if (is_array($kb_files)) {
        foreach ($kb_files as $kb_file) {
            if (is_file($kb_file)) {
                @unlink($kb_file);
            }
        }
    }
    @rmdir($kb_dir);
}

// Delete plugin options
$sentient_ai_option_keys = [
    'sentient_ai_assistant_enabled',
    'sentient_ai_assistant_welcome_message',
    'sentient_ai_assistant_api_key',
    'sentient_ai_ai_provider',
    'sentient_ai_claude_api_key',
    'sentient_ai_claude_model',
    'sentient_ai_gemini_api_key',
    'sentient_ai_gemini_model',
    'sentient_ai_openrouter_api_key',
    'sentient_ai_openrouter_model',
    'sentient_ai_openai_model',
    'sentient_ai_openai_assistant_id',
    'sentient_ai_huggingface_api_key',
    'sentient_ai_huggingface_model',
    'sentient_ai_embedding_model',
    'sentient_ai_embedding_provider',
    'sentient_ai_openrouter_embedding_model',
    'sentient_ai_gemini_embedding_model',
    'sentient_ai_huggingface_embedding_model',
    'sentient_ai_enable_file_logging',
    'sentient_ai_last_training',
    'sentient_ai_context_size',
    'sentient_ai_show_confidence',
    'sentient_ai_show_sources',
    'sentient_ai_escalation_threshold',
    'sentient_ai_empathy_enabled',
    'sentient_ai_show_sentiment',
    'sentient_ai_frustration_threshold',
    'sentient_ai_quick_replies',
    'sentient_ai_learning_enabled',
    'sentient_ai_auto_faq_enabled',
    'sentient_ai_autopilot_enabled',
    'sentient_ai_local_brain_enabled',
    'sentient_ai_privacy_mode',
    'sentient_ai_widget_theme',
    'sentient_ai_primary_color',
    'sentient_ai_header_color',
    'sentient_ai_border_radius',
    'sentient_ai_multilingual_enabled',
    'sentient_ai_default_language',
    'sentient_ai_available_languages',
];

foreach ($sentient_ai_option_keys as $sentient_ai_key) {
    delete_option($sentient_ai_key);
}

} // End: delete data on uninstall opt-in check
