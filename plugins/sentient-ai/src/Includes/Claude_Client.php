<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Claude_Client {

    public static function get_response($query, $history = [], $system_prompt = '') {
        $api_key = get_option('sentient_ai_claude_api_key');
        if (!$api_key) {
            return ['error' => true, 'message' => 'Claude API key is not configured.', 'status' => 0];
        }

        $model = get_option('sentient_ai_claude_model', 'claude-sonnet-4-5');

        $timeout = apply_filters('sentient_ai_claude_api_timeout', 30);

        $messages = [];

        foreach ($history as $msg) {
            $messages[] = [
                'role'    => $msg['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $msg['content'],
            ];
        }

        $messages[] = ['role' => 'user', 'content' => $query];

        $response = wp_remote_post('https://api.anthropic.com/v1/messages', [
            'headers' => [
                'Content-Type'    => 'application/json',
                'x-api-key'       => $api_key,
                'anthropic-version' => '2023-06-01',
            ],
            'body' => json_encode([
                'model'      => $model,
                'system'     => $system_prompt ?: 'You are a helpful assistant for a website. Provide concise, helpful answers to user questions.',
                'messages'   => $messages,
                'max_tokens' => 1024,
                'temperature' => 0.7,
            ]),
            'timeout' => $timeout,
        ]);

        if (is_wp_error($response)) {
            return ['error' => true, 'message' => 'Claude API connection error: ' . $response->get_error_message(), 'status' => 0];
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($status_code === 200 && isset($data['content'][0]['text'])) {
            return [
                'response' => trim($data['content'][0]['text']),
                'usage'    => [
                    'prompt_tokens'     => $data['usage']['input_tokens'] ?? 0,
                    'completion_tokens' => $data['usage']['output_tokens'] ?? 0,
                    'total_tokens'      => ($data['usage']['input_tokens'] ?? 0) + ($data['usage']['output_tokens'] ?? 0),
                ],
            ];
        }

        $error_msg = $data['error']['message'] ?? ($data['error'] ?? substr($body, 0, 500));
        return ['error' => true, 'message' => "Claude API error (HTTP {$status_code}): {$error_msg}", 'status' => $status_code];
    }
}
