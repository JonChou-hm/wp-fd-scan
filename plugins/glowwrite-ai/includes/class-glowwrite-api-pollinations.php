<?php
/**
 * Pollinations AI Provider (Zero-Config Free Instant Mode)
 *
 * @package GlowWrite_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GlowWrite_API_Pollinations extends GlowWrite_API_Provider {

    /**
     * Constructor.
     *
     * @param string $api_key API key (unused for Pollinations, kept for interface compatibility).
     */
    public function __construct( $api_key = '' ) {
        parent::__construct( $api_key );
    }

    /**
     * Generate content via Pollinations AI.
     *
     * @param string $prompt Prompt text.
     * @param array  $args   Optional parameters.
     * @return string|\WP_Error
     */
    public function generate( $prompt, $args = [] ) {
        // OpenAI-compatible endpoint on Pollinations
        $url = 'https://text.pollinations.ai/openai';

        $model       = isset( $args['model'] ) && ! empty( $args['model'] ) ? $args['model'] : 'openai';
        $temperature = isset( $args['temperature'] ) ? (float) $args['temperature'] : 0.7;
        $max_tokens  = isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : 3000;

        $body = [
            'model'       => $model,
            'messages'    => [
                [
                    'role'    => 'user',
                    'content' => $prompt,
                ],
            ],
            'temperature' => $temperature,
            'max_tokens'  => $max_tokens,
            'seed'        => wp_rand( 1000, 999999 ),
        ];

        $request_args = [
            'headers'   => [
                'Content-Type' => 'application/json',
                'User-Agent'   => 'WordPress/GlowWrite-AI-' . GLOWWRITE_AI_VERSION,
            ],
            'body'      => wp_json_encode( $body ),
            'timeout'   => 90,
            'sslverify' => false,
        ];

        $timeout_filter = function() {
            return 90;
        };
        $ipv4_filter    = function( $handle ) {
            curl_setopt( $handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 );
        };

        add_filter( 'http_request_timeout', $timeout_filter, 9999 );
        add_action( 'http_api_curl', $ipv4_filter, 10, 1 );

        $response = wp_remote_post( $url, $request_args );

        remove_action( 'http_api_curl', $ipv4_filter, 10 );

        // Fallback to Streams if cURL fails
        if ( is_wp_error( $response ) && strpos( $response->get_error_message(), 'cURL error' ) !== false ) {
            add_filter( 'use_curl_transport', '__return_false' );
            $fallback = wp_remote_post( $url, $request_args );
            remove_filter( 'use_curl_transport', '__return_false' );

            if ( ! is_wp_error( $fallback ) || strpos( $fallback->get_error_message(), 'transports available' ) === false ) {
                $response = $fallback;
            }
        }

        // Secondary fallback to standard text.pollinations.ai endpoint if /openai fails
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            $raw_url = 'https://text.pollinations.ai/';
            $raw_response = wp_remote_post( $raw_url, [
                'headers'   => [
                    'Content-Type' => 'application/json',
                    'User-Agent'   => 'WordPress/GlowWrite-AI-' . GLOWWRITE_AI_VERSION,
                ],
                'body'      => wp_json_encode( [
                    'messages' => [
                        [ 'role' => 'user', 'content' => $prompt ],
                    ],
                    'seed' => wp_rand( 1000, 999999 ),
                ] ),
                'timeout'   => 90,
                'sslverify' => false,
            ] );

            if ( ! is_wp_error( $raw_response ) && wp_remote_retrieve_response_code( $raw_response ) === 200 ) {
                $response = $raw_response;
            }
        }

        remove_filter( 'http_request_timeout', $timeout_filter, 9999 );

        if ( is_wp_error( $response ) ) {
            return \GlowWrite_API_Provider::handle_connection_error( $response );
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        $raw_body    = wp_remote_retrieve_body( $response );

        if ( $status_code !== 200 || empty( $raw_body ) ) {
            return new \WP_Error(
                'pollinations_error',
                __( 'Free Instant AI service is currently busy. Please retry in a few seconds or connect your own API key in Settings.', 'glowwrite-ai' ),
                [ 'status' => $status_code ?: 500 ]
            );
        }

        // Attempt JSON decode (OpenAI format)
        $body_response = json_decode( $raw_body, true );
        if ( is_array( $body_response ) && isset( $body_response['choices'][0]['message']['content'] ) ) {
            return trim( $body_response['choices'][0]['message']['content'] );
        }

        // Raw text response from Pollinations root endpoint
        if ( is_string( $raw_body ) && ! empty( trim( $raw_body ) ) ) {
            return trim( $raw_body );
        }

        return new \WP_Error(
            'invalid_response',
            __( 'Received an unexpected response from Free Instant AI.', 'glowwrite-ai' ),
            [ 'status' => 500 ]
        );
    }
}
