<?php
/**
 * Plugin Name: SMSTunnel Notifications for Ultimate Member
 * Plugin URI: https://smstunnel.io/wordpress/
 * Description: Text Ultimate Member members when their account is approved, waiting for review, rejected, deactivated or deleted, and yourself when someone signs up, through your own phone via SMSTunnel. Optional end-to-end encryption.
 * Version: 1.0.0
 * Author: SMSTunnel.io
 * Author URI: https://smstunnel.io
 * Text Domain: smstunnel-notifications-for-ultimate-member
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: ultimate-member, smstunnel
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SMSTUNNEL_UM_VERSION', '1.0.0');
define('SMSTUNNEL_UM_OPTION', 'smstunnel_um_settings');

/** The last texts, sent or not, shown on the settings screen. Never the words of a text. */
define('SMSTUNNEL_UM_LOG_OPTION', 'smstunnel_um_last_texts');

/** Members texted in the last 24 hours after something a visitor did (a sign-up, an e-mail confirmation). */
define('SMSTUNNEL_UM_RECENT_OPTION', 'smstunnel_um_recent');

/** Per member: how many texts of each kind were handed to SMSTunnel, which makes each text's request key. */
define('SMSTUNNEL_UM_LEDGER_META', 'smstunnel_um_texts');

/** Entries kept in the list of last texts. */
define('SMSTUNNEL_UM_LOG_SIZE', 30);

/** One request that changes more members than this (an action on several users selected at once, an import) texts none of them. */
define('SMSTUNNEL_UM_MAX_MEMBERS', 10);

/** Members texted per hour after something a visitor did. */
define('SMSTUNNEL_UM_VISITOR_MEMBERS_PER_HOUR', 20);

/** Owner numbers. */
define('SMSTUNNEL_UM_MAX_OWNER_NUMBERS', 3);

/** Longest text handed to SMSTunnel, in characters. */
define('SMSTUNNEL_UM_MAX_LENGTH', 1600);

/**
 * Shared recipient validation.
 *
 * Sign-up forms take public input, so a number is never trusted as-is:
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

class SMSTunnel_Notifications_For_Ultimate_Member {

    private static $instance = null;

    /** Texts waiting for the end of the request: "user ID:event" => details. */
    private $queue = array();

    /** Status each member had before Ultimate Member last changed it in this request: user ID => status. */
    private $old_status = array();

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', array($this, 'add_menu_page'), 15);
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_notices', array($this, 'dependency_notice'));
        add_filter('plugin_row_meta', array($this, 'add_play_badge_to_plugin_row'), 10, 2);
        add_action('admin_post_smstunnel_um_clear_log', array($this, 'clear_log'));

        // Ultimate Member 2.14.3, includes/common/class-users.php, set_status(): fires once the new
        // account_status is saved. Only the old status is noted here (see on_approved()).
        add_action('um_after_user_status_is_changed', array($this, 'note_old_status'), 10, 3);

        // Ultimate Member 2.14.3, includes/common/class-users.php: each fires at the end of approve(),
        // reactivate(), set_as_pending(), reject() and deactivate(), after the status is saved and the
        // e-mail is queued, and only when the status really changed.
        add_action('um_after_user_is_approved', array($this, 'on_approved'), 10, 1);
        add_action('um_after_user_is_reactivated', array($this, 'on_approved'), 10, 1);
        add_action('um_after_user_is_set_as_pending', array($this, 'on_pending'), 10, 1);
        add_action('um_after_user_is_rejected', array($this, 'on_rejected'), 10, 1);
        add_action('um_after_user_is_inactive', array($this, 'on_inactive'), 10, 1);

        // Ultimate Member 2.14.3, includes/core/class-user.php, delete_user_handler() on WordPress's
        // delete_user (wpmu_delete_user on multisite): the member still exists here, so the number and
        // name are read now; the text waits until the end of the request, once the account is gone.
        add_action('um_delete_user', array($this, 'on_deleted'), 10, 1);

        // Ultimate Member 2.14.3, includes/core/um-actions-register.php, um_check_user_status(): fires
        // after a sign-up, with the status Ultimate Member's own callback (priority 10) has just saved.
        add_action('um_post_registration_approved_hook', array($this, 'on_registered_approved'), 20, 3);
        add_action('um_post_registration_checkmail_hook', array($this, 'on_registered_approved'), 20, 3);
        add_action('um_post_registration_pending_hook', array($this, 'on_registered_pending'), 20, 3);

        add_action('shutdown', array($this, 'send_queued'));
    }

    // ─────────────────────────── Settings ───────────────────────────

    /** Texts to the member, in the order of the settings screen. */
    private static function member_events() {
        return array('approved', 'pending', 'rejected', 'inactive', 'deleted');
    }

    /** Texts to the site owner. */
    private static function owner_events() {
        return array('new_member', 'review');
    }

    public static function default_settings() {
        return array(
            'phone_field'     => 'mobile_number',
            'approved_on'     => 'no',
            'approved_text'   => __('Hi {display_name}, your {site_name} account is approved. Log in: {login_url}', 'smstunnel-notifications-for-ultimate-member'),
            'pending_on'      => 'no',
            'pending_text'    => __('Hi {display_name}, thanks for signing up with {site_name}. Your account is waiting for review.', 'smstunnel-notifications-for-ultimate-member'),
            'rejected_on'     => 'no',
            'rejected_text'   => __('Hi {display_name}, your membership request at {site_name} was not accepted.', 'smstunnel-notifications-for-ultimate-member'),
            'inactive_on'     => 'no',
            'inactive_text'   => __('Hi {display_name}, your {site_name} account has been deactivated.', 'smstunnel-notifications-for-ultimate-member'),
            'deleted_on'      => 'no',
            'deleted_text'    => __('Hi {display_name}, your {site_name} account has been deleted.', 'smstunnel-notifications-for-ultimate-member'),
            'owner_numbers'   => '',
            'new_member_on'   => 'no',
            'new_member_text' => __('New member on {site_name}: {display_name} ({username}).', 'smstunnel-notifications-for-ultimate-member'),
            'review_on'       => 'no',
            'review_text'     => __('{display_name} ({username}) signed up on {site_name} and is waiting for your review: {review_url}', 'smstunnel-notifications-for-ultimate-member'),
        );
    }

    public static function get_settings() {
        $saved = get_option(SMSTUNNEL_UM_OPTION, array());
        return wp_parse_args(is_array($saved) ? $saved : array(), self::default_settings());
    }

    public function register_settings() {
        register_setting(
            'smstunnel_um_group',
            SMSTUNNEL_UM_OPTION,
            array('sanitize_callback' => array($this, 'sanitize_settings'))
        );
    }

    public function sanitize_settings($input) {
        $out = self::default_settings();
        if (!is_array($input)) {
            return $out;
        }

        foreach (array_merge(self::member_events(), self::owner_events()) as $event) {
            $out[$event . '_on'] = (isset($input[$event . '_on']) && $input[$event . '_on'] === 'yes') ? 'yes' : 'no';

            if (isset($input[$event . '_text']) && is_string($input[$event . '_text'])) {
                $text = sanitize_textarea_field($input[$event . '_text']);
                // An empty message would send nothing at all; keep the default one instead.
                if (trim($text) !== '') {
                    $out[$event . '_text'] = $text;
                }
            }
        }

        // The field holding the member's number: one from the list, or a key typed in.
        $field = isset($input['phone_field']) && is_string($input['phone_field']) ? $input['phone_field'] : '';
        if ('__other' === $field) {
            $field = isset($input['phone_field_other']) && is_string($input['phone_field_other']) ? trim($input['phone_field_other']) : '';
        }
        if (self::valid_field_key($field)) {
            $out['phone_field'] = $field;
        } else {
            $previous = self::get_settings();
            $out['phone_field'] = $previous['phone_field'];
            self::settings_error('phone_field', __('The field key can only have letters, digits, "_" and "-". The previous field is kept.', 'smstunnel-notifications-for-ultimate-member'));
        }

        // Your numbers: kept as typed, so they can be corrected, but each one that cannot be
        // texted is pointed out now instead of failing silently later.
        $lines = isset($input['owner_numbers']) && is_string($input['owner_numbers']) ? self::split_numbers(sanitize_textarea_field($input['owner_numbers'])) : array();
        if (count($lines) > SMSTUNNEL_UM_MAX_OWNER_NUMBERS) {
            $lines = array_slice($lines, 0, SMSTUNNEL_UM_MAX_OWNER_NUMBERS);
            /* translators: %d: how many numbers are kept */
            self::settings_error('owner_numbers_count', sprintf(__('Up to %d numbers are kept; the others were left out.', 'smstunnel-notifications-for-ultimate-member'), SMSTUNNEL_UM_MAX_OWNER_NUMBERS));
        }
        foreach ($lines as $i => $line) {
            list($number) = self::recipient($line);
            if ($number === '') {
                /* translators: %s: a number as typed */
                self::settings_error('owner_number_' . $i, sprintf(__('%s cannot be texted. Write it with the country code, for example +40712345678. It gets no texts until it is corrected.', 'smstunnel-notifications-for-ultimate-member'), $line));
            }
        }
        $out['owner_numbers'] = implode("\n", $lines);

        return $out;
    }

    /**
     * Shows a message after saving, once: WordPress runs this sanitizing twice when the option is
     * first created.
     *
     * @param string $code    Message code.
     * @param string $message Message.
     */
    private static function settings_error($code, $message) {
        foreach (get_settings_errors(SMSTUNNEL_UM_OPTION) as $error) {
            if (isset($error['code']) && $error['code'] === $code) {
                return;
            }
        }
        add_settings_error(SMSTUNNEL_UM_OPTION, $code, $message);
    }

    /**
     * Whether a user meta key is acceptable as the phone field.
     *
     * @param string $key Key.
     * @return bool
     */
    private static function valid_field_key($key) {
        return is_string($key) && preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $key) === 1;
    }

    /**
     * The owner's numbers as typed, one per line (commas and semicolons also separate them).
     *
     * @param string $value Setting.
     * @return string[]
     */
    private static function split_numbers($value) {
        $lines = preg_split('/[\r\n,;]+/', (string) $value);
        $lines = array_map('trim', is_array($lines) ? $lines : array());
        return array_values(array_filter($lines, 'strlen'));
    }

    // ─────────────────────────── Dependencies ───────────────────────────

    private function um_active() {
        return function_exists('UM');
    }

    private static function core_active() {
        return function_exists('smstunnel_send_sms');
    }

    /** Whether the SMSTunnel plugin is linked to an account (it keeps an API key once the phone is linked). */
    private static function core_linked() {
        return self::core_active() && '' !== trim((string) get_option('smstunnel_api_key', ''));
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
        $own_screen = strpos($screen->id, 'smstunnel-ultimate-member') !== false;
        if (!$own_screen && 'plugins' !== $screen->id) {
            return;
        }

        if (!self::core_active()) {
            echo '<div class="notice notice-error"><p>';
            echo wp_kses_post(__('<strong>SMSTunnel Notifications for Ultimate Member</strong> requires the <strong>SMSTunnel</strong> plugin to be installed and active.', 'smstunnel-notifications-for-ultimate-member'));
            echo '</p>';
            echo wp_kses_post(self::app_note());
            echo '</div>';
        }

        if (!$this->um_active()) {
            echo '<div class="notice notice-warning"><p>';
            echo wp_kses_post(__('<strong>SMSTunnel Notifications for Ultimate Member</strong> requires the <strong>Ultimate Member</strong> plugin to be installed and active. Texts are paused until it is.', 'smstunnel-notifications-for-ultimate-member'));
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
            . ' alt="' . esc_attr__('Get it on Google Play', 'smstunnel-notifications-for-ultimate-member') . '"'
            . ' width="' . (int) round($height * 646 / 250) . '" height="' . $height . '">'
            . '</a>';
    }

    /**
     * Short note about the phone app, followed by the badge.
     *
     * @return string Escaped HTML.
     */
    private static function app_note() {
        return '<p>' . esc_html__('You also need the SMSTunnel app on your phone.', 'smstunnel-notifications-for-ultimate-member') . ' ' . self::play_badge() . '</p>';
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

    // ─────────────────────────── Ultimate Member events ───────────────────────────

    /**
     * um_after_user_status_is_changed (Ultimate Member 2.8.7 and later pass the old status).
     *
     * @param string $status     New status.
     * @param int    $user_id    Member.
     * @param string $old_status Status before.
     */
    public function note_old_status($status, $user_id = 0, $old_status = null) {
        if ($user_id) {
            $this->old_status[(int) $user_id] = null === $old_status ? null : (string) $old_status;
        }
    }

    /**
     * um_after_user_is_approved, um_after_user_is_reactivated: the account is active.
     *
     * Ultimate Member e-mails the member here (its Welcome e-mail, or Account Approved after a
     * review), except when it gives a status to accounts that had none (its hourly
     * um_set_default_account_status check, which approves them without an e-mail). Those
     * accounts get no text either: they are existing users, not a change the member asked for.
     *
     * @param int $user_id Member.
     */
    public function on_approved($user_id) {
        $user_id = (int) $user_id;
        if (doing_action('um_set_default_account_status')) {
            return;
        }
        $old = array_key_exists($user_id, $this->old_status) ? $this->old_status[$user_id] : null;
        // An account without a status approved outside a sign-up and not by an administrator:
        // the same quiet fix, run some other way.
        if ('' === $old && !doing_action('um_user_register') && !current_user_can('edit_users')) {
            return;
        }
        $this->queue_member($user_id, 'approved');
    }

    /** um_after_user_is_set_as_pending: waiting for an administrator's review (at sign-up or later). */
    public function on_pending($user_id) {
        $this->queue_member((int) $user_id, 'pending');
    }

    /** um_after_user_is_rejected: Ultimate Member rejects only accounts that were waiting for review. */
    public function on_rejected($user_id) {
        $this->queue_member((int) $user_id, 'rejected');
    }

    /** um_after_user_is_inactive: the account is deactivated. */
    public function on_inactive($user_id) {
        $this->queue_member((int) $user_id, 'inactive');
    }

    /**
     * um_delete_user: the account is about to be deleted.
     *
     * Only an account that was active (approved, or deactivated) gets the text: someone whose sign-up
     * was never approved was not a member. Ultimate Member's own delete action (the member's Account
     * page, the profile's admin menu) does not e-mail such accounts either, and its
     * send_mail_on_delete flag is followed the same way.
     *
     * @param int $user_id Member.
     */
    public function on_deleted($user_id) {
        $user_id = (int) $user_id;
        $settings = self::get_settings();
        if ($settings['deleted_on'] !== 'yes' || !$user_id) {
            return;
        }

        $user = get_userdata($user_id);
        if (!$user) {
            return;
        }

        $status = (string) get_user_meta($user_id, 'account_status', true);
        $um_mails = true;
        if ($this->um_active() && is_object(UM()->user()) && property_exists(UM()->user(), 'send_mail_on_delete')) {
            $um_mails = (bool) UM()->user()->send_mail_on_delete;
        }

        $this->queue[$user_id . ':deleted'] = array(
            'user_id'  => $user_id,
            'event'    => 'deleted',
            'visitor'  => self::by_visitor(),
            // The account will be gone when the text is sent.
            'snapshot' => array(
                'phone'        => self::member_phone($user_id, $settings['phone_field']),
                'display_name' => $user->display_name,
                'first_name'   => (string) get_user_meta($user_id, 'first_name', true),
                'username'     => $user->user_login,
                'registered'   => (int) strtotime((string) $user->user_registered),
            ),
            'skip'     => (in_array($status, array('approved', 'inactive'), true) && $um_mails) ? '' : 'not_active',
        );
    }

    /**
     * um_post_registration_approved_hook / _checkmail_hook: someone signed up. Ultimate Member sends
     * its New User Notification for these, and only for sign-ups made on the site, not for users an
     * administrator adds in wp-admin; the text to you follows the same rule.
     *
     * @param int        $user_id   Member.
     * @param array      $args      Submitted data.
     * @param array|null $form_data Ultimate Member form (null when added in wp-admin).
     */
    public function on_registered_approved($user_id, $args = array(), $form_data = null) {
        $this->queue_owner((int) $user_id, 'new_member', $form_data);
    }

    /** um_post_registration_pending_hook: someone signed up and waits for review (Account Needs Review Notification). */
    public function on_registered_pending($user_id, $args = array(), $form_data = null) {
        $this->queue_owner((int) $user_id, 'review', $form_data);
    }

    private function queue_member($user_id, $event) {
        $settings = self::get_settings();
        if (!$user_id || $settings[$event . '_on'] !== 'yes') {
            return;
        }
        // One text per member and event in a request, whatever Ultimate Member fires.
        if (!isset($this->queue[$user_id . ':' . $event])) {
            $this->queue[$user_id . ':' . $event] = array('user_id' => $user_id, 'event' => $event, 'visitor' => self::by_visitor());
        }
    }

    private function queue_owner($user_id, $event, $form_data) {
        $settings = self::get_settings();
        if (!$user_id || $settings[$event . '_on'] !== 'yes' || is_admin() || null === $form_data) {
            return;
        }
        if (!isset($this->queue[$user_id . ':' . $event])) {
            $this->queue[$user_id . ':' . $event] = array('user_id' => $user_id, 'event' => $event, 'visitor' => self::by_visitor(), 'owner' => true);
        }
    }

    /**
     * Whether a visitor's action (a sign-up, an e-mail confirmation, a member deleting their own
     * account) caused the text, rather than an administrator.
     *
     * @return bool
     */
    private static function by_visitor() {
        return !current_user_can('edit_users');
    }

    // ─────────────────────────── Sending ───────────────────────────

    /**
     * Sends the texts noted during the request, once it is over and every change is saved.
     *
     * Each text is tried once: a text that fails is listed with the reason and not tried again.
     */
    public function send_queued() {
        if (empty($this->queue)) {
            return;
        }
        $queue = $this->queue;
        $this->queue = array();

        // A request that changes many members (an action on several selected users, an import) texts none of them:
        // the texts are about one member's own account, never a message to many members at once.
        $members = array();
        foreach ($queue as $item) {
            if (empty($item['owner'])) {
                $members[$item['user_id']] = true;
            }
        }
        if (count($members) > SMSTUNNEL_UM_MAX_MEMBERS) {
            self::log(array('e' => 'many', 'u' => 0, 'r' => 'too_many', 'x' => (string) count($members)));
            foreach ($queue as $key => $item) {
                if (empty($item['owner'])) {
                    unset($queue[$key]);
                }
            }
        }

        $settings = self::get_settings();
        foreach ($queue as $item) {
            if (!empty($item['owner'])) {
                $this->send_to_owner($item, $settings);
            } else {
                $this->send_to_member($item, $settings);
            }
        }
    }

    private function send_to_member($item, $settings) {
        $user_id = (int) $item['user_id'];
        $event = $item['event'];
        $entry = array('e' => $event, 'u' => $user_id, 'to' => 'member');

        if (!empty($item['skip'])) {
            self::log($entry + array('r' => $item['skip']));
            return;
        }

        // The state the text speaks of must still be the saved one at the end of the request.
        if ('deleted' === $event) {
            clean_user_cache($user_id);
            if (false !== get_userdata($user_id)) {
                self::log($entry + array('r' => 'changed'));
                return;
            }
            $data = $item['snapshot'];
        } else {
            $expected = array('approved' => 'approved', 'pending' => 'awaiting_admin_review', 'rejected' => 'rejected', 'inactive' => 'inactive');
            $user = get_userdata($user_id);
            if (!$user || (string) get_user_meta($user_id, 'account_status', true) !== $expected[$event]) {
                self::log($entry + array('r' => 'changed'));
                return;
            }
            $data = array(
                'phone'        => self::member_phone($user_id, $settings['phone_field']),
                'display_name' => $user->display_name,
                'first_name'   => (string) get_user_meta($user_id, 'first_name', true),
                'username'     => $user->user_login,
                'registered'   => (int) strtotime((string) $user->user_registered),
            );
        }

        if (!self::core_active()) {
            self::log($entry + array('r' => 'no_core'));
            return;
        }
        if (!self::core_linked()) {
            self::log($entry + array('r' => 'not_linked'));
            return;
        }

        list($number, $why) = self::recipient($data['phone']);
        if ($number === '') {
            self::log($entry + array('r' => $why, 'x' => $settings['phone_field']));
            return;
        }
        $entry['n'] = self::mask($number);

        if (!empty($item['visitor'])) {
            $limit = self::visitor_limit($user_id, $number);
            if ($limit !== '') {
                self::log($entry + array('r' => $limit));
                return;
            }
        }

        $message = self::render($settings[$event . '_text'], self::member_placeholders($data));
        if ($message === '') {
            self::log($entry + array('r' => 'empty'));
            return;
        }

        if ('deleted' === $event) {
            // The account is gone, and it can only be deleted once.
            $key = self::key($event, $user_id, (string) $data['registered']);
        } else {
            // A second text of the same kind for this member (approved again after a deactivation)
            // gets a new key; the same text sent twice at once by two requests gets the same one.
            $ledger = get_user_meta($user_id, SMSTUNNEL_UM_LEDGER_META, true);
            $ledger = is_array($ledger) ? $ledger : array();
            $count = isset($ledger[$event]) ? (int) $ledger[$event] : 0;
            $key = self::key($event, $user_id, (string) $count);
            $ledger[$event] = $count + 1;
            update_user_meta($user_id, SMSTUNNEL_UM_LEDGER_META, $ledger);
        }

        if (!empty($item['visitor'])) {
            self::note_visitor_text($user_id, $number);
        }

        self::log($entry + self::send($number, $message, $event, $key));
    }

    private function send_to_owner($item, $settings) {
        $user_id = (int) $item['user_id'];
        $event = $item['event'];
        $entry = array('e' => $event, 'u' => $user_id, 'to' => 'owner');

        $user = get_userdata($user_id);
        if (!$user) {
            self::log($entry + array('r' => 'changed'));
            return;
        }

        // A sign-up is announced once, whatever Ultimate Member fires later for it.
        $ledger = get_user_meta($user_id, SMSTUNNEL_UM_LEDGER_META, true);
        $ledger = is_array($ledger) ? $ledger : array();
        if (!empty($ledger[$event])) {
            return;
        }

        if (!self::core_active()) {
            self::log($entry + array('r' => 'no_core'));
            return;
        }
        if (!self::core_linked()) {
            self::log($entry + array('r' => 'not_linked'));
            return;
        }

        $numbers = array();
        foreach (self::split_numbers($settings['owner_numbers']) as $line) {
            list($number) = self::recipient($line);
            if ($number !== '' && !in_array($number, $numbers, true)) {
                $numbers[] = $number;
            }
        }
        if (!$numbers) {
            self::log($entry + array('r' => 'no_owner_number'));
            return;
        }

        if (!empty($item['visitor'])) {
            $limit = self::visitor_limit($user_id, '');
            if ($limit !== '') {
                self::log($entry + array('r' => $limit));
                return;
            }
        }

        $message = self::render($settings[$event . '_text'], self::owner_placeholders($user));
        if ($message === '') {
            self::log($entry + array('r' => 'empty'));
            return;
        }

        $ledger[$event] = 1;
        update_user_meta($user_id, SMSTUNNEL_UM_LEDGER_META, $ledger);
        if (!empty($item['visitor'])) {
            self::note_visitor_text($user_id, '');
        }

        foreach (array_slice($numbers, 0, SMSTUNNEL_UM_MAX_OWNER_NUMBERS) as $number) {
            $key = self::key($event, $user_id, substr(md5($number), 0, 8));
            self::log($entry + array('n' => self::mask($number)) + self::send($number, $message, $event, $key));
        }
    }

    /**
     * Hands one text to the SMSTunnel plugin.
     *
     * @return array Log fields: 'r' (sent or failed) and, when it failed, 'x' (the reason SMSTunnel gave).
     */
    private static function send($number, $message, $event, $key) {
        $result = smstunnel_send_sms($number, $message, array(
            'source'          => 'ultimate-member-' . $event,
            'idempotency_key' => $key,
        ));
        // smstunnel_send_sms() answers an array with 'success' (a failed send is not a WP_Error).
        if (is_array($result) && !empty($result['success'])) {
            return array('r' => 'sent');
        }
        $error = (is_array($result) && isset($result['error']) && is_string($result['error'])) ? $result['error'] : '';
        return array('r' => 'failed', 'x' => mb_substr(sanitize_text_field($error), 0, 160));
    }

    /**
     * A key the SMSTunnel service uses to send a text only once, even if the request is repeated.
     *
     * @param string $event   Event.
     * @param int    $user_id Member.
     * @param string $part    What tells this text apart from the member's other texts of the same kind.
     * @return string
     */
    private static function key($event, $user_id, $part) {
        return 'um-' . str_replace('_', '-', $event) . '-' . substr(md5(home_url()), 0, 10) . '-' . (int) $user_id . '-' . $part;
    }

    /**
     * Limits on texts a visitor's action causes, so a sign-up form cannot be used to text strangers
     * in numbers: a number gets texts for one member a day, and at most
     * SMSTUNNEL_UM_VISITOR_MEMBERS_PER_HOUR members are texted per hour.
     *
     * @param int    $user_id Member.
     * @param string $number  Member's number ('' for a text to you).
     * @return string '' when the text may go, else the reason it may not.
     */
    private static function visitor_limit($user_id, $number) {
        $recent = self::recent();
        $hash = $number === '' ? '' : self::number_hash($number);
        $members = array();
        foreach ($recent as $row) {
            if ($hash !== '' && $row['h'] === $hash && (int) $row['u'] !== $user_id) {
                return 'number_used';
            }
            if ($row['t'] > time() - HOUR_IN_SECONDS) {
                $members[(int) $row['u']] = true;
            }
        }
        if (!isset($members[$user_id]) && count($members) >= SMSTUNNEL_UM_VISITOR_MEMBERS_PER_HOUR) {
            return 'hourly_limit';
        }
        return '';
    }

    private static function note_visitor_text($user_id, $number) {
        $recent = self::recent();
        $recent[] = array('u' => (int) $user_id, 'h' => $number === '' ? '' : self::number_hash($number), 't' => time());
        update_option(SMSTUNNEL_UM_RECENT_OPTION, array_slice($recent, -500), false);
    }

    /** The last 24 hours of texts caused by visitors, read from the database. */
    private static function recent() {
        wp_cache_delete(SMSTUNNEL_UM_RECENT_OPTION, 'options');
        $recent = get_option(SMSTUNNEL_UM_RECENT_OPTION, array());
        $out = array();
        foreach (is_array($recent) ? $recent : array() as $row) {
            if (is_array($row) && isset($row['u'], $row['h'], $row['t']) && $row['t'] > time() - DAY_IN_SECONDS) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /** Numbers are kept only as a keyed hash, enough to recognise the same number again. */
    private static function number_hash($number) {
        return substr(hash_hmac('sha256', $number, wp_salt('auth')), 0, 20);
    }

    /** "+40712345678" as "+4071…678", for the list of last texts. */
    private static function mask($number) {
        return strlen($number) > 8 ? substr($number, 0, 5) . "\u{2026}" . substr($number, -3) : $number;
    }

    // ─────────────────────────── Numbers and words ───────────────────────────

    /**
     * The member's number as Ultimate Member saved it, from the field chosen in the settings.
     *
     * @param int    $user_id Member.
     * @param string $field   User meta key.
     * @return string
     */
    private static function member_phone($user_id, $field) {
        $value = get_user_meta($user_id, $field, true);
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * The number to text, or why there is none.
     *
     * Ultimate Member keeps a phone field as the member typed it. A number says its country only
     * with "+" or "00" in front; one written the national way ("0712 345 678", "202 555 0143") is
     * skipped rather than guessed, since a guess can text a stranger in another country. SMSTunnel
     * 1.0.23 and later decide the same way (smstunnel_sanitize_recipient()); checking here too keeps
     * an older SMSTunnel from adding a "+" to such a number. The rest (a valid number, not
     * premium-rate) is up to SMSTunnel.
     *
     * @param string $phone Number as typed.
     * @return array E.164 number or '', and the reason when it is ''.
     */
    private static function recipient($phone) {
        $phone = is_scalar($phone) ? trim((string) $phone) : '';
        if ($phone === '') {
            return array('', 'no_number');
        }
        $digits = (string) preg_replace('/[^0-9]/', '', $phone);
        if (preg_match('/^[^0-9]*\+/', $phone) !== 1 && strpos($digits, '00') !== 0) {
            return array('', 'no_country_code');
        }
        $number = smstunnel_satellite_validate_recipient($phone);
        if (!is_string($number) || $number === '') {
            return array('', 'not_textable');
        }
        return array($number, '');
    }

    /**
     * Text as it should read in an SMS (or in the message box, before escaping): WordPress keeps
     * names and the site name with HTML entities (&#039; &amp;), and its text sanitizing turns a
     * "<" in the message, and what follows it, into entities.
     *
     * @param mixed $value Value.
     * @return string Plain text.
     */
    private static function plain($value) {
        return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function site_name() {
        // Ultimate Member's e-mails use its own "Site name" setting, which starts as the site title.
        $name = function_exists('UM') ? UM()->options()->get('site_name') : '';
        return self::plain(is_string($name) && trim($name) !== '' ? $name : get_bloginfo('name'));
    }

    /**
     * The URL of one of Ultimate Member's pages, or $fallback when it has none.
     *
     * @param string $page     Ultimate Member page.
     * @param string $fallback URL.
     * @return string
     */
    private static function um_page($page, $fallback) {
        $url = function_exists('um_get_core_page') ? um_get_core_page($page) : '';
        return is_string($url) && $url !== '' ? $url : $fallback;
    }

    /** Placeholders of a text to a member; the URLs are worked out only if the message uses them. */
    private static function member_placeholders($data) {
        return array(
            '{display_name}' => self::plain($data['display_name']),
            '{first_name}'   => self::plain($data['first_name']),
            '{username}'     => self::plain($data['username']),
            '{site_name}'    => function () {
                return self::site_name();
            },
            '{login_url}'    => function () {
                return self::um_page('login', wp_login_url());
            },
            '{account_url}'  => function () {
                return self::um_page('account', home_url('/'));
            },
        );
    }

    /** Placeholders of a text to you. */
    private static function owner_placeholders($user) {
        $user_id = (int) $user->ID;
        return array(
            '{display_name}' => self::plain($user->display_name),
            '{username}'     => self::plain($user->user_login),
            '{email}'        => (string) $user->user_email,
            '{site_name}'    => function () {
                return self::site_name();
            },
            '{profile_url}'  => function () use ($user_id) {
                return function_exists('um_user_profile_url') ? (string) um_user_profile_url($user_id) : admin_url('user-edit.php?user_id=' . $user_id);
            },
            '{review_url}'   => function () {
                return admin_url('users.php?um_user_status=awaiting_admin_review');
            },
        );
    }

    /**
     * Fills in the placeholders, in one pass, so a name that contains a placeholder stays as typed.
     *
     * @param string $template     Message setting.
     * @param array  $placeholders Placeholder => value, or a Closure for a value worked out only when used.
     * @return string At most SMSTUNNEL_UM_MAX_LENGTH characters, or '' when nothing is left.
     */
    private static function render($template, $placeholders) {
        $text = preg_replace_callback(
            '/\{[a-z_]+\}/',
            function ($match) use ($placeholders) {
                if (!array_key_exists($match[0], $placeholders)) {
                    return $match[0];
                }
                $value = $placeholders[$match[0]];
                // Only this class's own closures are run; a name is never treated as a function.
                return $value instanceof Closure ? (string) $value() : (string) $value;
            },
            self::plain($template)
        );
        return trim(mb_substr(trim((string) $text), 0, SMSTUNNEL_UM_MAX_LENGTH));
    }

    // ─────────────────────────── List of last texts ───────────────────────────

    /**
     * Adds an entry to the list of last texts: when, what, which member, the number shortened, and
     * the outcome. The words of a text are never kept.
     *
     * @param array $entry e (event), u (member), to (member or owner), n (number shortened), r (result), x (detail).
     */
    private static function log($entry) {
        wp_cache_delete(SMSTUNNEL_UM_LOG_OPTION, 'options');
        $log = get_option(SMSTUNNEL_UM_LOG_OPTION, array());
        $log = is_array($log) ? $log : array();
        array_unshift($log, $entry + array('t' => time()));
        update_option(SMSTUNNEL_UM_LOG_OPTION, array_slice($log, 0, SMSTUNNEL_UM_LOG_SIZE), false);
    }

    public function clear_log() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'smstunnel-notifications-for-ultimate-member'));
        }
        check_admin_referer('smstunnel_um_clear_log');
        delete_option(SMSTUNNEL_UM_LOG_OPTION);
        wp_safe_redirect(admin_url('admin.php?page=smstunnel-ultimate-member'));
        exit;
    }

    private static function event_label($event) {
        $labels = array(
            'approved'   => __('Account approved', 'smstunnel-notifications-for-ultimate-member'),
            'pending'    => __('Waiting for review', 'smstunnel-notifications-for-ultimate-member'),
            'rejected'   => __('Rejected', 'smstunnel-notifications-for-ultimate-member'),
            'inactive'   => __('Deactivated', 'smstunnel-notifications-for-ultimate-member'),
            'deleted'    => __('Deleted', 'smstunnel-notifications-for-ultimate-member'),
            'new_member' => __('New member', 'smstunnel-notifications-for-ultimate-member'),
            'review'     => __('Needs your review', 'smstunnel-notifications-for-ultimate-member'),
            'many'       => __('Several members at once', 'smstunnel-notifications-for-ultimate-member'),
        );
        return isset($labels[$event]) ? $labels[$event] : (string) $event;
    }

    private static function result_label($entry) {
        $x = isset($entry['x']) ? (string) $entry['x'] : '';
        switch (isset($entry['r']) ? $entry['r'] : '') {
            case 'sent':
                return __('Sent to SMSTunnel', 'smstunnel-notifications-for-ultimate-member');
            case 'failed':
                /* translators: %s: the reason SMSTunnel gave */
                return $x !== '' ? sprintf(__('Not sent: %s', 'smstunnel-notifications-for-ultimate-member'), $x) : __('Not sent: SMSTunnel did not accept it.', 'smstunnel-notifications-for-ultimate-member');
            case 'no_number':
                /* translators: %s: user meta key of the phone field */
                return sprintf(__('Not sent: no number in the member\'s "%s" field.', 'smstunnel-notifications-for-ultimate-member'), $x);
            case 'no_country_code':
                return __('Not sent: the number has no country code (it must start with + or 00).', 'smstunnel-notifications-for-ultimate-member');
            case 'not_textable':
                return __('Not sent: not a number that can be texted (not valid, or premium-rate).', 'smstunnel-notifications-for-ultimate-member');
            case 'no_core':
                return __('Not sent: the SMSTunnel plugin is not active.', 'smstunnel-notifications-for-ultimate-member');
            case 'not_linked':
                return __('Not sent: SMSTunnel is not linked to your phone yet.', 'smstunnel-notifications-for-ultimate-member');
            case 'not_active':
                return __('Not sent: the account was not active (approved or deactivated) when it was deleted.', 'smstunnel-notifications-for-ultimate-member');
            case 'changed':
                return __('Not sent: the account changed again before the request ended.', 'smstunnel-notifications-for-ultimate-member');
            case 'too_many':
                /* translators: 1: number of members changed, 2: the most that get texts */
                return sprintf(__('Not sent: %1$s members changed in one go (several users selected on the Users screen, or an import); texts go only when at most %2$d change at once.', 'smstunnel-notifications-for-ultimate-member'), $x, SMSTUNNEL_UM_MAX_MEMBERS);
            case 'number_used':
                return __('Not sent: this number got a text for another member in the last 24 hours.', 'smstunnel-notifications-for-ultimate-member');
            case 'hourly_limit':
                /* translators: %d: members texted per hour */
                return sprintf(__('Not sent: %d members were already texted after sign-ups in the last hour.', 'smstunnel-notifications-for-ultimate-member'), SMSTUNNEL_UM_VISITOR_MEMBERS_PER_HOUR);
            case 'no_owner_number':
                return __('Not sent: none of your numbers can be texted.', 'smstunnel-notifications-for-ultimate-member');
            case 'empty':
                return __('Not sent: the message is empty.', 'smstunnel-notifications-for-ultimate-member');
        }
        return '';
    }

    // ─────────────────────────── Admin page ───────────────────────────

    public function add_menu_page() {
        add_submenu_page(
            'smstunnel',
            __('SMS for Ultimate Member', 'smstunnel-notifications-for-ultimate-member'),
            __('SMS for Ultimate Member', 'smstunnel-notifications-for-ultimate-member'),
            'manage_options',
            'smstunnel-ultimate-member',
            array($this, 'render_page')
        );
    }

    /**
     * Fields that can hold the member's number: Ultimate Member's Mobile Number and Phone Number, and
     * the text, phone and number fields made in its form builder.
     *
     * @return array Meta key => label.
     */
    private static function phone_fields() {
        $fields = array(
            'mobile_number' => __('Mobile Number', 'smstunnel-notifications-for-ultimate-member'),
            'phone_number'  => __('Phone Number', 'smstunnel-notifications-for-ultimate-member'),
        );
        $custom = get_option('um_fields', array());
        foreach (is_array($custom) ? $custom : array() as $key => $field) {
            if (!is_array($field) || isset($fields[$key]) || !self::valid_field_key((string) $key)) {
                continue;
            }
            $type = isset($field['type']) ? $field['type'] : '';
            if (in_array($type, array('text', 'tel', 'number'), true)) {
                $fields[$key] = isset($field['title']) && is_string($field['title']) && $field['title'] !== '' ? $field['title'] : $key;
            }
        }
        return $fields;
    }

    /**
     * What Ultimate Member does by e-mail for an event, for the settings screen.
     *
     * @param string $event Event.
     * @return string Plain text, or '' without Ultimate Member.
     */
    private static function um_email_note($event) {
        if (!function_exists('UM')) {
            return '';
        }
        $templates = array(
            'approved'   => array('welcome_email' => __('Account Welcome Email', 'smstunnel-notifications-for-ultimate-member'), 'approved_email' => __('Account Approved Email', 'smstunnel-notifications-for-ultimate-member')),
            'pending'    => array('pending_email' => __('Account Pending Review Email', 'smstunnel-notifications-for-ultimate-member')),
            'rejected'   => array('rejected_email' => __('Account Rejected Email', 'smstunnel-notifications-for-ultimate-member')),
            'inactive'   => array('inactive_email' => __('Account Deactivated Email', 'smstunnel-notifications-for-ultimate-member')),
            'deleted'    => array('deletion_email' => __('Account Deleted Email', 'smstunnel-notifications-for-ultimate-member')),
            'new_member' => array('notification_new_user' => __('New User Notification', 'smstunnel-notifications-for-ultimate-member')),
            'review'     => array('notification_review' => __('Account Needs Review Notification', 'smstunnel-notifications-for-ultimate-member')),
        );
        $parts = array();
        $off = false;
        foreach ($templates[$event] as $template => $title) {
            $on = (bool) UM()->options()->get($template . '_on');
            $off = $off || !$on;
            /* translators: 1: name of an Ultimate Member e-mail, 2: "on" or "off" */
            $parts[] = sprintf(__('%1$s: %2$s', 'smstunnel-notifications-for-ultimate-member'), $title, $on ? __('on', 'smstunnel-notifications-for-ultimate-member') : __('off', 'smstunnel-notifications-for-ultimate-member'));
        }
        $note = __('Ultimate Member e-mail:', 'smstunnel-notifications-for-ultimate-member') . ' ' . implode(', ', $parts) . '.';
        if ($off) {
            $note .= ' ' . __('The text has its own switch and is sent when it is on, e-mail or not, so it can replace the e-mail.', 'smstunnel-notifications-for-ultimate-member');
        }
        return $note;
    }

    public function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'smstunnel-notifications-for-ultimate-member'));
        }

        $s = self::get_settings();
        $o = SMSTUNNEL_UM_OPTION;
        $fields = self::phone_fields();
        $other = !isset($fields[$s['phone_field']]);
        $member_titles = array(
            'approved' => __('Account approved', 'smstunnel-notifications-for-ultimate-member'),
            'pending'  => __('Waiting for review', 'smstunnel-notifications-for-ultimate-member'),
            'rejected' => __('Rejected', 'smstunnel-notifications-for-ultimate-member'),
            'inactive' => __('Deactivated', 'smstunnel-notifications-for-ultimate-member'),
            'deleted'  => __('Deleted', 'smstunnel-notifications-for-ultimate-member'),
        );
        $member_help = array(
            'approved' => __('When the account becomes active: approved at sign-up, after the e-mail confirmation or after your review, or reactivated.', 'smstunnel-notifications-for-ultimate-member'),
            'pending'  => __('When the account waits for your review: at sign-up, or when you put it back as pending.', 'smstunnel-notifications-for-ultimate-member'),
            'rejected' => __('When you reject an account that was waiting for review.', 'smstunnel-notifications-for-ultimate-member'),
            'inactive' => __('When you deactivate the account.', 'smstunnel-notifications-for-ultimate-member'),
            'deleted'  => __('When an active or deactivated account is deleted, by you or by the member.', 'smstunnel-notifications-for-ultimate-member'),
        );
        $owner_titles = array(
            'new_member' => __('New member', 'smstunnel-notifications-for-ultimate-member'),
            'review'     => __('Needs your review', 'smstunnel-notifications-for-ultimate-member'),
        );
        $owner_help = array(
            'new_member' => __('When someone signs up on the site and is approved at once, or has to confirm their e-mail.', 'smstunnel-notifications-for-ultimate-member'),
            'review'     => __('When someone signs up on the site and waits for your review.', 'smstunnel-notifications-for-ultimate-member'),
        );
        $log = get_option(SMSTUNNEL_UM_LOG_OPTION, array());
        $log = is_array($log) ? $log : array();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('SMSTunnel Notifications for Ultimate Member', 'smstunnel-notifications-for-ultimate-member'); ?></h1>

            <?php
            // This page is not under Settings, so WordPress does not show the messages from saving by itself.
            settings_errors();
            ?>

            <?php echo wp_kses_post(self::app_note()); ?>

            <?php if (self::core_active() && !self::core_linked()) : ?>
                <div class="notice notice-warning inline"><p>
                    <?php esc_html_e('SMSTunnel is not linked to your phone yet, so no text is sent.', 'smstunnel-notifications-for-ultimate-member'); ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=smstunnel-quick-setup')); ?>"><?php esc_html_e('Link your phone', 'smstunnel-notifications-for-ultimate-member'); ?></a>
                </p></div>
            <?php endif; ?>

            <p><?php esc_html_e('Each text goes to one member, about their own account, or to your own numbers. Each one is off until you turn it on.', 'smstunnel-notifications-for-ultimate-member'); ?></p>

            <form method="post" action="options.php">
                <?php settings_fields('smstunnel_um_group'); ?>

                <h2><?php esc_html_e('Member\'s number', 'smstunnel-notifications-for-ultimate-member'); ?></h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th><label for="smstunnel-um-phone-field"><?php esc_html_e('Phone field', 'smstunnel-notifications-for-ultimate-member'); ?></label></th>
                        <td>
                            <select id="smstunnel-um-phone-field" name="<?php echo esc_attr($o); ?>[phone_field]">
                                <?php foreach ($fields as $key => $label) : ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($s['phone_field'], $key); ?>><?php echo esc_html(self::plain($label) . ' (' . $key . ')'); ?></option>
                                <?php endforeach; ?>
                                <option value="__other" <?php selected($other); ?>><?php esc_html_e('Another field key:', 'smstunnel-notifications-for-ultimate-member'); ?></option>
                            </select>
                            <input type="text" class="regular-text code" name="<?php echo esc_attr($o); ?>[phone_field_other]" value="<?php echo esc_attr($other ? $s['phone_field'] : ''); ?>" aria-label="<?php esc_attr_e('Another field key', 'smstunnel-notifications-for-ultimate-member'); ?>" placeholder="billing_phone">
                            <p class="description"><?php esc_html_e('The Ultimate Member field (its meta key) where members type their mobile number. Only numbers written with the country code, starting with + or 00 (for example +40712345678), get a text; ask for that format in the field\'s placeholder. Members without a number that can be texted are skipped and listed below.', 'smstunnel-notifications-for-ultimate-member'); ?></p>
                        </td>
                    </tr>
                </table>

                <h2><?php esc_html_e('Texts to the member', 'smstunnel-notifications-for-ultimate-member'); ?></h2>
                <p><?php esc_html_e('Placeholders:', 'smstunnel-notifications-for-ultimate-member'); ?>
                    <code>{display_name}</code> <code>{first_name}</code> <code>{username}</code>
                    <code>{site_name}</code> <code>{login_url}</code> <code>{account_url}</code>
                </p>
                <table class="form-table" role="presentation">
                    <?php foreach (self::member_events() as $event) : ?>
                        <tr>
                            <th><?php echo esc_html($member_titles[$event]); ?></th>
                            <td>
                                <label><input type="checkbox" name="<?php echo esc_attr($o . '[' . $event . '_on]'); ?>" value="yes" <?php checked($s[$event . '_on'], 'yes'); ?>>
                                <?php echo esc_html($member_help[$event]); ?></label>
                                <textarea name="<?php echo esc_attr($o . '[' . $event . '_text]'); ?>" rows="2" class="large-text" aria-label="<?php echo esc_attr($member_titles[$event]); ?>"><?php echo esc_textarea(self::plain($s[$event . '_text'])); ?></textarea>
                                <?php $note = self::um_email_note($event); ?>
                                <?php if ($note !== '') : ?>
                                    <p class="description"><?php echo esc_html($note); ?></p>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>

                <h2><?php esc_html_e('Texts to you', 'smstunnel-notifications-for-ultimate-member'); ?></h2>
                <p><?php esc_html_e('Placeholders:', 'smstunnel-notifications-for-ultimate-member'); ?>
                    <code>{display_name}</code> <code>{username}</code> <code>{email}</code>
                    <code>{site_name}</code> <code>{profile_url}</code> <code>{review_url}</code>
                </p>
                <table class="form-table" role="presentation">
                    <tr>
                        <th><label for="smstunnel-um-owner-numbers"><?php esc_html_e('Your numbers', 'smstunnel-notifications-for-ultimate-member'); ?></label></th>
                        <td>
                            <textarea id="smstunnel-um-owner-numbers" name="<?php echo esc_attr($o); ?>[owner_numbers]" rows="3" class="regular-text" placeholder="+40712345678"><?php echo esc_textarea($s['owner_numbers']); ?></textarea>
                            <p class="description"><?php esc_html_e('Up to 3 numbers, one per line, with the country code.', 'smstunnel-notifications-for-ultimate-member'); ?></p>
                        </td>
                    </tr>
                    <?php foreach (self::owner_events() as $event) : ?>
                        <tr>
                            <th><?php echo esc_html($owner_titles[$event]); ?></th>
                            <td>
                                <label><input type="checkbox" name="<?php echo esc_attr($o . '[' . $event . '_on]'); ?>" value="yes" <?php checked($s[$event . '_on'], 'yes'); ?>>
                                <?php echo esc_html($owner_help[$event]); ?></label>
                                <textarea name="<?php echo esc_attr($o . '[' . $event . '_text]'); ?>" rows="2" class="large-text" aria-label="<?php echo esc_attr($owner_titles[$event]); ?>"><?php echo esc_textarea(self::plain($s[$event . '_text'])); ?></textarea>
                                <?php $note = self::um_email_note($event); ?>
                                <?php if ($note !== '') : ?>
                                    <p class="description"><?php echo esc_html($note); ?></p>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>

                <?php submit_button(); ?>
            </form>

            <h2><?php esc_html_e('Last texts', 'smstunnel-notifications-for-ultimate-member'); ?></h2>
            <p class="description"><?php
                /* translators: %d: number of entries kept */
                printf(esc_html__('The last %d texts this add-on handled, sent or not. The words of the texts are not kept.', 'smstunnel-notifications-for-ultimate-member'), (int) SMSTUNNEL_UM_LOG_SIZE);
            ?></p>
            <?php if (!$log) : ?>
                <p><?php esc_html_e('None yet.', 'smstunnel-notifications-for-ultimate-member'); ?></p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('When', 'smstunnel-notifications-for-ultimate-member'); ?></th>
                            <th><?php esc_html_e('Text', 'smstunnel-notifications-for-ultimate-member'); ?></th>
                            <th><?php esc_html_e('Member', 'smstunnel-notifications-for-ultimate-member'); ?></th>
                            <th><?php esc_html_e('To', 'smstunnel-notifications-for-ultimate-member'); ?></th>
                            <th><?php esc_html_e('Result', 'smstunnel-notifications-for-ultimate-member'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($log as $entry) : ?>
                            <?php
                            if (!is_array($entry)) {
                                continue;
                            }
                            $member = '';
                            if (!empty($entry['u'])) {
                                $user = get_userdata((int) $entry['u']);
                                $member = '#' . (int) $entry['u'] . ' ' . ($user ? $user->user_login : __('(deleted)', 'smstunnel-notifications-for-ultimate-member'));
                            }
                            $to = '';
                            if (isset($entry['to'])) {
                                $to = 'owner' === $entry['to'] ? __('You', 'smstunnel-notifications-for-ultimate-member') : __('Member', 'smstunnel-notifications-for-ultimate-member');
                                if (!empty($entry['n'])) {
                                    $to .= ' ' . $entry['n'];
                                }
                            }
                            ?>
                            <tr>
                                <td><?php echo esc_html(isset($entry['t']) ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $entry['t']) : ''); ?></td>
                                <td><?php echo esc_html(self::event_label(isset($entry['e']) ? $entry['e'] : '')); ?></td>
                                <td><?php echo esc_html($member); ?></td>
                                <td><?php echo esc_html($to); ?></td>
                                <td><?php echo esc_html(self::result_label($entry)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="smstunnel_um_clear_log">
                    <?php wp_nonce_field('smstunnel_um_clear_log'); ?>
                    <?php submit_button(__('Clear the list', 'smstunnel-notifications-for-ultimate-member'), 'secondary', 'smstunnel-um-clear', false); ?>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }
}

add_action('plugins_loaded', array('SMSTunnel_Notifications_For_Ultimate_Member', 'get_instance'));
