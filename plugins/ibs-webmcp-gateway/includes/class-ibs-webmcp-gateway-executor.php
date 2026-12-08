<?php

if (! defined('ABSPATH')) {
    exit;
}

if (! class_exists('Ibs_WebMCP_Gateway_Executor')) {

    class Ibs_WebMCP_Gateway_Executor
    {
        public static function run($ibs_webmcp_gateway_tool, $params = [])
        {

            // $ibs_webmcp_gateway_tool = sanitize_text_field($ibs_webmcp_gateway_tool);

            $ibs_webmcp_gateway_tool = sanitize_key($ibs_webmcp_gateway_tool);

            $ibs_webmcp_enabled = get_option('ibs_webmcp_gateway_enable', 0);

            if (! $ibs_webmcp_enabled) {
                return [
                    "success" => false,
                    "error" => "IBS WebMCP Gateway is disabled by admin"
                ];
            }

            $woo_enabled = (bool) get_option(
                'ibs_webmcp_gateway_enable_woocommerce',
                0
            );

            $tool_schema = ibs_webmcp_gateway_get_tool_schema($ibs_webmcp_gateway_tool);

            if (! $woo_enabled) {

                if ($tool_schema && isset($tool_schema['group']) && $tool_schema['group'] === 'woocommerce') {

                    return [
                        "success" => false,
                        "error" => "WooCommerce tools are disabled by admin"
                    ];

                }

                if (strpos($ibs_webmcp_gateway_tool, 'wc_') === 0) {
                    return [
                        "success" => false,
                        "error" => "WooCommerce tools are disabled by admin"
                    ];
                }
            }

            Ibs_Webmcp_Gateway_Logger::log(
                'Tool execution completed: ' . sanitize_key($ibs_webmcp_gateway_tool)
            );

            if (class_exists('Ibs_Webmcp_Gateway_Tool_Registry')) {

                $registry = Ibs_Webmcp_Gateway_Tool_Registry::instance();
                $custom_tool = $registry->get_tool($ibs_webmcp_gateway_tool);

                if ($custom_tool) {
                    return $registry->execute($ibs_webmcp_gateway_tool, $params);
                }

            }

            switch ($ibs_webmcp_gateway_tool) {

                case 'search_posts':
                    return self::search_posts($params);

                case 'get_post':
                    return self::get_post($params);

                case 'get_menu':
                    return self::get_menu($params);

                case 'get_categories':
                    return self::get_categories($params);

                case 'get_site_info':
                    return self::get_site_info();

                case 'get_posts':
                    return self::get_posts($params);


                case 'wc_search_products':
                    return Ibs_Webmcp_Gateway_Products::wc_search_products($params);

                case 'wc_get_product':
                    return Ibs_Webmcp_Gateway_Products::wc_get_product($params);

                case 'wc_get_checkout_fields':
                    return Ibs_Webmcp_Gateway_Products::wc_get_checkout_fields($params);

                case 'wc_get_product_categories':
                    return Ibs_Webmcp_Gateway_Products::wc_get_product_categories($params);

                case 'wc_get_products_by_category':
                    return Ibs_Webmcp_Gateway_Products::wc_get_products_by_category($params);

                default:
                    Ibs_Webmcp_Gateway_Logger::log(
                        'Unknown tool requested: ' . $ibs_webmcp_gateway_tool,
                        'ERROR'
                    );

                    return [
                        "success" => false,
                        "error"   => "Tool not found"
                    ];
            }
        }

        private static function search_posts($params)
        {

            global $wpdb;

            if (isset($params['query']) && !is_string($params['query'])) {
                return [
                    'success' => false,
                    'error'   => 'Invalid search query.',
                ];
            }

            $search = isset($params['query'])
                ? trim(sanitize_text_field($params['query']))
                : '';

            $allowed_post_types = [ 'post', 'page' ];

            if (isset($params['post_type']) && !is_string($params['post_type'])) {
                return [
                    'success' => false,
                    'error'   => 'Invalid post type.',
                ];
            }

            $post_type = isset($params['post_type'])
                ? sanitize_key($params['post_type'])
                : 'any';

            if ($post_type === 'any') {

                $post_type = $allowed_post_types;

            } elseif (! in_array($post_type, $allowed_post_types, true)) {

                $post_type = 'post';
            }

            if (
                (isset($params['per_page']) && !is_numeric($params['per_page'])) ||
                (isset($params['page']) && !is_numeric($params['page']))
            ) {
                return [
                    'success' => false,
                    'error'   => 'Invalid pagination parameters.',
                ];
            }

            $per_page = isset($params['per_page'])
                ? min(20, max(1, intval($params['per_page'])))
                : 10;

            $page = isset($params['page'])
                ? max(1, intval($params['page']))
                : 1;

            $fuzzy_search = true;

            if (isset($params['fuzzy_search'])) {

                if (
                    !is_bool($params['fuzzy_search']) &&
                    !is_string($params['fuzzy_search']) &&
                    !is_int($params['fuzzy_search'])
                ) {
                    return [
                        'success' => false,
                        'error'   => 'Invalid fuzzy_search parameter.',
                    ];
                }

                $fuzzy_search = filter_var(
                    $params['fuzzy_search'],
                    FILTER_VALIDATE_BOOLEAN,
                    FILTER_NULL_ON_FAILURE
                );

                if (null === $fuzzy_search) {
                    return [
                        'success' => false,
                        'error'   => 'Invalid fuzzy_search parameter.',
                    ];
                }
            }

            // Normalize inputs (important for cache stability)
            $search = strtolower(trim(substr($search, 0, 100)));
            $post_type_key = is_array($post_type) ? implode(',', $post_type) : $post_type;

            $fuzzy_key = $fuzzy_search ? '1' : '0';

            $search_cache_key = 'webmcp_search_posts_' . md5(
                $search . '|' .
                $post_type_key . '|' .
                $per_page . '|' .
                $page . '|' .
                $fuzzy_key
            );


            $cached = get_transient($search_cache_key);

            if (false !== $cached) {
                return $cached;
            }

            $args = [
                'post_type'           => $post_type,
                'post_status'         => 'publish',
                'posts_per_page'      => $per_page,
                'paged'               => $page,
                'ignore_sticky_posts' => true,
                'orderby'             => 'date',
                'order'               => 'DESC',
            ];

            if (! empty($search)) {
                $args['s'] = $search;
            }

            $query = new WP_Query($args);


            if (
                $fuzzy_search &&
                ! $query->have_posts() &&
                ! empty($search)
            ) {

                $similar_posts_cache_key = 'webmcp_gateway_similar_posts_' . md5($search);

                $similar_posts = wp_cache_get(
                    $similar_posts_cache_key,
                    'webmcp_gateway'
                );

                if (false === $similar_posts) {

                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                    $similar_posts = $wpdb->get_results(
                        $wpdb->prepare(
                            "
                            SELECT ID, post_title, post_name, post_type, post_date
                            FROM {$wpdb->posts}
                            WHERE post_status = 'publish'
                            AND post_password = ''
                            AND post_type IN ('post','page')
                            AND post_title LIKE %s
                            LIMIT 10
                            ",
                            '%' . $wpdb->esc_like($search) . '%'
                        )
                    );

                    wp_cache_set(
                        $similar_posts_cache_key,
                        $similar_posts,
                        'webmcp_gateway',
                        10 * MINUTE_IN_SECONDS
                    );
                }


                if (empty($similar_posts)) {


                    $all_posts_cache_key = 'webmcp_gateway_all_posts_list';

                    $all_posts = wp_cache_get(
                        $all_posts_cache_key,
                        'webmcp_gateway'
                    );

                    if (false === $all_posts) {

                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                        $all_posts = $wpdb->get_results(
                            "
                            SELECT ID, post_title, post_name, post_type, post_date
                            FROM {$wpdb->posts}
                            WHERE post_status = 'publish'
                            AND post_password = ''
                            AND post_type IN ('post','page')
                            LIMIT 200
                            "
                        );

                        wp_cache_set(
                            $all_posts_cache_key,
                            $all_posts,
                            'webmcp_gateway',
                            10 * MINUTE_IN_SECONDS
                        );
                    }

                    $matched = [];

                    foreach ($all_posts as $post) {

                        $title = strtolower(
                            $post->post_title
                        );

                        $input = strtolower(
                            $search
                        );

                        similar_text(
                            $input,
                            $title,
                            $percent
                        );


                        if ($percent >= 55) {

                            $post->similarity = $percent;

                            $matched[] = $post;
                        }
                    }

                    usort($matched, function ($a, $b) {

                        return $b->similarity <=> $a->similarity;
                    });

                    $similar_posts = array_slice(
                        $matched,
                        0,
                        10
                    );
                }

                if (! empty($similar_posts)) {

                    $query->posts = $similar_posts;

                    $query->found_posts = count(
                        $similar_posts
                    );

                    $query->max_num_pages = 1;
                }
            }

            $results = [];

            if (! empty($query->posts)) {

                foreach ($query->posts as $post) {

                    $results[] = [

                        "id" => $post->ID,

                        "title" => $post->post_title,

                        "slug" => $post->post_name,

                        "url" => get_permalink(
                            $post->ID
                        ),

                        "excerpt" => get_the_excerpt(
                            $post->ID
                        ),

                        "type" => $post->post_type,

                        "date" => wp_date(
                            get_option('date_format') . ' ' .
                            get_option('time_format'),
                            strtotime($post->post_date)
                        )
                    ];
                }
            }

            wp_reset_postdata();

            $response = [
                "success" => true,
                "data" => [
                    "results" => $results,
                    "pagination" => [
                        "total" => (int) $query->found_posts,
                        "pages" => (int) $query->max_num_pages,
                        "current_page" => (int) $page,
                        "per_page" => (int) $per_page
                    ]
                ]
            ];

            set_transient(
                $search_cache_key,
                $response,
                10 * MINUTE_IN_SECONDS
            );

            return $response;
        }

        private static function get_post($params)
        {

            if (
                isset($params['id']) &&
                filter_var($params['id'], FILTER_VALIDATE_INT) === false
            ) {
                return [
                    'success' => false,
                    'error'   => 'Invalid post ID.',
                ];
            }

            $id = isset($params['id']) ? absint($params['id']) : 0;

            if (isset($params['slug']) && !is_string($params['slug'])) {
                return [
                    'success' => false,
                    'error'   => 'Invalid post slug.',
                ];
            }

            $slug = isset($params['slug'])
                ? sanitize_title($params['slug'])
                : '';

            if (isset($params['query']) && !is_string($params['query'])) {
                return [
                    'success' => false,
                    'error'   => 'Invalid search query.',
                ];
            }

            $query = isset($params['query'])
                ? sanitize_text_field($params['query'])
                : '';


            if (! $id && empty($slug) && empty($query)) {

                return [
                    "success" => false,
                    "error"   => "Please provide id, slug, or query."
                ];
            }

            // ================================
            // SAFE CACHE KEY (FIXED LOGIC)
            // ================================

            if ($id > 0) {
                $cache_base = 'id:' . $id;

            } elseif (!empty($slug)) {
                $slug = strtolower(trim(substr($slug, 0, 80)));
                $cache_base = 'slug:' . $slug;

            } else {
                $query = strtolower(trim(substr($query, 0, 100)));
                $cache_base = 'query:' . $query;
            }

            // $cache_key = 'webmcp_connect_post_' . md5($cache_base);
            $cache_key = 'webmcp_connect_post_v2_' . md5($cache_base);

            $cached = get_transient($cache_key);

            if (false !== $cached) {
                return $cached;
            }

            $post = null;

            if ($id) {

                $post = get_post($id);
            } elseif (! empty($slug)) {

                $posts = get_posts([
                    'post_type'      => [ 'post', 'page' ],
                    'post_status'    => 'publish',
                    'posts_per_page' => 1,
                    'name'           => $slug,
                ]);

                if (! empty($posts)) {

                    $post = $posts[0];

                } else {

                    $posts = get_posts([
                        'post_type'      => [ 'post', 'page' ],
                        'post_status'    => 'publish',
                        'posts_per_page' => 1,
                        's'              => str_replace('-', ' ', $slug),
                    ]);

                    if (! empty($posts)) {
                        $post = $posts[0];
                    }
                }
            } elseif (! empty($query)) {

                $posts = get_posts([
                    'post_type'      => [ 'post', 'page' ],
                    'post_status'    => 'publish',
                    'posts_per_page' => 1,
                    's'              => $query,
                ]);

                if (! empty($posts)) {
                    $post = $posts[0];
                }
            }

            if (
                ! $post ||
                ! is_post_publicly_viewable($post) ||
                $post->post_status !== 'publish' ||
                ! empty($post->post_password)
            ) {

                return [
                    "success" => false,
                    "error"   => "Post not found."
                ];
            }

            $response = [
                "success" => true,
                "data" => [
                    "id" => $post->ID,
                    "title" => get_the_title($post),
                    "slug" => $post->post_name,
                    "content_text" => wp_strip_all_tags(
                        $post->post_content
                    ),

                    "link" => get_permalink(
                        $post->ID
                    ),

                    "date" => get_the_date(
                        '',
                        $post->ID
                    ),

                    "post_type" => $post->post_type,
                ]
            ];

            set_transient($cache_key, $response, 15 * MINUTE_IN_SECONDS);

            return $response;
        }

        private static function get_menu($params)
        {

            if (isset($params['name']) && !is_string($params['name'])) {
                return [
                    'success' => false,
                    'error'   => 'Invalid menu name.',
                ];
            }

            $menu_name = isset($params['name'])
                ? sanitize_text_field($params['name'])
                : 'primary';

            $menu = wp_get_nav_menu_object($menu_name);

            if (!$menu) :
                return [
                    "success" => false,
                    "error" => "Menu not found"
                ];
            endif;

            $items = wp_get_nav_menu_items($menu->term_id);

            $result = [];

            foreach ($items as $item) :
                $result[] = [
                    "id"    => $item->ID,
                    "title" => $item->title,
                    "url"   => $item->url,
                    "type"  => $item->type
                ];
            endforeach;

            return [
                "success" => true,
                "data" => $result
            ];

        }

        private static function get_site_info()
        {

            return [
                "success" => true,
                "data" => [
                    "name"        => get_bloginfo('name'),
                    "description" => get_bloginfo('description'),
                    "url"         => get_site_url(),
                    "language"    => get_bloginfo('language')
                ]
            ];
        }

        private static function get_posts($params)
        {

            $allowed_post_types = ['post', 'page'];

            if (isset($params['post_type']) && !is_string($params['post_type'])) {
                return [
                    'success' => false,
                    'error'   => 'Invalid post type.',
                ];
            }

            $post_type = 'post';

            if (isset($params['post_type'])) {
                $requested_post_type = sanitize_key($params['post_type']);

                if (in_array($requested_post_type, $allowed_post_types, true)) {
                    $post_type = $requested_post_type;
                }
            }

            if (
                (isset($params['per_page']) && !is_numeric($params['per_page'])) ||
                (isset($params['page']) && !is_numeric($params['page']))
            ) {
                return [
                    'success' => false,
                    'error'   => 'Invalid pagination parameters.',
                ];
            }

            $per_page = isset($params['per_page'])
                ? min(20, max(1, absint($params['per_page'])))
                : 10;

            $page = isset($params['page'])
                ? max(1, absint($params['page']))
                : 1;

            $cache_key = 'webmcp_connect_posts_' . md5(
                $post_type . '|' . $per_page . '|' . $page
            );

            $cached = get_transient($cache_key);

            if (false !== $cached) {
                return $cached;
            }

            $args = [
                'post_type'      => $post_type,
                'post_status'    => 'publish',
                'posts_per_page' => $per_page,
                'paged'          => $page,
                'no_found_rows'  => false
            ];

            $query = new WP_Query($args);

            $results = [];

            if ($query->have_posts()) {

                foreach ($query->posts as $post) {

                    $results[] = [
                        "id"    => $post->ID,
                        "title" => get_the_title($post),
                        "slug"  => $post->post_name,
                        "link"  => get_permalink($post->ID),
                        "date"  => get_the_date('', $post->ID)
                    ];
                }
            }

            $response = [
                "success" => true,

                "data" => [

                    "posts" => $results,

                    "pagination" => [
                        "total_items"  => (int) $query->found_posts,
                        "total_pages"  => (int) $query->max_num_pages,
                        "current_page" => (int) $page,
                        "per_page"     => (int) $per_page,
                        "has_next"     => $page < $query->max_num_pages,
                        "has_prev"     => $page > 1
                    ]
                ]
            ];

            set_transient($cache_key, $response, 15 * MINUTE_IN_SECONDS);

            return $response;
        }

        private static function get_categories($params)
        {

            if (
                (isset($params['per_page']) && !is_numeric($params['per_page'])) ||
                (isset($params['page']) && !is_numeric($params['page']))
            ) {
                return [
                    'success' => false,
                    'error'   => 'Invalid pagination parameters.',
                ];
            }

            if (
                isset($params['hide_empty']) &&
                !is_bool($params['hide_empty']) &&
                !is_string($params['hide_empty']) &&
                !is_int($params['hide_empty'])
            ) {
                return [
                    'success' => false,
                    'error'   => 'Invalid hide_empty parameter.',
                ];
            }

            $per_page = isset($params['per_page'])
                ? min(100, max(1, absint($params['per_page'])))
                : 20;

            $page = isset($params['page'])
                ? max(1, absint($params['page']))
                : 1;

            $hide_empty = isset($params['hide_empty'])
                ? filter_var(
                    $params['hide_empty'],
                    FILTER_VALIDATE_BOOLEAN,
                    FILTER_NULL_ON_FAILURE
                )
                : false;

            if (null === $hide_empty) {
                return [
                    'success' => false,
                    'error'   => 'Invalid hide_empty parameter.',
                ];
            }

            $categories = get_categories([
                'hide_empty' => $hide_empty,
                'number'     => $per_page,
                'offset'     => ($page - 1) * $per_page
            ]);

            $results = [];

            if (!empty($categories)) :
                foreach ($categories as $cat) :
                    $results[] = [
                        "id"    => $cat->term_id,
                        "name"  => $cat->name,
                        "slug"  => $cat->slug,
                        "count" => $cat->count,
                        "link"  => get_category_link($cat->term_id)
                    ];
                endforeach;
            endif;

            return [
                "success" => true,
                "data" => [
                    "categories" => $results,
                    "pagination" => [
                        "current_page" => (int) $page,
                        "per_page"     => (int) $per_page,
                        "returned"     => count($results)
                    ]
                ]
            ];
        }


    }

}
