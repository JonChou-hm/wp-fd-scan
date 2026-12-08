<?php
/**
 * ManscaleAI REST API Class
 * Handles REST API endpoints for ManscaleAI WordPress integration.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ManscaleAI_API {

    const NAMESPACE = 'manscaleai/v1';

    public static function init(): void
    {
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
        add_filter('rest_authentication_errors', array(__CLASS__, 'allow_plugin_authentication'), 99);
    }

    public static function register_routes(): void
    {
        register_rest_route(self::NAMESPACE, '/test', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'test_connection'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));

        register_rest_route(self::NAMESPACE, '/site-info', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_site_info'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));

        register_rest_route(self::NAMESPACE, '/posts', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'create_or_update_post'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
            'args' => array(
                'title' => array('required' => true),
                'content' => array('required' => true),
                'slug' => array('required' => false),
                'status' => array('required' => false, 'default' => 'publish'),
                'excerpt' => array('required' => false),
                'meta_description' => array('required' => false),
                'featured_image_url' => array('required' => false),
                'manscaleai_post_id' => array('required' => false),
            ),
        ));

        register_rest_route(self::NAMESPACE, '/media', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'upload_media'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
            'args' => array(
                'image_url' => array('required' => true),
                'title' => array('required' => false),
            ),
        ));

        register_rest_route(self::NAMESPACE, '/products', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_products'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));
    }

    /**
     * Allow ManscaleAI requests even when a security plugin disables the REST API
     * for unauthenticated visitors.
     *
     * @param  mixed  $result
     * @return mixed
     */
    public static function allow_plugin_authentication($result)
    {
        $route = '';
        if (isset($GLOBALS['wp']) && is_object($GLOBALS['wp']) && isset($GLOBALS['wp']->query_vars['rest_route'])) {
            $route = (string) $GLOBALS['wp']->query_vars['rest_route'];
        } elseif (isset($_GET['rest_route'])) {
            $route = (string) wp_unslash($_GET['rest_route']);
        }

        if ($route === '' || strpos($route, '/manscaleai/') !== 0) {
            return $result;
        }

        $api_key = self::extract_api_key(null);
        if ($api_key !== '' && ManscaleAI_Auth::validate_api_key($api_key)) {
            return true;
        }

        return $result;
    }

    /**
     * @param  \WP_REST_Request|null  $request
     */
    public static function extract_api_key($request): string
    {
        $candidates = array();

        if ($request instanceof \WP_REST_Request) {
            $candidates[] = $request->get_header('X-ManscaleAI-API-Key');
            $candidates[] = $request->get_header('X-API-Key');
            $candidates[] = $request->get_header('Authorization');
        }

        foreach (array(
            'HTTP_X_MANSCALEAI_API_KEY',
            'REDIRECT_HTTP_X_MANSCALEAI_API_KEY',
            'HTTP_X_API_KEY',
            'HTTP_AUTHORIZATION',
            'REDIRECT_HTTP_AUTHORIZATION',
        ) as $server_key) {
            if (! empty($_SERVER[$server_key]) && is_string($_SERVER[$server_key])) {
                $candidates[] = $_SERVER[$server_key];
            }
        }

        foreach ($candidates as $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }

            if (stripos($value, 'Bearer ') === 0) {
                $value = substr($value, 7);
            }

            $value = trim($value);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    public static function check_api_key($request)
    {
        $api_key = self::extract_api_key($request);

        if (empty($api_key)) {
            return new WP_Error(
                'manscaleai_no_api_key',
                'API key is required',
                array('status' => 401)
            );
        }

        if (! ManscaleAI_Auth::validate_api_key($api_key)) {
            return new WP_Error(
                'manscaleai_invalid_api_key',
                'Invalid API key',
                array('status' => 401)
            );
        }

        return true;
    }

    public static function test_connection($request)
    {
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Connection successful',
            'plugin_version' => MANSCALEAI_VERSION,
            'woocommerce' => function_exists('wc_get_products'),
        ), 200);
    }

    public static function get_site_info($request)
    {
        return new WP_REST_Response(array(
            'name' => get_bloginfo('name'),
            'url' => get_bloginfo('url'),
            'description' => get_bloginfo('description'),
            'wordpress_version' => get_bloginfo('version'),
            'plugin_version' => MANSCALEAI_VERSION,
        ), 200);
    }

    /**
     * WooCommerce products for ManscaleAI's "Products & services": name,
     * link, short text, price and up to three images. Newest first.
     */
    public static function get_products($request)
    {
        if (! function_exists('wc_get_products')) {
            return new WP_Error('manscaleai_no_woocommerce', 'WooCommerce is not active on this site.', array('status' => 422));
        }

        $limit = max(1, min(250, intval($request->get_param('limit') ?: 50)));
        $args = array(
            'status' => 'publish',
            'limit' => $limit,
            'orderby' => 'date',
            'order' => 'DESC',
            'type' => array('simple', 'variable', 'grouped', 'external'),
        );

        $search = sanitize_text_field((string) $request->get_param('search'));
        if ($search !== '') {
            $args['s'] = $search;
        }

        $include = (string) $request->get_param('include');
        if ($include !== '') {
            $args['include'] = array_filter(array_map('intval', explode(',', $include)));
            $args['limit'] = count($args['include']) ?: 1;
        }

        $products = array();
        foreach (wc_get_products($args) as $product) {
            $image_ids = array_filter(array_merge(array($product->get_image_id()), $product->get_gallery_image_ids()));
            $images = array();
            foreach (array_slice($image_ids, 0, 3) as $image_id) {
                $url = wp_get_attachment_image_url($image_id, 'large');
                if ($url) {
                    $images[] = $url;
                }
            }

            $text = $product->get_short_description() ?: $product->get_description();

            $products[] = array(
                'id' => $product->get_id(),
                'name' => $product->get_name(),
                'url' => get_permalink($product->get_id()),
                'description' => wp_trim_words(wp_strip_all_tags(strip_shortcodes($text)), 250, ''),
                'price' => (string) $product->get_price(),
                'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '',
                'images' => $images,
            );
        }

        return new WP_REST_Response(array('products' => $products), 200);
    }

    public static function create_or_update_post($request)
    {
        $params = $request->get_params();

        $post_id = ! empty($params['manscaleai_post_id']) ? intval($params['manscaleai_post_id']) : null;

        $is_update = false;

        if ($post_id) {
            $existing_post = get_post($post_id);
            if ($existing_post) {
                $is_update = true;
            } else {
                $post_id = null;
            }
        }

        $featured_image_id = 0;
        if (! empty($params['featured_image_url'])) {
            $image_result = ManscaleAI_Publisher::upload_image_from_url(
                $params['featured_image_url'],
                $params['title']
            );

            if (! is_wp_error($image_result)) {
                $featured_image_id = $image_result;
            }
        }

        $post_data = array(
            'post_title' => sanitize_text_field($params['title']),
            'post_content' => wp_kses_post($params['content']),
            'post_status' => sanitize_text_field($params['status'] ?? 'publish'),
            'post_type' => 'post',
        );

        if (! empty($params['slug'])) {
            $post_data['post_name'] = sanitize_title($params['slug']);
        }

        if (! empty($params['excerpt'])) {
            $post_data['post_excerpt'] = sanitize_textarea_field($params['excerpt']);
        }

        $assigned_author_id = 0;
        if (! $is_update) {
            $assigned_author_id = ManscaleAI_Authors::pick_random_author_id();
            if ($assigned_author_id <= 0) {
                $any = get_users(array(
                    'fields' => 'ID',
                    'number' => 1,
                    'orderby' => 'ID',
                    'order' => 'ASC',
                ));
                $assigned_author_id = ! empty($any) ? (int) $any[0] : 0;
            }
            if ($assigned_author_id > 0) {
                $post_data['post_author'] = $assigned_author_id;
            }
        }

        if ($is_update) {
            $post_data['ID'] = $post_id;
            $result = wp_update_post($post_data, true);
        } else {
            $result = wp_insert_post($post_data, true);
        }

        if (is_wp_error($result)) {
            return new WP_REST_Response(array(
                'success' => false,
                'error' => $result->get_error_message(),
            ), 500);
        }

        $post_id = $result;

        if ($featured_image_id > 0) {
            set_post_thumbnail($post_id, $featured_image_id);
        }

        if (! empty($params['meta_description'])) {
            $meta_description = sanitize_textarea_field($params['meta_description']);

            update_post_meta($post_id, '_yoast_wpseo_metadesc', $meta_description);
            update_post_meta($post_id, '_aioseop_description', $meta_description);
            update_post_meta($post_id, 'rank_math_description', $meta_description);
            update_post_meta($post_id, 'description', $meta_description);
        }

        $post = get_post($post_id);

        return new WP_REST_Response(array(
            'success' => true,
            'id' => $post_id,
            'manscaleai_post_id' => $post_id,
            'post_author' => (int) $post->post_author,
            'assigned_author_id' => $assigned_author_id,
            'title' => array('rendered' => $post->post_title),
            'content' => array('rendered' => $post->post_content),
            'slug' => $post->post_name,
            'status' => $post->post_status,
            'link' => get_permalink($post_id),
            'featured_media' => get_post_thumbnail_id($post_id),
            'excerpt' => array('rendered' => $post->post_excerpt),
            'is_update' => $is_update,
        ), $is_update ? 200 : 201);
    }

    public static function upload_media($request)
    {
        $params = $request->get_params();

        if (empty($params['image_url'])) {
            return new WP_REST_Response(array(
                'success' => false,
                'error' => 'image_url is required',
            ), 400);
        }

        $result = ManscaleAI_Publisher::upload_image_from_url(
            $params['image_url'],
            $params['title'] ?? 'ManscaleAI Image'
        );

        if (is_wp_error($result)) {
            return new WP_REST_Response(array(
                'success' => false,
                'error' => $result->get_error_message(),
            ), 500);
        }

        $attachment = get_post($result);

        return new WP_REST_Response(array(
            'success' => true,
            'id' => $result,
            'source_url' => wp_get_attachment_url($result),
            'title' => array('rendered' => $attachment->post_title),
        ), 201);
    }
}
