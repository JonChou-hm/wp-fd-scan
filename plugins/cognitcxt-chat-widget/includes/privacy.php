<?php
/**
 * WordPress core privacy hooks for personal data stored by this plugin.
 * Feedback posted through cognitcxt/log-feedback is linked to a customer by
 * the _user_id meta written in includes/mcp-abilities.php.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('wp_privacy_personal_data_exporters', 'cognitcxt_privacy_register_exporters');
add_filter('wp_privacy_personal_data_erasers', 'cognitcxt_privacy_register_erasers');

function cognitcxt_privacy_register_exporters(array $exporters): array
{
    $exporters['cognitcxt-feedback'] = [
        'exporter_friendly_name' => __('Cognitcxt feedback and complaints', 'cognitcxt-chat-widget'),
        'callback' => 'cognitcxt_privacy_export_feedback',
    ];
    return $exporters;
}

function cognitcxt_privacy_register_erasers(array $erasers): array
{
    $erasers['cognitcxt-feedback'] = [
        'eraser_friendly_name' => __('Cognitcxt feedback and complaints', 'cognitcxt-chat-widget'),
        'callback' => 'cognitcxt_privacy_erase_feedback',
    ];
    return $erasers;
}

function cognitcxt_privacy_user_from_email(string $email_address): ?WP_User
{
    $email_address = trim($email_address);
    if ($email_address === '' || !is_email($email_address)) {
        return null;
    }

    $user = get_user_by('email', $email_address);
    return $user instanceof WP_User ? $user : null;
}

function cognitcxt_privacy_feedback_query(int $user_id): WP_Query
{
    // shortcut: all feedback is loaded in one request; add paging if a store accumulates thousands of entries.
    return new WP_Query([
        'post_type' => 'cognitcxt_feedback',
        'post_status' => ['publish', 'trash'],
        'meta_key' => '_user_id',
        'meta_value' => $user_id,
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'orderby' => 'ID',
        'order' => 'ASC',
    ]);
}

function cognitcxt_privacy_export_feedback(string $email_address, int $page): array
{
    $user = cognitcxt_privacy_user_from_email($email_address);
    if (!$user) {
        return ['data' => [], 'done' => true];
    }

    $query = cognitcxt_privacy_feedback_query((int) $user->ID);
    $group_label = __('Cognitcxt feedback and complaints', 'cognitcxt-chat-widget');
    $data = [];

    foreach ($query->posts as $post_id) {
        $post_id = (int) $post_id;
        $data[] = [
            'group_id' => 'cognitcxt-feedback',
            'group_label' => $group_label,
            'item_id' => 'feedback-' . $post_id,
            'data' => [
                [
                    'name' => __('Feedback title', 'cognitcxt-chat-widget'),
                    'value' => get_the_title($post_id),
                ],
                [
                    'name' => __('Message', 'cognitcxt-chat-widget'),
                    'value' => get_post_field('post_content', $post_id),
                ],
                [
                    'name' => __('Type', 'cognitcxt-chat-widget'),
                    'value' => (string) get_post_meta($post_id, '_feedback_type', true),
                ],
                [
                    'name' => __('Order ID', 'cognitcxt-chat-widget'),
                    'value' => (string) get_post_meta($post_id, '_order_id', true),
                ],
                [
                    'name' => __('Submitted at', 'cognitcxt-chat-widget'),
                    'value' => (string) get_post_meta($post_id, '_submitted_at', true),
                ],
            ],
        ];
    }

    $phone = get_user_meta((int) $user->ID, 'cognitcxt_phone_e164', true);
    if ($phone !== '') {
        $data[] = [
            'group_id' => 'cognitcxt-whatsapp',
            'group_label' => __('Cognitcxt WhatsApp number', 'cognitcxt-chat-widget'),
            'item_id' => 'whatsapp-' . (int) $user->ID,
            'data' => [
                [
                    'name' => __('Phone number (E.164)', 'cognitcxt-chat-widget'),
                    'value' => (string) $phone,
                ],
            ],
        ];
    }

    $sessions = get_user_meta((int) $user->ID, 'cognitcxt_mcp_sessions', true);
    $open_on_load = get_user_meta((int) $user->ID, 'cognitcxt_open_on_load', true);
    if (!empty($sessions) || !empty($open_on_load)) {
        $session_data = [];
        if (!empty($sessions)) {
            $session_data[] = [
                'name' => __('MCP sessions', 'cognitcxt-chat-widget'),
                'value' => is_array($sessions) ? wp_json_encode($sessions) : (string) $sessions,
            ];
        }
        if (!empty($open_on_load)) {
            $session_data[] = [
                'name' => __('Chat open on load', 'cognitcxt-chat-widget'),
                'value' => (string) $open_on_load,
            ];
        }
        $data[] = [
            'group_id' => 'cognitcxt-sessions',
            'group_label' => __('Cognitcxt chat sessions', 'cognitcxt-chat-widget'),
            'item_id' => 'sessions-' . (int) $user->ID,
            'data' => $session_data,
        ];
    }

    return ['data' => $data, 'done' => true];
}

function cognitcxt_privacy_erase_feedback(string $email_address, int $page): array
{
    $user = cognitcxt_privacy_user_from_email($email_address);
    if (!$user) {
        return [
            'items_removed' => false,
            'items_retained' => false,
            'messages' => [],
            'erasure_count' => 0,
            'done' => true,
        ];
    }

    $query = cognitcxt_privacy_feedback_query((int) $user->ID);
    $removed = 0;

    foreach ($query->posts as $post_id) {
        if (wp_delete_post((int) $post_id, true)) {
            $removed++;
        }
    }

    // billing_phone is WooCommerce core data; only the plugin's normalized copy is erased.
    if (get_user_meta((int) $user->ID, 'cognitcxt_phone_e164', true) !== '') {
        delete_user_meta((int) $user->ID, 'cognitcxt_phone_e164');
        $removed++;
    }

    foreach (['cognitcxt_mcp_sessions', 'cognitcxt_open_on_load'] as $meta_key) {
        if (get_user_meta((int) $user->ID, $meta_key, true) !== '') {
            delete_user_meta((int) $user->ID, $meta_key);
            $removed++;
        }
    }

    $token_key = 'cognitcxt_chat_tok_' . (int) $user->ID;
    if (get_transient($token_key) !== false) {
        delete_transient($token_key);
        $removed++;
    }
    // shortcut: legacy cognitcxt_chat_sess_<token> transients are keyed by token, not user, so email erasure cannot find them; index by user when legacy tokens are retired.

    return [
        'items_removed' => $removed > 0,
        'items_retained' => false,
        'messages' => [],
        'erasure_count' => $removed,
        'done' => true,
    ];
}
