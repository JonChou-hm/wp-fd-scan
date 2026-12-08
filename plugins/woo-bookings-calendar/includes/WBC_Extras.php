<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( !class_exists('WBC_Extras') ) {
/**
 * What the calendar does beyond drawing the slots (since 1.1.0, the maintainer's revamp
 * after comparing it with WooCommerce's own Bookings Availability):
 *
 * - a "Bookings Calendar" block for the editor and the block themes (the shortcode stays);
 * - the spots left on each slot, and a full slot shown as sold out;
 * - the information tooltip on a slot (a PRO feature until 1.1.0);
 * - the calendar opening on the first day with a free slot, and a "Next available" button
 *   (wbc_next_available, read-only like the events request);
 * - on a phone, the list view;
 * - the events of a request kept a few minutes (the month view was slow: WooCommerce
 *   Bookings works out every slot), forgotten when a booking or a product changes.
 *
 * The front end is assets/wbc-extras.js, on the calendar's own jQuery events
 * (wbc_calendar_options, wbc_calendar_loaded, wbc_event_render).
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- WBC_ is this plugin's prefix (the free plugin's class, same name in the PRO)
class WBC_Extras {
    /** How far ahead "Next available" and the first-available opening look, in weeks. */
    const LOOKAHEAD_WEEKS = 26;

    /** The option whose value is part of every cache key: changed, every cached request is forgotten. */
    const CACHE_VERSION = 'wbc_events_cache_version';

    static function boot() {
        // once: with the free plugin and the PRO both active, each wbclite.php boots it — the
        // block was registered twice (a "doing it wrong" notice) and every hook ran twice
        static $booted = false;
        if ( $booted ) {
            return;
        }
        $booted = true;

        $extras = new self();
        add_action('init', array($extras, 'register_block'));
        add_filter('wbc_always_get_availables', array($extras, 'needs_availables'));
        add_filter('wbc_event_row', array($extras, 'event_row'), 5, 4);
        add_filter('wbc_frontend_vars', array($extras, 'frontend_vars'));
        add_action('wp_ajax_wbc_events_load', array($extras, 'cached_events'), 1);
        add_action('wp_ajax_nopriv_wbc_events_load', array($extras, 'cached_events'), 1);
        add_filter('wbc_build_events_array', array($extras, 'store_events'), 999, 4);
        add_action('wp_ajax_wbc_next_available', array($extras, 'next_available'));
        add_action('wp_ajax_nopriv_wbc_next_available', array($extras, 'next_available'));
        add_action('wbc_after_shortcode_script_queue', array($extras, 'enqueue'));

        // a booking or a bookable product changed: the cached slots are out of date
        foreach ( array('woocommerce_new_booking', 'woocommerce_booking_status_changed', 'save_post_wc_booking', 'woocommerce_booking_process_meta') as $hook ) {
            add_action($hook, array(__CLASS__, 'forget_events'));
        }
        // a product: only a bookable one — every order's stock change saves its products, and the
        // cache of a busy shop was forgotten all day long (1.2.0)
        add_action('woocommerce_update_product', array(__CLASS__, 'forget_events_of_product'));
    }

    // ── the block ────────────────────────────────────────────────────────────

    function register_block() {
        if ( !function_exists('register_block_type') ) {
            return;
        }

        wp_register_script('wbc-block-editor', plugins_url('assets/wbc-block.js', plugin_basename(WBC_BASE_FILE)),
            array('wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n'), (string) filemtime(plugin_dir_path(WBC_BASE_FILE) . 'assets/wbc-block.js'), true);
        wp_localize_script('wbc-block-editor', 'WBCBLOCK', array(
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the plugin's own mh_wbc_ hook (the PRO says it is there)
            'isPremium' => (bool) apply_filters('mh_wbc_is_premium', false),
            // the plugin's Get PRO tab (the block sidebar's Premium panel links it)
            'premiumUrl' => admin_url('admin.php?page=woo-bookings-calendar&tab=tab-buy.php'),
            'views' => array(
                ''           => __('The default (Settings)', 'woo-bookings-calendar'),
                'day'        => __('Day', 'woo-bookings-calendar'),
                'week'       => __('Week', 'woo-bookings-calendar'),
                'month'      => __('Month', 'woo-bookings-calendar'),
                'list-day'   => __('Day (list)', 'woo-bookings-calendar'),
                'list-week'  => __('Week (list)', 'woo-bookings-calendar'),
                'list-month' => __('Month (list)', 'woo-bookings-calendar'),
            ),
        ));

        register_block_type('woo-bookings-calendar/calendar', array(
            'api_version' => 2,
            'title' => __('Bookings Calendar', 'woo-bookings-calendar'),
            'description' => __('The availability calendar of your WooCommerce Bookings products.', 'woo-bookings-calendar'),
            'category' => 'woocommerce',
            'icon' => 'calendar-alt',
            'editor_script' => 'wbc-block-editor',
            'attributes' => array(
                'view'      => array('type' => 'string', 'default' => ''),
                'products'  => array('type' => 'string', 'default' => ''),
                'categories'=> array('type' => 'string', 'default' => ''),
                'startDate' => array('type' => 'string', 'default' => ''),
            ),
            'supports' => array('align' => array('wide', 'full'), 'html' => false),
            'render_callback' => array($this, 'render_block'),
        ));
    }

    /** The block draws what the shortcode draws, with the same attributes. */
    function render_block($attributes) {
        $atts = array(
            'default-view' => (string) ( $attributes['view'] ?? '' ),
            'product'      => (string) ( $attributes['products'] ?? '' ),
            'cat'          => (string) ( $attributes['categories'] ?? '' ),
            'startdate'    => (string) ( $attributes['startDate'] ?? '' ),
        );

        $wrapper = function_exists('get_block_wrapper_attributes') ? get_block_wrapper_attributes() : 'class="wp-block-woo-bookings-calendar-calendar"';

        return '<div ' . $wrapper . '>' . wbc_shortcode_calendar(array_filter($atts)) . '</div>';
    }

    // ── spots left, sold out, the tooltip ────────────────────────────────────

    /** The spots left are worked out when they are shown (on the slot, or in the tooltip). */
    function needs_availables($fetch) {
        return $fetch || wbc_option('show_spots') === 'yes' || ( wbc_option('enable_tooltip') === 'yes' && wbc_option('tooltip_availables') === 'yes' );
    }

    function event_row($event, $product, $bookProd, $availables) {
        if ( empty($event) ) {
            return $event;
        }

        $soldOut = empty($event['url']);
        // the Premium's calendar of taken slots (reverse logic) shows bookings: every one of them
        // was marked "Sold out", one spot of three taken too
        if ( wbc_option('show_spots') === 'yes' && empty($event['taken']) ) {
            if ( $soldOut ) {
                // "Sold out" replaces the builder's " (BOOKED)" — both read "Tour (BOOKED) · Sold out"
                $event['title'] = preg_replace('/\s*\(' . preg_quote(__('BOOKED', 'woo-bookings-calendar'), '/') . '\)$/u', '', (string) $event['title']);
                $event['spots_label'] = __('Sold out', 'woo-bookings-calendar');
                $event['classNames'] = array('wbc-sold-out');
            }
            elseif ( is_numeric($availables) && (int) $availables > 0 ) {
                /* translators: %d: the number of spots left on a slot */
                $event['spots_label'] = sprintf( _n('%d spot left', '%d spots left', (int) $availables, 'woo-bookings-calendar'), (int) $availables );
            }
        }

        if ( wbc_option('enable_tooltip') === 'yes' ) {
            if ( wbc_option('tooltip_description') === 'yes' ) {
                // Plain text: a description's HTML showed as tags. The reverse logic passes the
                // WC_Product, whose post_content is no property.
                $content = ( $product instanceof WC_Product ) ? $product->get_description() : $product->post_content;
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public hook name kept for compatibility
                $event['desc_tooltip'] = wp_strip_all_tags( (string) apply_filters('wbc_tooltip_description', $content, $product) );
            }

            if ( wbc_option('tooltip_availables') === 'yes' ) {
                /* translators: %s: the number of available bookings */
                $event['availables_tooltip'] = sprintf( __('Available: %s', 'woo-bookings-calendar'), (int) $availables );
            }
        }

        return $event;
    }

    // ── the front end ────────────────────────────────────────────────────────

    function frontend_vars($vars) {
        return $vars + array(
            'enable_tooltip' => wbc_option('enable_tooltip'),
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public hook name kept for compatibility
            'using_bootstrap_tooltip' => ( class_exists('Avada') || apply_filters('wbc_use_bootstrap_tooltip', false) ),
            'firstAvailable' => wbc_option('open_first_available'),
            'mobileList' => wbc_option('mobile_list_view'),
            'nextAvailableLabel' => __('Next available', 'woo-bookings-calendar'),
            'noneAvailableLabel' => __('No free slot in the next six months', 'woo-bookings-calendar'),
        );
    }

    function enqueue() {
        $dir = plugin_dir_path(WBC_BASE_FILE);
        $base = plugin_basename(WBC_BASE_FILE);
        wp_enqueue_script('wbc-extras', plugins_url('assets/wbc-extras.js', $base), array('woo-bookings-calendar'), (string) filemtime($dir . 'assets/wbc-extras.js'), false);

        if ( wbc_option('enable_tooltip') === 'yes' ) {
            wp_enqueue_script('jquery-ui-tooltip');
        }
    }

    // ── cached events ────────────────────────────────────────────────────────

    /**
     * The fields of a calendar request that change its answer (1.2.0): the rest of the POST —
     * the PRO's page URL parameters, a link's utm_* or fbclid — no longer makes a key of its
     * own (each one missed the cache and wrote one more transient). A field a site adds to
     * the request (the wbc_events_request JavaScript event) is listed through this filter.
     */
    static function request_fields() {
        /**
         * @since 1.2.0
         * @param string[] $fields The POST fields of the events request that make its cache key.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public hook name (the plugin's wbc_ hooks)
        return (array) apply_filters('wbc_cache_key_fields', array('start', 'end', 'q_event', 'product_ids', 'category_slugs', 'single_product_id', 'reverse_logic'));
    }

    /** The cache key of what is asked ($kind: the events, or the first free day), '' when the cache is off. */
    private function cache_key($kind = 'ev', $fields = null) {
        $minutes = (int) wbc_option('cache_minutes');
        if ( $minutes <= 0 ) {
            return '';
        }

        $values = array();
        foreach ( ( $fields === null ? self::request_fields() : $fields ) as $field ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the public calendar's read-only AJAX (logged-out visitors, cached pages): the value is only hashed into a cache key, never output nor stored (sanitize_text_field() would strip a non-Latin category slug's %-octets, and two calendars would share a key)
            $value = isset($_POST[$field]) ? wp_unslash($_POST[$field]) : '';
            $values[$field] = is_array($value) ? wp_json_encode($value) : (string) $value;
        }

        return 'wbc_' . $kind . '_' . md5( wp_json_encode($values) . '|' . get_option(self::CACHE_VERSION, '1') . '|' . get_locale() . '|' . wp_json_encode( get_option('wbc_settings') ) );
    }

    /** Before the events are worked out: the ones of the same request, if kept. */
    function cached_events() {
        $key = $this->cache_key();
        $cached = $key !== '' ? get_transient($key) : false;

        if ( is_array($cached) ) {
            wp_send_json($cached);
        }
    }

    /** After: the events of this request, kept for the next one. */
    function store_events($events, $products = array(), $start = null, $end = null) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which AJAX action this is: only the calendar's events request is kept
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
        $key = ( wp_doing_ajax() && $action === 'wbc_events_load' ) ? $this->cache_key() : '';

        if ( $key !== '' && is_array($events) ) {
            set_transient($key, $events, $this->cache_seconds());
        }

        return $events;
    }

    private function cache_seconds() {
        return max(1, (int) wbc_option('cache_minutes')) * MINUTE_IN_SECONDS;
    }

    static function forget_events() {
        update_option(self::CACHE_VERSION, (string) time(), false);
    }

    /** A product saved: its slots are forgotten only when it is a bookable one. */
    static function forget_events_of_product($productId) {
        $type = class_exists('WC_Product_Factory') ? WC_Product_Factory::get_product_type($productId) : '';
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public hook name (the plugin's wbc_ hooks)
        $types = array_merge((array) apply_filters('wbc_bookable_product_types', array('booking')), array('accommodation-booking'));

        if ( in_array($type, $types, true) ) {
            self::forget_events();
        }
    }

    // ── the first free slot ──────────────────────────────────────────────────

    /**
     * The first day with a bookable slot from `from` (a Unix time; today when absent),
     * week by week for LOOKAHEAD_WEEKS — the products of the calendar asking (its
     * product ids, and the PRO's categories, through the same filters). Since 1.2.0 the
     * answer is kept like the calendar's slots (per day asked, products and categories),
     * and a `from` past the look-ahead is answered at once: each visit of a calendar with
     * no free slot soon worked out up to 26 weeks of slots.
     */
    function next_available() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the public calendar's read-only AJAX
        $from = isset($_POST['from']) ? absint(wp_unslash($_POST['from'])) : 0;
        $now = current_time('timestamp');
        $from = max($from, $now);

        if ( $from > $now + self::LOOKAHEAD_WEEKS * WEEK_IN_SECONDS ) {
            wp_send_json(array('date' => null));
        }

        // the day asked, not the second: every visitor of a day shares the answer
        $_POST['from'] = (string) strtotime(gmdate('Y-m-d', $from));
        $key = $this->cache_key('na', array('from', 'product_ids', 'category_slugs', 'single_product_id'));
        $cached = $key !== '' ? get_transient($key) : false;

        if ( is_array($cached) ) {
            wp_send_json($cached);
        }

        $answer = array('date' => $this->first_free_day($from));

        if ( $key !== '' ) {
            set_transient($key, $answer, $this->cache_seconds());
        }

        wp_send_json($answer);
    }

    /** The first day with a free slot from $from, or null within the look-ahead. */
    private function first_free_day($from) {
        $products = wbc_get_bookable_products();
        if ( empty($products) ) {
            return null;
        }

        for ( $week = 0; $week < self::LOOKAHEAD_WEEKS; $week++ ) {
            $start = $from + $week * WEEK_IN_SECONDS;
            $dtStart = gmdate('Ymd', $start);
            $dtEnd = gmdate('Ymd', $start + WEEK_IN_SECONDS);
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public hook name kept for compatibility
            $events = apply_filters('wbc_build_events_array', wbc_build_events_array($products, $dtStart, $dtEnd), $products, $dtStart, $dtEnd);
            $free = array_filter((array) $events, function ($e) use ($from) {
                return !empty($e['url']) && strtotime($e['start']) >= strtotime(gmdate('Y-m-d', $from));
            });

            if ( $free ) {
                usort($free, function ($a, $b) { return strcmp($a['start'], $b['start']); });
                return substr($free[0]['start'], 0, 10);
            }
        }

        return null;
    }
}
}
