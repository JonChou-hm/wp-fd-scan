<?php

if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Adapter_Mcp
{
    const NAMESPACE = 'baha-ecom/v1';

    const TOOLS = [
        'adapter.wordpress.posts.list',
        'adapter.wordpress.posts.get',
        'adapter.wordpress.posts.create',
        'adapter.wordpress.posts.update',
        'adapter.wordpress.posts.delete',
        'adapter.wordpress.pages.list',
        'adapter.wordpress.pages.get',
        'adapter.wordpress.pages.create',
        'adapter.wordpress.pages.update',
        'adapter.wordpress.pages.delete',
        'adapter.wordpress.media.list',
        'adapter.wordpress.media.get',
        'adapter.wordpress.media.upload',
        'adapter.wordpress.seo.get',
        'adapter.wordpress.seo.update',
        'adapter.wordpress.landing.list',
        'adapter.wordpress.landing.get',
        'adapter.wordpress.landing.create',
        'adapter.wordpress.landing.update',
        'adapter.wordpress.landing.delete',
        'adapter.wordpress.site.context',
        'adapter.wordpress.elementor.structure.get',
        'adapter.wordpress.elementor.widgets.update',
        'adapter.wordpress.products.list',
        'adapter.wordpress.products.sync',
        'adapter.wordpress.orders.list',
        'adapter.wordpress.orders.get',
        'adapter.wordpress.orders.correct_customer',
        'adapter.wordpress.orders.refund',
        'adapter.wordpress.fulfillments.update',
        'adapter.wordpress.tracking.verify',
        'adapter.wordpress.checkout.widget_config',
        'adapter.wordpress.health',
    ];

    /**
     * Stack of temporarily suspended `the_content` formatting filters per render pass.
     *
     * @var array<int, array<string, int>>
     */
    private array $suspended_content_filters = [];

    public function __construct()
    {
        add_action('rest_api_init', [$this, 'register_routes']);
        if (function_exists('add_filter')) {
            add_filter('template_include', [$this, 'maybe_render_headless_landing_template'], 99);
            add_filter('the_content', [$this, 'prepare_landing_content_render'], 8);
            add_filter('the_content', [$this, 'restore_landing_content_filters'], 12);
        }
    }

    public function maybe_render_headless_landing_template($template)
    {
        if (! function_exists('is_singular') || ! is_singular('page') || ! function_exists('get_queried_object_id') || ! function_exists('get_post_meta')) {
            return $template;
        }

        $post_id = absint(get_queried_object_id());
        if ($post_id <= 0 || (string) get_post_meta($post_id, '_baha_ecom_landing_headless', true) !== '1') {
            return $template;
        }

        $normalized = str_replace('\\', '/', (string) $template);
        if (str_contains($normalized, '/elementor/') && str_ends_with($normalized, '/canvas.php')) {
            return $template;
        }

        $canvas = (defined('BAHA_ECOM_BRIDGE_PATH') ? BAHA_ECOM_BRIDGE_PATH : dirname(__DIR__).'/').'includes/templates/landing-canvas.php';

        return is_file($canvas) ? $canvas : $template;
    }

    public function prepare_landing_content_render($content)
    {
        $content = (string) $content;
        $post_id = function_exists('get_the_ID') ? absint(get_the_ID()) : 0;
        $is_styled_landing = false;

        if ($post_id > 0 && function_exists('get_post_meta')) {
            $is_styled_landing = (string) get_post_meta($post_id, '_baha_ecom_landing_page', true) === '1'
                || (string) get_post_meta($post_id, '_baha_ecom_landing_styled', true) === '1';
        } elseif (str_contains($content, 'data-baha-landing-page-uuid=')) {
            $is_styled_landing = true;
        }

        if (! $is_styled_landing) {
            return $content;
        }

        $suspended = [];
        if (function_exists('has_filter') && function_exists('remove_filter')) {
            foreach (['wpautop', 'wptexturize'] as $filter_name) {
                $priority = has_filter('the_content', $filter_name);
                if ($priority !== false && is_int($priority)) {
                    remove_filter('the_content', $filter_name, $priority);
                    $suspended[$filter_name] = $priority;
                }
            }
        }
        $this->suspended_content_filters[] = $suspended;

        if (stripos($content, '<style') !== false) {
            $content = (string) preg_replace_callback(
                '/(<style\b[^>]*>)(.*?)(<\/style>)/is',
                static function (array $matches): string {
                    // Decode only `>` inside CSS rules (encoded by wp_kses on save)
                    // while never decoding `<`, preventing any `</style>` breakout.
                    return $matches[1].str_replace('&gt;', '>', $matches[2]).$matches[3];
                },
                $content
            );
        }

        return $content;
    }

    public function restore_landing_content_filters($content)
    {
        if ($this->suspended_content_filters === []) {
            return $content;
        }

        $suspended = array_pop($this->suspended_content_filters);
        if (is_array($suspended) && function_exists('add_filter')) {
            foreach ($suspended as $filter_name => $priority) {
                add_filter('the_content', $filter_name, $priority);
            }
        }

        return $content;
    }

    public function register_routes()
    {
        register_rest_route(self::NAMESPACE, '/adapter/capabilities', [
            'methods' => 'GET',
            'callback' => [$this, 'capabilities'],
            'permission_callback' => [$this, 'authorize'],
        ]);

        register_rest_route(self::NAMESPACE, '/adapter/mcp/(?P<tool>[a-zA-Z0-9_\\.\\-/]+)', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_tool'],
            'permission_callback' => [$this, 'authorize'],
        ]);
    }

    public function authorize($request)
    {
        $candidate_secrets = $this->candidate_adapter_secrets();

        if ($candidate_secrets === []) {
            return false;
        }

        $auth_header = (string) $request->get_header('Authorization');
        if ($auth_header === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $auth_header = (string) $_SERVER['HTTP_AUTHORIZATION'];
        }
        if (preg_match('/Bearer\s+(\S+)/i', $auth_header, $matches)) {
            $token = trim($matches[1]);
            foreach ($candidate_secrets as $secret) {
                if (hash_equals($secret, $token)) {
                    return true;
                }
            }
        }

        $timestamp = (string) $request->get_header('X-Baha-Adapter-Timestamp');
        $signature = (string) $request->get_header('X-Baha-Adapter-Signature');

        if ($timestamp === '' || $signature === '' || abs(time() - (int) $timestamp) > 3600) {
            return false;
        }

        $method = strtoupper((string) $request->get_method());
        $route = (string) $request->get_route();
        $path = '/wp-json/'.ltrim($route, '/');
        $body = $method === 'GET' ? '' : (string) $request->get_body();

        $tool_name = (string) ($request['tool'] ?? '');
        $paths = array_values(array_unique(array_filter([
            $path,
            $tool_name !== '' ? '/wp-json/baha-ecom/v1/adapter/mcp/'.rawurlencode($tool_name) : null,
            $tool_name !== '' ? '/wp-json/baha-ecom/v1/adapter/mcp/'.$tool_name : null,
        ])));

        $bodies = [$body];
        if ($body === '' && $method !== 'GET') {
            $bodies[] = '{}';
        }

        foreach ($candidate_secrets as $secret) {
            foreach ($paths as $candidate_path) {
                foreach ($bodies as $candidate_body) {
                    $expected = hash_hmac('sha256', implode("\n", [$method, $candidate_path, $timestamp, $candidate_body]), $secret);
                    if (hash_equals($expected, $signature)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function capabilities($request)
    {
        return new WP_REST_Response([
            'success' => true,
            'platform' => 'wordpress',
            'version' => defined('BAHA_ECOM_BRIDGE_VERSION') ? BAHA_ECOM_BRIDGE_VERSION : 'unknown',
            'tools' => self::TOOLS,
            'destructive_requires_confirmation' => [
                'adapter.wordpress.posts.delete',
                'adapter.wordpress.pages.delete',
                'adapter.wordpress.landing.delete',
                'adapter.wordpress.orders.refund',
            ],
            'unsafe_tools_excluded' => [
                'plugin_activation',
                'raw_wp_options',
                'unrestricted_admin',
                'wordpress_users',
                'plugin_or_theme_administration',
                'raw_javascript',
                'hosting_controls',
            ],
            'feature_detection' => [
                'woocommerce' => class_exists('WooCommerce'),
                'elementor' => $this->elementor_active(),
                'cod_scale_checkout' => $this->checkout_shortcode_registered(),
            ],
            'catalog_sync' => class_exists('Baha_Ecom_Catalog_Worker') ? Baha_Ecom_Catalog_Worker::health() : null,
        ], 200);
    }

    public function handle_tool($request)
    {
        $tool = str_replace('/', '.', sanitize_text_field((string) $request['tool']));

        if (! in_array($tool, self::TOOLS, true)) {
            return new WP_REST_Response([
                'success' => false,
                'error' => 'unsupported_adapter_tool',
                'message' => 'This WordPress adapter tool is not supported.',
            ], 400);
        }

        $payload = $request->get_json_params();
        $payload = is_array($payload) ? $payload : [];

        if ($tool === 'adapter.wordpress.health') {
            return $this->response($this->health());
        }

        if ($tool === 'adapter.wordpress.site.context') {
            return $this->response($this->site_context());
        }

        if (str_contains($tool, '.elementor.')) {
            return $this->response($this->elementor_tool($tool, $payload));
        }

        if (str_contains($tool, '.products.')) {
            return $this->response($this->product_tool($tool, $payload));
        }

        if (str_contains($tool, '.orders.')) {
            return $this->response($this->order_tool($tool, $payload));
        }

        if (str_contains($tool, '.fulfillments.')) {
            return $this->response($this->fulfillment_tool($tool, $payload));
        }

        if ($tool === 'adapter.wordpress.tracking.verify') {
            return $this->response($this->tracking_verify());
        }

        if ($tool === 'adapter.wordpress.checkout.widget_config') {
            return $this->response($this->checkout_widget_config());
        }

        if (str_contains($tool, '.posts.')) {
            return $this->response($this->post_tool($tool, $payload, 'post'));
        }

        if (str_contains($tool, '.pages.')) {
            return $this->response($this->post_tool($tool, $payload, 'page'));
        }

        if (str_contains($tool, '.landing.')) {
            return $this->response($this->landing_tool($tool, $payload));
        }

        if (str_contains($tool, '.media.')) {
            return $this->response($this->media_tool($tool, $payload));
        }

        if (str_contains($tool, '.seo.')) {
            return $this->response($this->seo_tool($tool, $payload));
        }

        return $this->response(['success' => false, 'error' => 'not_implemented'], 501);
    }

    private function health()
    {
        return [
            'success' => true,
            'site_url' => function_exists('home_url') ? home_url('/') : null,
            'wordpress_version' => function_exists('get_bloginfo') ? get_bloginfo('version') : null,
            'woocommerce_active' => class_exists('WooCommerce'),
            'elementor_active' => $this->elementor_active(),
            'checkout_shortcode_registered' => $this->checkout_shortcode_registered(),
            'bridge_configured' => class_exists('Baha_Ecom_Api') ? Baha_Ecom_Api::is_configured() : false,
            'order_status_sync' => class_exists('Baha_Ecom_Woo_Order_Mirror') ? Baha_Ecom_Woo_Order_Mirror::status_sync_health() : [],
            'catalog_sync' => class_exists('Baha_Ecom_Catalog_Worker') ? Baha_Ecom_Catalog_Worker::health() : null,
        ];
    }

    private function site_context()
    {
        $theme = function_exists('wp_get_theme') ? wp_get_theme() : null;

        return [
            'success' => true,
            'site' => [
                'url' => function_exists('home_url') ? home_url('/') : null,
                'name' => function_exists('get_bloginfo') ? get_bloginfo('name') : null,
                'language' => function_exists('get_bloginfo') ? get_bloginfo('language') : null,
                'timezone' => function_exists('wp_timezone_string') ? wp_timezone_string() : null,
                'permalink_structure' => function_exists('get_option') ? (string) get_option('permalink_structure', '') : '',
            ],
            'runtime' => [
                'wordpress_version' => function_exists('get_bloginfo') ? get_bloginfo('version') : null,
                'php_version' => PHP_VERSION,
                'theme' => $theme && method_exists($theme, 'get') ? (string) $theme->get('Name') : null,
                'woocommerce_active' => class_exists('WooCommerce'),
                'elementor_active' => $this->elementor_active(),
                'cod_scale_checkout_registered' => $this->checkout_shortcode_registered(),
            ],
            'operations' => [
                'bridge_configured' => class_exists('Baha_Ecom_Api') ? Baha_Ecom_Api::is_configured() : false,
                'order_mirroring_enabled' => (bool) get_option('baha_ecom_order_mirroring_enabled', true),
                'adapter_mcp_configured' => $this->adapter_secret() !== '',
                'order_status_sync' => class_exists('Baha_Ecom_Woo_Order_Mirror') ? Baha_Ecom_Woo_Order_Mirror::status_sync_health() : [],
            ],
            'secrets_exposed' => false,
        ];
    }

    private function post_tool($tool, array $payload, $post_type)
    {
        if (! function_exists('get_posts')) {
            return $this->not_available('WordPress post APIs are not available in this runtime.');
        }

        if (str_ends_with($tool, '.list')) {
            $posts = get_posts([
                'post_type' => $post_type,
                'post_status' => ['publish', 'draft', 'private'],
                's' => sanitize_text_field((string) ($payload['search'] ?? '')),
                'numberposts' => min(max(absint($payload['limit'] ?? 20), 1), 50),
            ]);

            return [
                'success' => true,
                'items' => array_map([$this, 'post_payload'], is_array($posts) ? $posts : []),
            ];
        }

        if (str_ends_with($tool, '.get')) {
            $post_id = absint($payload['id'] ?? 0);
            $post = $post_id > 0 && function_exists('get_post') ? get_post($post_id) : null;

            if (! $post || ($post->post_type ?? '') !== $post_type) {
                return ['success' => false, 'error' => 'post_not_found'];
            }

            return [
                'success' => true,
                'item' => array_merge($this->post_payload($post), [
                    'content' => (string) ($post->post_content ?? ''),
                    'excerpt' => (string) ($post->post_excerpt ?? ''),
                    'published_at' => (string) ($post->post_date_gmt ?? ''),
                    'modified_at' => (string) ($post->post_modified_gmt ?? ''),
                ]),
            ];
        }

        if (! function_exists('wp_insert_post')) {
            return $this->not_available('WordPress write APIs are not available in this runtime.');
        }

        if (str_ends_with($tool, '.create')) {
            $raw_content = (string) ($payload['content'] ?? '');
            $is_styled_page = $this->should_use_landing_kses($post_type, $payload, $raw_content);
            $content = $is_styled_page
                ? $this->sanitize_landing_content($raw_content)
                : wp_kses_post($raw_content);
            $insert_args = [
                'post_type' => $post_type,
                'post_title' => sanitize_text_field((string) ($payload['title'] ?? 'Untitled')),
                'post_content' => $is_styled_page && function_exists('wp_slash') ? wp_slash($content) : $content,
                'post_status' => $this->status($payload['status'] ?? 'draft'),
                'post_name' => sanitize_title((string) ($payload['slug'] ?? '')),
            ];
            $post_id = $is_styled_page
                ? $this->with_landing_kses(static fn () => wp_insert_post($insert_args, true))
                : wp_insert_post($insert_args, true);

            if (is_wp_error($post_id)) {
                return [
                    'success' => false,
                    'error' => 'wp_insert_failed',
                    'error_classification' => $post_id->get_error_code(),
                    'message' => 'WordPress rejected the page write. Founder diagnostics can identify the internal cause.',
                ];
            }

            $saved_id = absint($post_id);
            if ($post_type === 'page') {
                if ($is_styled_page && function_exists('update_post_meta')) {
                    update_post_meta($saved_id, '_baha_ecom_landing_styled', '1');
                }
                $this->apply_page_layout($saved_id, $payload);
            }

            return array_merge([
                'success' => true,
                'id' => $saved_id,
                'url' => function_exists('get_permalink') ? get_permalink($saved_id) : null,
            ], $post_type === 'page' ? $this->page_layout_state($saved_id) : []);
        }

        $post_id = absint($payload['id'] ?? 0);
        if ($post_id <= 0) {
            return ['success' => false, 'error' => 'missing_id', 'message' => 'A WordPress object ID is required.'];
        }

        if (str_ends_with($tool, '.update')) {
            $raw_content = array_key_exists('content', $payload) ? (string) $payload['content'] : '';
            $is_styled_page = $this->should_use_landing_kses($post_type, $payload, $raw_content, $post_id);
            $updates = ['ID' => $post_id, 'post_type' => $post_type];
            foreach (['title' => 'post_title', 'content' => 'post_content', 'slug' => 'post_name'] as $source => $target) {
                if (array_key_exists($source, $payload)) {
                    if ($target === 'post_content') {
                        $sanitized_body = $is_styled_page
                            ? $this->sanitize_landing_content((string) $payload[$source])
                            : wp_kses_post((string) $payload[$source]);
                        $updates[$target] = $is_styled_page && function_exists('wp_slash')
                            ? wp_slash($sanitized_body)
                            : $sanitized_body;
                    } else {
                        $updates[$target] = sanitize_text_field((string) $payload[$source]);
                    }
                }
            }
            if (isset($payload['status'])) {
                $updates['post_status'] = $this->status($payload['status']);
            }

            $result = $is_styled_page
                ? $this->with_landing_kses(static fn () => wp_update_post($updates, true))
                : wp_update_post($updates, true);

            if (is_wp_error($result)) {
                return [
                    'success' => false,
                    'error' => 'wp_update_failed',
                    'error_classification' => $result->get_error_code(),
                    'message' => 'WordPress rejected the page update. Founder diagnostics can identify the internal cause.',
                ];
            }

            $saved_id = absint($result);
            if ($post_type === 'page') {
                if ($is_styled_page && array_key_exists('content', $payload) && function_exists('update_post_meta')) {
                    update_post_meta($saved_id, '_baha_ecom_landing_styled', '1');
                }
                $this->apply_page_layout($saved_id, $payload);
            }

            return array_merge([
                'success' => true,
                'id' => $saved_id,
                'url' => function_exists('get_permalink') ? get_permalink($saved_id) : null,
            ], $post_type === 'page' ? $this->page_layout_state($saved_id) : []);
        }

        if (str_ends_with($tool, '.delete')) {
            $deleted = function_exists('wp_delete_post') ? wp_delete_post($post_id, false) : false;

            return ['success' => (bool) $deleted, 'id' => $post_id];
        }

        return ['success' => false, 'error' => 'unsupported_post_tool'];
    }

    private function landing_tool($tool, array $payload)
    {
        $payload['_baha_landing_safe'] = true;

        if (str_ends_with($tool, '.create')) {
            $existing_id = 0;
            if (! empty($payload['landing_page_uuid']) && function_exists('get_posts')) {
                $found = get_posts([
                    'post_type' => 'page',
                    'meta_key' => '_baha_ecom_landing_uuid',
                    'meta_value' => sanitize_text_field((string) $payload['landing_page_uuid']),
                    'posts_per_page' => 1,
                    'post_status' => ['publish', 'draft', 'private', 'pending'],
                    'fields' => 'ids',
                ]);
                if (! empty($found[0])) {
                    $existing_id = absint($found[0]);
                }
            }
            if (! $existing_id && ! empty($payload['slug']) && function_exists('get_page_by_path')) {
                $found_page = get_page_by_path(sanitize_title((string) $payload['slug']), OBJECT, 'page');
                if ($found_page instanceof WP_Post) {
                    $existing_id = absint($found_page->ID);
                }
            }
            if ($existing_id > 0) {
                $payload['id'] = $existing_id;
                $tool = str_replace('.create', '.update', $tool);
            }
        }

        $result = $this->post_tool(str_replace('.landing.', '.pages.', $tool), $payload, 'page');

        if (! empty($result['success']) && function_exists('update_post_meta') && (str_ends_with($tool, '.create') || str_ends_with($tool, '.update'))) {
            $post_id = absint($result['id'] ?? 0);
            update_post_meta($post_id, '_baha_ecom_landing_page', '1');
            update_post_meta($post_id, '_baha_ecom_landing_styled', '1');

            if (! empty($payload['landing_page_uuid'])) {
                update_post_meta($post_id, '_baha_ecom_landing_uuid', sanitize_text_field((string) $payload['landing_page_uuid']));
            }

            if (! empty($payload['seo_title'])) {
                update_post_meta($post_id, '_yoast_wpseo_title', sanitize_text_field((string) $payload['seo_title']));
            }

            if (! empty($payload['seo_description'])) {
                update_post_meta($post_id, '_yoast_wpseo_metadesc', sanitize_textarea_field((string) $payload['seo_description']));
            }

            if (! empty($payload['compiled_hash'])) {
                update_post_meta($post_id, '_baha_ecom_compiled_hash', sanitize_text_field((string) $payload['compiled_hash']));
            }

            if (! empty($payload['blueprint_schema_version'])) {
                update_post_meta($post_id, '_baha_ecom_blueprint_schema_version', absint($payload['blueprint_schema_version']));
            }

            if (! empty($payload['product_bindings']) && is_array($payload['product_bindings'])) {
                update_post_meta($post_id, '_baha_ecom_product_bindings', $this->sanitize_array($payload['product_bindings']));
            }

            if (! empty($payload['checkout']) && is_array($payload['checkout'])) {
                update_post_meta($post_id, '_baha_ecom_checkout_binding', $this->sanitize_array($payload['checkout']));
            }

            if (($payload['compiler']['format'] ?? '') === 'wordpress_elementor') {
                $this->write_elementor_landing($post_id, (string) ($payload['content'] ?? ''));
            } elseif (array_key_exists('content', $payload) && function_exists('get_post_meta') && function_exists('delete_post_meta')) {
                if ((string) get_post_meta($post_id, '_elementor_edit_mode', true) === 'builder') {
                    delete_post_meta($post_id, '_elementor_edit_mode');
                }
            }

            $result = array_merge($result, $this->page_layout_state($post_id));
        }

        return $result;
    }

    private function should_use_landing_kses($post_type, array $payload, string $raw_content = '', int $post_id = 0): bool
    {
        if (! empty($payload['_baha_landing_safe'])) {
            return true;
        }

        if ($post_type !== 'page') {
            return false;
        }

        if ($this->resolve_requested_layout($payload) !== null || stripos($raw_content, '<style') !== false) {
            return true;
        }

        if ($post_id > 0 && function_exists('get_post_meta')) {
            return (string) get_post_meta($post_id, '_baha_ecom_landing_page', true) === '1'
                || (string) get_post_meta($post_id, '_baha_ecom_landing_styled', true) === '1';
        }

        return false;
    }

    /**
     * Resolve optional layout preference without hardcoding headless mode.
     *
     * Returns null when unspecified so new pages default to classic theme layout
     * and updates preserve the page's current layout.
     *
     * @return array{headless: bool, template: string}|null
     */
    private function resolve_requested_layout(array $payload): ?array
    {
        $compiler = is_array($payload['compiler'] ?? null) ? $payload['compiler'] : [];
        $has_headless = array_key_exists('headless', $payload) || array_key_exists('headless', $compiler);
        $headless_raw = array_key_exists('headless', $payload) ? $payload['headless'] : ($compiler['headless'] ?? null);

        $template_raw = '';
        foreach (['template', 'layout_mode', 'layout'] as $key) {
            if (array_key_exists($key, $payload) && is_scalar($payload[$key])) {
                $template_raw = strtolower(trim((string) $payload[$key]));
                break;
            }
            if (array_key_exists($key, $compiler) && is_scalar($compiler[$key])) {
                $template_raw = strtolower(trim((string) $compiler[$key]));
                break;
            }
        }

        if ($template_raw !== '') {
            if (in_array($template_raw, ['headless', 'canvas', 'elementor_canvas', 'baha_ecom_canvas', 'baha_canvas'], true)) {
                $wp_template = ($template_raw === 'baha_ecom_canvas' || $template_raw === 'baha_canvas' || ! $this->elementor_active())
                    ? 'baha_ecom_canvas'
                    : 'elementor_canvas';

                return ['headless' => true, 'template' => $wp_template];
            }

            if (in_array($template_raw, ['default', 'classic', 'theme', 'normal', 'elementor_header_footer'], true)) {
                $wp_template = $template_raw === 'elementor_header_footer' ? 'elementor_header_footer' : 'default';

                return ['headless' => false, 'template' => $wp_template];
            }
        }

        if ($has_headless && $headless_raw !== null && $headless_raw !== '') {
            $is_headless = $headless_raw === true || $headless_raw === 1 || $headless_raw === '1' || strtolower(trim((string) $headless_raw)) === 'true';
            if ($is_headless) {
                return [
                    'headless' => true,
                    'template' => $this->elementor_active() ? 'elementor_canvas' : 'baha_ecom_canvas',
                ];
            }

            $is_classic = $headless_raw === false || $headless_raw === 0 || $headless_raw === '0' || strtolower(trim((string) $headless_raw)) === 'false';
            if ($is_classic) {
                return ['headless' => false, 'template' => 'default'];
            }
        }

        return null;
    }

    private function apply_page_layout(int $post_id, array $payload): void
    {
        if ($post_id <= 0 || ! function_exists('update_post_meta')) {
            return;
        }

        $requested = $this->resolve_requested_layout($payload);
        if ($requested === null) {
            return;
        }

        update_post_meta($post_id, '_baha_ecom_landing_headless', $requested['headless'] ? '1' : '0');
        update_post_meta($post_id, '_wp_page_template', $requested['template']);
    }

    /**
     * @return array{headless: bool, template: string}
     */
    private function page_layout_state(int $post_id): array
    {
        if ($post_id <= 0 || ! function_exists('get_post_meta')) {
            return ['headless' => false, 'template' => 'default'];
        }

        $template = (string) get_post_meta($post_id, '_wp_page_template', true);
        $headless_meta = (string) get_post_meta($post_id, '_baha_ecom_landing_headless', true);
        $headless = $headless_meta === '1' || in_array($template, ['elementor_canvas', 'baha_ecom_canvas'], true);

        return [
            'headless' => $headless,
            'template' => $template !== '' ? $template : 'default',
        ];
    }

    /**
     * Execute a WordPress post write with scoped KSES filters that preserve
     * sanitized `<style>` blocks and modern CSS properties without disabling KSES.
     */
    private function with_landing_kses(callable $callback)
    {
        $allowed_html_filter = fn ($allowed, $context = 'post') => $context === 'post'
            ? $this->landing_allowed_html(is_array($allowed) ? $allowed : [])
            : $allowed;

        $safe_style_filter = static function ($styles) {
            $styles = is_array($styles) ? $styles : [];

            return array_values(array_unique(array_merge($styles, [
                'display',
                'flex',
                'flex-direction',
                'flex-wrap',
                'flex-grow',
                'flex-shrink',
                'flex-basis',
                'align-items',
                'align-self',
                'justify-content',
                'justify-items',
                'gap',
                'row-gap',
                'column-gap',
                'grid',
                'grid-template-columns',
                'grid-template-rows',
                'grid-column',
                'grid-row',
                'position',
                'top',
                'right',
                'bottom',
                'left',
                'inset',
                'z-index',
                'opacity',
                'transform',
                'transition',
                'box-shadow',
                'text-shadow',
                'backdrop-filter',
                '-webkit-backdrop-filter',
                'filter',
                'object-fit',
                'object-position',
                'aspect-ratio',
                'overflow',
                'overflow-x',
                'overflow-y',
                'max-width',
                'min-width',
                'max-height',
                'min-height',
                'border-radius',
                'cursor',
                'pointer-events',
                'line-height',
                'letter-spacing',
                'white-space',
                'word-break',
                'direction',
                'list-style',
                'outline',
            ])));
        };

        if (function_exists('add_filter')) {
            add_filter('wp_kses_allowed_html', $allowed_html_filter, 999, 2);
            add_filter('safe_style_css', $safe_style_filter, 999, 1);
        }

        try {
            return $callback();
        } finally {
            if (function_exists('remove_filter')) {
                remove_filter('wp_kses_allowed_html', $allowed_html_filter, 999);
                remove_filter('safe_style_css', $safe_style_filter, 999);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function landing_allowed_html(array $base = []): array
    {
        $allowed = $base !== [] ? $base : (array) wp_kses_allowed_html('post');
        $allowed['style'] = ['type' => true, 'media' => true, 'id' => true];

        $common_attrs = [
            'id' => true,
            'class' => true,
            'style' => true,
            'dir' => true,
            'lang' => true,
            'role' => true,
            'title' => true,
            'tabindex' => true,
            'aria-label' => true,
            'aria-hidden' => true,
            'aria-expanded' => true,
            'aria-controls' => true,
            'data-baha-landing-page-uuid' => true,
            'data-cod-component' => true,
            'data-cod-product-id' => true,
            'data-cod-checkout-mode' => true,
            'data-cod-platform' => true,
            'data-cod-settings' => true,
        ];

        $structural_tags = [
            'article', 'section', 'header', 'footer', 'main', 'nav', 'aside',
            'div', 'span', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'ul', 'ol', 'li', 'dl', 'dt', 'dd',
            'figure', 'figcaption', 'blockquote', 'details', 'summary',
            'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
            'strong', 'b', 'em', 'i', 'small', 'mark', 'del', 'ins', 'sub', 'sup',
            'hr', 'br', 'picture',
        ];
        foreach ($structural_tags as $tag) {
            $allowed[$tag] = array_merge($allowed[$tag] ?? [], $common_attrs);
        }

        foreach (['a', 'button', 'form', 'label', 'input', 'select', 'option', 'textarea'] as $tag) {
            $allowed[$tag] = array_merge($allowed[$tag] ?? [], $common_attrs, [
                'href' => true,
                'target' => true,
                'rel' => true,
                'type' => true,
                'name' => true,
                'value' => true,
                'for' => true,
                'placeholder' => true,
                'checked' => true,
                'selected' => true,
                'disabled' => true,
                'readonly' => true,
                'required' => true,
            ]);
        }

        $allowed['img'] = array_merge($allowed['img'] ?? [], $common_attrs, [
            'src' => true,
            'srcset' => true,
            'sizes' => true,
            'alt' => true,
            'width' => true,
            'height' => true,
            'loading' => true,
            'decoding' => true,
            'fetchpriority' => true,
        ]);

        $allowed['video'] = array_merge($allowed['video'] ?? [], $common_attrs, [
            'src' => true,
            'poster' => true,
            'width' => true,
            'height' => true,
            'autoplay' => true,
            'loop' => true,
            'muted' => true,
            'playsinline' => true,
            'controls' => true,
            'preload' => true,
        ]);

        $allowed['source'] = array_merge($allowed['source'] ?? [], [
            'src' => true,
            'srcset' => true,
            'sizes' => true,
            'type' => true,
            'media' => true,
        ]);

        $svg_attrs = [
            'id' => true,
            'class' => true,
            'style' => true,
            'xmlns' => true,
            'viewbox' => true,
            'width' => true,
            'height' => true,
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'stroke-linecap' => true,
            'stroke-linejoin' => true,
            'opacity' => true,
            'transform' => true,
            'aria-hidden' => true,
            'focusable' => true,
            'role' => true,
            'd' => true,
            'cx' => true,
            'cy' => true,
            'r' => true,
            'rx' => true,
            'ry' => true,
            'x' => true,
            'y' => true,
            'x1' => true,
            'y1' => true,
            'x2' => true,
            'y2' => true,
            'points' => true,
            'offset' => true,
            'stop-color' => true,
            'stop-opacity' => true,
        ];
        foreach (['svg', 'g', 'path', 'circle', 'rect', 'line', 'polyline', 'polygon', 'defs', 'lineargradient', 'radialgradient', 'stop'] as $svg_tag) {
            $allowed[$svg_tag] = array_merge($allowed[$svg_tag] ?? [], $svg_attrs);
        }

        return $allowed;
    }

    private function sanitize_landing_content($content)
    {
        $content = preg_replace('/<\s*(script|iframe|object|embed|link|meta|base)\b[^>]*>.*?<\s*\/\s*\1\s*>/is', '', (string) $content);
        $content = preg_replace('/<\s*(script|iframe|object|embed|link|meta|base)\b[^>]*\/?>/is', '', (string) $content);
        $content = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', (string) $content);
        $content = preg_replace('/(?:javascript|vbscript)\s*:/i', '', (string) $content);
        $content = preg_replace('/@import[^;]+;?/i', '', (string) $content);
        $content = preg_replace('/expression\s*\([^)]*\)/i', '', (string) $content);

        $site_host = '';
        if (function_exists('home_url')) {
            $parsed_home = parse_url((string) home_url('/'));
            $site_host = isset($parsed_home['host']) ? strtolower((string) $parsed_home['host']) : '';
        }

        $content = (string) preg_replace_callback(
            '/url\s*\(\s*([\"\']?)\s*((?:https?:|\/\/|data:)[^)\"\']+)\s*\1\s*\)/i',
            static function (array $matches) use ($site_host): string {
                $raw_url = trim($matches[2]);
                if (stripos($raw_url, 'data:') === 0 || str_starts_with($raw_url, '//')) {
                    return '';
                }

                if ($site_host !== '') {
                    $parsed = parse_url($raw_url);
                    $url_host = isset($parsed['host']) ? strtolower((string) $parsed['host']) : '';
                    if ($url_host === $site_host && in_array(strtolower((string) ($parsed['scheme'] ?? '')), ['http', 'https'], true)) {
                        return 'url("'.str_replace(['"', "'", ')', '(', '\\', "\r", "\n"], '', $raw_url).'")';
                    }
                }

                return '';
            },
            (string) $content
        );

        return $this->with_landing_kses(fn () => wp_kses($content, $this->landing_allowed_html()));
    }

    private function write_elementor_landing($post_id, $content)
    {
        if (! function_exists('update_post_meta')) {
            return;
        }

        $safe_content = $this->sanitize_landing_content($content);
        $elementor_data = [[
            'id' => substr(md5('cod-scale-section-'.$post_id), 0, 8),
            'elType' => 'section',
            'settings' => [],
            'elements' => [[
                'id' => substr(md5('cod-scale-column-'.$post_id), 0, 8),
                'elType' => 'column',
                'settings' => ['_column_size' => 100],
                'elements' => [[
                    'id' => substr(md5('cod-scale-content-'.$post_id), 0, 8),
                    'elType' => 'widget',
                    'widgetType' => 'text-editor',
                    'settings' => ['editor' => $safe_content],
                    'elements' => [],
                ]],
            ]],
        ]];

        update_post_meta($post_id, '_elementor_data', wp_slash(wp_json_encode($elementor_data)));
        update_post_meta($post_id, '_elementor_edit_mode', 'builder');
        update_post_meta($post_id, '_elementor_template_type', 'wp-page');
    }

    private function elementor_tool($tool, array $payload)
    {
        if (! $this->elementor_active()) {
            return $this->not_available('Elementor is not active on this WordPress store.');
        }

        $post_id = absint($payload['id'] ?? 0);
        if ($post_id <= 0 || get_post_type($post_id) !== 'page') {
            return ['success' => false, 'error' => 'invalid_page_id', 'message' => 'A valid WordPress page ID is required.'];
        }

        if (str_ends_with($tool, '.get')) {
            $data = json_decode((string) get_post_meta($post_id, '_elementor_data', true), true);
            $sanitized = $this->sanitize_elementor_nodes(is_array($data) ? $data : []);
            if (is_wp_error($sanitized)) {
                return [
                    'success' => false,
                    'error' => 'unsafe_elementor_structure',
                    'error_classification' => $sanitized->get_error_code(),
                    'message' => 'This page contains Elementor widgets outside the Diamond MCP safe editor.',
                ];
            }

            return [
                'success' => true,
                'id' => $post_id,
                'elementor_active' => true,
                'edit_mode' => (string) get_post_meta($post_id, '_elementor_edit_mode', true),
                'structure' => $sanitized,
                'allowed_widget_types' => $this->allowed_elementor_widgets(),
            ];
        }

        $nodes = $payload['elementor_data'] ?? null;
        if (! is_array($nodes)) {
            return ['success' => false, 'error' => 'missing_elementor_data', 'message' => 'elementor_data must be an array of safe Elementor nodes.'];
        }
        if (strlen(wp_json_encode($nodes)) > 250000) {
            return ['success' => false, 'error' => 'elementor_payload_too_large'];
        }

        $sanitized = $this->sanitize_elementor_nodes($nodes);
        if (is_wp_error($sanitized)) {
            return [
                'success' => false,
                'error' => $sanitized->get_error_code(),
                'message' => 'The Elementor update contains a node, widget or shortcode outside the Diamond MCP safe editor.',
            ];
        }

        update_post_meta($post_id, '_elementor_data', wp_slash(wp_json_encode($sanitized)));
        update_post_meta($post_id, '_elementor_edit_mode', 'builder');
        update_post_meta($post_id, '_elementor_template_type', 'wp-page');

        return [
            'success' => true,
            'id' => $post_id,
            'updated_nodes' => count($sanitized),
            'url' => get_permalink($post_id),
        ];
    }

    private function product_tool($tool, array $payload)
    {
        if (! function_exists('wc_get_products') || ! function_exists('wc_get_product')) {
            return $this->not_available('WooCommerce product APIs are not available.');
        }

        if (str_ends_with($tool, '.list')) {
            $products = wc_get_products([
                'limit' => min(max(absint($payload['limit'] ?? 20), 1), 50),
                'status' => ['publish', 'draft', 'private'],
                'search' => sanitize_text_field((string) ($payload['search'] ?? '')),
                'orderby' => 'date',
                'order' => 'DESC',
            ]);

            return [
                'success' => true,
                'items' => array_values(array_filter(array_map([$this, 'woo_product_payload'], is_array($products) ? $products : []))),
            ];
        }

        $data = is_array($payload['product'] ?? null) ? $payload['product'] : $payload;
        $product_id = absint($payload['id'] ?? ($data['id'] ?? 0));
        $existing_product = $product_id > 0 ? wc_get_product($product_id) : null;
        $requested_type = sanitize_key((string) ($data['type'] ?? ''));
        if (in_array($requested_type, ['bundle', 'custom'], true)) {
            $requested_type = 'simple';
        }
        if ($requested_type === '' && array_key_exists('variations', $data)) {
            $requested_type = 'variable';
        }
        if ($requested_type === '') {
            $requested_type = $existing_product ? $existing_product->get_type() : 'simple';
        }
        if (! in_array($requested_type, ['simple', 'variable'], true)) {
            return [
                'success' => false,
                'error' => 'unsupported_product_type',
                'message' => 'Diamond MCP can safely create simple and variable WooCommerce products.',
            ];
        }
        if ($existing_product && $existing_product->get_type() !== $requested_type) {
            if ($existing_product->get_type() === 'simple' && $requested_type === 'variable') {
                if (function_exists('wp_set_object_terms')) {
                    wp_set_object_terms($existing_product->get_id(), 'variable', 'product_type');
                }
                if (function_exists('clean_post_cache')) {
                    clean_post_cache($existing_product->get_id());
                }
                if (function_exists('wc_delete_product_transients')) {
                    wc_delete_product_transients($existing_product->get_id());
                }
                if (function_exists('wc_get_product')) {
                    $existing_product = wc_get_product($existing_product->get_id());
                }
            } elseif ($existing_product->get_type() === 'variable' && $requested_type === 'simple') {
                if (function_exists('wp_set_object_terms')) {
                    wp_set_object_terms($existing_product->get_id(), 'simple', 'product_type');
                }
                if (function_exists('clean_post_cache')) {
                    clean_post_cache($existing_product->get_id());
                }
                if (function_exists('wc_delete_product_transients')) {
                    wc_delete_product_transients($existing_product->get_id());
                }
                if (function_exists('wc_get_product')) {
                    $existing_product = wc_get_product($existing_product->get_id());
                }
            } else {
                return [
                    'success' => false,
                    'error' => 'product_type_change_not_supported',
                    'message' => 'Changing between non-standard WooCommerce product types is blocked.',
                ];
            }
        }

        if ($existing_product) {
            $product = $existing_product;
        } elseif ($requested_type === 'variable' && class_exists('WC_Product_Variable')) {
            $product = new WC_Product_Variable;
        } else {
            $product = new WC_Product_Simple;
        }
        if (! $product) {
            return ['success' => false, 'error' => 'product_not_found'];
        }
        if ($requested_type === 'variable' && ! $product instanceof WC_Product_Variable) {
            return $this->not_available('WooCommerce variable product APIs are not available.');
        }
        if ($requested_type === 'variable' && ! $existing_product && ! array_key_exists('attributes', $data)) {
            return [
                'success' => false,
                'error' => 'variable_product_attributes_required',
                'message' => 'A new variable product needs named attributes and options.',
            ];
        }
        if ($requested_type === 'variable' && ! $existing_product && ! array_key_exists('variations', $data)) {
            return [
                'success' => false,
                'error' => 'variable_product_variations_required',
                'message' => 'A new variable product needs at least one variation.',
            ];
        }
        if ($requested_type === 'variable' && array_key_exists('variations', $data)) {
            if (! is_array($data['variations']) || $data['variations'] === [] || count($data['variations']) > 100) {
                return [
                    'success' => false,
                    'error' => 'invalid_variations',
                    'message' => 'A variable product needs between 1 and 100 variations.',
                ];
            }
        }

        $setters = [
            'name' => 'set_name',
            'description' => 'set_description',
            'short_description' => 'set_short_description',
            'sku' => 'set_sku',
            'regular_price' => 'set_regular_price',
            'sale_price' => 'set_sale_price',
            'stock_quantity' => 'set_stock_quantity',
            'stock_status' => 'set_stock_status',
        ];
        foreach ($setters as $key => $method) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = $data[$key];
            if (in_array($key, ['description', 'short_description'], true)) {
                $value = wp_kses_post((string) $value);
            } elseif (in_array($key, ['regular_price', 'sale_price'], true)) {
                $value = wc_format_decimal($value);
            } elseif ($key === 'stock_quantity') {
                $value = max(0, absint($value));
                $product->set_manage_stock(true);
            } else {
                $value = sanitize_text_field((string) $value);
            }
            $product->{$method}($value);
        }
        if (array_key_exists('status', $data)) {
            $product->set_status($this->status($data['status']));
        }

        $normalized_variations = null;
        if ($requested_type === 'variable' && array_key_exists('variations', $data)) {
            $attribute_source = array_key_exists('attributes', $data)
                ? $data['attributes']
                : $product->get_attributes();
            $normalized_variations = $this->normalize_woo_variations(
                is_array($data['variations']) ? $data['variations'] : [],
                $this->woo_variable_attribute_schema($attribute_source),
            );
            if (! ($normalized_variations['success'] ?? false)) {
                return $normalized_variations;
            }
        }

        $created_product = ! $existing_product;
        $saved_id = 0;
        try {
            if ($requested_type === 'variable' && array_key_exists('attributes', $data)) {
                $attributes = $this->woo_variable_attributes($data['attributes']);
                if ($attributes === []) {
                    return [
                        'success' => false,
                        'error' => 'variable_product_attributes_required',
                        'message' => 'A variable product needs at least one named attribute with one or more options.',
                    ];
                }
                $product->set_attributes($attributes);
            }

            $saved_id = $product->save();
            $variation_summary = null;
            if ($requested_type === 'variable' && $normalized_variations !== null) {
                $variation_summary = $this->sync_woo_variations(
                    $product,
                    $normalized_variations['items'],
                    (bool) ($data['archive_missing_variants'] ?? ($data['sync']['archive_missing_variants'] ?? false)),
                );
                if (! ($variation_summary['success'] ?? false)) {
                    if ($created_product && function_exists('wp_delete_post')) {
                        wp_delete_post($saved_id, true);
                    }

                    return $variation_summary;
                }
            }
        } catch (Throwable $exception) {
            if ($created_product && $saved_id > 0 && function_exists('wp_delete_post')) {
                wp_delete_post($saved_id, true);
            }

            return [
                'success' => false,
                'error' => 'product_sync_failed',
                'error_classification' => get_class($exception),
                'message' => 'WooCommerce rejected the product update. Founder diagnostics can identify the internal cause.',
            ];
        }

        $response = ['success' => true, 'item' => $this->woo_product_payload(wc_get_product($saved_id))];
        if ($variation_summary !== null) {
            $response['variation_sync'] = $variation_summary['summary'];
        }

        return $response;
    }

    private function woo_variable_attributes($raw_attributes)
    {
        if (! is_array($raw_attributes) || ! class_exists('WC_Product_Attribute')) {
            return [];
        }

        $normalized = [];
        foreach (array_slice($raw_attributes, 0, 3, true) as $key => $raw_attribute) {
            if (is_array($raw_attribute) && array_key_exists('name', $raw_attribute)) {
                $name = sanitize_text_field((string) $raw_attribute['name']);
                $options = is_array($raw_attribute['options'] ?? null) ? $raw_attribute['options'] : [];
                $visible = ! array_key_exists('visible', $raw_attribute) || (bool) $raw_attribute['visible'];
                $variation = ! array_key_exists('variation', $raw_attribute) || (bool) $raw_attribute['variation'];
            } else {
                $name = is_string($key) ? sanitize_text_field($key) : '';
                $options = is_array($raw_attribute) ? $raw_attribute : [];
                $visible = true;
                $variation = true;
            }

            $options = array_values(array_unique(array_filter(array_map(
                fn ($option) => sanitize_text_field((string) $option),
                array_slice($options, 0, 100),
            ), fn ($option) => $option !== '')));
            if ($name === '' || $options === []) {
                continue;
            }

            $attribute = new WC_Product_Attribute;
            $attribute->set_id(0);
            $attribute->set_name($name);
            $attribute->set_options($options);
            $attribute->set_position(count($normalized));
            $attribute->set_visible($visible);
            $attribute->set_variation($variation);
            $normalized[] = $attribute;
        }

        return $normalized;
    }

    private function woo_variable_attribute_schema($raw_attributes)
    {
        if (! is_array($raw_attributes)) {
            return [];
        }

        $schema = [];
        foreach (array_slice($raw_attributes, 0, 3, true) as $key => $raw_attribute) {
            if (is_object($raw_attribute) && is_callable([$raw_attribute, 'get_name'])) {
                $name = sanitize_text_field((string) $raw_attribute->get_name());
                $options = is_callable([$raw_attribute, 'get_options']) ? (array) $raw_attribute->get_options() : [];
                $variation = ! is_callable([$raw_attribute, 'get_variation']) || (bool) $raw_attribute->get_variation();
            } elseif (is_array($raw_attribute) && array_key_exists('name', $raw_attribute)) {
                $name = sanitize_text_field((string) $raw_attribute['name']);
                $options = is_array($raw_attribute['options'] ?? null) ? $raw_attribute['options'] : [];
                $variation = ! array_key_exists('variation', $raw_attribute) || (bool) $raw_attribute['variation'];
            } else {
                $name = is_string($key) ? sanitize_text_field($key) : '';
                $options = is_array($raw_attribute) ? $raw_attribute : [];
                $variation = true;
            }

            $slug = sanitize_title(str_replace('attribute_', '', $name));
            $options = array_values(array_unique(array_filter(array_map(
                fn ($option) => sanitize_text_field((string) $option),
                array_slice($options, 0, 100),
            ), fn ($option) => $option !== '')));
            if ($variation && $slug !== '' && $options !== []) {
                $schema[$slug] = $options;
            }
        }

        ksort($schema);

        return $schema;
    }

    private function normalize_woo_variations(array $variations, array $attribute_schema)
    {
        if ($variations === [] || count($variations) > 100) {
            return [
                'success' => false,
                'error' => 'invalid_variations',
                'message' => 'A variable product needs between 1 and 100 variations.',
            ];
        }
        if ($attribute_schema === []) {
            return [
                'success' => false,
                'error' => 'variable_product_attributes_required',
                'message' => 'A variable product needs at least one variation attribute.',
            ];
        }

        $normalized = [];
        $seen_ids = [];
        $seen_skus = [];
        $seen_combinations = [];
        $default_count = 0;

        foreach ($variations as $raw_variation) {
            if (! is_array($raw_variation)) {
                return [
                    'success' => false,
                    'error' => 'invalid_variation',
                    'message' => 'Each variation must be an object.',
                ];
            }

            $variation_id = absint($raw_variation['id'] ?? 0);
            if ($variation_id > 0 && in_array($variation_id, $seen_ids, true)) {
                return [
                    'success' => false,
                    'error' => 'duplicate_variation_id',
                    'message' => 'A variation ID can only appear once per synchronization.',
                ];
            }
            if ($variation_id > 0) {
                $seen_ids[] = $variation_id;
            }

            $sku = sanitize_text_field((string) ($raw_variation['sku'] ?? ''));
            $sku_key = strtolower($sku);
            if ($sku_key !== '' && in_array($sku_key, $seen_skus, true)) {
                return [
                    'success' => false,
                    'error' => 'duplicate_variation_sku',
                    'message' => 'Variation SKUs must be unique.',
                ];
            }
            if ($sku_key !== '') {
                $seen_skus[] = $sku_key;
            }

            $raw_options = is_array($raw_variation['options'] ?? null)
                ? $raw_variation['options']
                : (is_array($raw_variation['attributes'] ?? null) ? $raw_variation['attributes'] : []);
            $options = [];
            foreach (array_slice($raw_options, 0, 3, true) as $name => $value) {
                $attribute_name = sanitize_title(str_replace('attribute_', '', (string) $name));
                $attribute_value = sanitize_text_field((string) $value);
                if ($attribute_name !== '' && $attribute_value !== '') {
                    $options[$attribute_name] = $attribute_value;
                }
            }
            ksort($options);
            if (array_keys($options) !== array_keys($attribute_schema)) {
                return [
                    'success' => false,
                    'error' => 'variation_attribute_mismatch',
                    'message' => 'Every variation must provide exactly the product variation attributes.',
                ];
            }
            foreach ($attribute_schema as $attribute_name => $allowed_options) {
                $matched = null;
                foreach ($allowed_options as $allowed_option) {
                    if (strcasecmp((string) $options[$attribute_name], (string) $allowed_option) === 0) {
                        $matched = $allowed_option;
                        break;
                    }
                }
                if ($matched === null) {
                    return [
                        'success' => false,
                        'error' => 'variation_option_not_allowed',
                        'message' => 'A variation option is not declared on the parent product.',
                    ];
                }
                $options[$attribute_name] = $matched;
            }

            $combination = strtolower(wp_json_encode($options));
            if (in_array($combination, $seen_combinations, true)) {
                return [
                    'success' => false,
                    'error' => 'duplicate_variation_options',
                    'message' => 'Variation option combinations must be unique.',
                ];
            }
            $seen_combinations[] = $combination;

            foreach (['regular_price', 'price', 'sale_price'] as $price_field) {
                if (array_key_exists($price_field, $raw_variation)
                    && $raw_variation[$price_field] !== ''
                    && (! is_numeric($raw_variation[$price_field]) || (float) $raw_variation[$price_field] < 0)) {
                    return [
                        'success' => false,
                        'error' => 'invalid_variation_price',
                        'message' => 'Variation prices must be non-negative numbers.',
                    ];
                }
            }
            if ($variation_id === 0
                && ! array_key_exists('regular_price', $raw_variation)
                && ! array_key_exists('price', $raw_variation)) {
                return [
                    'success' => false,
                    'error' => 'variation_price_required',
                    'message' => 'Every new variation needs a regular price.',
                ];
            }
            $regular_price = $raw_variation['regular_price'] ?? $raw_variation['price'] ?? null;
            if ($regular_price !== null
                && isset($raw_variation['sale_price'])
                && $raw_variation['sale_price'] !== ''
                && (float) $raw_variation['sale_price'] > (float) $regular_price) {
                return [
                    'success' => false,
                    'error' => 'invalid_variation_sale_price',
                    'message' => 'A variation sale price cannot exceed its regular price.',
                ];
            }
            if (array_key_exists('stock_quantity', $raw_variation)
                && filter_var($raw_variation['stock_quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
                return [
                    'success' => false,
                    'error' => 'invalid_variation_stock',
                    'message' => 'Variation stock must be a non-negative whole number.',
                ];
            }
            if (array_key_exists('status', $raw_variation)
                && ! in_array(sanitize_key((string) $raw_variation['status']), ['publish', 'private'], true)) {
                return [
                    'success' => false,
                    'error' => 'invalid_variation_status',
                    'message' => 'Variation status must be publish or private.',
                ];
            }
            if (! empty($raw_variation['is_default'])) {
                $default_count++;
                if ($default_count > 1) {
                    return [
                        'success' => false,
                        'error' => 'multiple_default_variations',
                        'message' => 'Only one variation can be the product default.',
                    ];
                }
            }

            $raw_variation['id'] = $variation_id;
            $raw_variation['sku'] = $sku;
            $raw_variation['options'] = $options;
            $normalized[] = $raw_variation;
        }

        return ['success' => true, 'items' => $normalized];
    }

    private function sync_woo_variations($product, array $variations, $archive_missing)
    {
        if (! class_exists('WC_Product_Variation')) {
            return $this->not_available('WooCommerce variation APIs are not available.');
        }
        if ($variations === [] || count($variations) > 100) {
            return [
                'success' => false,
                'error' => 'invalid_variations',
                'message' => 'A variable product needs between 1 and 100 variations.',
            ];
        }

        $parent_id = (int) $product->get_id();
        $existing_ids = array_map('intval', (array) $product->get_children());
        $existing_by_sku = [];
        $existing_by_combination = [];
        foreach ($existing_ids as $existing_id) {
            $existing_variation = wc_get_product($existing_id);
            if (! $existing_variation instanceof WC_Product_Variation) {
                continue;
            }
            $existing_sku = strtolower(trim((string) $existing_variation->get_sku()));
            if ($existing_sku !== '') {
                $existing_by_sku[$existing_sku] = $existing_id;
            }
            $existing_options = (array) $existing_variation->get_attributes();
            ksort($existing_options);
            $existing_by_combination[strtolower(wp_json_encode($existing_options))] = $existing_id;
        }
        $saved_ids = [];
        $default_attributes = [];

        foreach ($variations as $raw_variation) {
            $variation_id = absint($raw_variation['id'] ?? 0);
            $options = (array) $raw_variation['options'];
            ksort($options);
            $combination = strtolower(wp_json_encode($options));
            $sku_key = strtolower(trim((string) ($raw_variation['sku'] ?? '')));
            if ($variation_id === 0 && $sku_key !== '' && isset($existing_by_sku[$sku_key])) {
                $variation_id = $existing_by_sku[$sku_key];
            }
            if ($variation_id === 0 && isset($existing_by_combination[$combination])) {
                $variation_id = $existing_by_combination[$combination];
            }
            if ($variation_id > 0 && ! in_array($variation_id, $existing_ids, true)) {
                return [
                    'success' => false,
                    'error' => 'variation_parent_mismatch',
                    'message' => 'A requested variation does not belong to this product.',
                ];
            }

            $variation = $variation_id > 0 ? wc_get_product($variation_id) : new WC_Product_Variation;
            if (! $variation || ! $variation instanceof WC_Product_Variation) {
                return [
                    'success' => false,
                    'error' => 'variation_not_found',
                    'message' => 'WooCommerce could not load the requested variation.',
                ];
            }

            $variation->set_parent_id($parent_id);
            $variation->set_attributes($options);
            $variation->set_status(
                in_array(sanitize_key((string) ($raw_variation['status'] ?? 'publish')), ['publish', 'private'], true)
                    ? sanitize_key((string) ($raw_variation['status'] ?? 'publish'))
                    : 'publish',
            );
            if (array_key_exists('sku', $raw_variation)) {
                $variation->set_sku(sanitize_text_field((string) $raw_variation['sku']));
            }
            if (array_key_exists('regular_price', $raw_variation) || array_key_exists('price', $raw_variation)) {
                $variation->set_regular_price(wc_format_decimal($raw_variation['regular_price'] ?? $raw_variation['price']));
            }
            if (array_key_exists('sale_price', $raw_variation)) {
                $variation->set_sale_price(wc_format_decimal($raw_variation['sale_price']));
            }
            if (array_key_exists('stock_quantity', $raw_variation)) {
                $variation->set_manage_stock(true);
                $variation->set_stock_quantity(max(0, absint($raw_variation['stock_quantity'])));
            }
            if (array_key_exists('stock_status', $raw_variation)) {
                $stock_status = sanitize_key((string) $raw_variation['stock_status']);
                $variation->set_stock_status(in_array($stock_status, ['instock', 'outofstock', 'onbackorder'], true) ? $stock_status : 'instock');
            }

            $saved_ids[] = (int) $variation->save();
            if ($default_attributes === [] || ! empty($raw_variation['is_default'])) {
                $default_attributes = $options;
            }
        }

        $archived = 0;
        if ($archive_missing) {
            foreach (array_diff($existing_ids, $saved_ids) as $missing_id) {
                $missing = wc_get_product($missing_id);
                if ($missing instanceof WC_Product_Variation) {
                    $missing->set_status('private');
                    $missing->save();
                    $archived++;
                }
            }
        }

        $product->set_default_attributes($default_attributes);
        $product->save();
        if (is_callable(['WC_Product_Variable', 'sync'])) {
            WC_Product_Variable::sync($parent_id);
        }
        if (function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($parent_id);
        }

        return [
            'success' => true,
            'summary' => [
                'saved' => count($saved_ids),
                'archived' => $archived,
                'ids' => $saved_ids,
            ],
        ];
    }

    private function order_tool($tool, array $payload)
    {
        if (! function_exists('wc_get_orders') || ! function_exists('wc_get_order')) {
            return $this->not_available('WooCommerce order APIs are not available.');
        }

        if (str_ends_with($tool, '.list')) {
            $orders = wc_get_orders([
                'limit' => min(max(absint($payload['limit'] ?? 20), 1), 50),
                'status' => ! empty($payload['order_status']) ? [sanitize_key((string) $payload['order_status'])] : array_keys(wc_get_order_statuses()),
                'orderby' => 'date',
                'order' => 'DESC',
            ]);

            return [
                'success' => true,
                'items' => array_values(array_filter(array_map([$this, 'woo_order_payload'], is_array($orders) ? $orders : []))),
            ];
        }

        $order_id = absint($payload['order_id'] ?? $payload['id'] ?? 0);
        $order = $order_id > 0 ? wc_get_order($order_id) : null;
        if (! $order) {
            return ['success' => false, 'error' => 'order_not_found'];
        }

        if (str_ends_with($tool, '.get')) {
            return ['success' => true, 'item' => $this->woo_order_payload($order, true)];
        }

        if (str_ends_with($tool, '.correct_customer')) {
            $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
            $shipping = is_array($payload['shipping'] ?? null) ? $payload['shipping'] : [];
            $allowed = [
                'first_name',
                'last_name',
                'company',
                'address_1',
                'address_2',
                'city',
                'state',
                'postcode',
                'country',
                'email',
                'phone',
            ];
            foreach ($allowed as $field) {
                if (! array_key_exists($field, $customer)) {
                    continue;
                }
                $value = $field === 'email' ? sanitize_email((string) $customer[$field]) : sanitize_text_field((string) $customer[$field]);
                foreach (['billing', 'shipping'] as $kind) {
                    if ($kind === 'shipping' && in_array($field, ['email', 'phone'], true)) {
                        continue;
                    }
                    $method = 'set_'.$kind.'_'.$field;
                    if (is_callable([$order, $method])) {
                        $order->{$method}($value);
                    }
                }
            }

            if ($shipping !== []) {
                $shipping_type = in_array(($shipping['type'] ?? 'home'), ['home', 'desk'], true) ? $shipping['type'] : 'home';
                $method_id = sanitize_key((string) ($shipping['method_id'] ?? ($shipping_type === 'desk' ? 'baha_oms_pickup' : 'baha_oms_home')));
                $method_title = sanitize_text_field((string) ($shipping['method_title'] ?? ($shipping_type === 'desk' ? 'Pickup point' : 'Home delivery')));
                $shipping_total = max(0, (float) ($shipping['total'] ?? 0));
                $shipping_items = $order->get_items('shipping');
                $shipping_item = $shipping_items ? reset($shipping_items) : new WC_Order_Item_Shipping;

                if ($shipping_item instanceof WC_Order_Item_Shipping) {
                    $shipping_item->set_method_id($method_id);
                    $shipping_item->set_method_title($method_title);
                    $shipping_item->set_total(wc_format_decimal($shipping_total));
                    if (! $shipping_item->get_order_id()) {
                        $order->add_item($shipping_item);
                    }
                    $shipping_item->save();
                }

                $order->update_meta_data('_cod_scale_shipping_type', $shipping_type);
                $order->update_meta_data('_cod_scale_pickup_center_id', sanitize_text_field((string) ($shipping['center_id'] ?? '')));
                $order->update_meta_data('_cod_scale_pickup_center_name', sanitize_text_field((string) ($shipping['center_name'] ?? '')));
                $order->calculate_totals(false);
            }

            $order->add_order_note('Customer and delivery details corrected through COD Scale.');
            $order->save();

            return ['success' => true, 'item' => $this->woo_order_payload($order, true)];
        }

        if (str_ends_with($tool, '.refund')) {
            if (! function_exists('wc_create_refund')) {
                return $this->not_available('WooCommerce refund APIs are not available.');
            }
            $remaining = max(0, (float) $order->get_remaining_refund_amount());
            $amount = isset($payload['refund']['amount']) ? (float) $payload['refund']['amount'] : $remaining;
            if ($amount <= 0 || $amount > $remaining) {
                return ['success' => false, 'error' => 'invalid_refund_amount', 'message' => 'Refund amount must be positive and no greater than the remaining refundable total.'];
            }
            $refund = wc_create_refund([
                'order_id' => $order->get_id(),
                'amount' => wc_format_decimal($amount),
                'reason' => sanitize_text_field((string) ($payload['refund']['reason'] ?? 'COD Scale merchant refund')),
                'refund_payment' => false,
                'restock_items' => ! empty($payload['refund']['restock_items']),
            ]);
            if (is_wp_error($refund)) {
                return [
                    'success' => false,
                    'error' => 'refund_failed',
                    'error_classification' => $refund->get_error_code(),
                    'message' => 'WooCommerce rejected the refund. Founder diagnostics can identify the internal cause.',
                ];
            }

            return [
                'success' => true,
                'refund' => [
                    'id' => $refund->get_id(),
                    'amount' => (float) $refund->get_amount(),
                    'reason' => $refund->get_reason(),
                ],
                'order' => $this->woo_order_payload(wc_get_order($order->get_id()), true),
            ];
        }

        return ['success' => false, 'error' => 'unsupported_order_tool'];
    }

    private function fulfillment_tool($tool, array $payload)
    {
        if (! function_exists('wc_get_order')) {
            return $this->not_available('WooCommerce order APIs are not available.');
        }

        $order_id = absint($payload['order_id'] ?? $payload['id'] ?? 0);
        $order = $order_id > 0 ? wc_get_order($order_id) : null;
        if (! $order) {
            return ['success' => false, 'error' => 'order_not_found'];
        }

        $fulfillment = is_array($payload['fulfillment'] ?? null) ? $payload['fulfillment'] : [];
        if (! empty($fulfillment['status'])) {
            $status = sanitize_key((string) $fulfillment['status']);
            if (! in_array($status, ['processing', 'completed', 'on-hold', 'cancelled', 'refunded', 'failed'], true)) {
                return ['success' => false, 'error' => 'invalid_fulfillment_status'];
            }
            $order->set_status($status, 'Fulfillment updated through COD Scale Diamond MCP.');
        }
        foreach ([
            'tracking_number' => '_baha_tracking_number',
            'provider' => '_baha_tracking_provider',
            'tracking_url' => '_baha_tracking_url',
        ] as $key => $meta_key) {
            if (array_key_exists($key, $fulfillment)) {
                $value = $key === 'tracking_url' ? esc_url_raw((string) $fulfillment[$key]) : sanitize_text_field((string) $fulfillment[$key]);
                $order->update_meta_data($meta_key, $value);
            }
        }
        $order->save();

        return ['success' => true, 'item' => $this->woo_order_payload($order, true)];
    }

    private function tracking_verify()
    {
        return [
            'success' => true,
            'data' => [
                'checkout_shortcode_registered' => $this->checkout_shortcode_registered(),
                'checkout_runtime_registered' => function_exists('wp_script_is') && wp_script_is('baha-ecom-checkout-runtime', 'registered'),
                'checkout_runtime_enqueued' => function_exists('wp_script_is') && wp_script_is('baha-ecom-checkout-runtime', 'enqueued'),
                'bridge_configured' => class_exists('Baha_Ecom_Api') ? Baha_Ecom_Api::is_configured() : false,
                'server_tracking_owner' => 'cod_scale',
                'dedupe_contract' => 'event_id',
                'secrets_exposed' => false,
            ],
        ];
    }

    private function checkout_widget_config()
    {
        return [
            'success' => true,
            'data' => [
                'checkout_mode' => 'cod_scale_direct',
                'shortcode' => '[baha_checkout_form mode="inline_checkout" baha_product_id="PRODUCT_ID"]',
                'elementor_widget' => class_exists('Baha_Ecom_Elementor_Checkout_Widget') || $this->checkout_shortcode_registered(),
                'settings_owner' => 'cod_scale_dashboard',
                'local_configuration_required' => false,
                'order_mirroring_enabled' => (bool) get_option('baha_ecom_order_mirroring_enabled', true),
                'secrets_exposed' => false,
            ],
        ];
    }

    private function allowed_elementor_widgets()
    {
        return [
            'heading',
            'text-editor',
            'image',
            'button',
            'shortcode',
            'accordion',
            'toggle',
            'icon-list',
            'testimonial',
            'image-carousel',
            'baha_checkout',
        ];
    }

    private function sanitize_elementor_nodes(array $nodes)
    {
        $result = [];
        foreach (array_slice($nodes, 0, 100) as $node) {
            if (! is_array($node)) {
                continue;
            }
            $el_type = sanitize_key((string) ($node['elType'] ?? ''));
            if (! in_array($el_type, ['section', 'container', 'column', 'widget'], true)) {
                return new WP_Error('unsupported_elementor_node', 'Only section, container, column and approved widget nodes are allowed.');
            }
            $widget_type = $el_type === 'widget' ? sanitize_key((string) ($node['widgetType'] ?? '')) : null;
            if ($widget_type && ! in_array($widget_type, $this->allowed_elementor_widgets(), true)) {
                return new WP_Error('unsupported_elementor_widget', 'The requested Elementor widget is not approved for Diamond MCP.');
            }
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
            $safe_settings = [];
            foreach ([
                '_column_size',
                'layout',
                'content_width',
                'gap',
                'title',
                'editor',
                'shortcode',
                'image',
                'link',
                'text',
                'button_text',
                'url',
                'items',
                'tabs',
                'slides',
            ] as $key) {
                if (! array_key_exists($key, $settings)) {
                    continue;
                }
                if ($key === 'editor') {
                    $safe_settings[$key] = $this->sanitize_landing_content((string) $settings[$key]);
                } elseif ($key === 'shortcode') {
                    $shortcode = trim((string) $settings[$key]);
                    if (preg_match('/^\[baha_checkout_form\b[^\]]*\]$/', $shortcode) !== 1) {
                        return new WP_Error('unsafe_shortcode', 'Only the COD Scale checkout shortcode is allowed.');
                    }
                    $safe_settings[$key] = $shortcode;
                } elseif (is_array($settings[$key])) {
                    $safe_settings[$key] = $this->sanitize_array($settings[$key]);
                } else {
                    $safe_settings[$key] = sanitize_text_field((string) $settings[$key]);
                }
            }
            if ($widget_type === 'baha_checkout') {
                $enums = [
                    'product_source' => ['auto', 'woo_product', 'cod_scale_product', 'manual'],
                    'mode' => ['auto', 'inline_checkout', 'product_page', 'store_checkout', 'manual_shortcode'],
                    'advanced_mode' => ['', 'yes'],
                ];
                foreach ($enums as $key => $values) {
                    if (! array_key_exists($key, $settings)) {
                        continue;
                    }
                    if (! is_string($settings[$key]) || ! in_array($settings[$key], $values, true)) {
                        return new WP_Error('invalid_checkout_widget_setting', 'Choose a supported checkout widget mode.');
                    }
                    $safe_settings[$key] = $settings[$key];
                }
                foreach (['external_product_id', 'external_variant_id', 'baha_product_id', 'baha_product_id_custom', 'baha_product_variant_id'] as $key) {
                    if (! array_key_exists($key, $settings) || $settings[$key] === '') {
                        continue;
                    }
                    $value = $settings[$key];
                    if ((! is_string($value) && ! is_int($value)) || preg_match('/^[0-9]{1,18}$/D', (string) $value) !== 1 || (int) $value < 1) {
                        return new WP_Error('invalid_checkout_widget_product', 'Choose a valid product or variant ID from this connected store.');
                    }
                    $safe_settings[$key] = (string) (int) $value;
                }
            }
            $children = is_array($node['elements'] ?? null) ? $this->sanitize_elementor_nodes($node['elements']) : [];
            if (is_wp_error($children)) {
                return $children;
            }
            $result[] = [
                'id' => preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($node['id'] ?? substr(md5(wp_json_encode($node)), 0, 8))),
                'elType' => $el_type,
                'widgetType' => $widget_type,
                'settings' => $safe_settings,
                'elements' => $children,
            ];
        }

        return $result;
    }

    private function woo_product_payload($product)
    {
        if (! is_object($product) || ! is_callable([$product, 'get_id'])) {
            return null;
        }

        $payload = [
            'id' => $product->get_id(),
            'name' => $product->get_name(),
            'slug' => $product->get_slug(),
            'sku' => $product->get_sku(),
            'status' => $product->get_status(),
            'type' => $product->get_type(),
            'price' => (float) $product->get_price(),
            'regular_price' => (float) $product->get_regular_price(),
            'sale_price' => $product->get_sale_price() !== '' ? (float) $product->get_sale_price() : null,
            'stock_status' => $product->get_stock_status(),
            'stock_quantity' => $product->get_stock_quantity(),
            'url' => get_permalink($product->get_id()),
        ];

        if ($product->get_type() === 'variable' && is_callable([$product, 'get_children'])) {
            $payload['attributes'] = [];
            foreach ((array) $product->get_attributes() as $attribute) {
                if (! is_object($attribute) || ! is_callable([$attribute, 'get_name'])) {
                    continue;
                }
                $payload['attributes'][] = [
                    'name' => $attribute->get_name(),
                    'options' => is_callable([$attribute, 'get_options']) ? array_values($attribute->get_options()) : [],
                    'visible' => is_callable([$attribute, 'get_visible']) ? (bool) $attribute->get_visible() : true,
                    'variation' => is_callable([$attribute, 'get_variation']) ? (bool) $attribute->get_variation() : true,
                ];
            }
            $payload['variations'] = array_values(array_filter(array_map(function ($variation_id) {
                return $this->woo_variation_payload(wc_get_product($variation_id));
            }, (array) $product->get_children())));
        }

        return $payload;
    }

    private function woo_variation_payload($variation)
    {
        if (! is_object($variation) || ! is_callable([$variation, 'get_id'])) {
            return null;
        }

        return [
            'id' => $variation->get_id(),
            'sku' => $variation->get_sku(),
            'status' => $variation->get_status(),
            'price' => (float) $variation->get_price(),
            'regular_price' => (float) $variation->get_regular_price(),
            'sale_price' => $variation->get_sale_price() !== '' ? (float) $variation->get_sale_price() : null,
            'stock_status' => $variation->get_stock_status(),
            'stock_quantity' => $variation->get_stock_quantity(),
            'options' => $variation->get_attributes(),
        ];
    }

    private function woo_order_payload($order, $include_items = false)
    {
        if (! is_object($order) || ! is_callable([$order, 'get_id'])) {
            return null;
        }

        $payload = [
            'id' => $order->get_id(),
            'number' => $order->get_order_number(),
            'status' => $order->get_status(),
            'currency' => $order->get_currency(),
            'total' => (float) $order->get_total(),
            'shipping_total' => is_callable([$order, 'get_shipping_total']) ? (float) $order->get_shipping_total() : null,
            'payment_method' => is_callable([$order, 'get_payment_method']) ? (string) $order->get_payment_method() : null,
            // Do not infer native WooCommerce shipping modes from a generic
            // method title. Unknown means unknown, not home delivery.
            'shipping_type' => ($delivery_type = (string) $order->get_meta('_cod_scale_shipping_type')) !== '' ? $delivery_type : null,
            'pickup_center_id' => (string) $order->get_meta('_cod_scale_pickup_center_id'),
            'pickup_center_name' => (string) $order->get_meta('_cod_scale_pickup_center_name'),
            'customer' => [
                'name' => trim($order->get_billing_first_name().' '.$order->get_billing_last_name()),
                'phone' => $order->get_billing_phone(),
                'email' => $order->get_billing_email(),
                'city' => $order->get_billing_city(),
                'state' => $order->get_billing_state(),
                'country' => $order->get_billing_country(),
                'address_1' => $order->get_billing_address_1(),
            ],
            'tracking' => [
                'number' => (string) $order->get_meta('_baha_tracking_number'),
                'provider' => (string) $order->get_meta('_baha_tracking_provider'),
                'url' => (string) $order->get_meta('_baha_tracking_url'),
            ],
            'created_at' => $order->get_date_created() ? $order->get_date_created()->date(DATE_ATOM) : null,
        ];

        // Billing contact remains backward compatible; destination geography
        // must come from shipping when the customer sends to another address.
        $payload['shipping'] = [];
        foreach (['first_name', 'last_name', 'city', 'state', 'country', 'address_1', 'postcode'] as $field) {
            $method = 'get_shipping_'.$field;
            if (is_callable([$order, $method])) {
                $payload['shipping'][$field] = (string) $order->{$method}();
            }
        }

        if ($include_items) {
            $payload['items'] = [];
            foreach ($order->get_items() as $item) {
                $payload['items'][] = [
                    'id' => $item->get_id(),
                    'product_id' => $item->get_product_id(),
                    'variation_id' => $item->get_variation_id(),
                    'name' => $item->get_name(),
                    'quantity' => $item->get_quantity(),
                    'total' => (float) $item->get_total(),
                ];
            }
        }

        return $payload;
    }

    private function sanitize_array(array $value)
    {
        $result = [];
        foreach ($value as $key => $item) {
            $safe_key = is_int($key) ? $key : sanitize_key((string) $key);
            if (is_array($item)) {
                $result[$safe_key] = $this->sanitize_array($item);
            } elseif (is_bool($item) || is_int($item) || is_float($item) || $item === null) {
                $result[$safe_key] = $item;
            } else {
                $result[$safe_key] = sanitize_text_field((string) $item);
            }
        }

        return $result;
    }

    private function media_tool($tool, array $payload)
    {
        if (str_ends_with($tool, '.list')) {
            if (! function_exists('get_posts')) {
                return $this->not_available('WordPress media APIs are not available in this runtime.');
            }

            $items = get_posts([
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'numberposts' => min(max(absint($payload['limit'] ?? 20), 1), 50),
            ]);

            return [
                'success' => true,
                'items' => array_map([$this, 'media_payload'], is_array($items) ? $items : []),
            ];
        }

        if (str_ends_with($tool, '.get')) {
            $post_id = absint($payload['id'] ?? 0);
            $post = $post_id > 0 && function_exists('get_post') ? get_post($post_id) : null;

            if (! $post || ($post->post_type ?? '') !== 'attachment') {
                return ['success' => false, 'error' => 'media_not_found'];
            }

            return ['success' => true, 'item' => $this->media_payload($post)];
        }

        if (! function_exists('media_sideload_image') && defined('ABSPATH')) {
            require_once ABSPATH.'wp-admin/includes/media.php';
            require_once ABSPATH.'wp-admin/includes/file.php';
            require_once ABSPATH.'wp-admin/includes/image.php';
        }

        if (! function_exists('media_sideload_image')) {
            return $this->not_available('Media upload requires WordPress media sideload APIs.');
        }

        $file_url = esc_url_raw((string) ($payload['file_url'] ?? ''));
        if ($file_url === '') {
            return ['success' => false, 'error' => 'missing_file_url'];
        }

        $attachment_id = media_sideload_image($file_url, 0, sanitize_text_field((string) ($payload['alt_text'] ?? '')), 'id');

        if (is_wp_error($attachment_id)) {
            return [
                'success' => false,
                'error' => 'media_upload_failed',
                'error_classification' => $attachment_id->get_error_code(),
                'message' => 'WordPress rejected the media upload. Founder diagnostics can identify the internal cause.',
            ];
        }

        return [
            'success' => true,
            'id' => absint($attachment_id),
            'url' => function_exists('wp_get_attachment_url') ? wp_get_attachment_url(absint($attachment_id)) : null,
        ];
    }

    private function seo_tool($tool, array $payload)
    {
        if (! function_exists('get_post_meta') || ! function_exists('update_post_meta')) {
            return $this->not_available('WordPress meta APIs are not available in this runtime.');
        }

        $post_id = absint($payload['id'] ?? 0);
        if ($post_id <= 0) {
            return ['success' => false, 'error' => 'missing_id'];
        }

        if (str_ends_with($tool, '.get')) {
            return [
                'success' => true,
                'id' => $post_id,
                'seo_title' => (string) get_post_meta($post_id, '_yoast_wpseo_title', true),
                'seo_description' => (string) get_post_meta($post_id, '_yoast_wpseo_metadesc', true),
            ];
        }

        if (array_key_exists('seo_title', $payload)) {
            update_post_meta($post_id, '_yoast_wpseo_title', sanitize_text_field((string) $payload['seo_title']));
        }
        if (array_key_exists('seo_description', $payload)) {
            update_post_meta($post_id, '_yoast_wpseo_metadesc', sanitize_textarea_field((string) $payload['seo_description']));
        }

        return ['success' => true, 'id' => $post_id];
    }

    private function post_payload($post)
    {
        $post_id = absint($post->ID ?? 0);
        $post_type = (string) ($post->post_type ?? '');
        $payload = [
            'id' => $post_id,
            'title' => get_the_title($post),
            'status' => (string) ($post->post_status ?? ''),
            'type' => $post_type,
            'slug' => (string) ($post->post_name ?? ''),
            'url' => function_exists('get_permalink') ? get_permalink($post) : null,
        ];

        if ($post_type === 'page') {
            $payload = array_merge($payload, $this->page_layout_state($post_id));
        }

        return $payload;
    }

    private function media_payload($post)
    {
        return [
            'id' => absint($post->ID ?? 0),
            'title' => get_the_title($post),
            'url' => function_exists('wp_get_attachment_url') ? wp_get_attachment_url($post->ID) : null,
        ];
    }

    private function status($status)
    {
        $status = sanitize_key((string) $status);
        if ($status === 'published' || $status === 'active') {
            $status = 'publish';
        }

        return in_array($status, ['draft', 'publish', 'private'], true) ? $status : 'draft';
    }

    private function not_available($message)
    {
        return ['success' => false, 'error' => 'not_available', 'message' => $message];
    }

    private function response(array $payload, $status = 200)
    {
        return new WP_REST_Response($payload, ! empty($payload['success']) ? $status : (int) ($payload['status'] ?? 400));
    }

    private function candidate_adapter_secrets()
    {
        $secrets = [];
        $mcp_secret = trim((string) get_option('baha_ecom_adapter_mcp_secret', ''));
        if ($mcp_secret !== '') {
            $secrets[] = $mcp_secret;
        }
        $api_key = trim((string) get_option('baha_ecom_api_key', ''));
        if ($api_key !== '') {
            $secrets[] = $api_key;
        }

        return array_values(array_unique($secrets));
    }

    private function adapter_secret()
    {
        $secrets = $this->candidate_adapter_secrets();

        return $secrets[0] ?? '';
    }

    private function elementor_active()
    {
        return (function_exists('did_action') && did_action('elementor/loaded')) || class_exists('\Elementor\Plugin');
    }

    private function checkout_shortcode_registered()
    {
        return function_exists('shortcode_exists') && shortcode_exists('baha_checkout_form');
    }
}
