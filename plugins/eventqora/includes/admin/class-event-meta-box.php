<?php

if (!defined('ABSPATH')) {
    exit;
}

class EVQRA_Event_Meta_Box {
    public function __construct() {
        add_action('edit_form_after_editor', [$this, 'render_event_settings_after_editor']);
        add_action('add_meta_boxes', [$this, 'add_meta_box']);
        add_action('save_post_evqra_event', [$this, 'save_event_meta']);
    }

    /**
     * Render EventQora settings immediately after the native WordPress editor.
     *
     * @param WP_Post $post Current post object.
     * @return void
     */
    public function render_event_settings_after_editor($post) {
        if (!($post instanceof WP_Post) || 'evqra_event' !== $post->post_type) {
            return;
        }

        echo '<div id="evqra_event_meta_box" class="evqra-event-settings-panel">';
        $this->render_event_meta_box($post);
        echo '</div>';
    }

    public function add_meta_box() {
        add_meta_box(
            'evqra_event_venue_box',
            __('Event Venue', 'eventqora'),
            [$this, 'render_event_venue'],
            'evqra_event',
            'side',
            'default'
        );

        add_meta_box(
            'evqra_event_organizer_box',
            __('Event Organizer', 'eventqora'),
            [$this, 'render_event_organizer'],
            'evqra_event',
            'side',
            'default'
        );
    }

    public function render_event_meta_box($post) {
        wp_nonce_field('evqra_event_meta_nonce', 'evqra_event_meta_nonce');
        $meta = fn($key, $default = '') => esc_attr(get_post_meta($post->ID, $key, true) ?: $default);
        $raw_ticket_data = get_post_meta($post->ID, '_evqra_ticket_data', true);
        $ticket_data = is_string($raw_ticket_data) ? json_decode($raw_ticket_data, true) : [];
        ?>

        <div class="evqra-event-settings-heading">
            <h2><?php esc_html_e('EventQora Event Settings', 'eventqora'); ?></h2>
            <p><?php esc_html_e('Configure the schedule, bookings, visibility, gallery and tickets for this event.', 'eventqora'); ?></p>
        </div>

        <div id="evqra-event-tabs">
            <ul class="evqra-tabs-nav horizontal-tabs">
                <li><a href="#evqra-tab-basic"><span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e('Basic Settings', 'eventqora'); ?></a></li>
                <li><a href="#evqra-tab-booking"><span class="dashicons dashicons-tickets-alt"></span> <?php esc_html_e('Booking Settings', 'eventqora'); ?></a></li>
                <li><a href="#evqra-tab-visibility"><span class="dashicons dashicons-visibility"></span> <?php esc_html_e('Visibility & Notes', 'eventqora'); ?></a></li>
                <li><a href="#evqra-tab-gallery"><span class="dashicons dashicons-format-gallery"></span> <?php esc_html_e('Gallery', 'eventqora'); ?></a></li>
                <li><a href="#evqra-tab-tickets"><span class="dashicons dashicons-tickets"></span> <?php esc_html_e('Tickets', 'eventqora'); ?></a></li>
                <?php do_action('evqra_event_editor_tabs_nav', $post); ?>
            </ul>

            <?php include plugin_dir_path(__FILE__) . 'tabs/tab-basic.php'; ?>
            <?php include plugin_dir_path(__FILE__) . 'tabs/tab-booking.php'; ?>
            <?php include plugin_dir_path(__FILE__) . 'tabs/tab-visibility.php'; ?>
            <?php include plugin_dir_path(__FILE__) . 'tabs/tab-gallery.php'; ?>
            <?php include plugin_dir_path(__FILE__) . 'tabs/tab-tickets.php'; ?>
            <?php do_action('evqra_event_editor_tabs', $post); ?>

        </div>

        <?php
    }
    public function render_event_venue($post) {
        $selected = get_post_meta($post->ID, '_evqra_event_venue_id', true);
        $venues = get_posts([
            'post_type' => 'evqra_venue',
            'post_status' => 'publish',
            'numberposts' => -1
        ]);

        echo '<select name="evqra_event_venue_id" class="evqra-input">';
        echo '<option value="">' . esc_html__('-- Select Event Venue --', 'eventqora') . '</option>';
        foreach ($venues as $venue) {
            printf(
                '<option value="%d" %s>%s</option>',
                esc_attr($venue->ID),
                selected($selected, $venue->ID, false),
                esc_html($venue->post_title)
            );
        }
        echo '</select>';
    }
    public function render_event_organizer($post) {
        $selected = absint(get_post_meta($post->ID, '_evqra_event_organizer_id', true));
        $organizers = get_posts([
            'post_type' => 'evqra_organizer',
            'post_status' => 'publish',
            'posts_per_page' => 100,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);

        echo '<label class="screen-reader-text" for="evqra_event_organizer_id">' . esc_html__('Event Organizer', 'eventqora') . '</label>';
        echo '<select name="evqra_event_organizer_id" id="evqra_event_organizer_id" class="widefat">';
        echo '<option value="">' . esc_html__('— Select organizer —', 'eventqora') . '</option>';
        foreach ($organizers as $organizer) {
            printf('<option value="%d" %s>%s</option>', absint($organizer->ID), selected($selected, $organizer->ID, false), esc_html($organizer->post_title));
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__('Organizers are reusable across events and have their own public profile.', 'eventqora') . '</p>';
    }

    public function save_event_meta($post_id) {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;

        $nonce = isset($_POST['evqra_event_meta_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['evqra_event_meta_nonce']))
            : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'evqra_event_meta_nonce')) return;
        if (!current_user_can('edit_post', $post_id)) return;

        $previous_occurrence_hash = class_exists('EVQRA_Occurrence_Engine') ? EVQRA_Occurrence_Engine::event_source_hash($post_id) : '';

        $fields = [
            '_evqra_event_date', '_evqra_event_time', '_evqra_event_end_date', '_evqra_event_end_time', '_evqra_event_timezone', '_evqra_event_all_day',
            '_evqra_event_featured', '_evqra_booking_mode', '_evqra_booking_start', '_evqra_booking_end',
            '_evqra_allow_cancellation', '_evqra_hide_on_calendar', '_evqra_hide_on_widget',
            '_evqra_event_note', '_evqra_event_gallery'
        ];

        foreach ($fields as $field) {
            $key = str_replace('_evqra_', 'evqra_', $field);
            $value = filter_input(INPUT_POST, $key, FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
            if (in_array($field, ['_evqra_event_featured', '_evqra_event_all_day', '_evqra_allow_cancellation', '_evqra_hide_on_calendar', '_evqra_hide_on_widget'], true)) {
                $value = isset($_POST[$key]) ? '1' : '0';
            } elseif (in_array($field, ['_evqra_booking_start', '_evqra_booking_end'], true)) {
                $value = EVQRA_Core::sanitize_datetime_local($value);
            } elseif ($field === '_evqra_event_timezone') {
                $value = sanitize_text_field($value);
                $value = in_array($value, timezone_identifiers_list(), true) ? $value : wp_timezone_string();
            } elseif (in_array($field, ['_evqra_event_date', '_evqra_event_end_date'], true)) {
                $value = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
            } elseif (in_array($field, ['_evqra_event_time', '_evqra_event_end_time'], true)) {
                $value = preg_match('/^\d{2}:\d{2}$/', $value) ? $value : '';
            } else {
                $value = sanitize_text_field($value);
            }
            update_post_meta($post_id, $field, $value);
        }

        $gallery = filter_input(INPUT_POST, 'evqra_event_gallery', FILTER_SANITIZE_SPECIAL_CHARS);
        if (null !== $gallery && false !== $gallery) {
            update_post_meta($post_id, '_evqra_event_gallery', sanitize_text_field($gallery));
        }

        $venue_id = filter_input(INPUT_POST, 'evqra_event_venue_id', FILTER_SANITIZE_NUMBER_INT);
        if (null !== $venue_id && false !== $venue_id) {
            update_post_meta($post_id, '_evqra_event_venue_id', absint($venue_id));
        }

        $organizer_id = filter_input(INPUT_POST, 'evqra_event_organizer_id', FILTER_SANITIZE_NUMBER_INT);
        if (null !== $organizer_id && false !== $organizer_id) {
            update_post_meta($post_id, '_evqra_event_organizer_id', absint($organizer_id));
        }

        $tickets_input = filter_input(INPUT_POST, 'evqra_tickets', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY);
        if (is_array($tickets_input)) {
            $ticket_data = [];

            foreach ($tickets_input as $cat_index => $category) {
                if (!is_array($category)) {
                    continue;
                }

                $cat_name = sanitize_text_field($category['category_name'] ?? '');
                $types = [];

                if (!empty($category['types']) && is_array($category['types'])) {
                    foreach ($category['types'] as $type) {
                        if (!is_array($type)) {
                            continue;
                        }

                        $types[] = [
                            'key'        => sanitize_key($type['key'] ?? ('ticket-' . $cat_index . '-' . wp_generate_uuid4())),
                            'name'       => sanitize_text_field($type['name'] ?? ''),
                            'price'      => floatval($type['price'] ?? 0),
                            'qty'        => intval($type['qty'] ?? 0),
                            'start'      => sanitize_text_field($type['start'] ?? ''),
                            'end'        => sanitize_text_field($type['end'] ?? ''),
                            'visibility' => sanitize_key($type['visibility'] ?? 'always_visible'),
                            'collect_attendee_details' => '1',
                            'min_qty' => max(1, intval($type['min_qty'] ?? 1)),
                            'max_qty' => max(1, intval($type['max_qty'] ?? max(10, intval($type['qty'] ?? 0)))),
                        ];
                    }
                }

                $ticket_data[] = [
                    'category_name' => $cat_name,
                    'types'         => $types,
                ];
            }

            update_post_meta($post_id, '_evqra_ticket_data', wp_json_encode($ticket_data));
            if (class_exists('EVQRA_Ticket_Inventory')) { EVQRA_Ticket_Inventory::sync_event($post_id, $ticket_data); }
        }

        if (class_exists('EVQRA_Occurrence_Engine')) {
            $current_occurrence_hash = EVQRA_Occurrence_Engine::event_source_hash($post_id);
            if ($previous_occurrence_hash !== $current_occurrence_hash) {
                EVQRA_Occurrence_Engine::invalidate_event($post_id);
            }
        }
    }
}
new EVQRA_Event_Meta_Box();
