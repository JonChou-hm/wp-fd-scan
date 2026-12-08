<?php
/**
 * All in One SEO (AIOSEO) Integration for Mira LLM Optimizer
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('mirallmopt_get_post_meta_description', 'mirallmopt_aioseo_get_post_meta_description', 10, 2);
function mirallmopt_aioseo_get_post_meta_description($meta_description, $post) {
    if (!function_exists('aioseo') || !is_object($post) || empty($post->ID)) {
        return $meta_description;
    }

    $aioseo = aioseo();
    if (!isset($aioseo->meta) || !isset($aioseo->meta->description) || !method_exists($aioseo->meta->description, 'getPostDescription')) {
        return $meta_description;
    }

    try {
        $desc = $aioseo->meta->description->getPostDescription($post);
    } catch (\Throwable $e) {
        return $meta_description;
    }

    $desc = is_string($desc) ? trim($desc) : '';
    if ($desc !== '') {
        return $desc;
    }

    return $meta_description;
}
