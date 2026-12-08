<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Schema_Generator {

    private static $schema_types = [
        'Article'         => 'Article',
        'NewsArticle'     => 'NewsArticle',
        'BlogPosting'     => 'BlogPosting',
        'TechArticle'     => 'TechArticle',
        'FAQPage'         => 'FAQPage',
        'HowTo'           => 'HowTo',
        'Product'         => 'Product',
        'LocalBusiness'   => 'LocalBusiness',
        'Event'           => 'Event',
        'Organization'    => 'Organization',
        'Person'          => 'Person',
        'VideoObject'     => 'VideoObject',
        'BreadcrumbList'  => 'BreadcrumbList',
        'WebPage'         => 'WebPage',
        'AboutPage'       => 'AboutPage',
        'ContactPage'     => 'ContactPage',
    ];

    private static $required_properties = [
        'Article'         => ['headline', 'author', 'datePublished'],
        'NewsArticle'     => ['headline', 'author', 'datePublished'],
        'BlogPosting'     => ['headline', 'author', 'datePublished'],
        'TechArticle'     => ['headline', 'author', 'datePublished'],
        'FAQPage'         => ['mainEntity'],
        'HowTo'           => ['name', 'step'],
        'Product'         => ['name', 'description'],
        'LocalBusiness'   => ['name', 'address'],
        'Event'           => ['name', 'startDate', 'location'],
        'Organization'    => ['name'],
        'Person'          => ['name'],
        'VideoObject'     => ['name', 'description', 'thumbnailUrl', 'uploadDate'],
        'BreadcrumbList'  => ['itemListElement'],
        'WebPage'         => ['name'],
        'AboutPage'       => ['name'],
        'ContactPage'     => ['name'],
    ];

    /**
     * Recommended properties for each schema type.
     * These are not required but improve rich result eligibility.
     */
    private static $recommended_properties = [
        'Article'         => ['image', 'description', 'publisher', 'mainEntityOfPage', 'dateModified'],
        'NewsArticle'     => ['image', 'description', 'publisher', 'mainEntityOfPage', 'dateModified'],
        'BlogPosting'     => ['image', 'description', 'publisher', 'mainEntityOfPage', 'dateModified', 'wordCount'],
        'TechArticle'     => ['image', 'description', 'publisher', 'mainEntityOfPage', 'proficiencyLevel'],
        'FAQPage'         => ['name', 'description'],
        'HowTo'           => ['description', 'totalTime', 'supply', 'tool', 'image'],
        'Product'         => ['image', 'sku', 'mpn', 'gtin', 'brand', 'offers', 'aggregateRating', 'review'],
        'LocalBusiness'   => ['image', 'description', 'url', 'telephone', 'openingHours', 'geo', 'priceRange'],
        'Event'           => ['description', 'image', 'endDate', 'organizer', 'performer', 'offers'],
        'Organization'    => ['url', 'logo', 'description', 'sameAs', 'contactPoint'],
        'Person'          => ['url', 'image', 'description', 'sameAs', 'jobTitle'],
        'VideoObject'     => ['contentUrl', 'embedUrl', 'duration', 'uploadDate', 'interactionCount'],
        'BreadcrumbList'  => [],
        'WebPage'         => ['description', 'image', 'datePublished', 'dateModified', 'author'],
        'AboutPage'       => ['description', 'image', 'datePublished', 'dateModified'],
        'ContactPage'     => ['description', 'image', 'datePublished', 'dateModified'],
    ];

    public static function init() {
        add_action('wp_head', [__CLASS__, 'output_schema_jsonld'], 1);
        add_action('wp_head', [__CLASS__, 'output_site_graph'], 1);
        add_action('add_meta_boxes', [__CLASS__, 'add_schema_meta_box']);
        add_action('save_post', [__CLASS__, 'save_schema_meta_box'], 10, 2);
        add_action('wp_ajax_sentientai_generate_schema', [__CLASS__, 'ajax_generate_schema']);
        add_action('wp_ajax_sentientai_save_schema', [__CLASS__, 'ajax_save_schema']);
        add_action('wp_ajax_sentientai_validate_schema', [__CLASS__, 'ajax_validate_schema']);
        add_action('wp_ajax_sentientai_delete_schema', [__CLASS__, 'ajax_delete_schema']);
        add_action('admin_post_sentientai_delete_schema', [__CLASS__, 'handle_admin_delete_schema']);
        add_action('wp_ajax_sentientai_bulk_generate_schema', [__CLASS__, 'ajax_bulk_generate']);

        // Auto-generate schema on post publish
        add_action('transition_post_status', [__CLASS__, 'auto_generate_on_publish'], 10, 3);

        // Register schema settings
        add_action('admin_init', [__CLASS__, 'register_schema_settings']);
        add_action('admin_init', [__CLASS__, 'handle_delete_action']);

        // WooCommerce product schema on frontend
        if (class_exists('WooCommerce')) {
            add_filter('woocommerce_structured_data_product', [__CLASS__, 'enhance_woo_product_schema'], 10, 2);
        }
    }

    /**
     * Register schema-related settings.
     */
    public static function register_schema_settings() {
        // Set defaults only if options don't exist yet (don't override user's choices)
        $defaults = [
            'sentient_ai_schema_auto_output'      => '1',
            'sentient_ai_schema_validate_on_save' => '1',
            'sentient_ai_schema_default_type'     => 'Article',
            'sentient_ai_schema_provider'         => 'openai',
        ];
        foreach ($defaults as $key => $default) {
            if (get_option($key) === false) {
                add_option($key, $default);
            }
        }

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_schema_auto_generate',
            [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default'           => false,
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_schema_generation_mode',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'auto',
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_schema_post_type_mapping',
            [
                'type'              => 'array',
                'sanitize_callback' => [__CLASS__, 'sanitize_post_type_mapping'],
                'default'           => [],
            ]
        );

        // Organization Schema Settings
        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_org_name',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => get_bloginfo('name'),
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_org_logo',
            [
                'type'              => 'string',
                'sanitize_callback' => 'esc_url_raw',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_org_url',
            [
                'type'              => 'string',
                'sanitize_callback' => 'esc_url_raw',
                'default'           => home_url('/'),
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_org_type',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'Organization',
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_org_social',
            [
                'type'              => 'array',
                'sanitize_callback' => [__CLASS__, 'sanitize_social_urls'],
                'default'           => [],
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_website_search_action',
            [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default'           => true,
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_schema_auto_output',
            [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default'           => true,
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_schema_default_type',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'Article',
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_schema_validate_on_save',
            [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default'           => true,
            ]
        );

        register_setting(
            'sentient_ai_schema_options',
            'sentient_ai_schema_provider',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'openai',
            ]
        );
    }

    /**
     * Sanitize social media URLs.
     *
     * @param array $urls Raw social URLs.
     * @return array Sanitized URLs.
     */
    public static function sanitize_social_urls($urls) {
        if (!is_array($urls)) return [];
        return array_map('esc_url_raw', array_filter($urls));
    }

    /**
     * Sanitize post type mapping.
     *
     * @param array $mapping Raw mapping data.
     * @return array Sanitized mapping.
     */
    public static function sanitize_post_type_mapping($mapping) {
        $sanitized = [];
        $valid_types = array_keys(self::$schema_types);

        foreach ($mapping as $post_type => $schema_type) {
            $pt = sanitize_key($post_type);
            $st = sanitize_text_field($schema_type);
            if (in_array($st, $valid_types, true)) {
                $sanitized[$pt] = $st;
            }
        }

        return $sanitized;
    }

    public static function handle_delete_action() {
        if (!isset($_GET['page']) || $_GET['page'] !== 'sentientai-tools') return;
        if (!isset($_GET['sub_tab']) || $_GET['sub_tab'] !== 'schema') return;
        if (!isset($_GET['schema_action']) || $_GET['schema_action'] !== 'delete') return;

        if (!wp_verify_nonce($_GET['_wpnonce'] ?? '', 'sentientai_schema_action')) {
            wp_die(esc_html__('Security check failed.', 'sentient-ai'));
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        $post_id = intval($_GET['post_id'] ?? 0);
        if ($post_id) {
            self::delete_schema($post_id);
        }

        wp_safe_redirect(admin_url('admin.php?page=sentientai-tools&sub_tab=schema&deleted=1'));
        exit;
    }

    /**
     * Enhance WooCommerce product schema with additional fields.
     *
     * @param array $markup  Structured data.
     * @param object $product WC_Product object.
     * @return array Modified structured data.
     */
    public static function enhance_woo_product_schema($markup, $product) {
        if (!is_a($product, 'WC_Product')) {
            return $markup;
        }

        // Add aggregateRating if reviews exist
        if (method_exists($product, 'get_average_rating')) {
            $rating = $product->get_average_rating();
            $count = $product->get_rating_count();
            if ($rating > 0 && $count > 0) {
                $markup['aggregateRating'] = [
                    '@type'       => 'AggregateRating',
                    'ratingValue' => (float) $rating,
                    'reviewCount' => (int) $count,
                    'bestRating'  => 5,
                    'worstRating'=> 1,
                ];
            }
        }

        // Add offers if not already present
        if (empty($markup['offers']) && method_exists($product, 'get_price')) {
            $price = $product->get_price();
            if ($price !== '' && $price !== false) {
                $markup['offers'] = [
                    '@type'         => 'Offer',
                    'price'         => (float) $price,
                    'priceCurrency' => get_woocommerce_currency(),
                    'availability'  => $product->is_in_stock()
                        ? 'https://schema.org/InStock'
                        : 'https://schema.org/OutOfStock',
                    'url'           => get_permalink($product->get_id()),
                ];
            }
        }

        // Add brand if set
        if (method_exists($product, 'get_brand') && !empty($product->get_brand())) {
            $markup['brand'] = [
                '@type' => 'Brand',
                'name'  => $product->get_brand(),
            ];
        }

        // Add SKU
        if (method_exists($product, 'get_sku')) {
            $sku = $product->get_sku();
            if (!empty($sku)) {
                $markup['sku'] = $sku;
            }
        }

        return $markup;
    }

    /**
     * Auto-generate schema when a post is published for the first time.
     *
     * @param string  $new_status New post status.
     * @param string  $old_status Old post status.
     * @param WP_Post $post       Post object.
     */
    public static function auto_generate_on_publish($new_status, $old_status, $post) {
        // Only run on publish (not on updates)
        if ($new_status !== 'publish' || $old_status === 'publish') {
            return;
        }

        // Check if auto-generation is enabled
        if (!get_option('sentient_ai_schema_auto_generate', false)) {
            return;
        }

        // Skip revisions, auto-drafts, etc.
        if (wp_is_post_revision($post->ID) || wp_is_post_autosave($post->ID)) {
            return;
        }

        // Only for supported post types
        $supported_types = ['post', 'page'];
        if (post_type_exists('product')) {
            $supported_types[] = 'product';
        }
        if (!in_array($post->post_type, $supported_types, true)) {
            return;
        }

        // Check if schema already exists
        $existing = get_post_meta($post->ID, '_sentient_ai_schema_data', true);
        if (!empty($existing)) {
            return;
        }

        // Get the configured default type for this post type
        $schema_type = self::get_default_type_for_post_type($post->post_type);
        if (empty($schema_type)) {
            return;
        }

        // Generate schema based on mode
        $mode = get_option('sentient_ai_schema_generation_mode', 'auto');

        switch ($mode) {
            case 'ai':
                // Queue for AI generation (non-blocking)
                set_transient('sentient_ai_schema_queue_' . $post->ID, [
                    'post_id' => $post->ID,
                    'type'    => $schema_type,
                    'queued'  => current_time('mysql'),
                ], DAY_IN_SECONDS);
                break;

            case 'auto':
            default:
                // Generate rule-based schema immediately
                $schema_data = self::generate_auto_schema($schema_type, $post);
                if (!empty($schema_data)) {
                    update_post_meta($post->ID, '_schema_data', $schema_data);
                    update_post_meta($post->ID, '_schema_type', $schema_type);
                    update_post_meta($post->ID, '_schema_generated_by', 'auto');
                    update_post_meta($post->ID, '_schema_valid', true);
                    update_post_meta($post->ID, '_schema_last_validated', current_time('mysql'));
                }
                break;
        }
    }

    /**
     * Get default schema type for a WordPress post type.
     *
     * @param string $post_type WordPress post type.
     * @return string Schema type.
     */
    private static function get_default_type_for_post_type($post_type) {
        $mapping = get_option('sentient_ai_schema_post_type_mapping', []);

        if (!empty($mapping[$post_type])) {
            return $mapping[$post_type];
        }

        // Fall back to the global default schema type
        $global_default = get_option('sentient_ai_schema_default_type');
        if (!empty($global_default)) {
            return $global_default;
        }

        // Last resort: hardcoded defaults
        $defaults = [
            'post'     => 'Article',
            'page'     => 'WebPage',
            'product'  => 'Product',
        ];

        return $defaults[$post_type] ?? 'Article';
    }

    /**
     * Generate auto (rule-based) schema for a post.
     *
     * @param string  $schema_type Schema.org type.
     * @param WP_Post $post        Post object.
     * @return array|null Schema data array or null on failure.
     */
    public static function generate_auto_schema($schema_type, $post) {
        $site_url = home_url('/');
        $post_url = get_permalink($post->ID);

        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => $schema_type,
            'url'      => $post_url,
        ];

        switch ($schema_type) {
            case 'Article':
            case 'BlogPosting':
            case 'NewsArticle':
            case 'TechArticle':
                $schema['headline'] = wp_trim_words($post->post_title, 20, '');
                $schema['datePublished'] = get_the_date('c', $post->ID);
                $schema['dateModified'] = get_the_modified_date('c', $post->ID);
                $schema['author'] = [
                    '@type' => 'Person',
                    'name'  => get_the_author_meta('display_name', $post->post_author),
                    'url'   => get_author_posts_url($post->post_author),
                ];
                $schema['publisher'] = [
                    '@type' => 'Organization',
                    'name'  => get_bloginfo('name'),
                    'url'   => $site_url,
                ];
                $content = wp_strip_all_tags($post->post_content);
                $schema['articleBody'] = wp_trim_words($content, 500, '');
                if (has_post_thumbnail($post->ID)) {
                    $schema['image'] = get_the_post_thumbnail_url($post->ID, 'full');
                }
                $excerpt = !empty($post->post_excerpt) ? $post->post_excerpt : wp_trim_words($content, 50, '');
                $schema['description'] = wp_strip_all_tags($excerpt);
                break;

            case 'FAQPage':
                // Build FAQ schema from content
                $faq_items = self::extract_faq_from_content($post->post_content);
                if (!empty($faq_items)) {
                    $main_entity = [];
                    foreach ($faq_items as $item) {
                        $main_entity[] = [
                            '@type'          => 'Question',
                            'name'           => $item['question'],
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => $item['answer'],
                            ],
                        ];
                    }
                    $schema['mainEntity'] = $main_entity;
                } else {
                    return null; // No FAQ content found
                }
                $schema['name'] = $post->post_title;
                break;

            case 'WebPage':
            case 'AboutPage':
            case 'ContactPage':
                $schema['name'] = $post->post_title;
                $content = wp_strip_all_tags($post->post_content);
                $schema['description'] = wp_trim_words($content, 50, '');
                $schema['datePublished'] = get_the_date('c', $post->ID);
                $schema['dateModified'] = get_the_modified_date('c', $post->ID);
                $schema['inLanguage'] = get_bloginfo('language');
                break;

            case 'BreadcrumbList':
                // Generate from WordPress menu hierarchy
                $breadcrumbs = self::generate_breadcrumb_data($post->ID);
                $schema['itemListElement'] = $breadcrumbs;
                break;

            default:
                $schema['name'] = $post->post_title;
                $content = wp_strip_all_tags($post->post_content);
                $schema['description'] = wp_trim_words($content, 50, '');
                break;
        }

        return $schema;
    }

    /**
     * Extract Q&A pairs from post content for FAQPage schema.
     *
     * @param string $content Post content.
     * @return array Array of ['question' => string, 'answer' => string].
     */
    private static function extract_faq_from_content($content) {
        $items = [];

        // Pattern 1: Look for FAQ blocks (h2/h3/h4 followed by paragraph)
        if (has_blocks($content)) {
            $blocks = parse_blocks($content);
            $pending_question = '';

            foreach ($blocks as $block) {
                if ($block['blockName'] === 'core/heading') {
                    $heading_content = wp_strip_all_tags($block['innerHTML']);
                    if (!empty($heading_content)) {
                        $pending_question = $heading_content;
                    }
                } elseif ($block['blockName'] === 'core/paragraph' && !empty($pending_question)) {
                    $answer = wp_strip_all_tags($block['innerHTML']);
                    if (!empty($answer)) {
                        $items[] = [
                            'question' => $pending_question,
                            'answer'   => $answer,
                        ];
                    }
                    $pending_question = '';
                }
            }
        }

        // Pattern 2: Regex fallback for classic content
        if (empty($items)) {
            $pattern = '/<h[2-4][^>]*>(.*?)<\/h[2-4]>\s*(?:<p[^>]*>(.*?)<\/p>)/is';
            if (preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $question = wp_strip_all_tags($match[1]);
                    $answer = wp_strip_all_tags($match[2]);
                    if (!empty($question) && !empty($answer)) {
                        $items[] = [
                            'question' => $question,
                            'answer'   => $answer,
                        ];
                    }
                }
            }
        }

        return $items;
    }

    /**
     * Generate breadcrumb data for BreadcrumbList schema.
     *
     * @param int $post_id Post ID.
     * @return array Breadcrumb items.
     */
    private static function generate_breadcrumb_data($post_id) {
        $items = [];
        $position = 1;

        // Home
        $items[] = [
            '@type'    => 'ListItem',
            'position' => $position++,
            'name'     => __('Home', 'sentient-ai'),
            'item'     => home_url('/'),
        ];

        // Parent pages
        $ancestors = get_post_ancestors($post_id);
        if (!empty($ancestors)) {
            $ancestors = array_reverse($ancestors);
            foreach ($ancestors as $ancestor_id) {
                $items[] = [
                    '@type'    => 'ListItem',
                    'position' => $position++,
                    'name'     => get_the_title($ancestor_id),
                    'item'     => get_permalink($ancestor_id),
                ];
            }
        }

        // Current page
        $items[] = [
            '@type'    => 'ListItem',
            'position' => $position,
            'name'     => get_the_title($post_id),
        ];

        return $items;
    }

    public static function add_schema_meta_box() {
        $screens = ['post', 'page'];
        if (post_type_exists('product')) {
            $screens[] = 'product';
        }
        foreach ($screens as $screen) {
            add_meta_box(
                'sentientai_schema_meta_box',
                __('Sentient AI Schema', 'sentient-ai'),
                [__CLASS__, 'render_schema_meta_box'],
                $screen,
                'side',
                'default'
            );
        }
    }

    public static function render_schema_meta_box($post) {
        wp_enqueue_script('jquery');

        $schema_type = get_post_meta($post->ID, '_schema_type', true);
        $schema_data = get_post_meta($post->ID, '_schema_data', true);
        $generated_by = get_post_meta($post->ID, '_schema_generated_by', true);
        $has_schema = !empty($schema_type) && !empty($schema_data);
        $nonce = wp_create_nonce('sentientai_schema_action');

        // If no schema yet, use the configured default type for this post type
        if (empty($schema_type)) {
            $schema_type = self::get_default_type_for_post_type($post->post_type);
        }

        $validation = null;
        if ($has_schema) {
            $validation = self::validate_schema($schema_data);
        }
        ?>
        <div id="sai-meta-box-wrap">
            <?php if ($has_schema): ?>
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;padding:10px 12px;background:<?php echo $validation && $validation['valid'] ? '#f0fdf4' : '#fef2f2'; ?>;border-radius:8px;border:1px solid <?php echo $validation && $validation['valid'] ? '#bbf7d0' : '#fecaca'; ?>;">
                    <?php if ($validation && $validation['valid']): ?>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="#166534"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                        <div>
                            <strong style="font-size:13px;color:#166534;"><?php echo esc_html($schema_type); ?></strong>
                            <div style="font-size:11px;color:#166534;"><?php esc_html_e('Valid schema active', 'sentient-ai'); ?></div>
                        </div>
                    <?php else: ?>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="#991b1b"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>
                        <div>
                            <strong style="font-size:13px;color:#991b1b;"><?php echo esc_html($schema_type); ?></strong>
                            <div style="font-size:11px;color:#991b1b;"><?php esc_html_e('Has validation issues', 'sentient-ai'); ?></div>
                        </div>
                    <?php endif; ?>
                </div>
                <div style="font-size:12px;color:#64748b;margin-bottom:10px;">
                    <?php
                    $by_labels = ['ai' => __('AI Generated', 'sentient-ai'), 'auto' => __('Auto Generated', 'sentient-ai'), 'manual' => __('Manual', 'sentient-ai')];
                    printf(
                        esc_html__('Type: %s | By: %s', 'sentient-ai'),
                        '<strong>' . esc_html($schema_type) . '</strong>',
                        esc_html($by_labels[$generated_by] ?? ucfirst($generated_by))
                    );
                    ?>
                </div>
            <?php else: ?>
                <div style="padding:10px 12px;background:#f8fafc;border-radius:8px;border:1px dashed #e2e8f0;margin-bottom:12px;text-align:center;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="#94a3b8" style="margin-bottom:4px;"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zm-1 2l5 5h-5V4zM6 20V4h5v7h7v9H6z"/></svg>
                    <div style="font-size:13px;color:#64748b;"><?php esc_html_e('No schema markup yet', 'sentient-ai'); ?></div>
                </div>
            <?php endif; ?>

            <div style="margin-bottom:10px;">
                <label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px;"><?php esc_html_e('Schema Type', 'sentient-ai'); ?></label>
                <select id="sai-meta-schema-type" style="width:100%;padding:6px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                    <?php foreach (self::$schema_types as $key => $label): ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($schema_type, $key); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($has_schema): ?>
            <!-- SERP Preview -->
            <div id="sai-serp-preview" style="margin-bottom:12px;border:1px solid #e2e8f0;border-radius:8px;padding:12px;background:#f8fafc;">
                <div style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;margin-bottom:8px;letter-spacing:0.5px;"><?php esc_html_e('SERP Preview', 'sentient-ai'); ?></div>
                <div id="serp-preview-content">
                    <?php
                    // Generate SERP preview from schema data
                    $decoded = json_decode($schema_data, true);
                    $title = $decoded['headline'] ?? $decoded['name'] ?? get_the_title($post->ID);
                    $description = $decoded['description'] ?? wp_trim_words(get_the_excerpt($post->ID), 25);
                    $url = get_permalink($post->ID);
                    $site_name = get_bloginfo('name');
                    ?>
                    <div style="font-family:Arial,sans-serif;max-width:100%;">
                        <div style="color:#1a0dab;font-size:18px;line-height:1.3;cursor:pointer;margin-bottom:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" id="serp-title"><?php echo esc_html($title); ?></div>
                        <div style="color:#006621;font-size:14px;margin-bottom:4px;" id="serp-url"><?php echo esc_html($url); ?></div>
                        <div style="color:#545454;font-size:14px;line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;" id="serp-description"><?php echo esc_html($description); ?></div>
                    </div>
                    <!-- Rich Result Preview -->
                    <div id="serp-rich-result" style="margin-top:8px;display:none;"></div>
                </div>
            </div>
            <?php endif; ?>

            <div style="display:flex;gap:6px;margin-bottom:10px;">
                <button type="button" id="sai-meta-generate-ai" class="button button-primary" style="flex:1;font-size:12px;">
                    <?php esc_html_e('AI Generate', 'sentient-ai'); ?>
                </button>
                <button type="button" id="sai-meta-generate-auto" class="button" style="flex:1;font-size:12px;">
                    <?php esc_html_e('Auto', 'sentient-ai'); ?>
                </button>
            </div>

            <?php if ($has_schema): ?>
                <div style="display:flex;gap:6px;margin-bottom:10px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=schema&schema_action=edit&post_id=' . $post->ID)); ?>" class="button" style="flex:1;font-size:12px;text-align:center;">
                        <?php esc_html_e('Edit Schema', 'sentient-ai'); ?>
                    </a>
                    <button type="button" id="sai-meta-delete" class="button" style="font-size:12px;color:#dc2626;border-color:#dc2626;">
                        <?php esc_html_e('Delete', 'sentient-ai'); ?>
                    </button>
                </div>
                <div style="display:flex;gap:6px;margin-bottom:10px;">
                    <button type="button" id="sai-meta-copy-schema" class="button" style="flex:1;font-size:12px;">
                        <?php esc_html_e('Copy JSON-LD', 'sentient-ai'); ?>
                    </button>
                    <a href="<?php echo esc_url('https://search.google.com/test/rich-results?url=' . rawurlencode(get_permalink($post->ID))); ?>" target="_blank" rel="noopener noreferrer" class="button" style="flex:1;font-size:12px;text-align:center;">
                        <?php esc_html_e('Rich Results Test', 'sentient-ai'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <!-- Validation Details -->
            <?php if ($has_schema && $validation): ?>
            <div id="sai-validation-details" style="margin-bottom:10px;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;">
                <div style="padding:8px 12px;background:#f8fafc;border-bottom:1px solid #e2e8f0;font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;">
                    <?php esc_html_e('Validation Details', 'sentient-ai'); ?>
                </div>
                <div style="padding:8px 12px;">
                    <div style="display:flex;justify-content:space-between;margin-bottom:6px;">
                        <span style="font-size:12px;color:#374151;"><?php esc_html_e('Completeness', 'sentient-ai'); ?></span>
                        <span style="font-size:12px;font-weight:600;color:<?php echo $validation['completeness'] >= 80 ? '#166534' : ($validation['completeness'] >= 50 ? '#92400e' : '#991b1b'); ?>;"><?php echo esc_html($validation['completeness']); ?>%</span>
                    </div>
                    <div style="background:#e2e8f0;border-radius:4px;height:6px;overflow:hidden;margin-bottom:8px;">
                        <div style="background:<?php echo $validation['completeness'] >= 80 ? '#166534' : ($validation['completeness'] >= 50 ? '#92400e' : '#991b1b'); ?>;height:100%;width:<?php echo esc_attr($validation['completeness']); ?>%;border-radius:4px;transition:width .3s;"></div>
                    </div>
                    <?php if (!empty($validation['errors'])): ?>
                        <div style="margin-bottom:6px;">
                            <?php foreach ($validation['errors'] as $error): ?>
                                <div style="font-size:11px;color:#991b1b;margin-bottom:2px;">❌ <?php echo esc_html($error); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($validation['warnings'])): ?>
                        <div>
                            <?php foreach (array_slice($validation['warnings'], 0, 3) as $warning): ?>
                                <div style="font-size:11px;color:#92400e;margin-bottom:2px;">⚠️ <?php echo esc_html($warning); ?></div>
                            <?php endforeach; ?>
                            <?php if (count($validation['warnings']) > 3): ?>
                                <div style="font-size:11px;color:#64748b;">+<?php echo esc_html(count($validation['warnings']) - 3); ?> more warnings</div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div id="sai-meta-status" style="font-size:12px;display:none;padding:8px 10px;border-radius:6px;margin-bottom:8px;"></div>

            <input type="hidden" id="sai-meta-post-id" value="<?php echo esc_attr($post->ID); ?>" />
            <input type="hidden" id="sai-meta-nonce" value="<?php echo esc_attr($nonce); ?>" />
        </div>

        <script>
        jQuery(function($) {
            var postId = $('#sai-meta-post-id').val();
            var nonce = $('#sai-meta-nonce').val();
            var schemaJson = <?php echo wp_json_encode($schema_data); ?>;

            function showStatus(msg, type) {
                var el = $('#sai-meta-status');
                el.text(msg).show().css({
                    background: type === 'success' ? '#f0fdf4' : (type === 'error' ? '#fef2f2' : '#f8fafc'),
                    color: type === 'success' ? '#166534' : (type === 'error' ? '#991b1b' : '#64748b'),
                    border: '1px solid ' + (type === 'success' ? '#bbf7d0' : (type === 'error' ? '#fecaca' : '#e2e8f0'))
                });
            }

            $('#sai-meta-generate-ai').on('click', function() {
                var type = $('#sai-meta-schema-type').val();
                showStatus('<?php echo esc_js(__('Generating with AI...', 'sentient-ai')); ?>', '');
                $.post(ajaxurl, {
                    action: 'sentientai_generate_schema',
                    post_id: postId,
                    schema_type: type,
                    mode: 'ai',
                    _wpnonce: nonce
                }, function(d) {
                    if (d.success) { location.reload(); }
                    else { showStatus(d.data || 'Failed', 'error'); }
                });
            });

            $('#sai-meta-generate-auto').on('click', function() {
                var type = $('#sai-meta-schema-type').val();
                showStatus('<?php echo esc_js(__('Generating...', 'sentient-ai')); ?>', '');
                $.post(ajaxurl, {
                    action: 'sentientai_generate_schema',
                    post_id: postId,
                    schema_type: type,
                    mode: 'auto',
                    _wpnonce: nonce
                }, function(d) {
                    if (d.success) { location.reload(); }
                    else { showStatus(d.data || 'Failed', 'error'); }
                });
            });

            $('#sai-meta-delete').on('click', function() {
                if (!confirm('<?php echo esc_js(__('Delete this schema?', 'sentient-ai')); ?>')) return;
                $.post(ajaxurl, {
                    action: 'sentientai_delete_schema',
                    post_id: postId,
                    _wpnonce: nonce
                }, function(d) {
                    if (d.success) { location.reload(); }
                    else { showStatus(d.data || 'Failed', 'error'); }
                });
            });

            $('#sai-meta-copy-schema').on('click', function() {
                if (!schemaJson) {
                    showStatus('<?php echo esc_js(__('No schema data to copy.', 'sentient-ai')); ?>', 'error');
                    return;
                }

                function copied() {
                    showStatus('<?php echo esc_js(__('JSON-LD copied to clipboard.', 'sentient-ai')); ?>', 'success');
                }

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(schemaJson).then(copied).catch(function() {
                        var temp = $('<textarea>').val(schemaJson).appendTo('body');
                        temp[0].select();
                        document.execCommand('copy');
                        temp.remove();
                        copied();
                    });
                } else {
                    var temp = $('<textarea>').val(schemaJson).appendTo('body');
                    temp[0].select();
                    document.execCommand('copy');
                    temp.remove();
                    copied();
                }
            });

            // SERP Preview: Live update from post title and excerpt
            // Supports block editor (iframed in WP 7.1+) and classic editor
            function getEditorTitle() {
                try {
                    if (typeof wp !== 'undefined' && wp.data && wp.data.select('core/editor')) {
                        var editorTitle = wp.data.select('core/editor').getEditedPostAttribute('title');
                        if (editorTitle) return editorTitle;
                    }
                } catch (e) {}
                return $('#title').val() || '<?php echo esc_js(get_the_title($post->ID)); ?>';
            }
            function getEditorExcerpt() {
                try {
                    if (typeof wp !== 'undefined' && wp.data && wp.data.select('core/editor')) {
                        var editorExcerpt = wp.data.select('core/editor').getEditedPostAttribute('excerpt');
                        if (editorExcerpt !== undefined) return editorExcerpt;
                    }
                } catch (e) {}
                return $('#excerpt').val() || '';
            }
            function updateSerpPreview() {
                var title = getEditorTitle();
                var excerpt = getEditorExcerpt();
                var description = excerpt.length > 155 ? excerpt.substring(0, 155) + '...' : excerpt;

                $('#serp-title').text(title);
                $('#serp-description').text(description);
            }

            // Block editor (WP 7.1+): subscribe to title/excerpt changes via data store
            if (typeof wp !== 'undefined' && wp.data && wp.data.subscribe) {
                var lastTitle = '';
                var lastExcerpt = '';
                wp.data.subscribe(function() {
                    try {
                        var editor = wp.data.select('core/editor');
                        if (!editor) return;
                        var t = editor.getEditedPostAttribute('title') || '';
                        var e = editor.getEditedPostAttribute('excerpt') || '';
                        if (t !== lastTitle || e !== lastExcerpt) {
                            lastTitle = t;
                            lastExcerpt = e;
                            updateSerpPreview();
                        }
                    } catch (err) {}
                });
            }

            // Classic editor fallback: listen to #title and #excerpt inputs
            $('#title').on('input', updateSerpPreview);
            $('#excerpt').on('input', updateSerpPreview);

            // Rich result preview based on schema type
            function updateRichResultPreview() {
                var schemaType = '<?php echo esc_js($schema_type); ?>';
                var richResult = $('#serp-rich-result');
                richResult.hide();

                <?php if ($has_schema && $decoded): ?>
                <?php if ($schema_type === 'FAQPage' && !empty($decoded['mainEntity'])): ?>
                    // FAQ rich result preview
                    var faqs = <?php echo wp_json_encode(array_slice($decoded['mainEntity'], 0, 2)); ?>;
                    var faqHtml = '<div style="border:1px solid #dadce0;border-radius:8px;padding:12px;background:#fff;">';
                    faqHtml += '<div style="font-size:14px;font-weight:600;color:#1a0dab;margin-bottom:8px;">Frequently asked questions</div>';
                    faqs.forEach(function(faq) {
                        var question = faq.name || '';
                        faqHtml += '<div style="border-top:1px solid #ebebeb;padding:8px 0;">';
                        faqHtml += '<div style="font-size:14px;color:#1a0dab;">' + question + '</div>';
                        faqHtml += '</div>';
                    });
                    faqHtml += '</div>';
                    richResult.html(faqHtml).show();
                <?php elseif ($schema_type === 'Product' && !empty($decoded['offers'])): ?>
                    // Product rich result preview
                    var productHtml = '<div style="border:1px solid #dadce0;border-radius:8px;padding:12px;background:#fff;display:flex;gap:12px;">';
                    productHtml += '<div style="flex-shrink:0;width:120px;background:#f1f3f4;border-radius:4px;display:flex;align-items:center;justify-content:center;color:#9aa0a6;">Product Image</div>';
                    productHtml += '<div style="flex:1;">';
                    productHtml += '<div style="font-size:14px;font-weight:600;color:#1a0dab;margin-bottom:4px;">' + ($(decoded.name) || '<?php echo esc_js($decoded['name'] ?? ''); ?>') + '</div>';
                    productHtml += '<div style="color:#006621;font-size:14px;margin-bottom:4px;">' + ($(decoded.offers.priceCurrency) || 'USD') + ' ' + ($(decoded.offers.price) || '') + '</div>';
                    productHtml += '<div style="color:#70757a;font-size:12px;">⭐ ' + ($(decoded.aggregateRating ? decoded.aggregateRating.ratingValue : '4.5') + '/5') + '</div>';
                    productHtml += '</div></div>';
                    richResult.html(productHtml).show();
                <?php elseif ($schema_type === 'HowTo' && !empty($decoded['step'])): ?>
                    // HowTo rich result preview
                    var steps = <?php echo wp_json_encode(array_slice($decoded['step'], 0, 3)); ?>;
                    var howtoHtml = '<div style="border:1px solid #dadce0;border-radius:8px;padding:12px;background:#fff;">';
                    howtoHtml += '<div style="font-size:14px;font-weight:600;color:#1a0dab;margin-bottom:8px;">' + '<?php echo esc_js($decoded['name'] ?? 'How to'); ?>' + '</div>';
                    steps.forEach(function(step, i) {
                        var stepName = step.name || 'Step ' + (i + 1);
                        howtoHtml += '<div style="display:flex;gap:8px;padding:6px 0;border-top:1px solid #ebebeb;">';
                        howtoHtml += '<div style="flex-shrink:0;width:24px;height:24px;background:#1a73e8;color:#fff;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:600;">' + (i + 1) + '</div>';
                        howtoHtml += '<div style="font-size:14px;color:#3c4043;">' + stepName + '</div>';
                        howtoHtml += '</div>';
                    });
                    howtoHtml += '</div>';
                    richResult.html(howtoHtml).show();
                <?php elseif ($schema_type === 'Article' || $schema_type === 'NewsArticle' || $schema_type === 'BlogPosting'): ?>
                    // Article rich result preview
                    var articleHtml = '<div style="border:1px solid #dadce0;border-radius:8px;padding:12px;background:#fff;display:flex;gap:12px;">';
                    articleHtml += '<div style="flex:1;">';
                    articleHtml += '<div style="font-size:14px;font-weight:600;color:#1a0dab;margin-bottom:4px;">' + '<?php echo esc_js($decoded['headline'] ?? get_the_title($post->ID)); ?>' + '</div>';
                    articleHtml += '<div style="color:#4d5156;font-size:14px;margin-bottom:4px;">' + '<?php echo esc_js(wp_trim_words($decoded['description'] ?? get_the_excerpt($post->ID), 20)); ?>' + '</div>';
                    articleHtml += '<div style="color:#70757a;font-size:12px;">' + '<?php echo esc_js(get_bloginfo('name')); ?>' + ' · ' + '<?php echo esc_js($decoded['datePublished'] ?? date('Y-m-d')); ?>' + '</div>';
                    articleHtml += '</div>';
                    articleHtml += '<div style="flex-shrink:0;width:120px;background:#f1f3f4;border-radius:4px;display:flex;align-items:center;justify-content:center;color:#9aa0a6;">Image</div>';
                    articleHtml += '</div>';
                    richResult.html(articleHtml).show();
                <?php endif; ?>
                <?php endif; ?>
            }

            updateRichResultPreview();
        });
        </script>
        <?php
    }

    public static function save_schema_meta_box($post_id, $post) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;
        if (!isset($_POST['sentientai_schema_meta_box_nonce'])) return;
    }

    public static function output_schema_jsonld() {
        if (!is_singular()) return;
        if (!get_option('sentient_ai_schema_auto_output', true)) return;

        $post_id = get_the_ID();
        $schema_data = get_post_meta($post_id, '_schema_data', true);
        if (empty($schema_data)) return;

        $decoded = json_decode($schema_data);
        if (json_last_error() !== JSON_ERROR_NONE) return;

        // Build @graph with connected schemas
        $graph = self::build_schema_graph($post_id, $decoded);
        
        echo '<script type="application/ld+json">' . "\n";
        echo wp_json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        echo "\n" . '</script>' . "\n";
    }

    /**
     * Build a connected @graph of schemas for the current page.
     * Links Organization, WebSite, and content schemas via @id references.
     *
     * @param int   $post_id     Post ID.
     * @param mixed $post_schema The post's schema data (object or array).
     * @return array The @graph array ready for JSON-LD output.
     */
    public static function build_schema_graph($post_id, $post_schema = null) {
        $graph = [];
        $site_url = home_url('/');
        $post_url = get_permalink($post_id);

        // 1. Organization schema (site-level)
        $org_schema = self::get_organization_schema();
        if ($org_schema) {
            $graph[] = $org_schema;
        }

        // 2. WebSite schema (with SearchAction)
        $website_schema = self::get_website_schema($org_schema);
        if ($website_schema) {
            $graph[] = $website_schema;
        }

        // 3. Post's content schema
        if ($post_schema) {
            $content_schema = is_object($post_schema) ? (array) $post_schema : $post_schema;
            
            // Add @id to content schema if missing
            if (empty($content_schema['@id'])) {
                $content_schema['@id'] = $post_url . '#schema';
            }
            
            // Link to publisher (Organization) if not already set
            if (empty($content_schema['publisher']) && $org_schema) {
                $content_schema['publisher'] = ['@id' => $org_schema['@id']];
            }
            
            // Link to mainEntityOfPage if not already set
            if (empty($content_schema['mainEntityOfPage'])) {
                $content_schema['mainEntityOfPage'] = $post_url;
            }

            $graph[] = $content_schema;
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    /**
     * Get the Organization schema for the site.
     * Uses admin settings or generates defaults from site data.
     *
     * @return array|false Organization schema array, or false if not configured.
     */
    public static function get_organization_schema() {
        $org_name = get_option('sentient_ai_org_name', get_bloginfo('name'));
        $org_logo = get_option('sentient_ai_org_logo', '');
        $org_url = get_option('sentient_ai_org_url', home_url('/'));
        $org_type = get_option('sentient_ai_org_type', 'Organization');
        $org_social = get_option('sentient_ai_org_social', []);

        if (empty($org_name)) return false;

        $schema = [
            '@type' => $org_type,
            '@id' => $org_url . '#organization',
            'name' => $org_name,
            'url' => $org_url,
        ];

        if (!empty($org_logo)) {
            $schema['logo'] = [
                '@type' => 'ImageObject',
                'url' => $org_logo,
            ];
        }

        if (!empty($org_social) && is_array($org_social)) {
            $schema['sameAs'] = array_values(array_filter($org_social));
        }

        return $schema;
    }

    /**
     * Get the WebSite schema with SearchAction.
     *
     * @param array|false $org_schema The Organization schema (for publisher reference).
     * @return array WebSite schema array.
     */
    public static function get_website_schema($org_schema = false) {
        $schema = [
            '@type' => 'WebSite',
            '@id' => home_url('/#website'),
            'url' => home_url('/'),
            'name' => get_bloginfo('name'),
            'description' => get_bloginfo('description'),
        ];

        // Add publisher reference
        if ($org_schema && !empty($org_schema['@id'])) {
            $schema['publisher'] = ['@id' => $org_schema['@id']];
        }

        // Add SearchAction for sitelinks search box
        if (get_option('sentient_ai_website_search_action', true)) {
            $search_url = home_url('/?s={search_term_string}');
            $schema['potentialAction'] = [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $search_url,
                ],
                'query-input' => 'required name=search_term_string',
            ];
        }

        return $schema;
    }

    /**
     * Output the site-wide graph schema (Organization + WebSite) on all pages.
     * This runs on wp_head for non-singular pages or when no post schema exists.
     */
    public static function output_site_graph() {
        if (!get_option('sentient_ai_schema_auto_output', true)) return;
        if (is_singular()) return; // Singular pages get their content schema via output_schema_jsonld()

        $graph = [];
        $org_schema = self::get_organization_schema();
        if ($org_schema) {
            $graph[] = $org_schema;
        }

        $website_schema = self::get_website_schema($org_schema);
        if ($website_schema) {
            $graph[] = $website_schema;
        }

        if (!empty($graph)) {
            echo '<script type="application/ld+json">' . "\n";
            echo wp_json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            echo "\n" . '</script>' . "\n";
        }
    }

    public static function generate_schema($post_id, $schema_type = '', $mode = 'ai') {
        $post = get_post($post_id);
        if (!$post) return ['success' => false, 'message' => __('Post not found.', 'sentient-ai')];

        if (empty($schema_type)) {
            // Try content-based detection first, then fall back to configured default
            $schema_type = self::detect_schema_type($post);
            if ($schema_type === 'Article') {
                $schema_type = self::get_default_type_for_post_type($post->post_type);
            }
        }

        if (!isset(self::$schema_types[$schema_type])) {
            return ['success' => false, 'message' => sprintf(__('Invalid schema type: %s', 'sentient-ai'), $schema_type)];
        }

        $result = false;
        switch ($mode) {
            case 'ai':
                $result = self::ai_generate($post_id, $schema_type);
                break;
            case 'auto':
                $result = self::auto_generate($post_id, $schema_type);
                break;
            case 'manual':
                $result = self::auto_generate($post_id, $schema_type);
                break;
        }

        if ($result && isset($result['schema'])) {
            update_post_meta($post_id, '_schema_type', $schema_type);
            update_post_meta($post_id, '_schema_data', wp_json_encode($result['schema']));
            update_post_meta($post_id, '_schema_generated_by', $mode);
            if (isset($result['provider'])) {
                update_post_meta($post_id, '_schema_provider', $result['provider']);
            }
            return [
                'success' => true,
                'message' => sprintf(__('Schema "%s" generated successfully.', 'sentient-ai'), $schema_type),
                'schema'  => $result['schema'],
                'type'    => $schema_type,
            ];
        }

        return ['success' => false, 'message' => __('Schema generation failed. Check your AI provider settings.', 'sentient-ai')];
    }

    private static function ai_generate($post_id, $schema_type) {
        $post = get_post($post_id);
        $provider = get_option('sentient_ai_schema_provider', get_option('sentient_ai_provider', 'openai'));

        $prompt = "Analyze the following WordPress post content and generate a valid JSON-LD schema.org markup for type \"{$schema_type}\".\n\n";
        $prompt .= "Requirements:\n";
        $prompt .= "- Output ONLY valid JSON-LD, no markdown or code fences\n";
        $prompt .= "- Include all required properties for the schema type\n";
        $prompt .= "- Include recommended properties where available\n";
        $prompt .= "- Use the post title, content, author, dates, and site info\n";
        $prompt .= "- Follow schema.org specifications exactly\n";
        $prompt .= "- Do NOT include @context in the output, it will be added automatically\n\n";
        $prompt .= "Post Title: " . $post->post_title . "\n";
        $prompt .= "Post Content: " . wp_strip_all_tags(wp_trim_words($post->post_content, 500)) . "\n";
        $prompt .= "Author: " . get_the_author_meta('display_name', $post->post_author) . "\n";
        $prompt .= "Published: " . get_the_date('c', $post_id) . "\n";
        $prompt .= "Modified: " . get_the_modified_date('c', $post_id) . "\n";
        $prompt .= "Site Name: " . get_bloginfo('name') . "\n";
        $prompt .= "Site URL: " . home_url() . "\n";

        $response = self::call_ai_provider($prompt, $provider);
        if (is_wp_error($response)) {
            return false;
        }

        $schema = self::parse_json_response($response);
        if (!$schema) return false;

        $schema['@context'] = 'https://schema.org';
        if (!isset($schema['@type'])) {
            $schema['@type'] = $schema_type;
        }

        return ['schema' => $schema, 'provider' => $provider];
    }

    private static function auto_generate($post_id, $schema_type) {
        $post = get_post($post_id);
        $schema = ['@context' => 'https://schema.org', '@type' => $schema_type];

        switch ($schema_type) {
            case 'Article':
            case 'NewsArticle':
            case 'BlogPosting':
            case 'TechArticle':
                $schema['headline'] = $post->post_title;
                $schema['author'] = ['@type' => 'Person', 'name' => get_the_author_meta('display_name', $post->post_author)];
                $schema['datePublished'] = get_the_date('c', $post_id);
                $schema['dateModified'] = get_the_modified_date('c', $post_id);
                $schema['publisher'] = [
                    '@type' => 'Organization',
                    'name'  => get_bloginfo('name'),
                    'logo'  => ['@type' => 'ImageObject', 'url' => get_site_icon_url()],
                ];
                $schema['description'] = wp_trim_words(wp_strip_all_tags($post->post_content), 30);
                if (has_post_thumbnail($post_id)) {
                    $schema['image'] = get_the_post_thumbnail_url($post_id, 'full');
                }
                break;

            case 'FAQPage':
                $faq_items = self::extract_faq_from_content($post->post_content);
                if (!empty($faq_items)) {
                    $schema['name'] = $post->post_title . ' - FAQ';
                    $schema['mainEntity'] = [];
                    foreach ($faq_items as $item) {
                        $schema['mainEntity'][] = [
                            '@type'          => 'Question',
                            'name'           => $item['question'],
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => $item['answer'],
                            ],
                        ];
                    }
                } else {
                    // No FAQ content found — fall back to Article
                    $schema_type = 'Article';
                    $schema['@type'] = 'Article';
                    $schema['headline'] = $post->post_title;
                    $schema['author'] = ['@type' => 'Person', 'name' => get_the_author_meta('display_name', $post->post_author)];
                    $schema['datePublished'] = get_the_date('c', $post_id);
                    $schema['dateModified'] = get_the_modified_date('c', $post_id);
                    $schema['publisher'] = [
                        '@type' => 'Organization',
                        'name'  => get_bloginfo('name'),
                        'logo'  => ['@type' => 'ImageObject', 'url' => get_site_icon_url()],
                    ];
                    $schema['description'] = wp_trim_words(wp_strip_all_tags($post->post_content), 30);
                }
                break;

            case 'HowTo':
                $schema['name'] = $post->post_title;
                $schema['description'] = wp_trim_words(wp_strip_all_tags($post->post_content), 30);
                $schema['step'] = [];
                preg_match_all('/<h[23][^>]*>(.+?)<\/h[23]>/is', $post->post_content, $matches);
                if (!empty($matches[1])) {
                    foreach ($matches[1] as $i => $step_title) {
                        $schema['step'][] = [
                            '@type' => 'HowToStep',
                            'name'  => wp_strip_all_tags($step_title),
                            'text'  => wp_strip_all_tags($step_title),
                            'position' => $i + 1,
                        ];
                    }
                }
                if (empty($schema['step'])) {
                    $schema['step'][] = [
                        '@type' => 'HowToStep',
                        'name'  => __('Step 1', 'sentient-ai'),
                        'text'  => __('Add your steps here', 'sentient-ai'),
                        'position' => 1,
                    ];
                }
                break;

            case 'Product':
                $schema['name'] = $post->post_title;
                $schema['description'] = wp_trim_words(wp_strip_all_tags($post->post_content), 30);
                if (has_post_thumbnail($post_id)) {
                    $schema['image'] = get_the_post_thumbnail_url($post_id, 'full');
                }
                $schema['brand'] = ['@type' => 'Brand', 'name' => get_bloginfo('name')];
                break;

            case 'LocalBusiness':
                $schema['name'] = get_bloginfo('name');
                $schema['url'] = home_url();
                $schema['address'] = [
                    '@type'           => 'PostalAddress',
                    'addressCountry'  => 'US',
                ];
                break;

            case 'Event':
                $schema['name'] = $post->post_title;
                $schema['description'] = wp_trim_words(wp_strip_all_tags($post->post_content), 30);
                $schema['startDate'] = get_the_date('c', $post_id);
                $schema['location'] = [
                    '@type' => 'Place',
                    'name'  => get_bloginfo('name'),
                    'url'   => home_url(),
                ];
                break;

            case 'Organization':
                $schema['name'] = get_bloginfo('name');
                $schema['url'] = home_url();
                if (get_site_icon_url()) {
                    $schema['logo'] = get_site_icon_url();
                }
                break;

            case 'Person':
                $schema['name'] = get_the_author_meta('display_name', $post->post_author);
                $schema['url'] = get_author_posts_url($post->post_author);
                break;

            case 'VideoObject':
                $schema['name'] = $post->post_title;
                $schema['description'] = wp_trim_words(wp_strip_all_tags($post->post_content), 30);
                $schema['uploadDate'] = get_the_date('c', $post_id);
                if (has_post_thumbnail($post_id)) {
                    $schema['thumbnailUrl'] = get_the_post_thumbnail_url($post_id, 'full');
                }
                break;

            case 'BreadcrumbList':
                $schema['itemListElement'] = self::get_breadcrumb_items($post_id);
                break;

            case 'WebPage':
            case 'AboutPage':
            case 'ContactPage':
                $schema['name'] = $post->post_title;
                $schema['description'] = wp_trim_words(wp_strip_all_tags($post->post_content), 30);
                $schema['url'] = get_permalink($post_id);
                break;

            default:
                $schema['name'] = $post->post_title;
                $schema['description'] = wp_trim_words(wp_strip_all_tags($post->post_content), 30);
                break;
        }

        return ['schema' => $schema];
    }

    private static function get_breadcrumb_items($post_id) {
        $items = [];
        $position = 1;

        $items[] = [
            '@type'    => 'ListItem',
            'position' => $position++,
            'name'     => __('Home', 'sentient-ai'),
            'item'     => home_url(),
        ];

        if (is_singular('post')) {
            $categories = get_the_category($post_id);
            if (!empty($categories)) {
                $items[] = [
                    '@type'    => 'ListItem',
                    'position' => $position++,
                    'name'     => $categories[0]->name,
                    'item'     => get_category_link($categories[0]->term_id),
                ];
            }
        }

        $items[] = [
            '@type'    => 'ListItem',
            'position' => $position,
            'name'     => get_the_title($post_id),
        ];

        return $items;
    }

    public static function validate_schema($schema_data) {
        $decoded = is_string($schema_data) ? json_decode($schema_data, true) : $schema_data;
        if (!$decoded) {
            return [
                'valid' => false,
                'status' => 'error',
                'errors' => ['Invalid JSON-LD'],
                'warnings' => [],
                'properties' => [],
                'completeness' => 0,
            ];
        }

        $errors = [];
        $warnings = [];
        $properties = [];
        $total_checks = 0;
        $passed_checks = 0;

        // Check @context
        $total_checks++;
        if (empty($decoded['@context'])) {
            $errors[] = 'Missing @context property';
            $properties['@context'] = ['status' => 'error', 'message' => 'Missing @context property', 'level' => 'required'];
        } else {
            $passed_checks++;
            $properties['@context'] = ['status' => 'valid', 'message' => 'Present', 'level' => 'required'];
        }

        // Check @type
        $total_checks++;
        if (empty($decoded['@type'])) {
            $errors[] = 'Missing @type property';
            $properties['@type'] = ['status' => 'error', 'message' => 'Missing @type property', 'level' => 'required'];
        } else {
            $passed_checks++;
            $properties['@type'] = ['status' => 'valid', 'message' => $decoded['@type'], 'level' => 'required'];
        }

        $schema_type = $decoded['@type'] ?? '';

        // Check required properties
        if (isset(self::$required_properties[$schema_type])) {
            foreach (self::$required_properties[$schema_type] as $prop) {
                $total_checks++;
                if (empty($decoded[$prop])) {
                    $errors[] = sprintf('Missing required property: %s', $prop);
                    $properties[$prop] = ['status' => 'error', 'message' => 'Required property missing', 'level' => 'required'];
                } else {
                    $passed_checks++;
                    $properties[$prop] = ['status' => 'valid', 'message' => 'Present', 'level' => 'required'];
                }
            }
        }

        // Check recommended properties
        if (isset(self::$recommended_properties[$schema_type])) {
            foreach (self::$recommended_properties[$schema_type] as $prop) {
                $total_checks++;
                if (empty($decoded[$prop])) {
                    $warnings[] = sprintf('Missing recommended property: %s', $prop);
                    $properties[$prop] = ['status' => 'warning', 'message' => 'Recommended property missing', 'level' => 'recommended'];
                } else {
                    $passed_checks++;
                    $properties[$prop] = ['status' => 'valid', 'message' => 'Present', 'level' => 'recommended'];
                }
            }
        }

        // Calculate completeness percentage
        $completeness = $total_checks > 0 ? intval(($passed_checks / $total_checks) * 100) : 0;

        // Determine overall status
        $status = 'valid';
        if (!empty($errors)) {
            $status = 'error';
        } elseif (!empty($warnings)) {
            $status = 'warning';
        }

        return [
            'valid'        => empty($errors),
            'status'       => $status,
            'errors'       => $errors,
            'warnings'     => $warnings,
            'properties'   => $properties,
            'completeness' => $completeness,
            'schema_type'  => $schema_type,
        ];
    }

    public static function save_schema($post_id, $schema_type, $schema_data) {
        update_post_meta($post_id, '_schema_type', $schema_type);
        update_post_meta($post_id, '_schema_data', is_string($schema_data) ? $schema_data : wp_json_encode($schema_data));
        update_post_meta($post_id, '_schema_generated_by', 'manual');
        return true;
    }

    public static function delete_schema($post_id) {
        delete_post_meta($post_id, '_schema_type');
        delete_post_meta($post_id, '_schema_data');
        delete_post_meta($post_id, '_schema_generated_by');
        delete_post_meta($post_id, '_schema_provider');
        return true;
    }

    public static function get_schema_status() {
        global $wpdb;

        $total_posts = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish'");
        $with_schema = $wpdb->get_var(
            "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id WHERE pm.meta_key = '_schema_type' AND p.post_type = 'post' AND p.post_status = 'publish'"
        );
        $without_schema = $total_posts - $with_schema;

        $by_type = $wpdb->get_results(
            "SELECT pm.meta_value AS schema_type, COUNT(DISTINCT p.ID) AS count FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id WHERE pm.meta_key = '_schema_type' AND p.post_type = 'post' AND p.post_status = 'publish' GROUP BY pm.meta_value ORDER BY count DESC",
            OBJECT_K
        );

        // Three-tier classification: valid, warning, none
        $valid_count = 0;
        $warning_count = 0;
        $none_count = (int) $without_schema;

        // Sample validation for posts with schema (check first 100 for performance)
        $schema_posts = $wpdb->get_col(
            "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id 
             WHERE pm.meta_key = '_schema_data' AND p.post_type = 'post' AND p.post_status = 'publish' 
             LIMIT 100"
        );

        foreach ($schema_posts as $post_id) {
            $schema_data = get_post_meta($post_id, '_schema_data', true);
            if (empty($schema_data)) {
                $none_count++;
                continue;
            }

            $validation = self::validate_schema($schema_data);
            if ($validation['status'] === 'error') {
                $warning_count++; // Invalid schemas are counted as warnings
            } else {
                $valid_count++;
            }
        }

        return [
            'total'          => (int) $total_posts,
            'with_schema'    => (int) $with_schema,
            'without_schema' => (int) $without_schema,
            'by_type'        => $by_type,
            'valid'          => $valid_count,
            'warning'        => $warning_count,
            'none'           => $none_count,
        ];
    }

    public static function get_posts_with_schema($args = []) {
        global $wpdb;

        $defaults = [
            'per_page' => 20,
            'paged'    => 1,
            'search'   => '',
            'type'     => '',
        ];
        $args = wp_parse_args($args, $defaults);

        $where = "WHERE p.post_type = 'post' AND p.post_status = 'publish'";
        $prepare_args = [];

        if (!empty($args['search'])) {
            $where .= " AND p.post_title LIKE %s";
            $prepare_args[] = '%' . $wpdb->esc_like($args['search']) . '%';
        }

        if (!empty($args['type'])) {
            $where .= " AND pm_type.meta_value = %s";
            $prepare_args[] = $args['type'];
        }

        $offset = ($args['paged'] - 1) * $args['per_page'];

        $count_query = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_schema_type' {$where}";
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where contains only %s placeholders matched by $prepare_args
        $total = $wpdb->get_var(call_user_func_array([$wpdb, 'prepare'], array_merge([$count_query], $prepare_args)));

        $query = "SELECT p.ID, p.post_title, pm_type.meta_value AS schema_type, pm_gen.meta_value AS generated_by, pm_data.meta_value AS schema_data
                  FROM {$wpdb->posts} p
                  INNER JOIN {$wpdb->postmeta} pm_type ON p.ID = pm_type.post_id AND pm_type.meta_key = '_schema_type'
                  LEFT JOIN {$wpdb->postmeta} pm_gen ON p.ID = pm_gen.post_id AND pm_gen.meta_key = '_schema_generated_by'
                  LEFT JOIN {$wpdb->postmeta} pm_data ON p.ID = pm_data.post_id AND pm_data.meta_key = '_schema_data'
                  {$where}
                  ORDER BY p.post_date DESC LIMIT %d OFFSET %d";

        $prepare_args[] = $args['per_page'];
        $prepare_args[] = $offset;

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where contains only %s placeholders matched by $prepare_args
        $posts = $wpdb->get_results(call_user_func_array([$wpdb, 'prepare'], array_merge([$query], $prepare_args)));
        $posts = array_values(array_filter($posts, fn($p) => !empty($p->schema_type)));

        return [
            'posts'      => $posts ?: [],
            'total'      => (int) $total,
            'total_pages' => ceil((int) $total / $args['per_page']),
        ];
    }

    public static function get_posts_without_schema($args = []) {
        global $wpdb;

        $defaults = [
            'per_page' => 20,
            'paged'    => 1,
            'search'   => '',
        ];
        $args = wp_parse_args($args, $defaults);

        $where = "WHERE p.post_type = 'post' AND p.post_status = 'publish' AND p.ID NOT IN (SELECT pm.post_id FROM {$wpdb->postmeta} pm WHERE pm.meta_key = '_schema_type')";
        $prepare_args = [];

        if (!empty($args['search'])) {
            $where .= " AND p.post_title LIKE %s";
            $prepare_args[] = '%' . $wpdb->esc_like($args['search']) . '%';
        }

        $offset = ($args['paged'] - 1) * $args['per_page'];

        $count_query = "SELECT COUNT(*) FROM {$wpdb->posts} p {$where}";
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where contains only %s placeholders matched by $prepare_args
        $total = $wpdb->get_var(call_user_func_array([$wpdb, 'prepare'], array_merge([$count_query], $prepare_args)));

        $query = "SELECT p.ID, p.post_title, p.post_date FROM {$wpdb->posts} p {$where} ORDER BY p.post_date DESC LIMIT %d OFFSET %d";
        $prepare_args[] = $args['per_page'];
        $prepare_args[] = $offset;

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where contains only %s placeholders matched by $prepare_args
        $posts = $wpdb->get_results(call_user_func_array([$wpdb, 'prepare'], array_merge([$query], $prepare_args)));

        return [
            'posts'      => $posts ?: [],
            'total'      => (int) $total,
            'total_pages' => ceil((int) $total / $args['per_page']),
        ];
    }

    public static function bulk_generate($post_ids, $schema_type = '', $mode = 'auto') {
        $results = ['success' => 0, 'failed' => 0, 'errors' => []];

        foreach ($post_ids as $post_id) {
            $result = self::generate_schema($post_id, $schema_type, $mode);
            if ($result['success']) {
                $results['success']++;
            } else {
                $results['failed']++;
                $results['errors'][] = ['post_id' => $post_id, 'message' => $result['message']];
            }
        }

        return $results;
    }

    public static function detect_schema_type($post) {
        $content = strtolower($post->post_content);
        $post_type = $post->post_type;

        if (post_type_exists('product') && $post_type === 'product') {
            return 'Product';
        }

        if (preg_match('/<h[23][^>]*>.*(?:FAQ|Frequently Asked|Common Questions).*<\/h[23]>/i', $post->post_content)) {
            return 'FAQPage';
        }

        if (preg_match('/<h[23][^>]*>.*(?:Step \d|How to|Instructions).*<\/h[23]>/i', $post->post_content)) {
            return 'HowTo';
        }

        if (preg_match('/<h[23][^>]*>.*(?:Event|Conference|Meetup|Workshop).*<\/h[23]>/i', $post->post_content)) {
            return 'Event';
        }

        return 'Article';
    }

    private static function call_ai_provider($prompt, $provider) {
        $api_key = self::get_api_key($provider);
        if (!$api_key) {
            return new \WP_Error('no_api_key', __('No API key configured for the selected provider.', 'sentient-ai'));
        }

        switch ($provider) {
            case 'openai':
                return self::call_openai($prompt, $api_key);
            case 'claude':
                return self::call_claude($prompt, $api_key);
            case 'gemini':
                return self::call_gemini($prompt, $api_key);
            default:
                return new \WP_Error('invalid_provider', __('Invalid AI provider.', 'sentient-ai'));
        }
    }

    private static function call_openai($prompt, $api_key) {
        $model = get_option('sentient_ai_openai_model', 'gpt-4o-mini');
        $response = wp_remote_post('https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body' => wp_json_encode([
                'model'    => $model,
                'messages' => [
                    ['role' => 'system', 'content' => 'You are a schema.org JSON-LD expert. Output only valid JSON-LD markup.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'temperature'     => 0.3,
                'max_tokens'      => 2000,
                'response_format' => ['type' => 'json_object'],
            ]),
            'timeout' => 60,
        ]);

        if (is_wp_error($response)) return $response;

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['choices'][0]['message']['content'])) {
            return new \WP_Error('empty_response', __('Empty response from OpenAI.', 'sentient-ai'));
        }

        return $body['choices'][0]['message']['content'];
    }

    private static function call_claude($prompt, $api_key) {
        $model = get_option('sentient_ai_claude_model', 'claude-3-5-sonnet-20241022');
        $response = wp_remote_post('https://api.anthropic.com/v1/messages', [
            'headers' => [
                'x-api-key'         => $api_key,
                'anthropic-version' => '2023-06-01',
                'Content-Type'      => 'application/json',
            ],
            'body' => wp_json_encode([
                'model'      => $model,
                'max_tokens' => 2000,
                'system'     => 'You are a schema.org JSON-LD expert. Output only valid JSON-LD markup.',
                'messages'   => [
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]),
            'timeout' => 60,
        ]);

        if (is_wp_error($response)) return $response;

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['content'][0]['text'])) {
            return new \WP_Error('empty_response', __('Empty response from Claude.', 'sentient-ai'));
        }

        return $body['content'][0]['text'];
    }

    private static function call_gemini($prompt, $api_key) {
        $model = get_option('sentient_ai_gemini_model', 'gemini-2.0-flash');
        $response = wp_remote_post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}", [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => wp_json_encode([
                'contents' => [
                    ['parts' => [['text' => "You are a schema.org JSON-LD expert. Output only valid JSON-LD markup.\n\n" . $prompt]]],
                ],
                'generationConfig' => [
                    'temperature'     => 0.3,
                    'maxOutputTokens' => 2000,
                ],
            ]),
            'timeout' => 60,
        ]);

        if (is_wp_error($response)) return $response;

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['candidates'][0]['content']['parts'][0]['text'])) {
            return new \WP_Error('empty_response', __('Empty response from Gemini.', 'sentient-ai'));
        }

        return $body['candidates'][0]['content']['parts'][0]['text'];
    }

    private static function get_api_key($provider) {
        switch ($provider) {
            case 'openai':  return get_option('sentient_ai_openai_key', '');
            case 'claude':  return get_option('sentient_ai_claude_key', '');
            case 'gemini':  return get_option('sentient_ai_gemini_key', '');
            default:        return '';
        }
    }

    private static function parse_json_response($response) {
        $response = trim($response);
        $response = preg_replace('/```json\s*/i', '', $response);
        $response = preg_replace('/```\s*/i', '', $response);

        $schema = json_decode($response, true);
        if (is_array($schema)) return $schema;

        $start = strpos($response, '{');
        $end = strrpos($response, '}');
        if ($start !== false && $end !== false) {
            $json_str = substr($response, $start, $end - $start + 1);
            $schema = json_decode($json_str, true);
            if (is_array($schema)) return $schema;
        }

        return false;
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        $action = isset($_GET['schema_action']) ? sanitize_text_field(wp_unslash($_GET['schema_action'])) : 'dashboard';

        switch ($action) {
            case 'edit':
                self::render_editor();
                break;
            case 'bulk':
                self::render_bulk_page();
                break;
            default:
                self::render_dashboard();
                break;
        }
    }

    private static function render_dashboard() {
        $status = self::get_schema_status();

        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $type_filter = isset($_GET['type']) ? sanitize_text_field(wp_unslash($_GET['type'])) : '';

        $posts_with = self::get_posts_with_schema([
            'per_page' => 20,
            'paged'    => $paged,
            'search'   => $search,
            'type'     => $type_filter,
        ]);
        ?>
        <?php if (isset($_GET['deleted'])): ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Schema deleted.', 'sentient-ai'); ?></p></div>
        <?php endif; ?>
        <div class="sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14,2 14,8 20,8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10,9 9,9 8,9"/></svg>
                        <?php esc_html_e('Schema Generator', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Generate and manage JSON-LD structured data for your posts', 'sentient-ai'); ?></p>
                </div>
                <div style="display:flex;gap:8px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=schema&schema_action=bulk')); ?>" class="sai-header-btn">
                        <?php esc_html_e('Bulk Generate', 'sentient-ai'); ?>
                    </a>
                </div>
            </div>

            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon blue">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14,2 14,8 20,8"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($status['total']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Total Posts', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22,4 12,14.01 9,11.01"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($status['with_schema']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('With Schema', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon orange">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($status['without_schema']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Missing Schema', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon purple">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22,12 18,12 15,21 9,3 6,12 2,12"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(count($status['by_type'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Schema Types', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <!-- Auto-Generation Settings -->
            <div class="sai-card" style="border-left:4px solid #8b5cf6;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#8b5cf6"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                            <?php esc_html_e('Auto-Generation Settings', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Configure automatic schema generation when posts are published', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <form method="post" action="options.php">
                        <?php settings_fields('sentient_ai_schema_options'); ?>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px 32px;">
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Auto-Generate on Publish', 'sentient-ai'); ?></label>
                                <label class="sai-toggle">
                                    <input type="checkbox" name="sentient_ai_schema_auto_generate" value="1" <?php checked(get_option('sentient_ai_schema_auto_generate'), 1); ?> />
                                    <span class="sai-toggle-slider"></span>
                                </label>
                                <p class="sai-desc"><?php esc_html_e('Automatically generate schema when a new post is published.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Generation Mode', 'sentient-ai'); ?></label>
                                <select name="sentient_ai_schema_generation_mode" class="sai-select" style="width:100%;">
                                    <option value="auto" <?php selected(get_option('sentient_ai_schema_generation_mode', 'auto'), 'auto'); ?>><?php esc_html_e('Auto (Rule-based)', 'sentient-ai'); ?></option>
                                    <option value="ai" <?php selected(get_option('sentient_ai_schema_generation_mode', 'auto'), 'ai'); ?>><?php esc_html_e('AI (Queue for review)', 'sentient-ai'); ?></option>
                                </select>
                                <p class="sai-desc"><?php esc_html_e('Auto mode generates immediately. AI mode queues for review.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Auto-Output Schema', 'sentient-ai'); ?></label>
                                <label class="sai-toggle">
                                    <?php $val = get_option('sentient_ai_schema_auto_output'); ?>
                                    <input type="hidden" name="sentient_ai_schema_auto_output" value="0" />
                                    <input type="checkbox" name="sentient_ai_schema_auto_output" value="1" <?php if ($val !== '0') echo 'checked'; ?> />
                                    <span class="sai-toggle-slider"></span>
                                </label>
                                <p class="sai-desc"><?php esc_html_e('Automatically output schema markup in the page head for SEO.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Validate on Save', 'sentient-ai'); ?></label>
                                <label class="sai-toggle">
                                    <?php $val = get_option('sentient_ai_schema_validate_on_save'); ?>
                                    <input type="hidden" name="sentient_ai_schema_validate_on_save" value="0" />
                                    <input type="checkbox" name="sentient_ai_schema_validate_on_save" value="1" <?php if ($val !== '0') echo 'checked'; ?> />
                                    <span class="sai-toggle-slider"></span>
                                </label>
                                <p class="sai-desc"><?php esc_html_e('Validate schema data when saving posts. Shows warnings for missing required properties.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Default Schema Type', 'sentient-ai'); ?></label>
                                <?php $val = get_option('sentient_ai_schema_default_type'); ?>
                                <?php if (!$val) $val = 'Article'; ?>
                                <select name="sentient_ai_schema_default_type" class="sai-select" style="width:100%;">
                                    <?php foreach (self::$schema_types as $key => $label): ?>
                                        <option value="<?php echo esc_attr($key); ?>" <?php selected($val, $key); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="sai-desc"><?php esc_html_e('Default schema type used when auto-generating for new posts.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('AI Schema Provider', 'sentient-ai'); ?></label>
                                <?php $val = get_option('sentient_ai_schema_provider'); ?>
                                <?php if (!$val) $val = 'openai'; ?>
                                <select name="sentient_ai_schema_provider" class="sai-select" style="width:100%;">
                                    <option value="openai" <?php selected($val, 'openai'); ?>><?php esc_html_e('OpenAI', 'sentient-ai'); ?></option>
                                    <option value="claude" <?php selected($val, 'claude'); ?>><?php esc_html_e('Claude', 'sentient-ai'); ?></option>
                                    <option value="gemini" <?php selected($val, 'gemini'); ?>><?php esc_html_e('Gemini', 'sentient-ai'); ?></option>
                                </select>
                                <p class="sai-desc"><?php esc_html_e('AI provider used when generation mode is set to AI.', 'sentient-ai'); ?></p>
                            </div>
                        </div>
                        <div class="sai-field" style="margin-top:24px;">
                            <label class="sai-label"><?php esc_html_e('Post Type Mapping', 'sentient-ai'); ?></label>
                            <div style="display:flex;gap:16px;flex-wrap:wrap;">
                                <?php
                                $mapping = get_option('sentient_ai_schema_post_type_mapping', []);
                                $post_types = ['post' => 'Post', 'page' => 'Page'];
                                if (post_type_exists('product')) {
                                    $post_types['product'] = 'Product';
                                }
                                foreach ($post_types as $pt => $label) :
                                    $current = $mapping[$pt] ?? '';
                                ?>
                                    <div style="display:flex;align-items:center;gap:8px;background:#f8fafc;padding:8px 12px;border-radius:6px;border:1px solid #e2e8f0;">
                                        <span style="font-size:13px;font-weight:500;color:#475569;min-width:60px;"><?php echo esc_html($label); ?>:</span>
                                        <select name="sentient_ai_schema_post_type_mapping[<?php echo esc_attr($pt); ?>]" class="sai-select" style="min-width:140px;">
                                            <option value="" <?php selected($current, ''); ?>><?php esc_html_e('Default (Global Setting)', 'sentient-ai'); ?></option>
                                            <?php foreach (self::$schema_types as $key => $type_label): ?>
                                                <option value="<?php echo esc_attr($key); ?>" <?php selected($current, $key); ?>><?php echo esc_html($type_label); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <p class="sai-desc"><?php esc_html_e('Default schema type for each WordPress post type.', 'sentient-ai'); ?></p>
                        </div>
                        <div style="margin-top:24px;padding-top:16px;border-top:1px solid #f1f5f9;">
                            <button type="submit" class="button button-primary"><?php esc_html_e('Save Settings', 'sentient-ai'); ?></button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zM6 20V4h7v5h5v11H6z"/></svg>
                            <?php esc_html_e('Posts with Schema', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Manage structured data for your published posts', 'sentient-ai'); ?></p>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <form method="get" style="display:flex;gap:8px;">
                            <input type="hidden" name="page" value="sentientai-tools" />
                            <input type="hidden" name="sub_tab" value="schema" />
                            <select name="type" class="sai-select" style="min-width:140px;">
                                <option value=""><?php esc_html_e('All Types', 'sentient-ai'); ?></option>
                                <?php foreach (self::$schema_types as $key => $label): ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($type_filter, $key); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="s" value="<?php echo esc_attr($search); ?>" class="sai-input" placeholder="<?php esc_attr_e('Search posts...', 'sentient-ai'); ?>" style="min-width:200px;" />
                            <button type="submit" class="sai-btn sai-btn-primary"><?php esc_html_e('Filter', 'sentient-ai'); ?></button>
                        </form>
                    </div>
                </div>
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Post', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Schema Type', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Generated By', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Status', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Actions', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($posts_with['posts'])): ?>
                                <?php foreach ($posts_with['posts'] as $p): ?>
                                    <?php
                                    $validation = !empty($p->schema_data) ? self::validate_schema($p->schema_data) : ['valid' => false, 'errors' => ['No schema data'], 'warnings' => []];
                                    ?>
                                    <tr>
                                        <td>
                                            <a href="<?php echo esc_url(get_edit_post_link($p->ID)); ?>" style="font-weight:600;color:#1e293b;text-decoration:none;">
                                                <?php echo esc_html(wp_trim_words($p->post_title, 8)); ?>
                                            </a>
                                        </td>
                                        <td>
                                            <span class="sai-badge blue"><?php echo esc_html($p->schema_type ?: __('None', 'sentient-ai')); ?></span>
                                        </td>
                                        <td>
                                            <span class="sai-badge <?php echo esc_attr($p->generated_by === 'ai' ? 'purple' : ($p->generated_by === 'auto' ? 'green' : 'orange')); ?>">
                                                <?php echo esc_html(ucfirst($p->generated_by ?: 'manual')); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($validation['valid']): ?>
                                                <span class="sai-badge green"><?php esc_html_e('Valid', 'sentient-ai'); ?></span>
                                            <?php else: ?>
                                                <span class="sai-badge red"><?php esc_html_e('Issues', 'sentient-ai'); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="display:flex;gap:4px;">
                                                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=schema&schema_action=edit&post_id=' . $p->ID)); ?>" class="sai-btn sai-btn-outline" style="font-size:12px;padding:4px 10px;">
                                                    <?php esc_html_e('Edit', 'sentient-ai'); ?>
                                                </a>
                                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;" onsubmit="return confirm('<?php echo esc_js(__('Are you sure you want to delete this schema?', 'sentient-ai')); ?>');">
                                                    <?php wp_nonce_field('sentientai_delete_schema'); ?>
                                                    <input type="hidden" name="action" value="sentientai_delete_schema">
                                                    <input type="hidden" name="post_id" value="<?php echo esc_attr($p->ID); ?>">
                                                    <button type="submit" class="sai-btn sai-btn-outline" style="font-size:12px;padding:4px 10px;border-color:#ef4444;color:#ef4444;cursor:pointer;">
                                                        <?php esc_html_e('Delete', 'sentient-ai'); ?>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5">
                                        <div class="sai-empty">
                                            <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zm-1 2l5 5h-5V4zM6 20V4h5v7h7v9H6z"/></svg>
                                            <h3><?php esc_html_e('No posts with schema found', 'sentient-ai'); ?></h3>
                                            <p><?php esc_html_e('Use Bulk Generate or generate schema for individual posts.', 'sentient-ai'); ?></p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($posts_with['total_pages'] > 1): ?>
                    <div class="sai-pagination">
                        <?php
                        for ($i = 1; $i <= $posts_with['total_pages']; $i++) {
                            $url = add_query_arg([
                                'page'    => 'sentientai-tools',
                                'sub_tab' => 'schema',
                                'paged'   => $i,
                                's'       => $search,
                                'type'    => $type_filter,
                            ], admin_url('admin.php'));
                            printf(
                                '<a href="%s" class="sai-page-link %s">%d</a>',
                                esc_url($url),
                                ($i === $paged) ? 'active' : '',
                                absint($i)
                            );
                        }
                        ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="sai-card" style="margin-top:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                            <?php esc_html_e('Schema by Type', 'sentient-ai'); ?>
                        </h2>
                    </div>
                </div>
                <div class="sai-card-body">
                    <?php if (!empty($status['by_type'])): ?>
                        <div style="display:flex;flex-wrap:wrap;gap:12px;">
                            <?php foreach ($status['by_type'] as $type => $count): ?>
                                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 20px;display:flex;align-items:center;gap:10px;">
                                    <span class="sai-badge blue"><?php echo esc_html($type); ?></span>
                                    <span style="font-weight:700;color:#1e293b;"><?php echo esc_html($count->count); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p style="color:#94a3b8;"><?php esc_html_e('No schema types found yet.', 'sentient-ai'); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php
    }

    private static function render_editor() {
        $post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : 0;
        $post = get_post($post_id);
        if (!$post) {
            wp_die(esc_html__('Post not found.', 'sentient-ai'));
        }

        $schema_type = get_post_meta($post_id, '_schema_type', true);
        $schema_data = get_post_meta($post_id, '_schema_data', true);
        $generated_by = get_post_meta($post_id, '_schema_generated_by', true);
        $validation = !empty($schema_data) ? self::validate_schema($schema_data) : null;
        $nonce = wp_create_nonce('sentientai_schema_action');
        ?>
        <div class="sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <?php printf(esc_html__('Edit Schema: %s', 'sentient-ai'), esc_html(wp_trim_words($post->post_title, 8))); ?>
                    </h1>
                    <p><?php esc_html_e('Generate, edit, or validate JSON-LD structured data', 'sentient-ai'); ?></p>
                </div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=schema')); ?>" class="sai-header-btn">
                    &larr; <?php esc_html_e('Back to Dashboard', 'sentient-ai'); ?>
                </a>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2><?php esc_html_e('Generate Schema', 'sentient-ai'); ?></h2>
                            <p><?php esc_html_e('Choose a schema type and generation method', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body">
                        <div style="margin-bottom:16px;">
                            <label style="display:block;font-weight:600;margin-bottom:6px;color:#1e293b;"><?php esc_html_e('Schema Type', 'sentient-ai'); ?></label>
                            <select id="sai-schema-type" class="sai-select" style="width:100%;">
                                <?php foreach (self::$schema_types as $key => $label): ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($schema_type, $key); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div style="display:flex;gap:8px;margin-bottom:16px;">
                            <button type="button" class="sai-btn sai-btn-primary" onclick="saiGenerateSchema(<?php echo esc_js($post_id); ?>, 'ai')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                                <?php esc_html_e('AI Generate', 'sentient-ai'); ?>
                            </button>
                            <button type="button" class="sai-btn sai-btn-outline" onclick="saiGenerateSchema(<?php echo esc_js($post_id); ?>, 'auto')">
                                <?php esc_html_e('Auto Generate', 'sentient-ai'); ?>
                            </button>
                        </div>

                        <div style="margin-bottom:16px;">
                            <label style="display:block;font-weight:600;margin-bottom:6px;color:#1e293b;"><?php esc_html_e('Or edit manually', 'sentient-ai'); ?></label>
                            <textarea id="sai-schema-data" class="sai-input" rows="15" style="width:100%;font-family:monospace;font-size:13px;min-height:300px;" placeholder="<?php esc_attr_e('JSON-LD schema data...', 'sentient-ai'); ?>"><?php echo esc_textarea($schema_data); ?></textarea>
                        </div>

                        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                            <button type="button" class="sai-btn sai-btn-primary" style="flex:1 1 120px;justify-content:center;" onclick="saiSaveSchema(<?php echo esc_js($post_id); ?>)">
                                <?php esc_html_e('Save Schema', 'sentient-ai'); ?>
                            </button>
                            <button type="button" class="sai-btn sai-btn-outline" style="flex:1 1 110px;justify-content:center;" onclick="saiValidateSchema()">
                                <?php esc_html_e('Validate', 'sentient-ai'); ?>
                            </button>
                            <button type="button" class="sai-btn sai-btn-outline" style="flex:1 1 130px;justify-content:center;" onclick="saiCopySchemaJson()">
                                <?php esc_html_e('Copy JSON-LD', 'sentient-ai'); ?>
                            </button>
                            <a href="<?php echo esc_url('https://search.google.com/test/rich-results?url=' . rawurlencode(get_permalink($post_id))); ?>" target="_blank" rel="noopener noreferrer" class="sai-btn sai-btn-outline" style="flex:1 1 150px;justify-content:center;text-decoration:none;">
                                <?php esc_html_e('Rich Results Test', 'sentient-ai'); ?>
                            </a>
                            <button type="button" class="sai-btn sai-btn-outline" style="flex:1 1 100px;justify-content:center;border-color:#ef4444;color:#ef4444;" onclick="if(confirm('<?php esc_attr_e('Delete this schema?', 'sentient-ai'); ?>')){saiDeleteSchema(<?php echo esc_js($post_id); ?>);}">
                                <?php esc_html_e('Delete', 'sentient-ai'); ?>
                            </button>
                        </div>
                        <div id="sai-schema-copy-status" style="display:none;margin-top:10px;padding:8px 10px;border-radius:6px;font-size:13px;"></div>
                    </div>
                </div>

                <div>
                    <div class="sai-card" style="margin-bottom:20px;">
                        <div class="sai-card-hdr">
                            <div>
                                <h2><?php esc_html_e('Validation Results', 'sentient-ai'); ?></h2>
                            </div>
                        </div>
                        <div class="sai-card-body" id="sai-validation-results">
                            <?php if ($validation): ?>
                                <?php if ($validation['valid']): ?>
                                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:12px;color:#166534;">
                                        <strong><?php esc_html_e('Schema is valid', 'sentient-ai'); ?></strong>
                                    </div>
                                <?php else: ?>
                                    <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px;color:#991b1b;">
                                        <strong><?php esc_html_e('Schema has issues:', 'sentient-ai'); ?></strong>
                                        <ul style="margin:8px 0 0 16px;">
                                            <?php foreach ($validation['errors'] as $err): ?>
                                                <li><?php echo esc_html($err); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($validation['warnings'])): ?>
                                    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px;color:#92400e;margin-top:10px;">
                                        <strong><?php esc_html_e('Warnings:', 'sentient-ai'); ?></strong>
                                        <ul style="margin:8px 0 0 16px;">
                                            <?php foreach ($validation['warnings'] as $warn): ?>
                                                <li><?php echo esc_html($warn); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <p style="color:#94a3b8;"><?php esc_html_e('No schema to validate yet.', 'sentient-ai'); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="sai-card">
                        <div class="sai-card-hdr">
                            <div>
                                <h2><?php esc_html_e('Post Info', 'sentient-ai'); ?></h2>
                            </div>
                        </div>
                        <div class="sai-card-body">
                            <table style="width:100%;border-collapse:collapse;">
                                <tr>
                                    <td style="padding:8px 0;color:#64748b;width:120px;"><?php esc_html_e('Title', 'sentient-ai'); ?></td>
                                    <td style="padding:8px 0;font-weight:600;color:#1e293b;"><?php echo esc_html($post->post_title); ?></td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0;color:#64748b;"><?php esc_html_e('Type', 'sentient-ai'); ?></td>
                                    <td style="padding:8px 0;"><span class="sai-badge blue"><?php echo esc_html($schema_type ?: 'None'); ?></span></td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0;color:#64748b;"><?php esc_html_e('Generated', 'sentient-ai'); ?></td>
                                    <td style="padding:8px 0;"><span class="sai-badge <?php echo esc_attr($generated_by === 'ai' ? 'purple' : 'green'); ?>"><?php echo esc_html(ucfirst($generated_by ?: 'manual')); ?></span></td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0;color:#64748b;"><?php esc_html_e('Preview', 'sentient-ai'); ?></td>
                                    <td style="padding:8px 0;"><a href="<?php echo esc_url(get_permalink($post_id)); ?>" target="_blank" style="color:#6366f1;"><?php esc_html_e('View Post', 'sentient-ai'); ?> &rarr;</a></td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <div class="sai-card">
                        <div class="sai-card-hdr">
                            <div>
                                <h2>
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="#4285f4"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 01-2.2 3.32v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.1z"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34a853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#fbbc05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#ea4335"/></svg>
                                    <?php esc_html_e('SERP Preview', 'sentient-ai'); ?>
                                </h2>
                                <p><?php esc_html_e('How this page may appear in Google search results', 'sentient-ai'); ?></p>
                            </div>
                        </div>
                        <div class="sai-card-body">
                            <?php
                            $schema_obj = !empty($schema_data) ? json_decode($schema_data, true) : null;
                            $serp_title = $post->post_title;
                            $serp_url = get_permalink($post_id);
                            $serp_description = '';
                            if ($schema_obj && isset($schema_obj['description'])) {
                                $serp_description = $schema_obj['description'];
                            } elseif ($schema_obj && isset($schema_obj['headline'])) {
                                $serp_description = $schema_obj['headline'];
                            } else {
                                $serp_description = wp_trim_words(wp_strip_all_tags($post->post_content), 25);
                            }
                            $site_name = get_bloginfo('name');
                            ?>
                            <div style="background:#fff;border:1px solid #dfe1e5;border-radius:8px;padding:16px 20px;max-width:600px;font-family:arial,sans-serif;">
                                <div style="margin-bottom:4px;">
                                    <span style="font-size:13px;color:#202124;line-height:1.3;display:inline-block;max-width:600px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" id="sai-serp-title"><?php echo esc_html($serp_title); ?></span>
                                </div>
                                <div style="margin-bottom:4px;">
                                    <span style="font-size:13px;color:#4d5156;line-height:1.58;display:inline-block;max-width:572px;" id="sai-serp-desc"><?php echo esc_html(wp_trim_words($serp_description, 25)); ?></span>
                                </div>
                                <div style="display:flex;align-items:center;gap:6px;">
                                    <span style="width:26px;height:26px;background:#f1f3f4;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;color:#5f6368;">
                                        <?php echo esc_html(strtoupper(substr($site_name, 0, 1))); ?>
                                    </span>
                                    <div>
                                        <span style="font-size:13px;color:#202124;" id="sai-serp-site"><?php echo esc_html($site_name); ?></span>
                                        <span style="font-size:12px;color:#4d5156;display:block;" id="sai-serp-url"><?php echo esc_html(str_replace(['https://', 'http://'], '', rtrim($serp_url, '/'))); ?></span>
                                    </div>
                                </div>
                                <?php if ($schema_type === 'FAQPage' && $schema_obj && !empty($schema_obj['mainEntity'])): ?>
                                    <div style="margin-top:12px;border-top:1px solid #f1f3f4;padding-top:12px;">
                                        <div style="font-size:14px;color:#202124;font-weight:700;margin-bottom:8px;"><?php esc_html_e('FAQ', 'sentient-ai'); ?></div>
                                        <?php foreach (array_slice($schema_obj['mainEntity'], 0, 3) as $faq): ?>
                                            <div style="padding:10px 0;border-bottom:1px solid #f1f3f4;">
                                                <div style="font-size:13px;color:#1a0dab;font-weight:700;margin-bottom:4px;"><?php echo esc_html($faq['name'] ?? ''); ?></div>
                                                <div style="font-size:13px;color:#4d5156;"><?php echo esc_html(wp_trim_words($faq['acceptedAnswer']['text'] ?? '', 15)); ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($schema_type === 'Product' && $schema_obj): ?>
                                    <div style="margin-top:12px;border-top:1px solid #f1f3f4;padding-top:12px;display:flex;gap:12px;align-items:center;">
                                        <?php if (!empty($schema_obj['image'])): ?>
                                            <img src="<?php echo esc_url(is_array($schema_obj['image']) ? reset($schema_obj['image']) : $schema_obj['image']); ?>" style="width:60px;height:60px;object-fit:cover;border-radius:6px;" alt="" />
                                        <?php endif; ?>
                                        <div>
                                            <div style="font-size:13px;color:#1a0dab;font-weight:700;"><?php echo esc_html($schema_obj['name'] ?? $post->post_title); ?></div>
                                            <?php if (!empty($schema_obj['brand']['name'])): ?>
                                                <div style="font-size:12px;color:#4d5156;"><?php echo esc_html($schema_obj['brand']['name']); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <p style="margin-top:10px;font-size:11px;color:#94a3b8;font-style:italic;"><?php esc_html_e('Preview based on schema data. Actual Google results may vary.', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script>
        function saiGenerateSchema(postId, mode) {
            var schemaType = document.getElementById('sai-schema-type').value;
            var data = new FormData();
            data.append('action', 'sentientai_generate_schema');
            data.append('post_id', postId);
            data.append('schema_type', schemaType);
            data.append('mode', mode);
            data.append('_wpnonce', '<?php echo esc_js($nonce); ?>');

            document.getElementById('sai-schema-data').value = '<?php esc_attr_e('Generating...', 'sentient-ai'); ?>';

            fetch(ajaxurl, {method: 'POST', body: data})
                .then(r => r.json())
                .then(d => {
                    if (d.success) {
                        document.getElementById('sai-schema-data').value = JSON.stringify(d.data.schema, null, 2);
                        location.reload();
                    } else {
                        document.getElementById('sai-schema-data').value = '';
                        alert(d.data || 'Generation failed');
                    }
                });
        }

        function saiSaveSchema(postId) {
            var schemaData = document.getElementById('sai-schema-data').value;
            var schemaType = document.getElementById('sai-schema-type').value;
            var data = new FormData();
            data.append('action', 'sentientai_save_schema');
            data.append('post_id', postId);
            data.append('schema_type', schemaType);
            data.append('schema_data', schemaData);
            data.append('_wpnonce', '<?php echo esc_js($nonce); ?>');

            fetch(ajaxurl, {method: 'POST', body: data})
                .then(r => r.json())
                .then(d => {
                    if (d.success) location.reload();
                    else alert(d.data || 'Save failed');
                });
        }

        function saiValidateSchema() {
            var schemaData = document.getElementById('sai-schema-data').value;
            var data = new FormData();
            data.append('action', 'sentientai_validate_schema');
            data.append('schema_data', schemaData);
            data.append('_wpnonce', '<?php echo esc_js($nonce); ?>');

            fetch(ajaxurl, {method: 'POST', body: data})
                .then(r => r.json())
                .then(d => {
                    var el = document.getElementById('sai-validation-results');
                    if (d.data.valid) {
                        el.innerHTML = '<div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:12px;color:#166534;"><strong>Schema is valid!</strong></div>';
                    } else {
                        var html = '<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px;color:#991b1b;"><strong>Schema has issues:</strong><ul style="margin:8px 0 0 16px;">';
                        d.data.errors.forEach(function(e) { html += '<li>' + e + '</li>'; });
                        html += '</ul></div>';
                        if (d.data.warnings && d.data.warnings.length) {
                            html += '<div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px;color:#92400e;margin-top:10px;"><strong>Warnings:</strong><ul style="margin:8px 0 0 16px;">';
                            d.data.warnings.forEach(function(w) { html += '<li>' + w + '</li>'; });
                            html += '</ul></div>';
                        }
                        el.innerHTML = html;
                    }
                });
        }

        function saiCopySchemaJson() {
            var schemaData = document.getElementById('sai-schema-data').value;
            var status = document.getElementById('sai-schema-copy-status');

            function showCopyStatus(message, success) {
                status.textContent = message;
                status.style.display = 'block';
                status.style.background = success ? '#f0fdf4' : '#fef2f2';
                status.style.color = success ? '#166534' : '#991b1b';
                status.style.border = '1px solid ' + (success ? '#bbf7d0' : '#fecaca');
            }

            function copyFallback() {
                var temp = document.createElement('textarea');
                temp.value = schemaData;
                document.body.appendChild(temp);
                temp.select();
                document.execCommand('copy');
                document.body.removeChild(temp);
                showCopyStatus('<?php echo esc_js(__('JSON-LD copied to clipboard.', 'sentient-ai')); ?>', true);
            }

            if (!schemaData.trim()) {
                showCopyStatus('<?php echo esc_js(__('No schema data to copy.', 'sentient-ai')); ?>', false);
                return;
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(schemaData)
                    .then(function() {
                        showCopyStatus('<?php echo esc_js(__('JSON-LD copied to clipboard.', 'sentient-ai')); ?>', true);
                    })
                    .catch(copyFallback);
            } else {
                copyFallback();
            }
        }

        function saiDeleteSchema(postId) {
            var data = new FormData();
            data.append('action', 'sentientai_delete_schema');
            data.append('post_id', postId);
            data.append('_wpnonce', '<?php echo esc_js($nonce); ?>');

            fetch(ajaxurl, {method: 'POST', body: data})
                .then(r => r.json())
                .then(d => {
                    if (d.success) {
                        document.getElementById('sai-schema-data').value = '';
                        location.reload();
                    } else alert(d.data || 'Delete failed');
                });
        }
        </script>
        <?php
    }

    private static function render_bulk_page() {
        $status = self::get_schema_status();
        $posts_without = self::get_posts_without_schema(['per_page' => 50]);
        $nonce = wp_create_nonce('sentientai_schema_action');
        ?>
        <div class="sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
                        <?php esc_html_e('Bulk Generate Schema', 'sentient-ai'); ?>
                    </h1>
                    <p><?php printf(esc_html__('%d posts missing schema markup', 'sentient-ai'), esc_html($posts_without['total'])); ?></p>
                </div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=schema')); ?>" class="sai-header-btn">
                    &larr; <?php esc_html_e('Back', 'sentient-ai'); ?>
                </a>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2><?php esc_html_e('Bulk Generation Settings', 'sentient-ai'); ?></h2>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px;">
                        <div>
                            <label style="display:block;font-weight:600;margin-bottom:6px;color:#1e293b;"><?php esc_html_e('Schema Type', 'sentient-ai'); ?></label>
                            <select id="sai-bulk-type" class="sai-select" style="width:100%;">
                                <option value=""><?php esc_html_e('Auto-detect (Recommended)', 'sentient-ai'); ?></option>
                                <?php foreach (self::$schema_types as $key => $label): ?>
                                    <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label style="display:block;font-weight:600;margin-bottom:6px;color:#1e293b;"><?php esc_html_e('Generation Method', 'sentient-ai'); ?></label>
                            <select id="sai-bulk-mode" class="sai-select" style="width:100%;">
                                <option value="auto"><?php esc_html_e('Auto (No AI)', 'sentient-ai'); ?></option>
                                <option value="ai"><?php esc_html_e('AI (Uses API credits)', 'sentient-ai'); ?></option>
                            </select>
                        </div>
                    </div>
                    <button type="button" class="sai-btn sai-btn-primary" onclick="saiBulkGenerate()" id="sai-bulk-btn">
                        <?php printf(esc_html__('Generate Schema for %d Posts', 'sentient-ai'), esc_html($posts_without['total'])); ?>
                    </button>
                    <div id="sai-bulk-progress" style="margin-top:16px;display:none;">
                        <div style="background:#e2e8f0;border-radius:8px;height:8px;overflow:hidden;">
                            <div id="sai-bulk-bar" style="background:#6366f1;height:100%;width:0%;transition:width 0.3s;border-radius:8px;"></div>
                        </div>
                        <p id="sai-bulk-status" style="margin-top:8px;color:#64748b;"></p>
                    </div>
                </div>
            </div>

            <?php if (!empty($posts_without['posts'])): ?>
                <div class="sai-card" style="margin-top:20px;">
                    <div class="sai-card-hdr">
                        <div>
                            <h2><?php esc_html_e('Posts Missing Schema', 'sentient-ai'); ?></h2>
                        </div>
                    </div>
                    <div class="sai-table-wrap">
                        <table class="sai-table">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="sai-select-all" /></th>
                                    <th><?php esc_html_e('Post', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Date', 'sentient-ai'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($posts_without['posts'] as $p): ?>
                                    <tr>
                                        <td><input type="checkbox" class="sai-post-check" value="<?php echo esc_attr($p->ID); ?>" /></td>
                                        <td><a href="<?php echo esc_url(get_edit_post_link($p->ID)); ?>" style="font-weight:600;color:#1e293b;text-decoration:none;"><?php echo esc_html(wp_trim_words($p->post_title, 10)); ?></a></td>
                                        <td style="color:#64748b;"><?php echo esc_html(gmdate('M j, Y', strtotime($p->post_date))); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <script>
        document.getElementById('sai-select-all')?.addEventListener('change', function() {
            document.querySelectorAll('.sai-post-check').forEach(function(cb) { cb.checked = this.checked; }.bind(this));
        });

        function saiBulkGenerate() {
            var selected = [];
            document.querySelectorAll('.sai-post-check:checked').forEach(function(cb) { selected.push(cb.value); });

            if (!selected.length && !confirm('<?php esc_attr_e('Generate schema for ALL posts without schema?', 'sentient-ai'); ?>')) return;

            var data = new FormData();
            data.append('action', 'sentientai_bulk_generate_schema');
            data.append('post_ids', selected.join(','));
            data.append('schema_type', document.getElementById('sai-bulk-type').value);
            data.append('mode', document.getElementById('sai-bulk-mode').value);
            data.append('_wpnonce', '<?php echo esc_js($nonce); ?>');

            document.getElementById('sai-bulk-btn').disabled = true;
            document.getElementById('sai-bulk-progress').style.display = 'block';
            document.getElementById('sai-bulk-status').textContent = '<?php esc_attr_e('Generating...', 'sentient-ai'); ?>';

            fetch(ajaxurl, {method: 'POST', body: data})
                .then(r => r.json())
                .then(d => {
                    document.getElementById('sai-bulk-bar').style.width = '100%';
                    document.getElementById('sai-bulk-status').textContent = d.data.success + ' succeeded, ' + d.data.failed + ' failed';
                    setTimeout(function() { location.reload(); }, 2000);
                });
        }
        </script>
        <?php
    }

    public static function ajax_generate_schema() {
        check_ajax_referer('sentientai_schema_action');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions.', 'sentient-ai'));
        }

        $post_id = intval($_POST['post_id'] ?? 0);
        $schema_type = sanitize_text_field(wp_unslash($_POST['schema_type'] ?? ''));
        $mode = sanitize_text_field(wp_unslash($_POST['mode'] ?? 'ai'));

        $result = self::generate_schema($post_id, $schema_type, $mode);

        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    public static function ajax_save_schema() {
        check_ajax_referer('sentientai_schema_action');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions.', 'sentient-ai'));
        }

        $post_id = intval($_POST['post_id'] ?? 0);
        $schema_type = sanitize_text_field(wp_unslash($_POST['schema_type'] ?? ''));
        $schema_data = sanitize_textarea_field(wp_unslash($_POST['schema_data'] ?? ''));

        if (empty($schema_data)) {
            wp_send_json_error(__('Schema data is empty.', 'sentient-ai'));
        }

        json_decode($schema_data);
        if (json_last_error() !== JSON_ERROR_NONE) {
            wp_send_json_error(__('Invalid JSON-LD format.', 'sentient-ai'));
        }

        self::save_schema($post_id, $schema_type, $schema_data);
        wp_send_json_success(['message' => __('Schema saved successfully.', 'sentient-ai')]);
    }

    public static function ajax_validate_schema() {
        check_ajax_referer('sentientai_schema_action');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Unauthorized', 403);
        }

        $schema_data = sanitize_textarea_field(wp_unslash($_POST['schema_data'] ?? ''));
        $result = self::validate_schema($schema_data);
        wp_send_json_success($result);
    }

    public static function handle_admin_delete_schema() {
        if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'sentientai_delete_schema')) {
            wp_die(esc_html__('Security check failed.', 'sentient-ai'));
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }
        $post_id = intval($_POST['post_id'] ?? 0);
        if ($post_id) {
            self::delete_schema($post_id);
        }
        wp_safe_redirect(admin_url('admin.php?page=sentientai-tools&sub_tab=schema&deleted=1'));
        exit;
    }

    public static function ajax_delete_schema() {
        check_ajax_referer('sentientai_schema_action');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions.', 'sentient-ai'));
        }

        $post_id = intval($_POST['post_id'] ?? 0);
        self::delete_schema($post_id);
        wp_send_json_success(['message' => __('Schema deleted.', 'sentient-ai')]);
    }

    public static function ajax_bulk_generate() {
        check_ajax_referer('sentientai_schema_action');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions.', 'sentient-ai'));
        }

        $post_ids_raw = sanitize_text_field(wp_unslash($_POST['post_ids'] ?? ''));
        $schema_type = sanitize_text_field(wp_unslash($_POST['schema_type'] ?? ''));
        $mode = sanitize_text_field(wp_unslash($_POST['mode'] ?? 'auto'));

        if (empty($post_ids_raw)) {
            global $wpdb;
            $post_ids = $wpdb->get_col(
                "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_schema_type' WHERE p.post_type = 'post' AND p.post_status = 'publish' AND pm.post_id IS NULL"
            );
        } else {
            $post_ids = array_map('intval', explode(',', $post_ids_raw));
        }

        if (empty($post_ids)) {
            wp_send_json_success(['success' => 0, 'failed' => 0, 'message' => __('No posts to process.', 'sentient-ai')]);
        }

        $result = self::bulk_generate($post_ids, $schema_type, $mode);
        wp_send_json_success($result);
    }
}
