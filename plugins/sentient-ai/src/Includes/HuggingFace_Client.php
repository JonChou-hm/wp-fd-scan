<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class HuggingFace_Client {

    public static function get_response($query, $history = [], $system_prompt = '') {
        $api_key = get_option('sentient_ai_huggingface_api_key');
        $model = get_option('sentient_ai_huggingface_model', 'deepseek-ai/DeepSeek-R1');

        if (!$api_key) {
            return 'Hugging Face API key is not set. Go to Settings > Providers to configure it.';
        }
        if (!$model) {
            return 'No Hugging Face model selected. Go to Settings > Providers to select one.';
        }

        $messages = [];
        if ($system_prompt) {
            $messages[] = ['role' => 'system', 'content' => $system_prompt];
        }
        foreach ($history as $msg) {
            $messages[] = [
                'role'    => $msg['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $msg['content'],
            ];
        }
        $messages[] = ['role' => 'user', 'content' => $query];

        return self::call_api($api_key, $model, $messages);
    }

    private static function call_api($api_key, $model, $messages) {
        $start = microtime(true);

        $response = wp_remote_post('https://router.huggingface.co/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => json_encode([
                'model'       => $model,
                'messages'    => $messages,
                'max_tokens'  => 1024,
                'temperature' => 0.7,
                'stream'      => false,
            ]),
            'timeout' => 60,
        ]);

        $elapsed = round(microtime(true) - $start, 2);

        if (is_wp_error($response)) {
            return "API connection error after {$elapsed}s: " . $response->get_error_message();
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($status_code === 200 && isset($data['choices'][0]['message']['content'])) {
            return [
                'response' => trim($data['choices'][0]['message']['content']),
                'usage'    => [
                    'prompt_tokens'     => $data['usage']['prompt_tokens'] ?? 0,
                    'completion_tokens' => $data['usage']['completion_tokens'] ?? 0,
                    'total_tokens'      => $data['usage']['total_tokens'] ?? 0,
                ],
            ];
        }

        $error_msg = '';
        if (isset($data['error']['message'])) {
            $error_msg = $data['error']['message'];
        } elseif (isset($data['error'])) {
            $error_msg = is_string($data['error']) ? $data['error'] : wp_json_encode($data['error']);
        } else {
            $error_msg = substr($body, 0, 500);
        }

        return "HuggingFace API error (HTTP {$status_code}, {$elapsed}s): {$error_msg}";
    }
}
