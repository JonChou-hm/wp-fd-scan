<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Gemini_Client {

    public static function get_response($query, $history = [], $system_prompt = '') {
        $api_key = get_option('sentient_ai_gemini_api_key');
        $model = get_option('sentient_ai_gemini_model', 'gemini-2.0-flash');

        if (!$api_key) {
            return ['error' => true, 'message' => 'Gemini API key is not configured.', 'status' => 0];
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $contents = [];

        foreach ($history as $msg) {
            $contents[] = [
                'role'  => $msg['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [
                    ['text' => $msg['content']],
                ],
            ];
        }

        $contents[] = [
            'parts' => [
                ['text' => $query],
            ],
        ];

        $prompt = $system_prompt ?: 'You are a helpful assistant for a website. Provide concise, helpful answers to user questions.';

        $body = json_encode([
            'contents' => $contents,
            'systemInstruction' => [
                'parts' => [
                    ['text' => $prompt],
                ],
            ],
        ]);

        $timeout = apply_filters('sentient_ai_gemini_api_timeout', 30);

        $response = wp_remote_post($url, [
            'headers' => [
                'Content-Type'   => 'application/json',
                'x-goog-api-key' => $api_key,
            ],
            'body'    => $body,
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

        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? false;
        if (!$text) {
            return ['error' => true, 'message' => 'Empty response from Gemini.', 'status' => $status_code];
        }

        return [
            'response' => $text,
            'usage'    => [
                'prompt_tokens'     => $data['usageMetadata']['promptTokenCount'] ?? 0,
                'completion_tokens' => $data['usageMetadata']['candidatesTokenCount'] ?? 0,
                'total_tokens'      => $data['usageMetadata']['totalTokenCount'] ?? 0,
            ],
        ];
    }
}
