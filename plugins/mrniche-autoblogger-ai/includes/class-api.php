<?php
/**
 * OAIB_API — Lite OpenAI client.
 *
 * Slim version — only `chat()`. Pro additionally has keyword extraction,
 * per-category title generation, dual-provider routing, cost estimation,
 * and license-gated execution.
 *
 * v1.1.0 resilience (ported from Pro):
 *  - RETIRED_MODELS map: a stored model OpenAI has retired is transparently
 *    migrated to its closest current equivalent (the DALL·E shutdown taught
 *    us retirements happen mid-cycle; this removes the failure mode for chat
 *    models). The stored option self-heals so the fix is one-time.
 *  - Unsupported-parameter retry: if the model rejects a sampling knob
 *    (model families change what they accept), strip all optional sampling
 *    and resend once instead of failing the article.
 *
 * @package MrNiche_Autoblogger_AI
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class OAIB_API {

    const TOKEN_LIMITS = [
        'gpt-5.5'      => 8192,
        'gpt-5.4'      => 8192,
        'gpt-5.4-mini' => 8192,
        'gpt-5.4-nano' => 8192,
    ];

    // Map of OpenAI-retired model IDs → current replacement. Mappings pick
    // the closest current equivalent on the cost/capability curve, NOT
    // always the cheapest, so users who chose a premium tier stay premium.
    // Unknown model IDs are deliberately passed through untouched — they
    // may be valid future models set via wp-cli/options.
    const RETIRED_MODELS = [
        'gpt-4o'        => 'gpt-5.4-mini',
        'gpt-4o-mini'   => 'gpt-5.4-mini',
        'gpt-4-turbo'   => 'gpt-5.4',
        'gpt-4'         => 'gpt-5.4',
        'gpt-3.5-turbo' => 'gpt-5.4-nano',
        'gpt-4.1'       => 'gpt-5.4',
        'gpt-4.1-mini'  => 'gpt-5.4-mini',
    ];

    // Public for the build-time test harness.
    public static function resolve_model( $model ) {
        return self::RETIRED_MODELS[ $model ] ?? $model;
    }

    public static function chat( $prompt, $max_tokens = null, $system_override = '', $model_override = '' ) {
        $api_key = get_option( 'oaib_openai_api_key' );
        if ( empty( $api_key ) ) {
            OAIB_Logger::error( 'OpenAI API key is missing — add it in API & Integrations.' );
            return false;
        }

        $stored = get_option( 'oaib_openai_gpt_model', 'gpt-5.4-mini' );
        $model  = self::resolve_model( $model_override ?: $stored );

        // Self-heal a stored retired model so the migration happens once.
        if ( ! $model_override && $model !== $stored ) {
            update_option( 'oaib_openai_gpt_model', $model );
            OAIB_Logger::warning( "Model '{$stored}' was retired by OpenAI — switched to '{$model}'." );
        }

        $system = $system_override ?: get_option( 'oaib_openai_system_prompt', 'You are a helpful assistant.' );

        if ( $max_tokens === null ) {
            $max_tokens = self::TOKEN_LIMITS[ $model ] ?? 4096;
        }

        $payload = [
            'model'                 => $model,
            'messages'              => [
                [ 'role' => 'system', 'content' => $system ],
                [ 'role' => 'user',   'content' => $prompt ],
            ],
            'max_completion_tokens' => (int) $max_tokens,
            'temperature'           => 0.75,
        ];

        $data = self::post_json( $payload, $api_key );
        if ( $data === false ) return false;

        // Defensive retry: if the model rejects a sampling knob, strip all
        // optional sampling and resend once. Keeps generation alive across
        // model-family parameter churn (some reasoning-tier models only
        // accept the default temperature).
        if ( isset( $data['error']['message'] ) && preg_match( '/unsupported (?:parameter|value)/i', $data['error']['message'] ) ) {
            OAIB_Logger::warning( 'OpenAI rejected a sampling parameter (' . $data['error']['message'] . ') — retrying without optional sampling.' );
            unset( $payload['temperature'], $payload['top_p'], $payload['frequency_penalty'], $payload['presence_penalty'] );
            $data = self::post_json( $payload, $api_key );
            if ( $data === false ) return false;
        }

        if ( isset( $data['error'] ) ) {
            OAIB_Logger::error( 'OpenAI API error: ' . ( $data['error']['message'] ?? 'unknown' ) );
            return false;
        }

        if ( isset( $data['choices'][0]['message']['content'] ) ) {
            return $data['choices'][0]['message']['content'];
        }

        OAIB_Logger::error( 'OpenAI: unexpected response structure.' );
        return false;
    }

    // Send one chat-completions request; returns decoded array or false on
    // transport error (already logged).
    private static function post_json( $payload, $api_key ) {
        $response = wp_remote_post( 'https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode( $payload ),
            'timeout' => 180,
        ] );

        if ( is_wp_error( $response ) ) {
            OAIB_Logger::error( 'OpenAI WP_Error: ' . $response->get_error_message() );
            return false;
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return is_array( $data ) ? $data : [];
    }
}
