<?php
namespace MikeCreative\BookingBySalon;

defined('ABSPATH') || exit;

final class PublicLink {
    private const OPTION = 'bbs_wp_public_link';
    public const ORIGIN = 'https://bookingbysalon.com';
    private static $placed = false;

    public static function boot() {
        add_action('admin_post_bbs_wp_public', [self::class, 'save']);
        add_shortcode('booking_by_salon', [self::class, 'shortcode']);
        add_action('init', [self::class, 'block']);
        add_action('wp_footer', [self::class, 'bubble'], 19);
        add_action('wp_enqueue_scripts', [self::class, 'styles']);
    }

    public static function current() {
        $link = get_option(self::OPTION, []);
        return is_array($link) && ($link['home'] ?? '') === home_url('/') ? $link : [];
    }

    // Accept only the link produced by BBS's booking-link field. Receipt fragments and site proofs belong to a different flow.
    private static function parse($value) {
        if (!preg_match('~\Ahttps://bookingbysalon\.com/(?:(nl|de|fr|es)/)?book/?\?salon=([0-9a-f]{32})\z~', $value, $parts)) {
            return false;
        }
        $path = $parts[1] === '' ? '/book/' : '/' . $parts[1] . '/book/';
        return ['key' => $parts[2], 'url' => self::ORIGIN . $path . '?salon=' . $parts[2]];
    }

    private static function pending_key() {
        return 'bbs_wp_preview_' . get_current_user_id();
    }

    private static function back($notice) {
        wp_safe_redirect(add_query_arg(['page'=>'booking-by-salon', 'pilot'=>$notice], admin_url('options-general.php')));
        exit;
    }

    public static function save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'booking-by-salon'), '', ['response'=>403]);
        }
        check_admin_referer('bbs_wp_public_manage');
        $operation = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
        $url = sanitize_text_field(wp_unslash($_POST['url'] ?? ''));
        $token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
        $current_url = sanitize_text_field(wp_unslash($_POST['current'] ?? ''));
        $legacy = (array) get_option('bbs_wp_connection', []);
        if (!empty($legacy['remote']['active']) && ($legacy['home'] ?? '') === untrailingslashit(home_url('/'))) {
            self::back('legacy');
        }
        $current = self::current();
        switch ($operation) {
            case 'preview':
                delete_transient(self::pending_key());
                $link = self::parse($url);
                if (!$link) { self::back('invalid'); }
                // A public, read-only catalog action returns the salon's own name.
                $response = wp_remote_post(self::ORIGIN . '/api/public-widget', [
                    'timeout'=>12, 'redirection'=>0, 'limit_response_size'=>1048576,
                    'headers'=>['Content-Type'=>'application/json', 'Accept'=>'application/json'],
                    'body'=>wp_json_encode(['action'=>'catalog', 'key'=>$link['key']]),
                ]);
                if (is_wp_error($response)) { self::back('offline'); }
                $status = wp_remote_retrieve_response_code($response);
                $data = json_decode(wp_remote_retrieve_body($response), true);
                if ($status !== 200 || !is_string($data['salon'] ?? null)) {
                    self::back(in_array($status, [400,403,404,410], true) ? 'unavailable' : 'offline');
                }
                $link['name'] = sanitize_text_field($data['salon']);
                if ($link['name'] === '') { self::back('unavailable'); }
                $pending = ['link'=>$link, 'previous'=>$current['url'] ?? '', 'token'=>wp_generate_uuid4()];
                set_transient(self::pending_key(), $pending, 10 * MINUTE_IN_SECONDS);
                self::back('preview');
                break;
            case 'confirm':
                $pending = get_transient(self::pending_key());
                if (!$pending || !hash_equals($pending['token'], $token) || $pending['previous'] !== ($current['url'] ?? '')) {
                    self::back('expired');
                }
                $link = $pending['link'];
                $link['home'] = home_url('/');
                $link['bubble'] = isset($_POST['bubble']);
                update_option(self::OPTION, $link, false);
                delete_transient(self::pending_key());
                self::back('saved');
                break;
            case 'disconnect':
            case 'display':
                if (!$current || !hash_equals($current['url'], $current_url)) { self::back('expired'); }
                if ($operation === 'disconnect') {
                    delete_option(self::OPTION);
                    delete_transient(self::pending_key());
                    self::back('removed');
                }
                $current['bubble'] = isset($_POST['bubble']);
                update_option(self::OPTION, $current, false);
                self::back('saved');
        }
        self::back('invalid');
    }

    private static function form($op) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('bbs_wp_public_manage');
        echo '<input type="hidden" name="action" value="bbs_wp_public"><input type="hidden" name="operation" value="' . esc_attr($op) . '">';
    }

    private static function bubble_option($enabled) {
        echo '<label class="bbs-choice"><input type="checkbox" name="bubble" value="1" ' . checked($enabled, true, false) . '> ' . esc_html__('Show a floating booking button on my site', 'booking-by-salon') . '</label>';
    }

    public static function settings() {
        $current = self::current();
        $notices = [
            'saved' => __('Settings saved.', 'booking-by-salon'),
            'removed' => __('Booking link disconnected.', 'booking-by-salon'),
            'invalid' => __('Paste the full public link from your salon’s booking widget.', 'booking-by-salon'),
            'offline' => __('The salon name could not be verified. Try again later.', 'booking-by-salon'),
            'unavailable' => __('This salon is unavailable. Check your booking link and widget settings.', 'booking-by-salon'),
            'expired' => __('Your selection expired or changed. Check the booking link again.', 'booking-by-salon'),
            'legacy' => __('Disconnect the existing pairing code before connecting a public link.', 'booking-by-salon'),
        ];
        // This read-only flag only selects a translated notice. Form actions verify their nonce in save().
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice = isset($_GET['pilot']) && is_string($_GET['pilot']) ? sanitize_key(wp_unslash($_GET['pilot'])) : '';
        if (isset($notices[$notice])) {
            echo '<div class="notice notice-' . (in_array($notice,['saved','removed'],true) ? 'success' : 'warning') . '"><p>' . esc_html($notices[$notice]) . '</p></div>';
        }
        $pending = $notice === 'preview' ? get_transient(self::pending_key()) : false;
        if ($pending) {
            echo '<section class="bbs-panel"><h2>' . esc_html__('Confirm your salon', 'booking-by-salon') . '</h2>';
            self::salon_name($pending['link']);
            if ($current) {
                /* translators: %s: currently connected salon name. */
                echo '<p>' . sprintf(esc_html__('This will replace the connection to %s.', 'booking-by-salon'), esc_html($current['name'])) . '</p>';
            }
            self::form('confirm');
            echo '<input type="hidden" name="token" value="' . esc_attr($pending['token']) . '">';
            self::bubble_option($current ? !empty($current['bubble']) : true);
            submit_button(__('Connect this salon', 'booking-by-salon'));
            echo '</form></section>';
        } elseif ($current) {
            echo '<section class="bbs-panel"><h2>' . esc_html__('Connected salon', 'booking-by-salon') . '</h2>';
            self::salon_name($current);
            self::form('display');
            echo '<input type="hidden" name="current" value="' . esc_attr($current['url']) . '">';
            self::bubble_option(!empty($current['bubble']));
            submit_button(__('Save display settings', 'booking-by-salon'));
            echo '</form></section>';
            echo '<details class="bbs-panel bbs-disclosure"><summary>' . esc_html__('Embedded widget', 'booking-by-salon') . '</summary><p>' . esc_html__('Add the Booking By Salon block, or use these shortcodes.', 'booking-by-salon') . '</p><ul><li>' . esc_html__('Booking button', 'booking-by-salon') . ' <code>[booking_by_salon]</code></li><li>' . esc_html__('Embedded widget', 'booking-by-salon') . ' <code>[booking_by_salon mode="inline"]</code></li></ul></details>';
        }
        if ($current || $pending) {
            echo '<details class="bbs-panel bbs-disclosure"><summary>' . ($current ? esc_html__('Connect a different salon', 'booking-by-salon') : esc_html__('Connect your booking link', 'booking-by-salon')) . '</summary>';
        } else {
            echo '<section class="bbs-panel"><h2>' . esc_html__('Connect your booking link', 'booking-by-salon') . '</h2>';
        }
        self::form('preview');
        echo '<label class="bbs-field-label" for="bbs-public-url">' . esc_html__('Public link from your salon’s booking widget', 'booking-by-salon') . '</label>';
        echo '<input class="large-text" id="bbs-public-url" type="url" name="url" required maxlength="200" autocomplete="off" placeholder="https://bookingbysalon.com/…" aria-describedby="bbs-link-help">';
        echo '<p class="bbs-hint" id="bbs-link-help">' . esc_html__('When you check the link, WordPress sends the public salon ID to bookingbysalon.com to retrieve the salon name.', 'booking-by-salon') . '</p>';
        submit_button(__('Check booking link', 'booking-by-salon'));
        echo '</form>';
        if (!$current && !$pending) {
            echo '<div class="bbs-panel-foot"><a href="' . esc_url(self::ORIGIN . '/nl/signup') . '" target="_blank" rel="noopener">' . esc_html__('Create a Booking By Salon account', 'booking-by-salon') . '</a></div>';
        }
        echo ($current || $pending) ? '</details>' : '</section>';
        if ($current && !$pending) {
            echo '<details class="bbs-panel bbs-disclosure"><summary>' . esc_html__('Disconnect salon', 'booking-by-salon') . '</summary>';
            self::form('disconnect');
            echo '<input type="hidden" name="current" value="' . esc_attr($current['url']) . '">';
            submit_button(__('Disconnect salon', 'booking-by-salon'), 'secondary');
            echo '</form></details>';
        }
    }

    private static function salon_name($link) {
        echo '<div class="bbs-salon"><strong>' . esc_html($link['name']) . '</strong><a href="' . esc_url($link['url']) . '" target="_blank" rel="noopener">' . esc_html__('View booking page', 'booking-by-salon') . '</a></div>';
    }

    public static function styles() {
        if (self::current()) { wp_enqueue_style('bbs-public-link', plugins_url('pilot.css', __FILE__), [], '1.1.2'); }
    }

    public static function block() {
        wp_register_script('bbs-pilot-editor', plugins_url('block.js', __FILE__), ['wp-blocks','wp-element','wp-block-editor','wp-components','wp-i18n'], '1.1.2', true);
        wp_set_script_translations('bbs-pilot-editor', 'booking-by-salon');
        register_block_type(__DIR__, ['render_callback'=>[self::class,'shortcode']]);
    }

    public static function shortcode($attrs = []) {
        $link = self::current();
        if (!$link) { return ''; }
        self::$placed = true;
        $button = self::anchor($link);
        if (($attrs['mode'] ?? '') !== 'inline') { return $button; }
        return '<div class="bbs-pilot-inline"><iframe loading="lazy" referrerpolicy="origin" title="' . esc_attr($link['name']) . '" src="' . esc_url($link['url']) . '"></iframe><p>' . $button . '</p></div>';
    }

    private static function anchor($link) {
        $labels = ['nl'=>'Boek een afspraak','de'=>'Termin buchen','fr'=>'Prendre rendez-vous','es'=>'Reservar cita','en'=>'Book an appointment'];
        preg_match('~\.com/(?:(nl|fr|de|es)/)?book/~', $link['url'], $matches);
        $label = $labels[$matches[1] ?? 'en'];
        return '<a class="bbs-pilot-button" href="' . esc_url($link['url']) . '">' . esc_html($label) . '</a>';
    }

    public static function bubble() {
        $link = self::current();
        if (!self::$placed && !empty($link['bubble'])) {
            // Content has rendered. Enqueue before WordPress prints footer scripts at priority 20.
            Plugin::enqueue_launcher();
        }
    }
}
