<?php
if (!defined('ABSPATH')) {
    exit;
}


// Register REST API Route
add_action('rest_api_init', function() {
    register_rest_route('sapientseo/v1', '/schemas', [
        'methods'  => 'GET',
        'callback' => 'sapient_seo_get_schemas',
        'permission_callback' => function ($request) {
            return sapient_seo_api_key_permission($request);
        }
    ]);
});

// Function to handle repeater fields
function sapient_seo_get_acf_field_schema($field) {
    $schema = ['type' => $field['type']];

    // 🔹 Handle Relationship Fields
    if ($field['type'] === 'relationship') {
        $schema['allowed_post_types'] = $field['post_type'] ?? [];

        // Fetch possible relationship options
        $related_posts = get_posts([
            'post_type'      => $field['post_type'],
            'post_status'    => 'publish',
            'posts_per_page' => 10, 
        ]);

        $schema['options'] = array_map(function ($post) {
            return [
                'id'        => $post->ID,
                'post_type' => $post->post_type,
                'title'     => get_the_title($post->ID),
                'status'    => get_post_status($post->ID),
            ];
        }, $related_posts);
    }

    // 🔹 Handle Repeater Fields
    if ($field['type'] === 'repeater' && !empty($field['sub_fields'])) {
        $schema['sub_fields'] = [];
        foreach ($field['sub_fields'] as $sub_field) {
            $schema['sub_fields'][$sub_field['name']] = sapient_seo_get_acf_field_schema($sub_field);
        }
    }

    return $schema;
}

// Fetch post/page schemas
function sapient_seo_get_schemas() {
    global $wpdb;
    $post_types = get_post_types(['public' => true], 'objects'); 
    $schemas = [];

    foreach ($post_types as $post_type => $object) {
        // Base Schema
        $schema = [
            'title'         => "string",
            'content'       => "string",
            'excerpt'       => "string",
            'slug'          => "string",
            'status'        => "string",
            'type'          => "string",
            'author'        => "integer",
            'date'          => "datetime",
            'modified'      => "datetime",
            'categories'    => "array[string]",
            'tags'          => "array[string]",
            'featured_image' => "string (URL)",
        ];

        // 🔹 Get Registered Post Meta Fields
        $custom_fields = get_registered_meta_keys('post', $post_type);
        if (!empty($custom_fields) && is_array($custom_fields)) { 
            foreach ($custom_fields as $field) {
                if (is_string($field) && !isset($schema[$field])) { 
                    $schema[$field] = "unknown"; 
                }
            }
        }

        // 🔹 Detect ACF Fields for Post Types (if ACF is installed)
        if (function_exists('acf_get_field_groups')) {
            $acf_groups = acf_get_field_groups(['post_type' => $post_type]);

            if (!empty($acf_groups) && is_array($acf_groups)) {
                foreach ($acf_groups as $group) {
                    $fields = acf_get_fields($group['ID']);
                    if (!empty($fields) && is_array($fields)) {
                        foreach ($fields as $field) {
                            if (isset($field['name']) && isset($field['type'])) {
                                $schema['acf'][$field['name']] = $field['type'];
                            }
                        }
                    }
                }
            }
        }

        // 🔹 Fetch Yoast SEO Fields
        if (class_exists('WPSEO_Options')) {
            $yoast_meta_keys = [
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

            $seo_fields = [];
            foreach ($yoast_meta_keys as $meta_key) {
                $seo_fields[$meta_key] = "string";
            }

            $schema['seo'] = $seo_fields;
        }

        $schemas[$post_type] = $schema;
    }

    // 🔹 Fetch Page Templates & Their ACF Fields
    $templates = wp_get_theme()->get_page_templates();
    $schemas['page_templates'] = [];

    foreach ($templates as $template_path => $template_name) {
        $schemas['page_templates'][$template_name] = [
            'template'   => $template_name,
            'acf_fields' => [],
        ];

        // Get ACF Fields for Each Page Template
        if (function_exists('acf_get_field_groups')) {
            $acf_groups = acf_get_field_groups();

            foreach ($acf_groups as $group) {
                if (!isset($group['ID']) || empty($group['location'])) {
                    continue;
                }

                $matches_template = false;
                foreach ($group['location'] as $rules) {
                    foreach ($rules as $rule) {
                        if ($rule['param'] === 'page_template' && $rule['value'] === $template_path) {
                            $matches_template = true;
                            break 2;
                        }
                    }
                }

                if ($matches_template) {
                    $fields = acf_get_fields($group['ID']);
                    if (!empty($fields) && is_array($fields)) {
                        foreach ($fields as $field) {
                            if (isset($field['name']) && isset($field['type'])) {
                                $schemas['page_templates'][$template_name]['acf_fields'][$field['name']] = sapient_seo_get_acf_field_schema($field);
                            }
                        }
                    }
                }
            }
        }
    }

    return new WP_REST_Response($schemas, 200);
}