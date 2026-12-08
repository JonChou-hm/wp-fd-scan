<?php

/**
 * Core cancellation and refund lifecycle for EventQora bookings and RSVPs.
 *
 * Provider-specific refund execution is intentionally deferred. Core owns
 * cancellation state, inventory restoration, refund state, and lifecycle hooks.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Cancellation_Manager {
    public const SOURCE_BOOKING = 'booking';
    public const SOURCE_RSVP = 'rsvp';

    public const REFUND_NOT_APPLICABLE = 'not_applicable';
    public const REFUND_NOT_REQUIRED = 'not_required';
    public const REFUND_REQUIRED = 'required';
    public const REFUND_REQUESTED = 'requested';
    public const REFUND_PROCESSING = 'processing';
    public const REFUND_REFUNDED = 'refunded';
    public const REFUND_FAILED = 'failed';

    public const SCHEMA_VERSION = '2.0.18';

    public function __construct() {
        add_action('template_redirect', [$this, 'handle_booking_cancellation_request'], 1);
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'evqra_cancellations';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        $table_sql = esc_sql($table);
        $sql = "CREATE TABLE `{$table_sql}` (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source_type varchar(20) NOT NULL,
            source_id bigint(20) unsigned NOT NULL,
            event_id bigint(20) unsigned NOT NULL DEFAULT 0,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'cancelled',
            refund_status varchar(20) NOT NULL DEFAULT 'not_applicable',
            amount decimal(18,4) NOT NULL DEFAULT 0,
            currency varchar(3) NOT NULL DEFAULT 'USD',
            reason varchar(191) NOT NULL DEFAULT '',
            cancelled_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY source (source_type, source_id),
            KEY event_status (event_id, status),
            KEY refund_status (refund_status),
            KEY user_status (user_id, status)
        ) {$charset};";
        dbDelta($sql);
        return self::verify_schema();
    }

    public static function verify_schema() {
        global $wpdb;
        $table = self::table();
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
            'id', 'source_type', 'source_id', 'event_id', 'user_id', 'status', 'refund_status',
            'amount', 'currency', 'reason', 'cancelled_by', 'created_at', 'updated_at',
        ] as $column) {
            if (!in_array($column, $columns, true)) return false;
        }

        $indexes = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i', $table)) as $index) {
            if (!empty($index->Key_name)) $indexes[$index->Key_name] = true;
        }
        foreach (['PRIMARY', 'source', 'event_status', 'refund_status', 'user_status'] as $index) {
            if (empty($indexes[$index])) return false;
        }

        return true;
    }

    public static function schema_version() {
        return self::SCHEMA_VERSION;
    }

    public function handle_booking_cancellation_request() {
        $request_method = strtoupper(sanitize_text_field(wp_unslash(filter_input(INPUT_SERVER, 'REQUEST_METHOD', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')));
        $booking_id = absint(filter_input(INPUT_POST, 'evqra_cancel_booking_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        if ('POST' !== $request_method || !$booking_id) return;
        if (!is_user_logged_in() || !is_page('my-bookings')) return;
        $nonce = filter_input(INPUT_POST, 'evqra_cancel_booking_nonce', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        if (!wp_verify_nonce($nonce, 'evqra_cancel_booking_action')) {
            $this->redirect_with_message(__('Your session could not be verified. Please refresh the page and try again.', 'eventqora'), 'error');
        }

        $result = self::cancel_booking($booking_id, get_current_user_id());
        if (is_wp_error($result)) {
            $this->redirect_with_message($result->get_error_message(), 'error');
        }

        $this->redirect_with_message($result['message'], 'success');
    }

    private function redirect_with_message($message, $type) {
        $target = wp_get_referer() ?: home_url('/my-bookings/');
        wp_safe_redirect(add_query_arg([
            'evqra_cancel_message' => rawurlencode($message),
            'evqra_cancel_type' => sanitize_key($type),
        ], $target));
        exit;
    }

    public static function booking_can_cancel($booking_id) {
        $booking_id = absint($booking_id);
        $status = sanitize_key(get_post_meta($booking_id, '_evqra_booking_status', true));
        return $booking_id && get_post_type($booking_id) === 'evqra_booking' && in_array($status, ['confirmed', 'pending_payment'], true);
    }

    public static function cancel_booking($booking_id, $actor_id = 0, $reason = '') {
        $booking_id = absint($booking_id);
        $actor_id = absint($actor_id);
        if (!$booking_id || get_post_type($booking_id) !== 'evqra_booking') {
            return new WP_Error('invalid_booking', __('Invalid booking.', 'eventqora'), ['status' => 400]);
        }

        $owner_id = absint(get_post_meta($booking_id, '_evqra_booking_user_id', true));
        if ($actor_id && $actor_id !== $owner_id && !current_user_can('edit_post', $booking_id)) {
            return new WP_Error('forbidden', __('You are not allowed to cancel this booking.', 'eventqora'), ['status' => 403]);
        }

        $event_id = absint(get_post_meta($booking_id, '_evqra_booking_event_id', true));
        $status = sanitize_key(get_post_meta($booking_id, '_evqra_booking_status', true));
        if ($status === 'cancelled') {
            return self::record_existing_cancellation(self::SOURCE_BOOKING, $booking_id);
        }
        if (!in_array($status, ['confirmed', 'pending_payment'], true)) {
            return new WP_Error('booking_not_cancellable', __('This booking can no longer be cancelled.', 'eventqora'), ['status' => 409]);
        }

        $existing = self::get(self::SOURCE_BOOKING, $booking_id);
        if ($existing && $existing->status === 'cancelled') return self::format_result($existing);

        $quantity = max(1, absint(get_post_meta($booking_id, '_evqra_booking_quantity', true)));
        $inventory_id = absint(get_post_meta($booking_id, '_evqra_booking_inventory_id', true));
        $occurrence_id = absint(get_post_meta($booking_id, '_evqra_booking_occurrence_id', true));
        $amount = round((float) get_post_meta($booking_id, '_evqra_total_price', true), 4);
        $currency = strtoupper(sanitize_text_field(get_post_meta($booking_id, '_evqra_currency', true) ?: get_option('evqra_currency', 'USD')));
        $payment_status = sanitize_key(get_post_meta($booking_id, '_evqra_payment_status', true));
        $refund_status = $amount <= 0 ? self::REFUND_NOT_REQUIRED : ($payment_status === 'paid' ? self::REFUND_REQUIRED : self::REFUND_NOT_REQUIRED);

        if ($status === 'pending_payment') {
            if (class_exists('EVQRA_Ticket_Reservation')) {
                $release_result = EVQRA_Ticket_Reservation::release_all($booking_id, EVQRA_Ticket_Reservation::CANCELLED);
                if ($release_result === false) {
                    return new WP_Error('inventory_release_failed', __('Unable to release the reserved tickets.', 'eventqora'), ['status' => 500]);
                }
            }
        } elseif (class_exists('EVQRA_Booking_Item_Manager')) {
            $items = EVQRA_Booking_Item_Manager::get_by_booking($booking_id);
            if ($items) {
                foreach ($items as $item) {
                    $item_id = absint($item->inventory_id);
                    $qty = max(1, absint($item->quantity));
                    $scope = $occurrence_id ? 'occurrence' : 'event';
                    $ok = false;
                    if ($scope === 'occurrence' && class_exists('EVQRA_Occurrence_Inventory')) {
                        $ok = EVQRA_Occurrence_Inventory::cancel_sale($item_id, $qty);
                    } elseif (class_exists('EVQRA_Ticket_Inventory')) {
                        $ok = EVQRA_Ticket_Inventory::cancel_sale($item_id, $qty);
                    }
                    if (!$ok) {
                        return new WP_Error('inventory_restore_failed', __('Unable to restore the cancelled ticket inventory.', 'eventqora'), ['status' => 500]);
                    }
                }
            } elseif ($inventory_id && class_exists('EVQRA_Ticket_Inventory')) {
                if (!EVQRA_Ticket_Inventory::cancel_sale($inventory_id, $quantity)) {
                    return new WP_Error('inventory_restore_failed', __('Unable to restore the cancelled ticket inventory.', 'eventqora'), ['status' => 500]);
                }
            }
        } elseif ($inventory_id && class_exists('EVQRA_Ticket_Inventory')) {
            if (!EVQRA_Ticket_Inventory::cancel_sale($inventory_id, $quantity)) {
                return new WP_Error('inventory_restore_failed', __('Unable to restore the cancelled ticket inventory.', 'eventqora'), ['status' => 500]);
            }
        }
        $status_transition = class_exists('EVQRA_Booking_State_Machine')
            ? EVQRA_Booking_State_Machine::transition($booking_id, EVQRA_Booking_State_Machine::CANCELLED, ['source' => 'booking_cancellation', 'actor_id' => $actor_id])
            : true;
        if (is_wp_error($status_transition)) {
            return $status_transition;
        }
        update_post_meta($booking_id, '_evqra_payment_status', $payment_status === 'paid' ? 'refund_required' : 'cancelled');
        update_post_meta($booking_id, '_evqra_cancelled_at', current_time('mysql', true));
        update_post_meta($booking_id, '_evqra_refund_status', $refund_status);
        delete_post_meta($booking_id, '_evqra_reservation_expires_at');

        $existing = self::get(self::SOURCE_BOOKING, $booking_id);
        if (!$existing) {
            global $wpdb;
            $now = current_time('mysql', true);
            $wpdb->insert(self::table(), [
                'source_type' => self::SOURCE_BOOKING,
                'source_id' => $booking_id,
                'event_id' => $event_id,
                'user_id' => $owner_id,
                'status' => 'cancelled',
                'refund_status' => $refund_status,
                'amount' => $amount,
                'currency' => $currency,
                'reason' => sanitize_text_field($reason),
                'cancelled_by' => $actor_id ?: get_current_user_id(),
                'created_at' => $now,
                'updated_at' => $now,
            ], ['%s','%d','%d','%d','%s','%s','%f','%s','%s','%d','%s','%s']);
        }

        do_action('evqra_booking_cancelled', $booking_id, $event_id, $quantity, $refund_status);
        if ($refund_status === self::REFUND_REQUIRED) {
            do_action('evqra_booking_refund_required', $booking_id, $amount, $currency);
        }

        return [
            'source_type' => self::SOURCE_BOOKING,
            'source_id' => $booking_id,
            'status' => 'cancelled',
            'refund_status' => $refund_status,
            'amount' => $amount,
            'currency' => $currency,
            'message' => $refund_status === self::REFUND_REQUIRED
                ? __('Booking cancelled. A refund is required; automatic provider processing is deferred to the payment extension.', 'eventqora')
                : __('Booking cancelled successfully. Your place has been released.', 'eventqora'),
        ];
    }

    public static function request_refund($booking_id, $actor_id = 0) {
        $record = self::get(self::SOURCE_BOOKING, $booking_id);
        if (!$record) return new WP_Error('cancellation_not_found', __('Cancellation record not found.', 'eventqora'), ['status' => 404]);
        if ($actor_id && $actor_id !== absint($record->cancelled_by) && !current_user_can('manage_options')) {
            return new WP_Error('forbidden', __('You are not allowed to request a refund.', 'eventqora'), ['status' => 403]);
        }
        if ($record->refund_status === self::REFUND_NOT_REQUIRED || $record->refund_status === self::REFUND_REFUNDED) return self::format_result($record);

        self::update_refund_status($record->id, self::REFUND_REQUESTED);
        update_post_meta($booking_id, '_evqra_refund_status', self::REFUND_REQUESTED);
        do_action('evqra_booking_refund_requested', $booking_id, (float) $record->amount, $record->currency);
        return self::format_result(self::get(self::SOURCE_BOOKING, $booking_id));
    }

    public static function set_refund_status($booking_id, $status, $gateway = '', $provider_reference = '') {
        $allowed = [self::REFUND_REQUESTED, self::REFUND_PROCESSING, self::REFUND_REFUNDED, self::REFUND_FAILED];
        if (!in_array($status, $allowed, true)) return new WP_Error('invalid_refund_status', __('Invalid refund status.', 'eventqora'), ['status' => 400]);
        $record = self::get(self::SOURCE_BOOKING, $booking_id);
        if (!$record) return new WP_Error('cancellation_not_found', __('Cancellation record not found.', 'eventqora'), ['status' => 404]);

        self::update_refund_status($record->id, $status);
        update_post_meta($booking_id, '_evqra_refund_status', $status);
        if ($gateway !== '') update_post_meta($booking_id, '_evqra_refund_gateway', sanitize_key($gateway));
        if ($provider_reference !== '') update_post_meta($booking_id, '_evqra_refund_reference', sanitize_text_field($provider_reference));
        if ($status === self::REFUND_REFUNDED) {
            $transition = class_exists('EVQRA_Booking_State_Machine')
                ? EVQRA_Booking_State_Machine::transition($booking_id, EVQRA_Booking_State_Machine::REFUNDED, ['source' => 'refund', 'gateway' => sanitize_key($gateway)])
                : true;
            if (is_wp_error($transition)) {
                return $transition;
            }
            update_post_meta($booking_id, '_evqra_payment_status', 'refunded');
            do_action('evqra_booking_refunded', $booking_id, (float) $record->amount, $record->currency, $gateway, $provider_reference);
        } elseif ($status === self::REFUND_FAILED) {
            do_action('evqra_booking_refund_failed', $booking_id, (float) $record->amount, $record->currency, $gateway);
        }
        return self::format_result(self::get(self::SOURCE_BOOKING, $booking_id));
    }

    public static function cancel_rsvp($registration_id, $token = '', $actor_id = 0) {
        $registration_id = absint($registration_id);
        $row = class_exists('EVQRA_RSVP_Manager') ? EVQRA_RSVP_Manager::get($registration_id) : null;
        if (!$row) return new WP_Error('not_found', __('RSVP registration not found.', 'eventqora'), ['status' => 404]);
        if ($actor_id && $actor_id !== absint($row->user_id) && !current_user_can('edit_post', absint($row->event_id))) {
            $token = '';
        }
        $result = EVQRA_RSVP_Manager::cancel($registration_id, $token);
        if (is_wp_error($result)) return $result;
        do_action('evqra_registration_cancelled', $registration_id, absint($row->event_id), $row->occurrence_key);
        return [
            'source_type' => self::SOURCE_RSVP,
            'source_id' => $registration_id,
            'status' => 'cancelled',
            'refund_status' => self::REFUND_NOT_APPLICABLE,
            'message' => $result['message'] ?? __('RSVP cancelled successfully.', 'eventqora'),
        ];
    }

    public static function get($source_type, $source_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE source_type = %s AND source_id = %d LIMIT 1',
            self::table(),
            sanitize_key($source_type),
            absint($source_id)
        ));
    }

    private static function update_refund_status($id, $status) {
        global $wpdb;
        $wpdb->update(self::table(), ['refund_status' => $status, 'updated_at' => current_time('mysql', true)], ['id' => absint($id)], ['%s','%s'], ['%d']);
    }

    private static function record_existing_cancellation($source_type, $source_id) {
        $record = self::get($source_type, $source_id);
        return $record ? self::format_result($record) : new WP_Error('cancellation_not_found', __('Cancellation record not found.', 'eventqora'), ['status' => 404]);
    }

    private static function format_result($record) {
        return [
            'source_type' => $record->source_type,
            'source_id' => (int) $record->source_id,
            'status' => $record->status,
            'refund_status' => $record->refund_status,
            'amount' => (float) $record->amount,
            'currency' => $record->currency,
            'message' => $record->refund_status === self::REFUND_REQUIRED
                ? __('Booking is cancelled and requires refund processing.', 'eventqora')
                : __('Cancellation recorded.', 'eventqora'),
        ];
    }
}

new EVQRA_Cancellation_Manager();


