<?php
/**
 * Image Optimizer Class
 *
 * @package RuxoSEO\Generators
 * @since 16.1.0
 */

namespace RuxoSEO\Generators;



if (!defined('ABSPATH')) {
    exit;
}

/**
 * Image Optimizer class
 *
 * Optimizes product images with SEO-friendly ALT text and titles
 */
class Image_Optimizer
{


    /**
     * Constructor
     */
    public function __construct()
    {


        // Hook into product save
        add_action('save_post_product', [$this, 'optimize_product_images'], 20, 1);
    }

    /**
     * Optimize product images
     *
     * @param int $product_id Product ID
     * @param string $focus_keyword Optional focus keyword
     * @return void
     */
    public function optimize_product_images($product_id, $focus_keyword = '')
    {
        $product = wc_get_product($product_id);

        if (!$product) {
            return;
        }

        if (empty($focus_keyword)) {
            $focus_keyword = get_post_meta($product_id, '_ruxoseo_focus_keyword', true);
        }

        // Get product images
        $image_ids = $this->get_product_image_ids($product);

        if (empty($image_ids)) {
            return;
        }

        // Optimize each image
        foreach ($image_ids as $image_id) {
            $this->optimize_image($image_id, $product, $focus_keyword);
        }
    }

    /**
     * Force optimize all images with keyword
     *
     * @param int $product_id Product ID
     * @param string $focus_keyword Focus Keyword
     * @return void
     */
    public function force_optimize($product_id, $focus_keyword)
    {
        $product = wc_get_product($product_id);
        if (!$product) {
            return;
        }

        $image_ids = $this->get_product_image_ids($product);
        foreach ($image_ids as $image_id) {
            delete_post_meta($image_id, '_ruxoseo_optimized');
            $this->optimize_image($image_id, $product, $focus_keyword);
        }
    }

    /**
     * Get product image IDs
     *
     * @param \WC_Product $product Product object
     * @return array Image IDs
     */
    private function get_product_image_ids($product)
    {
        $image_ids = [];

        // Main image
        if ($product->get_image_id()) {
            $image_ids[] = $product->get_image_id();
        }

        // Gallery images
        $gallery_ids = $product->get_gallery_image_ids();
        if (!empty($gallery_ids)) {
            $image_ids = array_merge($image_ids, $gallery_ids);
        }

        return $image_ids;
    }

    /**
     * Optimize single image
     *
     * @param int $image_id Image ID
     * @param \WC_Product $product Product object
     * @param string $focus_keyword Optional focus keyword
     * @return void
     */
    private function optimize_image($image_id, $product, $focus_keyword = '')
    {
        // Check if already optimized (unless forced before calling this)
        $optimized = get_post_meta($image_id, '_ruxoseo_optimized', true);
        if ($optimized) {
            return;
        }

        // Generate ALT text
        $alt_text = $this->generate_alt_text($image_id, $product, $focus_keyword);

        // Generate title
        $title = $this->generate_title($image_id, $product, $focus_keyword);

        // Update image meta
        update_post_meta($image_id, '_wp_attachment_image_alt', $alt_text);

        wp_update_post([
            'ID' => $image_id,
            'post_title' => $title
        ]);

        // Mark as optimized
        update_post_meta($image_id, '_ruxoseo_optimized', current_time('mysql'));
    }

    /**
     * Generate ALT text for image
     *
     * @param int $image_id Image ID
     * @param \WC_Product $product Product object
     * @param string $focus_keyword Optional focus keyword
     * @return string ALT text
     */
    private function generate_alt_text($image_id, $product, $focus_keyword = '')
    {
        $base_text = $focus_keyword ? $focus_keyword : $product->get_name();

        $categories = wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'names']);
        $category = !empty($categories) ? $categories[0] : '';

        // Template-based ALT text
        $alt_text = $base_text;

        // Add variation if multiple images
        $image_ids = $this->get_product_image_ids($product);
        $image_index = array_search($image_id, $image_ids);

        if ($image_index > 0) {
            $variations = ['vedere laterală', 'detaliu', 'perspectivă', 'imagine ' . ($image_index + 1)];
            $alt_text .= ' - ' . $variations[min($image_index - 1, count($variations) - 1)];
        }

        if ($category) {
            $alt_text .= ' | ' . $category;
        }

        return $alt_text;
    }

    /**
     * Generate title for image
     *
     * @param int $image_id Image ID
     * @param \WC_Product $product Product object
     * @param string $focus_keyword Optional focus keyword
     * @return string Title
     */
    private function generate_title($image_id, $product, $focus_keyword = '')
    {
        $base_text = $focus_keyword ? $focus_keyword : $product->get_name();

        // Get image index
        $image_ids = $this->get_product_image_ids($product);
        $image_index = array_search($image_id, $image_ids);

        if ($image_index === 0) {
            return $base_text . ' - Imagine Principală';
        } else {
            return $base_text . ' - Imagine ' . ($image_index + 1);
        }
    }

    /**
     * Regenerate all product images
     *
     * @param int $product_id Product ID
     * @return void
     */
    public function regenerate_all($product_id)
    {
        $product = wc_get_product($product_id);

        if (!$product) {
            return;
        }

        $image_ids = $this->get_product_image_ids($product);

        foreach ($image_ids as $image_id) {
            // Remove optimized flag to force regeneration
            delete_post_meta($image_id, '_ruxoseo_optimized');
            $this->optimize_image($image_id, $product);
        }
    }
}
