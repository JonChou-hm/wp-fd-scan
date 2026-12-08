<?php
/**
 * WordPress privacy integration for EventQora.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class EVQRA_Privacy {
    private const PAGE_SIZE = 50;
    private const ANONYMOUS_NAME = 'Anonymous';
    private const ANONYMOUS_EMAIL = 'deleted@site.invalid';

    public static function register() {
        add_filter('wp_privacy_personal_data_exporters', [__CLASS__, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [__CLASS__, 'register_eraser']);
        add_action('admin_init', [__CLASS__, 'add_privacy_policy_content']);
        add_action('delete_user', [__CLASS__, 'handle_user_deletion'], 10, 3);
    }

    public static function register_exporter($exporters) {
        $exporters['eventqora'] = [
            'exporter_friendly_name' => __('EventQora', 'eventqora'),
            'callback' => [__CLASS__, 'export_personal_data'],
        ];
        return $exporters;
    }

    public static function register_eraser($erasers) {
        $erasers['eventqora'] = [
            'eraser_friendly_name' => __('EventQora', 'eventqora'),
            'callback' => [__CLASS__, 'erase_personal_data'],
        ];
        return $erasers;
    }

    public static function add_privacy_policy_content() {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content = '<p class="privacy-policy-tutorial">' .
            esc_html__('Suggested text for the site privacy policy. Review and adapt this text to the actual services and retention rules used by the site.', 'eventqora') .
            '</p>';

        $content .= '<h2>' . esc_html__('EventQora', 'eventqora') . '</h2>';
        $content .= '<p>' . esc_html__(
            'EventQora stores information submitted when visitors or customers register for events or purchase tickets. Depending on the site configuration, this may include name, email address, phone number, WordPress user ID, booking details, ticket and attendance information, and payment transaction references. This information is used to create and manage event registrations, bookings, attendee records, check-in, cancellations, refunds, notifications, and customer support.',
            'eventqora'
        ) . '</p>';

        $content .= '<p>' . esc_html__(
            'Booking and attendee information is retained for as long as the site operator needs it for event administration, customer service, accounting, fraud prevention, dispute handling, legal obligations, or other documented business purposes. Site administrators should define and publish their own retention periods.',
            'eventqora'
        ) . '</p>';

        $content .= '<p>' . esc_html__(
            'EventQora provides WordPress Personal Data Export and Erase integrations. Erasure anonymizes booking and attendee personal information while retaining limited transaction or booking records where those records are needed for accounting, fraud prevention, disputes, refunds, or other legitimate retention requirements.',
            'eventqora'
        ) . '</p>';

        $content .= '<h3>' . esc_html__('PayPal', 'eventqora') . '</h3>';
        $content .= '<p>' . sprintf(
            wp_kses(
                /* translators: %1$s: PayPal legal agreements URL; %2$s: PayPal privacy information URL. */
                __('When PayPal payments are enabled, the plugin communicates with PayPal to create, capture, verify, and refund payment transactions. Payment-related information required to process the transaction, such as the order amount, currency, transaction and provider references, is sent to or received from PayPal. Customers may also interact directly with PayPal during checkout. See the <a href="%1$s">PayPal legal agreements</a> and <a href="%2$s">PayPal privacy information</a> for details about PayPal processing.', 'eventqora'),
                ['a' => ['href' => []]]
            ),
            'https://www.paypal.com/legalhub/paypal/home',
            'https://www.paypal.com/us/privacy-center/home'
        ) . '</p>';

        $content .= '<h3>' . esc_html__('Google Maps Platform', 'eventqora') . '</h3>';
        $content .= '<p>' . sprintf(
            wp_kses(
                /* translators: %1$s: Google Maps Platform Terms URL; %2$s: Google Privacy Policy URL. */
                __('If Google Maps is enabled, event map functionality loads the Google Maps JavaScript API in the visitor’s browser. The browser then communicates with Google to provide map functionality. See the <a href="%1$s">Google Maps Platform Terms</a> and <a href="%2$s">Google Privacy Policy</a>.', 'eventqora'),
                ['a' => ['href' => []]]
            ),
            'https://cloud.google.com/maps-platform/terms',
            'https://policies.google.com/privacy'
        ) . '</p>';

        $content .= '<p>' . esc_html__(
            'The site operator is responsible for publishing the final privacy policy, determining the lawful basis for processing, configuring retention periods, and ensuring that enabled third-party services are used in accordance with their current terms and privacy requirements.',
            'eventqora'
        ) . '</p>';

        wp_add_privacy_policy_content(
            __('EventQora', 'eventqora'),
            wp_kses_post(wpautop($content, false))
        );
    }

    public static function export_personal_data($email_address, $page = 1) {
        global $wpdb;

        $email_address = sanitize_email($email_address);
        $page = max(1, absint($page));

        if (!is_email($email_address)) {
            return ['data' => [], 'done' => true];
        }

        $booking_ids = self::get_booking_ids($email_address, $page, self::PAGE_SIZE);
        $data = [];

        $user = get_user_by('email', $email_address);
        $user_id = $user instanceof WP_User ? (int) $user->ID : 0;

        foreach ($booking_ids as $booking_id) {
            $event_id = absint(get_post_meta($booking_id, '_evqra_booking_event_id', true));
            $booking_email = sanitize_email(get_post_meta($booking_id, '_evqra_booking_email', true));
            $booking_user_id = absint(get_post_meta($booking_id, '_evqra_booking_user_id', true));
            $booking_matches_request = $booking_email === $email_address || ($user_id && $booking_user_id === $user_id) || ($user_id && (int) get_post_field('post_author', $booking_id) === $user_id);

            if ($booking_matches_request) {
                $booking = [
                __('Booking ID', 'eventqora') => (string) $booking_id,
                __('Name', 'eventqora') => (string) get_post_meta($booking_id, '_evqra_booking_name', true),
                __('Email', 'eventqora') => (string) get_post_meta($booking_id, '_evqra_booking_email', true),
                __('Event', 'eventqora') => $event_id ? get_the_title($event_id) : '',
                __('Ticket', 'eventqora') => (string) get_post_meta($booking_id, '_evqra_booking_ticket', true),
                __('Quantity', 'eventqora') => (string) get_post_meta($booking_id, '_evqra_booking_quantity', true),
                __('Amount', 'eventqora') => (string) get_post_meta($booking_id, '_evqra_total_price', true),
                __('Currency', 'eventqora') => (string) get_post_meta($booking_id, '_evqra_currency', true),
                __('Booking status', 'eventqora') => (string) get_post_meta($booking_id, '_evqra_booking_status', true),
                __('Payment status', 'eventqora') => (string) get_post_meta($booking_id, '_evqra_payment_status', true),
                __('Created', 'eventqora') => (string) get_post_meta($booking_id, '_evqra_booking_created_at', true),
            ];

                $data[] = self::export_item(
                    'bookings',
                    __('EventQora — Bookings', 'eventqora'),
                    'booking-' . $booking_id,
                    $booking
                );
            }

            $attendees_table = self::table('evqra_attendees');
            if ($attendees_table) {
                $attendees = $wpdb->get_results($wpdb->prepare(
                    'SELECT id, ticket_name, name, email, phone, status, checked_in_at FROM %i WHERE booking_id=%d ORDER BY id ASC',
                    $attendees_table,
                    $booking_id
                ));

                foreach ($attendees as $attendee) {
                    if (sanitize_email($attendee->email) !== $email_address) {
                        continue;
                    }
                    $data[] = self::export_item(
                        'attendees',
                        __('EventQora — Attendees', 'eventqora'),
                        'attendee-' . (int) $attendee->id,
                        [
                            __('Booking ID', 'eventqora') => (string) $booking_id,
                            __('Ticket', 'eventqora') => (string) $attendee->ticket_name,
                            __('Name', 'eventqora') => (string) $attendee->name,
                            __('Email', 'eventqora') => (string) $attendee->email,
                            __('Phone', 'eventqora') => (string) $attendee->phone,
                            __('Status', 'eventqora') => (string) $attendee->status,
                            __('Checked in at', 'eventqora') => (string) $attendee->checked_in_at,
                        ]
                    );
                }
            }

            $attendance_table = self::table('evqra_event_attendance');
            if ($attendance_table) {
                $attendance = $wpdb->get_results($wpdb->prepare(
                    'SELECT id, attendee_name, attendee_email, quantity, checked_in_quantity, checked_in_at FROM %i WHERE source_type=%s AND source_id=%d AND attendee_email=%s ORDER BY id ASC',
                    $attendance_table,
                    'booking',
                    $booking_id,
                    $email_address
                ));

                foreach ($attendance as $row) {
                    $data[] = self::export_item(
                        'attendance',
                        __('EventQora — Attendance', 'eventqora'),
                        'attendance-' . (int) $row->id,
                        [
                            __('Booking ID', 'eventqora') => (string) $booking_id,
                            __('Name', 'eventqora') => (string) $row->attendee_name,
                            __('Email', 'eventqora') => (string) $row->attendee_email,
                            __('Quantity', 'eventqora') => (string) $row->quantity,
                            __('Checked in quantity', 'eventqora') => (string) $row->checked_in_quantity,
                            __('Checked in at', 'eventqora') => (string) $row->checked_in_at,
                        ]
                    );
                }
            }

            $payment_table = self::table('evqra_payment_transactions');
            if ($payment_table && $booking_matches_request) {
                $transactions = $wpdb->get_results($wpdb->prepare(
                    'SELECT id, gateway, transaction_type, status, provider_reference, amount, currency, created_at FROM %i WHERE booking_id=%d ORDER BY id ASC',
                    $payment_table,
                    $booking_id
                ));

                foreach ($transactions as $transaction) {
                    $data[] = self::export_item(
                        'payments',
                        __('EventQora — Payment Transactions', 'eventqora'),
                        'payment-' . (int) $transaction->id,
                        [
                            __('Booking ID', 'eventqora') => (string) $booking_id,
                            __('Gateway', 'eventqora') => (string) $transaction->gateway,
                            __('Transaction type', 'eventqora') => (string) $transaction->transaction_type,
                            __('Status', 'eventqora') => (string) $transaction->status,
                            __('Provider reference', 'eventqora') => (string) $transaction->provider_reference,
                            __('Amount', 'eventqora') => (string) $transaction->amount,
                            __('Currency', 'eventqora') => (string) $transaction->currency,
                            __('Created', 'eventqora') => (string) $transaction->created_at,
                        ]
                    );
                }
            }

            $cancellation_table = self::table('evqra_cancellations');
            if ($cancellation_table && $booking_matches_request) {
                $cancellations = $wpdb->get_results($wpdb->prepare(
                    'SELECT id, status, refund_status, amount, currency, reason, created_at, updated_at FROM %i WHERE source_type=%s AND source_id=%d ORDER BY id ASC',
                    $cancellation_table,
                    'booking',
                    $booking_id
                ));

                foreach ($cancellations as $cancellation) {
                    $data[] = self::export_item(
                        'cancellations',
                        __('EventQora — Cancellations', 'eventqora'),
                        'cancellation-' . (int) $cancellation->id,
                        [
                            __('Booking ID', 'eventqora') => (string) $booking_id,
                            __('Status', 'eventqora') => (string) $cancellation->status,
                            __('Refund status', 'eventqora') => (string) $cancellation->refund_status,
                            __('Amount', 'eventqora') => (string) $cancellation->amount,
                            __('Currency', 'eventqora') => (string) $cancellation->currency,
                            __('Reason', 'eventqora') => (string) $cancellation->reason,
                            __('Created', 'eventqora') => (string) $cancellation->created_at,
                            __('Updated', 'eventqora') => (string) $cancellation->updated_at,
                        ]
                    );
                }
            }
        }

        return [
            'data' => $data,
            'done' => count($booking_ids) < self::PAGE_SIZE,
        ];
    }

    public static function erase_personal_data($email_address, $page = 1) {
        $email_address = sanitize_email($email_address);
        $page = max(1, absint($page));

        if (!is_email($email_address)) {
            return [
                'items_removed' => false,
                'items_retained' => false,
                'messages' => [],
                'done' => true,
            ];
        }

        $booking_ids = self::get_booking_ids($email_address, $page, self::PAGE_SIZE);
        $removed = false;
        $user = get_user_by('email', $email_address);
        $user_id = $user instanceof WP_User ? (int) $user->ID : 0;

        foreach ($booking_ids as $booking_id) {
            $removed = self::anonymize_booking($booking_id, $email_address, $user_id) || $removed;
        }

        return [
            'items_removed' => $removed,
            'items_retained' => !empty($booking_ids),
            'messages' => !empty($booking_ids)
                ? [__('Booking and payment records are retained in anonymized form where required for accounting, refunds, fraud prevention, disputes, or other legitimate retention requirements.', 'eventqora')]
                : [],
            'done' => count($booking_ids) < self::PAGE_SIZE,
        ];
    }

    public static function handle_user_deletion($user_id, $reassign, $user) {
        if (!$user instanceof WP_User || empty($user->user_email)) {
            return;
        }

        $email = sanitize_email($user->user_email);
        if (!is_email($email)) {
            return;
        }

        $page = 1;
        do {
            $booking_ids = self::get_booking_ids($email, $page, 200, (int) $user_id);
            foreach ($booking_ids as $booking_id) {
                self::anonymize_booking($booking_id, $email, (int) $user_id);
            }
            $page++;
        } while (count($booking_ids) === 200);
    }

    private static function export_item($group_id, $group_label, $item_id, array $data) {
        $normalized = [];
        foreach ($data as $name => $value) {
            $normalized[] = [
                'name' => (string) $name,
                'value' => is_scalar($value) ? (string) $value : wp_json_encode($value),
            ];
        }

        return [
            'group_id' => sanitize_key($group_id),
            'group_label' => (string) $group_label,
            'item_id' => sanitize_key($item_id),
            'data' => $normalized,
        ];
    }

    private static function get_booking_ids($email, $page = 1, $limit = self::PAGE_SIZE, $user_id = 0) {
        global $wpdb;

        $email = sanitize_email($email);
        $page = max(1, absint($page));
        $limit = max(1, min(200, absint($limit)));
        $offset = ($page - 1) * $limit;
        $user_id = absint($user_id);

        $posts_table = $wpdb->posts;
        $postmeta_table = $wpdb->postmeta;
        $booking_ids = $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT p.ID
             FROM %i p
             LEFT JOIN %i pm_email ON pm_email.post_id=p.ID AND pm_email.meta_key=%s
             LEFT JOIN %i pm_user ON pm_user.post_id=p.ID AND pm_user.meta_key=%s
             WHERE p.post_type=%s
               AND (pm_email.meta_value=%s OR (%d > 0 AND (pm_user.meta_value=%d OR p.post_author=%d)))',
            $posts_table,
            $postmeta_table,
            '_evqra_booking_email',
            $postmeta_table,
            '_evqra_booking_user_id',
            'evqra_booking',
            $email,
            $user_id,
            $user_id,
            $user_id
        ));
        $matched = array_map('absint', (array) $booking_ids);

        $attendees_table = self::table('evqra_attendees');
        if ($attendees_table) {
            $attendee_ids = $wpdb->get_col($wpdb->prepare(
                'SELECT booking_id FROM %i WHERE email=%s',
                $attendees_table,
                $email
            ));
            $matched = array_merge($matched, array_map('absint', (array) $attendee_ids));
        }

        $attendance_table = self::table('evqra_event_attendance');
        if ($attendance_table) {
            $attendance_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT source_id FROM %i WHERE source_type='booking' AND attendee_email=%s",
                $attendance_table,
                $email
            ));
            $matched = array_merge($matched, array_map('absint', (array) $attendance_ids));
        }

        $matched = array_values(array_unique(array_filter($matched)));
        sort($matched, SORT_NUMERIC);

        return array_slice($matched, $offset, $limit);
    }

    private static function anonymize_booking($booking_id, $email, $target_user_id = 0) {
        global $wpdb;

        $booking_id = absint($booking_id);
        if (!$booking_id || get_post_type($booking_id) !== 'evqra_booking') {
            return false;
        }

        $removed = false;
        $anonymous_name = function_exists('wp_privacy_anonymize_data')
            ? wp_privacy_anonymize_data('text')
            : self::ANONYMOUS_NAME;
        $anonymous_email = function_exists('wp_privacy_anonymize_data')
            ? wp_privacy_anonymize_data('email')
            : self::ANONYMOUS_EMAIL;

        $stored_email = sanitize_email(get_post_meta($booking_id, '_evqra_booking_email', true));
        $booking_user_id = absint(get_post_meta($booking_id, '_evqra_booking_user_id', true));
        $booking_matches_request = $stored_email === $email || ($target_user_id && $booking_user_id === $target_user_id) || ($target_user_id && (int) get_post_field('post_author', $booking_id) === $target_user_id);
        if ($booking_matches_request) {
            $post = get_post($booking_id);
            if ($post && ($post->post_author || $post->post_title !== '')) {
                wp_update_post([
                    'ID' => $booking_id,
                    /* translators: %d: Booking ID. */
                    'post_title' => sprintf(__('Booking #%d', 'eventqora'), $booking_id),
                    'post_author' => 0,
                ]);
                clean_post_cache($booking_id);
                $removed = true;
            }

            update_post_meta($booking_id, '_evqra_booking_name', $anonymous_name);
            update_post_meta($booking_id, '_evqra_booking_email', $anonymous_email);
            update_post_meta($booking_id, '_evqra_booking_user_id', 0);
            delete_post_meta($booking_id, '_evqra_booking_phone');
            delete_post_meta($booking_id, '_evqra_booking_notes');
            delete_post_meta($booking_id, '_evqra_booking_attendees');
            $removed = true;
        }

        $attendees_table = self::table('evqra_attendees');
        if ($attendees_table) {
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i
                 SET name=%s, email=%s, phone='', updated_at=%s
                 WHERE booking_id=%d AND email=%s",
                $attendees_table,
                $anonymous_name,
                $anonymous_email,
                current_time('mysql', true),
                $booking_id,
                $email
            ));
            if ($updated !== false && $updated > 0) {
                $removed = true;
            }
        }

        $attendance_table = self::table('evqra_event_attendance');
        if ($attendance_table) {
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i
                 SET attendee_name=%s, attendee_email=%s, user_id=0, updated_at=%s
                 WHERE source_type='booking' AND source_id=%d AND attendee_email=%s",
                $attendance_table,
                $anonymous_name,
                $anonymous_email,
                current_time('mysql', true),
                $booking_id,
                $email
            ));
            if ($updated !== false && $updated > 0) {
                $removed = true;
            }
        }

        $payment_table = self::table('evqra_payment_transactions');
        if ($payment_table && $booking_matches_request) {
            $updated = $wpdb->query($wpdb->prepare(
                'UPDATE %i
                 SET provider_payload=NULL, error_message=NULL, updated_at=%s
                 WHERE booking_id=%d',
                $payment_table,
                current_time('mysql', true),
                $booking_id
            ));
            if ($updated !== false && $updated > 0) {
                $removed = true;
            }
        }

        $cancellation_table = self::table('evqra_cancellations');
        if ($cancellation_table && $booking_matches_request) {
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i
                 SET user_id=0, cancelled_by=0, reason='', updated_at=%s
                 WHERE source_type='booking' AND source_id=%d",
                $cancellation_table,
                current_time('mysql', true),
                $booking_id
            ));
            if ($updated !== false && $updated > 0) {
                $removed = true;
            }
        }

        return $removed;
    }

    private static function table($name) {
        global $wpdb;
        $table = $wpdb->prefix . sanitize_key($name);
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        return $exists === $table ? $table : '';
    }
}

EVQRA_Privacy::register();
