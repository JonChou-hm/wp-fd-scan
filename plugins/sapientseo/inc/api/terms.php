<?php
if (!defined('ABSPATH')) {
    exit;
}

// Register REST API Routes
add_action('rest_api_init', function() {
    register_rest_route('sapientseo/v1', '/categories-tags', [
        'methods'  => 'GET',
        'callback' => 'sapient_seo_get_categories_tags',
        'permission_callback' => function ($request) {
            return sapient_seo_api_key_permission($request);
        }
    ]);

    register_rest_route('sapientseo/v1', '/terms/(?P<id>\d+)', [
        'methods'  => 'PATCH',
        'callback' => 'sapient_seo_update_term_description',
        'permission_callback' => function ($request) {
            return sapient_seo_api_key_permission($request);
        }
    ]);

    register_rest_route('sapientseo/v1', '/terms/bulk', [
        'methods'  => 'PATCH',
        'callback' => 'sapient_seo_bulk_update_terms',
        'permission_callback' => function ($request) {
            return sapient_seo_api_key_permission($request);
        }
    ]);
});

// Fetch categories & tags
function sapient_seo_get_categories_tags() {
    $categories = get_terms(['taxonomy' => 'category', 'hide_empty' => false]);
    $tags = get_terms(['taxonomy' => 'post_tag', 'hide_empty' => false]);

    $response = [
        'categories' => array_map(function($cat) {
            return [
                'id' => $cat->term_id,
                'name' => html_entity_decode($cat->name),
                'slug' => $cat->slug,
                'description' => html_entity_decode($cat->description),
                'type' => 'category',
                'count' => $cat->count,
            ];
        }, $categories),

        'tags' => array_map(function($tag) {
            return [
                'id' => $tag->term_id,
                'name' => html_entity_decode($tag->name),
                'slug' => $tag->slug,
                'description' => html_entity_decode($tag->description),
                'type' => 'post_tag',
                'count' => $tag->count,
            ];
        }, $tags),
    ];

    return new WP_REST_Response($response, 200);
}

// Update single term
function sapient_seo_update_term_description(WP_REST_Request $request) {
    $term_id     = (int) $request->get_param('id');
    $taxonomy    = $request->get_param('taxonomy');
    $description = $request->get_param('description');

    if (!$term_id || !$taxonomy || !in_array($taxonomy, ['category', 'post_tag'], true)) {
        return new WP_REST_Response(['error' => 'Invalid parameters.'], 400);
    }

    $updated = wp_update_term($term_id, $taxonomy, ['description' => $description]);

    if (is_wp_error($updated)) {
        return new WP_REST_Response(['error' => $updated->get_error_message()], 500);
    }

    return new WP_REST_Response(['success' => true, 'term_id' => $term_id], 200);
}

// Bulk update terms
function sapient_seo_bulk_update_terms(WP_REST_Request $request) {
    $updates = $request->get_json_params();

    if (!is_array($updates)) {
        return new WP_REST_Response(['error' => 'Invalid payload format. Expected array.'], 400);
    }

    $results = [];

    foreach ($updates as $item) {
        $id = isset($item['id']) ? (int) $item['id'] : null;
        $taxonomy = $item['taxonomy'] ?? null;
        $description = $item['description'] ?? '';

        if (!$id || !in_array($taxonomy, ['category', 'post_tag'], true)) {
            $results[] = ['id' => $id, 'success' => false, 'error' => 'Invalid parameters.'];
            continue;
        }

        $result = wp_update_term($id, $taxonomy, ['description' => $description]);

        if (is_wp_error($result)) {
            $results[] = ['id' => $id, 'success' => false, 'error' => $result->get_error_message()];
        } else {
            $results[] = ['id' => $id, 'success' => true];
        }
    }

    return new WP_REST_Response($results, 200);
}