<?php
/**
 * WP AI Client Provider Class (WordPress 7.0+)
 *
 * @package RuxoSEO\API
 * @since 16.2.0
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP AI Client Provider
 *
 * Wrapper over native WP AI Client API for backward compatibility.
 */
class WP_AI_Client_Provider
{
    /**
     * Call prompt with retry/model preference logic
     *
     * @param string $prompt Prompt string
     * @return array Response format ['success' => bool, 'content' => string, 'error' => string]
     */
    public function call_with_retry($prompt)
    {
        // Defensive guard: this provider wraps WordPress 7.0+ core AI functions.
        // AI_Factory only instantiates it when wp_ai_client_prompt() exists, but we
        // re-check here so a direct call on WordPress 6.x fails gracefully instead
        // of triggering a fatal error.
        if (!function_exists('wp_ai_client_prompt')) {
            return [
                'success' => false,
                'content' => '',
                'error'   => 'WordPress AI Client requires WordPress 7.0 or later.',
            ];
        }

        if (function_exists('using_model_preference')) {
            using_model_preference([
                'openai/gpt-4o-mini',
                'google/gemini-1.5-flash',
                'anthropic/claude-3-5-haiku',
                'openai/gpt-4o',
                'google/gemini-1.5-pro',
            ]);
        }

        try {
            // wp_ai_client_prompt() is a WordPress 7.0+ function. This provider is
            // only ever instantiated after a function_exists('wp_ai_client_prompt')
            // check in AI_Factory, so this call never runs on WordPress 6.x (where
            // the plugin falls back to its own OpenAI/Gemini provider). The plugin
            // therefore remains fully compatible with its "Requires at least: 6.0".
            // phpcs:ignore WordPress.WP.DiscouragedFunctions, WordPressVIPMinimum.Functions.RestrictedFunctions -- Guarded by function_exists() upstream.
            $response = call_user_func('wp_ai_client_prompt', $prompt);

            if (is_wp_error($response)) {
                return [
                    'success' => false,
                    'content' => '',
                    'error'   => $response->get_error_message(),
                ];
            }

            return [
                'success' => true,
                'content' => $response,
                'error'   => '',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'content' => '',
                'error'   => $e->getMessage(),
            ];
        }
    }

    /**
     * Extract JSON from text response (compatible with OpenAI/Gemini helper)
     *
     * @param string $text Text containing JSON
     * @return array|false Parsed array or false on failure
     */
    public function extract_json($text)
    {
        $openai = new OpenAI();
        return $openai->extract_json($text);
    }

    /**
     * Validate generated SEO JSON structure
     *
     * @param array $json Decoded JSON array
     * @return bool
     */
    public function validate_seo_json($json)
    {
        $openai = new OpenAI();
        return $openai->validate_seo_json($json);
    }
}
