<?php
/**
 * ManscaleAI Publisher Class (WordPress)
 * Helper functions for publishing articles
 */

if (!defined('ABSPATH')) {
    exit;
}

class ManscaleAI_Publisher {

    /**
     * Upload an image from URL to WordPress media library.
     */
    public static function upload_image_from_url($image_url, $title = '') {
        if (!filter_var($image_url, FILTER_VALIDATE_URL)) {
            return new WP_Error('invalid_url', 'Invalid image URL');
        }

        $response = wp_remote_get($image_url, array(
            'timeout' => 30,
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            return new WP_Error('download_failed', 'Failed to download image: HTTP ' . $response_code);
        }

        $image_data = wp_remote_retrieve_body($response);
        if (empty($image_data)) {
            return new WP_Error('empty_image', 'Downloaded image is empty');
        }

        $content_type = wp_remote_retrieve_header($response, 'content-type');
        $extension = self::get_extension_from_mime($content_type);

        if (empty($extension)) {
            $extension = pathinfo(wp_parse_url($image_url, PHP_URL_PATH), PATHINFO_EXTENSION);
        }

        if (empty($extension)) {
            $extension = 'jpg';
        }

        $filename = sanitize_file_name($title ?: 'manscaleai-image') . '.' . $extension;

        $upload = wp_upload_bits($filename, null, $image_data);

        if (!empty($upload['error'])) {
            return new WP_Error('upload_failed', $upload['error']);
        }

        $file_path = $upload['file'];
        $file_type = wp_check_filetype($filename, null);

        $attachment = array(
            'post_mime_type' => $file_type['type'],
            'post_title' => sanitize_text_field($title ?: 'ManscaleAI Image'),
            'post_content' => '',
            'post_status' => 'inherit',
        );

        $attachment_id = wp_insert_attachment($attachment, $file_path);

        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachment_data = wp_generate_attachment_metadata($attachment_id, $file_path);
        wp_update_attachment_metadata($attachment_id, $attachment_data);

        return $attachment_id;
    }

    private static function get_extension_from_mime($mime_type) {
        $mime_map = array(
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/svg+xml' => 'svg',
        );

        return isset($mime_map[$mime_type]) ? $mime_map[$mime_type] : '';
    }

    public static function generate_unique_slug($title) {
        $slug = sanitize_title($title);
        $original_slug = $slug;
        $counter = 1;

        while (self::slug_exists($slug)) {
            $slug = $original_slug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    private static function slug_exists($slug) {
        $cache_key = 'manscaleai_slug_exists_' . md5($slug);
        $cached = wp_cache_get($cache_key, 'manscaleai');

        if ($cached !== false) {
            return (bool) $cached;
        }

        $posts = get_posts(array(
            'name'                   => $slug,
            'post_type'              => 'post',
            'post_status'            => 'any',
            'posts_per_page'         => 1,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ));

        $exists = ! empty($posts);
        wp_cache_set($cache_key, $exists ? 1 : 0, 'manscaleai', 300);

        return $exists;
    }
}
