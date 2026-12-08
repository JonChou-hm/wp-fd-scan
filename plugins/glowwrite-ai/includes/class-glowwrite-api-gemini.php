<?php
/**
 * Gemini API Provider
 *
 * @package GlowWrite_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GlowWrite_API_Gemini extends GlowWrite_API_Provider {
    public function generate( $prompt, $args = [] ) {
        // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
        // WordPress AI Client (wp_ai_client_prompt) not available in WordPress 6.0+
        $options = get_option( 'glowwrite_ai_settings' );
        $default_model = !empty( $options['model_name'] ) ? $options['model_name'] : 'gemini-2.5-pro';
        $model = isset( $args['model'] ) ? $args['model'] : $default_model;

        // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . $this->api_key;

        $temperature = isset( $args['temperature'] ) ? (float) $args['temperature'] : 0.7;
        $max_tokens = isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : 1000;

        $body = [
            'contents' => [
                [
                    'parts' => [
                        [ 'text' => $prompt ]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $max_tokens,
            ]
        ];
        
        $request_args = [
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'body'      => wp_json_encode( $body ),
            'timeout'   => 120,
            'sslverify' => false,
        ];
        
        $timeout_filter = function() { return 120; };
        $ipv4_filter = function($handle) { curl_setopt($handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4); };
        add_filter( 'http_request_timeout', $timeout_filter, 9999 );
        add_action( 'http_api_curl', $ipv4_filter, 10, 1 );
        
        $response = wp_remote_post( $url, $request_args );
        
        remove_action( 'http_api_curl', $ipv4_filter, 10 );
        
        // Fallback to Streams if cURL fails (e.g., cURL error 7 in local Windows environments)
        if ( is_wp_error( $response ) && strpos( $response->get_error_message(), 'cURL error' ) !== false ) {
            add_filter( 'use_curl_transport', '__return_false' );
            $fallback = wp_remote_post( $url, $request_args );
            remove_filter( 'use_curl_transport', '__return_false' );
            
            // Use fallback unless it says no transports available (meaning streams are disabled)
            if ( ! is_wp_error( $fallback ) || strpos( $fallback->get_error_message(), 'transports available' ) === false ) {
                $response = $fallback;
            }
        }
        
        remove_filter( 'http_request_timeout', $timeout_filter, 9999 );
        
        if ( is_wp_error( $response ) ) {
            return \GlowWrite_API_Provider::handle_connection_error( $response );
        }
        
        $status_code = wp_remote_retrieve_response_code( $response );
        $body_response = json_decode( wp_remote_retrieve_body( $response ), true );
        
        if ( $status_code !== 200 ) {
            $error_message = isset( $body_response['error']['message'] ) ? $body_response['error']['message'] : __( 'API Request Failed', 'glowwrite-ai' );
            return new \WP_Error( 'api_error', $error_message, [ 'status' => $status_code ] );
        }
        
        if ( ! isset( $body_response['candidates'][0]['content']['parts'][0]['text'] ) ) {
            return new \WP_Error( 'invalid_response', __( 'Invalid response format from API.', 'glowwrite-ai' ), [ 'status' => 500 ] );
        }
        
        return $body_response['candidates'][0]['content']['parts'][0]['text'];
    }
}
