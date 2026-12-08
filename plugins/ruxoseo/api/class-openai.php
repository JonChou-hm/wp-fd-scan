<?php
/**
 * OpenAI API Client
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
 * OpenAI API class
 *
 * Handles communication with OpenAI API with retry logic
 */
class OpenAI
{

    /**
     * API endpoint
     */
    // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Direct AI provider integration is the core purpose of this plugin; user supplies their own API key (see readme External Services).
    const API_ENDPOINT = 'https://api.openai.com/v1/chat/completions';

    /**
     * Models to try (in order)
     *
     * @var array
     */
    private $models = ['gpt-4o-mini', 'gpt-4o'];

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

        $configured_model = get_option('ruxoseo_openai_model', '');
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

            // Log failure and try next model
            // error_log("Ruxo SEO: {$model} failed, trying next model");
        }

        // All models failed
        return [
            'success' => false,
            'content' => '',
            'error' => 'Toate modelele AI au eșuat. Verifică cheia API.'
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
            $model = get_option('ruxoseo_openai_model', 'gpt-4o-mini');
        }
        if (empty($this->api_key)) {
            return [
                'success' => false,
                'content' => '',
                'error' => 'Cheia API OpenAI lipsește. Configurează-o în setări.'
            ];
        }

        $max_tokens = (int) get_option('ruxoseo_max_tokens', 6000);
        $max_tokens = max(1000, min(16000, $max_tokens)); // clamp 1000–16000

        $body = [
            'model' => $model,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ],
            'temperature' => 0.7,
            'max_tokens' => $max_tokens
        ];

        $response = wp_remote_post(self::API_ENDPOINT, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->api_key,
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
                : 'Eroare API necunoscută';

            return [
                'success' => false,
                'content' => '',
                'error' => $error_message
            ];
        }

        if (isset($response_body['choices'][0]['message']['content'])) {
            return [
                'success' => true,
                'content' => $response_body['choices'][0]['message']['content'],
                'error' => ''
            ];
        }

        return [
            'success' => false,
            'content' => '',
            'error' => 'Răspuns invalid de la API'
        ];
    }

    /**
     * Get decrypted API key
     *
     * @return string API key
     */
    private function get_api_key()
    {
        $encrypted_key = get_option('ruxoseo_api_key', '');

        if (empty($encrypted_key)) {
            return '';
        }

        return $this->encryption->decrypt($encrypted_key);
    }

    /**
     * Extract JSON from AI response
     *
     * Handles cases where AI wraps JSON in markdown code blocks
     *
     * @param string $text AI response text
     * @return array|false Decoded JSON or false
     */
    public function extract_json($text)
    {
        // Remove markdown code blocks
        $text = preg_replace('/^```.*?$/m', '', trim($text));

        // Find JSON boundaries
        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        if ($start === false || $end === false) {
            return false;
        }

        $json_string = substr($text, $start, $end - $start + 1);
        $decoded = json_decode($json_string, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        return $decoded;
    }

    /**
     * Validate JSON structure for SEO content
     *
     * @param array $json Decoded JSON
     * @return bool True if valid
     */
    public function validate_seo_json($json)
    {
        $required_fields = [
            'short_description',
            'long_description_html',
            'seo_title',
            'meta_description',
            'focus_keyword'
        ];

        foreach ($required_fields as $field) {
            if (!isset($json[$field]) || empty($json[$field])) {
                return false;
            }
        }

        return true;
    }
}
