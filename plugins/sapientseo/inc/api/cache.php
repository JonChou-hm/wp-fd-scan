<?php
if (!defined('ABSPATH')) exit;

add_action('rest_api_init', function () {
    register_rest_route('sapientseo/v1', '/check-cache-headers', [
        'methods'  => 'GET',
        'callback' => 'sapient_seo_check_cache_headers',
        'permission_callback' => fn($request) => sapient_seo_api_key_permission($request),
    ]);
});

function sapient_seo_check_cache_headers() {
    $asset_urls = [];

    global $wp_scripts, $wp_styles;
    foreach ([$wp_styles, $wp_scripts] as $group) {
        if (!empty($group->registered)) {
            foreach ($group->registered as $item) {
                if (!empty($item->src) && str_starts_with($item->src, 'http')) {
                    $asset_urls[] = $item->src;
                }
            }
        }
    }

    $recent_image = get_posts([
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'posts_per_page' => 1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'fields'         => 'ids'
    ]);
    if ($recent_image) {
        $url = wp_get_attachment_url($recent_image[0]);
        if ($url) $asset_urls[] = $url;
    }

    $asset_urls = array_slice($asset_urls, 0, 5);

    $bad_count = 0;
    $results = [];

    foreach ($asset_urls as $url) {
        $response = wp_remote_head($url);
        $issues = [];
        $status = 'ok';
        $cache = '';

        if (!is_wp_error($response)) {
            $headers = wp_remote_retrieve_headers($response);
            $cache = $headers['cache-control'] ?? '';

            if (!$cache) $issues[] = 'Missing Cache-Control header';
            if (preg_match('/max-age=(\d+)/', $cache, $matches)) {
                if ((int)$matches[1] < 86400) $issues[] = 'max-age < 1 day';
            } else {
                $issues[] = 'No max-age set';
            }

            if (!str_contains($cache, 'public')) $issues[] = 'Missing "public"';
            if (!str_contains($cache, 'immutable')) $issues[] = 'Missing "immutable"';
        } else {
            $issues[] = 'HEAD request failed';
        }

        if (!empty($issues)) {
            $bad_count++;
            $status = 'bad';
        }

        $results[] = [
            'url' => $url,
            'status' => $status,
            'issues' => $issues,
            'cache_control' => $cache,
        ];
    }

    return new WP_REST_Response([
        'needsCaching' => $bad_count >= 2,
        'assets'       => $results,
    ], 200);
}