<?php
if (!defined('ABSPATH')) {
    exit;
}




// Register the REST API route
add_action('rest_api_init', function () {
    register_rest_route('sapientseo/v1', '/links', [
        'methods'  => 'GET',
        'callback' => 'sapient_seo_get_published_links',
        'permission_callback' => function ($request) {
            return sapient_seo_api_key_permission($request);
        }    
    ]);
});


// Fetch post/page schemas
function sapient_seo_get_published_links(WP_REST_Request $request) {
    $args = [
        'post_status'    => 'publish',
        'posts_per_page' => $request->get_param('per_page') ?: 10, // Default 10 per page
        'paged'          => $request->get_param('page') ?: 1, // Default page 1
        'orderby'        => 'date',
        'order'          => 'DESC'
    ];

    // 🔹 Filter by post type (`?type=post,page,custom_type`)
    if ($post_type = $request->get_param('type')) {
        $args['post_type'] = explode(',', $post_type); // Support multiple types
    } else {
        $args['post_type'] = 'any'; // Default: All post types
    }

    // 🔹 Search (`?search=keyword`)
    if ($search = $request->get_param('search')) {
        $args['s'] = sanitize_text_field($search);
    }

    // 🔹 Check if full metadata should be included (`?metadata=true`)
    $include_metadata = filter_var($request->get_param('metadata'), FILTER_VALIDATE_BOOLEAN);

    $query = new WP_Query($args);
    $links = [];

    foreach ($query->posts as $post) {
        // Get excerpt (summary)
        $summary = get_the_excerpt($post->ID);
        
        // If no excerpt, check for Yoast meta description
        if (empty($summary)) {
            $summary = get_post_meta($post->ID, '_yoast_wpseo_metadesc', true) ?: '';
        }

        // If still no summary, truncate the first 150 characters of post content
        if (empty($summary)) {
            $summary = wp_trim_words(wp_strip_all_tags($post->post_content), 30, '...');
        }

        $links[] = [
            'id'         => $post->ID,
            'title'      => get_the_title($post->ID),
            'url'        => get_permalink($post->ID),
            'post_type'  => get_post_type($post->ID),
            'summary'    => $summary, // Always included
            'meta'       => $include_metadata ? get_post_meta($post->ID) : null, // Optional metadata
            'date'       => get_the_date('Y-m-d H:i:s', $post->ID),
            'author'     => get_the_author_meta('display_name', $post->post_author)
        ];
    }

    return rest_ensure_response([
        'total'        => $query->found_posts,
        'per_page'     => (int) $args['posts_per_page'],
        'current_page' => (int) $args['paged'],
        'links'        => $links
    ]);
}

// Register the REST API route
add_action('rest_api_init', function () {
    register_rest_route('sapientseo/v1', '/internal-links', [
        'methods'  => 'GET',
        'callback' => 'sapient_seo_get_internal_links',
        'permission_callback' => function ($request) {
            return sapient_seo_api_key_permission($request);
        }  
    ]);
});

function sapient_seo_get_internal_links(WP_REST_Request $request) {
    global $wpdb;
    $target_url = esc_url_raw($request->get_param('url'));

    if (!$target_url) {
        return new WP_Error('missing_url', 'You must provide a URL to check.', ['status' => 400]);
    }

    // 🔹 Normalize URL (remove trailing slash for consistency)
    $normalized_url = rtrim($target_url, '/');
    $normalized_url_with_slash = $normalized_url . '/';

    // 🔹 Match exact URL, allowing optional trailing slash
    $regexp_query = '(^|[^a-zA-Z0-9])(' . preg_quote($normalized_url, '/') . '|' . preg_quote($normalized_url_with_slash, '/') . ')([^a-zA-Z0-9]|$)';

    $results = [];
    $seen_post_ids = [];

    // 🔹 Search for exact URL match in post content
    $posts = $wpdb->get_results($wpdb->prepare(
        "SELECT ID, post_title FROM {$wpdb->posts} 
         WHERE post_status = 'publish' 
         AND post_type IN ('post', 'page', 'custom_post_type') 
         AND (post_content REGEXP %s OR post_content REGEXP %s)",
        $regexp_query, $regexp_query
    ));

    foreach ($posts as $post) {
        $post_id = $post->ID;
        $clean_url = rtrim(get_permalink($post_id), '/');

        if (!in_array($post_id, $seen_post_ids)) {
            $results[] = [
                'id'    => $post_id,
                'title' => $post->post_title,
                'url'   => esc_url($clean_url),
                'source' => 'post_content'
            ];
            $seen_post_ids[] = $post_id;
        }
    }

    // 🔹 Search for exact URL match in ACF fields (`wp_postmeta`)
    $acf_meta = $wpdb->get_results($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} 
         WHERE (meta_value REGEXP %s OR meta_value REGEXP %s)",
        $regexp_query, $regexp_query
    ));

    foreach ($acf_meta as $meta) {
        $post_id = $meta->post_id;
        $clean_url = rtrim(get_permalink($post_id), '/');

        if (!in_array($post_id, $seen_post_ids)) {
            $results[] = [
                'id'    => $post_id,
                'title' => get_the_title($post_id),
                'url'   => esc_url($clean_url),
                'source' => 'acf_field'
            ];
            $seen_post_ids[] = $post_id;
        }
    }

    return rest_ensure_response([
        'target_url' => $target_url,
        'link_count' => count($results),
        'links'      => $results
    ]);
}