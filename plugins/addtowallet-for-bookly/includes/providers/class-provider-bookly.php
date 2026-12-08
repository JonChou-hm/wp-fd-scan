<?php
/**
 * Bookly (bookly-responsive-appointment-booking-tool) support. Verified against Bookly
 * 28.7 (free); Pro is the same core plus add-ons.
 *
 * Bookly's data model, as far as a pass needs it:
 *
 *   bookly_orders                 one row per checkout, carrying the secret `token` that
 *                                 Bookly hands to the confirmation step
 *   bookly_customer_appointments  one row per customer per appointment (a "booking" here):
 *                                 status, number of persons, the customer's time zone, and
 *                                 status_changed_at / updated_at stamps (site time)
 *   bookly_appointments           the slot: staff, service, start and end (site time),
 *                                 location, online meeting; updated_at (site time)
 *   bookly_customers / bookly_staff / bookly_services / bookly_staff_services
 *   bookly_locations              only when the Locations add-on is installed
 *
 * The browser never learns a booking id. What Bookly hands the confirmation step is the
 * order token, so that is what proves the caller made the booking, and the booking id is
 * derived from it server-side.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATW_Bookly_Provider_Bookly implements ATW_Bookly_Provider {

    /** Bookly's shortcodes. The free plugin registers the first; Pro adds the rest. */
    const SHORTCODES = [
        'bookly-form',
        'bookly-search-form',
        'bookly-appointments-list',
        'bookly-customer-cabinet',
    ];

    /** @var bool|null Memoised: does the Locations add-on's table exist? */
    private $has_locations = null;

    public function id() {
        return 'bookly';
    }

    public function label() {
        return 'Bookly';
    }

    /**
     * Bookly's autoloader is registered from its main file, so the class is defined as
     * soon as the plugin is active, before plugins_loaded, when this runs.
     */
    public function is_available() {
        return class_exists('Bookly\Lib\Plugin');
    }

    public function should_enqueue($post) {
        if (!$post instanceof WP_Post) {
            return false;
        }

        $content = (string) $post->post_content;

        foreach (self::SHORTCODES as $shortcode) {
            if (has_shortcode($content, $shortcode)) {
                return true;
            }
        }

        // Bookly registers more than one block; the serialised comment delimiter is the
        // reliable common marker. Elementor stores its widget settings in post meta as
        // JSON, where the widget type name appears verbatim.
        if (strpos($content, '<!-- wp:bookly/') !== false) {
            return true;
        }

        $elementor = get_post_meta($post->ID, '_elementor_data', true);
        return is_string($elementor) && strpos($elementor, '"widgetType":"bookly-form"') !== false;
    }

    private function table($name) {
        global $wpdb;
        return $wpdb->prefix . 'bookly_' . $name;
    }

    /**
     * The Locations add-on is optional and creates its own table. Joining a table that
     * does not exist is a fatal query, so check once and shape the SELECT accordingly.
     */
    private function has_locations() {
        if ($this->has_locations === null) {
            global $wpdb;
            $table = $this->table('locations');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- checking for an optional Bookly add-on's table; memoised per request.
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
            $this->has_locations = ($found === $table);
        }
        return $this->has_locations;
    }

    /**
     * FROM and JOINs shared by every query, so the lookup, the admin list and its count
     * cannot drift apart. Table names come from $wpdb->prefix plus fixed literals; every
     * caller-supplied value goes through prepare() at the call site.
     */
    private function from_clause() {
        $join = '';
        if ($this->has_locations()) {
            $join = "LEFT JOIN {$this->table('locations')} l ON l.id = a.location_id";
        }

        return "
            FROM {$this->table('customer_appointments')} cb
            LEFT JOIN {$this->table('appointments')} a ON a.id = cb.appointment_id
            LEFT JOIN {$this->table('orders')} o       ON o.id = cb.order_id
            LEFT JOIN {$this->table('customers')} c    ON c.id = cb.customer_id
            LEFT JOIN {$this->table('services')} s     ON s.id = a.service_id
            LEFT JOIN {$this->table('staff')} st       ON st.id = a.staff_id
            {$join}
        ";
    }

    private function select_clause() {
        $location       = $this->has_locations() ? 'l.name' : 'NULL';
        $staff_services = $this->table('staff_services');

        return "
            SELECT
                cb.id                   AS booking_id,
                cb.status               AS status,
                cb.number_of_persons    AS persons,
                cb.time_zone            AS time_zone,
                o.token                 AS order_token,
                a.start_date            AS booking_start,
                a.end_date              AS booking_end,
                a.service_id            AS service_id,
                a.custom_service_name   AS custom_service_name,
                a.custom_service_price  AS custom_service_price,
                a.online_meeting_data   AS online_meeting_data,
                c.full_name             AS customer_full_name,
                c.first_name            AS customer_first_name,
                c.last_name             AS customer_last_name,
                c.email                 AS customer_email,
                c.phone                 AS customer_phone,
                s.title                 AS service_name,
                s.price                 AS service_price,
                (SELECT ss.price FROM {$staff_services} ss
                  WHERE ss.staff_id = a.staff_id AND ss.service_id = a.service_id
                  ORDER BY ss.location_id IS NULL DESC, ss.id ASC LIMIT 1) AS staff_price,
                st.full_name            AS provider_name,
                {$location}             AS location_name
        ";
    }

    private function base_query() {
        return $this->select_clause() . $this->from_clause();
    }

    /**
     * The zone the booking's times are shown in. Bookly shows customers their own zone
     * only when "Display available time slots in client's time zone" is on; otherwise
     * its confirmation step and emails use the site's zone, and so does the pass, so the
     * two always agree.
     */
    private function zone($customer_zone) {
        if (get_option('bookly_gen_use_client_time_zone') && is_string($customer_zone) && $customer_zone !== '') {
            try {
                return new DateTimeZone($customer_zone);
            } catch (Exception $e) {
                // Fall through to the site zone.
            }
        }
        return wp_timezone();
    }

    /** Bookly stores times in site time; convert to the zone the pass is shown in. */
    private function to_local_time($value, DateTimeZone $zone) {
        if (empty($value) || strpos((string) $value, '0000-00-00') === 0) {
            return null;
        }
        try {
            $date = new DateTimeImmutable((string) $value, wp_timezone());
            return $date->setTimezone($zone)->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return null;
        }
    }

    /** The online meeting link Bookly created for an appointment (Pro add-ons), if any. */
    private function meeting_url($raw) {
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            return '';
        }
        foreach (['join_url', 'joinUrl', 'hangoutLink', 'url', 'meeting_url'] as $key) {
            if (!empty($data[$key]) && is_string($data[$key])) {
                $url = esc_url_raw(trim($data[$key]), ['http', 'https']);
                if ($url !== '') {
                    return $url;
                }
            }
        }
        return '';
    }

    /** One database row to the normalised booking every other class consumes. */
    private function map_row(array $row) {
        $zone = $this->zone($row['time_zone']);

        // Bookly keeps full_name alongside first/last; older rows may only have one.
        $customer = trim((string) $row['customer_full_name']);
        if ($customer === '') {
            $customer = trim(trim((string) $row['customer_first_name']) . ' ' . trim((string) $row['customer_last_name']));
        }

        // An appointment made by hand in the admin can name a service that does not
        // exist in the services table.
        $service = trim((string) $row['service_name']);
        if ($service === '') {
            $service = trim((string) $row['custom_service_name']);
        }

        // What Bookly charges: the staff member's own price for the service when set,
        // else the service's; a hand-made appointment's custom price wins. Per person.
        $price = $row['service_price'];
        if ($row['staff_price'] !== null && $row['staff_price'] !== '') {
            $price = $row['staff_price'];
        }
        if ($row['custom_service_price'] !== null && $row['custom_service_price'] !== '' && (float) $row['custom_service_price'] > 0) {
            $price = $row['custom_service_price'];
        }
        $persons = $row['persons'] !== null ? max(1, (int) $row['persons']) : 1;
        $price   = $price !== null && $price !== '' ? (float) $price * $persons : null;

        $service_id = (int) $row['service_id'];

        return [
            'booking_id'       => (int) $row['booking_id'],
            'type'             => 'appointment',
            'status'           => strtolower((string) $row['status']),
            'customer_name'    => $customer,
            'customer_email'   => trim((string) $row['customer_email']),
            'customer_phone'   => trim((string) $row['customer_phone']),
            'service_name'     => $service,
            'service_id'       => $service_id,
            'hero_key'         => $service_id ? 'service:' . $service_id : '',
            'provider_name'    => trim((string) $row['provider_name']),
            'location_name'    => trim((string) $row['location_name']),
            'location_address' => '',
            'meeting_url'      => $this->meeting_url($row['online_meeting_data']),
            'timezone'         => $zone->getName(),
            'price'            => $price,
            'persons'          => $persons,
            'booking_start'    => $this->to_local_time($row['booking_start'], $zone),
            'booking_end'      => $this->to_local_time($row['booking_end'], $zone),
        ];
    }

    /**
     * The token is the order token Bookly returns to the confirmation step and puts in
     * its own add-to-calendar, ICS and invoice links: issued only to the person who just
     * booked. The booking is the customer appointment on that order.
     *
     * The browser does not know the booking id (Bookly never sends it), so $booking_id is
     * normally 0 and the earliest booking on the order is used. When an id is supplied it
     * must belong to the order the token names; a token for one order cannot be used to
     * read a booking from another. Compared in constant time.
     *
     * A multi-item cart or a recurring series (Bookly Pro) is one order with several
     * bookings. One pass is issued, for the first; the rest are listed on the admin
     * screen without a pass.
     */
    public function find_booking($booking_id, $token) {
        global $wpdb;

        $token = trim((string) $token);
        if ($token === '') {
            return null;
        }

        $booking_id = absint($booking_id);

        if ($booking_id) {
            $sql = $this->base_query() . ' WHERE cb.id = %d LIMIT 1';
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookly's own tables have no public PHP API; $sql holds only prefixed table names and placeholders.
            $row = $wpdb->get_row($wpdb->prepare($sql, $booking_id), ARRAY_A);

            if (!$row) {
                return null;
            }

            $stored = (string) $row['order_token'];
            if ($stored === '' || !hash_equals($stored, $token)) {
                return new WP_Error(
                    'atw_forbidden',
                    __('Invalid booking token.', 'addtowallet-for-bookly'),
                    ['status' => 403]
                );
            }

            return $this->map_row($row);
        }

        // Order tokens are 32 random characters, so the lookup itself is the proof; there
        // is no id to enumerate.
        $sql = $this->base_query() . ' WHERE o.token = %s ORDER BY cb.id ASC LIMIT 1';
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookly's own tables have no public PHP API; $sql holds only prefixed table names and placeholders.
        $row = $wpdb->get_row($wpdb->prepare($sql, $token), ARRAY_A);

        if (!$row || !hash_equals((string) $row['order_token'], $token)) {
            return null;
        }

        return $this->map_row($row);
    }

    /**
     * One booking by id, with no token check. Server-side only: for keeping an issued
     * pass in step with Bookly, never for anything a visitor asks for.
     */
    public function get_booking($booking_id) {
        global $wpdb;

        $sql = $this->base_query() . ' WHERE cb.id = %d LIMIT 1';
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookly's own tables have no public PHP API; $sql holds only prefixed table names and placeholders.
        $row = $wpdb->get_row($wpdb->prepare($sql, absint($booking_id)), ARRAY_A);

        return $row ? $this->map_row($row) : null;
    }

    /**
     * WHERE fragment and bind values for a free-text search. Matches the columns the
     * admin list shows, plus the booking id so a support request quoting "#42" can be
     * pasted straight in.
     *
     * The term goes through esc_like() before prepare(), otherwise a customer with an
     * underscore or percent in their name would behave as a wildcard.
     */
    private function search_clause($search) {
        global $wpdb;

        $search = trim(ltrim(trim((string) $search), '#'));
        if ($search === '') {
            return ['', []];
        }

        $like = '%' . $wpdb->esc_like($search) . '%';

        $where = " WHERE (
            c.full_name LIKE %s
            OR CONCAT_WS(' ', c.first_name, c.last_name) LIKE %s
            OR c.email LIKE %s
            OR s.title LIKE %s
            OR a.custom_service_name LIKE %s
            OR cb.id = %d
        )";

        return [$where, [$like, $like, $like, $like, $like, ctype_digit($search) ? absint($search) : 0]];
    }

    public function list_bookings($limit, $offset, $search = '') {
        global $wpdb;

        list($where, $args) = $this->search_clause($search);

        $sql  = $this->base_query() . $where . ' ORDER BY cb.id DESC LIMIT %d OFFSET %d';
        $args = array_merge($args, [absint($limit), absint($offset)]);
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookly's own tables have no public PHP API; $sql holds only prefixed table names and placeholders.
        $rows = $wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A);

        if (!$rows) {
            return [];
        }

        // map_row() drops the order token: the admin list has no use for it, and it
        // should not end up rendered into a page.
        return array_map([$this, 'map_row'], $rows);
    }

    public function count_bookings($search = '') {
        global $wpdb;

        list($where, $args) = $this->search_clause($search);

        if ($where === '') {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookly's own table; a prefixed table name and no input.
            return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $this->table('customer_appointments'));
        }

        $sql = 'SELECT COUNT(*) ' . $this->from_clause() . $where;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookly's own tables have no public PHP API; $sql holds only prefixed table names and placeholders.
        return (int) $wpdb->get_var($wpdb->prepare($sql, $args));
    }

    /**
     * Ids of bookings that changed since $since: a new status, an edited booking, or an
     * edited appointment (new time, staff member, service or location). Bookly fires no
     * WordPress action for any of these, but it stamps each row in site time when it
     * saves it, which is what this reads.
     *
     * @param string $since 'Y-m-d H:i:s' in site time.
     * @return int[]
     */
    public function bookings_changed_since($since) {
        global $wpdb;

        $sql = 'SELECT cb.id FROM ' . $this->table('customer_appointments') . ' cb'
            . ' LEFT JOIN ' . $this->table('appointments') . ' a ON a.id = cb.appointment_id'
            . ' WHERE cb.status_changed_at >= %s OR cb.updated_at >= %s OR a.updated_at >= %s'
            . ' ORDER BY cb.id ASC LIMIT 2000';
        $since = (string) $since;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookly's own tables; $sql holds only prefixed table names and placeholders.
        return array_map('absint', (array) $wpdb->get_col($wpdb->prepare($sql, $since, $since, $since)));
    }

    /**
     * Which of these booking ids no longer exist in Bookly (deleted from the calendar or
     * the appointments list).
     *
     * @param int[] $ids
     * @return int[]
     */
    public function missing_bookings(array $ids) {
        global $wpdb;

        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $sql          = 'SELECT id FROM ' . $this->table('customer_appointments') . " WHERE id IN ({$placeholders})";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Bookly's own table; $placeholders is only "%d" repeated, every value is bound by prepare().
        $found = array_map('absint', (array) $wpdb->get_col($wpdb->prepare($sql, $ids)));
        return array_values(array_diff($ids, $found));
    }

    /**
     * Bookly's own company details (Settings › Company), which it uses in its
     * notifications. Each may be empty.
     */
    public static function company() {
        $get = function ($name) {
            $value = get_option($name, '');
            return is_scalar($value) ? trim((string) $value) : '';
        };
        return [
            'name'    => $get('bookly_co_name'),
            'email'   => $get('bookly_co_email'),
            'phone'   => $get('bookly_co_phone'),
            'address' => $get('bookly_co_address'),
            'website' => $get('bookly_co_website'),
        ];
    }

    /**
     * A price as Bookly prints it (Settings › Payments: currency and price format).
     * Falls back to a plain two-decimal number if Bookly's formatter is unavailable.
     */
    public static function format_price($price) {
        $formatter = 'Bookly\\Lib\\Utils\\Price';
        if (class_exists($formatter) && is_callable([$formatter, 'format'])) {
            try {
                $out = call_user_func([$formatter, 'format'], (float) $price);
                if (is_string($out) && $out !== '') {
                    return trim(wp_strip_all_tags($out));
                }
            } catch (Throwable $e) {
                // Fall through to the plain number.
            }
        }
        return number_format_i18n((float) $price, 2);
    }

    /**
     * What a hero image variation can be for: each Bookly service. key => label.
     *
     * @return array
     */
    public function hero_targets() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookly's own table; a prefixed table name and literals, no input.
        $services = $wpdb->get_results('SELECT id, title FROM ' . $this->table('services') . ' ORDER BY title ASC LIMIT 200', ARRAY_A);

        $targets = [];
        foreach ((array) $services as $row) {
            /* translators: %s: Bookly service name */
            $targets['service:' . (int) $row['id']] = sprintf(__('Service: %s', 'addtowallet-for-bookly'), (string) $row['title']);
        }
        return $targets;
    }
}
