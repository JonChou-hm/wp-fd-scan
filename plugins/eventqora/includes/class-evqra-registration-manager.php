<?php

/**
 * Shared registration/attendee view and basic check-in lifecycle.
 *
 * This layer normalizes ticket bookings and individual attendee records.
 * Bookings without individual attendee records use the booking quantity model.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Registration_Manager {
    private const SCHEMA_VERSION = '2.0.17';
    private const SOURCE_BOOKING = 'booking';
    private const SOURCE_BOOKING_ATTENDEE = 'booking_attendee';
    private const PER_PAGE = 50;

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'evqra_event_attendance';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $table_sql = esc_sql($table);
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table_sql} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source_type varchar(20) NOT NULL,
            source_id bigint(20) unsigned NOT NULL,
            event_id bigint(20) unsigned NOT NULL,
            occurrence_key varchar(64) NOT NULL DEFAULT '',
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            attendee_name varchar(191) NOT NULL,
            attendee_email varchar(191) NOT NULL,
            quantity bigint(20) unsigned NOT NULL DEFAULT 1,
            checked_in_quantity bigint(20) unsigned NOT NULL DEFAULT 0,
            checked_in_at datetime NULL,
            checked_in_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY source (source_type, source_id),
            KEY event_source (event_id, source_type),
            KEY event_occurrence (event_id, occurrence_key),
            KEY attendee_email (attendee_email),
            KEY checked_in (event_id, checked_in_quantity)
        ) {$charset};";
        dbDelta($sql);
        return self::verify_schema();
    }

    public static function verify_schema() {
        global $wpdb;
        $table = self::table();
        $table_sql = esc_sql($table);

        $exists = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s',
            $table
        )) === 1;
        if (!$exists) return false;


        $columns = $wpdb->get_col($wpdb->prepare(
            'SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = %s',
            $table
        ));
        foreach ([
            'id', 'source_type', 'source_id', 'event_id', 'occurrence_key', 'user_id',
            'attendee_name', 'attendee_email', 'quantity', 'checked_in_quantity',
            'checked_in_at', 'checked_in_by', 'created_at', 'updated_at',
        ] as $column) {
            if (!in_array($column, $columns, true)) return false;
        }

        $indexes = [];

        foreach ((array) $wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i', $table)) as $index) {
            if (!empty($index->Key_name)) $indexes[$index->Key_name] = true;
        }
        foreach (['PRIMARY', 'source', 'event_source', 'event_occurrence', 'attendee_email', 'checked_in'] as $index) {
            if (empty($indexes[$index])) return false;
        }

        return true;
    }

    public static function schema_version() {
        return self::SCHEMA_VERSION;
    }

    public function __construct() {
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_post_evqra_attendee_checkin', [$this, 'handle_checkin']);
        add_action('admin_post_evqra_attendee_checkin_undo', [$this, 'handle_checkin_undo']);
    }

    public function admin_menu() {
        add_submenu_page(
            'edit.php?post_type=evqra_event',
            __('Attendees & Check-in', 'eventqora'),
            __('Attendees & Check-in', 'eventqora'),
            'manage_options',
            'evqra_attendees',
            [$this, 'render_admin_page']
        );
    }

    public function render_admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage attendees.', 'eventqora'));
        }

        $event_id = absint(filter_input(INPUT_GET, 'evqra_event', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        $search = sanitize_text_field(wp_unslash(filter_input(INPUT_GET, 's', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
        $status = sanitize_key(filter_input(INPUT_GET, 'evqra_attendee_status', FILTER_SANITIZE_SPECIAL_CHARS) ?: '');
        $rows = $this->get_attendees($event_id, $search, $status);
        $events = get_posts([
            'post_type' => 'evqra_event',
            'post_status' => ['publish', 'draft', 'pending'],
            'posts_per_page' => 200,
            'orderby' => 'title',
            'order' => 'ASC',
            'fields' => 'ids',
        ]);

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Attendees & Check-in', 'eventqora') . '</h1>';
        echo '<p>' . esc_html__('Confirmed bookings are shown in a unified attendee view. Bookings without individual attendee records remain grouped by booking quantity.', 'eventqora') . '</p>';

        echo '<form method="get" style="margin:16px 0;">';
        echo '<input type="hidden" name="post_type" value="evqra_event">';
        echo '<input type="hidden" name="page" value="evqra_attendees">';
        echo '<label for="evqra-event-filter" class="screen-reader-text">' . esc_html__('Event', 'eventqora') . '</label>';
        echo '<select id="evqra-event-filter" name="evqra_event"><option value="">' . esc_html__('All Events', 'eventqora') . '</option>';
        foreach ($events as $id) {
            echo '<option value="' . esc_attr($id) . '" ' . selected($event_id, $id, false) . '>' . esc_html(get_the_title($id)) . '</option>';
        }
        echo '</select> ';
        echo '<label for="evqra-attendee-search" class="screen-reader-text">' . esc_html__('Search attendees', 'eventqora') . '</label>';
        echo '<input id="evqra-attendee-search" type="search" name="s" value="' . esc_attr($search) . '" placeholder="' . esc_attr__('Name or email', 'eventqora') . '"> ';
        echo '<select name="evqra_attendee_status"><option value="">' . esc_html__('All Check-in States', 'eventqora') . '</option>';
        foreach (['not_checked_in' => __('Not checked in', 'eventqora'), 'partial' => __('Partially checked in', 'eventqora'), 'checked_in' => __('Checked in', 'eventqora')] as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($status, $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select> ';
        submit_button(__('Filter', 'eventqora'), 'secondary', '', false);
        echo '</form>';

        if (!$rows) {
            echo '<p>' . esc_html__('No confirmed attendees found.', 'eventqora') . '</p></div>';
            return;
        }

        echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
        foreach ([__('Name', 'eventqora'), __('Email', 'eventqora'), __('Event', 'eventqora'), __('Occurrence', 'eventqora'), __('Source', 'eventqora'), __('Qty', 'eventqora'), __('Check-in', 'eventqora'), __('Actions', 'eventqora')] as $heading) {
            echo '<th>' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $checked = (int) $row['checked_in_quantity'];
            $quantity = (int) $row['quantity'];
            $state = $checked >= $quantity ? 'checked_in' : ($checked > 0 ? 'partial' : 'not_checked_in');
            echo '<tr>';
            echo '<td>' . esc_html($row['attendee_name']) . '</td>';
            echo '<td>' . esc_html($row['attendee_email']) . '</td>';
            echo '<td>' . esc_html(get_the_title($row['event_id'])) . '</td>';
            echo '<td>' . esc_html($row['occurrence_key'] ?: __('Event-wide', 'eventqora')) . '</td>';
            echo '<td>' . esc_html($row['source_type'] === self::SOURCE_BOOKING_ATTENDEE ? 'Booking attendee' : 'Booking') . '</td>';
            echo '<td>' . esc_html($quantity) . '</td>';
            echo '<td>' . esc_html(sprintf('%d / %d', $checked, $quantity)) . ' <span class="description">' . esc_html($state) . '</span></td>';
            echo '<td>'; 
            if ($checked < $quantity) {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-flex;gap:4px;align-items:center;">';
                echo '<input type="hidden" name="action" value="evqra_attendee_checkin">';
                echo '<input type="hidden" name="source_type" value="' . esc_attr($row['source_type']) . '">';
                echo '<input type="hidden" name="source_id" value="' . esc_attr($row['source_id']) . '">';
                echo '<input type="number" name="quantity" value="1" min="1" max="' . esc_attr($quantity - $checked) . '" class="small-text">';
                wp_nonce_field('evqra_attendee_checkin_' . $row['source_type'] . '_' . $row['source_id']);
                submit_button(__('Check in', 'eventqora'), 'primary small', '', false);
                echo '</form>';
            }
            if ($checked > 0) {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin-left:4px;">';
                echo '<input type="hidden" name="action" value="evqra_attendee_checkin_undo">';
                echo '<input type="hidden" name="source_type" value="' . esc_attr($row['source_type']) . '">';
                echo '<input type="hidden" name="source_id" value="' . esc_attr($row['source_id']) . '">';
                wp_nonce_field('evqra_attendee_checkin_undo_' . $row['source_type'] . '_' . $row['source_id']);
                submit_button(__('Undo 1', 'eventqora'), 'secondary small', '', false);
                echo '</form>';
            }
            echo '</td></tr>';
        }

        echo '</tbody></table></div>';
    }

    public function handle_checkin() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permission denied.', 'eventqora'));
        $source_type = sanitize_key(wp_unslash(filter_input(INPUT_POST, 'source_type', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
        $source_id = absint(filter_input(INPUT_POST, 'source_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        check_admin_referer('evqra_attendee_checkin_' . $source_type . '_' . $source_id);
        $quantity = max(1, absint(filter_input(INPUT_POST, 'quantity', FILTER_SANITIZE_NUMBER_INT) ?: 1));

        $result = self::check_in($source_type, $source_id, $quantity, get_current_user_id());
        $notice = is_wp_error($result) ? $result->get_error_message() : __('Attendee check-in recorded.', 'eventqora');
        $type = is_wp_error($result) ? 'error' : 'success';
        $url = wp_get_referer() ?: admin_url('edit.php?post_type=evqra_event&page=evqra_attendees');
        wp_safe_redirect(add_query_arg(['evqra_attendee_notice' => rawurlencode($notice), 'evqra_attendee_notice_type' => $type], $url));
        exit;
    }

    public function handle_checkin_undo() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permission denied.', 'eventqora'));
        $source_type = sanitize_key(wp_unslash(filter_input(INPUT_POST, 'source_type', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
        $source_id = absint(filter_input(INPUT_POST, 'source_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        check_admin_referer('evqra_attendee_checkin_undo_' . $source_type . '_' . $source_id);

        $result = self::undo_check_in($source_type, $source_id);
        $notice = is_wp_error($result) ? $result->get_error_message() : __('Last attendee check-in was reverted.', 'eventqora');
        $type = is_wp_error($result) ? 'error' : 'success';
        $url = wp_get_referer() ?: admin_url('edit.php?post_type=evqra_event&page=evqra_attendees');
        wp_safe_redirect(add_query_arg(['evqra_attendee_notice' => rawurlencode($notice), 'evqra_attendee_notice_type' => $type], $url));
        exit;
    }

    public static function check_in($source_type, $source_id, $quantity = 1, $user_id = 0) {
        if ($source_type === self::SOURCE_BOOKING_ATTENDEE && class_exists('EVQRA_Attendee_Manager')) {
            return EVQRA_Attendee_Manager::check_in($source_id, $user_id);
        }

        global $wpdb;
        $source = self::source_record($source_type, $source_id);
        if (is_wp_error($source)) return $source;

        $quantity = max(1, absint($quantity));
        $user_id = absint($user_id);
        $table = self::table();

        $wpdb->query('START TRANSACTION');
        try {

            $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE source_type=%s AND source_id=%d LIMIT 1 FOR UPDATE', $table, $source['source_type'], $source['source_id']));
            if (!$row) {
                $now = current_time('mysql', true);

                $inserted = $wpdb->insert($table, [
                    'source_type' => $source['source_type'],
                    'source_id' => $source['source_id'],
                    'event_id' => $source['event_id'],
                    'occurrence_key' => $source['occurrence_key'],
                    'user_id' => $source['user_id'],
                    'attendee_name' => $source['attendee_name'],
                    'attendee_email' => $source['attendee_email'],
                    'quantity' => $source['quantity'],
                    'checked_in_quantity' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], ['%s','%d','%d','%s','%d','%s','%s','%d','%d','%s','%s']);
                if (!$inserted) throw new RuntimeException('Unable to create attendance record.');

                $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE source_type=%s AND source_id=%d LIMIT 1 FOR UPDATE', $table, $source['source_type'], $source['source_id']));
            }

            $remaining = max(0, (int) $row->quantity - (int) $row->checked_in_quantity);
            if ($remaining < $quantity) {

                $wpdb->query('ROLLBACK');
                return new WP_Error('checkin_capacity', __('The requested check-in quantity exceeds the remaining attendee quantity.', 'eventqora'), ['status' => 409]);
            }

            $new_total = (int) $row->checked_in_quantity + $quantity;

            $updated = $wpdb->query($wpdb->prepare(
                'UPDATE %i SET checked_in_quantity=%d, checked_in_at=%s, checked_in_by=%d, updated_at=%s WHERE id=%d',
                $table,
                $new_total,
                current_time('mysql', true),
                $user_id,
                current_time('mysql', true),
                (int) $row->id
            ));
            if ($updated === false) throw new RuntimeException('Unable to update attendance record.');

            $wpdb->query('COMMIT');

            do_action('evqra_attendee_checked_in', $source['source_type'], $source['source_id'], $quantity, $new_total);
            return ['checked_in_quantity' => $new_total, 'quantity' => (int) $row->quantity];
        } catch (Throwable $e) {

            $wpdb->query('ROLLBACK');
            return new WP_Error('checkin_failed', __('Unable to record the check-in. Please try again.', 'eventqora'), ['status' => 500]);
        }
    }

    public static function undo_check_in($source_type, $source_id) {
        if ($source_type === self::SOURCE_BOOKING_ATTENDEE && class_exists('EVQRA_Attendee_Manager')) {
            return EVQRA_Attendee_Manager::undo_check_in($source_id);
        }

        global $wpdb;
        $source = self::source_record($source_type, $source_id);
        if (is_wp_error($source)) return $source;
        $table = self::table();

        $wpdb->query('START TRANSACTION');
        try {

            $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE source_type=%s AND source_id=%d LIMIT 1 FOR UPDATE', $table, $source['source_type'], $source['source_id']));
            if (!$row || (int) $row->checked_in_quantity < 1) {

                $wpdb->query('ROLLBACK');
                return new WP_Error('checkin_not_found', __('There is no recorded check-in to undo.', 'eventqora'), ['status' => 409]);
            }
            $new_total = (int) $row->checked_in_quantity - 1;

            $wpdb->query($wpdb->prepare('UPDATE %i SET checked_in_quantity=%d, checked_in_at=%s, checked_in_by=0, updated_at=%s WHERE id=%d', $table, $new_total, $new_total ? $row->checked_in_at : null, current_time('mysql', true), (int) $row->id));

            $wpdb->query('COMMIT');
            do_action('evqra_attendee_checkin_reverted', $source['source_type'], $source['source_id'], 1, $new_total);
            return ['checked_in_quantity' => $new_total, 'quantity' => (int) $row->quantity];
        } catch (Throwable $e) {

            $wpdb->query('ROLLBACK');
            return new WP_Error('checkin_undo_failed', __('Unable to undo the check-in. Please try again.', 'eventqora'), ['status' => 500]);
        }
    }

    public function get_attendees($event_id = 0, $search = '', $status = '') {
        global $wpdb;
        $rows = [];
        $event_id = absint($event_id);
        $search = strtolower(trim((string) $search));

        $booking_args = [
            'post_type' => 'evqra_booking',
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => 'date',
            'order' => 'DESC',
            'meta_query' => [[ 'key' => '_evqra_booking_status', 'value' => 'confirmed' ]],
        ];
        if ($event_id) $booking_args['meta_query'][] = ['key' => '_evqra_booking_event_id', 'value' => $event_id];
        foreach (get_posts($booking_args) as $booking) {
            $booking_event_id = absint(get_post_meta($booking->ID, '_evqra_booking_event_id', true));
            $quantity = max(1, absint(get_post_meta($booking->ID, '_evqra_booking_quantity', true)));
            $booking_created_at = (string) get_post_meta($booking->ID, '_evqra_booking_created_at', true);
            $individual_attendees = class_exists('EVQRA_Attendee_Manager') ? EVQRA_Attendee_Manager::get_by_booking($booking->ID) : [];

            if ($individual_attendees) {
                foreach ($individual_attendees as $attendee) {
                    $rows[] = [
                        'source_type' => self::SOURCE_BOOKING_ATTENDEE,
                        'source_id' => (int) $attendee->id,
                        'event_id' => $booking_event_id,
                        'occurrence_key' => sanitize_text_field(get_post_meta($booking->ID, '_evqra_booking_occurrence_key', true)),
                        'user_id' => absint(get_post_meta($booking->ID, '_evqra_booking_user_id', true)),
                        'attendee_name' => (string) $attendee->name,
                        'attendee_email' => (string) $attendee->email,
                        'quantity' => 1,
                        'checked_in_quantity' => !empty($attendee->checked_in_at) ? 1 : 0,
                        'created_at' => $booking_created_at,
                    ];
                }
            } else {
                $rows[] = [
                    'source_type' => self::SOURCE_BOOKING,
                    'source_id' => (int) $booking->ID,
                    'event_id' => $booking_event_id,
                    'occurrence_key' => sanitize_text_field(get_post_meta($booking->ID, '_evqra_booking_occurrence_key', true)),
                    'user_id' => absint(get_post_meta($booking->ID, '_evqra_booking_user_id', true)),
                    'attendee_name' => sanitize_text_field(get_post_meta($booking->ID, '_evqra_booking_name', true)),
                    'attendee_email' => sanitize_email(get_post_meta($booking->ID, '_evqra_booking_email', true)),
                    'quantity' => $quantity,
                    'checked_in_quantity' => self::attendance_state(self::SOURCE_BOOKING, (int) $booking->ID, $quantity),
                    'created_at' => $booking_created_at,
                ];
            }
        }

        usort($rows, static function ($a, $b) {
            return strcmp((string) $b['created_at'], (string) $a['created_at']);
        });

        if ($search !== '') {
            $rows = array_values(array_filter($rows, static function ($row) use ($search) {
                return strpos(strtolower($row['attendee_name']), $search) !== false || strpos(strtolower($row['attendee_email']), $search) !== false;
            }));
        }

        if ($status !== '') {
            $rows = array_values(array_filter($rows, static function ($row) use ($status) {
                $checked = (int) $row['checked_in_quantity'];
                $quantity = (int) $row['quantity'];
                $state = $checked >= $quantity ? 'checked_in' : ($checked > 0 ? 'partial' : 'not_checked_in');
                return $state === $status;
            }));
        }

        return array_slice($rows, 0, self::PER_PAGE);
    }

    public static function get_check_in_quantity($source_type, $source_id) {
        return self::attendance_state($source_type, $source_id, PHP_INT_MAX);
    }

    private static function attendance_state($source_type, $source_id, $quantity) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT checked_in_quantity FROM %i WHERE source_type=%s AND source_id=%d LIMIT 1", self::table(), $source_type, absint($source_id)));
        return $row ? min((int) $quantity, max(0, (int) $row->checked_in_quantity)) : 0;
    }

    private static function source_record($source_type, $source_id) {
        global $wpdb;
        $source_id = absint($source_id);
        if (!$source_id || $source_type !== self::SOURCE_BOOKING) {
            return new WP_Error('invalid_attendee_source', __('Invalid attendee source.', 'eventqora'), ['status' => 400]);
        }

        $post = get_post($source_id);
        if (!$post || $post->post_type !== 'evqra_booking' || get_post_meta($source_id, '_evqra_booking_status', true) !== 'confirmed') {
            return new WP_Error('attendee_not_found', __('The ticket booking could not be found or is no longer confirmed.', 'eventqora'), ['status' => 404]);
        }
        return [
            'source_type' => self::SOURCE_BOOKING,
            'source_id' => $source_id,
            'event_id' => absint(get_post_meta($source_id, '_evqra_booking_event_id', true)),
            'occurrence_key' => sanitize_text_field(get_post_meta($source_id, '_evqra_booking_occurrence_key', true)),
            'user_id' => absint(get_post_meta($source_id, '_evqra_booking_user_id', true)),
            'attendee_name' => sanitize_text_field(get_post_meta($source_id, '_evqra_booking_name', true)),
            'attendee_email' => sanitize_email(get_post_meta($source_id, '_evqra_booking_email', true)),
            'quantity' => max(1, absint(get_post_meta($source_id, '_evqra_booking_quantity', true))),
        ];
    }
}

new EVQRA_Registration_Manager();