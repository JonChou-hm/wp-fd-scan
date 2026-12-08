<?php
/*
Plugin Name: Bookings Calendar for WooCommerce
Plugin URI: https://mhtec.org/plugins/woo-bookings-calendar?utm_source=wp-admin&utm_medium=plugin-uri&utm_campaign=woo-bookings-calendar
Description: An availability calendar for WooCommerce Bookings — a calendar block and shortcode, the spots left on each slot and the next free day.
Version: 1.2.1
Author: Moises Heberle
Author URI: https://mhtec.org/contact/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: woo-bookings-calendar
Domain Path: /i18n/languages/
Requires PHP: 7.3
Requires Plugins: woocommerce
WC requires at least: 3.2
WC tested up to: 11.3
*/

if ( ! defined( 'ABSPATH' ) ) exit;

defined('WBC_BASE_FILE') || define('WBC_BASE_FILE', __FILE__);

add_action('init', 'wbc_init');
add_filter('mh_wbc_settings', 'wbc_settings');
add_filter('mh_wbc_premium_url', 'wbc_premium_url');
add_action('wp_enqueue_scripts', 'wbc_enqueue_assets');
add_action('woocommerce_after_single_product_summary', 'wbc_after_single_product_summary');

add_shortcode('wbc-calendar', 'wbc_shortcode_calendar');

// 1.1.0: the block, the spots left, the first free slot, the list on a phone, the cache, the tooltip
require_once __DIR__ . '/includes/WBC_Extras.php';
WBC_Extras::boot();

add_action('wp_ajax_nopriv_wbc_events_load', 'wbc_events_load');
add_action('wp_ajax_wbc_events_load', 'wbc_events_load');

if ( !function_exists('wbc_init') ) {
    add_action( 'before_woocommerce_init', function() {
        if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        }
    } );

    function wbc_init() {
        // load Common library
        include_once( 'common/MHCommon.php' );
        WBC_MHCommon::initializeV2(
            'woo-bookings-calendar',
            'wbc',
            WBC_BASE_FILE,
            __('Bookings Calendar for WooCommerce', 'woo-bookings-calendar')
        );

        // 1.2.0: without WooCommerce Bookings the calendar is empty — say so in the admin
        // (the plugins page and the plugin's own) and, to an admin only, over the calendar
        add_action('admin_notices', 'wbc_bookings_missing_notice');

        // allow to use the shortcodes in widgets, in this case [wbc-calendar]
        if ( !has_filter('widget_text', 'do_shortcode') ) {
            add_filter('widget_text', 'do_shortcode');
        }
    }

    function wbc_premium_url() {
        // the Gumroad product itself (gum.co took three redirects), tagged so a click from
        // the plugin's admin can be told from one from WordPress.org or the site
        return 'https://moiseh.gumroad.com/l/woocalendar?utm_source=wp-admin&utm_medium=plugin&utm_campaign=woo-bookings-calendar';
    }

    /** Is WooCommerce Bookings (the extension whose slots the calendar shows) active? */
    function wbc_bookings_active() {
        return defined('WC_BOOKINGS_VERSION') || class_exists('WC_Bookings');
    }

    /** The admin notice when WooCommerce Bookings is missing: on the plugins page and the plugin's own. */
    function wbc_bookings_missing_notice() {
        global $pagenow;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which admin page this is
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

        if ( wbc_bookings_active() || !current_user_can('activate_plugins') || ( $pagenow !== 'plugins.php' && $page !== 'woo-bookings-calendar' ) ) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p><strong>%s</strong> %s</p></div>',
            esc_html__('Bookings Calendar for WooCommerce:', 'woo-bookings-calendar'),
            wp_kses(
                sprintf(
                    /* translators: %s: the URL of the WooCommerce Bookings extension */
                    __('the calendar shows the slots of <a href="%s" target="_blank" rel="noopener">WooCommerce Bookings</a> products, and that extension is not active — until it is, the calendar stays empty.', 'woo-bookings-calendar'),
                    'https://woocommerce.com/products/woocommerce-bookings/'
                ),
                array('a' => array('href' => array(), 'target' => array(), 'rel' => array()))
            )
        );
    }

    function wbc_settings($options) {

        if ( !class_exists('WBC_Settings') ) {
            require_once __DIR__ . '/includes/WBC_Settings.php';
        }
        
        $settings = new WBC_Settings();
        $options += $settings->buildSettingsArray();

        return $options;
    }

    function wbc_option($name) {
        return apply_filters('mh_wbc_setting_value', $name);
    }

    function wbc_check_shortcode_inuse() {
        global $post;

        if ( !empty($post->post_content) && has_shortcode($post->post_content, 'wbc-calendar') ) {
            return true;
        }

        return false;
    }

    function wbc_enqueue_assets() {
        global $post;

        // when viewing page with pre selected calendar event: Unix timestamps, as the calendar links them
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the date a calendar link pre-selects on the product page
        $start = isset($_GET['wbc_cal_start']) ? absint(wp_unslash($_GET['wbc_cal_start'])) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the date a calendar link pre-selects on the product page
        $end = isset($_GET['wbc_cal_end']) ? absint(wp_unslash($_GET['wbc_cal_end'])) : 0;

        if ( $start > 0 && $end > 0 && $post instanceof WP_Post ) {
            $vars = array(
                'productId' => $post->ID,
                'isSingleProduct' => true,
                'bookingDateTime' => gmdate('H:i', $start),
                'bookingDateDay' => gmdate('d', $start),
                'bookingDateMonth' => gmdate('m', $start),
                'bookingDateYear' => gmdate('Y', $start),
                'bookingEndDay' => gmdate('d', $end),
                'bookingEndMonth' => gmdate('m', $end),
                'bookingEndYear' => gmdate('Y', $end),
            );

            wbc_enqueue_fullcalendar();
            wbc_enqueue_scripts($vars);
        }
    }

    /**
     * FullCalendar 6 (assets/fullcalendar, the standard bundle: no jQuery or
     * moment, its CSS injected by the script). Until 2026-10-20 this was 3.10,
     * which places time-grid events wrong in today's browsers.
     */
    function wbc_enqueue_fullcalendar() {
        $fcAssetAlias = wbc_fullcalendar_asset_alias();
        $version = '6.1.15';

        wp_enqueue_script($fcAssetAlias, plugins_url('assets/fullcalendar/index.global.min.js', plugin_basename(WBC_BASE_FILE)), array(), $version, false);

        if ( wbc_option('locale') != 'en' ) {
            wp_enqueue_script('wbc-fullcalendar-locales', plugins_url('assets/fullcalendar/locales-all.global.min.js', plugin_basename(WBC_BASE_FILE)), array($fcAssetAlias), $version, false);
        }
    }

    function wbc_fullcalendar_asset_alias() {
        // Its own handle: other plugins register a "fullcalendar" of another major version.
        return 'wbc-fullcalendar';
    }

    function wbc_enqueue_scripts($frontendVars = array()) {
        // Versioned by the file's date, so a release never meets a cached copy.
        $dir = plugin_dir_path(WBC_BASE_FILE);
        wp_enqueue_style('woo-bookings-calendar', plugins_url('assets/wbclite.css', plugin_basename(WBC_BASE_FILE)), array(), (string) filemtime($dir . 'assets/wbclite.css'));
        wp_enqueue_script('woo-bookings-calendar', plugins_url('assets/wbclite.js', plugin_basename(WBC_BASE_FILE)), array('jquery', wbc_fullcalendar_asset_alias()), (string) filemtime($dir . 'assets/wbclite.js'), false);

        // The "Display loading" overlay is WooCommerce's blockUI, queued here instead of
        // counted on being on the page. It registered its own copy under WooCommerce's old
        // handle, never queued, and a second one when WooCommerce queued it too; current
        // WooCommerce names it wc-jquery-blockui (jquery-blockui is kept as an alias of it).
        if ( wbc_option('show_events_loading') == 'yes' ) {
            wp_enqueue_script( wp_script_is('wc-jquery-blockui', 'registered') ? 'wc-jquery-blockui' : 'jquery-blockui' );
        }

        $displays = wbc_calendar_mode_displays();
        $viewConf = wbc_option('calendar_view');

        $initialStartDate = !empty($frontendVars['initialStartDate']) ? $frontendVars['initialStartDate'] : wbc_option('calendar_start_date');
        $startDate = apply_filters('wbc_calendar_start_date', $initialStartDate);

        $frontendVars += array(
            'ajaxUrl' => get_admin_url() . 'admin-ajax.php',
            'displayLoading' => wbc_option('show_events_loading'),
            'disableBackPast' => wbc_option('disable_back_past'),
            'firstWeekDay' => wbc_option('first_weekday'),
            'fcDefaultView' => current($displays),
            'fcHeaderRight' => implode(',', $displays),
            'dayLabel' => __('day', 'woo-bookings-calendar'),
            'weekLabel' => __('week', 'woo-bookings-calendar'),
            'monthLabel' => __('month', 'woo-bookings-calendar'),
            'listDayLabel' => in_array('day', $viewConf) ? __('list day', 'woo-bookings-calendar') : __('day', 'woo-bookings-calendar'),
            'listWeekLabel' => in_array('week', $viewConf) ? __('list week', 'woo-bookings-calendar') : __('week', 'woo-bookings-calendar'),
            'listMonthLabel' => in_array('month', $viewConf) ? __('list month', 'woo-bookings-calendar') : __('month', 'woo-bookings-calendar'),
            'timeFormat' => wbc_option('time_format'),
            'locale' => wbc_option('locale'),
            'forceStartDate' => $startDate,
            'fcCustomOptions' => apply_filters('wbc_fullcalendar_options', array()),
        );

        $timeZoneString = get_option('timezone_string');
        if ( strlen($timeZoneString) > 0 ) {
            $frontendVars['timezoneStr'] = $timeZoneString;
        }

        $frontendVars = apply_filters('wbc_frontend_vars', $frontendVars);

        wp_localize_script('woo-bookings-calendar', 'WBCVARS', $frontendVars );
    }

    function wbc_calendar_mode_displays() {
        $display = array();
        $confs = wbc_option('calendar_view');

        foreach ( $confs as $view ) {
            $display[$view] = wbc_translate_view_display($view);
        }

        if ( empty($display) ) {
            $display['day'] = 'timeGridDay';
        }

        return apply_filters('wbc_calendar_display', $display);
    }

    function wbc_translate_view_display($view) {
        $view = str_replace('-', '_', $view);

        // FullCalendar 6 view names (wbclite.js also maps the 3.x ones a filter may still return)
        // strtr: one pass, so "day" never rewrites the "dayGridMonth" just made
        return strtr($view, array(
            'list_month' => 'listMonth', 'list_week' => 'listWeek', 'list_day' => 'listDay',
            'month' => 'dayGridMonth', 'week' => 'timeGridWeek', 'day' => 'timeGridDay',
        ));
    }

    function wbc_shortcode_calendar( $atts ){
        // Through shortcode_atts(), so WordPress's own `shortcode_atts_wbc-calendar` filter
        // can set or change an attribute (@since 1.0.42); an unknown attribute is dropped.
        $atts = shortcode_atts(array(
            'startdate' => '',
            'cat' => '',
            'product' => '',
            'default-view' => '',
            'reverse-logic' => '',
        ), (array) $atts, 'wbc-calendar');
        // a date the calendar opens on: YYYY-MM-DD only
        $startDate = ( !empty($atts['startdate']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $atts['startdate']) ) ? (string) $atts['startdate'] : null;

        wbc_enqueue_fullcalendar();
        wbc_enqueue_scripts(array('initialStartDate' => $startDate));

        do_action('wbc_after_shortcode_script_queue');

        $html = '';

        if ( wbc_option('add_event_filter') == 'yes' ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the visitor's own search, written back into the search field
            $query = isset($_GET['q_event']) ? sanitize_text_field(wp_unslash($_GET['q_event'])) : '';
            $placeholder = __('Search events ...', 'woo-bookings-calendar');

            $html .= '<div class=\'wbc-search\'>';
            $html .= '<form role="search" method="get" class="wbc-search-form">';
            $html .= '<input type="search" class="search-field wbc-search-field" placeholder="' . esc_attr($placeholder) . '" value="'. esc_attr($query) .'" name="q_event">';
            $html .= '</form>';
            $html .= '</div>';
        }

        $extra = ''; // PRO version related variable

        // Shortcode attributes are written by any post author: each is reduced to
        // what it may hold and escaped (CVE-2024-31117, stored XSS through them).
        if ( !empty($atts['cat']) ) {
            $cats = array_filter(array_map('sanitize_title', explode(',', (string) $atts['cat'])));
            $extra .= ' data-category="'.esc_attr(implode(',', $cats)).'"';
        }

        if ( !empty($atts['product']) ) {
            $ids = array_filter(array_map('absint', explode(',', (string) $atts['product'])));
            $extra .= ' data-product="'.esc_attr(implode(',', $ids)).'"';
        }

        $views = array('day', 'week', 'month', 'list_day', 'list_week', 'list_month', 'list-day', 'list-week', 'list-month');
        if ( !empty($atts['default-view']) && in_array($atts['default-view'], $views, true) ) {
            $extra .= ' data-default-view="'.esc_attr(wbc_translate_view_display($atts['default-view'])).'"';
        }

        if ( !empty($atts['reverse-logic']) ) {
            // signed: the server shows the taken slots only to the calendar the page drew so,
            // for its own products and categories — not to anyone posting reverse_logic=1
            $extra .= ' data-reverse-logic="'.esc_attr(wbc_reverse_logic_token(
                !empty($ids) ? implode(',', $ids) : '',
                !empty($cats) ? implode(',', $cats) : ''
            )).'"';
        }

        $classes = array_merge(array('wbc-calendar'), (array) apply_filters('wbc_calendar_class', array()));

        // Several calendars on a page (1.2.0): the first keeps the id it always had, the
        // next ones get their own; wbclite.js draws every one.
        static $count = 0;
        $count++;
        $id = ( $count === 1 ) ? 'wbc-calendar' : 'wbc-calendar-' . $count;

        if ( !wbc_bookings_active() && current_user_can('manage_woocommerce') ) {
            $html .= '<p class="wbc-admin-empty">'.esc_html__('Only you, an admin, see this: the calendar shows the slots of WooCommerce Bookings products, and WooCommerce Bookings is not active.', 'woo-bookings-calendar').'</p>';
        }

        $html .= '<div id="'.esc_attr($id).'"'.$extra.' class="'.esc_attr(implode(' ', array_map('sanitize_html_class', $classes))).'"></div>';

        /**
         * The calendar's HTML (the search field and the #wbc-calendar element).
         *
         * @since 1.0.42 the shortcode's attributes are passed too
         * @param string $html The HTML.
         * @param array  $atts The shortcode's attributes (startdate, cat, product, default-view, reverse-logic).
         */
        return apply_filters('wbc_shortcode_html', $html, $atts);
    }

    function wbc_events_load() {
        // Unix timestamps from FullCalendar; anything else is not a calendar request.
        $start = (int) filter_input(INPUT_POST, 'start', FILTER_SANITIZE_NUMBER_INT);
        $end = (int) filter_input(INPUT_POST, 'end', FILTER_SANITIZE_NUMBER_INT);
        if ( $start <= 0 || $end <= 0 ) {
            wp_send_json(array());
        }
        $filter = sanitize_text_field(filter_input(INPUT_POST, 'q_event'));

        // Set the client browser timezone when WooCommerce Bookings has this config checked: Display visitor's local time
        // This code needs to be reviewed work with  wbc_build_events_array() function
        // $clientTimeZone = null;
        // if ( wc_should_convert_timezone() ) {
        //     $clientTimeZone = sanitize_text_field(filter_input(INPUT_POST, 'client_timezone'));
        //     if ( !empty($clientTimeZone) ) {
        //         WC_Bookings_Cache::clear_cache();
        //         date_default_timezone_set($clientTimeZone);
        //         wp_cache_set( 'wc_bookings_timezone_string', $clientTimeZone);
        //     }
        // }

        // never before today, in the site's time (as WooCommerce Bookings counts it)
        $now = current_time( 'timestamp' );
        if ( gmdate( 'Ymd', $start ) < gmdate( 'Ymd', $now ) ) {
            $start = $now;
        }

        // At most what a month view asks (six weeks): one request asked for years of slots
        // and kept the server busy for minutes (1.2.0).
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public hook name (the plugin's wbc_ hooks)
        $maxDays = max(1, (int) apply_filters('wbc_max_request_days', 42));
        if ( $end > $start + $maxDays * DAY_IN_SECONDS ) {
            $end = $start + $maxDays * DAY_IN_SECONDS;
        }
        if ( $end <= $start ) {
            wp_send_json(array());
        }

        $dtStart = gmdate('Ymd', $start);
        $dtEnd = gmdate('Ymd', $end);
        $products = wbc_get_bookable_products($dtStart, $dtEnd, $filter);

        /**
         * The events of a request before the calendar works them out: return an array to
         * answer with it instead (the PRO's taken-slots calendar reads the bookings, and
         * worked out every free slot first only to throw them away).
         *
         * @since 1.2.0
         * @param array|null $events   null: the free slots are worked out.
         * @param WP_Post[]  $products The products of the calendar.
         * @param string     $dtStart  The first day (Ymd).
         * @param string     $dtEnd    The last day (Ymd).
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public hook name (the plugin's wbc_ hooks)
        $preEvents = apply_filters('wbc_pre_build_events_array', null, $products, $dtStart, $dtEnd);
        if ( !is_array($preEvents) ) {
            $preEvents = wbc_build_events_array($products, $dtStart, $dtEnd);
        }
        $events = apply_filters('wbc_build_events_array', $preEvents, $products, $dtStart, $dtEnd);

        wp_send_json($events);

        exit;
    }

    /**
     * What a calendar drawn with reverse-logic="1" carries: a signature of its products and
     * categories, checked before the taken slots are shown (wbc_reverse_logic_allowed()).
     */
    function wbc_reverse_logic_token($productIds = '', $categories = '') {
        return substr(wp_hash('wbc-reverse-logic|' . $productIds . '|' . $categories), 0, 20);
    }

    /** Does this events request come from a calendar the page drew with reverse-logic="1"? */
    function wbc_reverse_logic_allowed() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the public calendar's read-only AJAX: the signature is checked right here
        $token = isset($_POST['reverse_logic']) ? sanitize_text_field(wp_unslash($_POST['reverse_logic'])) : '';
        if ( $token === '' ) {
            return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above
        $ids = !empty($_POST['product_ids']) ? implode(',', array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash($_POST['product_ids'])))))) : '';
        // each slug through sanitize_title(), as the shortcode wrote it (sanitize_text_field() strips a non-Latin slug's %-octets)
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- as above; every slug is sanitized by sanitize_title() right here
        $cats = !empty($_POST['category_slugs']) ? implode(',', array_filter(array_map('sanitize_title', explode(',', (string) wp_unslash($_POST['category_slugs']))))) : '';

        return hash_equals(wbc_reverse_logic_token($ids, $cats), $token);
    }

    function wbc_build_events_array($products, $start, $end, $timeZone = null) {

        if ( !class_exists('WBC_Event_Builder') ) {
            require_once __DIR__ . '/includes/WBC_Event_Builder.php';
        }
        
        $eventBuilder = new WBC_Event_Builder($products, $start, $end);
        return $eventBuilder->createEventsList();
    }

    function wbc_get_bookable_products($start = null, $end = null, $filter = null){
        /**
         * The product types the calendar lists (the product_type terms).
         *
         * @since 1.0.42
         * @param string[] $types Default array( 'booking' ), WooCommerce Bookings' type.
         */
        $types = (array) apply_filters('wbc_bookable_product_types', array('booking'));

        $args = apply_filters( 'get_booking_products_args', array(
            'post_status'    => 'publish',
            'post_type'      => 'product',
            's'              => $filter,
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- product_type is a taxonomy: the only way to select the booking products
            'tax_query'      => array(
                array(
                    'taxonomy' => 'product_type',
                    'field'    => 'slug',
                    'terms'    => $types,
                ),
            ),
        ) );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the public calendar's read-only AJAX (logged-out visitors, cached pages): it only narrows which products are listed
        $productIds = !empty($_POST['product_ids']) ? array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash($_POST['product_ids']))))) : null;

        if ( !empty($productIds) ) {
            $args['post__in'] = $productIds;
        }

        $args = apply_filters( 'wbc_booking_products_args', $args);
        $results = get_posts($args);

        return $results;
    }

    function wbc_after_single_product_summary() {
        global $product;

        if ( !( $product instanceof WC_Product ) || !$product->is_type(array('booking', 'accommodation-booking')) || ( wbc_option('attach_in_single_page') != 'yes' ) ) {
            return;
        }

        $atts = array('product' => $product->get_id());
        echo wp_kses(wbc_shortcode_calendar($atts), wbc_allowed_html());
    }

    /** The tags and attributes the calendar's HTML uses, for wp_kses(). */
    function wbc_allowed_html() {
        $allowed = wp_kses_allowed_html('post');
        $allowed['p'] = array_merge(isset($allowed['p']) ? $allowed['p'] : array(), array('class' => true));
        $allowed['div'] = array_merge(isset($allowed['div']) ? $allowed['div'] : array(), array(
            'id' => true, 'class' => true, 'data-category' => true, 'data-product' => true,
            'data-default-view' => true, 'data-reverse-logic' => true,
        ));
        $allowed['form'] = array('role' => true, 'method' => true, 'class' => true);
        $allowed['input'] = array('type' => true, 'class' => true, 'placeholder' => true, 'value' => true, 'name' => true);
        // the PRO's quick-view modal (wbc_shortcode_html)
        $allowed['button'] = array('type' => true, 'class' => true, 'data-dismiss' => true);
        $allowed['div']['role'] = true;

        return $allowed;
    }

    // warning: function used in dependent plugin
    function wbc_unavailable_color($bookProd) {
        $color = apply_filters('wbc_color_unavailable', $bookProd);

        if ( is_string($color) ) {
            return $color;
        }

        if ( wbc_option('customize_colors') == 'yes' ) {
            return wbc_option('color_not_bookable');
        }

        return 'red';
    }
}

