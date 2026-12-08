<?php
/**
 * Core notification lifecycle for EventQora.
 *
 * Reuses EVQRA_Email_Helper and the existing WordPress Settings API. Provider-
 * specific transports such as SMS/WhatsApp remain extension territory.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Notification_Manager {

    private const DEFAULT_TEMPLATES = [
        'attendee_checkin' => [
            'label' => 'Attendee Check-in Email',
            'subject' => 'Check-in recorded: {event_name}',
            'content' => "Hi {user_name},\n\nA check-in was recorded for {event_name}.\nChecked in: {quantity}\nTotal checked in: {checked_in_quantity}\n",
        ],
    ];

    public function __construct() {
        // Email notification settings are rendered by EVQRA_Global_Settings so every notification
        // uses the same interactive card UI and the shared Settings API registration.
        add_action('evqra_booking_pending', [$this, 'on_booking_pending'], 10, 2);
        add_action('evqra_booking_confirmed', [$this, 'on_booking_confirmed'], 10, 2);
        add_action('evqra_booking_cancelled', [$this, 'on_booking_cancelled'], 10, 4);
        add_action('evqra_booking_refunded', [$this, 'on_booking_refunded'], 10, 5);


        add_action('evqra_attendee_checked_in', [$this, 'on_attendee_checked_in'], 10, 4);
        add_action('evqra_individual_attendee_checked_in', [$this, 'on_individual_attendee_checked_in'], 10, 2);
    }

    public function register_email_settings_fields() {
        foreach (self::DEFAULT_TEMPLATES as $key => $template) {
            add_settings_field(
                'evqra_notification_' . $key,
                __('Attendee Check-in Email', 'eventqora'),
                [$this, 'render_email_field'],
                'evqra-settings-email',
                'evqra_email_section',
                ['key' => $key, 'default' => $template]
            );
        }
    }

    public function render_email_field($args) {
        $key = sanitize_key($args['key'] ?? '');
        $defaults = $args['default'] ?? [];
        $settings = get_option('evqra_event_email_settings', []);
        $value = isset($settings[$key]) && is_array($settings[$key]) ? $settings[$key] : [];
        $enabled = isset($value['enabled']) ? !empty($value['enabled']) : false;
        $subject = isset($value['subject']) ? $value['subject'] : ($defaults['subject'] ?? '');
        $content = isset($value['content']) ? $value['content'] : ($defaults['content'] ?? '');

        echo '<fieldset class="evqra-email-field">';
        echo '<label><input type="hidden" name="evqra_event_email_settings[' . esc_attr($key) . '][enabled]" value="0" />';
        echo '<input type="checkbox" name="evqra_event_email_settings[' . esc_attr($key) . '][enabled]" value="1" ' . checked($enabled, true, false) . ' /> ';
        echo esc_html__('Enable this notification', 'eventqora') . '</label>';
        echo '<p><label for="evqra-email-subject-' . esc_attr($key) . '">' . esc_html__('Subject', 'eventqora') . '</label><br>';
        echo '<input type="text" class="large-text" id="evqra-email-subject-' . esc_attr($key) . '" name="evqra_event_email_settings[' . esc_attr($key) . '][subject]" value="' . esc_attr($subject) . '" /></p>';
        echo '<p><label for="evqra-email-content-' . esc_attr($key) . '">' . esc_html__('Content', 'eventqora') . '</label><br>';
        echo '<textarea class="large-text" rows="6" id="evqra-email-content-' . esc_attr($key) . '" name="evqra_event_email_settings[' . esc_attr($key) . '][content]">' . esc_textarea($content) . '</textarea></p>';
        echo '<p class="description">' . esc_html__('Available placeholders: {user_name}, {user_email}, {event_name}, {event_date}, {booking_id}, {quantity}, {checked_in_quantity}, {refund_status}, {refund_amount}, {currency}.', 'eventqora') . '</p>';
        echo '</fieldset>';
    }

    public static function notify($type, $to, array $placeholders = [], $is_admin = false) {
        if (!$to) return false;
        $type = sanitize_key($type);
        if ($type === '') return false;
        if ($is_admin && get_option('evqra_disable_admin_emails')) return false;
        if (!$is_admin && get_option('evqra_disable_frontend_emails')) return false;
        $settings = get_option('evqra_event_email_settings', []);
        if (empty($settings[$type]['enabled'])) return false;

        $sent = EVQRA_Email_Helper::send_email($type, $to, $placeholders, $is_admin);
        if ($sent) {
            do_action('evqra_notification_dispatched', $type, $to, $placeholders, $is_admin);
        }
        return (bool) $sent;
    }

    public function on_booking_pending($booking_id, $event_id) {
        $booking = $this->booking_context($booking_id, $event_id);
        if (!$booking || !$booking['email']) return;
        self::notify('booking_pending', $booking['email'], $booking['placeholders']);
    }

    public function on_booking_confirmed($booking_id, $event_id) {
        $booking = $this->booking_context($booking_id, $event_id);
        if (!$booking || !$booking['email']) return;
        self::notify('booking_confirmation', $booking['email'], $booking['placeholders']);
    }

    public function on_booking_cancelled($booking_id, $event_id, $quantity, $refund_status) {
        $booking = $this->booking_context($booking_id, $event_id);
        if (!$booking || !$booking['email']) return;
        $booking['placeholders']['quantity'] = absint($quantity);
        $booking['placeholders']['refund_status'] = sanitize_key($refund_status);
        self::notify('booking_cancellation', $booking['email'], $booking['placeholders']);
    }

    public function on_booking_refunded($booking_id, $amount, $currency, $gateway = '', $provider_reference = '') {
        $booking = $this->booking_context($booking_id, 0);
        if (!$booking || !$booking['email']) return;
        $booking['placeholders']['refund_amount'] = number_format((float) $amount, 2, '.', '');
        $booking['placeholders']['currency'] = strtoupper((string) $currency);
        $booking['placeholders']['refund_gateway'] = sanitize_key($gateway);
        $booking['placeholders']['refund_reference'] = sanitize_text_field($provider_reference);
        self::notify('booking_refund', $booking['email'], $booking['placeholders']);
    }

    public function on_attendee_checked_in($source_type, $source_id, $quantity, $checked_in_quantity) {
        $source_type = sanitize_key($source_type);
        $source_id = absint($source_id);
        $quantity = absint($quantity);
        $checked_in_quantity = absint($checked_in_quantity);
        if ($source_type === 'booking') {
            $booking = $this->booking_context($source_id, 0);
            if (!$booking || !$booking['email']) return;
            $booking['placeholders']['quantity'] = $quantity;
            $booking['placeholders']['checked_in_quantity'] = $checked_in_quantity;
            self::notify('attendee_checkin', $booking['email'], $booking['placeholders']);
        }
    }

    public function on_individual_attendee_checked_in($attendee_id, $booking_id) {
        $attendee_id = absint($attendee_id);
        $booking_id = absint($booking_id);
        if (!$attendee_id || !$booking_id) return;

        global $wpdb;
        $table = $wpdb->prefix . 'evqra_attendees';
        $table = EVQRA_Core::db_table($table);
        $attendee = $wpdb->get_row($wpdb->prepare(
            'SELECT name, email, ticket_name, booking_id FROM %i WHERE id = %d LIMIT 1',
            $table,
            $attendee_id
        ));
        if (!$attendee || (int) $attendee->booking_id !== $booking_id) return;

        $booking = $this->booking_context($booking_id, 0);
        if (!$booking || !$booking['email']) return;

        $recipient = is_email($attendee->email) ? sanitize_email($attendee->email) : $booking['email'];
        $booking['placeholders']['user_name'] = sanitize_text_field($attendee->name ?: $booking['placeholders']['user_name']);
        $booking['placeholders']['user_email'] = $recipient;
        $booking['placeholders']['ticket_name'] = sanitize_text_field($attendee->ticket_name);
        $booking['placeholders']['quantity'] = 1;
        $booking['placeholders']['checked_in_quantity'] = 1;

        self::notify('attendee_checkin', $recipient, $booking['placeholders']);
    }

    private function booking_context($booking_id, $event_id = 0) {
        $booking_id = absint($booking_id);
        if (!$booking_id || get_post_type($booking_id) !== 'evqra_booking') return false;
        $event_id = $event_id ? absint($event_id) : absint(get_post_meta($booking_id, '_evqra_booking_event_id', true));
        $email = sanitize_email(get_post_meta($booking_id, '_evqra_booking_email', true));
        if (!is_email($email)) return false;
        $placeholders = $this->event_placeholders($event_id, [
            'booking_id' => $booking_id,
            'quantity' => max(1, absint(get_post_meta($booking_id, '_evqra_booking_quantity', true))),
            'ticket_name' => sanitize_text_field(get_post_meta($booking_id, '_evqra_booking_ticket_title', true) ?: get_post_meta($booking_id, '_evqra_booking_ticket', true)),
            'payment_status' => sanitize_key(get_post_meta($booking_id, '_evqra_payment_status', true)),
        ]);
        $placeholders['user_name'] = sanitize_text_field(get_post_meta($booking_id, '_evqra_booking_name', true));
        $placeholders['user_email'] = $email;
        return ['email' => $email, 'placeholders' => $placeholders];
    }

    private function event_placeholders($event_id, array $extra = []) {
        $event_id = absint($event_id);
        $date = '';
        if ($event_id && class_exists('EVQRA_Core')) {
            $start = EVQRA_Core::event_datetime($event_id, 'start');
            if ($start instanceof DateTimeInterface) {
                $date = wp_date(get_option('date_format') . ' ' . get_option('time_format'), $start->getTimestamp(), EVQRA_Core::event_timezone($event_id));
            }
        }
        return array_merge([
            'user_name' => '',
            'user_email' => '',
            'event_name' => $event_id ? get_the_title($event_id) : '',
            'event_date' => $date,
            'event_url' => $event_id ? get_permalink($event_id) : '',
        ], $extra);
    }
}

