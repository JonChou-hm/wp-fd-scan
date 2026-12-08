<?php
/**
 * OpenAI API Provider
 *
 * @package GlowWrite_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GlowWrite_API_OpenAI extends GlowWrite_API_Provider {
    public function generate( $prompt, $args = [] ) {
        // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
        // WordPress AI Client (wp_ai_client_prompt) not available in WordPress 6.0+
        // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
        $url = 'https://api.openai.com/v1/chat/completions';
        
        $options = get_option( 'glowwrite_ai_settings' );
        $default_model = !empty( $options['model_name'] ) ? $options['model_name'] : 'gpt-3.5-turbo';
        $model = isset( $args['model'] ) ? $args['model'] : $default_model;
        $temperature = isset( $args['temperature'] ) ? (float) $args['temperature'] : 0.7;
        $max_tokens = isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : 1000;
        
        $body = [
            'model'       => $model,
            'messages'    => [
                [ 'role' => 'user', 'content' => $prompt ]
            ],
            'temperature' => $temperature,
            'max_tokens'  => $max_tokens,
        ];
        
        $request_args = [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode( $body ),
            'timeout' => 120, // 120 seconds for AI gen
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
        
        if ( ! isset( $body_response['choices'][0]['message']['content'] ) ) {
            return new \WP_Error( 'invalid_response', __( 'Invalid response format from API.', 'glowwrite-ai' ), [ 'status' => 500 ] );
        }
        
        return $body_response['choices'][0]['message']['content'];
    }

    public function generate_image( $prompt, $model = 'dall-e-3' ) {
        $url = 'https://api.openai.com/v1/images/generations';

        $body = [
            'model'   => $model,
            'prompt'  => mb_substr( $prompt, 0, 1000 ),
            'n'       => 1,
            'size'    => $model === 'dall-e-3' ? '1024x1024' : '512x512',
        ];

        $request_args = [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode( $body ),
            'timeout' => 120,
        ];

        $timeout_filter = function() { return 120; };
        $ipv4_filter = function($handle) { curl_setopt($handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4); };
        add_filter( 'http_request_timeout', $timeout_filter, 9999 );
        add_action( 'http_api_curl', $ipv4_filter, 10, 1 );

        $response = wp_remote_post( $url, $request_args );

        remove_action( 'http_api_curl', $ipv4_filter, 10 );

        if ( is_wp_error( $response ) && strpos( $response->get_error_message(), 'cURL error' ) !== false ) {
            add_filter( 'use_curl_transport', '__return_false' );
            $fallback = wp_remote_post( $url, $request_args );
            remove_filter( 'use_curl_transport', '__return_false' );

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
            $error_message = isset( $body_response['error']['message'] ) ? $body_response['error']['message'] : __( 'DALL-E image request failed.', 'glowwrite-ai' );
            return new \WP_Error( 'dalle_error', $error_message, [ 'status' => $status_code ] );
        }

        if ( empty( $body_response['data'][0]['url'] ) ) {
            return new \WP_Error( 'invalid_dalle_response', __( 'No image URL returned by OpenAI.', 'glowwrite-ai' ), [ 'status' => 500 ] );
        }

        return $body_response['data'][0]['url'];
    }
}
