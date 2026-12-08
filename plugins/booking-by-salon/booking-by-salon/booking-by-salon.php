<?php
/**
 * Plugin Name: Booking By Salon – Official Booking Widget
 * Description: Connect an existing salon to WordPress or WooCommerce and display its booking button or inline widget.
 * Version: 1.1.2
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Mike Creative
 * License: GPL-2.0-or-later
 * Text Domain: booking-by-salon
 */
namespace MikeCreative\BookingBySalon;

defined('ABSPATH') || exit;

require_once __DIR__ . '/public-link.php';

final class Plugin {
    private const OPTION = 'bbs_wp_connection';
    private const SEED = 'bbs_wp_install_seed';
    private const RETRY = 'bbs_wp_refresh';
    private const PAGE = 'booking-by-salon';

    public static function boot() {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_post_bbs_wp_save', [self::class, 'save']);
        add_action('wp_enqueue_scripts', [self::class, 'launcher']);
        add_filter('script_loader_tag', [self::class, 'launcher_tag'], 10, 3);
        add_action('activated_plugin', [self::class, 'plugin_changed']);
        add_action('deactivated_plugin', [self::class, 'plugin_changed']);
        add_action(self::RETRY, [self::class, 'sync']);
        register_deactivation_hook(__FILE__, [self::class, 'deactivate']);
    }

    private static function home() {
        return untrailingslashit(home_url('/'));
    }

    private static function config() {
        return (array) get_option(self::OPTION, []);
    }

    private static function platform() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        return is_plugin_active('woocommerce/woocommerce.php') ? 'woocommerce' : 'wordpress';
    }

    private static function proof($origin) {
        // A staging copy on another URL must never acquire the production site's identity.
        if (!get_option(self::SEED)) {
            add_option(self::SEED, bin2hex(random_bytes(32)), '', false);
        }
        return hash_hmac('sha256', $origin . "\n" . self::home(), get_option(self::SEED));
    }

    private static function call($origin, $action, $code = '') {
        $payload = [
            'action' => $action, 'home' => self::home(), 'proof' => self::proof($origin),
            'platform' => self::platform(), 'code' => $code,
        ];
        if ($action !== 'connect') {
            $remote = self::config()['remote'] ?? [];
            $payload['installation'] = $remote['installation'] ?? '';
            $payload['grant'] = $remote['grant'] ?? '';
        }
        if ($origin !== PublicLink::ORIGIN) {
            return new \WP_Error('invalidCode');
        }
        $response = wp_safe_remote_post($origin . '/api/wordpress-plugin', [
            'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 8192,
            'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'body' => wp_json_encode($payload),
        ]);
        if (is_wp_error($response)) {
            return new \WP_Error('offline');
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        $status = wp_remote_retrieve_response_code($response);
        if ($status !== 200 || !is_array($data)) {
            return new \WP_Error($data['code'] ?? 'offline');
        }
        if ($action !== 'disconnect' && (!isset($data['active'], $data['enabled'], $data['key'], $data['installation'], $data['grant'])
            || !preg_match('/^[a-f0-9]{32}$/D', $data['key']) || !wp_is_uuid($data['installation']) || !preg_match('/^[a-f0-9]{32}$/D', $data['grant']))) {
            return new \WP_Error('offline');
        }
        return $data;
    }

    private static function decode_pair($value) {
        if (!preg_match('/^BBS1\.([A-Za-z0-9_-]{1,512})\.([a-f0-9]{32})$/D', trim($value), $parts)) {
            return false;
        }
        $origin = base64_decode(strtr($parts[1], '-_', '+/'), true);
        if ($origin !== PublicLink::ORIGIN) {
            return false;
        }
        return [$origin, $parts[2]];
    }

    private static function store_link($config, $origin, $data) {
        $config['origin'] = $origin;
        $config['home'] = self::home();
        $config['remote'] = $data;
        update_option(self::OPTION, $config, false);
    }

    public static function sync() {
        $config = self::config();
        if (empty($config['remote']) || ($config['origin'] ?? '') !== PublicLink::ORIGIN || ($config['home'] ?? '') !== self::home()) {
            return;
        }
        $result = self::call($config['origin'], 'status');
        if (!is_wp_error($result)) {
            self::store_link($config, $config['origin'], $result);
        } elseif ($result->get_error_code() === 'unlinked') {
            unset($config['remote']);
            update_option(self::OPTION, $config, false);
        } elseif (!wp_next_scheduled(self::RETRY)) {
            wp_schedule_single_event(time() + HOUR_IN_SECONDS, self::RETRY);
        }
    }

    public static function plugin_changed($plugin) {
        if ($plugin === 'woocommerce/woocommerce.php' && !wp_next_scheduled(self::RETRY)) {
            wp_schedule_single_event(time() + 5, self::RETRY);
        }
    }

    public static function deactivate($network_wide = false) {
        if ($network_wide && is_multisite()) {
            // Network deactivation removes the launcher on every site. Reconcile each stored site connection.
            $offset = 0;
            do {
                $ids = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $offset]);
                foreach ($ids as $id) {
                    switch_to_blog($id);
                    self::deactivate(false);
                    restore_current_blog();
                }
                $offset += count($ids);
            } while (count($ids) === 100);
            return;
        }
        wp_clear_scheduled_hook(self::RETRY);
        $config = self::config();
        if (!empty($config['remote']['active']) && ($config['home'] ?? '') === self::home()) {
            self::call($config['origin'], 'disconnect');
        }
        unset($config['remote']);
        update_option(self::OPTION, $config, false);
    }

    public static function menu() {
        $hook = add_options_page('Booking By Salon', 'Booking By Salon', 'manage_options', self::PAGE, [self::class, 'settings']);
        add_action('load-' . $hook, [self::class, 'sync']);
        add_action('admin_print_styles-' . $hook, [self::class, 'settings_styles']);
    }

    public static function settings_styles() {
        wp_enqueue_style('booking-by-salon-settings', plugins_url('settings.css', __FILE__), [], '1.1.2');
    }

    private static function redirect($notice) {
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'bbs' => $notice], admin_url('options-general.php')));
        exit;
    }

    public static function save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'booking-by-salon'), '', ['response' => 403]);
        }
        check_admin_referer('bbs_wp_manage');
        $op = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
        $config = self::config();
        if ($op === 'connect') {
            if (PublicLink::current()) { self::redirect('inUse'); }
            $pair = self::decode_pair(sanitize_text_field(wp_unslash($_POST['pair'] ?? '')));
            if (!$pair) { self::redirect('invalidCode'); }
            if (!empty($config['remote']['active']) && ($config['home'] ?? '') === self::home() && $config['origin'] !== $pair[0]) {
                self::redirect('inUse');
            }
            $data = self::call($pair[0], 'connect', $pair[1]);
            if (is_wp_error($data)) { self::redirect($data->get_error_code()); }
            self::store_link($config, $pair[0], $data);
        } elseif ($op === 'disconnect') {
            if (!empty($config['origin']) && ($config['home'] ?? '') === self::home()) {
                $result = self::call($config['origin'], 'disconnect');
                if (is_wp_error($result) && !in_array($result->get_error_code(), ['unlinked', 'invalidCode'], true)) { self::redirect('offline'); }
            }
            unset($config['remote'], $config['origin'], $config['home']);
            update_option(self::OPTION, $config, false);
        } elseif ($op === 'display') {
            $config['position'] = sanitize_key(wp_unslash($_POST['position'] ?? '')) === 'left' ? 'left' : 'right';
            $lang = sanitize_key(wp_unslash($_POST['language'] ?? 'auto'));
            $config['language'] = in_array($lang, ['nl','en','de','fr','es'], true) ? $lang : 'auto';
            update_option(self::OPTION, $config, false);
        }
        self::redirect('saved');
    }

    public static function launcher() {
        $config = self::config();
        if (empty($config['remote']['active']) || ($config['origin'] ?? '') !== PublicLink::ORIGIN || ($config['home'] ?? '') !== self::home()) {
            return;
        }
        self::enqueue_launcher();
    }

    public static function enqueue_launcher() {
        wp_enqueue_script('booking-by-salon-launcher', PublicLink::ORIGIN . '/embed.js', [], '1.1.2', true);
    }

    public static function launcher_tag($tag, $handle, $src) {
        if ($handle !== 'booking-by-salon-launcher') {
            return $tag;
        }
        $link = PublicLink::current();
        if (!empty($link['bubble'])) {
            $path = trim((string) wp_parse_url($link['url'], PHP_URL_PATH), '/');
            $language = explode('/', $path)[0];
            return wp_get_script_tag([
                'id' => $handle . '-js', 'src' => $src, 'defer' => true,
                'data-salon' => $link['key'],
                'data-lang' => in_array($language, ['nl', 'de', 'fr', 'es'], true) ? $language : 'en',
                'data-position' => 'right',
            ]);
        }
        $config = self::config();
        $lang = $config['language'] ?? 'auto';
        if ($lang === 'auto') { $lang = substr(get_locale(), 0, 2); }
        return wp_get_script_tag([
            'id' => $handle . '-js', 'src' => $src, 'defer' => true,
            'data-salon' => $config['remote']['key'], 'data-installation' => $config['remote']['installation'],
            'data-lang' => in_array($lang, ['en','nl','de','fr','es'], true) ? $lang : 'en',
            'data-position' => ($config['position'] ?? '') === 'left' ? 'left' : 'right',
        ]);
    }

    private static function form_start($action) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('bbs_wp_manage');
        echo '<input type="hidden" name="action" value="bbs_wp_save"><input type="hidden" name="operation" value="' . esc_attr($action) . '">';
    }

    public static function settings() {
        if (!current_user_can('manage_options')) { return; }
        $t = [
            __('Connected', 'booking-by-salon'),
            __('Disconnect website', 'booking-by-salon'),
            __('In Booking By Salon open Manage → Platform integrations and generate a code for the website address above. Paste it below.', 'booking-by-salon'),
            __('Pairing code', 'booking-by-salon'),
            __('Connect salon', 'booking-by-salon'),
            __('Booking button', 'booking-by-salon'),
            __('Language', 'booking-by-salon'),
            __('Website language', 'booking-by-salon'),
            __('Position', 'booking-by-salon'),
            __('Bottom right', 'booking-by-salon'),
            __('Bottom left', 'booking-by-salon'),
            __('Save', 'booking-by-salon'),
            __('Saved.', 'booking-by-salon'),
            __('The code is invalid, expired or for another website address.', 'booking-by-salon'),
            __('This installation is already paired. Disconnect the current salon first.', 'booking-by-salon'),
            __('Booking By Salon is unavailable. Check its public HTTPS address and try again.', 'booking-by-salon'),
            __('Online booking is off. Enable it in your salon widget settings.', 'booking-by-salon'),
        ];
        $config = self::config();
        $remote = ($config['home'] ?? '') === self::home() ? ($config['remote'] ?? []) : [];
        // This read-only notice is mapped to a fixed list. Only the POST handler changes settings.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice = sanitize_text_field(wp_unslash($_GET['bbs'] ?? ''));
        echo '<div class="wrap bbs-settings"><header class="bbs-settings-header"><img src="' . esc_url(plugins_url('mark.png', __FILE__)) . '" width="52" height="52" alt=""><div><h1>Booking By Salon</h1><p>' . esc_html(wp_parse_url(home_url(), PHP_URL_HOST)) . ' &middot; ' . (self::platform() === 'woocommerce' ? 'WooCommerce' : 'WordPress') . '</p></div></header>';
        if ($notice) {
            $index = ['saved'=>12, 'invalidCode'=>13, 'inUse'=>14][$notice] ?? 15;
            echo '<div class="notice ' . ($notice === 'saved' ? 'notice-success' : 'notice-error') . '"><p>' . esc_html($t[$index]) . '</p></div>';
        }

        if (empty($remote['active'])) {
            PublicLink::settings();
            if (PublicLink::current()) { echo '</div>'; return; }
            echo '<details class="bbs-panel bbs-disclosure"><summary>' . esc_html($t[3]) . '</summary>';
        }
        if (!empty($remote['active'])) {
            echo '<p><strong>' . esc_html($remote['salon'] ?? '') . '</strong> · ' . esc_html($t[0]) . '</p>';
            if (empty($remote['enabled'])) { echo '<p>' . esc_html($t[16]) . '</p>'; }
            self::form_start('disconnect');submit_button($t[1], 'secondary');echo '</form>';
        } else {
            echo '<p><code>' . esc_html(self::home()) . '</code></p><p>' . esc_html($t[2]) . '</p>';
            self::form_start('connect');
            echo '<label>' . esc_html($t[3]) . '<br><input required type="text" class="regular-text" name="pair" maxlength="600" autocomplete="off" spellcheck="false"></label>';
            submit_button($t[4]);echo '</form>';
        }
        if (empty($remote['active'])) { echo '</details></div>'; return; }
        self::form_start('display');
        echo '<h2>' . esc_html($t[5]) . '</h2><label>' . esc_html($t[6]) . ' <select name="language">';
        foreach (['auto'=>$t[7],'nl'=>'Nederlands','en'=>'English','de'=>'Deutsch','fr'=>'Français','es'=>'Español'] as $key=>$name) {
            printf('<option value="%s" %s>%s</option>',esc_attr($key),selected($config['language'] ?? 'auto',$key,false),esc_html($name));
        }
        echo '</select></label> <label>' . esc_html($t[8]) . ' <select name="position">';
        foreach (['right'=>$t[9],'left'=>$t[10]] as $key=>$name) {
            printf('<option value="%s" %s>%s</option>',esc_attr($key),selected($config['position'] ?? 'right',$key,false),esc_html($name));
        }
        echo '</select></label>';submit_button($t[11]);echo '</form></div>';
    }
}
Plugin::boot();
PublicLink::boot();
