<?php
/**
 * Rank Math Integration for Mira LLM Optimizer
 */

if (!defined('ABSPATH')) {
    exit;
}

// Load Rank Math sitemap provider class
require_once MIRALLMOPT_PLUGIN_DIR . 'includes/seo/class-mira-llm-rankmath-provider.php';

/**
 * Register provider
 */
add_filter('rank_math/sitemap/providers', function($providers) {
    $providers['mirallmopt'] = new Mirallmopt_RankMath_Sitemap_Provider();
    return $providers;
});

/**
 * Clear Rank Math and Yoast cache
 */
add_action('mirallmopt_clear_seo_caches_rank_math', 'mirallmopt_clear_rankmath_cache');
add_action('mirallmopt_clear_seo_caches', 'mirallmopt_clear_rankmath_cache');

function mirallmopt_clear_rankmath_cache() {
    if (class_exists('\RankMath\Sitemap\Cache')) {
        \RankMath\Sitemap\Cache::invalidate_storage();
    }
}

/**
 * Exclude cache placeholder post type from Rank Math default sitemaps
 */
add_filter('rank_math/sitemap/exclude_post_type', function($exclude, $post_type) {
    if ($post_type === 'mirallmopt_txt') {
        return true;
    }
    return $exclude;
}, 20, 2);

/**
 * Pull post meta descriptions from Rank Math options
 */
add_filter('mirallmopt_get_post_meta_description', 'mirallmopt_rank_math_get_post_meta_description', 10, 2);
function mirallmopt_rank_math_get_post_meta_description($meta_description, $post) {
    if (class_exists('RankMath')) {
        if (class_exists('RankMath\Helper')) {
            $desc = RankMath\Helper::get_post_meta('description', $post->ID);
            if (!empty($desc)) {
                return $desc;
            }
        }
        if (class_exists('RankMath\Post\Post')) {
            return RankMath\Post\Post::get_meta('description', $post->ID);
        }
    }
    return $meta_description;
}

/**
 * Pull front page meta description from Rank Math site options
 */
add_filter('mirallmopt_get_site_meta_description', 'mirallmopt_rank_math_get_site_meta_description', 10);
function mirallmopt_rank_math_get_site_meta_description($site_description) {
    if (class_exists('RankMath')) {
        $rank_desc = get_option('rank_math_description');
        if ($rank_desc) {
            $site_description = $rank_desc;
        }
    }
    return $site_description;
}
