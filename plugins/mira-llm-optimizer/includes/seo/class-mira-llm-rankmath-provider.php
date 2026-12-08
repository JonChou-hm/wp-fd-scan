<?php
/**
 * Rank Math Sitemap Provider Integration Class
 */

if (!defined('ABSPATH')) {
    exit;
}

use RankMath\Sitemap\Providers\Provider;

class Mirallmopt_RankMath_Sitemap_Provider implements Provider {
    /**
     * Check if provider supports type
     */
    public function handles_type($type) {
        return 'mirallmopt' === $type;
    }

    /**
     * Get sitemap index links
     */
    public function get_index_links($max_entries) {
        $settings = get_option('mirallmopt_generator_settings', []);
        if (!empty($settings['allow_indexing'])) {
            $core = new Mirallmopt_Core();
            $placeholder = $core->get_llms_post();
            
            $lastmod_time = $placeholder ? get_post_modified_time('c', true, $placeholder) : current_time('c');

            return [
                [
                    'loc'     => class_exists('RankMath\Sitemap\Router') && method_exists('RankMath\Sitemap\Router', 'get_base_url') ? \RankMath\Sitemap\Router::get_base_url('llms-sitemap.xml') : home_url('llms-sitemap.xml'),
                    'lastmod' => $lastmod_time,
                ]
            ];
        }
        return [];
    }

    /**
     * Get sitemap entries
     */
    public function get_sitemap_links($type, $max_entries, $current_page) {
        $settings = get_option('mirallmopt_generator_settings', []);
        if (!empty($settings['allow_indexing'])) {
            $core = new Mirallmopt_Core();
            $placeholder = $core->get_llms_post();
            
            $lastmod_time = $placeholder ? get_post_modified_time('c', true, $placeholder) : current_time('c');

            return [
                [
                    'loc'        => home_url('/llms.txt'),
                    'lastmod'    => $lastmod_time,
                    'changefreq' => 'weekly',
                    'priority'   => 0.8
                ]
            ];
        }
        return [];
    }
}
