<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adds a dashboard widget to display upcoming events and export to CSV with filters.
 */
class EVQRA_Event_Dashboard_Widget {

    public function __construct() {
        add_action('wp_dashboard_setup', [$this, 'register_widget']);
        add_action('admin_post_evqra_export_events_csv', [$this, 'export_csv']);
    }

    public function register_widget() {
        wp_add_dashboard_widget(
            'evqra_event_dashboard_widget',
            __('Upcoming Events', 'eventqora'),
            [$this, 'render_widget']
        );
    }

    public function render_widget() {
        $query = new WP_Query([
            'post_type'      => 'evqra_event',
            'posts_per_page' => 5,
            'meta_key'       => '_evqra_event_date',
            'orderby'        => 'meta_value',
            'order'          => 'ASC',
            'meta_query'     => [[
                'key'     => '_evqra_event_date',
                'value'   => wp_date('Y-m-d'),
                'compare' => '>=',
                'type'    => 'DATE'
            ]]
        ]);

        $total_events = wp_count_posts('evqra_event')->publish;

        /* translators: %d is the total number of published events. */
        echo '<p><strong>' . sprintf(esc_html__('Total Events: %d', 'eventqora'), absint($total_events)) . '</strong></p>';

        if ($query->have_posts()) {
            echo '<ul>';
            while ($query->have_posts()) {
                $query->the_post();
                $id   = get_the_ID();
                $date = get_post_meta($id, '_evqra_event_date', true);
                $time = get_post_meta($id, '_evqra_event_time', true);
                $edit = get_edit_post_link();

                $is_featured = get_post_meta($id, '_evqra_event_featured', true) === '1';
                $repeat_type = get_post_meta($id, '_evqra_event_repeat_type', true);

                echo '<li>';
                echo '<strong>' . esc_html(get_the_title()) . '</strong>';
                if ($is_featured) echo ' <span style="color:#d54e21;">★</span>';
                if ($repeat_type && $repeat_type !== 'none') echo ' <span style="color:#0073aa;">↻</span>';

                echo '<br>' . esc_html($date . ' ' . $time) . '<br>';
                echo '<a href="' . esc_url(get_permalink()) . '" target="_blank">' . esc_html__('View', 'eventqora') . '</a> | ';
                echo '<a href="' . esc_url($edit) . '">' . esc_html__('Edit', 'eventqora') . '</a>';
                echo '</li><hr>';
            }
            echo '</ul>';
        } else {
            echo '<p>' . esc_html__('No upcoming events found.', 'eventqora') . '</p>';
        }
        wp_reset_postdata();

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top: 15px;">';
        echo '<input type="hidden" name="action" value="evqra_export_events_csv" />';
        wp_nonce_field('evqra_export_events_csv', 'evqra_export_events_nonce');
        echo '<label for="evqra_export_range">' . esc_html__('Export range:', 'eventqora') . '</label> ';
        echo '<select name="range" id="evqra_export_range">';
        echo '<option value="all">' . esc_html__('All Events', 'eventqora') . '</option>';
        echo '<option value="upcoming">' . esc_html__('Upcoming Only', 'eventqora') . '</option>';
        echo '<option value="month">' . esc_html__('This Month', 'eventqora') . '</option>';
        echo '</select> ';
        submit_button(__('Export Events to CSV', 'eventqora'), 'secondary', 'submit', false);
        echo '</form>';
    }

    public function export_csv() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized.', 'eventqora'), '', ['response' => 403]);
        }

        if (!check_admin_referer('evqra_export_events_csv', 'evqra_export_events_nonce')) {
            wp_die(esc_html__('Security check failed.', 'eventqora'), '', ['response' => 403]);
        }
        $range = sanitize_key($_POST['range'] ?? 'all');
        if (!in_array($range, ['all','upcoming','month'], true)) $range = 'all';

        $args = [
            'post_type'      => 'evqra_event',
            'posts_per_page' => -1,
            'orderby'        => 'meta_value',
            'meta_key'       => '_evqra_event_date',
            'order'          => 'ASC'
        ];

        if ($range === 'upcoming') {
            $args['meta_query'] = [[
                'key'     => '_evqra_event_date',
                'value'   => wp_date('Y-m-d'),
                'compare' => '>=',
                'type'    => 'DATE'
            ]];
        } elseif ($range === 'month') {
            $args['meta_query'] = [[
                'key'     => '_evqra_event_date',
                'value'   => [wp_date('Y-m-01'), wp_date('Y-m-t')],
                'compare' => 'BETWEEN',
                'type'    => 'DATE'
            ]];
        }

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="events.csv"');

        $out = new SplFileObject('php://output', 'w');
        $out->fputcsv( ['Title', 'Date', 'Time', 'Location', 'Latitude', 'Longitude', 'Featured', 'Recurring', 'Categories']);

        $events = new WP_Query($args);

        while ($events->have_posts()) {
            $events->the_post();
            $id = get_the_ID();
            $venue_id = absint(get_post_meta($id, '_evqra_event_venue_id', true));
            $location_parts = [];

            if ($venue_id && get_post_type($venue_id) === 'evqra_venue') {
                $location_parts = [
                    get_the_title($venue_id),
                    get_post_meta($venue_id, '_evqra_venue_address', true),
                    get_post_meta($venue_id, '_evqra_venue_city', true),
                    get_post_meta($venue_id, '_evqra_venue_state', true),
                    get_post_meta($venue_id, '_evqra_venue_postal_code', true),
                    get_post_meta($venue_id, '_evqra_venue_country', true),
                ];
            }

            $location = implode(', ', array_filter($location_parts, static function ($part) {
                return is_scalar($part) && trim((string) $part) !== '';
            }));
            $latitude = $venue_id ? get_post_meta($venue_id, '_evqra_venue_lat', true) : '';
            $longitude = $venue_id ? get_post_meta($venue_id, '_evqra_venue_lng', true) : '';
            $categories = implode(', ', wp_get_post_terms($id, 'evqra_event_category', ['fields' => 'names']));

            fputcsv($out, [
                get_the_title(),
                get_post_meta($id, '_evqra_event_date', true),
                get_post_meta($id, '_evqra_event_time', true),
                $location,
                $latitude,
                $longitude,
                get_post_meta($id, '_evqra_event_featured', true),
                get_post_meta($id, '_evqra_event_repeat_type', true),
                $categories,
            ]);
        }

        unset($out);
        wp_reset_postdata();
        exit;
    }
}

new EVQRA_Event_Dashboard_Widget();