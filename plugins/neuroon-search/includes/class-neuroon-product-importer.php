<?php
/**
 * Product Importer - Imports products from Neuroon to WooCommerce
 *
 * Creates products in WooCommerce based on Neuroon data.
 * Handles product creation, images, categories and sync records.
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Product_Importer {

    private static $importing = false;

    public static function is_importing() {
        return self::$importing;
    }

    /**
     * Import a single product from Neuroon to WooCommerce
     *
     * @param string $neuroon_id Product external ID in Neuroon
     * @param string $api_key API key
     * @param string $shop_id Shop ID
     * @return array {
     *     'success': bool,
     *     'product_id': int|null,
     *     'message': string
     * }
     */
    public static function import_product($neuroon_id, $api_key, $shop_id) {
        // 1. Fetch product data from Neuroon
        $product_data = self::fetch_neuroon_product($neuroon_id, $api_key, $shop_id);

        if (is_wp_error($product_data)) {
            return array(
                'success' => false,
                'product_id' => null,
                'message' => $product_data->get_error_message()
            );
        }

        // 2. Create WooCommerce product
        self::$importing = true;
        try {
            $wc_product_id = self::create_woocommerce_product($product_data);
        } finally {
            self::$importing = false;
        }

        if (is_wp_error($wc_product_id)) {
            return array(
                'success' => false,
                'product_id' => null,
                'message' => $wc_product_id->get_error_message()
            );
        }

        if (!is_wp_error($wc_product_id)) {
            set_transient('neuroon_syncing_from_api_' . $wc_product_id, 1, 30);
        }

        // 3. Create sync record
        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';
        $now = gmdate('Y-m-d H:i:s');

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
        $result = $wpdb->insert(
            $table_name,
            array(
                'product_id'       => $wc_product_id,
                'status'           => 'SYNCED',
                'has_changes'      => 0,
                'last_synced_at'   => $now,
                'last_modified_at' => $now,
            ),
            array('%d', '%s', '%d', '%s', '%s')
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

        if ($result === false && !empty($wpdb->last_error)) {
            neuroon_log("Neuroon: Failed to create sync record for product {$wc_product_id}: " . $wpdb->last_error);
        }

        return array(
            'success' => true,
            'product_id' => $wc_product_id,
            /* translators: %s: imported product name */
            'message' => sprintf( esc_html__('Product "%s" imported successfully', 'neuroon-search'), $product_data['name'])
        );
    }

    /**
     * Import multiple products from Neuroon
     *
     * @param array $neuroon_ids Array of external IDs
     * @param string $api_key API key
     * @param string $shop_id Shop ID
     * @return array {
     *     'imported': int,
     *     'errors': array
     * }
     */
    public static function import_batch($neuroon_ids, $api_key, $shop_id) {
        $imported = 0;
        $errors = array();

        foreach ($neuroon_ids as $neuroon_id) {
            $result = self::import_product($neuroon_id, $api_key, $shop_id);

            if ($result['success']) {
                $imported++;
            } else {
                $errors[] = array(
                    'neuroon_id' => $neuroon_id,
                    'message' => $result['message']
                );
            }
        }

        return array(
            'imported' => $imported,
            'errors' => $errors
        );
    }

    /**
     * Fetch product data from Neuroon API
     *
     * @param string $neuroon_id External ID
     * @param string $api_key API key
     * @param string $shop_id Shop ID
     * @return array|WP_Error Product data or error
     */
    public static function fetch_neuroon_product($neuroon_id, $api_key, $shop_id) {
        $endpoint = neuroon_get_api_url() . '/plugin/shops/' . rawurlencode($shop_id) . '/products/' . rawurlencode($neuroon_id);

        $response = Neuroon_Rate_Limit_Handler::request(
            $endpoint,
            array(
                'method' => 'GET',
                'headers' => array(
                    'X-Shop-API-Key' => $api_key,
                    'Origin' => get_site_url(),
                    'Accept' => 'application/json',
                ),
                'timeout' => 30,
            ),
            'product-import'
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            return new WP_Error(
                'api_error',
                /* translators: %d: HTTP status code returned by the API */
                sprintf( esc_html__('Error fetching product from Neuroon (code %d)', 'neuroon-search'), $status_code)
            );
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (!is_array($data)) {
            return new WP_Error('parse_error', __('Error parsing Neuroon response', 'neuroon-search'));
        }

        return $data;
    }

    /**
     * Create WooCommerce product from Neuroon data
     *
     * @param array $neuroon_data Product data from Neuroon
     * @return int|WP_Error Product ID or error
     */
    private static function create_woocommerce_product($neuroon_data) {
        if (!class_exists('WC_Product')) {
            return new WP_Error('woocommerce_missing', __('WooCommerce is not installed', 'neuroon-search'));
        }

        // Create product object
        $product = new WC_Product_Simple();

        // Set basic fields
        $product->set_name(isset($neuroon_data['name']) ? sanitize_text_field($neuroon_data['name']) : '');
        $product->set_description(isset($neuroon_data['description']) ? wp_kses_post($neuroon_data['description']) : '');
        $product->set_short_description(isset($neuroon_data['shortDescription']) ? wp_kses_post($neuroon_data['shortDescription']) : '');

        // Set price
        if (isset($neuroon_data['price'])) {
            $product->set_regular_price($neuroon_data['price']);
            $product->set_price($neuroon_data['price']);
        }

        // Set stock
        if (isset($neuroon_data['stock'])) {
            $product->set_stock_quantity($neuroon_data['stock']);
            $product->set_manage_stock(true);
            $product->set_stock_status($neuroon_data['stock'] > 0 ? 'instock' : 'outofstock');
        }

        // Set SKU if available
        if (isset($neuroon_data['sku']) && !empty($neuroon_data['sku'])) {
            $product->set_sku($neuroon_data['sku']);
        }

        // Set status
        $product->set_status('publish');

        // Save product
        $product_id = $product->save();

        if (!$product_id) {
            return new WP_Error('create_failed', __('Failed to create product in WooCommerce', 'neuroon-search'));
        }

        // Handle image if available
        if (isset($neuroon_data['imageUrl']) && !empty($neuroon_data['imageUrl'])) {
            self::set_product_image($product_id, $neuroon_data['imageUrl']);
        }

        // Handle categories if available
        if (isset($neuroon_data['category']) && !empty($neuroon_data['category'])) {
            self::set_product_category($product_id, $neuroon_data['category']);
        }

        return $product_id;
    }

    // NOTE: update_woocommerce_product() was removed in v3.0.0
    // The plugin now uses unidirectional sync (WooCommerce → Neuroon only)
    // WooCommerce is always the source of truth for product data.

    /**
     * Set product image from URL
     *
     * @param int $product_id Product ID
     * @param string $image_url Image URL
     * @return int|bool Attachment ID or false on failure
     */
    private static function set_product_image($product_id, $image_url) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        // Download image to temp file
        $temp_file = download_url($image_url);

        if (is_wp_error($temp_file)) {
            return false;
        }

        // Prepare file array
        $file_array = array(
            'name' => basename($image_url),
            'tmp_name' => $temp_file
        );

        // Upload to media library
        $attachment_id = media_handle_sideload($file_array, $product_id);

        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- removing our own temp upload file at a known path; WP_Filesystem adds no safety here
        @unlink($temp_file);

        if (is_wp_error($attachment_id)) {
            return false;
        }

        // Set as product featured image
        set_post_thumbnail($product_id, $attachment_id);

        return $attachment_id;
    }

    /**
     * Set product category
     *
     * @param int $product_id Product ID
     * @param string $category_name Category name
     * @return void
     */
    private static function set_product_category($product_id, $category_name) {
        $term = get_term_by('name', $category_name, 'product_cat');

        if (!$term) {
            // Create category if doesn't exist
            $term_data = wp_insert_term($category_name, 'product_cat');

            if (is_wp_error($term_data)) {
                return;
            }

            $term_id = $term_data['term_id'];
        } else {
            $term_id = $term->term_id;
        }

        // Assign category to product
        wp_set_object_terms($product_id, array($term_id), 'product_cat');
    }
}
