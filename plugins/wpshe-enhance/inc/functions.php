<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Disable emojis
if(wpshe_enhance_state('disable_emoji')){
    function wpshe_disable_emojis() {
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('admin_print_scripts', 'print_emoji_detection_script');
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('admin_print_styles', 'print_emoji_styles');
        remove_filter('the_content_feed', 'wp_staticize_emoji');
        remove_filter('comment_text_rss', 'wp_staticize_emoji');
        remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
        add_filter('tiny_mce_plugins', 'wpshe_disable_emojis_tinymce');
        add_filter('wp_resource_hints', 'wpshe_disable_emojis_remove_dns_prefetch', 10, 2);
    }
    add_action('init', 'wpshe_disable_emojis');
    
    function wpshe_disable_emojis_tinymce($plugins) {
        if(is_array($plugins)) {
            return array_diff($plugins, array('wpemoji'));
        }
        return array();
    }
    
    function wpshe_disable_emojis_remove_dns_prefetch($urls, $relation_type) {
        if('dns-prefetch' === $relation_type) {
            $emoji_svg_url = apply_filters('emoji_svg_url', 'https://s.w.org/images/core/emoji/');
            $urls = array_diff($urls, array($emoji_svg_url));
        }
        return $urls;
    }
}

// Remove category base
if(wpshe_enhance_state('disable_category')){
    include_once (WPSHE_ENHANCE_PLUGIN_DIR.'inc/no-category.php');
}

// Disable Gutenberg
if(wpshe_enhance_state('disable_gutengbao')){
    add_filter('use_block_editor_for_post', '__return_false');
    add_filter('use_widgets_block_editor', '__return_false');
    add_action('wp_enqueue_scripts', function() {
        wp_dequeue_style('wp-block-library');
        wp_dequeue_style('wp-block-library-theme');
        wp_dequeue_style('wc-block-style');
    }, 100);
}

// Enable link manager
if(wpshe_enhance_state('enable_linkManager')){
    add_filter('pre_option_link_manager_enabled', '__return_true');
}

// Disable autosave and revisions
if(wpshe_enhance_state('disable_autosave_and_revision')){
    function wpshe_disable_autosave() {
        wp_deregister_script('autosave');
    }
    add_action('wp_print_scripts', 'wpshe_disable_autosave');

    function wpshe_disable_post_revisions($num, $post) {
        return 0;
    }
    add_filter('wp_revisions_to_keep', 'wpshe_disable_post_revisions', 10, 2);
}

// Disable auto thumbnails
if(wpshe_enhance_state('disable_autothumbnail')){
    function wpshe_disable_image_sizes($sizes) {
        unset($sizes['thumbnail']);
        unset($sizes['medium']);
        unset($sizes['large']);
        unset($sizes['medium_large']);
        unset($sizes['1536x1536']);
        unset($sizes['2048x2048']);
        return $sizes;
    }
    add_filter('intermediate_image_sizes_advanced', 'wpshe_disable_image_sizes');
    add_filter('big_image_size_threshold', '__return_false');
}

// Upload file rename
if(wpshe_enhance_state('enable_upload_rename')){
    function wpshe_upload_filter($file) {
        if(!is_admin()) {
            return $file;
        }
        
        $time = current_time('YmdHis');
        $file['name'] = $time . '-' . wp_unique_filename(
            dirname($file['name']),
            $file['name'],
            pathinfo($file['name'], PATHINFO_EXTENSION)
        );
        return $file;
    }
    add_filter('wp_handle_upload_prefilter', 'wpshe_upload_filter');
}

// Native lazy load images
if(wpshe_enhance_state('enable_lazyload')){
    function wpshe_add_lazyload($content) {
        if(is_admin() || is_feed() || is_preview()) {
            return $content;
        }
        
        // Add native lazy loading while preserving the original src as a safe fallback.
        $content = preg_replace_callback('/<img([^>]+)>/i', function($matches) {
            if(strpos($matches[1], 'data-lazy="false"') !== false) {
                return $matches[0];
            }
            
            $img = $matches[0];
            
            // Don't lazy load if already handled by another plugin.
            if(strpos($img, 'loading=') !== false || strpos($img, 'data-lazy-src') !== false) {
                return $img;
            }
            
            if(preg_match('/\ssrc=["\']([^"\']+)["\']/i', $img)) {
                $img = preg_replace('/\sloading=["\'][^"\']*["\']/i', '', $img);
                $img = preg_replace('/<img/i', '<img loading="lazy"', $img, 1);
            }

            return $img;
        }, $content);
        
        return $content;
    }
    add_filter('the_content', 'wpshe_add_lazyload', 99);
    add_filter('post_thumbnail_html', 'wpshe_add_lazyload', 99);
    add_filter('get_avatar', 'wpshe_add_lazyload', 99);
}

// Disable XML-RPC
if(wpshe_enhance_state('disable_xmlrpc')){
    add_filter('xmlrpc_enabled', '__return_false');
    add_filter('wp_headers', function($headers) {
        unset($headers['X-Pingback']);
        return $headers;
    });
    add_filter('pings_open', '__return_false');
    add_filter('pre_update_option_enable_xmlrpc', '__return_false');
    add_filter('pre_option_enable_xmlrpc', '__return_zero');
}

// Remove WordPress version
if(wpshe_enhance_state('hide_wp_version')){
    remove_action('wp_head', 'wp_generator');
    add_filter('the_generator', '__return_empty_string');
    
    function wpshe_remove_version_strings($src) {
        global $wp_version;
        $version_str = 'ver=' . $wp_version;
        if(strpos($src, $version_str) !== false) {
            $src = remove_query_arg('ver', $src);
        }
        return $src;
    }
    add_filter('style_loader_src', 'wpshe_remove_version_strings');
    add_filter('script_loader_src', 'wpshe_remove_version_strings');
}

// Database optimization
if(wpshe_enhance_state('optimize_database')){
    function wpshe_optimize_database() {
        global $wpdb;
        
        // Optimize tables
        $tables = $wpdb->get_results("SHOW TABLES LIKE '{$wpdb->prefix}%'");
        foreach($tables as $table) {
            $table_array = get_object_vars($table);
            $table_name = array_pop($table_array);
            $wpdb->query("OPTIMIZE TABLE {$table_name}");
        }
        
        // Clean up post revisions with a limit
        $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent IN (
            SELECT id FROM (
                SELECT id FROM {$wpdb->posts} WHERE post_type = 'post'
            ) tmp
        )");
        
        // Clean up auto drafts
        $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'");
        
        // Clean up deleted comments
        $wpdb->query("DELETE FROM {$wpdb->comments} WHERE comment_approved = 'trash'");
        
        // Clean up spam comments
        $wpdb->query("DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'");
        
        // Clean up orphaned post meta
        $wpdb->query("DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} wp ON wp.ID = pm.post_id WHERE wp.ID IS NULL");
        
        // Clean up orphaned comment meta
        $wpdb->query("DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL");
        
        // Clean up orphaned term relationships, preserving WordPress link manager categories.
        $wpdb->query("DELETE tr FROM {$wpdb->term_relationships} tr
            LEFT JOIN {$wpdb->posts} p ON tr.object_id = p.ID
            LEFT JOIN {$wpdb->links} l ON tr.object_id = l.link_id
            WHERE p.ID IS NULL AND l.link_id IS NULL");
    }
    
    // Schedule weekly cleanup if not already scheduled
    if(!wp_next_scheduled('wpshe_weekly_cleanup')) {
        wp_schedule_event(time(), 'weekly', 'wpshe_weekly_cleanup');
    }
    add_action('wpshe_weekly_cleanup', 'wpshe_optimize_database');
}

// Disable REST API for non-authenticated users
if(wpshe_enhance_state('disable_rest_api')){
    function wpshe_disable_rest_api($access) {
        if(!is_user_logged_in()) {
            return new WP_Error('rest_api_disabled', 'REST API is disabled for non-authenticated users.', array('status' => rest_authorization_required_code()));
        }
        return $access;
    }
    add_filter('rest_authentication_errors', 'wpshe_disable_rest_api');
}

// Enable WebP upload
if(wpshe_enhance_state('enable_webp_upload')){
    function wpshe_enable_webp_upload($mimes) {
        $mimes['webp'] = 'image/webp';
        return $mimes;
    }
    add_filter('upload_mimes', 'wpshe_enable_webp_upload');
    
    // Add WebP as a mime type
    function wpshe_enable_webp_mime_type($types) {
        $types['webp'] = 'image/webp';
        return $types;
    }
    add_filter('mime_types', 'wpshe_enable_webp_mime_type');
}

// Clean up header
if(wpshe_enhance_state('cleanup_header')){
    function wpshe_cleanup_header() {
        remove_action('wp_head', 'rsd_link');
        remove_action('wp_head', 'wlwmanifest_link');
        remove_action('wp_head', 'wp_generator');
        remove_action('wp_head', 'wp_shortlink_wp_head');
        remove_action('wp_head', 'feed_links', 2);
        remove_action('wp_head', 'feed_links_extra', 3);
        remove_action('wp_head', 'adjacent_posts_rel_link_wp_head');
        remove_action('wp_head', 'rest_output_link_wp_head');
        remove_action('wp_head', 'wp_oembed_add_discovery_links');
        remove_action('wp_head', 'wp_oembed_add_host_js');
    }
    add_action('init', 'wpshe_cleanup_header');
}

// Disable pingbacks
if(wpshe_enhance_state('disable_pingbacks')){
    function wpshe_disable_pingbacks(&$links) {
        foreach($links as $l => $link) {
            if(0 === strpos($link, get_option('home'))) {
                unset($links[$l]);
            }
        }
    }
    add_action('pre_ping', 'wpshe_disable_pingbacks');
    
    // Disable pingback XML-RPC method
    function wpshe_filter_xmlrpc_method($methods) {
        unset($methods['pingback.ping']);
        unset($methods['pingback.extensions.getPingbacks']);
        return $methods;
    }
    add_filter('xmlrpc_methods', 'wpshe_filter_xmlrpc_method');
}

// Disable dashboard widgets
if(wpshe_enhance_state('disable_dashboard_widgets')){
    function wpshe_disable_default_dashboard_widgets() {
        global $wp_meta_boxes;
        
        // Remove Welcome panel
        remove_action('welcome_panel', 'wp_welcome_panel');
        
        // Remove the rest of the dashboard widgets
        unset($wp_meta_boxes['dashboard']['normal']['core']['dashboard_right_now']);
        unset($wp_meta_boxes['dashboard']['normal']['core']['dashboard_activity']);
        unset($wp_meta_boxes['dashboard']['normal']['core']['dashboard_recent_comments']);
        unset($wp_meta_boxes['dashboard']['normal']['core']['dashboard_incoming_links']);
        unset($wp_meta_boxes['dashboard']['normal']['core']['dashboard_plugins']);
        unset($wp_meta_boxes['dashboard']['side']['core']['dashboard_quick_press']);
        unset($wp_meta_boxes['dashboard']['side']['core']['dashboard_recent_drafts']);
        unset($wp_meta_boxes['dashboard']['side']['core']['dashboard_primary']);
        unset($wp_meta_boxes['dashboard']['side']['core']['dashboard_secondary']);
        
        // Remove Site Health from dashboard
        remove_meta_box('dashboard_site_health', 'dashboard', 'normal');
    }
    add_action('wp_dashboard_setup', 'wpshe_disable_default_dashboard_widgets', 999);
}

// Enable cache headers
if(wpshe_enhance_state('enable_cache_headers')){
    function wpshe_add_cache_headers() {
        if(!is_user_logged_in() && !is_admin() && !is_customize_preview()) {
            $cache_time = YEAR_IN_SECONDS;
            header('Expires: '.gmdate('D, d M Y H:i:s', time() + $cache_time).' GMT');
            header('Cache-Control: public, max-age='.$cache_time);
            header('X-Frame-Options: SAMEORIGIN');
            header('X-Content-Type-Options: nosniff');
            header('X-XSS-Protection: 1; mode=block');
            header('Referrer-Policy: strict-origin-when-cross-origin');
        }
    }
    add_action('template_redirect', 'wpshe_add_cache_headers');
}
