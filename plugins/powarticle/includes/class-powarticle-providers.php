<?php
/**
 * AI providers available in Free mode (bring your own key): Anthropic,
 * Google Gemini and Mistral. Keys come from the plugin settings (encrypted)
 * or from the WordPress 7.0+ Connectors screen when one is registered.
 */

if (!defined('ABSPATH')) {
    exit;
}

class PowArticle_Providers {

    const OPTION = 'powarticle_provider';

    /**
     * Provider catalogue.
     *
     * @return array<string, array<string, string|null>>
     */
    public static function all() {
        return array(
            'anthropic' => array(
                'label'      => 'Anthropic (Claude)',
                'key_option' => 'powarticle_claude_api_key',
                'connector'  => 'anthropic',
                'model'      => 'claude-sonnet-5',
                'key_url'    => 'https://platform.claude.com/settings/keys',
                'free'       => false,
            ),
            'gemini' => array(
                'label'      => 'Google Gemini',
                'key_option' => 'powarticle_gemini_api_key',
                'connector'  => 'google',
                'model'      => 'gemini-3.6-flash',
                'key_url'    => 'https://aistudio.google.com/apikey',
                'free'       => true,
            ),
            'mistral' => array(
                'label'      => 'Mistral AI',
                'key_option' => 'powarticle_mistral_api_key',
                'connector'  => null,
                'model'      => 'mistral-small-latest',
                'key_url'    => 'https://console.mistral.ai/api-keys',
                'free'       => true,
            ),
            'openai' => array(
                'label'      => 'OpenAI (ChatGPT)',
                'key_option' => 'powarticle_openai_api_key',
                'connector'  => 'openai',
                'model'      => 'gpt-4o-mini',
                'key_url'    => 'https://platform.openai.com/api-keys',
                'free'       => false,
            ),
        );
    }

    /**
     * Provider chosen in the settings (anthropic by default).
     */
    public static function selected() {
        $provider = get_option(self::OPTION, 'anthropic');
        return array_key_exists($provider, self::all()) ? $provider : 'anthropic';
    }

    public static function label($provider) {
        $all = self::all();
        return isset($all[$provider]) ? $all[$provider]['label'] : $provider;
    }

    /**
     * Key saved in the plugin settings for this provider (encrypted storage).
     */
    public static function saved_key($provider) {
        $all = self::all();
        if (!isset($all[$provider])) {
            return '';
        }
        return (string) PowArticle_Admin::get_encrypted_option($all[$provider]['key_option']);
    }

    /**
     * Key exposed at the server level for this provider's connector: the
     * environment variable or PHP constant whose name the connector declares.
     * The connector's stored setting is never read.
     */
    public static function connector_key($provider) {
        $all = self::all();
        if (!isset($all[$provider]) || empty($all[$provider]['connector']) || !function_exists('wp_get_connector')) {
            return '';
        }
        $connector = wp_get_connector($all[$provider]['connector']);
        if (empty($connector) || empty($connector['authentication'])) {
            return '';
        }
        $auth = $connector['authentication'];

        if (!empty($auth['env_var_name'])) {
            $env_key = getenv($auth['env_var_name']);
            if (!empty($env_key)) {
                return $env_key;
            }
        }
        if (!empty($auth['constant_name']) && defined($auth['constant_name']) && !empty(constant($auth['constant_name']))) {
            return constant($auth['constant_name']);
        }
        return '';
    }

    /**
     * The key actually used: plugin setting first, then the WordPress connector.
     */
    public static function resolve_key($provider) {
        $key = self::saved_key($provider);
        return $key !== '' ? $key : self::connector_key($provider);
    }

    /**
     * Send a single-turn prompt to the provider.
     *
     * @return string|WP_Error  The generated text.
     */
    public static function complete($provider, $prompt, $max_tokens = 2000) {
        $all = self::all();
        if (!isset($all[$provider])) {
            return new WP_Error('unknown_provider', __('Unknown AI provider.', 'powarticle'));
        }
        $key = self::resolve_key($provider);
        if ($key === '') {
            return new WP_Error('no_api_key', sprintf(
                /* translators: %s: provider name */
                __('No API key available for %s. Enter your key in PowArticle > Settings, or upgrade to Pro to generate with the PowArticle key.', 'powarticle'),
                $all[$provider]['label']
            ));
        }
        $model = apply_filters('powarticle_provider_model', $all[$provider]['model'], $provider);

        switch ($provider) {
            case 'gemini':
                $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
                $headers = array('x-goog-api-key' => $key);
                $body = array(
                    'contents'         => array(array('role' => 'user', 'parts' => array(array('text' => $prompt)))),
                    'generationConfig' => array('maxOutputTokens' => (int) $max_tokens),
                );
                break;
            case 'mistral':
                $url = 'https://api.mistral.ai/v1/chat/completions';
                $headers = array('Authorization' => 'Bearer ' . $key);
                $body = array(
                    'model'      => $model,
                    'messages'   => array(array('role' => 'user', 'content' => $prompt)),
                    'max_tokens' => (int) $max_tokens,
                );
                break;
            case 'openai':
                $url = 'https://api.openai.com/v1/chat/completions';
                $headers = array('Authorization' => 'Bearer ' . $key);
                $body = array(
                    'model'                 => $model,
                    'messages'              => array(array('role' => 'user', 'content' => $prompt)),
                    'max_completion_tokens' => (int) $max_tokens,
                );
                break;
            default:
                $url = 'https://api.anthropic.com/v1/messages';
                $headers = array('x-api-key' => $key, 'anthropic-version' => '2023-06-01');
                $body = array(
                    'model'      => $model,
                    'max_tokens' => (int) $max_tokens,
                    'messages'   => array(array('role' => 'user', 'content' => $prompt)),
                );
        }

        $response = wp_remote_post($url, array(
            'headers' => $headers + array('Content-Type' => 'application/json'),
            'body'    => wp_json_encode($body),
            'timeout' => 180,
        ));
        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            $message = '';
            if (is_array($data)) {
                $message = isset($data['error']['message']) ? $data['error']['message'] : (isset($data['message']) ? $data['message'] : '');
                if ($message === '' && isset($data['detail'])) {
                    $message = is_string($data['detail']) ? $data['detail'] : wp_json_encode($data['detail']);
                }
            }
            if ($message === '') {
                /* translators: 1: provider name, 2: HTTP status code */
                $message = sprintf(__('%1$s request failed with code %2$d', 'powarticle'), $all[$provider]['label'], $code);
            }
            return new WP_Error('api_error', $message);
        }

        $text = self::extract_text($provider, $data);
        if ($text === '') {
            return new WP_Error('invalid_response', __('Invalid API response format', 'powarticle'));
        }
        return $text;
    }

    /**
     * Cheap round-trip to validate a key.
     *
     * @return true|WP_Error
     */
    public static function test($provider) {
        // Reasoning models (e.g. Gemini) spend part of the budget on thinking,
        // so a tiny budget would come back empty and fail the test.
        $result = self::complete($provider, 'Reply with the single word OK.', 200);
        return is_wp_error($result) ? $result : true;
    }

    private static function extract_text($provider, $data) {
        if (!is_array($data)) {
            return '';
        }
        switch ($provider) {
            case 'gemini':
                $parts = isset($data['candidates'][0]['content']['parts']) ? $data['candidates'][0]['content']['parts'] : array();
                $text = '';
                foreach ($parts as $part) {
                    if (isset($part['text'])) {
                        $text .= $part['text'];
                    }
                }
                return $text;
            case 'mistral':
            case 'openai':
                return isset($data['choices'][0]['message']['content']) && is_string($data['choices'][0]['message']['content'])
                    ? $data['choices'][0]['message']['content'] : '';
            default:
                $text = '';
                foreach ((array) (isset($data['content']) ? $data['content'] : array()) as $block) {
                    if (isset($block['type'], $block['text']) && $block['type'] === 'text') {
                        $text .= $block['text'];
                    }
                }
                return $text;
        }
    }
}
