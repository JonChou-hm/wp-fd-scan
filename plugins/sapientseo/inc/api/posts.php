<?php
if (!defined('ABSPATH')) {
    exit;
}

// 🔹 Shared Field Handler (ACF, categories, tags, SEO, featured image)
function sapientseo_apply_fields($post_id, $params) {
    // ACF fields
    if (function_exists('update_field') && isset($params['acf']) && is_array($params['acf'])) {
        foreach ($params['acf'] as $field_key => $value) {
            update_field($field_key, $value, $post_id);
        }
    }

    // Categories
    if (isset($params['categories']) && is_array($params['categories'])) {
        $category_ids = [];
        foreach ($params['categories'] as $cat) {
            $term = get_term_by('name', sanitize_text_field($cat), 'category');
            if ($term && !is_wp_error($term)) {
                $category_ids[] = $term->term_id;
            }
        }
        wp_set_post_categories($post_id, $category_ids, false);
    }

    // Tags
    if (isset($params['tags']) && is_array($params['tags'])) {
        $existing_tags = [];
        foreach ($params['tags'] as $tag_name) {
            $term = get_term_by('name', sanitize_text_field($tag_name), 'post_tag');
            if ($term && !is_wp_error($term)) {
                $existing_tags[] = $term->name;
            }
        }
        wp_set_post_terms($post_id, $existing_tags, 'post_tag', false);
    }

    // SEO metadata
    if (isset($params['seo']) && is_array($params['seo'])) {
        foreach ($params['seo'] as $meta_key => $meta_value) {
            // Normalize focuskeywords: handle array input (legacy) or clean string
            if ($meta_key === '_yoast_wpseo_focuskeywords') {
                if (is_array($meta_value)) {
                    // Legacy format: array of keyword objects or strings
                    $keywords = array_map(function ($k) {
                        if (is_array($k) && isset($k['keyword'])) return trim($k['keyword']);
                        return is_string($k) ? trim($k) : '';
                    }, $meta_value);
                    $meta_value = implode(', ', array_filter($keywords));
                }
            }

            update_post_meta($post_id, $meta_key, sanitize_text_field($meta_value));
        }
    }

    // Featured Image
    if (!empty($params['featured_image']) && is_numeric($params['featured_image'])) {
        set_post_thumbnail($post_id, intval($params['featured_image']));
    }
}

// 🔹 Collect SEO Fields
function sapientseo_collect_seo_fields($post_id) {
    $seo = [];

    if (defined('WPSEO_VERSION')) {
        $yoast_keys = [
            '_yoast_wpseo_title',
            '_yoast_wpseo_metadesc',
            '_yoast_wpseo_focuskw',
            '_yoast_wpseo_focuskeywords',
            '_yoast_wpseo_opengraph-title',
            '_yoast_wpseo_opengraph-description',
            '_yoast_wpseo_twitter-title',
            '_yoast_wpseo_twitter-description',
            '_yoast_wpseo_schema_page_type',
            '_yoast_wpseo_schema_article_type',
        ];

        foreach ($yoast_keys as $key) {
            $seo[$key] = get_post_meta($post_id, $key, true) ?: '';
        }
    }

    return $seo;
}

// 🔹 Register Routes
add_action('rest_api_init', function () {
    register_rest_route('sapientseo/v1', '/create-post', [
        'methods' => 'POST',
        'callback' => 'sapient_seo_create_post',
        'permission_callback' => fn($request) => sapient_seo_api_key_permission($request),
    ]);

    register_rest_route('sapientseo/v1', '/update-post', [
        'methods' => 'POST',
        'callback' => 'sapient_seo_update_post',
        'permission_callback' => fn($request) => sapient_seo_api_key_permission($request),
    ]);

    register_rest_route('sapientseo/v1', '/posts/status', [
        'methods' => 'GET',
        'callback' => 'sapient_seo_get_post_status',
        'permission_callback' => fn($request) => sapient_seo_api_key_permission($request),
    ]);

    register_rest_route('sapientseo/v1', '/posts', [
        'methods' => 'GET',
        'callback' => 'sapient_seo_get_all_posts',
        'permission_callback' => fn($request) => sapient_seo_api_key_permission($request),
    ]);

    register_rest_route('sapientseo/v1', '/posts/(?P<id>\d+)', [
        'methods' => 'GET',
        'callback' => 'sapient_seo_get_post_details',
        'permission_callback' => fn($request) => sapient_seo_api_key_permission($request),
    ]);

    register_rest_route('sapientseo/v1', '/publish-post', [
        'methods' => 'POST',
        'callback' => 'sapient_seo_quick_publish_post',
        'permission_callback' => fn($request) => sapient_seo_api_key_permission($request),
    ]);

    register_rest_route('sapientseo/v1', '/delete-post', [
        'methods' => 'POST',
        'callback' => 'sapient_seo_delete_post',
        'permission_callback' => fn($request) => sapient_seo_api_key_permission($request),
    ]);
});

// 🔹 Create Post
function sapient_seo_create_post(WP_REST_Request $request) {
    $params    = $request->get_json_params();
    $title     = sanitize_text_field($params['title'] ?? '');
    $content   = wp_kses_post($params['content'] ?? '');
    $excerpt   = sanitize_text_field($params['excerpt'] ?? '');
    $status    = in_array($params['status'] ?? '', ['draft', 'publish', 'pending', 'future', 'private'], true) ? $params['status'] : 'draft';
    $type      = sanitize_text_field($params['post_type'] ?? 'post');
    $post_date = !empty($params['post_date']) ? sanitize_text_field($params['post_date']) : current_time('mysql');
    $post_date_gmt = get_gmt_from_date($post_date);

    if (empty($title)) {
        return new WP_Error('missing_params', 'Title is required.', ['status' => 400]);
    }

    $post_data = [
        'post_title'    => $title,
        'post_content'  => $content,
        'post_excerpt'  => $excerpt,
        'post_status'   => $status,
        'post_type'     => $type,
        'post_date'     => $post_date,
        'post_date_gmt' => $post_date_gmt,
    ];

    $post_id = wp_insert_post($post_data);
    if (is_wp_error($post_id)) {
        return rest_ensure_response([
            'error'   => 'post_creation_failed',
            'message' => 'Could not create post.',
            'status'  => 500,
        ]);
    }

    sapientseo_apply_fields($post_id, $params);
    return rest_ensure_response(['post_id' => $post_id, 'message' => 'Post created successfully.']);
}

// 🔹 Update Post
function sapient_seo_update_post(WP_REST_Request $request) {
    $params  = $request->get_json_params();
    $post_id = intval($params['post_id'] ?? 0);

    if (!$post_id || get_post_status($post_id) === false) {
        return new WP_Error('invalid_post', 'Post not found.', ['status' => 404]);
    }

    $post_data = ['ID' => $post_id];

    if (array_key_exists('title', $params)) {
        $post_data['post_title'] = sanitize_text_field($params['title']);
    }

    if (array_key_exists('content', $params)) {
        $post_data['post_content'] = wp_kses_post($params['content']);
    }

    if (array_key_exists('excerpt', $params)) {
        $post_data['post_excerpt'] = sanitize_text_field($params['excerpt']);
    }

    if (!empty($params['post_date'])) {
        $post_data['post_date']     = sanitize_text_field($params['post_date']);
        $post_data['post_date_gmt'] = get_gmt_from_date($post_data['post_date']);
    }

    if (isset($params['status']) && in_array($params['status'], ['draft', 'publish', 'pending', 'future', 'private', 'trash'], true)) {
        $post_data['post_status'] = $params['status'];
    }

    $result = wp_update_post($post_data, true);
    if (is_wp_error($result)) {
        return rest_ensure_response([
            'error'   => 'post_update_failed',
            'message' => 'Could not update post.',
            'status'  => 500,
        ]);
    }

    sapientseo_apply_fields($post_id, $params);
    return rest_ensure_response(['post_id' => $post_id, 'message' => 'Post updated successfully.']);
}

// 🔹 Get Post Status
function sapient_seo_get_post_status(WP_REST_Request $request) {
    $post_id = intval($request->get_param('post_id'));

    if (!$post_id || get_post_status($post_id) === false) {
        return new WP_Error('invalid_post', 'Post not found.', ['status' => 404]);
    }

    $status = get_post_status($post_id);
    return rest_ensure_response([
        'post_id' => $post_id,
        'status'  => $status,
    ]);
}

// 🔹 Get All Posts
function sapient_seo_get_all_posts(WP_REST_Request $request) {
    header('Cache-Control: no-cache, must-revalidate, max-age=0');

    $offset   = intval($request->get_param('offset') ?? 0);
    $per_page = $request->get_param('per_page');
    $per_page = is_numeric($per_page) && intval($per_page) > 0 ? intval($per_page) : -1;

    $args = [
        'post_type'              => 'post',
        'post_status'            => ['draft', 'publish', 'future', 'pending'],
        'posts_per_page'         => $per_page,
        'offset'                 => $offset,
        'orderby'                => 'modified',
        'order'                  => 'DESC',
        'no_found_rows'          => false,
        'cache_results'          => false,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ];

    $query = new WP_Query($args);
    $posts = [];

    foreach ($query->posts as $post) {
        $excerpt = has_excerpt($post->ID) ? get_the_excerpt($post->ID) : '';

        $posts[] = [
            'id'          => $post->ID,
            'title'       => html_entity_decode(get_the_title($post->ID)),
            'status'      => $post->post_status,
            'slug'        => $post->post_name,
            'excerpt'     => html_entity_decode($excerpt),
            'created_at'  => get_the_date('c', $post->ID),
            'modified_at' => get_post_modified_time('c', true, $post->ID),
            'url'         => get_permalink($post->ID),
        ];
    }

    return rest_ensure_response([
        'count'  => count($posts),
        'total'  => $query->found_posts,
        'offset' => $offset,
        'posts'  => $posts,
    ]);
}

// 🔹 Get Post Details (includes featured image)
function sapient_seo_get_post_details(WP_REST_Request $request) {
    $post_id = intval($request->get_param('id'));
    $post    = get_post($post_id);

    if (!$post || $post->post_type !== 'post') {
        return new WP_Error('invalid_post', 'Post not found.', ['status' => 404]);
    }

    // ACF fields (only if ACF plugin is active)
    $acf = new stdClass();
    if (defined('ACF_VERSION') && class_exists('ACF') && function_exists('acf_get_field_groups')) {
        $field_groups = acf_get_field_groups(['post_type' => $post->post_type]);
        foreach ($field_groups as $group) {
            $fields = acf_get_fields($group['key']);
            foreach ($fields as $field) {
                $value = get_field($field['name'], $post_id);

                if ($field['type'] === 'image' && is_numeric($value)) {
                    $acf->{$field['name']} = [
                        'id'  => $value,
                        'url' => wp_get_attachment_url($value),
                        'alt' => get_post_meta($value, '_wp_attachment_image_alt', true) ?: '',
                    ];
                } else {
                    $acf->{$field['name']} = $value ?? '';
                }
            }
        }
    }

    // SEO fields
    $seo = sapientseo_collect_seo_fields($post_id);
    $all_meta = get_post_meta($post_id);
    foreach ($all_meta as $key => $value) {
        if (strpos($key, '_yoast_wpseo_') === 0 && !isset($seo[$key])) {
            $seo[$key] = is_array($value) ? $value[0] : $value;
        }
    }

    $categories = wp_get_post_categories($post_id, ['fields' => 'names']);
    $tags       = wp_get_post_tags($post_id, ['fields' => 'names']);

    return rest_ensure_response([
        'id'             => $post_id,
        'title'          => html_entity_decode(get_the_title($post)),
        'content'        => html_entity_decode(apply_filters('the_content', $post->post_content)),
        'excerpt'        => html_entity_decode(get_the_excerpt($post)),
        'status'         => $post->post_status,
        'post_type'      => $post->post_type,
        'slug'           => $post->post_name,
        'url'            => get_permalink($post_id),
        'created_at'     => get_the_date('c', $post),
        'modified_at'    => get_post_modified_time('c', true, $post),
        'acf'            => $acf,
        'seo'            => $seo,
        'categories'     => $categories,
        'tags'           => $tags,
        'featured_image' => has_post_thumbnail($post_id) ? [
            'id'  => get_post_thumbnail_id($post_id),
            'url' => get_the_post_thumbnail_url($post_id, 'full'),
        ] : null,
    ]);
}

// 🔹 Quick Publish
function sapient_seo_quick_publish_post(WP_REST_Request $request) {
    $post_id = intval($request->get_param('post_id'));
    if (!$post_id || get_post_status($post_id) === false) {
        return new WP_Error('invalid_post', 'Post not found.', ['status' => 404]);
    }

    $update = wp_update_post([
        'ID' => $post_id,
        'post_status' => 'publish',
        'post_date' => current_time('mysql'),
        'post_date_gmt' => current_time('mysql', 1),
    ], true);

    if (is_wp_error($update)) {
        return rest_ensure_response([
            'error' => 'publish_failed',
            'message' => 'Could not publish post.',
            'status' => 500,
        ]);
    }

    return rest_ensure_response(['post_id' => $post_id, 'message' => 'Post published successfully.']);
}

// 🔹 Delete Post
function sapient_seo_delete_post(WP_REST_Request $request) {
    $post_id = intval($request->get_param('post_id'));

    if (!$post_id || get_post_status($post_id) === false) {
        return new WP_Error('invalid_post', 'Post not found.', ['status' => 404]);
    }

    $result = wp_delete_post($post_id, true);

    if (!$result) {
        return rest_ensure_response([
            'error' => 'delete_failed',
            'message' => 'Could not delete post.',
            'status' => 500,
        ]);
    }

    return rest_ensure_response(['post_id' => $post_id, 'message' => 'Post deleted successfully.']);
}