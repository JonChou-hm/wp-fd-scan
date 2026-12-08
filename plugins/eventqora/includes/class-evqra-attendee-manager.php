<?php

if (!defined('ABSPATH')) { exit; }

/**
 * Core attendee records for EventQora bookings and tickets.
 */
final class EVQRA_Attendee_Manager {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'evqra_attendees';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $table_sql = esc_sql($table);
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table_sql} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) unsigned NOT NULL,
            booking_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
            event_id bigint(20) unsigned NOT NULL,
            ticket_key varchar(191) NOT NULL DEFAULT '',
            ticket_name varchar(191) NOT NULL DEFAULT '',
            attendee_index int(10) unsigned NOT NULL DEFAULT 1,
            token char(36) NOT NULL,
            name varchar(191) NOT NULL,
            email varchar(191) NOT NULL,
            phone varchar(50) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'active',
            checked_in_at datetime NULL,
            checked_in_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY booking_attendee (booking_id, attendee_index),
            UNIQUE KEY token (token),
            KEY event_id (event_id),
            KEY booking_id (booking_id),
            KEY booking_item_id (booking_item_id),
            KEY email (email),
            KEY ticket_key (event_id, ticket_key),
            KEY checkin (event_id, status, checked_in_at)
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
        foreach (['id','booking_id','booking_item_id','event_id','ticket_key','ticket_name','attendee_index','token','name','email','phone','status','checked_in_at','checked_in_by','created_at','updated_at'] as $column) {
            if (!in_array($column, $columns, true)) return false;
        }
        return true;
    }

    public static function save_booking_attendees($booking_id, $attendees) {
        $normalized = [];
        $event_id = absint(get_post_meta(absint($booking_id), '_evqra_booking_event_id', true));
        $ticket_key = sanitize_key(get_post_meta(absint($booking_id), '_evqra_booking_ticket_key', true));
        $ticket_name = sanitize_text_field(get_post_meta(absint($booking_id), '_evqra_booking_ticket_title', true) ?: get_post_meta(absint($booking_id), '_evqra_booking_ticket', true));
        foreach ((array)$attendees as $attendee) {
            if (!is_array($attendee)) continue;
            $attendee['booking_item_id'] = 0;
            $attendee['ticket_key'] = $ticket_key;
            $attendee['ticket_name'] = $ticket_name;
            $normalized[] = $attendee;
        }
        return self::save_mixed_booking_attendees($booking_id, $normalized, $event_id);
    }

    public static function save_mixed_booking_attendees($booking_id, $attendees, $event_id = 0) {
        global $wpdb;
        $booking_id = absint($booking_id);
        if (!$booking_id || !is_array($attendees) || !self::verify_schema()) return [];
        $event_id = $event_id ?: absint(get_post_meta($booking_id, '_evqra_booking_event_id', true));
        if (!$event_id) return [];
        $table = self::table();
        $now = current_time('mysql', true);
        $ids = [];
        foreach (array_values($attendees) as $index => $attendee) {
            if (!is_array($attendee)) continue;
            $name = sanitize_text_field($attendee['name'] ?? '');
            $email = sanitize_email($attendee['email'] ?? '');
            $phone = sanitize_text_field($attendee['phone'] ?? '');
            if (!$name || !is_email($email)) continue;
            $item_id = absint($attendee['booking_item_id'] ?? 0);
            $ticket_key = sanitize_key($attendee['ticket_key'] ?? '');
            $ticket_name = sanitize_text_field($attendee['ticket_name'] ?? '');
            $attendee_index = $index + 1;

            $existing = $wpdb->get_row($wpdb->prepare(
                'SELECT id, token, checked_in_at FROM %i WHERE booking_id=%d AND attendee_index=%d LIMIT 1',
                $table, $booking_id, $attendee_index
            ));
            $token = ($existing && $existing->token) ? $existing->token : wp_generate_uuid4();
            $data = [
                'booking_id'=>$booking_id, 'booking_item_id'=>$item_id, 'event_id'=>$event_id,
                'ticket_key'=>$ticket_key, 'ticket_name'=>$ticket_name, 'attendee_index'=>$attendee_index,
                'token'=>$token, 'name'=>$name, 'email'=>$email, 'phone'=>$phone, 'status'=>'active',
                'updated_at'=>$now
            ];
            if ($existing) {

                $updated = $wpdb->update($table, $data, ['id'=>(int)$existing->id],
                    ['%d','%d','%d','%s','%s','%d','%s','%s','%s','%s','%s','%s'], ['%d']);
                if ($updated !== false) {
                    $ids[] = (int)$existing->id;
                    if (class_exists('EVQRA_Event_Bus')) EVQRA_Event_Bus::dispatch_after_commit('attendee.updated', ['attendee_id'=>(int)$existing->id,'booking_id'=>$booking_id,'event_id'=>$event_id], 'core', [], 'attendee', (int)$existing->id, 1);
                }
            } else {
                $data['created_at'] = $now;

                $inserted = $wpdb->insert($table, $data,
                    ['%d','%d','%d','%s','%s','%d','%s','%s','%s','%s','%s','%s']);
                if ($inserted) {
                    $attendee_id=(int)$wpdb->insert_id;
                    $ids[]=$attendee_id;
                    if (class_exists('EVQRA_Event_Bus')) EVQRA_Event_Bus::dispatch_after_commit('attendee.created', ['attendee_id'=>$attendee_id,'booking_id'=>$booking_id,'event_id'=>$event_id], 'core', [], 'attendee', $attendee_id, 1);
                }
            }
        }
        return $ids;
    }

    public static function delete_by_booking($booking_id) {
        global $wpdb;
        $booking_id = absint($booking_id);
        if (!$booking_id || !self::verify_schema()) return;

        $wpdb->delete(self::table(), ['booking_id' => $booking_id], ['%d']);
    }

    public static function get_by_booking($booking_id) {
        global $wpdb;
        $booking_id = absint($booking_id);
        if (!$booking_id || !self::verify_schema()) return [];
return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE booking_id=%d AND status='active' ORDER BY attendee_index ASC",
            self::table(),
            $booking_id
        ));
    }

    public static function get($attendee_id) {
        global $wpdb;
        $attendee_id = absint($attendee_id);
        if (!$attendee_id || !self::verify_schema()) return null;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", self::table(), $attendee_id));
    }

    public static function check_in($attendee_id, $user_id = 0) {
        global $wpdb;
        $attendee = self::get($attendee_id);
        if (!$attendee) return new WP_Error('attendee_not_found', __('The attendee could not be found.', 'eventqora'), ['status'=>404]);

        $booking_status = sanitize_key(get_post_meta((int)$attendee->booking_id, '_evqra_booking_status', true));
        if ($booking_status !== 'confirmed') {
            return new WP_Error('booking_not_confirmed', __('Only confirmed bookings can be checked in.', 'eventqora'), ['status'=>409]);
        }
        if ($attendee->checked_in_at) return ['id'=>(int)$attendee->id, 'checked_in'=>true];

        $now = current_time('mysql', true);

        $updated = $wpdb->update(self::table(), [
            'checked_in_at'=>$now, 'checked_in_by'=>absint($user_id), 'updated_at'=>$now,
        ], ['id'=>(int)$attendee->id], ['%s','%d','%s'], ['%d']);
        if ($updated === false) return new WP_Error('attendee_checkin_failed', __('Unable to record the attendee check-in.', 'eventqora'), ['status'=>500]);

        do_action('evqra_individual_attendee_checked_in', (int)$attendee->id, (int)$attendee->booking_id);
        if (class_exists('EVQRA_Event_Bus')) EVQRA_Event_Bus::dispatch_after_commit('attendee.checked_in', ['attendee_id'=>(int)$attendee->id,'booking_id'=>(int)$attendee->booking_id], 'core', [], 'attendee', (int)$attendee->id, 1);
        return ['id'=>(int)$attendee->id, 'checked_in'=>true];
    }

    public static function undo_check_in($attendee_id) {
        global $wpdb;
        $attendee = self::get($attendee_id);
        if (!$attendee) return new WP_Error('attendee_not_found', __('The attendee could not be found.', 'eventqora'), ['status'=>404]);


        $updated = $wpdb->update(self::table(), [
            'checked_in_at'=>null, 'checked_in_by'=>0, 'updated_at'=>current_time('mysql', true),
        ], ['id'=>(int)$attendee->id], ['%s','%d','%s'], ['%d']);
        if ($updated === false) return new WP_Error('attendee_checkin_undo_failed', __('Unable to undo the attendee check-in.', 'eventqora'), ['status'=>500]);

        do_action('evqra_individual_attendee_checkin_reverted', (int)$attendee->id, (int)$attendee->booking_id);
        if (class_exists('EVQRA_Event_Bus')) EVQRA_Event_Bus::dispatch_after_commit('attendee.checkin_reverted', ['attendee_id'=>(int)$attendee->id,'booking_id'=>(int)$attendee->booking_id], 'core', [], 'attendee', (int)$attendee->id, 1);
        return ['id'=>(int)$attendee->id, 'checked_in'=>false];
    }


    public function __construct() {
        add_action('wp_ajax_evqra_attendee_checkin_individual', [$this,'ajax_checkin']);
        add_action('wp_ajax_evqra_attendee_undo_checkin_individual', [$this,'ajax_undo_checkin']);
    }

    private function authorize_ajax() {
        check_ajax_referer('evqra_booking_details_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message'=>__('Permission denied.','eventqora')],403);
    }

    public function ajax_checkin() {
        $this->authorize_ajax();
        $id = absint(filter_input(INPUT_POST, 'attendee_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        $result = self::check_in($id, get_current_user_id());
        if (is_wp_error($result)) wp_send_json_error(['message'=>$result->get_error_message()], $result->get_error_data()['status'] ?? 400);
        wp_send_json_success(['attendee_id'=>$id,'checked_in'=>true]);
    }

    public function ajax_undo_checkin() {
        $this->authorize_ajax();
        $id = absint(filter_input(INPUT_POST, 'attendee_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        $result = self::undo_check_in($id);
        if (is_wp_error($result)) wp_send_json_error(['message'=>$result->get_error_message()], $result->get_error_data()['status'] ?? 400);
        wp_send_json_success(['attendee_id'=>$id,'checked_in'=>false]);
    }
}