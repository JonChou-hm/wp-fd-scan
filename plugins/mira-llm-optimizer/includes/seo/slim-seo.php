<?php
/**
 * Slim SEO Integration for Mira LLM Optimizer
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('mirallmopt_get_post_meta_description', 'mirallmopt_slim_seo_get_post_meta_description', 10, 2);
function mirallmopt_slim_seo_get_post_meta_description($meta_description, $post) {
    $slim = get_post_meta($post->ID, 'slim_seo', true);
    if (is_array($slim) && !empty($slim['description'])) {
        return $slim['description'];
    }
    return $meta_description;
}
