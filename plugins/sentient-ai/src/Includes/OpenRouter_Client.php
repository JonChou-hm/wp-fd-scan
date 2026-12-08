<?php
namespace SentientAi;

use SentientAi\Logger;

defined('ABSPATH') || exit;

class OpenRouter_Client {

    public static function get_response($query, $history = [], $system_prompt = '') {
        $api_key = get_option('sentient_ai_openrouter_api_key');
        if (!$api_key) {
            return ['error' => true, 'message' => 'OpenRouter API key is not configured.', 'status' => 0];
        }

        $faqs = get_posts([
            'post_type'      => 'sentient_ai_faq',
            'posts_per_page' => 10,
            'post_status' => 'publish',
            'no_found_rows' => true,
        ]);

        $faq_context = esc_html__('You are a helpful assistant. Answer the user\'s question based on the FAQ knowledge base below.', 'sentient-ai') . "\n\n";
        foreach ($faqs as $faq) {
            $faq_context .= "Q: " . $faq->post_title . "\nA: " . wp_strip_all_tags($faq->post_content) . "\n\n";
        }

        $timeout = apply_filters('sentient_ai_openrouter_api_timeout', 15);

        $messages = [
            ['role' => 'system', 'content' => $system_prompt ?: $faq_context],
        ];

        foreach ($history as $msg) {
            $messages[] = [
                'role'    => $msg['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $msg['content'],
            ];
        }

        $messages[] = ['role' => 'user', 'content' => $query];

        $response = wp_remote_post('https://openrouter.ai/api/v1/chat/completions', [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'body' => wp_json_encode([
                'model' => get_option('sentient_ai_openrouter_model', 'openai/gpt-4o-mini'),
                'messages' => $messages,
                'temperature' => 0.7,
                'max_tokens'  => 300,
            ]),
            'timeout' => $timeout,
        ]);

        if (is_wp_error($response)) {
            return ['error' => true, 'message' => 'Connection failed: ' . $response->get_error_message(), 'status' => 0];
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code !== 200) {
            $error_msg = $data['error']['message'] ?? 'Unknown error';
            return ['error' => true, 'message' => "API returned {$status_code}: {$error_msg}", 'status' => $status_code];
        }

        $text = $data['choices'][0]['message']['content'] ?? false;
        if (!$text) {
            return ['error' => true, 'message' => 'Empty response from OpenRouter.', 'status' => $status_code];
        }

        return [
            'response' => $text,
            'usage'    => [
                'prompt_tokens'     => $data['usage']['prompt_tokens'] ?? 0,
                'completion_tokens' => $data['usage']['completion_tokens'] ?? 0,
                'total_tokens'      => $data['usage']['total_tokens'] ?? 0,
            ],
        ];
    }
}
