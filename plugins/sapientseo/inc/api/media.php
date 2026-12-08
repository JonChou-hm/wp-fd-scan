<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wp_handle_upload')) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
}

// Register GET API Endpoint
add_action('rest_api_init', function () {
    register_rest_route('sapientseo/v1', '/media', [
        'methods'  => 'GET',
        'callback' => 'sapient_seo_get_media_library',
        'permission_callback' => function ($request) {
            return sapient_seo_api_key_permission($request);
        }
    ]);
});

function sapient_seo_get_media_library(WP_REST_Request $request) {
    $args = [
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'posts_per_page' => (int) $request->get_param('per_page') ?: 10,
        'paged'          => (int) $request->get_param('page') ?: 1,
        'orderby'        => 'date',
        'order'          => 'DESC'
    ];

    $allowed_types = [
        'image'  => ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'],
        'video'  => ['video/mp4', 'video/quicktime', 'video/webm'],
        'audio'  => ['audio/mpeg', 'audio/wav', 'audio/ogg'],
        'pdf'    => ['application/pdf'],
        'doc'    => ['application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'spreadsheet' => ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
    ];

    if ($media_type = $request->get_param('type')) {
        if (isset($allowed_types[$media_type])) {
            $args['post_mime_type'] = $allowed_types[$media_type];
        }
    }

    if ($search = $request->get_param('search')) {
        $args['s'] = sanitize_text_field($search);
    }

    $query = new WP_Query($args);
    $media_items = [];

    foreach ($query->posts as $media) {
        $media_id = $media->ID;
        $media_items[] = [
            'id'       => $media_id,
            'title'    => get_the_title($media_id),
            'url'      => wp_get_attachment_url($media_id),
            'type'     => get_post_mime_type($media_id),
            'alt_text' => get_post_meta($media_id, '_wp_attachment_image_alt', true),
            'sizes'    => wp_get_attachment_metadata($media_id)['sizes'] ?? []
        ];
    }

    return rest_ensure_response([
        'total'        => $query->found_posts,
        'per_page'     => $args['posts_per_page'],
        'current_page' => $args['paged'],
        'media'        => $media_items
    ]);
}

// Register POST API Endpoint
add_action('rest_api_init', function () {
    register_rest_route('sapientseo/v1', '/media', [
        'methods'  => 'POST',
        'callback' => 'sapient_seo_upload_base64_media',
        'permission_callback' => function ($request) {
            return sapient_seo_api_key_permission($request);
        }
    ]);
});

function sapient_seo_upload_base64_media(WP_REST_Request $request) {
    $params = $request->get_json_params();

    if (empty($params['file']) || empty($params['filename'])) {
        return new WP_Error('missing_data', 'File data or filename missing.', ['status' => 400]);
    }

    $base64_data = $params['file'];
    $filename = sanitize_file_name($params['filename']);
    $alt = sanitize_text_field($params['alt'] ?? '');
    $description = sanitize_textarea_field($params['description'] ?? '');
    $name = sanitize_text_field($params['name'] ?? pathinfo($filename, PATHINFO_FILENAME));

    $upload_dir = wp_upload_dir();
    $file_path = $upload_dir['path'] . '/' . $filename;

    // Extract and sanitize MIME type
    if (preg_match('/^data:image\/(\w+);base64,/', $base64_data, $matches)) {
        $mime_type = 'image/' . $matches[1];
        $base64_data = preg_replace('/^data:image\/\w+;base64,/', '', $base64_data);
    } else {
        return new WP_Error('invalid_format', 'Invalid Base64 format.', ['status' => 400]);
    }

    $decoded_data = base64_decode($base64_data);
    if ($decoded_data === false) {
        return new WP_Error('decode_failed', 'Base64 decoding failed.', ['status' => 400]);
    }

    // Attempt to save with WP_Filesystem first
    require_once ABSPATH . 'wp-admin/includes/file.php';
    global $wp_filesystem;
    if (empty($wp_filesystem)) {
        WP_Filesystem();
    }

    if ($wp_filesystem && method_exists($wp_filesystem, 'put_contents')) {
        $saved = $wp_filesystem->put_contents($file_path, $decoded_data, FS_CHMOD_FILE);
    } else {
        $saved = file_put_contents($file_path, $decoded_data);
    }

    if (!$saved) {
        return new WP_Error('save_failed', 'Could not save file.', ['status' => 500]);
    }

    $attachment = [
        'guid'           => $upload_dir['url'] . '/' . $filename,
        'post_mime_type' => $mime_type,
        'post_title'     => $name,
        'post_content'   => $description,
        'post_status'    => 'inherit'
    ];

    $attach_id = wp_insert_attachment($attachment, $file_path);
    if (is_wp_error($attach_id)) {
        return new WP_Error('db_error', 'Failed to save file in WordPress.', ['status' => 500]);
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    $attach_data = wp_generate_attachment_metadata($attach_id, $file_path);
    wp_update_attachment_metadata($attach_id, $attach_data);

    if (!empty($alt)) {
        update_post_meta($attach_id, '_wp_attachment_image_alt', $alt);
    }

    return rest_ensure_response([
        'id'          => $attach_id,
        'url'         => wp_get_attachment_url($attach_id),
        'type'        => $mime_type,
        'filename'    => $filename,
        'name'        => $name,
        'description' => $description,
        'alt'         => $alt
    ]);
}