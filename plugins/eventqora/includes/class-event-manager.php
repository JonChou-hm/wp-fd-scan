<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class to register the custom post type for events.
 */
require_once dirname(__FILE__) . '/class-evqra-registration-manager.php';
require_once dirname(__FILE__) . '/class-evqra-cancellation-manager.php';
require_once dirname(__FILE__) . '/class-evqra-notification-manager.php';

class EVQRA_Event_Manager {

    public function __construct() {
        add_action('init', [$this, 'register_event_post_type']);
        add_filter('use_block_editor_for_post_type', [$this, 'use_classic_event_editor'], 99, 2);
        add_action('init', [$this, 'maybe_install_registration_schema'], 3);
        add_action('init', [$this, 'maybe_install_cancellation_schema'], 4);
        add_action('manage_evqra_event_posts_custom_column', [$this, 'render_admin_column'], 10, 2);
        add_filter('manage_evqra_event_posts_columns', [$this, 'admin_columns']);
        add_filter('manage_edit-evqra_event_sortable_columns', [$this, 'sortable_admin_columns']);
        add_action('pre_get_posts', [$this, 'handle_admin_sorting']);
        add_action('restrict_manage_posts', [$this, 'render_admin_filters'], 10, 2);
        new EVQRA_Notification_Manager();
    }

    public function maybe_install_registration_schema() {
        $current = get_option('evqra_attendee_db_version', '0');
        if (version_compare($current, EVQRA_Registration_Manager::schema_version(), '>=') && EVQRA_Registration_Manager::verify_schema()) return;

        $installed = EVQRA_Registration_Manager::install();
        if ($installed && EVQRA_Registration_Manager::verify_schema()) {
            update_option('evqra_attendee_db_version', EVQRA_Registration_Manager::schema_version());
            return;
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            EVQRA_Core::debug_log( 'EventQora attendee schema verification failed; evqra_attendee_db_version was not advanced. The next request will retry the migration.');
        }
    }

    public function maybe_install_cancellation_schema() {
        $current = get_option('evqra_cancellation_db_version', '0');
        if (version_compare($current, EVQRA_Cancellation_Manager::schema_version(), '>=') && EVQRA_Cancellation_Manager::verify_schema()) return;

        $installed = EVQRA_Cancellation_Manager::install();
        if ($installed && EVQRA_Cancellation_Manager::verify_schema()) {
            update_option('evqra_cancellation_db_version', EVQRA_Cancellation_Manager::schema_version());
            return;
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            EVQRA_Core::debug_log( 'EventQora cancellation schema verification failed; evqra_cancellation_db_version was not advanced. The next request will retry the migration.');
        }
    }

    /**
     * Registers the 'evqra_event' custom post type.
     */
    public function register_event_post_type() {
        $labels = [
            'name'               => __('Events', 'eventqora'),
            'singular_name'      => __('Event', 'eventqora'),
            'menu_name'          => __('EventQora', 'eventqora'),
            'all_items'          => __('Events', 'eventqora'),
            'name_admin_bar'     => __('Event', 'eventqora'),
            'add_new'            => __('Add New', 'eventqora'),
            'add_new_item'       => __('Add New Event', 'eventqora'),
            'edit_item'          => __('Edit Event', 'eventqora'),
            'new_item'           => __('New Event', 'eventqora'),
            'view_item'          => __('View Event', 'eventqora'),
            'search_items'       => __('Search Events', 'eventqora'),
            'not_found'          => __('No events found.', 'eventqora'),
            'not_found_in_trash' => __('No events found in Trash.', 'eventqora'),
        ];

        $args = [
            'label'               => __('Events', 'eventqora'),
            'labels'              => $labels,
            'public'              => true,
            'has_archive'         => false,
            'menu_position'       => 5,
            'menu_icon'           => 'dashicons-calendar-alt',
            'rewrite'             => ['slug' => 'events'],
            'show_in_rest'        => true,
            'supports'            => ['title', 'editor', 'excerpt', 'thumbnail', 'custom-fields'],
            'capability_type'     => 'post',
        ];

        register_post_type('evqra_event', $args);
    }


    /**
     * Use the native Classic Editor screen for EventQora events.
     *
     * @param bool   $use_block_editor Whether the block editor is enabled.
     * @param string $post_type        The post type being checked.
     * @return bool
     */
    public function use_classic_event_editor($use_block_editor, $post_type) {
        if ('evqra_event' !== $post_type) {
            return $use_block_editor;
        }

        return false;
    }

    public function admin_columns($columns) {
        return [
            'cb' => $columns['cb'] ?? '<input type="checkbox" />',
            'evqra_event' => __('Event', 'eventqora'),
            'evqra_status' => __('Status', 'eventqora'),
            'evqra_start' => __('Schedule', 'eventqora'),
            'evqra_venue' => __('Venue', 'eventqora'),
            'evqra_org' => __('Organizer', 'eventqora'),
            'evqra_cat' => __('Category', 'eventqora'),
            'evqra_ticket' => __('Tickets', 'eventqora'),
            'evqra_booking' => __('Booking', 'eventqora'),
            'evqra_attendees' => __('Attendees', 'eventqora'),
            'evqra_featured' => __('Featured', 'eventqora'),
            'date' => $columns['date'] ?? __('Date', 'eventqora'),
        ];
    }

    public function sortable_admin_columns($columns) {
        $columns['evqra_event'] = 'title';
        $columns['evqra_start'] = 'evqra_start';
        $columns['evqra_venue'] = 'evqra_venue';
        $columns['evqra_org'] = 'evqra_org';
        return $columns;
    }

    public function handle_admin_sorting($query) {
        if (!is_admin() || !$query->is_main_query() || $query->get('post_type') !== 'evqra_event') return;

        $orderby = $query->get('orderby');
        $meta_key = '';
        if ($orderby === 'evqra_start') {
            $meta_key = '_evqra_event_date';
        } elseif ($orderby === 'evqra_venue') {
            $meta_key = '_evqra_event_venue_id';
        } elseif ($orderby === 'evqra_org') {
            $meta_key = '_evqra_event_organizer_id';
        }

        if ($meta_key !== '') {
            $query->set('meta_key', $meta_key);
            $query->set('orderby', 'meta_value');
        }

        $meta_query = (array) $query->get('meta_query');
        $date_today = current_time('Y-m-d');
        $schedule = isset($_GET['evqra_schedule_filter']) ? sanitize_key(wp_unslash($_GET['evqra_schedule_filter'])) : '';
        if ($schedule === 'upcoming') {
            $meta_query[] = ['key' => '_evqra_event_date', 'value' => $date_today, 'compare' => '>=', 'type' => 'DATE'];
        } elseif ($schedule === 'today') {
            $meta_query[] = ['key' => '_evqra_event_date', 'value' => $date_today, 'compare' => '=', 'type' => 'DATE'];
        } elseif ($schedule === 'past') {
            $meta_query[] = ['key' => '_evqra_event_date', 'value' => $date_today, 'compare' => '<', 'type' => 'DATE'];
        } elseif ($schedule === 'unscheduled') {
            $meta_query[] = [
                'relation' => 'OR',
                ['key' => '_evqra_event_date', 'compare' => 'NOT EXISTS'],
                ['key' => '_evqra_event_date', 'value' => '', 'compare' => '='],
            ];
        }

        $date_from = isset($_GET['evqra_date_from']) ? sanitize_text_field(wp_unslash($_GET['evqra_date_from'])) : '';
        $date_to = isset($_GET['evqra_date_to']) ? sanitize_text_field(wp_unslash($_GET['evqra_date_to'])) : '';
        if ($date_from && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
            $meta_query[] = ['key' => '_evqra_event_date', 'value' => $date_from, 'compare' => '>=', 'type' => 'DATE'];
        }
        if ($date_to && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
            $meta_query[] = ['key' => '_evqra_event_date', 'value' => $date_to, 'compare' => '<=', 'type' => 'DATE'];
        }

        $booking = isset($_GET['evqra_booking_filter']) ? sanitize_key(wp_unslash($_GET['evqra_booking_filter'])) : '';
        if (in_array($booking, ['none', 'booking', 'ticket'], true)) {
            if ($booking === 'none') {
                $meta_query[] = [
                    'relation' => 'OR',
                    ['key' => '_evqra_booking_mode', 'value' => 'none', 'compare' => '='],
                    ['key' => '_evqra_booking_mode', 'compare' => 'NOT EXISTS'],
                    ['key' => '_evqra_booking_mode', 'value' => '', 'compare' => '='],
                ];
            } elseif ($booking === 'ticket') {
                $meta_query[] = [
                    'relation' => 'OR',
                    ['key' => '_evqra_booking_mode', 'value' => 'ticket', 'compare' => '='],
                    ['key' => '_evqra_booking_mode', 'value' => 'tickets', 'compare' => '='],
                ];
            } else {
                $meta_query[] = ['key' => '_evqra_booking_mode', 'value' => $booking, 'compare' => '='];
            }
        }

        $featured = isset($_GET['evqra_featured_filter']) ? sanitize_key(wp_unslash($_GET['evqra_featured_filter'])) : '';
        if ($featured === 'yes') {
            $meta_query[] = ['key' => '_evqra_event_featured', 'value' => '1', 'compare' => '='];
        } elseif ($featured === 'no') {
            $meta_query[] = [
                'relation' => 'OR',
                ['key' => '_evqra_event_featured', 'value' => '1', 'compare' => '!='],
                ['key' => '_evqra_event_featured', 'compare' => 'NOT EXISTS'],
            ];
        }
        if ($meta_query) $query->set('meta_query', $meta_query);

        $tax_query = (array) $query->get('tax_query');
        $category_id = isset($_GET['evqra_category_filter']) ? absint(wp_unslash($_GET['evqra_category_filter'])) : 0;
        if ($category_id) {
            $tax_query[] = ['taxonomy' => 'evqra_event_category', 'field' => 'term_id', 'terms' => $category_id];
        }
        if ($tax_query) $query->set('tax_query', $tax_query);

        foreach (['venue' => '_evqra_event_venue_id', 'organizer' => '_evqra_event_organizer_id'] as $filter => $meta_key) {
            $param = 'evqra_' . $filter . '_filter';
            $value = isset($_GET[$param]) ? absint(wp_unslash($_GET[$param])) : 0;
            if ($value) {
                $meta_query[] = ['key' => $meta_key, 'value' => (string) $value, 'compare' => '='];
            }
        }
        if ($meta_query) $query->set('meta_query', $meta_query);
    }

    public function render_admin_filters($post_type, $which) {
        if ($post_type !== 'evqra_event' || $which !== 'top') return;

        $selected = static function ($key) {
            return isset($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
        };
        $categories = get_terms(['taxonomy' => 'evqra_event_category', 'hide_empty' => false]);
        $venues = get_posts(['post_type' => 'evqra_venue', 'post_status' => ['publish', 'draft', 'private'], 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC']);
        $organizers = get_posts(['post_type' => 'evqra_organizer', 'post_status' => ['publish', 'draft', 'private'], 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC']);
        echo '<div class="evqra-event-filters">';
        echo '<label class="screen-reader-text" for="evqra-category-filter">' . esc_html__('Filter by category', 'eventqora') . '</label><select id="evqra-category-filter" name="evqra_category_filter"><option value="">' . esc_html__('All Categories', 'eventqora') . '</option>';
        if (!is_wp_error($categories)) foreach ($categories as $category) {
            printf('<option value="%1$d" %2$s>%3$s</option>', absint($category->term_id), selected($selected('evqra_category_filter'), (string) $category->term_id, false), esc_html($category->name));
        }
        echo '</select>';

        foreach ([['venue', $venues, __('All Venues', 'eventqora')], ['organizer', $organizers, __('All Organizers', 'eventqora')]] as $group) {
            [$key, $posts, $label] = $group;
            printf('<label class="screen-reader-text" for="evqra-%1$s-filter">%2$s</label><select id="evqra-%1$s-filter" name="evqra_%1$s_filter"><option value="">%3$s</option>', esc_attr($key), esc_html($label), esc_html($label));
            foreach ($posts as $item) {
                printf('<option value="%1$d" %2$s>%3$s</option>', absint($item->ID), selected($selected('evqra_' . $key . '_filter'), (string) $item->ID, false), esc_html($item->post_title));
            }
            echo '</select>';
        }

        echo '<label class="screen-reader-text" for="evqra-schedule-filter">' . esc_html__('Filter by schedule', 'eventqora') . '</label><select id="evqra-schedule-filter" name="evqra_schedule_filter">';
        foreach (['' => __('Any Schedule', 'eventqora'), 'upcoming' => __('Upcoming', 'eventqora'), 'today' => __('Today', 'eventqora'), 'past' => __('Past', 'eventqora'), 'unscheduled' => __('Unscheduled', 'eventqora')] as $value => $label) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($value), selected($selected('evqra_schedule_filter'), $value, false), esc_html($label));
        }
        echo '</select>';

        echo '<label class="screen-reader-text" for="evqra-booking-filter">' . esc_html__('Filter by booking type', 'eventqora') . '</label><select id="evqra-booking-filter" name="evqra_booking_filter">';
        foreach (['' => __('All Booking Types', 'eventqora'), 'none' => __('Disabled', 'eventqora'), 'booking' => __('Booking', 'eventqora'), 'ticket' => __('Ticketing', 'eventqora')] as $value => $label) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($value), selected($selected('evqra_booking_filter'), $value, false), esc_html($label));
        }
        echo '</select>';

        echo '<label class="screen-reader-text" for="evqra-featured-filter">' . esc_html__('Filter featured events', 'eventqora') . '</label><select id="evqra-featured-filter" name="evqra_featured_filter">';
        foreach (['' => __('All Featured States', 'eventqora'), 'yes' => __('Featured', 'eventqora'), 'no' => __('Not Featured', 'eventqora')] as $value => $label) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($value), selected($selected('evqra_featured_filter'), $value, false), esc_html($label));
        }
        echo '</select>';

        printf('<label class="screen-reader-text" for="evqra-date-from">%s</label><input type="date" id="evqra-date-from" name="evqra_date_from" value="%s" aria-label="%s" />', esc_html__('Date from', 'eventqora'), esc_attr($selected('evqra_date_from')), esc_attr__('Date from', 'eventqora'));
        printf('<label class="screen-reader-text" for="evqra-date-to">%s</label><input type="date" id="evqra-date-to" name="evqra_date_to" value="%s" aria-label="%s" />', esc_html__('Date to', 'eventqora'), esc_attr($selected('evqra_date_to')), esc_attr__('Date to', 'eventqora'));
        // Keep Reset and Filter together at the end of the custom filter row.
        $base_url = admin_url('edit.php?post_type=evqra_event');
        echo '<a class="evqra-event-filter-reset" href="' . esc_url($base_url) . '">' . esc_html__('Reset', 'eventqora') . '</a>';
        echo '<button type="submit" class="button button-secondary evqra-event-filter-submit" name="filter_action" value="Filter">' . esc_html__('Filter', 'eventqora') . '</button>';
        echo '</div>';
    }

    public function render_admin_column($column, $post_id) {
        switch ($column) {
            case 'evqra_event':
                $title = get_the_title($post_id);
                $edit_url = get_edit_post_link($post_id);
                $thumbnail = get_the_post_thumbnail($post_id, 'thumbnail', ['class' => 'evqra-admin-event__image', 'loading' => 'lazy']);
                if (!$thumbnail) $thumbnail = '<span class="evqra-admin-event__placeholder" aria-hidden="true"></span>';
                echo '<div class="evqra-admin-event">' . $thumbnail . '<div class="evqra-admin-event__copy">';
                echo '<a class="evqra-admin-event__title" href="' . esc_url($edit_url) . '">' . esc_html($title) . '</a>';
                echo '<div class="evqra-admin-event__actions">';
                if (current_user_can('edit_post', $post_id)) echo '<a href="' . esc_url($edit_url) . '">' . esc_html__('Edit', 'eventqora') . '</a>';
                if (get_post_status($post_id) === 'publish') echo ' · <a href="' . esc_url(get_permalink($post_id)) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View', 'eventqora') . '</a>';
                if (current_user_can('delete_post', $post_id)) echo ' · <a href="' . esc_url(get_delete_post_link($post_id)) . '">' . esc_html__('Trash', 'eventqora') . '</a>';
                echo '</div></div></div>';
                break;

            case 'evqra_status':
                $status = get_post_status($post_id);
                $status_labels = [
                    'publish' => __('Published', 'eventqora'),
                    'draft' => __('Draft', 'eventqora'),
                    'pending' => __('Pending Review', 'eventqora'),
                    'private' => __('Private', 'eventqora'),
                    'future' => __('Scheduled', 'eventqora'),
                ];
                $class = in_array($status, ['draft', 'pending'], true) ? ' is-' . $status : '';
                echo '<span class="evqra-admin-status' . esc_attr($class) . '">' . esc_html($status_labels[$status] ?? ucwords(str_replace(['_', '-'], ' ', $status))) . '</span>';
                break;

            case 'evqra_start':
                $date = get_post_meta($post_id, '_evqra_event_date', true);
                $event_time = get_post_meta($post_id, '_evqra_event_time', true);
                $end_time = get_post_meta($post_id, '_evqra_event_end_time', true);
                if (!$date && !$event_time && !$end_time) {
                    echo '&mdash;';
                    break;
                }
                if ($date) {
                    echo '<span class="evqra-admin-schedule__date">' . esc_html(mysql2date(get_option('date_format'), $date)) . '</span>';
                    $today = current_time('Y-m-d');
                    $schedule_class = $date < $today ? ' is-past' : '';
                    $schedule_label = $date < $today ? __('Past', 'eventqora') : ($date === $today ? __('Today', 'eventqora') : __('Upcoming', 'eventqora'));
                    echo '<span class="evqra-admin-pill' . esc_attr($schedule_class) . '">' . esc_html($schedule_label) . '</span>';
                }
                if ($event_time || $end_time) {
                    echo '<span class="evqra-admin-schedule__time">' . esc_html($event_time . ($end_time ? ' – ' . $end_time : '')) . '</span>';
                }
                break;

            case 'evqra_venue':
                $venue_id = absint(get_post_meta($post_id, '_evqra_event_venue_id', true));
                if ($venue_id) {
                    echo '<a href="' . esc_url(get_edit_post_link($venue_id)) . '">' . esc_html(get_the_title($venue_id)) . '</a>';
                } else {
                    echo '&mdash;';
                }
                break;

            case 'evqra_org':
                $organizer_id = absint(get_post_meta($post_id, '_evqra_event_organizer_id', true));
                if ($organizer_id) {
                    echo '<a href="' . esc_url(get_edit_post_link($organizer_id)) . '">' . esc_html(get_the_title($organizer_id)) . '</a>';
                } else {
                    echo '&mdash;';
                }
                break;

            case 'evqra_cat':
                $terms = get_the_terms($post_id, 'evqra_event_category');
                if (empty($terms) || is_wp_error($terms)) {
                    echo '&mdash;';
                } else {
                    echo esc_html(implode(', ', wp_list_pluck($terms, 'name')));
                }
                break;

            case 'evqra_ticket':
                $summary = $this->get_ticket_summary($post_id);
                echo $summary ? esc_html($summary) : esc_html__('No tickets', 'eventqora');
                break;

            case 'evqra_booking':
                $mode = sanitize_key(get_post_meta($post_id, '_evqra_booking_mode', true));
                if ($mode === '') $mode = 'none';
                $labels = [
                    'none' => __('Disabled', 'eventqora'),
                    'booking' => __('Booking', 'eventqora'),
                    'ticket' => __('Ticketing', 'eventqora'),
                    'tickets' => __('Ticketing', 'eventqora'),
                ];
                echo esc_html($labels[$mode] ?? ucwords(str_replace('_', ' ', $mode)));
                break;

            case 'evqra_attendees':
                $attendee_count = $this->get_event_attendee_count($post_id);
                echo '<span class="evqra-admin-registration__count">';
                printf(esc_html(_n('%d attendee', '%d attendees', $attendee_count, 'eventqora')), $attendee_count);
                echo '</span>';
                break;

            case 'evqra_featured':
                echo get_post_meta($post_id, '_evqra_event_featured', true) === '1' ? esc_html__('Yes', 'eventqora') : esc_html__('No', 'eventqora');
                break;
        }
    }

    private function get_event_attendee_count($event_id) {
        global $wpdb;

        $event_id = absint($event_id);
        if (!$event_id) {
            return 0;
        }

        static $has_attendee_table = null;
        if ($has_attendee_table === null) {
            $has_attendee_table = class_exists('EVQRA_Attendee_Manager')
                && EVQRA_Attendee_Manager::verify_schema();
        }

        $attendee_join = '';
        $query_args = [
            '_evqra_booking_event_id',
            (string) $event_id,
            '_evqra_booking_status',
            'confirmed',
            '_evqra_booking_quantity',
        ];

        if ($has_attendee_table) {
            $attendee_join = ' LEFT JOIN (
                SELECT booking_id, COUNT(*) AS attendee_count
                FROM %i
                WHERE status = %s
                GROUP BY booking_id
            ) AS attendee_counts ON attendee_counts.booking_id = bookings.ID';
            $query_args[] = EVQRA_Attendee_Manager::table();
            $query_args[] = 'active';
        } else {
            $attendee_join = ' LEFT JOIN (
                SELECT 0 AS booking_id, 0 AS attendee_count
            ) AS attendee_counts ON attendee_counts.booking_id = bookings.ID';
        }

        $query_args[] = 'evqra_booking';
        $query_args[] = 'publish';

        $sql = 'SELECT COALESCE(SUM(
            CASE
                WHEN COALESCE(attendee_counts.attendee_count, 0) > 0
                    THEN attendee_counts.attendee_count
                ELSE GREATEST(1, CAST(COALESCE(NULLIF(quantity_meta.meta_value, \'\'), \'1\') AS UNSIGNED))
            END
        ), 0)
        FROM ' . $wpdb->posts . ' AS bookings
        INNER JOIN ' . $wpdb->postmeta . ' AS event_meta
            ON event_meta.post_id = bookings.ID
            AND event_meta.meta_key = %s
            AND event_meta.meta_value = %s
        INNER JOIN ' . $wpdb->postmeta . ' AS status_meta
            ON status_meta.post_id = bookings.ID
            AND status_meta.meta_key = %s
            AND status_meta.meta_value = %s
        LEFT JOIN ' . $wpdb->postmeta . ' AS quantity_meta
            ON quantity_meta.post_id = bookings.ID
            AND quantity_meta.meta_key = %s'
            . $attendee_join . '
        WHERE bookings.post_type = %s
            AND bookings.post_status = %s';

        return (int) $wpdb->get_var($wpdb->prepare($sql, $query_args));
    }

    private function get_ticket_summary($event_id) {
        if (class_exists('EVQRA_Ticket_Inventory')) {
            $tickets = EVQRA_Ticket_Inventory::all_for_event($event_id);
            if ($tickets) {
                $capacity = 0;
                $sold = 0;
                $available = 0;
                foreach ($tickets as $ticket) {
                    $capacity += (int) $ticket->capacity;
                    $sold += (int) $ticket->sold;
                    $available += (int) $ticket->available;
                }
                return sprintf(

                    /* translators: %1$d is the number of available tickets; %2$d is the number of sold tickets. */
                    __('%1$d available / %2$d sold', 'eventqora'),
                    $available,
                    $sold
                );
            }
        }

        $raw = get_post_meta($event_id, '_evqra_ticket_data', true);
        $data = is_string($raw) ? json_decode($raw, true) : [];
        if (!is_array($data)) return '';

        $capacity = 0;
        foreach ($data as $category) {
            foreach (($category['types'] ?? []) as $ticket) {
                $capacity += max(0, (int) ($ticket['qty'] ?? 0));
            }
        }

        /* translators: %d is the event ticket capacity. */
        return $capacity > 0 ? sprintf(__('%d capacity', 'eventqora'), $capacity) : '';
    }
}

new EVQRA_Event_Manager();
