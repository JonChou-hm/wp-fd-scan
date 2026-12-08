<?php
/**
 * Gemini API Client
 *
 * @package RuxoSEO\API
 * @since 16.1.0
 */

namespace RuxoSEO\API;

use RuxoSEO\Security\Encryption;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Gemini API class
 *
 * Handles communication with Google Gemini API
 */
class Gemini
{
    /**
     * API endpoint base
     */
    // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Direct AI provider integration is the core purpose of this plugin; user supplies their own API key (see readme External Services).
    const API_ENDPOINT_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /**
     * Models to try (in order)
     * gemini-1.5-flash is fast and cost-effective
     * gemini-1.5-pro is more capable
     */
    private $models = ['gemini-1.5-flash', 'gemini-1.5-pro'];

    /**
     * Encryption instance
     *
     * @var Encryption
     */
    private $encryption;

    /**
     * API key (decrypted)
     *
     * @var string
     */
    private $api_key;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->encryption = new Encryption();
        $this->api_key = $this->get_api_key();

        $configured_model = get_option('ruxoseo_gemini_model', '');
        if (!empty($configured_model)) {
            $models = $this->models;
            if (($key = array_search($configured_model, $models)) !== false) {
                unset($models[$key]);
            }
            array_unshift($models, $configured_model);
            $this->models = array_values($models);
        }
    }

    /**
     * Generate content with retry logic
     *
     * @param string $prompt AI prompt
     * @return array ['success' => bool, 'content' => string, 'error' => string]
     */
    public function call_with_retry($prompt)
    {
        foreach ($this->models as $model) {
            $result = $this->generate($prompt, $model);

            if ($result['success']) {
                return $result;
            }
        }

        // All models failed
        return [
            'success' => false,
            'content' => '',
            'error' => 'Toate modelele Gemini au eșuat. Verifică cheia API.'
        ];
    }

    /**
     * Generate content using specific model
     *
     * @param string $prompt AI prompt
     * @param string $model Model name
     * @return array ['success' => bool, 'content' => string, 'error' => string]
     */
    public function generate($prompt, $model = null)
    {
        if (empty($model)) {
            $model = get_option('ruxoseo_gemini_model', 'gemini-1.5-flash');
        }
        if (empty($this->api_key)) {
            return [
                'success' => false,
                'content' => '',
                'error' => 'Cheia API Gemini lipsește. Configurează-o în setări.'
            ];
        }

        // Gemini API URL
        $url = self::API_ENDPOINT_BASE . $model . ':generateContent?key=' . $this->api_key;

        $max_tokens = (int) get_option('ruxoseo_max_tokens', 6000);
        $max_tokens = max(1000, min(16000, $max_tokens)); // clamp 1000–16000

        // Request Body
        $body = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => $max_tokens
            ]
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($body),
            'timeout' => 60
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'content' => '',
                'error' => $response->get_error_message()
            ];
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = json_decode(wp_remote_retrieve_body($response), true);

        if ($response_code !== 200) {
            $error_message = isset($response_body['error']['message'])
                ? $response_body['error']['message']
                : 'Eroare API Gemini necunoscută';

            return [
                'success' => false,
                'content' => '',
                'error' => $error_message
            ];
        }

        // Parse Response
        // Structure: candidates[0].content.parts[0].text
        if (
            isset($response_body['candidates'][0]['content']['parts'][0]['text'])
        ) {
            return [
                'success' => true,
                'content' => $response_body['candidates'][0]['content']['parts'][0]['text'],
                'error' => ''
            ];
        }

        return [
            'success' => false,
            'content' => '',
            'error' => 'Răspuns invalid de la API Gemini'
        ];
    }

    /**
     * Get decrypted API key
     *
     * @return string API key
     */
    private function get_api_key()
    {
        // We use a different option key for Gemini
        $encrypted_key = get_option('ruxoseo_gemini_key', '');

        if (empty($encrypted_key)) {
            return '';
        }

        return $this->encryption->decrypt($encrypted_key);
    }
}
