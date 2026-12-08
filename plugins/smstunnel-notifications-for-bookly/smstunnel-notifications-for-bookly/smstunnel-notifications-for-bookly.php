<?php
/**
 * Plugin Name: SMSTunnel Notifications for Bookly
 * Plugin URI: https://smstunnel.io/integrations/bookly
 * Description: Send SMS appointment reminders for Bookly bookings, through your own phone via SMSTunnel. Optional end-to-end encryption.
 * Version: 1.0.2
 * Author: SMSTunnel.io
 * Author URI: https://smstunnel.io
 * Text Domain: smstunnel-notifications-for-bookly
 * Domain Path: /languages
 * Requires at least: 5.3
 * Requires PHP: 7.4
 * Requires Plugins: bookly-responsive-appointment-booking-tool, smstunnel
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SMSTUNNEL_BOOKLY_VERSION', '1.0.2');
define('SMSTUNNEL_BOOKLY_OPTION', 'smstunnel_bookly_settings');
define('SMSTUNNEL_BOOKLY_CRON', 'smstunnel_bookly_send_reminders');

/** A reminder that cannot be sent is tried on this many checks in all, then left alone. */
define('SMSTUNNEL_BOOKLY_REMINDER_TRIES', 3);

/**
 * Shared recipient validation.
 *
 * Booking forms take public input, so a number is never trusted as-is:
 * premium-rate numbers are how a public form becomes someone else's revenue.
 */
if (!function_exists('smstunnel_satellite_validate_recipient')) {
    function smstunnel_satellite_validate_recipient($phone) {
        $phone = is_string($phone) ? trim($phone) : '';
        if ($phone === '') {
            return '';
        }

        if (function_exists('smstunnel_sanitize_recipient')) {
            return smstunnel_sanitize_recipient($phone);
        }

        if (function_exists('smstunnel_validate_e164')) {
            if (!smstunnel_validate_e164($phone)) {
                return '';
            }
        } elseif (!preg_match('/^\+[1-9]\d{6,14}$/', $phone)) {
            return '';
        }

        if (function_exists('smstunnel_is_premium_number') && smstunnel_is_premium_number($phone)) {
            return '';
        }

        return $phone;
    }
}

class SMSTunnel_Notifications_For_Bookly {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', array($this, 'add_menu_page'), 13);
        add_action('admin_init', array($this, 'register_settings'));
        // Puts the reminder check back if WordPress lost it (for example after a cron cleanup).
        add_action('admin_init', array(__CLASS__, 'restore_cron'));
        add_action('admin_notices', array($this, 'dependency_notice'));
        add_filter('plugin_row_meta', array($this, 'add_play_badge_to_plugin_row'), 10, 2);

        add_filter('cron_schedules', array($this, 'add_cron_schedule'));
        add_action(SMSTUNNEL_BOOKLY_CRON, array($this, 'send_due_reminders'));
    }

    // ─────────────────────────── Settings ───────────────────────────

    public static function default_settings() {
        return array(
            'reminder_enabled'  => 'no',
            'reminder_hours'    => 24,
            'reminder_template' => __('Reminder: {service} on {date} at {time}. See you soon!', 'smstunnel-notifications-for-bookly'),
        );
    }

    public static function get_settings() {
        $saved = get_option(SMSTUNNEL_BOOKLY_OPTION, array());
        return wp_parse_args(is_array($saved) ? $saved : array(), self::default_settings());
    }

    public function register_settings() {
        register_setting(
            'smstunnel_bookly_group',
            SMSTUNNEL_BOOKLY_OPTION,
            array('sanitize_callback' => array($this, 'sanitize_settings'))
        );
    }

    public function sanitize_settings($input) {
        $out = self::default_settings();
        if (!is_array($input)) {
            return $out;
        }

        $out['reminder_enabled'] = (isset($input['reminder_enabled']) && $input['reminder_enabled'] === 'yes') ? 'yes' : 'no';

        if (isset($input['reminder_template'])) {
            $template = sanitize_textarea_field($input['reminder_template']);
            // An empty message would send nothing at all; keep the default one instead.
            if (trim($template) !== '') {
                $out['reminder_template'] = $template;
            }
        }

        // Beyond a week is almost certainly a mistake; 0 would mean
        // "remind at the appointment time", which helps nobody.
        $hours = isset($input['reminder_hours']) ? absint($input['reminder_hours']) : 24;
        $out['reminder_hours'] = max(1, min(168, $hours));

        self::reschedule_cron($out);

        return $out;
    }

    // ─────────────────────────── Dependencies ───────────────────────────

    private function bookly_active() {
        // Bookly's tables stay behind when it is deactivated, so check the plugin first.
        if (!class_exists('\Bookly\Lib\Plugin')) {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'bookly_appointments';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    private function core_active() {
        return function_exists('smstunnel_send_sms');
    }

    public function dependency_notice() {
        // Only the people who can install and activate the missing plugins need these notices.
        if (!current_user_can('activate_plugins')) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen) {
            return;
        }

        // Without the core plugin this page has no menu entry, so the missing-core
        // notice also has to show on the Plugins screen to be seen at all.
        $own_screen = strpos($screen->id, 'smstunnel-bookly') !== false;
        if (!$own_screen && 'plugins' !== $screen->id) {
            return;
        }

        if (!$this->core_active()) {
            echo '<div class="notice notice-error"><p>';
            echo wp_kses_post(__('<strong>SMSTunnel Notifications for Bookly</strong> requires the <strong>SMSTunnel</strong> plugin to be installed and active.', 'smstunnel-notifications-for-bookly'));
            echo '</p>';
            echo wp_kses_post(self::app_note());
            echo '</div>';
        }

        if (!$this->bookly_active()) {
            echo '<div class="notice notice-warning"><p>';
            echo wp_kses_post(__('<strong>SMSTunnel Notifications for Bookly</strong> requires the <strong>Bookly</strong> plugin to be installed and active. Reminders are paused until it is.', 'smstunnel-notifications-for-bookly'));
            echo '</p></div>';
        }
    }

    /**
     * Official Google Play badge, linked to the SMSTunnel app.
     *
     * The image ships with the plugin, so nothing is loaded from a remote host.
     *
     * @param int $height Badge height in pixels.
     * @return string Escaped HTML.
     */
    private static function play_badge($height = 48) {
        $height = (int) $height;

        return '<a href="' . esc_url('https://play.google.com/store/apps/details?id=io.smstunnel.app') . '" target="_blank" rel="noopener noreferrer">'
            . '<img src="' . esc_url(plugins_url('images/google-play-badge.png', __FILE__)) . '"'
            . ' alt="' . esc_attr__('Get it on Google Play', 'smstunnel-notifications-for-bookly') . '"'
            . ' width="' . (int) round($height * 646 / 250) . '" height="' . $height . '">'
            . '</a>';
    }

    /**
     * Short note about the phone app, followed by the badge.
     *
     * @return string Escaped HTML.
     */
    private static function app_note() {
        return '<p>' . esc_html__('You also need the SMSTunnel app on your phone.', 'smstunnel-notifications-for-bookly') . ' ' . self::play_badge() . '</p>';
    }

    /**
     * Add the Google Play badge to this plugin's row on the Plugins page.
     *
     * @param string[] $links Links in the plugin row.
     * @param string   $file  Basename of the plugin in this row.
     * @return string[] Links in the plugin row.
     */
    public function add_play_badge_to_plugin_row($links, $file) {
        if (plugin_basename(__FILE__) === $file) {
            $links[] = self::play_badge(28);
        }
        return $links;
    }

    // ─────────────────────────── Reminders ───────────────────────────

    public function add_cron_schedule($schedules) {
        if (!isset($schedules['smstunnel_bookly_15min'])) {
            $schedules['smstunnel_bookly_15min'] = array(
                'interval' => 15 * MINUTE_IN_SECONDS,
                // Not translated: WordPress or another plugin can ask for the schedules
                // before translations may be loaded, and only a cron screen shows this name.
                'display'  => 'Every 15 minutes (SMSTunnel Bookly reminders)',
            );
        }
        return $schedules;
    }

    public static function reschedule_cron($settings = null) {
        $settings = $settings ? $settings : self::get_settings();
        $scheduled = wp_next_scheduled(SMSTUNNEL_BOOKLY_CRON);

        if ($settings['reminder_enabled'] === 'yes') {
            if (!$scheduled) {
                wp_schedule_event(time() + 60, 'smstunnel_bookly_15min', SMSTUNNEL_BOOKLY_CRON);
            }
        } elseif ($scheduled) {
            wp_clear_scheduled_hook(SMSTUNNEL_BOOKLY_CRON);
        }
    }

    /** admin_init: only adds the check back when reminders are on and it is missing. */
    public static function restore_cron() {
        $settings = self::get_settings();
        if ($settings['reminder_enabled'] === 'yes' && !wp_next_scheduled(SMSTUNNEL_BOOKLY_CRON)) {
            self::reschedule_cron($settings);
        }
    }

    /**
     * Sends reminders for appointments starting within the lead time.
     *
     * Bookly's free version fires no booking hooks, so reminders are found by
     * querying its tables on a schedule. That is fine here: a reminder is
     * inherently time-based, not event-based.
     *
     * Every customer booking texted is recorded with its start time, so an
     * overlapping or retried run cannot message the same person twice, while a
     * moved appointment gets a reminder for its new time. A reminder that cannot
     * be sent is tried on at most SMSTUNNEL_BOOKLY_REMINDER_TRIES checks.
     */
    public function send_due_reminders() {
        $settings = self::get_settings();
        if ($settings['reminder_enabled'] !== 'yes' || !$this->core_active() || !$this->bookly_active()) {
            return;
        }

        global $wpdb;
        $appointments = $wpdb->prefix . 'bookly_appointments';
        $customer_appointments = $wpdb->prefix . 'bookly_customer_appointments';
        $customers = $wpdb->prefix . 'bookly_customers';
        $services = $wpdb->prefix . 'bookly_services';
        $staff_services = $wpdb->prefix . 'bookly_staff_services';
        $staff = $wpdb->prefix . 'bookly_staff';

        // Bookly stores start_date in the site's time zone. The window runs from
        // now to now + lead time, so an appointment booked inside the lead time,
        // or a late cron run, still gets its reminder.
        $lead = absint($settings['reminder_hours']) * HOUR_IN_SECONDS;
        $now  = time();
        $from = get_date_from_gmt(gmdate('Y-m-d H:i:s', $now));
        $to   = get_date_from_gmt(gmdate('Y-m-d H:i:s', $now + $lead));

        // {price} is the price Bookly's own {service_price} shows: the staff member's
        // price for the service (times the booked units), or the custom service price.
        // Table names are $wpdb->prefix plus a fixed Bookly name; the values go through prepare().
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT a.id AS appointment_id, ca.id AS customer_appointment_id, a.start_date,
                    ca.time_zone, ca.time_zone_offset,
                    COALESCE(NULLIF(s.title, ''), a.custom_service_name) AS service_name,
                    IF(a.service_id IS NULL, a.custom_service_price, COALESCE(ss.price, s.price) * GREATEST(COALESCE(ca.units, 1), 1)) AS service_price,
                    st.full_name AS staff_name,
                    c.full_name AS customer_name, c.phone
             FROM {$appointments} a
             INNER JOIN {$customer_appointments} ca ON ca.appointment_id = a.id
             INNER JOIN {$customers} c ON c.id = ca.customer_id
             LEFT JOIN {$services} s ON s.id = a.service_id
             LEFT JOIN {$staff_services} ss ON ss.staff_id = a.staff_id AND ss.service_id = a.service_id AND ss.location_id IS NULL
             LEFT JOIN {$staff} st ON st.id = a.staff_id
             WHERE a.start_date > %s AND a.start_date <= %s
               AND ca.status = 'approved'
             ORDER BY a.start_date",
            $from,
            $to
        ));
        // phpcs:enable

        $tries = get_option('smstunnel_bookly_reminder_tries', array());
        if (!is_array($tries)) {
            $tries = array();
        }

        foreach ((array) $rows as $row) {
            // Per customer booking, so every customer of a group appointment is
            // reminded, and per start time, so a moved appointment is reminded again.
            $key = $row->customer_appointment_id . '@' . $row->start_date;

            // Read again for every text: an overlapping run may have sent this one meanwhile.
            $sent = self::ledger('smstunnel_bookly_reminded');
            if (isset($sent[$key])) {
                continue;
            }

            // A reminder that keeps failing (no phone linked, a number that cannot be
            // texted) is not tried on every check until the appointment.
            if (isset($tries[$key]) && $tries[$key] >= SMSTUNNEL_BOOKLY_REMINDER_TRIES) {
                continue;
            }

            if ($this->send_reminder($row, $settings['reminder_template'])) {
                $sent = self::ledger('smstunnel_bookly_reminded');
                $sent[$key] = time();
                // Saved after each text, so a run cut short cannot repeat the ones already sent.
                update_option('smstunnel_bookly_reminded', $sent, false);
                unset($tries[$key]);
            } else {
                $tries[$key] = (isset($tries[$key]) ? (int) $tries[$key] : 0) + 1;
            }
            update_option('smstunnel_bookly_reminder_tries', $tries, false);
        }

        // Keep the ledgers bounded: past the longest lead time (a week) a sent entry
        // can no longer match an upcoming appointment, and a failed one is over once
        // its appointment has started.
        $sent = self::ledger('smstunnel_bookly_reminded');
        $cutoff = time() - WEEK_IN_SECONDS - DAY_IN_SECONDS;
        foreach ($sent as $id => $when) {
            if ($when < $cutoff) {
                unset($sent[$id]);
            }
        }
        update_option('smstunnel_bookly_reminded', $sent, false);

        foreach ($tries as $id => $count) {
            $start = substr((string) $id, strpos((string) $id, '@') + 1);
            if ($start <= $from) {
                unset($tries[$id]);
            }
        }
        update_option('smstunnel_bookly_reminder_tries', $tries, false);
    }

    /**
     * Reads a ledger from the database, not from this request's option cache,
     * so a text another run has just recorded is seen.
     *
     * @param string $option Option name.
     * @return array The option as an array.
     */
    private static function ledger($option) {
        wp_cache_delete($option, 'options');
        $value = get_option($option, array());
        return is_array($value) ? $value : array();
    }

    // ─────────────────────────── Helpers ───────────────────────────

    /**
     * Sends one reminder.
     *
     * @param object $row      Customer booking from send_due_reminders().
     * @param string $template Message template.
     * @return bool True if the SMSTunnel service accepted the text.
     */
    private function send_reminder($row, $template) {
        $recipient = self::recipient($row->phone);
        if ($recipient === '') {
            return false;
        }

        try {
            $start = new DateTimeImmutable($row->start_date, wp_timezone());
        } catch (Exception $e) {
            return false;
        }

        // The customer's own time, as Bookly's messages to the customer show it.
        $local = $start->setTimezone(self::customer_time_zone($row));

        $price = $row->service_price;
        if ($price !== null && is_callable(array('\Bookly\Lib\Utils\Price', 'format'))) {
            // Same currency and format as Bookly's own notifications.
            $price = \Bookly\Lib\Utils\Price::format($price);
        }

        $message = $this->render($template, array(
            'customer_name' => $row->customer_name,
            'service'       => $row->service_name,
            'date'          => wp_date(get_option('date_format'), $local->getTimestamp(), $local->getTimezone()),
            'time'          => wp_date(get_option('time_format'), $local->getTimestamp(), $local->getTimezone()),
            'staff'         => $row->staff_name,
            'price'         => $price,
        ));
        if ($message === '') {
            return false;
        }

        // The same key on every try of this reminder: the SMSTunnel service sends a
        // repeated request only once, for example after a timeout on a text it took.
        $key = 'bookly-reminder-' . substr(md5(home_url()), 0, 10) . '-' . (int) $row->customer_appointment_id . '-' . $start->getTimestamp();

        $result = smstunnel_send_sms($recipient, $message, array('source' => 'bookly-reminder', 'idempotency_key' => $key));
        // smstunnel_send_sms() answers an array with 'success' (a failed send is not a WP_Error), so only a
        // text the server accepted counts as sent; a failed reminder is tried again on the next checks.
        return is_array($result) && !empty($result['success']);
    }

    /**
     * The number Bookly saved, ready to be texted, or '' if it cannot be.
     *
     * Bookly's phone field saves international numbers (+40712345678) unless its
     * "Phone field default country" setting is Disabled; then it keeps what the
     * customer typed. A number without a country code is skipped: guessing one
     * could text a stranger in another country.
     *
     * @param string $phone Number as Bookly saved it.
     * @return string E.164 number, or ''.
     */
    private static function recipient($phone) {
        $phone = is_string($phone) ? trim($phone) : '';
        // "+49 (0) 170 1234567": the (0) is the trunk prefix written for local callers.
        $phone = (string) preg_replace('/\(\s*0\s*\)/', '', $phone);
        $phone = (string) preg_replace('/[\s.\-\/()]+/', '', $phone);
        if (strpos($phone, '00') === 0) {
            $phone = '+' . substr($phone, 2);
        }
        if (!preg_match('/^\+\d+$/', $phone)) {
            return '';
        }

        return smstunnel_satellite_validate_recipient($phone);
    }

    /**
     * Time zone for the date and time in a reminder.
     *
     * Bookly records the customer's time zone on a booking made while its "Display
     * available time slots in client's time zone" setting is on, and then shows the
     * customer that time in its own messages. Otherwise it is the site's time zone.
     *
     * @param object $row Customer booking.
     * @return DateTimeZone
     */
    private static function customer_time_zone($row) {
        if (!empty($row->time_zone)) {
            try {
                return new DateTimeZone($row->time_zone);
            } catch (Exception $e) {
                // Not a zone name; try the offset.
            }
        }

        if (isset($row->time_zone_offset) && $row->time_zone_offset !== null && $row->time_zone_offset !== '') {
            // Bookly keeps the browser's getTimezoneOffset(): minutes behind UTC, so UTC+2 is -120.
            $minutes = -(int) $row->time_zone_offset;
            return new DateTimeZone(sprintf('%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv(abs($minutes), 60), abs($minutes) % 60));
        }

        return wp_timezone();
    }

    /**
     * Text as it should read in an SMS (or in the message box, before escaping):
     * WordPress keeps the site name with HTML entities (&#039; &amp;), and its
     * text sanitizing turns a "<" in the message, and what follows it, into entities.
     *
     * @param mixed $value Value.
     * @return string Plain text.
     */
    private static function plain($value) {
        return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function render($template, $data) {
        $replacements = array(
            '{customer_name}' => isset($data['customer_name']) ? self::plain($data['customer_name']) : '',
            '{service}'       => isset($data['service']) ? self::plain($data['service']) : '',
            '{date}'          => isset($data['date']) ? $data['date'] : '',
            '{time}'          => isset($data['time']) ? $data['time'] : '',
            '{staff}'         => isset($data['staff']) ? self::plain($data['staff']) : '',
            '{price}'         => isset($data['price']) ? $data['price'] : '',
            '{site_name}'     => self::plain(get_bloginfo('name')),
        );

        return trim(str_replace(array_keys($replacements), array_values($replacements), self::plain($template)));
    }

    // ─────────────────────────── Admin page ───────────────────────────

    public function add_menu_page() {
        add_submenu_page(
            'smstunnel',
            __('SMS for Bookly', 'smstunnel-notifications-for-bookly'),
            __('SMS for Bookly', 'smstunnel-notifications-for-bookly'),
            'manage_options',
            'smstunnel-bookly',
            array($this, 'render_page')
        );
    }

    public function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'smstunnel-notifications-for-bookly'));
        }

        $s = self::get_settings();
        $next = wp_next_scheduled(SMSTUNNEL_BOOKLY_CRON);
        $o = SMSTUNNEL_BOOKLY_OPTION;
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('SMSTunnel Notifications for Bookly', 'smstunnel-notifications-for-bookly'); ?></h1>

            <?php echo wp_kses_post(self::app_note()); ?>

            <?php if ('disabled' === get_option('bookly_cst_phone_default_country')) : ?>
                <div class="notice notice-warning inline"><p><?php esc_html_e('Bookly\'s phone field is set to Disabled, so phone numbers are saved as customers type them. Only numbers with a country code, such as +40712345678, get a reminder.', 'smstunnel-notifications-for-bookly'); ?></p></div>
            <?php endif; ?>

            <p><?php esc_html_e('Available placeholders:', 'smstunnel-notifications-for-bookly'); ?>
                <code>{customer_name}</code> <code>{service}</code> <code>{date}</code>
                <code>{time}</code> <code>{staff}</code> <code>{price}</code> <code>{site_name}</code>
            </p>

            <form method="post" action="options.php">
                <?php settings_fields('smstunnel_bookly_group'); ?>

                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e('Enable reminders', 'smstunnel-notifications-for-bookly'); ?></th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr($o); ?>[reminder_enabled]" value="yes" <?php checked($s['reminder_enabled'], 'yes'); ?>>
                            <?php esc_html_e('Send an SMS reminder before each appointment', 'smstunnel-notifications-for-bookly'); ?></label>
                            <?php if ($next): ?>
                                <p class="description"><?php
                                    /* translators: %s: next scheduled check time */
                                    printf(esc_html__('Next check: %s', 'smstunnel-notifications-for-bookly'), esc_html(get_date_from_gmt(gmdate('Y-m-d H:i:s', $next), 'Y-m-d H:i')));
                                ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Hours before', 'smstunnel-notifications-for-bookly'); ?></th>
                        <td><input type="number" min="1" max="168" name="<?php echo esc_attr($o); ?>[reminder_hours]" value="<?php echo esc_attr($s['reminder_hours']); ?>" class="small-text">
                            <p class="description"><?php esc_html_e('Between 1 and 168 hours (7 days).', 'smstunnel-notifications-for-bookly'); ?></p></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Message', 'smstunnel-notifications-for-bookly'); ?></th>
                        <td><textarea name="<?php echo esc_attr($o); ?>[reminder_template]" rows="3" class="large-text"><?php echo esc_textarea(self::plain($s['reminder_template'])); ?></textarea></td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    // ─────────────────────────── Activation ───────────────────────────

    public static function activate() {
        // plugins_loaded has already run when a plugin is activated, so the
        // instance (and its 15-minute schedule) must be set up here, or
        // wp_schedule_event() rejects the unknown interval.
        self::get_instance();
        self::reschedule_cron();
    }

    public static function deactivate() {
        wp_clear_scheduled_hook(SMSTUNNEL_BOOKLY_CRON);
    }
}

register_activation_hook(__FILE__, array('SMSTunnel_Notifications_For_Bookly', 'activate'));
register_deactivation_hook(__FILE__, array('SMSTunnel_Notifications_For_Bookly', 'deactivate'));

add_action('plugins_loaded', array('SMSTunnel_Notifications_For_Bookly', 'get_instance'));
