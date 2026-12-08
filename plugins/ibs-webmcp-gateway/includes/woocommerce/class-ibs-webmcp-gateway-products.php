<?php

if (! defined('ABSPATH')) {
    exit;
}

class Ibs_Webmcp_Gateway_Products
{
    private static function check_woocommerce()
    {

        static $checked = null;

        if ($checked !== null) {
            return $checked;
        }

        if (! class_exists('WooCommerce')) {

            $checked = [
                'success' => false,
                'message' => 'WooCommerce is not active.'
            ];

            return $checked;
        }

        $checked = true;

        return $checked;
    }

    public static function wc_search_products($params = [])
    {

        $check = self::check_woocommerce();

        if ($check !== true) {
            return $check;
        }

        $per_page = $params['per_page'] ?? 10;
        $page = $params['page'] ?? 1;

        $query = ! empty($params['query'])
            ? trim(
                sanitize_text_field(
                    $params['query']
                )
            )
            : '';

        $query = strtolower(trim(substr($query, 0, 80)));
        $per_page = min(10, max(1, absint($per_page)));
        $page = max(1, absint($page));

        $cache_key = 'webmcp_wc_search_products_v5_' . md5(
            $query . '|' .
            $per_page . '|' .
            $page
        );

        $cached = get_transient(
            $cache_key
        );

        if (false !== $cached) {
            return $cached;
        }

        $args = [
            'limit'      => $per_page,
            'page'       => $page,
            'status'     => 'publish',
            'visibility' => 'search',
            'paginate'   => true,
        ];

        if (! empty($query)) {
            $args['s'] = $query;
        }

        $result = wc_get_products(
            $args
        );

        $products = $result->products;

        $total_pages = (int) $result->max_num_pages;
        $total_items = (int) $result->total;

        $used_fallback = false;

        if (
            empty($products) &&
            (int) $result->total === 0 &&
            ! empty($query)
        ) {
            $fallback_args = [
                'limit'      => 100,
                'page'       => 1,
                'status'     => 'publish',
                'visibility' => 'search',
                'paginate'   => true,
            ];

            $fallback_result = wc_get_products($fallback_args);

            $similar_products = [];

            $search_query = strtolower($query);

            $max_fallback_pages = (int) $fallback_result->max_num_pages;

            // Scan the catalogue in batches of 100 products.
            for (
                $fallback_page = 1;
                $fallback_page <= $max_fallback_pages;
                $fallback_page++
            ) {

                // Reuse the first query result.
                if ($fallback_page === 1) {
                    $page_result = $fallback_result;
                } else {

                    $fallback_args['page'] = $fallback_page;

                    $page_result = wc_get_products($fallback_args);
                }

                $page_products = $page_result->products ?? [];

                foreach ($page_products as $product) {

                    $product_name = strtolower($product->get_name());

                    $query_words = preg_split(
                        '/\s+/',
                        trim($search_query),
                        -1,
                        PREG_SPLIT_NO_EMPTY
                    );

                    $product_words = preg_split(
                        '/\s+/',
                        trim($product_name),
                        -1,
                        PREG_SPLIT_NO_EMPTY
                    );

                    $all_words_match = !empty($query_words);

                    foreach ($query_words as $query_word) {

                        $best_match = 0;

                        foreach ($product_words as $product_word) {

                            $word_percent = 0;

                            similar_text(
                                $query_word,
                                $product_word,
                                $word_percent
                            );

                            $best_match = max(
                                $best_match,
                                $word_percent
                            );
                        }

                        // Every search word must have a sufficiently close match.
                        if ($best_match < 70) {
                            $all_words_match = false;
                            break;
                        }
                    }

                    if ($all_words_match) {
                        $similar_products[] = $product;
                    }
                }
            }

            // Calculate pagination using the actual fuzzy matches.
            $total_items = count($similar_products);

            $total_pages = (int) ceil(
                $total_items / $per_page
            );

            // Return only the requested page.
            $offset = ($page - 1) * $per_page;

            $products = array_slice(
                $similar_products,
                $offset,
                $per_page
            );

            $used_fallback = !empty($similar_products);
        }

        if (empty($products)) {
            $response = [
                "success" => false,
                "error_code" => "PRODUCT_NOT_FOUND",
                "error" => ! empty($query)
                    ? sprintf(
                        'No exact products found for "%s".',
                        $query
                    )
                    : "No products found."
            ];

            set_transient(
                $cache_key,
                $response,
                5 * MINUTE_IN_SECONDS
            );

            return $response;
        }

        $data = [];
        foreach ($products as $product) {
            $terms = get_the_terms(
                $product->get_id(),
                'product_cat'
            );

            $categories = [];

            if (
                ! empty($terms) &&
                ! is_wp_error($terms)
            ) {

                foreach ($terms as $term) {

                    $categories[] =
                        $term->name;
                }
            }

            $image_id =
                $product->get_image_id();

            $image = $image_id
                ? wp_get_attachment_url(
                    $image_id
                )
                : null;

            $data[] = [
                "id" => $product->get_id(),
                "name" => $product->get_name(),
                "slug" => $product->get_slug(),
                "url" => get_permalink(
                    $product->get_id()
                ),

                "price" => $product->get_price(),
                "price_html" =>
                    $product->get_price_html(),

                "sku" => $product->get_sku(),

                "stock_status" =>
                    $product->get_stock_status(),

                "in_stock" =>
                    $product->is_in_stock(),

                "type" =>
                    $product->get_type(),

                "image" => $image,

                "rating" =>
                    $product->get_average_rating(),

                "categories" =>
                    $categories,
            ];
        }



        $did_you_mean = null;

        if (
            $used_fallback &&
            ! empty($similar_products)
        ) {

            // Always use the first overall fuzzy match,
            // regardless of the requested pagination page.
            $first_product_name = $similar_products[0]->get_name();

            if (
                strtolower($query) !==
                strtolower($first_product_name)
            ) {

                $did_you_mean = $first_product_name;
            }
        }

        $response = [
            'success' => true,
            'query' => $query,
            'did_you_mean' =>
                $did_you_mean,
            'products' => $data,
            'pagination' => [
                'current_page' =>
                    (int) $page,
                'per_page' =>
                    (int) $per_page,
                'total_items' =>
                    $total_items,
                'total_pages' =>
                    $total_pages,
                'has_next' =>
                    $page < $total_pages,
                'has_prev' =>
                    $page > 1,
            ]
        ];

        set_transient(
            $cache_key,
            $response,
            10 * MINUTE_IN_SECONDS
        );

        return $response;
    }

    public static function wc_get_product($params = [])
    {
        $check = self::check_woocommerce();

        if ($check !== true) {
            return $check;
        }

        // Product ID.
        $id = !empty($params['id'])
            ? absint($params['id'])
            : 0;

        // Product slug.
        $slug = !empty($params['slug'])
            ? strtolower(
                trim(
                    substr(
                        sanitize_title($params['slug']),
                        0,
                        80
                    )
                )
            )
            : '';

        $product = null;

        /*
         * Product lookup by ID.
         */
        if ($id > 0) {

            $post = get_post($id);

            if (
                $post &&
                $post->post_type === 'product' &&
                $post->post_status === 'publish'
            ) {
                $product = wc_get_product($post->ID);
            }
        }

        /*
         * Product lookup by slug.
         */
        if (!$product && !empty($slug)) {

            $post = get_page_by_path(
                $slug,
                OBJECT,
                'product'
            );

            if (
                $post &&
                $post->post_status === 'publish'
            ) {
                $product = wc_get_product($post->ID);
            }
        }

        /*
         * Product not found.
         */
        if (!$product) {

            return [
                'success' => false,
                'message' => 'Product not found.'
            ];
        }

        /*
         * Ensure product is publicly visible.
         */
        if (
            !$product->is_visible() ||
            !empty($product->get_post_password())
        ) {

            return [
                'success' => false,
                'message' => 'Product not found.'
            ];
        }

        /*
         * Cache using the resolved product ID.
         */
        $cache_key = 'webmcp_product_v2_' . $product->get_id();

        $cached = get_transient($cache_key);

        if (false !== $cached) {
            return $cached;
        }

        /*
         * Prepare product response.
         */
        $response = [
            'success' => true,
            'product' => [
                'id'                => $product->get_id(),
                'name'              => $product->get_name(),
                'slug'              => $product->get_slug(),
                'price'             => $product->get_price(),
                'regular_price'     => $product->get_regular_price(),
                'sale_price'        => $product->get_sale_price(),
                'stock_status'      => $product->get_stock_status(),

                'description'       => wp_strip_all_tags(
                    wp_trim_words(
                        $product->get_description(),
                        50
                    )
                ),

                'short_description' => $product->get_short_description(),

                'permalink'         => get_permalink(
                    $product->get_id()
                ),

                'image'             => $product->get_image_id()
                    ? wp_get_attachment_url($product->get_image_id())
                    : null,
            ],
        ];

        /*
         * Cache product response for 5 minutes.
         */
        set_transient(
            $cache_key,
            $response,
            5 * MINUTE_IN_SECONDS
        );

        return $response;
    }


    public static function wc_get_product_categories($params = [])
    {

        $check = self::check_woocommerce();
        if ($check !== true) {
            return $check;
        }

        $cache_key = 'webmcp_product_categories';

        $cached = get_transient($cache_key);

        if (false !== $cached) {
            return $cached;
        }


        $terms = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
        ]);

        if (is_wp_error($terms)) {
            return [
                "success" => false,
                "error" => $terms->get_error_message()
            ];
        }

        if (empty($terms)) {
            return [
                "success" => false,
                "error" => "No product categories found"
            ];
        }

        $result = [];

        foreach ($terms as $term) {

            $result[] = [
                "id"    => $term->term_id,
                "name"  => $term->name,
                "slug"  => $term->slug,
                "count" => $term->count,
                "parent" => $term->parent,
            ];
        }

        // return [
        //     "success" => true,
        //     "categories" => $result
        // ];

        $response = [
        "success" => true,
        "categories" => $result
        ];

        set_transient(
            $cache_key,
            $response,
            HOUR_IN_SECONDS
        );

        return $response;
    }

    public static function wc_get_products_by_category($params = [])
    {
        // Check WooCommerce availability.
        $check = self::check_woocommerce();

        if ($check !== true) {
            return $check;
        }

        // Validate category parameter.
        if (
            ! isset($params['category']) ||
            ! is_scalar($params['category'])
        ) {
            return [
                "success" => false,
                "error"   => "Category slug is required"
            ];
        }

        $category = sanitize_title(
            wp_unslash((string) $params['category'])
        );

        if (empty($category)) {
            return [
                "success" => false,
                "error"   => "Invalid category slug"
            ];
        }

        // Validate pagination parameters.
        $per_page = isset($params['per_page']) && is_scalar($params['per_page'])
            ? min(20, max(1, absint($params['per_page'])))
            : 5;

        $page = isset($params['page']) && is_scalar($params['page'])
            ? max(1, absint($params['page']))
            : 1;

        // Generate a unique cache key for category and pagination.
        $cache_key = 'webmcp_category_' . md5(
            $category . '_' . $page . '_' . $per_page
        );

        // Return cached response when available.
        $cached = get_transient($cache_key);

        if (false !== $cached) {
            return $cached;
        }

        // Fetch published products from the requested category.
        $args = [
            'status'   => 'publish',
            'limit'    => $per_page,
            'page'     => $page,
            'category' => [$category],
        ];

        $products = wc_get_products($args);

        if (is_wp_error($products) || ! is_array($products) || empty($products)) {
            return [
                "success" => false,
                "error"   => "No products found for this category"
            ];
        }

        $result = [];

        foreach ($products as $product) {

            // Skip invalid, hidden, or password-protected products.
            if (
                ! ($product instanceof WC_Product) ||
                ! $product->is_visible() ||
                ! empty($product->get_post_password())
            ) {
                continue;
            }

            // Retrieve product categories.
            $terms = get_the_terms(
                $product->get_id(),
                'product_cat'
            );

            $categories = [];

            if (! empty($terms) && ! is_wp_error($terms)) {
                foreach ($terms as $term) {
                    $categories[] = [
                        "id"   => $term->term_id,
                        "name" => $term->name,
                        "slug" => $term->slug,
                    ];
                }
            }

            // Retrieve product image.
            $image_id = $product->get_image_id();

            $image = $image_id
                ? wp_get_attachment_url($image_id)
                : null;

            // Build product response.
            $result[] = [
                "id"            => $product->get_id(),
                "name"          => $product->get_name(),
                "slug"          => $product->get_slug(),
                "price"         => $product->get_price(),
                "stock_status"  => $product->get_stock_status(),
                "link"           => get_permalink($product->get_id()),
                "image"          => $image,
                "categories"     => $categories
            ];
        }

        if (empty($result)) {
            return [
                "success" => false,
                "error"   => "No visible products found for this category"
            ];
        }

        $response = [
            "success"  => true,
            "products" => $result
        ];

        // Cache successful responses for 10 minutes.
        set_transient(
            $cache_key,
            $response,
            10 * MINUTE_IN_SECONDS
        );

        return $response;
    }

}
