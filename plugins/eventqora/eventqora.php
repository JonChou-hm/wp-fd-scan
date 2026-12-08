<?php

/**
 * Plugin Name: EventQora – Events, Tickets & Bookings
 * Description: Create events, manage tickets and bookings, display calendars, and optionally accept PayPal payments in WordPress.
 * Plugin URI: https://eventqora.com
 * Version: 1.0.3
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Author: EventQora
 * Text Domain: eventqora
 * License: GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

define('EVQRA_PLUGIN_VERSION', '1.0.3');
define('EVQRA_DB_VERSION', '1.0.0');
define('EVQRA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('EVQRA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('EVQRA_ASSETS_URL', EVQRA_PLUGIN_URL . 'assets/');
define('EVQRA_CSS_URL', EVQRA_ASSETS_URL . 'css/');
define('EVQRA_JS_URL', EVQRA_ASSETS_URL . 'js/');

/**
 * Return a stable, accessible palette class for an event category.
 * Using the term ID keeps each category visually consistent across views.
 *
 * @param int $term_id Event category term ID.
 * @return string Prefixed palette class name.
 */
function evqra_get_category_palette_class($term_id) {
    $palette_index = (absint($term_id) % 8) + 1;
    return 'evqra-category-palette--' . $palette_index;
}

require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-core.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-occurrence-engine.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-ticket-inventory.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-occurrence-inventory.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-ticket-reservation.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-cancellation-manager.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-attendee-manager.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-booking-item-manager.php';
require_once EVQRA_PLUGIN_DIR . 'includes/contracts/class-evqra-booking-state-machine.php';
require_once EVQRA_PLUGIN_DIR . 'includes/contracts/class-evqra-core-services.php';
require_once EVQRA_PLUGIN_DIR . 'includes/contracts/class-evqra-payment-contracts.php';
require_once EVQRA_PLUGIN_DIR . 'includes/contracts/class-evqra-refund-service.php';
require_once EVQRA_PLUGIN_DIR . 'includes/contracts/class-evqra-occurrence-commerce.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-payment-ledger.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-event-bus.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-core-rest-api.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-privacy.php';
$GLOBALS['evqra_attendee_manager'] = new EVQRA_Attendee_Manager();
require_once EVQRA_PLUGIN_DIR . 'includes/class-event-manager.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-event-meta-box.php';

require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-event-import.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-event-dashboard-widget.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-event-category-manager.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-event-settings.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-global-settings.php';


require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-calendar-settings.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-venue-manager.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-organizer-manager.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-evqra-shortcodes.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-booking-manager.php';
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-demo-content.php';
new EVQRA_Demo_Content();
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-attendee-checkin-page.php';
$GLOBALS['evqra_attendee_checkin_page'] = new EVQRA_Attendee_Checkin_Page();
require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-booking-admin.php';
require_once EVQRA_PLUGIN_DIR . 'includes/frontend/class-event-display.php';
require_once EVQRA_PLUGIN_DIR . 'includes/frontend/class-event-view-controller.php';
require_once EVQRA_PLUGIN_DIR . 'includes/frontend/class-evqra-custom-calendar.php';
require_once EVQRA_PLUGIN_DIR . 'includes/frontend/class-event-ajax.php';
require_once EVQRA_PLUGIN_DIR . 'includes/frontend/class-event-export.php';
require_once EVQRA_PLUGIN_DIR . 'includes/frontend/class-upcoming-events-shortcode.php';
require_once EVQRA_PLUGIN_DIR . 'includes/frontend/class-upcoming-events-widget.php';
require_once EVQRA_PLUGIN_DIR . 'includes/frontend/class-event-booking-handler.php';
require_once EVQRA_PLUGIN_DIR . 'includes/frontend/class-user-profile.php';
require_once EVQRA_PLUGIN_DIR . 'includes/evqra-event-ajax.php';
require_once EVQRA_PLUGIN_DIR . 'shortcodes/event-list-shortcode.php';
require_once EVQRA_PLUGIN_DIR . 'shortcodes/frontend-pages.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-email-helper.php';
require_once EVQRA_PLUGIN_DIR . 'includes/class-evqra-notification-manager.php';
$GLOBALS['evqra_notification_manager'] = new EVQRA_Notification_Manager();
require_once EVQRA_PLUGIN_DIR . 'includes/extensions/class-evqra-extension.php';
require_once EVQRA_PLUGIN_DIR . 'includes/extensions/class-evqra-extension-manager.php';
require_once EVQRA_PLUGIN_DIR . 'includes/payments/class-payment-gateway.php';
require_once EVQRA_PLUGIN_DIR . 'includes/payments/class-paypal-gateway.php';
require_once EVQRA_PLUGIN_DIR . 'includes/payments/class-payment-handler.php';

// Register payment gateways and AJAX handlers during plugin bootstrap so
// admin-ajax.php requests have their actions available before dispatch.
$evqra_paypal_gateway = new EVQRA_PayPal_Gateway();
EVQRA_Payment_Handler::register_gateway('paypal', $evqra_paypal_gateway);
EVQRA_Payment_Handler::boot();

add_filter('cron_schedules', function ($schedules) {
    if (!isset($schedules['evqra_five_minutes'])) {
        $schedules['evqra_five_minutes'] = [
            'interval' => 5 * MINUTE_IN_SECONDS,
            'display' => 'Every 5 Minutes',
        ];
    }
    return $schedules;
});



// Register EventQora post types and taxonomies before rewrite rules are flushed.
// Rewrite rules are for EventQora-owned content types.
function evqra_enqueue_frontend_assets() {
    $current_page_id = get_queried_object_id();
    $is_payment_page = is_page('payment-process') || ($current_page_id && $current_page_id === absint(get_option('evqra_payment_page_id')));
    $is_bookings_page = is_page('my-bookings') || ($current_page_id && $current_page_id === absint(get_option('evqra_my_bookings_page_id')));
    if (!EVQRA_Core::is_event_request() && !$is_payment_page && !$is_bookings_page) return;
    wp_enqueue_style('evqra-style', EVQRA_PLUGIN_URL . 'assets/css/style.css', [], EVQRA_PLUGIN_VERSION);
    wp_enqueue_style('evqra-events-style', EVQRA_CSS_URL . 'evqra-events.css', [], EVQRA_PLUGIN_VERSION);
    $core_script_path = EVQRA_PLUGIN_DIR . 'assets/js/script.js';
    $core_script_version = file_exists($core_script_path) ? EVQRA_PLUGIN_VERSION . '.' . filemtime($core_script_path) : EVQRA_PLUGIN_VERSION;
    wp_enqueue_script('evqra-script', EVQRA_JS_URL . 'script.js', ['jquery'], $core_script_version, true);
    wp_enqueue_script('evqra-events', EVQRA_JS_URL . 'evqra-events.js', ['jquery', 'wp-i18n'], EVQRA_PLUGIN_VERSION, true);
    wp_set_script_translations('evqra-events', 'eventqora');
    if ($is_payment_page) {
        wp_enqueue_style('evqra-payment', EVQRA_CSS_URL . 'evqra-payment.css', ['evqra-events-style'], EVQRA_PLUGIN_VERSION);
        $payment_script_path = EVQRA_PLUGIN_DIR . 'assets/js/payment.js';
        $payment_script_version = file_exists($payment_script_path) ? (string) filemtime($payment_script_path) : EVQRA_PLUGIN_VERSION;
        wp_enqueue_script('evqra-payment', EVQRA_JS_URL . 'payment.js', ['wp-i18n'], $payment_script_version, true);
        wp_set_script_translations('evqra-payment', 'eventqora');
    }
    if (is_singular('evqra_event') || is_singular('evqra_venue') || is_singular('evqra_organizer') || is_tax('evqra_event_category')) {
        wp_enqueue_script('evqra-single-pages', EVQRA_JS_URL . 'evqra-single-pages.js', ['wp-i18n'], EVQRA_PLUGIN_VERSION, true);
        wp_set_script_translations('evqra-single-pages', 'eventqora');
    }
    if (is_singular('evqra_event')) {
        wp_enqueue_style('evqra-single-event', EVQRA_CSS_URL . 'evqra-single-event.css', ['evqra-events-style'], EVQRA_PLUGIN_VERSION);
        $booking_script_path = EVQRA_PLUGIN_DIR . 'assets/js/evqra-booking.js';
        $booking_script_version = file_exists($booking_script_path) ? EVQRA_PLUGIN_VERSION . '.' . filemtime($booking_script_path) : EVQRA_PLUGIN_VERSION;
        wp_enqueue_script('evqra-booking', EVQRA_JS_URL . 'evqra-booking.js', ['jquery', 'wp-i18n'], $booking_script_version, true);
        wp_set_script_translations('evqra-booking', 'eventqora');
        wp_localize_script('evqra-booking', 'evqraBooking', ['ajax_url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('evqra_booking_nonce')]);
    }
    wp_localize_script('evqra-events', 'evqraAjax', ['ajax_url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('evqra_events_nonce'), 'site_url' => home_url('/'), 'ical_feed' => home_url('/?evqra_feed=ical')]);
}
add_action('wp_enqueue_scripts', 'evqra_enqueue_frontend_assets', 20);

function evqra_enqueue_frontend_overrides() {
    if (is_admin()) return;
    $current_page_id = get_queried_object_id();
    $is_evqra_page = EVQRA_Core::is_event_request() || is_page('my-bookings') || is_page('payment-process') || ($current_page_id && ($current_page_id === absint(get_option('evqra_payment_page_id')) || $current_page_id === absint(get_option('evqra_my_bookings_page_id'))));
    if (!$is_evqra_page) return;
    wp_enqueue_style('evqra-overrides', EVQRA_CSS_URL . 'evqra-2-0-9-overrides.css', ['evqra-events-style'], EVQRA_PLUGIN_VERSION);
    if (is_page('my-bookings') && is_user_logged_in()) {
        wp_enqueue_style('evqra-my-bookings', EVQRA_PLUGIN_URL . 'assets/css/my-bookings.css', ['evqra-overrides'], EVQRA_PLUGIN_VERSION);
        wp_enqueue_script('evqra-my-bookings', EVQRA_PLUGIN_URL . 'assets/js/my-bookings.js', ['wp-i18n'], EVQRA_PLUGIN_VERSION, true);
        wp_set_script_translations('evqra-my-bookings', 'eventqora');
    }
}
add_action('wp_enqueue_scripts', 'evqra_enqueue_frontend_overrides', 1000);

/**
 * Load the optional Google Maps API for EventQora event requests.
 *
 * Calendar rendering itself is handled by EventQora's server-side renderer.
 */
function evqra_enqueue_google_maps_asset() {
    if (!EVQRA_Core::is_event_request()) {
        return;
    }

    $maps_enabled = get_option('evqra_google_maps_enabled', 0);
    $maps_api_key = get_option('evqra_google_maps_api_key', '');

    if ($maps_enabled && $maps_api_key) {
        wp_enqueue_script(
            'evqra-google-maps',
            'https://maps.googleapis.com/maps/api/js?key=' . rawurlencode($maps_api_key) . '&loading=async',
            [],
            null,
            true
        );
    }
}
add_action('wp_enqueue_scripts', 'evqra_enqueue_google_maps_asset', 25);

function evqra_enqueue_admin_assets($hook) {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $page = filter_input(INPUT_GET, 'page', FILTER_SANITIZE_SPECIAL_CHARS) ? sanitize_key(wp_unslash(filter_input(INPUT_GET, 'page', FILTER_SANITIZE_SPECIAL_CHARS))) : '';
    $is_evqra_screen = $screen && in_array($screen->post_type, ['evqra_event', 'evqra_booking'], true);
    $is_evqra_screen = $is_evqra_screen || ($page !== '' && str_starts_with($page, 'eventqora-'));
    if (!$is_evqra_screen) {
        return;
    }

    wp_enqueue_style('evqra-admin-style', EVQRA_PLUGIN_URL . 'assets/css/admin.css', [], EVQRA_PLUGIN_VERSION);
    if ($screen && $screen->post_type === 'evqra_event' && $hook === 'edit.php') {
        $event_list_css = EVQRA_PLUGIN_DIR . 'assets/css/admin-event-list.css';
        $event_list_version = file_exists($event_list_css) ? EVQRA_PLUGIN_VERSION . '.' . filemtime($event_list_css) : EVQRA_PLUGIN_VERSION;
        wp_enqueue_style('evqra-event-list-style', EVQRA_PLUGIN_URL . 'assets/css/admin-event-list.css', ['evqra-admin-style'], $event_list_version);
    }
    $is_event_editor = ($hook === 'post-new.php' || $hook === 'post.php');
    if ($is_event_editor) {
        global $post;
        $is_event_editor = ($post instanceof WP_Post && $post->post_type === 'evqra_event');
    }
    if ($is_event_editor) {
        wp_enqueue_media();
        $event_admin_css = EVQRA_PLUGIN_DIR . 'assets/css/admin-event.css';
        $event_admin_js = EVQRA_PLUGIN_DIR . 'assets/js/admin-event.js';
        $event_admin_asset_version = static function ($path) {
            return file_exists($path) ? EVQRA_PLUGIN_VERSION . '.' . filemtime($path) : EVQRA_PLUGIN_VERSION;
        };

        wp_enqueue_style(
            'evqra-event-admin-style',
            EVQRA_PLUGIN_URL . 'assets/css/admin-event.css',
            ['dashicons'],
            $event_admin_asset_version($event_admin_css)
        );
        wp_enqueue_script('jquery-ui-tabs');
        wp_enqueue_script(
            'evqra-event-admin-script',
            EVQRA_PLUGIN_URL . 'assets/js/admin-event.js',
            ['jquery', 'jquery-ui-tabs', 'wp-i18n'],
            $event_admin_asset_version($event_admin_js),
            true
        );
        wp_set_script_translations('evqra-event-admin-script', 'eventqora');
        wp_enqueue_script('evqra-admin-gallery', EVQRA_JS_URL . 'evqra-admin-gallery.js', ['jquery', 'wp-i18n'], EVQRA_PLUGIN_VERSION, true);
        wp_set_script_translations('evqra-admin-gallery', 'eventqora');
        return;
    }
    wp_enqueue_script('evqra-admin-script', EVQRA_JS_URL . 'admin.js', ['jquery', 'wp-i18n'], EVQRA_PLUGIN_VERSION, true);
    wp_set_script_translations('evqra-admin-script', 'eventqora');
    wp_localize_script('evqra-admin-script', 'evqraAdminAjax', ['ajax_url' => admin_url('admin-ajax.php')]);
    if (
        filter_input(INPUT_GET, 'page', FILTER_SANITIZE_SPECIAL_CHARS) === 'evqra-event-import'
        && filter_input(INPUT_GET, 'import', FILTER_SANITIZE_SPECIAL_CHARS) === 'success'
    ) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Events imported successfully!', 'eventqora') . '</p></div>';
        });
    }
}
add_action('admin_enqueue_scripts', 'evqra_enqueue_admin_assets');

add_action('init', function () {
    if (filter_input(INPUT_GET, 'evqra_feed', FILTER_SANITIZE_SPECIAL_CHARS) !== 'ical') return;
    nocache_headers();
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename=events.ics');
    $timezone = EVQRA_Core::timezone();
    $start = new DateTime('now', $timezone);
    $end = (clone $start)->modify('+1 year');
    $occurrences = EVQRA_Occurrence_Engine::query(['start' => $start, 'end' => $end, 'limit' => 1000]);
    echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\nPRODID:-//EventQora//EventQora 1.0.3//EN\r\n";
    foreach ($occurrences as $occurrence) {
        $id = absint($occurrence->event_id);
        echo "BEGIN:VEVENT\r\n";
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar protocol output is escaped by EVQRA_Core::ical_escape().
         echo 'UID:' . EVQRA_Core::ical_escape('event-' . $id . '-' . md5($occurrence->occurrence_key) . '@' . wp_parse_url(home_url('/'), PHP_URL_HOST)) . "\r\n";
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar protocol output.
         echo 'DTSTAMP:' . gmdate('Ymd\THis\Z') . "\r\n";
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar protocol output.
         echo 'DTSTART:' . EVQRA_Core::ical_datetime($occurrence->start_local) . "\r\n";
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar protocol output.
         echo 'DTEND:' . EVQRA_Core::ical_datetime($occurrence->end_local) . "\r\n";
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar protocol output is escaped by EVQRA_Core::ical_escape().
         echo 'SUMMARY:' . EVQRA_Core::ical_escape(get_the_title($id)) . "\r\n";
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar protocol output is escaped by EVQRA_Core::ical_escape().
         echo 'DESCRIPTION:' . EVQRA_Core::ical_escape(get_post_field('post_content', $id)) . "\r\n";
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar protocol output.
         echo 'URL:' . EVQRA_Core::ical_escape(get_permalink($id)) . "\r\n";
        echo "END:VEVENT\r\n";
    }
    echo "END:VCALENDAR\r\n";
    exit;
});


function evqra_register_gutenberg_blocks() {
    wp_register_script('evqra-blocks', plugins_url('blocks/upcoming-events/index.js', __FILE__), ['wp-blocks', 'wp-element', 'wp-editor', 'wp-block-editor', 'wp-components', 'wp-i18n'], EVQRA_PLUGIN_VERSION, true);
    wp_set_script_translations('evqra-blocks', 'eventqora');
    wp_register_style('evqra-blocks', plugins_url('blocks/upcoming-events/style.css', __FILE__), [], EVQRA_PLUGIN_VERSION);
    register_block_type('eventqora/upcoming-events', ['editor_script' => 'evqra-blocks', 'style' => 'evqra-blocks', 'render_callback' => 'evqra_render_upcoming_block', 'attributes' => ['count' => ['type' => 'number', 'default' => 5]]]);
}
add_action('init', 'evqra_register_gutenberg_blocks');

function evqra_render_upcoming_block($attributes) {
    $count = isset($attributes['count']) ? intval($attributes['count']) : 5;
    $occurrences = EVQRA_Occurrence_Engine::upcoming(max(1, min(100, $count)));
    ob_start();
    if ($occurrences) {
        echo '<ul class="evqra-upcoming-events-block">';
        foreach ($occurrences as $occurrence) {
            $id = absint($occurrence->event_id);
            echo '<li><a href="' . esc_url(get_permalink($id)) . '">' . esc_html(get_the_title($id)) . '</a><br>';
            echo '<small>' . esc_html(wp_date(get_option('date_format'), $occurrence->start_local->getTimestamp(), EVQRA_Core::timezone()));
            if (get_post_meta($id, '_evqra_event_time', true)) echo ' @ ' . esc_html(wp_date(get_option('time_format'), $occurrence->start_local->getTimestamp(), EVQRA_Core::timezone()));
            echo '</small></li>';
        }
        echo '</ul>';
    } else echo '<p>' . esc_html__('No upcoming events found.', 'eventqora') . '</p>';
    return ob_get_clean();
}

function evqra_use_custom_event_template($template) {
    if (is_singular('evqra_event')) {
        $custom = EVQRA_PLUGIN_DIR . 'templates/single-evqra_event.php';
        if (file_exists($custom)) return $custom;
    }
    return $template;
}
add_filter('template_include', 'evqra_use_custom_event_template');

function evqra_use_payment_template($template) {
    $current_page_id = get_queried_object_id();
    $is_payment_page = is_page('payment-process') || ($current_page_id && $current_page_id === absint(get_option('evqra_payment_page_id')));
    if ($is_payment_page) {
        $custom = EVQRA_PLUGIN_DIR . 'templates/page-payment-process.php';
        if (file_exists($custom)) return $custom;
    }
    return $template;
}
add_filter('template_include', 'evqra_use_payment_template');

function evqra_load_extensions() {
    $manager = class_exists('EVQRA_Extension_Manager') ? new EVQRA_Extension_Manager() : null;
    if ($manager) {
        $manager->discover();
        $manager->validate();
        $manager->boot();
    }
}
add_action('plugins_loaded', 'evqra_load_extensions', 20);

/*--------------------------------------------------------------
# Managed Frontend Pages & Activation
--------------------------------------------------------------*/
function evqra_get_or_create_managed_page($key, $title, $slug, $content = '', $template = '') {
    $option = 'evqra_page_' . sanitize_key($key) . '_id';
    $page_id = absint(get_option($option));
    if ($page_id && get_post($page_id) && get_post_status($page_id) !== 'trash') return $page_id;
    $page = get_page_by_path($slug, OBJECT, 'page');
    if ($page instanceof WP_Post) {
        update_option($option, $page->ID);
        if ($key === 'my_bookings') update_option('evqra_my_bookings_page_id', $page->ID);
        if ($key === 'payment') update_option('evqra_payment_page_id', $page->ID);
        if ($key === 'events') update_option('evqra_events_page_id', $page->ID);
        if ($key === 'venues') update_option('evqra_venues_page_id', $page->ID);
        if ($key === 'categories') update_option('evqra_categories_page_id', $page->ID);
        if ($key === 'organizers') update_option('evqra_organizers_page_id', $page->ID);
        return $page->ID;
    }
    $page_id = wp_insert_post(['post_title' => $title, 'post_name' => $slug, 'post_content' => $content, 'post_status' => 'publish', 'post_type' => 'page'], true);
    if (is_wp_error($page_id)) return 0;
    update_post_meta($page_id, '_evqra_managed_page', 1);
    update_option($option, $page_id);
    if ($key === 'my_bookings') update_option('evqra_my_bookings_page_id', $page_id);
    if ($key === 'payment') update_option('evqra_payment_page_id', $page_id);
    if ($key === 'events') update_option('evqra_events_page_id', $page_id);
    if ($key === 'venues') update_option('evqra_venues_page_id', $page_id);
    if ($key === 'categories') update_option('evqra_categories_page_id', $page_id);
    if ($key === 'organizers') update_option('evqra_organizers_page_id', $page_id);
    if ($template) update_post_meta($page_id, '_wp_page_template', $template);
    return $page_id;
}

function evqra_create_frontend_pages() {
    evqra_get_or_create_managed_page('events', __('Events', 'eventqora'), 'events', '[evqra_event_list]');
    evqra_get_or_create_managed_page('venues', __('Venues', 'eventqora'), 'venues', '[evqra_venue_list]');
    evqra_get_or_create_managed_page('categories', __('Event Categories', 'eventqora'), 'event-categories', '[evqra_event_categories]');
    evqra_get_or_create_managed_page('organizers', __('Organizers', 'eventqora'), 'organizers', '[evqra_organizer_list]');
    evqra_get_or_create_managed_page('my_bookings', __('My Bookings', 'eventqora'), 'my-bookings', '', 'user-profile/my-bookings.php');
    evqra_get_or_create_managed_page('payment', __('Payment Process', 'eventqora'), 'payment-process', '', 'page-payment-process.php');
}

function evqra_register_types_for_rewrite_flush() {
    if (class_exists('EVQRA_Event_Manager')) (new EVQRA_Event_Manager())->register_event_post_type();
    if (class_exists('EVQRA_Venue_Manager')) (new EVQRA_Venue_Manager())->register_post_type();
    if (class_exists('EVQRA_Organizer_Manager')) (new EVQRA_Organizer_Manager())->register_post_type();
    if (class_exists('EVQRA_Booking_Manager')) (new EVQRA_Booking_Manager())->register_booking_post_type();
    if (class_exists('EVQRA_Event_Category_Manager')) (new EVQRA_Event_Category_Manager())->register_evqra_event_category_taxonomy();
}

function evqra_activate_plugin() {
    if (!get_option('evqra_demo_content_imported') && !get_option('evqra_demo_content_dismissed')) {
        update_option('evqra_demo_content_welcome_pending', 1, false);
    }
    evqra_register_types_for_rewrite_flush();
    evqra_create_frontend_pages();
    if (class_exists('EVQRA_Ticket_Inventory')) EVQRA_Ticket_Inventory::install();
    if (class_exists('EVQRA_Payment_Ledger')) EVQRA_Payment_Ledger::install();
    if (class_exists('EVQRA_Ticket_Reservation')) EVQRA_Ticket_Reservation::install();
    if (class_exists('EVQRA_Cancellation_Manager')) EVQRA_Cancellation_Manager::install();
    if (class_exists('EVQRA_Booking_Item_Manager')) EVQRA_Booking_Item_Manager::install();
    if (class_exists('EVQRA_Attendee_Manager')) EVQRA_Attendee_Manager::install();
    if (class_exists('EVQRA_Occurrence_Engine')) EVQRA_Occurrence_Engine::install();
    if (class_exists('EVQRA_Occurrence_Inventory')) EVQRA_Occurrence_Inventory::install();
    if (class_exists('EVQRA_Occurrence_Inventory')) EVQRA_Occurrence_Inventory::install();
    update_option('evqra_rewrite_version', EVQRA_PLUGIN_VERSION);
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'evqra_activate_plugin');

function evqra_upgrade_plugin() {
    $current = get_option('evqra_rewrite_version', '0');
    if (version_compare($current, EVQRA_PLUGIN_VERSION, '>=')) return;
    evqra_create_frontend_pages();
    if (class_exists('EVQRA_Ticket_Inventory')) EVQRA_Ticket_Inventory::install();
    if (class_exists('EVQRA_Ticket_Reservation')) EVQRA_Ticket_Reservation::install();
    if (class_exists('EVQRA_Cancellation_Manager')) EVQRA_Cancellation_Manager::install();
    if (class_exists('EVQRA_Booking_Item_Manager')) EVQRA_Booking_Item_Manager::install();
    if (class_exists('EVQRA_Attendee_Manager')) EVQRA_Attendee_Manager::install();
    if (class_exists('EVQRA_Occurrence_Engine')) EVQRA_Occurrence_Engine::install();
    update_option('evqra_rewrite_version', EVQRA_PLUGIN_VERSION);
    wp_clear_scheduled_hook('evqra_release_expired_reservations');
    if (!wp_next_scheduled('evqra_release_expired_reservations')) wp_schedule_event(time() + 300, 'evqra_five_minutes', 'evqra_release_expired_reservations');
    flush_rewrite_rules(false);
}
add_action('init', 'evqra_upgrade_plugin', 99);

add_action('save_post_evqra_event', function ($post_id, $post, $update) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
    if (class_exists('EVQRA_Occurrence_Engine')) EVQRA_Occurrence_Engine::maybe_invalidate_event($post_id);
}, 20, 3);

