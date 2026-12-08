<?php
if (!defined('ABSPATH')) {
    exit;
}

// Register REST API Route
add_action('rest_api_init', function() {
    register_rest_route('sapientseo/v1', '/health', [
        'methods'  => 'GET',
        'callback' => 'sapient_seo_health_check',
        'permission_callback' => '__return_true' // No callback necessary - just a health check
    ]);
});

function sapient_seo_health_check() {
    return new WP_REST_Response(array('status' => 'all gouda!'), 200);
}

