<?php
/**
 * WooCommerce DataLayer Initialization Class
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * DataLayer class
 */
class DataLayer
{
    /**
     * Constructor
     */
    public function __construct()
    {
        if (is_admin()) {
            return;
        }

        $enabled = get_option('ruxoseo_datalayer_enabled', true);
        if (!$enabled) {
            return;
        }

        add_action('wp_head', [$this, 'initialize_datalayer'], 0);
    }

    /**
     * Output dataLayer base script and page info in <head>
     *
     * @return void
     */
    public function initialize_datalayer()
    {
        $page_type = 'other';
        if (is_front_page()) {
            $page_type = 'home';
        } elseif (function_exists('is_product') && is_product()) {
            $page_type = 'product';
        } elseif (function_exists('is_cart') && is_cart()) {
            $page_type = 'cart';
        } elseif (function_exists('is_checkout') && is_checkout()) {
            $page_type = 'checkout';
        } elseif (is_archive()) {
            $page_type = 'archive';
        } elseif (is_single()) {
            $page_type = 'post';
        } elseif (is_page()) {
            $page_type = 'page';
        }

        $datalayer_data = [
            'page_type' => $page_type,
            'site_name' => get_bloginfo('name'),
        ];

        if (is_singular()) {
            $datalayer_data['post_id'] = get_the_ID();
            $datalayer_data['post_title'] = get_the_title();
        }

        if (is_search()) {
            $datalayer_data['search_query'] = get_search_query();
        }

        $json = wp_json_encode($datalayer_data);

        $inline = "window.dataLayer = window.dataLayer || [];\n"
            . "window.dataLayer.push(" . $json . ");";
        wp_register_script('ruxoseo-datalayer', false, [], RUXOSEO_VERSION, false);
        wp_enqueue_script('ruxoseo-datalayer');
        wp_add_inline_script('ruxoseo-datalayer', $inline, 'before');
    }
}
