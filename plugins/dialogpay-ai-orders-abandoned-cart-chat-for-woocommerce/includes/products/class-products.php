<?php

if (!defined('ABSPATH')) {
    exit;
}

class Dialogpay_API_Products
{

    public function get_products(WP_REST_Request $request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'WooCommerce is not installed or activated.',
                'data' => null
            ], 500);
        }

        // Get parameters from the request
        $search_query = sanitize_text_field($request->get_param('search'));
        $product_id = absint($request->get_param('product_id'));
        $product_category = sanitize_text_field($request->get_param('category'));

        // Pagination parameters
        $page = absint($request->get_param('page')) ?: 1; // Default to page 1
        $per_page = absint($request->get_param('per_page')) ?: 10; // Default to 10 products per page

        // Check if the product list is cached (only when no filters or pagination applied)
        if (empty($search_query) && empty($product_id) && empty($product_category) && $page === 1) {
            $cached_products = get_transient('dialogpay_products_cache');

            if ($cached_products) {
                // Paginate cached products
                $total_products = count($cached_products);
                $offset = ($page - 1) * $per_page;
                $paged_products = array_slice($cached_products, $offset, $per_page);

                return new WP_REST_Response([
                    'success' => true,
                    'message' => 'Products retrieved from cache.',
                    'data' => [
                        'cached' => true,
                        'products' => $paged_products,
                        'pagination' => [
                            'total' => $total_products,
                            'per_page' => $per_page,
                            'current_page' => $page,
                            'total_pages' => ceil($total_products / $per_page),
                        ],
                    ]
                ], 200);
            }
        }

        // If no cache, fetch fresh data
        $args = [
            'post_type' => 'product',
            'posts_per_page' => $per_page,
            'paged' => $page,
            'post_status' => 'publish',
        ];

        if (!empty($product_id)) {
            $args['p'] = $product_id;
        }

        if (!empty($search_query)) {
            $args['s'] = $search_query;
        }

        if (!empty($product_category)) {
            $term_exists = term_exists($product_category, 'product_cat');
            if ($term_exists) {
                $args['tax_query'] = [
                    [
                        'taxonomy' => 'product_cat',
                        'field' => 'slug',
                        'terms' => $product_category,
                    ],
                ];
            } else {
                return new WP_REST_Response([
                    'success' => false,
                    'message' => 'Invalid product category.',
                    'data' => null
                ], 400);
            }
        }

        $query = new WP_Query($args);

        if (!$query->have_posts()) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'No products match the criteria.',
                'data' => null
            ], 404);
        }

        $products = [];
        while ($query->have_posts()) {
            $query->the_post();
            $product = wc_get_product(get_the_ID());

            // Get product categories with full details
            $categories = wp_get_post_terms($product->get_id(), 'product_cat');
            $category_data = array_map(function ($cat) {
                return [
                    'id' => $cat->term_id,
                    'name' => $cat->name,
                    'slug' => $cat->slug,
                ];
            }, $categories);

            // Get product tags
            $tags = wp_get_post_terms($product->get_id(), 'product_tag');
            $tag_data = array_map(function ($tag) {
                return [
                    'id' => $tag->term_id,
                    'name' => $tag->name,
                    'slug' => $tag->slug,
                ];
            }, $tags);

            // Get all product images (gallery)
            $gallery_ids = $product->get_gallery_image_ids();
            $gallery_images = array_map(function ($image_id) {
                return [
                    'id' => $image_id,
                    'url' => wp_get_attachment_url($image_id),
                    'alt' => get_post_meta($image_id, '_wp_attachment_image_alt', true),
                ];
            }, $gallery_ids);

            // Get product attributes
            $attributes = [];
            foreach ($product->get_attributes() as $attribute) {
                $attribute_data = [
                    'name' => wc_attribute_label($attribute->get_name()),
                    'options' => $attribute->get_options(),
                    'visible' => $attribute->get_visible(),
                    'variation' => $attribute->get_variation(),
                ];

                // If it's a taxonomy attribute, get term names
                if ($attribute->is_taxonomy()) {
                    $terms = wc_get_product_terms($product->get_id(), $attribute->get_name(), ['fields' => 'all']);
                    $attribute_data['options'] = array_map(function ($term) {
                        return [
                            'id' => $term->term_id,
                            'name' => $term->name,
                            'slug' => $term->slug,
                        ];
                    }, $terms);
                }

                $attributes[] = $attribute_data;
            }

            $product_data = [
                'id' => $product->get_id(),
                'name' => $product->get_name(),
                'slug' => $product->get_slug(),
                'type' => $product->get_type(),
                'status' => $product->get_status(),
                'featured' => $product->is_featured(),
                'description' => $product->get_description(),
                'short_description' => $product->get_short_description(),
                'sku' => $product->get_sku(),

                // Pricing
                'price' => $product->get_price(),
                'regular_price' => $product->get_regular_price(),
                'sale_price' => $product->get_sale_price(),
                'on_sale' => $product->is_on_sale(),
                'price_html' => $product->get_price_html(),
                'date_on_sale_from' => $product->get_date_on_sale_from() ? $product->get_date_on_sale_from()->date('Y-m-d H:i:s') : null,
                'date_on_sale_to' => $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->date('Y-m-d H:i:s') : null,

                // Stock
                'stock_status' => $product->get_stock_status(),
                'stock_quantity' => $product->get_stock_quantity(),
                'manage_stock' => $product->get_manage_stock(),
                'backorders' => $product->get_backorders(),
                'backorders_allowed' => $product->backorders_allowed(),
                'is_in_stock' => $product->is_in_stock(),
                'low_stock_amount' => $product->get_low_stock_amount(),
                'sold_individually' => $product->get_sold_individually(),

                // Dimensions & Shipping
                'weight' => $product->get_weight(),
                'length' => $product->get_length(),
                'width' => $product->get_width(),
                'height' => $product->get_height(),
                'dimensions' => [
                    'length' => $product->get_length(),
                    'width' => $product->get_width(),
                    'height' => $product->get_height(),
                ],
                'shipping_class' => $product->get_shipping_class(),
                'shipping_class_id' => $product->get_shipping_class_id(),

                // Tax
                'tax_status' => $product->get_tax_status(),
                'tax_class' => $product->get_tax_class(),

                // Categories & Tags
                'categories' => $category_data,
                'tags' => $tag_data,

                // Images
                'image' => wp_get_attachment_url($product->get_image_id()),
                'image_id' => $product->get_image_id(),
                'gallery_images' => $gallery_images,

                // Attributes
                'attributes' => $attributes,

                // Reviews
                'reviews_allowed' => $product->get_reviews_allowed(),
                'average_rating' => $product->get_average_rating(),
                'rating_count' => $product->get_rating_count(),
                'review_count' => $product->get_review_count(),

                // Links & Meta
                'permalink' => $product->get_permalink(),
                'date_created' => $product->get_date_created() ? $product->get_date_created()->date('Y-m-d H:i:s') : null,
                'date_modified' => $product->get_date_modified() ? $product->get_date_modified()->date('Y-m-d H:i:s') : null,

                // Purchase note
                'purchase_note' => $product->get_purchase_note(),

                // Virtual & Downloadable
                'virtual' => $product->is_virtual(),
                'downloadable' => $product->is_downloadable(),
                'download_limit' => $product->get_download_limit(),
                'download_expiry' => $product->get_download_expiry(),

                // All WooCommerce meta data (curated set — avoids leaking internal fields)
                'meta_data' => $product->get_meta_data(),
                // 'all_meta' => get_post_meta($product->get_id()),
                // H-4: 'all_meta' (raw get_post_meta()) removed. It exposed all
                // internal WooCommerce and plugin fields and bloated every response.

                // Variations (for variable products)
                'variations' => [],
            ];

            if ($product->is_type('variable')) {
                $variations = [];
                foreach ($product->get_available_variations() as $variation) {
                    $variation_obj = wc_get_product($variation['variation_id']);

                    $attributes = [];
                    foreach ($variation['attributes'] as $key => $value) {
                        $attribute_name = str_replace('attribute_', '', $key);
                        $term = get_term_by('slug', $value, $attribute_name);

                        $attributes[] = [
                            'name' => wc_attribute_label($attribute_name),
                            'value' => $term ? $term->name : $value,
                            'slug' => $value,
                        ];
                    }

                    $variations[] = [
                        'id' => $variation['variation_id'],
                        'sku' => $variation_obj->get_sku(),
                        'price' => $variation['display_price'],
                        'regular_price' => $variation_obj->get_regular_price(),
                        'sale_price' => $variation_obj->get_sale_price(),
                        'on_sale' => $variation_obj->is_on_sale(),
                        'price_html' => $variation_obj->get_price_html(),
                        'attributes' => $attributes,
                        'stock_status' => $variation_obj->get_stock_status(),
                        'stock_quantity' => $variation_obj->get_stock_quantity(),
                        'is_in_stock' => $variation_obj->is_in_stock(),
                        'manage_stock' => $variation_obj->get_manage_stock(),
                        'backorders' => $variation_obj->get_backorders(),
                        'backorders_allowed' => $variation_obj->backorders_allowed(),
                        'weight' => $variation_obj->get_weight(),
                        'length' => $variation_obj->get_length(),
                        'width' => $variation_obj->get_width(),
                        'height' => $variation_obj->get_height(),
                        'dimensions' => [
                            'length' => $variation_obj->get_length(),
                            'width' => $variation_obj->get_width(),
                            'height' => $variation_obj->get_height(),
                        ],
                        'shipping_class' => $variation_obj->get_shipping_class(),
                        'image' => $variation['image']['url'] ?? null,
                        'image_id' => $variation_obj->get_image_id(),
                        'description' => $variation_obj->get_description(),
                        'downloadable' => $variation_obj->is_downloadable(),
                        'virtual' => $variation_obj->is_virtual(),
                        'tax_status' => $variation_obj->get_tax_status(),
                        'tax_class' => $variation_obj->get_tax_class(),
                        'meta_data' => $variation_obj->get_meta_data(),
                        // 'all_meta' => get_post_meta($variation['variation_id']),
                        // H-4: 'all_meta' (raw get_post_meta()) removed from variation data.
                    ];
                }

                $product_data['variations'] = $variations;
            }

            $products[] = $product_data;
        }

        wp_reset_postdata();

        // Cache the products if no filters or pagination are applied
        if (empty($search_query) && empty($product_id) && empty($product_category) && $page === 1) {
            set_transient('dialogpay_products_cache', $products, 12 * HOUR_IN_SECONDS);
        }

        // Return the paginated response
        return new WP_REST_Response([
            'success' => true,
            'message' => 'Products retrieved successfully.',
            'data' => [
                'cached' => false,
                'products' => $products,
                'pagination' => [
                    'total' => $query->found_posts,
                    'per_page' => $per_page,
                    'current_page' => $page,
                    'total_pages' => $query->max_num_pages,
                ],
            ]
        ], 200);
    }




    public function get_categories(WP_REST_Request $request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'WooCommerce is not installed or activated.',
                'data' => null
            ], 500);
        }

        // Check if categories data exists in the transient
        $cached_categories = get_transient('dialogpay_categories_cache');
        // delete_transient('dialogpay_categories_cache');
        
        // M-1: Do NOT delete the transient immediately after reading it.
        // The previous delete_transient() here destroyed the cache on every
        // read, meaning only the very first request after a write ever got
        // a cache hit. The transient is now allowed to expire naturally (12h).
        if ($cached_categories) {
            return new WP_REST_Response([
                'success' => true,
                'message' => 'Categories retrieved from cache.',
                'data' => [
                    'cached' => true,
                    'categories' => $cached_categories,
                ]
            ], 200);
        }

        // Fetch fresh product categories if no cached data exists
        $args = [
            'taxonomy' => 'product_cat',
            'hide_empty' => true, // Only show categories with products
        ];

        $categories = get_terms($args);

        if (is_wp_error($categories) || empty($categories)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'No categories found.',
                'data' => null
            ], 404);
        }

        $category_data = array_map(function ($category) {
            return [
                'id' => $category->term_id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'count' => $category->count,
                'link' => get_term_link($category),
            ];
        }, $categories);

        // Save the category data in a transient
        set_transient('dialogpay_categories_cache', $category_data, 12 * HOUR_IN_SECONDS); // Cache for 12 hours

        return new WP_REST_Response([
            'success' => true,
            'message' => 'Categories retrieved successfully.',
            'data' => [
                'cached' => false,
                'categories' => $category_data,
            ]
        ], 200);
    }


    // -------------------------------------------------------------------------
    // Catalog API — new endpoints added for DialogPay chat-widget product browse
    // -------------------------------------------------------------------------

    /**
     * Build the standardised catalog product shape required by the new spec.
     * Used by catalog_products() and get_product_by_id() so the shape stays DRY.
     *
     * @param  WC_Product $product
     * @return array
     */
    private function _build_catalog_product(WC_Product $product): array
    {
        // Categories — only name, as per spec
        $raw_cats     = wp_get_post_terms($product->get_id(), 'product_cat');
        $category_out = [];
        if (!is_wp_error($raw_cats)) {
            foreach ($raw_cats as $cat) {
                $category_out[] = ['name' => $cat->name];
            }
        }

        // Images — [{src: url}, ...] shape; first image = thumbnail
        $images_out  = [];
        $main_img_id = $product->get_image_id();
        if ($main_img_id) {
            $images_out[] = ['src' => wp_get_attachment_url($main_img_id)];
        }
        foreach ($product->get_gallery_image_ids() as $gid) {
            $images_out[] = ['src' => wp_get_attachment_url($gid)];
        }

        $data = [
            'id'             => $product->get_id(),
            'name'           => $product->get_name(),
            'slug'           => $product->get_slug(),
            'description'    => $product->get_description(),
            'permalink'      => $product->get_permalink(),
            'categories'     => $category_out,
            'images'         => $images_out,
            'type'           => $product->get_type(),
            'price'          => (string) $product->get_price(),
            'regular_price'  => (string) $product->get_regular_price(),
            'stock_quantity' => $product->get_stock_quantity(),
            'stock_status'   => $product->get_stock_status(),
            'sku'            => $product->get_sku(),
        ];

        // Variations — only for variable products; simple products omit the key entirely
        if ($product->is_type('variable')) {
            $variations_out = [];
            foreach ($product->get_available_variations() as $v) {
                $v_obj = wc_get_product($v['variation_id']);
                if (!$v_obj) {
                    continue;
                }

                // Variation attributes — [{name, option}] shape
                $attrs_out = [];
                foreach ($v['attributes'] as $attr_key => $attr_val) {
                    $attr_name   = str_replace('attribute_', '', $attr_key);
                    $term        = get_term_by('slug', $attr_val, $attr_name);
                    $attrs_out[] = [
                        'name'   => wc_attribute_label($attr_name),
                        'option' => $term ? $term->name : $attr_val,
                    ];
                }

                // Variation image — prefer variation's own image, then fall back to the data array
                $v_img_src = null;
                $v_img_id  = $v_obj->get_image_id();
                if ($v_img_id) {
                    $v_img_src = wp_get_attachment_url($v_img_id);
                } elseif (!empty($v['image']['url'])) {
                    $v_img_src = $v['image']['url'];
                }

                $variations_out[] = [
                    'id'             => $v['variation_id'],
                    'sku'            => $v_obj->get_sku(),
                    'price'          => (string) $v_obj->get_price(),
                    'regular_price'  => (string) $v_obj->get_regular_price(),
                    'stock_quantity' => $v_obj->get_stock_quantity(),
                    'stock_status'   => $v_obj->get_stock_status(),
                    'image'          => $v_img_src ? ['src' => $v_img_src] : null,
                    'attributes'     => $attrs_out,
                ];
            }
            $data['variations'] = $variations_out;
        }

        return $data;
    }

    /**
     * GET /wp-json/dialogpay-api/v1/products
     *
     * Query params: per_page (default 20), page (default 1), search, category (comma-separated names)
     */
    public function catalog_products(WP_REST_Request $request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'WooCommerce is not installed or activated.',
            ], 500);
        }

        $per_page = absint($request->get_param('per_page')) ?: 20;
        $page     = absint($request->get_param('page'))     ?: 1;
        $search   = sanitize_text_field($request->get_param('search'));
        $category = sanitize_text_field($request->get_param('category'));

        $args = [
            'post_type'      => 'product',
            'posts_per_page' => $per_page,
            'paged'          => $page,
            'post_status'    => 'publish',
        ];

        if (!empty($search)) {
            $args['s'] = $search;
        }

        // category — comma-separated names; resolve each to a term slug
        if (!empty($category)) {
            $names = array_map('trim', explode(',', $category));
            $slugs = [];
            foreach ($names as $name) {
                // Try by name first, then by slug as fallback
                $term = get_term_by('name', $name, 'product_cat');
                if (!$term) {
                    $term = get_term_by('slug', sanitize_title($name), 'product_cat');
                }
                if ($term) {
                    $slugs[] = $term->slug;
                }
            }

            if (!empty($slugs)) {
                $args['tax_query'] = [[
                    'taxonomy' => 'product_cat',
                    'field'    => 'slug',
                    'terms'    => $slugs,
                    'operator' => 'IN',
                ]];
            }
        }

        $query       = new WP_Query($args);
        $total_pages = (int) $query->max_num_pages;
        $has_next    = $page < $total_pages;

        $products_out = [];
        while ($query->have_posts()) {
            $query->the_post();
            $product = wc_get_product(get_the_ID());
            if ($product) {
                $products_out[] = $this->_build_catalog_product($product);
            }
        }
        wp_reset_postdata();

        return new WP_REST_Response([
            'success' => true,
            'message' => 'ok',
            'data'    => [
                'currency'      => get_woocommerce_currency(),
                'has_next_page' => $has_next,
                'products'      => $products_out,
            ],
        ], 200);
    }

    /**
     * GET /wp-json/dialogpay-api/v1/products/categories
     *
     * Returns a flat list of distinct product category names across the whole store.
     */
    public function catalog_categories(WP_REST_Request $request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'WooCommerce is not installed or activated.',
            ], 500);
        }

        // Exclude the built-in "Uncategorized" category (slug: uncategorized).
        // Using term ID exclusion is more reliable than a name comparison
        // because the display name can be translated on multilingual sites.
        $exclude = [];
        $uncategorized = get_term_by('slug', 'uncategorized', 'product_cat');
        if ($uncategorized) {
            $exclude[] = $uncategorized->term_id;
        }

        $terms = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
            'fields'     => 'names',
            'exclude'    => $exclude,
        ]);

        if (is_wp_error($terms)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Failed to retrieve categories.',
            ], 500);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => 'ok',
            'data'    => array_values((array) $terms),
        ], 200);
    }

    /**
     * GET /wp-json/dialogpay-api/v1/products/{id}
     *
     * Returns a single product by its WooCommerce product ID.
     */
    public function get_product_by_id(WP_REST_Request $request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'WooCommerce is not installed or activated.',
            ], 500);
        }

        $id      = absint($request->get_param('id'));
        $product = wc_get_product($id);

        if (!$product || $product->get_status() !== 'publish') {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Product not found',
            ], 404);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => 'ok',
            'data'    => [
                'currency' => get_woocommerce_currency(),
                'product'  => $this->_build_catalog_product($product),
            ],
        ], 200);
    }

    /**
     * GET /wp-json/dialogpay-api/v1/products/variations?ids=456,457,789
     *
     * Batch price/stock lookup for cart refresh.
     * Accepts variation IDs (variable products) or product IDs (simple products).
     * IDs that no longer exist are silently omitted from the response.
     */
    public function get_variations_batch(WP_REST_Request $request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'WooCommerce is not installed or activated.',
            ], 500);
        }

        $ids_param = sanitize_text_field($request->get_param('ids'));
        if (empty($ids_param)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Missing required parameter: ids',
            ], 400);
        }

        $ids      = array_filter(array_map('absint', explode(',', $ids_param)));
        $variants = [];

        foreach ($ids as $id) {
            $obj = wc_get_product($id);
            if (!$obj) {
                continue; // silently omit deleted/invalid IDs
            }

            $type = $obj->get_type();

            if ($type === 'variation') {
                // Variable product variation
                $parent_id     = $obj->get_parent_id();
                $parent        = wc_get_product($parent_id);
                $product_name  = $parent ? $parent->get_name() : '';
                $product_image = null;

                // Prefer variation's own image, fall back to parent's primary image
                $v_img_id = $obj->get_image_id();
                if ($v_img_id) {
                    $product_image = wp_get_attachment_url($v_img_id);
                } elseif ($parent) {
                    $p_img_id = $parent->get_image_id();
                    if ($p_img_id) {
                        $product_image = wp_get_attachment_url($p_img_id);
                    }
                }

                // Variation attributes — [{name, option}] shape
                $attrs_out = [];
                foreach ($obj->get_variation_attributes() as $attr_key => $attr_val) {
                    $attr_name   = str_replace('attribute_', '', $attr_key);
                    $term        = get_term_by('slug', $attr_val, $attr_name);
                    $attrs_out[] = [
                        'name'   => wc_attribute_label($attr_name),
                        'option' => $term ? $term->name : $attr_val,
                    ];
                }

                $variants[] = [
                    'id'             => $id,
                    'product_id'     => $parent_id,
                    'product_name'   => $product_name,
                    'product_image'  => $product_image,
                    'sku'            => $obj->get_sku(),
                    'price'          => (string) $obj->get_price(),
                    'regular_price'  => (string) $obj->get_regular_price(),
                    'stock_quantity' => $obj->get_stock_quantity(),
                    'stock_status'   => $obj->get_stock_status(),
                    'attributes'     => $attrs_out,
                ];
            } elseif (in_array($type, ['simple', 'external', 'grouped'], true)) {
                // Simple (or similar) product — id and product_id are the same value
                $img_id        = $obj->get_image_id();
                $product_image = $img_id ? wp_get_attachment_url($img_id) : null;

                $variants[] = [
                    'id'             => $id,
                    'product_id'     => $id,
                    'product_name'   => $obj->get_name(),
                    'product_image'  => $product_image,
                    'sku'            => $obj->get_sku(),
                    'price'          => (string) $obj->get_price(),
                    'regular_price'  => (string) $obj->get_regular_price(),
                    'stock_quantity' => $obj->get_stock_quantity(),
                    'stock_status'   => $obj->get_stock_status(),
                    'attributes'     => [],
                ];
            }
            // Any other type (e.g. a variable parent ID passed by mistake) is silently omitted
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => 'ok',
            'data'    => [
                'currency' => get_woocommerce_currency(),
                'variants' => $variants,
            ],
        ], 200);
    }

}

