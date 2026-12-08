<?php
if (!defined('ABSPATH')) exit;

class WPMM_SSRF_Guard {

    public static function is_safe_url($url) {
        $parsed = wp_parse_url($url);
        if (!$parsed || empty($parsed['host'])) return false;
        if (empty($parsed['scheme']) || !in_array($parsed['scheme'], ['http', 'https'], true)) return false;

        $host = $parsed['host'];

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::is_public_ip($host);
        }

        $ips = [];
        $a_record = gethostbyname($host);
        if ($a_record !== $host) $ips[] = $a_record;

        if (empty($ips)) return false;

        foreach ($ips as $ip) {
            if (!self::is_public_ip($ip)) return false;
        }

        return true;
    }

    protected static function is_public_ip($ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;

        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }

public static function guard($url) {
        if (!self::is_safe_url($url)) {
            return new WP_Error(
                'wpmm_ssrf_blocked',
                'This URL resolves to a private, reserved, or non-routable address and was blocked to prevent server-side request forgery.'
            );
        }
        return true;
    }
}
