<?php
if (!defined('ABSPATH')) exit;

class WPMM_Security_Headers {

    const OPTION_ENABLED = 'wpmm_security_headers_enabled';

    public static function init() {
        if (!self::is_enabled()) return;
        add_action('send_headers', [__CLASS__, 'send_headers']);
    }

public static function is_enabled() {
        return get_option(self::OPTION_ENABLED, '1') === '1';
    }

    public static function set_enabled($enabled) {
        update_option(self::OPTION_ENABLED, $enabled ? '1' : '0', false);
    }

    public static function send_headers() {
        if (headers_sent()) return;

        header_remove('X-Powered-By');

        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

        if (is_ssl()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

public static function check_live_headers() {
        $response = wp_remote_get(home_url('/'), ['timeout' => 10, 'sslverify' => false]);
        if (is_wp_error($response)) {
            return new WP_Error('check_failed', 'Could not check live headers: ' . $response->get_error_message());
        }

        $headers = wp_remote_retrieve_headers($response);
        return [
            'x_frame_options'        => !empty($headers['x-frame-options']),
            'x_content_type_options' => !empty($headers['x-content-type-options']),
            'referrer_policy'        => !empty($headers['referrer-policy']),
            'permissions_policy'     => !empty($headers['permissions-policy']),
            'hsts'                   => !empty($headers['strict-transport-security']),
            'x_powered_by_removed'   => empty($headers['x-powered-by']),
            'is_ssl'                 => is_ssl(),
        ];
    }
}
