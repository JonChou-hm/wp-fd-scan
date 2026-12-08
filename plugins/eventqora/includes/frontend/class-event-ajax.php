<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Central calendar endpoint backed by the shared occurrence engine. */
add_action('wp_ajax_evqra_fetch_events', 'evqra_fetch_events');
add_action('wp_ajax_nopriv_evqra_fetch_events', 'evqra_fetch_events');

function evqra_fetch_events() {
    $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
    if (!$nonce || !wp_verify_nonce($nonce, 'evqra_events_nonce')) {
        wp_send_json_error(['message' => __('Invalid calendar request.', 'eventqora')], 403);
    }

    $timezone = EVQRA_Core::timezone();
    $range_start = isset($_REQUEST['start']) ? sanitize_text_field(wp_unslash($_REQUEST['start'])) : null;
    $range_end = isset($_REQUEST['end']) ? sanitize_text_field(wp_unslash($_REQUEST['end'])) : null;
    try {
        $start = $range_start ? new DateTime($range_start, $timezone) : new DateTime('first day of this month 00:00:00', $timezone);
        $end = $range_end ? new DateTime($range_end, $timezone) : (clone $start)->modify('+1 month');
    } catch (Exception $e) {
        wp_send_json_error(['message' => __('Invalid calendar date range.', 'eventqora')], 400);
    }

    $event_ids = [];
    $query_args = [
        'post_type' => 'evqra_event',
        'post_status' => 'publish',
        'posts_per_page' => 1000, // Hard cap anonymous calendar prefilter work; occurrence results are bounded separately.
        'fields' => 'ids',
        'no_found_rows' => true,
        'meta_query' => [[
            'key' => '_evqra_event_date',
            'value' => $end->format('Y-m-d'),
            'compare' => '<=',
            'type' => 'DATE',
        ]],
    ];
    if (!empty($_REQUEST['category'])) {
        $query_args['tax_query'] = [[
            'taxonomy' => 'evqra_event_category',
            'field' => 'slug',
            'terms' => sanitize_text_field(wp_unslash($_REQUEST['category'])),
        ]];
    }
    if (!empty($_REQUEST['organizer'])) {
        $query_args['meta_query'][] = [
            'key' => '_evqra_event_organizer_id',
            'value' => absint($_REQUEST['organizer']),
            'compare' => '=',
            'type' => 'NUMERIC',
        ];
    }

    if (!empty($_REQUEST['venue'])) {
        $query_args['meta_query'][] = [
            'key' => '_evqra_event_venue_id',
            'value' => absint($_REQUEST['venue']),
            'compare' => '=',
        ];
    }
    if (!empty($_REQUEST['search'])) {
        $query_args['s'] = sanitize_text_field(wp_unslash($_REQUEST['search']));
    }
    $ids_query = new WP_Query($query_args);
    $event_ids = array_map('absint', $ids_query->posts);

    $occurrences = EVQRA_Occurrence_Engine::query([
        'start' => $start,
        'end' => $end,
        'event_ids' => $event_ids,
        'limit' => 1000,
    ]);

    $events = [];
    foreach ($occurrences as $occurrence) {
        $id = absint($occurrence->event_id);
        $events[] = [
            'id' => $id . '-' . substr(md5($occurrence->occurrence_key), 0, 12),
            'event_id' => $id,
            'occurrence_key' => $occurrence->occurrence_key,
            'title' => get_the_title($id),
            'start' => $occurrence->start_local->format(DateTimeInterface::ATOM),
            'end' => $occurrence->end_local->format(DateTimeInterface::ATOM),
            'url' => get_permalink($id),
            'allDay' => !get_post_meta($id, '_evqra_event_time', true),
        ];
    }
    wp_send_json($events);
}
