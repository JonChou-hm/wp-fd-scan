<?php

if (!defined('ABSPATH')) {
    exit;
}

// File: includes/evqra-event-ajax.php

// EventQora REST API v1 is loaded here because this file is included by the main
// plugin bootstrap for every request. Keeping the API class separate avoids
// mixing REST concerns into the legacy AJAX handlers.
require_once EVQRA_PLUGIN_DIR . 'includes/rest/class-evqra-rest-serializer.php';
require_once EVQRA_PLUGIN_DIR . 'includes/rest/class-evqra-rest-api.php';

add_action('wp_ajax_evqra_filter_events', 'evqra_handle_ajax_event_filter');
add_action('wp_ajax_nopriv_evqra_filter_events', 'evqra_handle_ajax_event_filter');

function evqra_handle_ajax_event_filter() {
    check_ajax_referer('evqra_events_nonce', 'nonce');

    $paged = max(1, absint($_POST['page'] ?? 1));
    $category = sanitize_text_field(wp_unslash($_POST['category'] ?? ''));
    $venue = absint($_POST['venue'] ?? 0);
    $date = sanitize_text_field(wp_unslash($_POST['date'] ?? ''));
    $organizer = absint($_POST['organizer'] ?? 0);
    $keyword = sanitize_text_field(wp_unslash($_POST['keyword'] ?? ''));

    ob_start();
    evqra_render_event_list($paged, [
        'category' => $category,
        'venue' => $venue,
        'organizer' => $organizer,
        'date' => $date,
        'keyword' => $keyword,
    ]);
    echo wp_kses_post(ob_get_clean());
    wp_die();
}
