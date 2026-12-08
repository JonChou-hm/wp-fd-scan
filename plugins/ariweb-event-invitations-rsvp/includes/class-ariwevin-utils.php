<?php

if (! defined('ABSPATH')) {
    exit;
}

class ARIWEVIN_Utils
{
    protected static $loaded_plugin_locale = '';


    public static function normalize_supported_locale($locale = '')
    {
        $locale = $locale ? (string) $locale : (function_exists('determine_locale') ? determine_locale() : get_locale());

        $detected_language = self::detect_translation_plugin_language();
        if ($detected_language && self::is_supported_language_value($detected_language)) {
            $locale = $detected_language;
        }

        $normalized = strtolower(str_replace('-', '_', trim($locale)));

        if (0 === strpos($normalized, 'en')) {
            return 'en_US';
        }

        if (0 === strpos($normalized, 'es')) {
            return 'es_ES';
        }

        return $locale;
    }

    public static function determine_plugin_locale($locale = '')
    {
        $settings = self::get_settings();
        $setting_key = self::is_frontend_language_context() ? 'form_language' : 'admin_language';
        $preferred_locale = self::sanitize_language_setting($settings[$setting_key] ?? 'auto');

        if ('auto' !== $preferred_locale) {
            return $preferred_locale;
        }

        return self::normalize_supported_locale($locale);
    }

    public static function resolve_form_locale_for_invite($invite = null, $fallback_locale = '')
    {
        $invite_locale = 'auto';
        if (is_array($invite) && array_key_exists('form_language', $invite)) {
            $invite_locale = self::sanitize_language_setting($invite['form_language']);
        }

        if ('auto' !== $invite_locale) {
            return $invite_locale;
        }

        $settings = self::get_settings();
        $settings_locale = self::sanitize_language_setting($settings['form_language'] ?? 'auto');
        if ('auto' !== $settings_locale) {
            return $settings_locale;
        }

        return self::normalize_supported_locale($fallback_locale);
    }

    public static function language_options($include_default = false)
    {
        $options = [];
        if ($include_default) {
            $options['auto'] = __('Usar idioma predeterminado del plugin', 'ariweb-event-invitations-rsvp');
        } else {
            $options['auto'] = __('Automático: detectar idioma del sitio o plugin multidioma', 'ariweb-event-invitations-rsvp');
        }

        $options['es_ES'] = __('Español', 'ariweb-event-invitations-rsvp');
        $options['en_US'] = __('Inglés', 'ariweb-event-invitations-rsvp');

        return $options;
    }

    public static function language_label($language)
    {
        $language = self::sanitize_language_setting($language);
        if ('en_US' === $language) {
            return __('Inglés', 'ariweb-event-invitations-rsvp');
        }
        if ('es_ES' === $language) {
            return __('Español', 'ariweb-event-invitations-rsvp');
        }
        return __('Predeterminado', 'ariweb-event-invitations-rsvp');
    }

    public static function reload_plugin_textdomain($locale = '')
    {
        $locale = $locale ? self::sanitize_language_setting($locale) : self::determine_plugin_locale();
        if ('auto' === $locale) {
            $locale = self::normalize_supported_locale();
        }

        return self::load_plugin_textdomain_for_locale($locale, true);
    }

    public static function load_plugin_textdomain_for_locale($locale, $force = false)
    {
        $domain = 'ariweb-event-invitations-rsvp';
        $locale = self::sanitize_language_setting($locale);
        if ('auto' === $locale) {
            $locale = self::normalize_supported_locale();
        }

        if ($force && function_exists('is_textdomain_loaded') && is_textdomain_loaded($domain) && function_exists('unload_textdomain')) {
            unload_textdomain($domain);
        }

        $mofile = trailingslashit(ARIWEVIN_PLUGIN_PATH) . 'languages/' . $domain . '-' . $locale . '.mo';
        if (file_exists($mofile) && load_textdomain($domain, $mofile)) {
            self::$loaded_plugin_locale = $locale;
            return true;
        }

        self::$loaded_plugin_locale = $locale;

        return false;
    }

    public static function switch_plugin_locale($locale)
    {
        $previous_locale = self::$loaded_plugin_locale ? self::$loaded_plugin_locale : self::determine_plugin_locale();
        self::load_plugin_textdomain_for_locale($locale, true);
        return $previous_locale;
    }

    public static function restore_plugin_locale($locale)
    {
        if ($locale) {
            self::load_plugin_textdomain_for_locale($locale, true);
        }
    }

    public static function sanitize_language_setting($language)
    {
        $language = strtolower(str_replace('-', '_', trim((string) $language)));

        if ('en' === $language || 0 === strpos($language, 'en_')) {
            return 'en_US';
        }

        if ('es' === $language || 0 === strpos($language, 'es_')) {
            return 'es_ES';
        }

        return 'auto';
    }

    public static function is_frontend_language_context()
    {
        if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
            $action = '';

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only action detection to decide plugin locale during AJAX; actual AJAX handlers verify nonces before processing.
            if (isset($_REQUEST['action'])) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only action detection to decide plugin locale during AJAX; actual AJAX handlers verify nonces before processing.
                $action = sanitize_key(wp_unslash($_REQUEST['action']));
            }

            return 'ariwevin_submit_rsvp' === $action;
        }

        return ! is_admin();
    }


    public static function is_supported_language_value($language)
    {
        $normalized = strtolower(str_replace('-', '_', trim((string) $language)));
        return 0 === strpos($normalized, 'en') || 0 === strpos($normalized, 'es');
    }

    public static function detect_translation_plugin_language()
    {
        $language = '';

        if (has_filter('wpml_current_language')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- This is WPML's documented public hook, not a custom plugin hook.
            $wpml_language = apply_filters('wpml_current_language', null);
            if (is_string($wpml_language) && '' !== $wpml_language) {
                $language = $wpml_language;
            }
        }

        if (! $language && function_exists('pll_current_language')) {
            $polylang_locale = pll_current_language('locale');
            if (is_string($polylang_locale) && '' !== $polylang_locale) {
                $language = $polylang_locale;
            } else {
                $polylang_slug = pll_current_language('slug');
                if (is_string($polylang_slug) && '' !== $polylang_slug) {
                    $language = $polylang_slug;
                }
            }
        }

        if (! $language && defined('TRP_LANGUAGE')) {
            $trp_language = constant('TRP_LANGUAGE');
            if (is_string($trp_language) && '' !== $trp_language) {
                $language = $trp_language;
            }
        }

        return $language;
    }

    public static function now_mysql()
    {
        return current_time('mysql');
    }

    public static function normalize_slug($value)
    {
        return sanitize_title($value);
    }

    public static function normalize_public_url($value)
    {
        $value = trim((string) $value);
        return $value ? esc_url_raw($value) : '';
    }

    public static function site_timezone()
    {
        return wp_timezone();
    }

    public static function get_settings()
    {
        $defaults = [
            'recaptcha_site_key'        => '',
            'recaptcha_secret_key'      => '',
            'recaptcha_score_threshold' => '0.5',
            'rate_limit_minutes'        => '30',
            'form_language'             => 'auto',
            'admin_language'            => 'auto',
            'email_from_name'           => get_bloginfo('name'),
            'email_from_address'        => get_option('admin_email'),
            'honeypot_field_name'       => 'website_url_confirm',
            'trust_proxy_headers'       => '0',
            'delete_data_on_uninstall'  => '0',
        ];

        return wp_parse_args((array) get_option('ariwevin_settings', []), $defaults);
    }

    public static function clean_emails($emails)
    {
        $items = preg_split('/[,\r\n]+/', (string) $emails);
        $items = array_filter(array_map('trim', $items));
        $items = array_filter($items, 'is_email');
        return array_values(array_unique($items));
    }

    public static function format_datetime_local($datetime)
    {
        if (empty($datetime)) {
            return '';
        }

        try {
            $dt = new DateTime($datetime, self::site_timezone());
            return $dt->format('Y-m-d\TH:i');
        } catch (Exception $e) {
            return '';
        }
    }

    public static function format_datetime_human($datetime)
    {
        if (empty($datetime)) {
            return '—';
        }
        try {
            $dt = new DateTime($datetime, self::site_timezone());
            return $dt->format('Y-m-d H:i');
        } catch (Exception $e) {
            return (string) $datetime;
        }
    }

    public static function event_cutoff_datetime($event)
    {
        try {
            if (! empty($event['cutoff_datetime'])) {
                return new DateTime($event['cutoff_datetime'], self::site_timezone());
            }

            if (! empty($event['event_date'])) {
                $date = new DateTime($event['event_date'], self::site_timezone());
                $days = isset($event['close_days_before']) ? (int) $event['close_days_before'] : 0;
                if ($days > 0) {
                    $date->modify('-' . $days . ' days');
                }
                $date->setTime(0, 0, 0);
                return $date;
            }
        } catch (Exception $e) {
            return null;
        }

        return null;
    }

    public static function is_event_open($event)
    {
        if (empty($event['is_active'])) {
            return false;
        }

        $cutoff = self::event_cutoff_datetime($event);
        if (! $cutoff) {
            return true;
        }

        try {
            $now = new DateTime('now', self::site_timezone());
            return $now < $cutoff;
        } catch (Exception $e) {
            return true;
        }
    }

    public static function current_page_slug()
    {
        if (is_front_page()) {
            return 'home';
        }

        $queried = get_queried_object();
        if ($queried && ! empty($queried->post_name)) {
            return sanitize_title($queried->post_name);
        }
        return '';
    }

    public static function get_client_ip()
    {
        $settings = self::get_settings();
        $trust_proxy_headers = ! empty($settings['trust_proxy_headers']) || (defined('ARIWEVIN_TRUST_PROXY_HEADERS') && ARIWEVIN_TRUST_PROXY_HEADERS);

        if ($trust_proxy_headers) {
            $proxy_keys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR'];
            foreach ($proxy_keys as $key) {
                if (empty($_SERVER[$key])) {
                    continue;
                }
                $value = sanitize_text_field(wp_unslash($_SERVER[$key]));
                if ('HTTP_X_FORWARDED_FOR' === $key && false !== strpos($value, ',')) {
                    $parts = array_map('trim', explode(',', $value));
                    $value = $parts[0] ?? '';
                }
                if (filter_var($value, FILTER_VALIDATE_IP)) {
                    return substr($value, 0, 100);
                }
            }
        }

        $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        return filter_var($remote_addr, FILTER_VALIDATE_IP) ? substr($remote_addr, 0, 100) : '';
    }

    public static function get_user_agent()
    {
        return isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 1000) : '';
    }

    public static function normalize_phone($phone)
    {
        return preg_replace('/\D+/', '', (string) $phone);
    }

    public static function get_fingerprint($event_id, $invite_code, $name, $phone, $ip)
    {
        return md5(implode('|', [
            (int) $event_id,
            strtoupper((string) $invite_code),
            strtolower(trim((string) $name)),
            self::normalize_phone($phone),
            (string) $ip,
        ]));
    }

    public static function invite_usage_modes()
    {
        return [
            'single'   => __('Una sola confirmación', 'ariweb-event-invitations-rsvp'),
            'reusable' => __('Permitir editar después', 'ariweb-event-invitations-rsvp'),
        ];
    }

    public static function sanitize_usage_mode($value)
    {
        $value = sanitize_key((string) $value);
        $modes = self::invite_usage_modes();
        return isset($modes[$value]) ? $value : 'single';
    }

    public static function distribution_modes()
    {
        return [
            'individual' => __('Enlace único (para una familia o grupo)', 'ariweb-event-invitations-rsvp'),
            'shared'     => __('Enlace general (lo pueden usar varias personas)', 'ariweb-event-invitations-rsvp'),
        ];
    }

    public static function sanitize_distribution_mode($value)
    {
        $value = sanitize_key((string) $value);
        $modes = self::distribution_modes();
        return isset($modes[$value]) ? $value : 'individual';
    }

    public static function invite_link_styles()
    {
        return [
            'short'  => __('Enlace corto y fácil de compartir', 'ariweb-event-invitations-rsvp'),
            'secure' => __('Enlace seguro con token adicional', 'ariweb-event-invitations-rsvp'),
        ];
    }

    public static function sanitize_link_style($value, $default = 'short')
    {
        $value = sanitize_key((string) $value);
        $styles = self::invite_link_styles();
        if (isset($styles[$value])) {
            return $value;
        }

        return isset($styles[$default]) ? $default : 'short';
    }

    public static function get_invite_link_style($invite, $default = 'secure')
    {
        return self::sanitize_link_style($invite['link_style'] ?? '', $default);
    }

    public static function sanitize_pdf_source($value)
    {
        $value = sanitize_key((string) $value);
        return in_array($value, ['event', 'specific', 'none'], true) ? $value : 'event';
    }

    public static function invite_uses_event_pdf($invite)
    {
        return 'event' === self::sanitize_pdf_source($invite['pdf_source'] ?? 'event');
    }

    public static function resolve_invite_pdf_attachment_id($event, $invite)
    {
        if (self::invite_uses_event_pdf($invite)) {
            return ! empty($event['default_pdf_attachment_id']) ? (int) $event['default_pdf_attachment_id'] : 0;
        }

        if ('specific' === self::sanitize_pdf_source($invite['pdf_source'] ?? 'specific')) {
            return ! empty($invite['pdf_attachment_id']) ? (int) $invite['pdf_attachment_id'] : 0;
        }

        return 0;
    }

    public static function generate_code($prefix = 'INV', $length = 6)
    {
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]+/', '', (string) $prefix));
        if (! $prefix) {
            $prefix = 'INV';
        }

        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $random = '';
        $max = strlen($alphabet) - 1;

        for ($i = 0; $i < $length; $i++) {
            try {
                $random .= $alphabet[random_int(0, $max)];
            } catch (Exception $e) {
                $random .= $alphabet[wp_rand(0, $max)];
            }
        }

        return $prefix . '-' . $random;
    }

    public static function sanitize_event_ids($ids)
    {
        $ids = array_map('absint', (array) $ids);
        $ids = array_values(array_filter($ids));
        return array_values(array_unique($ids));
    }

    public static function get_user_assigned_event_ids($user_id = 0)
    {
        $user_id = $user_id ? (int) $user_id : get_current_user_id();
        if (! $user_id) {
            return [];
        }

        return self::sanitize_event_ids(get_user_meta($user_id, 'ariwevin_assigned_event_ids', true));
    }

    public static function normalize_phone_hash($phone)
    {
        $digits = self::normalize_phone($phone);
        return $digits ? hash('sha256', $digits) : null;
    }

    public static function generate_token($length = 32)
    {
        $length = max(16, (int) $length);
        try {
            return substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
        } catch (Exception $e) {
            return wp_generate_password($length, false, false);
        }
    }

    public static function get_event_public_url($event)
    {
        $custom = trim((string) ($event['public_url'] ?? ''));
        if ($custom) {
            return esc_url_raw($custom);
        }

        $slug = trim((string) ($event['slug'] ?? ''));
        if ('home' === $slug) {
            return home_url('/');
        }

        return home_url('/' . trailingslashit($slug));
    }

    public static function get_confirm_url($event, $invite, $style = null)
    {
        $url = self::get_event_public_url($event);
        $style = self::sanitize_link_style($style ?: self::get_invite_link_style($invite, 'secure'), 'secure');

        $args = [
            'invite' => $invite['code'] ?? '',
        ];

        if ('secure' === $style && ! empty($invite['access_token'])) {
            $args['access'] = $invite['access_token'];
        }

        return add_query_arg($args, $url);
    }

    public static function get_secure_pdf_url($event, $invite, $download = false, $style = null)
    {
        $style = self::sanitize_link_style($style ?: self::get_invite_link_style($invite, 'secure'), 'secure');

        $args = [
            'ariwevin_pdf' => 1,
            'event'   => $event['slug'] ?? '',
            'invite'  => $invite['code'] ?? '',
        ];

        if ('secure' === $style && ! empty($invite['access_token'])) {
            $args['access'] = $invite['access_token'];
        }
        if ($download) {
            $args['download'] = 1;
        }

        return add_query_arg($args, home_url('/'));
    }

    public static function get_general_pdf_url($event, $invite, $download = false, $style = null)
    {
        $url = self::get_secure_pdf_url($event, $invite, $download, $style);
        return add_query_arg('general', 1, $url);
    }

    public static function placeholders($response, $event, $invite = null)
    {
        $attendance_label = ! empty($response['attendance_status']) && 'yes' === $response['attendance_status']
            ? __('Sí asistirá', 'ariweb-event-invitations-rsvp')
            : __('No asistirá', 'ariweb-event-invitations-rsvp');

        return [
            '{{site_name}}'        => get_bloginfo('name'),
            '{{event_name}}'       => $event['name'] ?? '',
            '{{event_slug}}'       => $event['slug'] ?? '',
            '{{name}}'             => $response['name'] ?? '',
            '{{attendance_label}}' => $attendance_label,
            '{{guest_count}}'      => (string) ($response['guest_count'] ?? ''),
            '{{phone}}'            => $response['phone'] ?? '',
            '{{guest_message}}'    => $response['guest_message'] ?? '',
            '{{invite_code}}'      => $response['invite_code'] ?? '',
            '{{submitted_at}}'     => wp_date('Y-m-d H:i:s'),
            '{{admin_url}}'        => admin_url('admin.php?page=ariwevin-responses'),
            '{{confirm_url}}'      => $invite ? self::get_confirm_url($event, $invite) : '',
            '{{pdf_url}}'          => $invite ? self::get_secure_pdf_url($event, $invite) : '',
        ];
    }

    public static function replace_placeholders($text, $response, $event, $invite = null)
    {
        return strtr((string) $text, self::placeholders($response, $event, $invite));
    }
}
