<?php
/**
 * AI Factory Class
 *
 * @package RuxoSEO\API
 * @since 16.1.0
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AI Factory class
 *
 * Determine which AI provider to use
 */
class AI_Factory
{
    /**
     * Get configured AI provider
     *
     * @return object (OpenAI|Gemini)
     */
    public static function get_provider()
    {
        // WP 7.0+ — check if the native API exists in WordPress core
        if (function_exists('wp_ai_client_prompt')) {
            // Check if the user has an active AI connector configured
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party hook defined by the WordPress AI Client, consumed here (not ours to prefix).
            $has_connector = apply_filters('wp_ai_client_has_active_connector', false);
            if ($has_connector) {
                return new WP_AI_Client_Provider();
            }
        }

        $provider = get_option('ruxoseo_ai_provider', 'openai');

        if ($provider === 'gemini') {
            return new Gemini();
        }

        // Default to OpenAI
        return new OpenAI();
    }
}
