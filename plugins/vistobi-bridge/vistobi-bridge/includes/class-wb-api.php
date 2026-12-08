<?php
if (!defined('ABSPATH')) exit;

class Vistobi_Bridge_API {
    const NAMESPACE = 'vistobi-bridge/v1';
    // Connections made before 1.3.2 use this address; it keeps working.
    const LEGACY_NAMESPACE = 'wordpress-bridge/v1';

    public static function register_routes() {
        foreach ([self::NAMESPACE, self::LEGACY_NAMESPACE] as $ns) self::register_namespace($ns);
    }

    private static function register_namespace($ns) {
        register_rest_route($ns, '/site', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [__CLASS__, 'site'],
            'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
        ]);

        register_rest_route($ns, '/content', [[
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [__CLASS__, 'create_post'],
            'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
        ], [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [__CLASS__, 'content'],
            'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
            'args' => [
                'type' => ['default' => 'post'],
                'page' => ['default' => 1, 'sanitize_callback' => 'absint'],
                'per_page' => ['default' => 20, 'sanitize_callback' => 'absint'],
                'status' => ['default' => 'publish'],
                'modified_after' => ['default' => ''],
            ],
        ]]);

        register_rest_route($ns, '/content/(?P<id>\d+)', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [__CLASS__, 'get_post'],
                'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
            ],
            [
                'methods' => ['PUT', 'PATCH'],
                'callback' => [__CLASS__, 'update_post'],
                'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
            ],
        ]);

        register_rest_route($ns, '/posts/(?P<id>\d+)', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [__CLASS__, 'get_post'],
                'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
            ],
            [
                'methods' => ['PUT', 'PATCH'],
                'callback' => [__CLASS__, 'update_post'],
                'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
            ],
        ]);

        register_rest_route($ns, '/posts', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [__CLASS__, 'create_post'],
            'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
        ]);

        register_rest_route($ns, '/media', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [__CLASS__, 'upload_media'],
            'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
        ]);

        register_rest_route($ns, '/categories', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [__CLASS__, 'categories'],
            'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
        ]);

        register_rest_route($ns, '/tags', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [__CLASS__, 'tags'],
            'permission_callback' => ['Vistobi_Bridge_Auth', 'permission_callback'],
        ]);
    }

    public static function site() {
        return rest_ensure_response([
            'success' => true,
            'plugin_version' => VISTOBI_BRIDGE_VERSION,
            'wordpress_version' => get_bloginfo('version'),
            'site_name' => get_bloginfo('name'),
            'site_url' => home_url('/'),
            'api_base' => rest_url(self::NAMESPACE),
            'yoast_detected' => defined('WPSEO_VERSION'),
            'rank_math_detected' => defined('RANK_MATH_VERSION') || class_exists('RankMath'),
            'seo_plugin' => Vistobi_Bridge_SEO::active_plugin(),
            'seo_plugin_version' => Vistobi_Bridge_SEO::plugin_version(),
            'content_types' => Vistobi_Bridge_Posts::allowed_types(),
            'features' => ['seo_fields', 'rank_math', 'content_analysis', 'pages', 'products'],
        ]);
    }

    public static function content(WP_REST_Request $request) {
        $type = sanitize_key((string) $request->get_param('type'));
        if (!in_array($type, Vistobi_Bridge_Posts::allowed_types(), true)) {
            // Asking for products on a site without WooCommerce returns an empty list, never blog posts.
            if ($type === 'product') {
                return rest_ensure_response(['success' => true, 'type' => $type, 'page' => 1, 'per_page' => 0, 'total' => 0, 'total_pages' => 0, 'items' => []]);
            }
            $type = 'post';
        }
        $page = max(1, (int) $request->get_param('page'));
        $per_page = min(100, max(1, (int) $request->get_param('per_page')));
        // Accepts one status or a comma-separated list ("publish,draft,private").
        $allowed_status = ['publish', 'draft', 'private', 'pending', 'future'];
        $status = array_values(array_intersect(
            array_map('sanitize_key', explode(',', (string) ($request->get_param('status') ?: 'publish'))),
            $allowed_status
        ));
        if (!$status) $status = ['publish'];
        // Drafts and private items only when the chosen user may see them.
        $type_object = get_post_type_object($type);
        if ($type_object && !Vistobi_Bridge_Auth::owner_can($type_object->cap->edit_others_posts)) {
            $status = array_values(array_diff($status, ['draft', 'private', 'pending', 'future']));
            if (!$status) $status = ['publish'];
        }

        $args = [
            'post_type' => $type,
            'post_status' => $status,
            'posts_per_page' => $per_page,
            'paged' => $page,
            'orderby' => 'modified',
            'order' => 'DESC',
        ];

        if ($request->get_param('modified_after')) {
            $args['date_query'] = [[
                'column' => 'post_modified_gmt',
                'after' => sanitize_text_field($request->get_param('modified_after')),
                'inclusive' => true,
            ]];
        }

        $query = new WP_Query($args);
        $items = array_map([Vistobi_Bridge_Posts::class, 'serialize_post'], $query->posts);

        $response = rest_ensure_response([
            'success' => true,
            'type' => $type,
            'page' => $page,
            'per_page' => $per_page,
            'total' => (int) $query->found_posts,
            'total_pages' => (int) $query->max_num_pages,
            'items' => $items,
        ]);

        $response->header('X-WB-Total', (string) $query->found_posts);
        $response->header('X-WB-Total-Pages', (string) $query->max_num_pages);
        return $response;
    }

    public static function get_post(WP_REST_Request $request) {
        $post = get_post(absint($request['id']));
        if (!$post || !in_array($post->post_type, Vistobi_Bridge_Posts::allowed_types(), true)) {
            return new WP_Error('wb_not_found', 'Post not found.', ['status' => 404]);
        }
        if ($post->post_status !== 'publish' && !Vistobi_Bridge_Auth::owner_can('edit_post', $post->ID)) {
            return Vistobi_Bridge_Auth::forbidden();
        }
        return rest_ensure_response(['success' => true, 'post' => Vistobi_Bridge_Posts::serialize_post($post)]);
    }

    public static function create_post(WP_REST_Request $request) {
        $data = $request->get_json_params();
        if (!is_array($data)) return new WP_Error('wb_invalid_json', 'Invalid JSON body.', ['status' => 400]);
        if (empty($data['title'])) return new WP_Error('wb_missing_title', 'Title is required.', ['status' => 400]);
        $allowed = Vistobi_Bridge_Posts::check_capabilities($data);
        if (is_wp_error($allowed)) return $allowed;

        $post = Vistobi_Bridge_Posts::create_or_update($data);
        if (is_wp_error($post)) return $post;

        return new WP_REST_Response(['success' => true, 'post' => Vistobi_Bridge_Posts::serialize_post($post)], 201);
    }

    public static function update_post(WP_REST_Request $request) {
        $post_id = absint($request['id']);
        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, Vistobi_Bridge_Posts::allowed_types(), true)) {
            return new WP_Error('wb_not_found', 'Post not found.', ['status' => 404]);
        }

        $data = $request->get_json_params();
        if (!is_array($data)) return new WP_Error('wb_invalid_json', 'Invalid JSON body.', ['status' => 400]);
        $allowed = Vistobi_Bridge_Posts::check_capabilities($data, $post);
        if (is_wp_error($allowed)) return $allowed;

        $updated = Vistobi_Bridge_Posts::create_or_update($data, $post_id);
        if (is_wp_error($updated)) return $updated;

        return rest_ensure_response(['success' => true, 'post' => Vistobi_Bridge_Posts::serialize_post($updated)]);
    }

    // Only two image hosts are accepted: Pexels stock photos, and the Vistobi file storage
    // (pictures the site owner uploaded in Vistobi, AI pictures and Pixabay copies made there).
    public static function allowed_image_url($url) {
        if (!$url || strpos($url, 'https://') !== 0) return false;
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        if ($host === 'images.pexels.com') return true;
        return $host === 'base44.app' && (bool) preg_match('#^/api/apps/[a-f0-9]{24}/files/#', $path);
    }

    // Downloads a chosen picture, scales it down and stores it in the media library as WebP,
    // with its alt text, title, caption and description.
    public static function upload_media(WP_REST_Request $request) {
        $data = $request->get_json_params();
        if (!is_array($data)) return new WP_Error('wb_invalid_json', 'Invalid JSON body.', ['status' => 400]);
        if (!Vistobi_Bridge_Auth::owner_can('upload_files')) return Vistobi_Bridge_Auth::forbidden();
        $parent = isset($data['post_id']) ? absint($data['post_id']) : 0;
        if ($parent && !Vistobi_Bridge_Auth::owner_can('edit_post', $parent)) return Vistobi_Bridge_Auth::forbidden();
        $url = isset($data['url']) ? esc_url_raw($data['url']) : '';
        if (!self::allowed_image_url($url)) {
            return new WP_Error('wb_bad_url', 'Only Pexels and Vistobi image URLs are accepted.', ['status' => 400]);
        }
        $max = isset($data['max_width']) ? absint($data['max_width']) : 1600;
        $max = min(2400, max(320, $max ? $max : 1600));
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $tmp = download_url($url, 30);
        if (is_wp_error($tmp)) return $tmp;

        $editor = wp_get_image_editor($tmp);
        if (is_wp_error($editor)) { wp_delete_file($tmp); return $editor; }
        if (!$editor->supports_mime_type('image/webp')) {
            wp_delete_file($tmp);
            return new WP_Error('wb_no_webp', 'This server cannot create WebP images.', ['status' => 500]);
        }
        $size = $editor->get_size();
        if (!empty($size['width']) && $size['width'] > $max) $editor->resize($max, null, false);
        $editor->set_quality(82);

        $uploads = wp_upload_dir();
        $base = sanitize_file_name(!empty($data['filename']) ? $data['filename'] : 'image');
        $file = wp_unique_filename($uploads['path'], $base . '.webp');
        $saved = $editor->save(trailingslashit($uploads['path']) . $file, 'image/webp');
        wp_delete_file($tmp);
        if (is_wp_error($saved)) return $saved;

        $attach_id = wp_insert_attachment([
            'post_mime_type' => 'image/webp',
            'post_title' => isset($data['title']) ? sanitize_text_field($data['title']) : $base,
            'post_excerpt' => isset($data['caption']) ? wp_kses_post($data['caption']) : '',
            'post_content' => isset($data['description']) ? sanitize_textarea_field($data['description']) : '',
            'post_status' => 'inherit',
            'post_author' => Vistobi_Bridge_Auth::owner_id(),
        ], $saved['path'], $parent, true);
        if (is_wp_error($attach_id)) return $attach_id;

        require_once ABSPATH . 'wp-admin/includes/image.php';
        wp_update_attachment_metadata($attach_id, wp_generate_attachment_metadata($attach_id, $saved['path']));
        if (!empty($data['alt'])) update_post_meta($attach_id, '_wp_attachment_image_alt', sanitize_text_field($data['alt']));

        return new WP_REST_Response([
            'success' => true,
            'id' => (int) $attach_id,
            'url' => wp_get_attachment_url($attach_id),
        ], 201);
    }

    public static function categories() {
        $terms = get_categories(['hide_empty' => false]);
        return rest_ensure_response([
            'success' => true,
            'items' => array_map(function($term) {
                return ['id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug, 'count' => $term->count];
            }, $terms),
        ]);
    }

    public static function tags() {
        $terms = get_tags(['hide_empty' => false]);
        return rest_ensure_response([
            'success' => true,
            'items' => array_map(function($term) {
                return ['id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug, 'count' => $term->count];
            }, $terms),
        ]);
    }
}
