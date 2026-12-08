<?php
/**
 * PyCoreWeb_AI_Meta_API_Client
 * Sends requests from the WordPress plugin to your PHP SaaS backend.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class PyCoreWeb_AI_Meta_API_Client {

    private string $api_key;
    private string $api_base;

    public function __construct() {
        $this->api_key  = (string) get_option( 'aiseometa_api_key', '' );
        $this->api_base = rtrim( (string) get_option( 'aiseometa_api_base', PYCOREWEB_AI_META_API_BASE ), '/' );
    }

    public function has_key(): bool { return ! empty( $this->api_key ); }

    // ── Generate meta for a post ──────────────────────────────────────
    public function generate( int $post_id, string $mode = 'all' ) {
        $post = get_post( $post_id );
        if ( ! $post ) return new WP_Error( 'no_post', 'Post not found.' );

        $content = wp_strip_all_tags( do_shortcode( $post->post_content ) );
        $content = trim( preg_replace( '/\s+/', ' ', $content ) );

        return $this->request( '/generate', [
            'post_id'   => $post_id,
            'post_type' => $post->post_type,
            'title'     => $post->post_title,
            'content'   => mb_substr( $content, 0, 4000 ),
            'excerpt'   => $post->post_excerpt,
            'permalink' => get_permalink( $post_id ),
            'site_url'  => get_site_url(),
            'site_name' => get_bloginfo( 'name' ),
            'mode'      => $mode,
        ]);
    }

    // ── Generate alt text for an attachment ───────────────────────────
    public function generate_alt_text( int $attachment_id ) {
        $url = wp_get_attachment_url( $attachment_id );
        if ( ! $url ) return new WP_Error( 'no_image', 'Image not found.' );

        return $this->request( '/generate-alt', [
            'image_url'  => $url,
            'filename'   => basename( get_attached_file( $attachment_id ) ),
            'post_title' => get_the_title( $attachment_id ),
        ]);
    }

    // ── Get account info (credits, plan) ──────────────────────────────
    public function get_account_info() {
        return $this->request( '/account', [], 'GET' );
    }

    // ── HTTP helper ──────────────────────────────────────────────────
    private function request( string $endpoint, array $body = [], string $method = 'POST' ) {
        if ( ! $this->has_key() ) {
            return new WP_Error( 'no_key', 'Please enter your PyCoreWeb AI Meta Generator API key in Settings.' );
        }
        if ( '' === $this->api_base || ! wp_http_validate_url( $this->api_base ) ) {
            return new WP_Error( 'no_api_url', 'Please enter the API server URL in Settings.' );
        }

        $url  = $this->api_base . $endpoint;
        $args = [
            'timeout' => 45,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type'  => 'application/json',
            ],
        ];

        if ( $method === 'POST' ) {
            $args['body']   = wp_json_encode( $body );
            $response       = wp_remote_post( $url, $args );
        } else {
            $response = wp_remote_get( $url, $args );
        }

        if ( is_wp_error( $response ) ) return $response;

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code === 401 ) return new WP_Error( 'invalid_key',  $data['error'] ?? 'Invalid API key.' );
        if ( $code === 402 ) return new WP_Error( 'no_credits',   $data['error'] ?? 'No credits remaining.' );
        if ( $code === 429 ) return new WP_Error( 'rate_limit',   'Too many requests. Please wait a moment.' );
        if ( $code !== 200 ) return new WP_Error( 'api_error',    $data['error'] ?? "Unexpected error (HTTP {$code})." );

        return $data;
    }
}
