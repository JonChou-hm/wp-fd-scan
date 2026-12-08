<?php
if (!defined('ABSPATH')) exit;
add_action('init', function(){
    $opts = rankstorm_options();
    if (empty($opts['audit_disable_third_social'])) return;
    add_filter('wpseo_frontend_presenters', '__return_empty_array', 9999);
    remove_all_actions('wpseo_head');
    remove_all_actions('rank_math/head');
    remove_all_actions('aioseo/head');
    remove_all_actions('the_seo_framework_head');
    add_filter('jetpack_enable_open_graph', '__return_false', 99);
    remove_action('wp_head', 'seopress_social_og', 1);
    remove_action('wp_head', 'seopress_social_twitter_card', 1);
}, 1);
