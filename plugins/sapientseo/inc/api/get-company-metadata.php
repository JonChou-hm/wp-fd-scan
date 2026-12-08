<?php

if (!defined('ABSPATH')) {
    exit;
}


// Register REST API Route
add_action('rest_api_init', function() {
    register_rest_route('sapientseo/v1', '/metadata', [
        'methods'  => 'GET',
        'callback' => 'sapient_seo_get_site_metadata',
        'permission_callback' => function ($request) {
            return sapient_seo_api_key_permission($request);
        }
    ]);
});

// Permission callback: Validate API Key
function sapient_seo_get_site_metadata() {
    return rest_ensure_response([
        'site_name'        => get_bloginfo('name'),
        'site_description' => get_bloginfo('description'),
        'site_url'         => get_home_url(),
        'favicon_url'      => get_site_icon_url() ?: get_template_directory_uri() . '/favicon.ico',
        'admin_email'      => get_option('admin_email'),
        'language'         => get_locale(),
        'theme'            => wp_get_theme()->get('Name'),
        'theme_version'    => wp_get_theme()->get('Version'),
    ]);
}