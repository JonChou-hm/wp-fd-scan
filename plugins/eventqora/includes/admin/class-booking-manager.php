<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Booking Manager - Registers the Booking CPT and handles related logic.
 */

require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-booking-list-table.php';

class EVQRA_Booking_Manager {

    public function __construct() {
        add_action('init', [$this, 'register_booking_post_type']);
        add_action('admin_menu', [$this, 'add_booking_submenu_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('admin_init', [$this, 'maybe_export_bookings_csv'], 1);
        add_action('wp_ajax_evqra_get_booking_details', [$this, 'ajax_booking_details']);
        add_action('load-evqra_event_page_evqra_manage_bookings', [$this, 'add_screen_options']);
        add_filter('set_screen_option_evqra_bookings_per_page', [$this, 'set_screen_option'], 10, 3);
    }

    public function register_booking_post_type() {
        $labels = [
            'name'               => __('Bookings', 'eventqora'),
            'singular_name'      => __('Booking', 'eventqora'),
            'menu_name'          => __('Bookings', 'eventqora'),
            'name_admin_bar'     => __('Booking', 'eventqora'),
            'add_new'            => __('Add New', 'eventqora'),
            'add_new_item'       => __('Add New Booking', 'eventqora'),
            'new_item'           => __('New Booking', 'eventqora'),
            'edit_item'          => __('Edit Booking', 'eventqora'),
            'view_item'          => __('View Booking', 'eventqora'),
            'all_items'          => __('All Bookings', 'eventqora'),
            'search_items'       => __('Search Bookings', 'eventqora'),
            'not_found'          => __('No bookings found', 'eventqora'),
            'not_found_in_trash' => __('No bookings found in Trash', 'eventqora')
        ];

        $args = [
            'labels'             => $labels,
            'public'             => false,
            'publicly_queryable' => false,
            'show_ui'            => false,
            'show_in_menu'       => false,
            'capability_type'    => 'post',
            'hierarchical'       => false,
            'menu_position'      => 30,
            'supports'           => ['title'],
        ];

        register_post_type('evqra_booking', $args);
    }

    public function add_booking_submenu_page() {
        add_submenu_page(
            'edit.php?post_type=evqra_event',
            __('Manage Bookings', 'eventqora'),
            __('Manage Bookings', 'eventqora'),
            'manage_options',
            'evqra_manage_bookings',
            [$this, 'render_booking_list_page']
        );
    }

    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'evqra_event_page_evqra_manage_bookings') return;

        wp_enqueue_style('evqra-admin-bookings-style', EVQRA_CSS_URL . 'admin-bookings.css');
        wp_enqueue_script('evqra-admin-bookings-script', EVQRA_JS_URL . 'admin-bookings.js', ['jquery', 'wp-i18n'], null, true);
        wp_set_script_translations('evqra-admin-bookings-script', 'eventqora');
        wp_localize_script('evqra-admin-bookings-script', 'evqra_booking_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('evqra_booking_details_nonce')
        ]);
    }

    public function add_screen_options() {
        add_screen_option('per_page', [
            'label'   => __('Bookings per page', 'eventqora'),
            'default' => 20,
            'option'  => 'evqra_bookings_per_page',
        ]);
    }

    public function set_screen_option($status, $option, $value) {
        if ($option !== 'evqra_bookings_per_page') {
            return $status;
        }

        $value = absint($value);
        return max(10, min(200, $value ?: 20));
    }

    /**
     * Normalize legacy booking/payment states so the admin list reflects the
     * real booking lifecycle even for bookings created before the current
     * pending-payment and payment-review state model was introduced.
     */
    public function synchronize_booking_statuses() {
        $booking_ids = get_posts([
            'post_type' => 'evqra_booking',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);

        if (!$booking_ids) {
            return;
        }

        // First expire active reservations through the durable reservation table.
        if (class_exists('EVQRA_Ticket_Reservation')) {
            EVQRA_Ticket_Reservation::expire_due(250);
        }

        $now_utc = current_time('mysql', true);

        foreach ($booking_ids as $booking_id) {
            $booking_id = absint($booking_id);
            if (!$booking_id) {
                continue;
            }

            $status = sanitize_key(get_post_meta($booking_id, '_evqra_booking_status', true));
            $payment_status = sanitize_key(get_post_meta($booking_id, '_evqra_payment_status', true));
            $total = $this->get_booking_total($booking_id);
            $expires_at = sanitize_text_field(get_post_meta($booking_id, '_evqra_reservation_expires_at', true));

            $next_status = $status ?: 'pending';

            // A payment mismatch/review state must remain visible even when a
            // legacy booking still has a generic pending status.
            if ($payment_status === 'payment_review' || $status === 'payment_review') {
                $next_status = 'payment_review';
            } elseif (
                $expires_at &&
                $total > 0 &&
                in_array($status, ['', 'pending', 'pending_payment'], true) &&
                $payment_status !== 'paid' &&
                $expires_at <= $now_utc
            ) {
                $next_status = 'expired';
                if (class_exists('EVQRA_Ticket_Reservation') && EVQRA_Ticket_Reservation::has_active($booking_id)) {
                    EVQRA_Ticket_Reservation::release_all($booking_id, EVQRA_Ticket_Reservation::EXPIRED);
                } else {
                    $inventory_id = absint(get_post_meta($booking_id, '_evqra_booking_inventory_id', true));
                    $quantity = max(1, absint(get_post_meta($booking_id, '_evqra_booking_quantity', true)));
                    if ($inventory_id && class_exists('EVQRA_Ticket_Inventory')) {
                        EVQRA_Ticket_Inventory::release($inventory_id, $quantity);
                    }
                }
                update_post_meta($booking_id, '_evqra_payment_status', 'expired');
                delete_post_meta($booking_id, '_evqra_reservation_expires_at');
            } elseif (in_array($payment_status, ['paid', 'payment_received'], true)) {
                $next_status = 'confirmed';
            } elseif ($total > 0 && in_array($payment_status, ['', 'pending'], true) && in_array($status, ['', 'pending'], true)) {
                $next_status = 'pending_payment';
            } elseif ($total <= 0 && in_array($status, ['', 'pending'], true)) {
                $next_status = 'confirmed';
                if ($payment_status === '') {
                    update_post_meta($booking_id, '_evqra_payment_status', 'paid');
                }
            }

            if ($next_status !== $status) {
                $transition = class_exists('EVQRA_Booking_State_Machine')
                    ? EVQRA_Booking_State_Machine::transition($booking_id, $next_status, ['source' => 'legacy_booking_synchronization'])
                    : true;
                if (is_wp_error($transition) && class_exists('EVQRA_Booking_State_Machine')) {
                    // Legacy bookings may contain states that did not exist when
                    // they were created. Normalize those records explicitly.
                    EVQRA_Booking_State_Machine::force_set_legacy($booking_id, $next_status);
                }
            }
        }
    }

    public function booking_filters() {
        $search = filter_input(INPUT_GET, 's', FILTER_SANITIZE_SPECIAL_CHARS) ? sanitize_text_field(wp_unslash(filter_input(INPUT_GET, 's', FILTER_SANITIZE_SPECIAL_CHARS))) : '';
        $status = filter_input(INPUT_GET, 'evqra_status', FILTER_SANITIZE_SPECIAL_CHARS) ? sanitize_key(filter_input(INPUT_GET, 'evqra_status', FILTER_SANITIZE_SPECIAL_CHARS)) : '';
        $event_id = absint(filter_input(INPUT_GET, 'evqra_event', FILTER_SANITIZE_SPECIAL_CHARS) ?: 0);
        $date_from = filter_input(INPUT_GET, 'evqra_date_from', FILTER_SANITIZE_SPECIAL_CHARS) ? sanitize_text_field(wp_unslash(filter_input(INPUT_GET, 'evqra_date_from', FILTER_SANITIZE_SPECIAL_CHARS))) : '';
        $date_to = filter_input(INPUT_GET, 'evqra_date_to', FILTER_SANITIZE_SPECIAL_CHARS) ? sanitize_text_field(wp_unslash(filter_input(INPUT_GET, 'evqra_date_to', FILTER_SANITIZE_SPECIAL_CHARS))) : '';

        $allowed_statuses = ['pending', 'pending_payment', 'confirmed', 'payment_review', 'cancelled', 'expired', 'refunded'];
        if ($status && !in_array($status, $allowed_statuses, true)) {
            $status = '';
        }

        if ($date_from && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date_from)) {
            $date_from = '';
        }
        if ($date_to && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date_to)) {
            $date_to = '';
        }

        return [
            'search' => $search,
            'status' => $status,
            'event' => $event_id,
            'date_from' => $date_from,
            'date_to' => $date_to,
        ];
    }

    /**
     * Resolve the booking total from the stored total or, for legacy/demo
     * bookings, from the event's ticket definition and booked quantity.
     */
    public function get_booking_total($booking_id) {
        $booking_id = absint($booking_id);
        if (!$booking_id) {
            return 0.0;
        }

        // New bookings store the calculated transaction total. Treat that value
        // as authoritative so historical bookings do not change when an event's
        // ticket price is edited later.
        $stored_total = get_post_meta($booking_id, '_evqra_total_price', true);
        if ($stored_total !== '' && is_numeric($stored_total)) {
            $stored_total = round((float) $stored_total, 2);
            if ($stored_total >= 0) {
                return $stored_total;
            }
        }

        // Legacy/demo bookings may not have a stored total. Prefer the persisted
        // ticket key and inventory row because ticket display names are not
        // guaranteed to be unique or stable.
        $event_id = absint(get_post_meta($booking_id, '_evqra_booking_event_id', true));
        $quantity = max(1, absint(get_post_meta($booking_id, '_evqra_booking_quantity', true)));
        $ticket_key = sanitize_key(get_post_meta($booking_id, '_evqra_booking_ticket_key', true));
        $ticket_name = sanitize_text_field(
            get_post_meta($booking_id, '_evqra_booking_ticket_title', true)
            ?: get_post_meta($booking_id, '_evqra_booking_ticket', true)
        );

        if ($event_id && class_exists('EVQRA_Ticket_Inventory')) {
            $inventory = false;
            $inventory_id = absint(get_post_meta($booking_id, '_evqra_booking_inventory_id', true));

            if ($inventory_id && method_exists('EVQRA_Ticket_Inventory', 'find_by_id')) {
                $inventory = EVQRA_Ticket_Inventory::find_by_id($inventory_id, true);
            }

            if (!$inventory && $ticket_key) {
                $inventory = EVQRA_Ticket_Inventory::find_by_key($event_id, $ticket_key, true);
            }

            if (!$inventory && $ticket_name) {
                $inventory = EVQRA_Ticket_Inventory::find($event_id, $ticket_name, true);
            }

            if ($inventory && isset($inventory->price)) {
                return round(max(0, (float) $inventory->price) * $quantity, 2);
            }
        }

        // Final compatibility fallback for very old bookings whose inventory
        // record is unavailable.
        if (!$event_id || !$ticket_name) {
            return 0.0;
        }

        $raw_ticket_data = get_post_meta($event_id, '_evqra_ticket_data', true);
        $ticket_data = is_string($raw_ticket_data) ? json_decode($raw_ticket_data, true) : [];

        if (!is_array($ticket_data)) {
            return 0.0;
        }

        $normalized_ticket_key = $ticket_key ?: sanitize_key($ticket_name);
        foreach ($ticket_data as $category) {
            if (empty($category['types']) || !is_array($category['types'])) {
                continue;
            }

            foreach ($category['types'] as $ticket) {
                $name = sanitize_text_field($ticket['name'] ?? '');
                $key = sanitize_key($ticket['key'] ?? '');

                if ($name !== $ticket_name && $key !== $normalized_ticket_key) {
                    continue;
                }

                return round(max(0, (float) ($ticket['price'] ?? 0)) * $quantity, 2);
            }
        }

        return 0.0;
    }

    public function booking_query_args($filters, $paginate = true) {
        $args = [
            'post_type'           => 'evqra_booking',
            'post_status'         => 'publish',
            'ignore_sticky_posts' => true,
            'orderby'             => 'date',
            'order'               => 'DESC',
        ];

        $meta_query = ['relation' => 'AND'];

        if (!empty($filters['event'])) {
            $meta_query[] = [
                'key' => '_evqra_booking_event_id',
                'value' => (int) $filters['event'],
                'compare' => '=',
                'type' => 'NUMERIC',
            ];
        }

        if (!empty($filters['status'])) {
            $meta_query[] = [
                'key' => '_evqra_booking_status',
                'value' => $filters['status'],
                'compare' => '=',
            ];
        }

        if (!empty($filters['search']) && !ctype_digit($filters['search'])) {
            $search = '%' . $filters['search'] . '%';
            $search_query = [
                'relation' => 'OR',
                [
                    'key' => '_evqra_booking_name',
                    'value' => $search,
                    'compare' => 'LIKE',
                ],
                [
                    'key' => '_evqra_booking_email',
                    'value' => $search,
                    'compare' => 'LIKE',
                ],
                [
                    'key' => '_evqra_booking_ticket',
                    'value' => $search,
                    'compare' => 'LIKE',
                ],
            ];

            $matching_events = get_posts([
                'post_type' => 'evqra_event',
                'post_status' => 'publish',
                'posts_per_page' => 100,
                'fields' => 'ids',
                's' => $filters['search'],
                'no_found_rows' => true,
            ]);

            if ($matching_events) {
                $search_query[] = [
                    'key' => '_evqra_booking_event_id',
                    'value' => array_map('absint', $matching_events),
                    'compare' => 'IN',
                    'type' => 'NUMERIC',
                ];
            }

            $meta_query[] = $search_query;
        } elseif (!empty($filters['search']) && ctype_digit($filters['search'])) {
            $args['p'] = absint($filters['search']);
        }

        if ($meta_query !== ['relation' => 'AND']) {
            $args['meta_query'] = $meta_query;
        }

        if (!empty($filters['date_from']) || !empty($filters['date_to'])) {
            $date_query = ['inclusive' => true];
            if (!empty($filters['date_from'])) {
                $date_query['after'] = $filters['date_from'] . ' 00:00:00';
            }
            if (!empty($filters['date_to'])) {
                $date_query['before'] = $filters['date_to'] . ' 23:59:59';
            }
            $args['date_query'] = [$date_query];
        }

        $orderby = sanitize_key(filter_input(INPUT_GET, 'orderby', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'date');
        $order = strtoupper(sanitize_key(filter_input(INPUT_GET, 'order', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'DESC'));
        $order = in_array($order, ['ASC', 'DESC'], true) ? $order : 'DESC';

        $sort_map = [
            'id' => ['orderby' => 'ID'],
            'date' => ['orderby' => 'date'],
            'name' => ['meta_key' => '_evqra_booking_name', 'orderby' => 'meta_value'],
            'amount' => ['meta_key' => '_evqra_total_price', 'orderby' => 'meta_value_num'],
            'status' => ['meta_key' => '_evqra_booking_status', 'orderby' => 'meta_value'],
        ];

        if (isset($sort_map[$orderby])) {
            $args = array_merge($args, $sort_map[$orderby]);
            $args['order'] = $order;
        }

        if ($paginate) {
            $per_page = max(10, min(200, absint(get_user_option('evqra_bookings_per_page')) ?: 20));
            $args['posts_per_page'] = $per_page;
            $args['paged'] = max(1, absint(filter_input(INPUT_GET, 'paged', FILTER_SANITIZE_SPECIAL_CHARS) ?: 1));
        } else {
            $args['posts_per_page'] = -1;
            $args['nopaging'] = true;
        }

        return $args;
    }

    public function maybe_export_bookings_csv() {
        if (
            ! filter_input(INPUT_GET, 'page', FILTER_SANITIZE_SPECIAL_CHARS) || ! filter_input(INPUT_GET, 'evqra_export', FILTER_SANITIZE_SPECIAL_CHARS) ||
            'evqra_manage_bookings' !== sanitize_key(wp_unslash(filter_input(INPUT_GET, 'page', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')) ||
            'csv' !== sanitize_key(wp_unslash(filter_input(INPUT_GET, 'evqra_export', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''))
        ) {
            return;
        }

        $this->export_bookings_csv($this->booking_filters());
    }

    private function export_bookings_csv($filters) {
        $this->synchronize_booking_statuses();
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'eventqora'), '', ['response' => 403]);
        }

        check_admin_referer('evqra_export_bookings');

        $query = new WP_Query($this->booking_query_args($filters, false));

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=eventqora-bookings-' . gmdate('Y-m-d-His') . '.csv');
        header('Pragma: no-cache');

        $output = new SplFileObject('php://output', 'w');

        fputcsv($output, [
            'Booking ID', 'Name', 'Email', 'Event', 'Ticket', 'Quantity',
            'Amount', 'Currency', 'Status', 'Created',
        ]);

        foreach ($query->posts as $booking) {
            $booking_id = $booking->ID;
            $event_id = absint(get_post_meta($booking_id, '_evqra_booking_event_id', true));

            $output->fputcsv([
                $booking_id,
                get_post_meta($booking_id, '_evqra_booking_name', true),
                get_post_meta($booking_id, '_evqra_booking_email', true),
                get_the_title($event_id),
                get_post_meta($booking_id, '_evqra_booking_ticket', true),
                get_post_meta($booking_id, '_evqra_booking_quantity', true),
                $this->get_booking_total($booking_id),
                get_post_meta($booking_id, '_evqra_currency', true),
                get_post_meta($booking_id, '_evqra_booking_status', true),
                get_post_time('Y-m-d H:i:s', true, $booking_id),
            ]);
        }

        unset($output);
        exit;
    }

    public function render_booking_list_page() {
        $this->synchronize_booking_statuses();
        $filters = $this->booking_filters();

        $booking_table = new EVQRA_Booking_List_Table($this);
        $booking_table->prepare_items();

        $all_filtered = new WP_Query($this->booking_query_args($filters, false));
        $summary_ids = array_map('absint', wp_list_pluck($all_filtered->posts, 'ID'));

        $counts = [
            'total' => count($summary_ids),
            'confirmed' => 0,
            'pending_payment' => 0,
            'payment_review' => 0,
            'expired' => 0,
            'cancelled' => 0,
        ];

        foreach ($summary_ids as $summary_id) {
            $summary_status = sanitize_key(get_post_meta($summary_id, '_evqra_booking_status', true));
            if (isset($counts[$summary_status])) {
                ++$counts[$summary_status];
            }
        }

        $events = get_posts([
            'post_type' => 'evqra_event',
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
        ]);

        $base_args = [
            'post_type' => 'evqra_event',
            'page' => 'evqra_manage_bookings',
        ];

        $clean_args = array_filter([
            's' => $filters['search'],
            'evqra_event' => $filters['event'],
            'evqra_status' => $filters['status'],
            'evqra_date_from' => $filters['date_from'],
            'evqra_date_to' => $filters['date_to'],
            'orderby' => sanitize_key(filter_input(INPUT_GET, 'orderby', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'date'),
            'order' => strtoupper(sanitize_key(filter_input(INPUT_GET, 'order', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'DESC')),
        ], static function ($value) {
            return $value !== '' && $value !== 0 && $value !== null;
        });

        $query_args = array_merge($base_args, $clean_args);
        $reset_url = add_query_arg($base_args, admin_url('edit.php'));

        $export_url = wp_nonce_url(
            add_query_arg(array_merge($query_args, ['evqra_export' => 'csv']), admin_url('edit.php')),
            'evqra_export_bookings'
        );

        echo '<div class="wrap evqra-bookings-admin">';
        echo '<div class="evqra-bookings-header"><div><span class="evqra-bookings-eyebrow">' . esc_html__('EventQora Event Management', 'eventqora') . '</span><h1>' . esc_html__('Manage Bookings', 'eventqora') . '</h1><p>' . esc_html__('Search, filter, review and export customer reservations.', 'eventqora') . '</p></div><a class="button button-primary evqra-export-button" href="' . esc_url($export_url) . '"><span class="dashicons dashicons-download"></span>' . esc_html__('Export CSV', 'eventqora') . '</a></div>';

        echo '<div class="evqra-booking-stats">';
        foreach ([
            ['label' => __('Total', 'eventqora'), 'value' => $counts['total'], 'class' => 'total'],
            ['label' => __('Confirmed', 'eventqora'), 'value' => $counts['confirmed'], 'class' => 'confirmed'],
            ['label' => __('Awaiting payment', 'eventqora'), 'value' => $counts['pending_payment'], 'class' => 'pending'],
            ['label' => __('Payment review', 'eventqora'), 'value' => $counts['payment_review'], 'class' => 'review'],
            ['label' => __('Expired', 'eventqora'), 'value' => $counts['expired'], 'class' => 'expired'],
            ['label' => __('Cancelled', 'eventqora'), 'value' => $counts['cancelled'], 'class' => 'cancelled'],
        ] as $stat) {
            echo '<div class="evqra-booking-stat ' . esc_attr($stat['class']) . '"><span>' . esc_html($stat['label']) . '</span><strong>' . esc_html(number_format_i18n($stat['value'])) . '</strong></div>';
        }
        echo '</div>';

        echo '<div class="evqra-bookings-toolbar">';
        echo '<form method="get" class="evqra-bookings-filter-form">';
        echo '<input type="hidden" name="post_type" value="evqra_event" /><input type="hidden" name="page" value="evqra_manage_bookings" />';
        echo '<div class="evqra-bookings-search"><label for="evqra-bookings-search">' . esc_html__('Search bookings', 'eventqora') . '</label><input type="search" id="evqra-bookings-search" name="s" value="' . esc_attr($filters['search']) . '" placeholder="' . esc_attr__('ID, name, email, ticket or event…', 'eventqora') . '" /></div>';
        echo '<div><label for="evqra_event">' . esc_html__('Event', 'eventqora') . '</label><select name="evqra_event" id="evqra_event"><option value="">' . esc_html__('All Events', 'eventqora') . '</option>';
        foreach ($events as $event) {
            echo '<option value="' . esc_attr($event->ID) . '" ' . selected($filters['event'], $event->ID, false) . '>' . esc_html($event->post_title) . '</option>';
        }
        echo '</select></div>';
        echo '<div><label for="evqra_status">' . esc_html__('Status', 'eventqora') . '</label><select name="evqra_status" id="evqra_status"><option value="">' . esc_html__('All Statuses', 'eventqora') . '</option>';
        foreach ([
            'pending' => __('Pending', 'eventqora'),
            'pending_payment' => __('Awaiting payment', 'eventqora'),
            'confirmed' => __('Confirmed', 'eventqora'),
            'payment_review' => __('Payment review', 'eventqora'),
            'expired' => __('Expired', 'eventqora'),
            'cancelled' => __('Cancelled', 'eventqora'),
            'refunded' => __('Refunded', 'eventqora'),
        ] as $value => $label) {
            echo '<option value="' . esc_attr($value) . '" ' . selected($filters['status'], $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></div>';
        echo '<div><label for="evqra_date_from">' . esc_html__('From', 'eventqora') . '</label><input type="date" id="evqra_date_from" name="evqra_date_from" value="' . esc_attr($filters['date_from']) . '" /></div>';
        echo '<div><label for="evqra_date_to">' . esc_html__('To', 'eventqora') . '</label><input type="date" id="evqra_date_to" name="evqra_date_to" value="' . esc_attr($filters['date_to']) . '" /></div>';
        echo '<div class="evqra-bookings-filter-actions"><button type="submit" class="button button-primary">' . esc_html__('Filter', 'eventqora') . '</button><a class="button" href="' . esc_url($reset_url) . '">' . esc_html__('Reset', 'eventqora') . '</a></div>';
        echo '</form></div>';

        echo '<div class="evqra-bookings-table-wrap">';
        $booking_table->display();
        echo '</div>';

        echo '<div id="evqra-booking-detail-modal" class="evqra-booking-detail-modal"></div>';
        echo '</div>';
    }

    private function attendee_schema_ready() {
        return class_exists('EVQRA_Attendee_Manager') && EVQRA_Attendee_Manager::verify_schema();
    }

    public function ajax_booking_details() {
        check_ajax_referer('evqra_booking_details_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'eventqora')], 403);
        }

        $booking_id = absint(filter_input(INPUT_POST, 'id', FILTER_SANITIZE_SPECIAL_CHARS) ?: 0);
        if (!$booking_id || get_post_type($booking_id) !== 'evqra_booking') {
            wp_send_json_error(['message' => __('Invalid booking ID.', 'eventqora')], 400);
        }

        $event_id = absint(get_post_meta($booking_id, '_evqra_booking_event_id', true));
        $status = sanitize_key(get_post_meta($booking_id, '_evqra_booking_status', true) ?: 'pending');
        $payment_status = sanitize_key(get_post_meta($booking_id, '_evqra_payment_status', true) ?: 'pending');
        $total = $this->get_booking_total($booking_id);
        $currency = strtoupper(sanitize_text_field(get_post_meta($booking_id, '_evqra_currency', true) ?: get_option('evqra_currency', 'USD')));
        $reservation_expires = sanitize_text_field(get_post_meta($booking_id, '_evqra_reservation_expires_at', true));
        $capture_id = sanitize_text_field(get_post_meta($booking_id, '_evqra_paypal_capture_id', true));
        $order_id = sanitize_text_field(get_post_meta($booking_id, '_evqra_paypal_order_id', true));
        $user_id = absint(get_post_meta($booking_id, '_evqra_booking_user_id', true));
        $inventory_id = absint(get_post_meta($booking_id, '_evqra_booking_inventory_id', true));
        $quantity = max(1, absint(get_post_meta($booking_id, '_evqra_booking_quantity', true)));
        $ticket_name = sanitize_text_field(get_post_meta($booking_id, '_evqra_booking_ticket_title', true) ?: get_post_meta($booking_id, '_evqra_booking_ticket', true));
        $ticket_key = sanitize_key(get_post_meta($booking_id, '_evqra_booking_ticket_key', true));
        $unit_price = $quantity > 0 ? round($total / $quantity, 2) : $total;

        // Event information.
        $event_title = $event_id ? get_the_title($event_id) : __('Event removed', 'eventqora');
        $event_url = $event_id ? get_permalink($event_id) : '';
        $event_date = $event_id ? sanitize_text_field(get_post_meta($event_id, '_evqra_event_date', true)) : '';
        $event_end_date = $event_id ? sanitize_text_field(get_post_meta($event_id, '_evqra_event_end_date', true)) : '';
        $event_time = $event_id ? sanitize_text_field(get_post_meta($event_id, '_evqra_event_time', true)) : '';
        $event_end_time = $event_id ? sanitize_text_field(get_post_meta($event_id, '_evqra_event_end_time', true)) : '';
        $event_timezone = $event_id ? sanitize_text_field(get_post_meta($event_id, '_evqra_event_timezone', true)) : '';
        $venue_id = $event_id ? absint(get_post_meta($event_id, '_evqra_event_venue_id', true)) : 0;
        $organizer_id = $event_id ? absint(get_post_meta($event_id, '_evqra_event_organizer_id', true)) : 0;
        $venue_name = $venue_id ? get_the_title($venue_id) : '';
        $organizer_name = $organizer_id ? get_the_title($organizer_id) : '';

        $event_date_label = '';
        if ($event_date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $event_date)) {
            $event_date_label = mysql2date(get_option('date_format'), $event_date . ' 00:00:00');
            if ($event_end_date && $event_end_date !== $event_date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $event_end_date)) {
                $event_date_label .= ' – ' . mysql2date(get_option('date_format'), $event_end_date . ' 00:00:00');
            }
        }
        $event_time_label = trim($event_time . ($event_end_time ? ' – ' . $event_end_time : ''));
        $event_timezone_label = $event_timezone ?: wp_timezone_string();

        // Venue details are stored on the reusable venue post.
        $venue_address = $venue_id ? sanitize_text_field(get_post_meta($venue_id, '_evqra_venue_address', true)) : '';
        $venue_city = $venue_id ? sanitize_text_field(get_post_meta($venue_id, '_evqra_venue_city', true)) : '';
        $venue_state = $venue_id ? sanitize_text_field(get_post_meta($venue_id, '_evqra_venue_state', true)) : '';
        $venue_postal = $venue_id ? sanitize_text_field(get_post_meta($venue_id, '_evqra_venue_postal_code', true)) : '';
        $venue_country = $venue_id ? sanitize_text_field(get_post_meta($venue_id, '_evqra_venue_country', true)) : '';
        $venue_phone = $venue_id ? sanitize_text_field(get_post_meta($venue_id, '_evqra_venue_phone', true)) : '';
        $venue_website = $venue_id ? esc_url(get_post_meta($venue_id, '_evqra_venue_website', true)) : '';
        $venue_location = implode(', ', array_filter([$venue_address, $venue_city, $venue_state, $venue_postal, $venue_country]));

        // Attendees are written to the core attendee table by the booking flow.
        // Do not import the retired interim JSON format at read time.
        $attendees = [];
        if (class_exists('EVQRA_Attendee_Manager')) {
            if (!$this->attendee_schema_ready()) {
                EVQRA_Attendee_Manager::install();
            }
            if (!$this->attendee_schema_ready()) {
                wp_send_json_error(['message' => __('Attendee data is unavailable because the attendee table is not ready.', 'eventqora')], 500);
            }
            $attendees = EVQRA_Attendee_Manager::get_by_booking($booking_id);
        }

        $checked_in_quantity = 0;
        if ($attendees) {
            foreach ($attendees as $attendee) {
                if (!empty($attendee->checked_in_at)) {
                    $checked_in_quantity++;
                }
            }
        } elseif (class_exists('EVQRA_Registration_Manager') && method_exists('EVQRA_Registration_Manager', 'get_check_in_quantity')) {
            $checked_in_quantity = (int) EVQRA_Registration_Manager::get_check_in_quantity(
                'booking',
                $booking_id
            );
            $checked_in_quantity = min($quantity, max(0, $checked_in_quantity));
        }

        $status_labels = [
            'pending' => __('Pending', 'eventqora'),
            'pending_payment' => __('Awaiting payment', 'eventqora'),
            'confirmed' => __('Confirmed', 'eventqora'),
            'payment_review' => __('Payment review', 'eventqora'),
            'cancelled' => __('Cancelled', 'eventqora'),
            'expired' => __('Expired', 'eventqora'),
            'refunded' => __('Refunded', 'eventqora'),
        ];

        $payment_labels = [
            'pending' => __('Pending', 'eventqora'),
            'paid' => __('Paid', 'eventqora'),
            'payment_received' => __('Received', 'eventqora'),
            'cancelled' => __('Cancelled', 'eventqora'),
            'expired' => __('Expired', 'eventqora'),
        ];

        ob_start();
        ?>
        <div class="evqra-booking-popup" role="dialog" aria-modal="true" aria-labelledby="evqra-booking-popup-title">
            <button type="button" class="evqra-booking-popup-close" aria-label="<?php esc_attr_e('Close', 'eventqora'); ?>">&times;</button>

            <div class="evqra-booking-popup-header">
                <span class="evqra-bookings-eyebrow"><?php esc_html_e('Booking details', 'eventqora'); ?></span>
                <h2 id="evqra-booking-popup-title"><?php echo esc_html('#' . $booking_id); ?></h2>
                <span class="evqra-booking-status evqra-status-<?php echo esc_attr(sanitize_html_class($status)); ?>"><?php echo esc_html($status_labels[$status] ?? ucwords(str_replace('_', ' ', $status))); ?></span>
            </div>

            <div class="evqra-booking-popup-total">
                <span><?php esc_html_e('Booking total', 'eventqora'); ?></span>
                <strong><?php echo esc_html($currency . ' ' . number_format_i18n($total, 2)); ?></strong>
            </div>

            <section class="evqra-booking-detail-section">
                <h3><?php esc_html_e('Event', 'eventqora'); ?></h3>
                <div class="evqra-booking-info-grid">
                    <div><span><?php esc_html_e('Event', 'eventqora'); ?></span><strong><?php echo esc_html($event_title); ?></strong></div>
                    <div><span><?php esc_html_e('Date', 'eventqora'); ?></span><strong><?php echo esc_html($event_date_label ?: '—'); ?></strong></div>
                    <div><span><?php esc_html_e('Time', 'eventqora'); ?></span><strong><?php echo esc_html($event_time_label ?: '—'); ?><?php if ($event_timezone_label && $event_time_label) : ?> <small>(<?php echo esc_html($event_timezone_label); ?>)</small><?php endif; ?></strong></div>
                    <div><span><?php esc_html_e('Venue', 'eventqora'); ?></span><strong><?php echo esc_html($venue_name ?: '—'); ?></strong></div>
                    <?php if ($venue_location) : ?><div class="evqra-booking-info-full"><span><?php esc_html_e('Address', 'eventqora'); ?></span><strong><?php echo esc_html($venue_location); ?></strong></div><?php endif; ?>
                    <?php if ($organizer_name) : ?><div><span><?php esc_html_e('Organizer', 'eventqora'); ?></span><strong><?php echo esc_html($organizer_name); ?></strong></div><?php endif; ?>
                    <?php if ($venue_phone) : ?><div><span><?php esc_html_e('Venue phone', 'eventqora'); ?></span><strong><?php echo esc_html($venue_phone); ?></strong></div><?php endif; ?>
                    <?php if ($venue_website) : ?><div><span><?php esc_html_e('Venue website', 'eventqora'); ?></span><strong><a href="<?php echo esc_url($venue_website); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($venue_website); ?></a></strong></div><?php endif; ?>
                </div>
            </section>

            <section class="evqra-booking-detail-section">
                <h3><?php esc_html_e('Ticket & attendees', 'eventqora'); ?></h3>
                <?php $booking_items = class_exists('EVQRA_Booking_Item_Manager') ? EVQRA_Booking_Item_Manager::get_by_booking($booking_id) : []; ?>
                <?php if (count($booking_items) > 1) : ?>
                    <div class="evqra-booking-items-list">
                        <?php foreach ($booking_items as $booking_item) : ?>
                            <div class="evqra-booking-item-row">
                                <div><strong><?php echo esc_html($booking_item->ticket_name); ?></strong><span><?php echo esc_html($booking_item->ticket_key); ?></span></div>
                                <div><span><?php echo esc_html((int)$booking_item->quantity); ?> × <?php echo esc_html($currency . ' ' . number_format_i18n((float)$booking_item->unit_price, 2)); ?></span><strong><?php echo esc_html($currency . ' ' . number_format_i18n((float)$booking_item->subtotal, 2)); ?></strong></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="evqra-booking-info-grid">
                    <div><span><?php esc_html_e('Ticket', 'eventqora'); ?></span><strong><?php echo esc_html($ticket_name ?: '—'); ?></strong></div>
                    <div><span><?php esc_html_e('Quantity', 'eventqora'); ?></span><strong><?php echo esc_html($quantity); ?> <?php echo esc_html(_n('ticket', 'tickets', $quantity, 'eventqora')); ?></strong></div>
                    <div><span><?php esc_html_e('Unit price', 'eventqora'); ?></span><strong><?php echo esc_html($currency . ' ' . number_format_i18n($unit_price, 2)); ?></strong></div>
                    <div><span><?php esc_html_e('Check-in', 'eventqora'); ?></span><strong><?php echo esc_html(sprintf('%d / %d', $checked_in_quantity, $quantity)); ?></strong></div>
                </div>
                <div class="evqra-booking-attendee-summary">
                    <div class="evqra-booking-attendee-heading">
                        <strong><?php esc_html_e('Primary booking contact', 'eventqora'); ?></strong>
<?php
                        /* translators: %d is the number of tickets in the booking. */
                        $booking_ticket_label = _n('%d ticket', '%d tickets', $quantity, 'eventqora');
                        ?><span><?php echo esc_html(sprintf($booking_ticket_label, $quantity)); ?></span>
                    </div>
                    <div class="evqra-booking-attendee-card">
                        <strong><?php echo esc_html(get_post_meta($booking_id, '_evqra_booking_name', true) ?: __('Guest', 'eventqora')); ?></strong>
                        <span><?php echo esc_html(get_post_meta($booking_id, '_evqra_booking_email', true)); ?></span>
                    </div>
                    <?php if ($attendees) : ?>
                        <div class="evqra-booking-attendee-list">
                            <?php foreach ($attendees as $index => $attendee) : ?>
                                <div class="evqra-booking-attendee-card evqra-booking-attendee-card--individual" data-attendee-id="<?php echo esc_attr((int) $attendee->id); ?>">
                                    <div class="evqra-booking-attendee-heading">
<?php
                                        /* translators: %d is the attendee sequence number. */
                                        $attendee_label = __('Attendee %d', 'eventqora');
                                        ?><strong><?php echo esc_html(sprintf($attendee_label, $index + 1)); ?></strong>
                                        <span class="evqra-attendee-checkin-status"><?php echo !empty($attendee->checked_in_at) ? esc_html__('Checked in', 'eventqora') : esc_html__('Not checked in', 'eventqora'); ?></span>
                                    </div>
                                    <strong><?php echo esc_html($attendee->name); ?></strong>
                                    <span><?php echo esc_html($attendee->email); ?></span>
                                    <?php if ($attendee->phone) : ?><span><?php echo esc_html($attendee->phone); ?></span><?php endif; ?>
                                    <div class="evqra-attendee-actions">
                                        <?php if (empty($attendee->checked_in_at)) : ?>
                                            <button type="button" class="button button-small evqra-attendee-checkin" data-attendee-id="<?php echo esc_attr((int) $attendee->id); ?>"><?php esc_html_e('Check in', 'eventqora'); ?></button>
                                        <?php else : ?>
                                            <button type="button" class="button button-small evqra-attendee-undo-checkin" data-attendee-id="<?php echo esc_attr((int) $attendee->id); ?>"><?php esc_html_e('Undo check-in', 'eventqora'); ?></button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else : ?>
                        <div class="evqra-booking-attendee-empty">
                            <strong><?php esc_html_e('No individual attendee records', 'eventqora'); ?></strong>
                            <span><?php esc_html_e('This booking was created before core attendee registration was enabled, so only the primary booking contact is available.', 'eventqora'); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="evqra-booking-detail-section">
                <h3><?php esc_html_e('Payment', 'eventqora'); ?></h3>
                <div class="evqra-booking-info-grid">
                    <div><span><?php esc_html_e('Payment status', 'eventqora'); ?></span><strong><?php echo esc_html($payment_labels[$payment_status] ?? ucwords(str_replace('_', ' ', $payment_status))); ?></strong></div>
                    <div><span><?php esc_html_e('Gateway', 'eventqora'); ?></span><strong><?php echo esc_html($order_id ? 'PayPal' : ($total > 0 ? 'PayPal' : __('Not required', 'eventqora'))); ?></strong></div>
                    <div><span><?php esc_html_e('Amount', 'eventqora'); ?></span><strong><?php echo esc_html($currency . ' ' . number_format_i18n($total, 2)); ?></strong></div>
                    <?php if ($order_id) : ?><div><span><?php esc_html_e('PayPal order', 'eventqora'); ?></span><strong><code><?php echo esc_html($order_id); ?></code></strong></div><?php endif; ?>
                    <?php if ($capture_id) : ?><div><span><?php esc_html_e('PayPal capture', 'eventqora'); ?></span><strong><code><?php echo esc_html($capture_id); ?></code></strong></div><?php endif; ?>
                </div>
            </section>

            <section class="evqra-booking-detail-section">
                <h3><?php esc_html_e('Booking & reservation', 'eventqora'); ?></h3>
                <div class="evqra-booking-info-grid">
                    <div><span><?php esc_html_e('Booked', 'eventqora'); ?></span><strong><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), get_post_time('U', true, $booking_id), wp_timezone())); ?></strong></div>
                    <div><span><?php esc_html_e('User account', 'eventqora'); ?></span><strong><?php echo esc_html($user_id ? '#' . $user_id : __('Guest', 'eventqora')); ?></strong></div>
                    <div><span><?php esc_html_e('Reservation expires', 'eventqora'); ?></span><strong><?php echo esc_html($reservation_expires ?: '—'); ?></strong></div>
                </div>
            </section>

            <div class="evqra-booking-popup-actions">
                <?php if ($event_url) : ?><a class="button" href="<?php echo esc_url($event_url); ?>"><?php esc_html_e('Open event', 'eventqora'); ?></a><?php endif; ?>
                <button type="button" class="button button-primary evqra-booking-popup-close"><?php esc_html_e('Close', 'eventqora'); ?></button>
            </div>
        </div>
        <?php
        $booking_html = ob_get_clean();
        wp_send_json_success(['html' => $booking_html]);
    }

    public static function render_booking_form($event_id) {
        ?>
        <div id="evqra-booking-modal" class="evqra-booking-modal" hidden aria-hidden="true">
            <div class="evqra-booking-modal-backdrop" data-evqra-booking-close></div>
            <div class="evqra-booking-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="evqra-booking-modal-title">
                <button type="button" class="evqra-booking-modal-close" id="evqra-modal-close" aria-label="<?php esc_attr_e('Close booking form', 'eventqora'); ?>">&times;</button>
                <div class="evqra-booking-modal-head">
                    <span class="evqra-card-eyebrow"><?php esc_html_e('Registration', 'eventqora'); ?></span>
                    <h2 id="evqra-booking-modal-title"><?php esc_html_e('Book your tickets', 'eventqora'); ?></h2>
                    <p id="evqra-modal-ticket-name" class="evqra-booking-modal-ticket"></p>
                </div>
                <div id="evqra-modal-ticket-details" class="evqra-booking-modal-summary"></div>
                <div id="evqra-booking-notice" class="evqra-booking-notice" hidden aria-live="assertive"></div>
                <form id="evqra-booking-form-modal" method="post" class="evqra-booking-form">
                    <input type="hidden" id="evqra-ticket-name-field" name="ticket_name" value="">
                    <input type="hidden" id="evqra-ticket-key-field" name="ticket_key" value="">
                    <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">
                    <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('evqra_booking_nonce')); ?>">
                    <div class="evqra-booking-form-grid">
                        <div class="evqra-field evqra-field-full"><label><?php esc_html_e('Selected tickets', 'eventqora'); ?></label><p class="evqra-selected-tickets-help"><?php esc_html_e('Review the selected ticket types above before continuing.', 'eventqora'); ?></p></div>
                        <div class="evqra-field"><label for="evqra-name-field"><?php esc_html_e('Your name', 'eventqora'); ?></label><input type="text" name="name" id="evqra-name-field" autocomplete="name" required></div>
                        <div class="evqra-field evqra-field-full"><label for="evqra-email-field"><?php esc_html_e('Email address', 'eventqora'); ?></label><input type="email" name="email" id="evqra-email-field" autocomplete="email" required></div>
                    </div>
                    <div id="evqra-attendee-details" class="evqra-attendee-details" hidden></div>
                    <div class="evqra-booking-total"><span><?php esc_html_e('Estimated total', 'eventqora'); ?></span><strong id="evqra-booking-total-value"></strong></div>
                    <div class="evqra-booking-form-actions"><button type="button" class="evqra-button evqra-button-secondary" id="evqra-modal-cancel"><?php esc_html_e('Cancel', 'eventqora'); ?></button><button type="submit" class="evqra-button evqra-button-primary" id="evqra-modal-submit"><?php esc_html_e('Continue', 'eventqora'); ?></button></div>
                    <p class="evqra-booking-secure-note"><span class="dashicons dashicons-lock" aria-hidden="true"></span><?php esc_html_e('Your reservation is secured server-side. Ticket availability is rechecked before confirmation.', 'eventqora'); ?></p>
                </form>
            </div>
        </div>
        <?php
    }
}

new EVQRA_Booking_Manager();