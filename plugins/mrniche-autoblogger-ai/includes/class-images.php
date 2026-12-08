<?php
/**
 * OAIB_Images — Lite image generation helper.
 *
 * Supports only OpenAI images (gpt-image-*) in the Lite version. Pro additionally supports
 * Unsplash, Imagine.art, MonsterAPI, and multi-image articles.
 *
 * @package MrNiche_Autoblogger_AI
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class OAIB_Images {

    const ALLOWED_EXTS = [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ];

    // OpenAI image model. DALL·E 2/3 were shut down by OpenAI on 2026-05-12; the
    // gpt-image-* family replaces them. Unlike dall-e-3, gpt-image returns base64
    // PNG bytes (b64_json), never a hosted URL.
    const IMAGE_MODEL = 'gpt-image-1';

    // ── Generate one OpenAI image from the article title ────────────────────
    // Returns the local media-library URL on success, '' on failure.
    public static function generate_dalle_for_title( $title ) {
        $api_key = get_option( 'oaib_openai_api_key' );
        if ( empty( $api_key ) ) return '';

        $template = (string) get_option( 'oaib_openai_image_prompt', '' );
        $prompt   = str_replace( '[TITLE]', $title, $template );

        $response = wp_remote_post( 'https://api.openai.com/v1/images/generations', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode( [
                'model'   => self::IMAGE_MODEL,
                'prompt'  => $prompt,
                'n'       => 1,
                'size'    => '1536x1024', // landscape — max gpt-image landscape size; suits the featured-image slot
            ] ),
            'timeout' => 120,
        ] );

        if ( is_wp_error( $response ) ) {
            OAIB_Logger::error( 'OpenAI image request failed: ' . $response->get_error_message() );
            return '';
        }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( isset( $data['error'] ) ) {
            OAIB_Logger::error( 'OpenAI image API error: ' . $data['error']['message'] );
            return '';
        }

        // gpt-image-* returns base64 PNG bytes (b64_json), not a hosted URL.
        // Decode and store in the media library now, then return the local URL.
        if ( ! empty( $data['data'][0]['b64_json'] ) ) {
            $binary = base64_decode( $data['data'][0]['b64_json'], true );
            if ( $binary === false ) {
                OAIB_Logger::error( 'OpenAI image: b64_json failed to decode.' );
                return '';
            }
            return self::sideload_binary( $binary, $title );
        }

        // Back-compat: accept a hosted URL if a future model returns one.
        return $data['data'][0]['url'] ?? '';
    }

    // ── Sideload raw image bytes into the media library ─────────────────────
    // Returns the local attachment URL on success, '' on failure.
    private static function sideload_binary( $binary, $title, $post_id = 0 ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $tmp = wp_tempnam( 'oaib-img' );
        if ( ! $tmp || file_put_contents( $tmp, $binary ) === false ) {
            if ( $tmp ) wp_delete_file( $tmp );
            OAIB_Logger::error( 'Failed to write temp image file.' );
            return '';
        }

        $name       = sanitize_title( $title ) ?: 'ai-image';
        $file_array = [ 'name' => $name . '.png', 'tmp_name' => $tmp ];
        $attach_id  = media_handle_sideload( $file_array, $post_id );
        if ( is_wp_error( $attach_id ) ) {
            wp_delete_file( $tmp );
            OAIB_Logger::error( 'Sideload failed: ' . $attach_id->get_error_message() );
            return '';
        }
        return wp_get_attachment_url( $attach_id );
    }

    // ── Set the featured image from an external URL ─────────────────────────
    // Returns the local URL on success, '' on failure.
    public static function set_featured_from_url( $url, $post_id ) {
        if ( ! $url ) return '';

        // If the URL already points at a local media attachment (gpt-image saves
        // locally at generation time), reuse it instead of re-downloading.
        $existing = attachment_url_to_postid( $url );
        if ( $existing ) {
            set_post_thumbnail( $post_id, $existing );
            return wp_get_attachment_url( $existing );
        }

        if ( ! self::is_safe_image_url( $url ) ) return '';

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $tmp = download_url( $url, 30 );
        if ( is_wp_error( $tmp ) ) {
            OAIB_Logger::error( 'Image download failed: ' . $tmp->get_error_message() );
            return '';
        }

        $name = sanitize_file_name( pathinfo( wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_BASENAME ) );
        if ( ! $name || strpos( $name, '.' ) === false ) {
            $name = 'ai-image-' . $post_id . '.png';
        }
        $ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, self::ALLOWED_EXTS, true ) ) {
            $name = 'ai-image-' . $post_id . '.png';
        }

        $file_array = [ 'name' => $name, 'tmp_name' => $tmp ];
        $attach_id  = media_handle_sideload( $file_array, $post_id );
        if ( is_wp_error( $attach_id ) ) {
            wp_delete_file( $tmp );
            OAIB_Logger::error( 'Sideload failed: ' . $attach_id->get_error_message() );
            return '';
        }

        set_post_thumbnail( $post_id, $attach_id );
        return wp_get_attachment_url( $attach_id );
    }

    // Reject URLs whose host resolves to a private / loopback / link-local /
    // reserved range. Defense in depth — today the URL only comes from OpenAI's
    // public CDN, but this closes the door for any future feature that pipes
    // user input into the same path.
    private static function is_safe_image_url( $url ) {
        $host = wp_parse_url( $url, PHP_URL_HOST );
        if ( ! $host ) return false;

        $ip = gethostbyname( $host );
        if ( $ip === $host && ! filter_var( $host, FILTER_VALIDATE_IP ) ) return false;

        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }
}
