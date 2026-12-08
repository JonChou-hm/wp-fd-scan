<?php
/**
 * EventQora core helpers and lifecycle services.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Core {
    public const DB_VERSION = '2.0.17';

    /**
     * Return an EventQora database table identifier.
     *
     * @param string $table Database table name.
     * @return string Database table name.
     */
    public static function db_table($table) {
        return (string) $table;
    }

    /**
     * Emit a debug diagnostic through the WordPress debug system without requiring
     * direct PHP logging functions. Sites may attach their own listener to the
     * EventQora debug action when running on older WordPress versions.
     *
     * @param string $message Diagnostic message.
     */
    public static function debug_log($message) {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return;
        }

        $message = is_scalar($message) ? (string) $message : wp_json_encode($message);
        do_action('evqra_debug_log', $message);

        if (function_exists('wp_trigger_error')) {
            wp_trigger_error(__METHOD__, wp_strip_all_tags($message), E_USER_NOTICE);
        }
    }

    public static function timezone() {
        $configured = get_option('evqra_timezone', '');
        if (!$configured) {
            $settings = get_option('evqra_event_settings', []);
            $configured = is_array($settings) ? ($settings['evqra_timezone'] ?? '') : '';
        }
        if (!$configured) {
            $configured = wp_timezone_string();
        }
        try { return new DateTimeZone($configured ?: 'UTC'); } catch (Exception $e) { return wp_timezone(); }
    }

    public static function event_timezone($event_id = 0) {
        $event_timezone = $event_id ? get_post_meta(absint($event_id), '_evqra_event_timezone', true) : '';
        if ($event_timezone && in_array($event_timezone, timezone_identifiers_list(), true)) {
            try {
                return new DateTimeZone($event_timezone);
            } catch (Exception $e) {
                // Fall back to the site timezone.
            }
        }
        return self::timezone();
    }

    public static function event_datetime($event_id, $which = 'start', $timezone = null) {
        $is_end = $which === 'end';
        $date = get_post_meta($event_id, $is_end ? '_evqra_event_end_date' : '_evqra_event_date', true);
        $time = get_post_meta($event_id, $is_end ? '_evqra_event_end_time' : '_evqra_event_time', true);
        if (!$date) return null;
        $timezone = $timezone ?: self::event_timezone($event_id);
        $is_all_day = get_post_meta($event_id, '_evqra_event_all_day', true) === '1';
        try {
            if ($is_end && $is_all_day && !$time) {
                return (new DateTime($date . ' 00:00:00', $timezone))->modify('+1 day');
            }
            return new DateTime(trim($date . ' ' . ($time ?: '00:00:00')), $timezone);
        } catch (Exception $e) { return null; }
    }

    public static function event_duration_seconds($event_id) {
        $start = self::event_datetime($event_id, 'start');
        $end = self::event_datetime($event_id, 'end');
        if ($start && $end && $end > $start) return $end->getTimestamp() - $start->getTimestamp();
        return get_post_meta($event_id, '_evqra_event_all_day', true) === '1' ? 86400 : 7200;
    }

    public static function is_event_request() {
        if (is_admin()) return false;
        if (is_singular('evqra_event') || is_singular('evqra_venue') || is_singular('evqra_organizer') || is_post_type_archive('evqra_event') || is_tax('evqra_event_category') || is_page('my-bookings')) return true;
        global $post;
        return $post instanceof WP_Post && (
            has_shortcode($post->post_content, 'evqra_events') ||
            has_shortcode($post->post_content, 'evqra_event_list') ||
            has_shortcode($post->post_content, 'evqra_event_calendar') ||
            has_shortcode($post->post_content, 'evqra_venue_list') ||
            has_shortcode($post->post_content, 'evqra_event_categories') ||
            has_shortcode($post->post_content, 'evqra_organizer_list')
        );
    }

    public static function frontend_navigation() {
        $pages = [
            'events'      => absint(get_option('evqra_events_page_id')),
            'venues'      => absint(get_option('evqra_venues_page_id')),
            'organizers'  => absint(get_option('evqra_organizers_page_id')),
            'categories'  => absint(get_option('evqra_categories_page_id')),
            'bookings'    => absint(get_option('evqra_my_bookings_page_id')),
        ];

        $urls = [];
        foreach ($pages as $key => $page_id) {
            $urls[$key] = $page_id ? get_permalink($page_id) : '';
        }
        if (!$urls['events']) $urls['events'] = home_url('/events/');
        if (!$urls['venues']) $urls['venues'] = home_url('/venues/');
        if (!$urls['organizers']) $urls['organizers'] = home_url('/organizers/');
        if (!$urls['categories']) $urls['categories'] = home_url('/event-categories/');
        if (!$urls['bookings']) $urls['bookings'] = home_url('/my-bookings/');

        $current = '';
        if (is_singular('evqra_event') || is_page('events')) $current = 'events';
        elseif (is_singular('evqra_venue') || is_page('venues')) $current = 'venues';
        elseif (is_singular('evqra_organizer') || is_page('organizers')) $current = 'organizers';
        elseif (is_tax('evqra_event_category') || is_page('event-categories')) $current = 'categories';
        elseif (is_page('my-bookings')) $current = 'bookings';

        ob_start();
        ?>
        <nav class="evqra-frontend-nav" aria-label="<?php esc_attr_e('Event navigation', 'eventqora'); ?>">
            <div class="evqra-frontend-nav__inner">
                <a class="evqra-frontend-nav__brand" href="<?php echo esc_url($urls['events']); ?>" aria-label="<?php esc_attr_e('EventQora — Events', 'eventqora'); ?>">
                    <span class="evqra-frontend-nav__brand-mark" aria-hidden="true">M</span>
                    <span><?php esc_html_e('EventQora Events', 'eventqora'); ?></span>
                </a>
                <div class="evqra-frontend-nav__links">
                    <?php
                    $items = [
                        'events' => __('Events', 'eventqora'),
                        'venues' => __('Venues', 'eventqora'),
                        'organizers' => __('Organizers', 'eventqora'),
                        'categories' => __('Categories', 'eventqora'),
                    ];
                    foreach ($items as $key => $label) :
                        if (!$urls[$key]) continue;
                    ?>
                        <a class="evqra-frontend-nav__link<?php echo $current === $key ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls[$key]); ?>"<?php echo $current === $key ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                    <?php endforeach; ?>
                </div>
                <div class="evqra-frontend-nav__actions">
                    <?php if (is_user_logged_in() && $urls['bookings']) : ?>
                        <a class="evqra-frontend-nav__account<?php echo $current === 'bookings' ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['bookings']); ?>">◎ <span><?php esc_html_e('My Bookings', 'eventqora'); ?></span></a>
                    <?php elseif (!is_user_logged_in()) : ?>
                        <a class="evqra-frontend-nav__account" href="<?php echo esc_url(wp_login_url($urls['events'])); ?>">↪ <span><?php esc_html_e('Sign in', 'eventqora'); ?></span></a>
                    <?php endif; ?>
                </div>
            </div>
        </nav>
        <?php
        return trim(ob_get_clean());
    }

    public static function sanitize_datetime_local($value) {
        $value = sanitize_text_field(wp_unslash($value));
        if (!$value) return '';
        $value = str_replace('T', ' ', $value);
        try { return (new DateTime($value, self::timezone()))->format('Y-m-d H:i:s'); } catch (Exception $e) { return ''; }
    }

    public static function payment_token($booking_id) {
        $booking_id = absint($booking_id);
        if (!$booking_id) return '';
        $token = get_post_meta($booking_id, '_evqra_payment_access_token', true);
        if (!$token) {
            $token = wp_generate_password(48, false, false);
            update_post_meta($booking_id, '_evqra_payment_access_token', $token);
        }
        return (string) $token;
    }

    public static function can_access_booking_payment($booking_id) {
        $booking_id = absint($booking_id);
        if (!$booking_id || get_post_type($booking_id) !== 'evqra_booking') return false;
        $owner_id = absint(get_post_meta($booking_id, '_evqra_booking_user_id', true));
        if ($owner_id && is_user_logged_in()) return get_current_user_id() === $owner_id;
        return true;
    }


    /**
     * Escape text for iCalendar property values.
     *
     * @param mixed $value Raw property value.
     * @return string Escaped iCalendar value.
     */
    public static function ical_escape($value) {
        $value = wp_strip_all_tags((string) $value);
        $value = str_replace(["\\", ";", ",", "\r\n", "\r", "\n"], ["\\\\", "\\;", "\\,", '\\n', '\\n', '\\n'], $value);
        return $value;
    }

    public static function ical_datetime(DateTimeInterface $date, $utc = true) {
        $copy = DateTimeImmutable::createFromInterface($date);
        if ($utc) return $copy->setTimezone(new DateTimeZone('UTC'))->format('Ymd\\THis\\Z');
        return $copy->format('Ymd\\THis');
    }
}