<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class OpenAI_Client {

    public static function get_response($query, $assistant_id = null, $history = [], $system_prompt = '') {
        $api_key = get_option('sentient_ai_assistant_api_key');
        $assistant_id = $assistant_id ? sanitize_text_field($assistant_id) : get_option('sentient_ai_openai_assistant_id');

        if (!$api_key) {
            return ['error' => true, 'message' => 'OpenAI API key is not configured.', 'status' => 0];
        }

        if (!$assistant_id) {
            return self::get_chat_completion($query, $api_key, $history, $system_prompt);
        }

        $timeout = apply_filters('sentient_ai_openai_api_timeout', 30);

        $thread_response = wp_remote_post('https://api.openai.com/v1/threads', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
                'OpenAI-Beta'   => 'assistants=v2',
            ],
            'body' => wp_json_encode([]),
            'timeout' => $timeout,
        ]);
        if (is_wp_error($thread_response)) {
            return ['error' => true, 'message' => 'OpenAI thread creation failed: ' . $thread_response->get_error_message(), 'status' => 0];
        }
        $thread_data = json_decode(wp_remote_retrieve_body($thread_response), true);
        $thread_id = $thread_data['id'] ?? null;

        if (!$thread_id) {
            $err = $thread_data['error']['message'] ?? 'Failed to create thread';
            return ['error' => true, 'message' => 'OpenAI: ' . $err, 'status' => 0];
        }

        $message_response = wp_remote_post("https://api.openai.com/v1/threads/{$thread_id}/messages", [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
                'OpenAI-Beta'   => 'assistants=v2',
            ],
            'body' => wp_json_encode([
                'role'    => 'user',
                'content' => $query,
            ]),
            'timeout' => $timeout,
        ]);
        if (is_wp_error($message_response)) {
            return ['error' => true, 'message' => 'OpenAI failed to add message: ' . $message_response->get_error_message(), 'status' => 0];
        }

        $run_response = wp_remote_post("https://api.openai.com/v1/threads/{$thread_id}/runs", [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
                'OpenAI-Beta'   => 'assistants=v2',
            ],
            'body' => wp_json_encode([
                'assistant_id' => $assistant_id,
            ]),
            'timeout' => $timeout,
        ]);
        if (is_wp_error($run_response)) {
            return ['error' => true, 'message' => 'OpenAI failed to start assistant: ' . $run_response->get_error_message(), 'status' => 0];
        }
        $run_data = json_decode(wp_remote_retrieve_body($run_response), true);
        $run_id = $run_data['id'] ?? null;

        if (!$run_id) {
            $err = $run_data['error']['message'] ?? 'Failed to run assistant';
            return ['error' => true, 'message' => 'OpenAI: ' . $err, 'status' => 0];
        }

        $max_retries = 5;
        $delay = 1;
        do {
            sleep($delay);
            $delay = min($delay * 2, 8);
            $status_response = wp_remote_get("https://api.openai.com/v1/threads/{$thread_id}/runs/{$run_id}", [
                'headers' => [
                    'Authorization' => 'Bearer ' . $api_key,
                    'OpenAI-Beta'   => 'assistants=v2',
                ],
                'timeout' => $timeout,
            ]);
            $status_data = json_decode(wp_remote_retrieve_body($status_response), true);
            $status = $status_data['status'] ?? null;
            $max_retries--;
        } while ($status !== 'completed' && $max_retries > 0);

        if ($status !== 'completed') {
            return ['error' => true, 'message' => "OpenAI assistant timed out (status: {$status})", 'status' => 0];
        }

        $messages_response = wp_remote_get("https://api.openai.com/v1/threads/{$thread_id}/messages", [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'OpenAI-Beta'   => 'assistants=v2',
            ],
            'timeout' => $timeout,
        ]);
        if (is_wp_error($messages_response)) {
            return ['error' => true, 'message' => 'OpenAI failed to fetch response: ' . $messages_response->get_error_message(), 'status' => 0];
        }

        $messages_body = wp_remote_retrieve_body($messages_response);
        $messages_data = json_decode($messages_body, true);

        if (!empty($messages_data['data'])) {
            foreach ($messages_data['data'] as $msg) {
                if ($msg['role'] === 'assistant') {
                    $text = $msg['content'][0]['text']['value'] ?? 'OpenAI: empty assistant response';
                    // Usage data from the completed run (stored during polling)
                    $usage = $status_data['usage'] ?? [];
                    return [
                        'response' => $text,
                        'usage'    => [
                            'prompt_tokens'     => $usage['prompt_tokens'] ?? 0,
                            'completion_tokens' => $usage['completion_tokens'] ?? 0,
                            'total_tokens'      => $usage['total_tokens'] ?? 0,
                        ],
                    ];
                }
            }
        }

        return ['error' => true, 'message' => 'OpenAI: no response from assistant.', 'status' => 0];
    }

    private static function get_chat_completion($query, $api_key, $history = [], $system_prompt = '') {
        $model = get_option('sentient_ai_openai_model', 'gpt-4o-mini');
        $timeout = apply_filters('sentient_ai_openai_api_timeout', 30);

        $messages = [
            [
                'role' => 'system',
                'content' => $system_prompt ?: 'You are a helpful assistant for a website. Provide concise, helpful answers to user questions.'
            ],
        ];

        foreach ($history as $msg) {
            $messages[] = [
                'role'    => $msg['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $msg['content'],
            ];
        }

        $messages[] = [
            'role'    => 'user',
            'content' => $query,
        ];

        $response = wp_remote_post('https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body' => wp_json_encode([
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => 500,
                'temperature' => 0.7
            ]),
            'timeout' => $timeout
        ]);

        if (is_wp_error($response)) {
            return ['error' => true, 'message' => 'OpenAI connection error: ' . $response->get_error_message(), 'status' => 0];
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        $status_code = wp_remote_retrieve_response_code($response);

        if (isset($data['choices'][0]['message']['content'])) {
            return [
                'response' => trim($data['choices'][0]['message']['content']),
                'usage'    => [
                    'prompt_tokens'     => $data['usage']['prompt_tokens'] ?? 0,
                    'completion_tokens' => $data['usage']['completion_tokens'] ?? 0,
                    'total_tokens'      => $data['usage']['total_tokens'] ?? 0,
                ],
            ];
        }

        $error_msg = $data['error']['message'] ?? 'No response from AI';
        return ['error' => true, 'message' => "OpenAI API error (HTTP {$status_code}): {$error_msg}", 'status' => $status_code];
    }
}
