<?php

if (! defined('ABSPATH')) {
    exit;
}
class Ibs_Webmcp_Gateway_Tools
{
    public static function register()
    {
        static $runtime_cache = null;
        static $logged = false;

        // Check the main Gateway setting first.
        $master = (bool) get_option(
            'ibs_webmcp_gateway_enable',
            0
        );

        if (!$master) {
            return [];
        }

        // Always read the current WooCommerce setting.
        $woo_enabled = (bool) get_option(
            'ibs_webmcp_gateway_enable_woocommerce',
            0
        );

        // Apply the current WooCommerce setting to cached tools.
        $filter_cached_tools = static function ($tools) use ($woo_enabled) {

            if ($woo_enabled) {
                return $tools;
            }

            return array_values(array_filter(
                $tools,
                function ($tool) {
                    return !isset($tool['group'])
                        || $tool['group'] !== 'woocommerce';
                }
            ));
        };

        // Runtime cache.
        if ($runtime_cache !== null) {

            return $filter_cached_tools($runtime_cache);
        }

        // Transient cache.
        $cached = get_transient('ibs_webmcp_gateway_tools_cache');

        if ($cached !== false && is_array($cached)) {

            $runtime_cache = $cached;

            return $filter_cached_tools($cached);
        }

        if (!$logged) {
            $logged = true;
        }

        $ibs_webmcp_gateway_all_tools = [

            // Search Post
            [
                "name" => "search_posts",
                "public" => true,
                "description" => "Search published WordPress posts and pages by keywords and return their title, permalink, and basic details.",
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [

                        "query" => [
                            "type" => "string",
                            "description" => "Search keywords used to find matching content."
                        ],

                        "post_type" => [
                            "type" => "string",
                            "enum" => ["any", "post", "page"],
                            "default" => "any",
                            "description" => "Content type to search: any (posts and pages), post, or page."
                        ],

                        "per_page" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "maximum" => 20,
                            "default" => 10,
                            "description" => "Maximum number of matching results per page (1–20)."
                        ],

                        "page" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "default" => 1,
                            "description" => "Page number of matching results to return, starting at 1."
                        ],

                        "fuzzy_search" => [
                            "type" => "boolean",
                            "description" => "Enable typo-tolerant fuzzy search.",
                            "default" => true
                        ],
                    ],

                    "required" => ["query"],

                    "additionalProperties" => false
                ],

                "group" => "content"
            ],

            // Get Posts
            [
                "name" => "get_posts",
                "public" => true,
                "description" => "Retrieve a paginated list of posts or pages, including title and permalink (URL), so users can browse the content.",
                "capability" => "read",

                "inputSchema" => [
                    "type" => "object",

                    "properties" => [

                        "post_type" => [
                            "type" => "string",
                            "enum" => ["post", "page"],
                            "description" => "Allowed content types: post or page"
                        ],

                        "per_page" => [
                            "type" => "integer",
                            "minimum" => 5,
                            "maximum" => 20,
                            "default" => 10,
                            "description" => "Number of items per page (default 10)"
                        ],

                        "page" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "description" => "Pagination page number"
                        ]
                    ],

                    "required" => ["post_type"],
                    "additionalProperties" => false
                ],

                "group" => "content"
            ],

            // Get Single Post
            [
                "name" => "get_post",
                "public" => true,
                "description" => "Retrieve a single WordPress post or page by title, keyword, slug, or ID. Returns title, content text, permalink, and metadata.",
                "capability" => "read",
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "query" => [
                            "type" => "string",
                            "description" => "Post or page title, keyword, or search text."
                        ],

                        "slug" => [
                            "type" => "string",
                            "description" => "Post or page slug."
                        ],

                        "id" => [
                            "type" => "integer",
                            "description" => "WordPress post ID."
                        ]
                    ],

                    "additionalProperties" => false
                ],

                "group" => "content"
            ],

            // Get Site Info
            [
                "name" => "get_site_info",
                "public" => true,
                "description" => "Return basic site metadata (name, description, URL, language).",
                "capability" => "read",
                "inputSchema" => [
                    "type" => "object"
                ],
                "group" => "core"
            ],

            // Get Categories
            [
                "name" => "get_categories",
                "public" => true,
                "description" => "Retrieve WordPress categories with ID, name, slug, post count, and category URL.",
                "capability" => "read",
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "hide_empty" => [
                            "type" => "boolean",
                            "default" => false,
                            "description" => "Whether to return only categories that have at least one post."
                        ],

                        "per_page" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "maximum" => 100,
                            "default" => 20,
                            "description" => "Maximum number of categories to return per page (1–100)."
                        ],

                        "page" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "default" => 1,
                            "description" => "Page number for paginated category results, starting at 1."
                        ]
                    ],
                    "additionalProperties" => false
                ],
                "group" => "content"
            ],

            // Get Menu
            [
                "name" => "get_menu",
                "public" => true,
                "description" => "Return the items of a navigation menu.",
                "capability" => "read",
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "menu" => [
                            "type" => "string",
                            "description" => "Menu name, slug, or ID (default: primary)."
                        ]
                    ]
                ],
                "group" => "navigation"
            ],

            // Search Product
            [
                "name" => "wc_search_products",
                "public" => true,
                "description" => "Search WooCommerce products and return matching products. Always show product name, price and product URL to the user. If an exact product is not found, return similar matching products or spelling suggestions.",
                "capability" => "read",

                "annotations" => [
                    "readOnlyHint" => true,
                    "consequentialHint" => false,
                    "untrustedContentHint" => false,
                ],

                "inputSchema" => [
                    "type" => "object",

                    "properties" => [

                        "query" => [
                            "type" => "string",
                            "description" => "Search keyword, product name, partial name, or misspelled product keyword.",
                            "minLength" => 1
                        ],

                        "per_page" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "maximum" => 20,
                            "description" => "Number of products per page"
                        ],

                        "page" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "description" => "Pagination page number"
                        ]
                    ],

                    "required" => ["query"],
                    "additionalProperties" => false
                ],

                "group" => "woocommerce"
            ],

            // Get Product
            [
                "name" => "wc_get_product",
                "public" => true,
                "description" => "Retrieve full details for a WooCommerce product by ID or slug, including name, price, formatted price, permalink (URL), SKU, stock status, product type, images, rating, and categories.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => true,
                    "consequentialHint" => false,
                    "untrustedContentHint" => false,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "id" => [
                            "type" => "integer",
                            "description" => "Product ID."
                        ],
                        "slug" => [
                            "type" => "string",
                            "description" => "Product slug."
                        ]
                    ],
                    "additionalProperties" => false
                ],
                "group" => "woocommerce"
            ],

            // Add to Cart
            [
                "name" => "wc_add_to_cart",
                "public" => false,
                "description" => "Add a WooCommerce product to cart using product ID or product name. Users may also specify variation options naturally like color, size, storage, etc.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => false,
                    "consequentialHint" => true,
                    "untrustedContentHint" => false,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "product_id" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "description" => "WooCommerce product ID."
                        ],
                        "product_name" => [
                            "type" => "string",
                            "description" => "Product name or keyword."
                        ],
                        "variation" => [
                            "type" => "object",
                            "description" => "Variation attributes like color, size, storage, etc.",
                            "additionalProperties" => [
                                "type" => "string"
                            ]
                        ],
                        "quantity" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "description" => "Quantity requested by the user."
                        ]
                    ],
                    "anyOf" => [
                        [ "required" => ["product_id"] ],
                        [ "required" => ["product_name"] ]
                    ],
                    "required" => ["quantity"],

                    "additionalProperties" => false
                ],
                "group" => "woocommerce"
            ],

            // Get Cart
            [
                "name" => "wc_get_cart",
                "public" => false,
                "description" => "Return the current WooCommerce cart contents and totals.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => true,
                    "consequentialHint" => false,
                    "untrustedContentHint" => false,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => (object) []
                ],
                "group" => "woocommerce"
            ],

            // Remove from Cart
            [
                "name" => "wc_remove_from_cart",
                "public" => false,
                "description" => "Remove a product or a specific variation from the shopper's WooCommerce cart. Use product_name to identify a product, variation_id to identify an exact variation, or variation to narrow the match by selected attributes. If multiple cart items match, ask the shopper to choose the correct item before removing it. The storefront displays a confirmation dialog and removes the item only after the shopper confirms.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => false,
                    "consequentialHint" => true,
                    "untrustedContentHint" => true,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "product_name" => [
                            "type" => "string",
                            "description" => "Product name or keyword to identify the cart item.",
                            "minLength" => 1
                        ],
                        "variation_id" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "description" => "Exact WooCommerce variation ID to remove."
                        ],
                        "variation" => [
                            "type" => "object",
                            "description" => "Optional attributes to identify a cart item, e.g. {\"Color\":\"Blue\",\"Logo\":\"Yes\"}.",
                            "additionalProperties" => [
                                "type" => "string"
                            ]
                        ]
                    ],
                    "anyOf" => [
                        ["required" => ["product_name"]],
                        ["required" => ["variation_id"]]
                    ],
                    "additionalProperties" => false
                ],
                "group" => "woocommerce"
            ],

            // Get Checkout Fields
            [
                "name" => "wc_get_checkout_fields",
                "public" => true,
                "description" => "Return WooCommerce checkout form fields so an agent can fill them.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => true,
                    "consequentialHint" => false,
                    "untrustedContentHint" => false,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "billing_country" => [
                            "type" => "string",
                            "minLength" => 2,
                            "maxLength" => 2,
                            "pattern" => "^[A-Za-z]{2}$",
                            "description" => "Optional billing country code, such as IN or US, used to retrieve the relevant billing state options."
                        ],
                        "shipping_country" => [
                            "type" => "string",
                            "minLength" => 2,
                            "maxLength" => 2,
                            "pattern" => "^[A-Za-z]{2}$",
                            "description" => "Optional shipping country code, such as IN or US, used to retrieve the relevant shipping state options."
                        ]
                    ],
                    "additionalProperties" => false
                ],
                "group" => "woocommerce"
            ],

            // Get Product Categories
            [
                "name" => "wc_get_product_categories",
                "public" => true,
                "description" => "List all WooCommerce product categories.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => true,
                    "consequentialHint" => false,
                    "untrustedContentHint" => false,
                ],
                "inputSchema" => [
                    "type" => "object"
                ],
                "group" => "woocommerce"
            ],

            // wc_get_products_by_category
            [
                "name" => "wc_get_products_by_category",
                "public" => true,
                "description" => "Retrieve WooCommerce products by category slug.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => true,
                    "consequentialHint" => false,
                    "untrustedContentHint" => false,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "category" => [
                            "type" => "string",
                            "description" => "Product category slug"
                        ],
                        "per_page" => [
                            "type" => "integer",
                            "description" => "Number of products per page",
                            "default" => 5
                        ],
                        "page" => [
                            "type" => "integer",
                            "description" => "Page number",
                            "default" => 1
                        ]
                    ],
                    "required" => ["category"]
                ],
                "group" => "woocommerce"
            ],

            // Apply Coupon
            [
                "name" => "wc_apply_coupon",
                "public" => false,
                "description" => "Apply a coupon code to the shopper's WooCommerce cart. The storefront displays a confirmation dialog and applies the coupon only after the shopper confirms.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => false,
                    "consequentialHint" => true,
                    "untrustedContentHint" => true,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "coupon_code" => [
                            "type" => "string",
                            "minLength" => 1,
                            "maxLength" => 200,
                            "description" => "Coupon code to apply to the current cart."
                        ]
                    ],
                    "required" => ["coupon_code"],
                    "additionalProperties" => false
                ],
                "group" => "woocommerce"
            ],

            // Remove Coupon
            [
                "name" => "wc_remove_coupon",
                "public" => false,
                "description" => "Remove a specific coupon currently applied to the shopper's WooCommerce cart. The storefront displays a confirmation dialog and removes the coupon only after the shopper confirms.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => false,
                    "consequentialHint" => true,
                    "untrustedContentHint" => true,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "coupon_code" => [
                            "type" => "string",
                            "minLength" => 1,
                            "maxLength" => 200,
                            "description" => "Exact coupon code currently applied to the cart."
                        ]
                    ],
                    "required" => ["coupon_code"],
                    "additionalProperties" => false
                ],
                "group" => "woocommerce"
            ],

            // Update Cart Quantity
            [
                "name" => "wc_update_cart_quantity",
                "public" => false,
                "description" => "Update the quantity of a product in the shopper's WooCommerce cart. Use product_name for a simple product or variation_id to identify an exact variable-product variation. You may also provide variation attributes to narrow the match. If multiple cart items match, ask the shopper to choose the correct item. The storefront displays a confirmation dialog and updates the quantity only after the shopper confirms.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => false,
                    "consequentialHint" => true,
                    "untrustedContentHint" => true,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => [
                        "product_name" => [
                            "type" => "string",
                            "description" => "Name or keyword of the product already in the cart."
                        ],
                        "variation_id" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "description" => "Exact WooCommerce variation ID whose quantity should be updated."
                        ],
                        "variation" => [
                            "type" => "object",
                            "description" => "Optional variation attributes used to identify the exact cart line. Example: {\"Color\":\"Blue\",\"Logo\":\"Yes\"}.",
                            "additionalProperties" => [
                                "type" => "string"
                            ]
                        ],
                        "quantity" => [
                            "type" => "integer",
                            "minimum" => 1,
                            "maximum" => 99,
                            "description" => "New quantity value for the selected cart item."
                        ]
                    ],
                    "anyOf" => [
                        [
                            "required" => ["product_name", "quantity"]
                        ],
                        [
                            "required" => ["variation_id", "quantity"]
                        ]
                    ],
                    "additionalProperties" => false
                ],
                "group" => "woocommerce"
            ],

            // Clear Cart
            [
                "name" => "wc_clear_cart",
                "public" => false,
                "description" => "Clear all items from the WooCommerce cart.",
                "capability" => "read",
                "annotations" => [
                    "readOnlyHint" => false,
                    "consequentialHint" => true,
                    "untrustedContentHint" => false,
                ],
                "inputSchema" => [
                    "type" => "object",
                    "properties" => new stdClass(),
                    "additionalProperties" => false
                ],
                "group" => "woocommerce"
            ],

        ];


        $woo_enabled = (bool) get_option('ibs_webmcp_gateway_enable_woocommerce', 0);
        $enabled = get_option('ibs_webmcp_gateway_enabled_tools', null);
        $filtered = [];
        $admin_controlled_tools = [
            'search_posts',
            'get_posts',
            'get_post',
            'get_categories',
            'get_menu',
            'get_site_info',
        ];

        foreach ($ibs_webmcp_gateway_all_tools as $tool) {

            if (! $woo_enabled && isset($tool['group']) && $tool['group'] === 'woocommerce') {
                continue;
            }

            $name = $tool['name'];

            if (! in_array($name, $admin_controlled_tools, true)) {
                $filtered[] = $tool;
                continue;
            }

            if ($enabled === null) {
                $filtered[] = $tool;
                continue;
            }

            if (in_array($name, $enabled, true)) {
                $filtered[] = $tool;
            }

        }

        if (class_exists('Ibs_Webmcp_Gateway_Tool_Registry')) {

            $registry = Ibs_Webmcp_Gateway_Tool_Registry::instance();
            $custom_tools = $registry->get_tools();

            foreach ($custom_tools as $ibs_webmcp_gateway_tool_id => $ibs_webmcp_gateway_tool) {

                $filtered[] = [
                    "name" => $ibs_webmcp_gateway_tool_id,
                    "description" => $ibs_webmcp_gateway_tool['description'] ?? '',
                    "public" => $ibs_webmcp_gateway_tool['public'] ?? false,
                    "capability" => $ibs_webmcp_gateway_tool['capability'] ?? 'manage_options',
                    "inputSchema" => $ibs_webmcp_gateway_tool['inputSchema'] ?? ["type" => "object"],
                    "group" => $ibs_webmcp_gateway_tool['group'] ?? 'custom'
                ];

            }

        }
        set_transient(
            'ibs_webmcp_gateway_tools_cache',
            $filtered,
            HOUR_IN_SECONDS
        );
        $runtime_cache = $filtered;
        return $filtered;
    }

    public static function search_posts($params)
    {
        if (empty(trim($search))) {
            return [
                "success" => false,
                "error"   => "Search query is required."
            ];
        }

        $allowed_post_types = [ 'post', 'page' ];

        $post_type = isset($params['post_type'])
            ? sanitize_text_field($params['post_type'])
            : 'any';

        if ($post_type === 'any') {
            $post_type = $allowed_post_types;
        } elseif (! in_array($post_type, $allowed_post_types, true)) {
            $post_type = 'post';
        }

        $per_page = isset($params['per_page'])
            ? min(20, max(1, intval($params['per_page'])))
            : 10;

        $page = isset($params['page'])
            ? max(1, intval($params['page']))
            : 1;

        /**
         * ---------------------------
         * SAFE CACHE KEY (FIXED)
         * ---------------------------
         */
        $search = strtolower(trim($search));
        $search = substr($search, 0, 100);

        $cache_key = 'webmcp_search_posts_' . md5(
            $search . '|' .
            (is_array($post_type) ? implode(',', $post_type) : $post_type) . '|' .
            $per_page . '|' .
            $page
        );

        $cached = get_transient($cache_key);

        if (false !== $cached) {
            return $cached;
        }

        /**
         * ---------------------------
         * WP QUERY
         * ---------------------------
         */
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

        $results = [];

        if ($query->have_posts()) {
            foreach ($query->posts as $post) {
                $results[] = [
                    "id"      => $post->ID,
                    "title"   => $post->post_title,
                    "slug"    => $post->post_name,
                    "url"     => get_permalink($post->ID),
                    "excerpt" => get_the_excerpt($post->ID),
                    "type"    => $post->post_type,
                    "date"    => wp_date(
                        get_option('date_format') . ' ' . get_option('time_format'),
                        strtotime($post->post_date)
                    )
                ];
            }
        }

        wp_reset_postdata();

        /**
         * ---------------------------
         * RESPONSE
         * ---------------------------
         */
        $response = [
            "success" => true,
            "data" => [
                "results" => $results,
                "pagination" => [
                    "total"        => (int) $query->found_posts,
                    "pages"        => (int) $query->max_num_pages,
                    "current_page" => (int) $page,
                    "per_page"     => (int) $per_page
                ]
            ]
        ];

        set_transient($cache_key, $response, 10 * MINUTE_IN_SECONDS);

        return $response;
    }

}

if (! function_exists('ibs_webmcp_gateway_get_tool_schema')) {

    function ibs_webmcp_gateway_get_tool_schema($tool_name)
    {

        if (! class_exists('Ibs_Webmcp_Gateway_Tools')) {
            return null;
        }

        $tools = Ibs_Webmcp_Gateway_Tools::register();

        if (empty($tools)) {
            return null;
        }

        foreach ($tools as $tool) {

            if (isset($tool['name']) && $tool['name'] === $tool_name) {
                return $tool;
            }

        }

        return null;
    }

}
