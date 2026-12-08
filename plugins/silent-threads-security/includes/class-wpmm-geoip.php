<?php
if (!defined('ABSPATH')) exit;

class WPMM_GeoIP {

    const OPTION_ENABLED = 'wpmm_geoip_enabled';

    // Opt-in, OFF by default. When off, no IP address is ever sent off-site.
    public static function country_lookup_enabled() {
        return (bool) get_option(self::OPTION_ENABLED, false);
    }

    public static function country_name($cc) {
        static $names = null;
        if ($names === null) {
            $names = [];
            $raw = WPMM_FS::read(WPMM_PLUGIN_DIR . 'assets/world-map.json');
            $w = $raw ? json_decode($raw, true) : null;
            foreach ((array) ($w['centroids'] ?? []) as $code => $c) $names[$code] = (string) ($c[2] ?? $code);
        }
        return $cc === '' ? 'Unknown' : ($names[$cc] ?? $cc);
    }

    public static function lookup($ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return ['country' => 'Unknown', 'country_code' => '', 'asn' => ''];
        }
        $cache_key = 'wpmm_geoip_' . md5($ip);
        $cached = get_transient($cache_key);
        if (is_array($cached)) return $cached;
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $result = ['country' => 'Local/Private', 'country_code' => '', 'asn' => ''];
            set_transient($cache_key, $result, 30 * DAY_IN_SECONDS);
            return $result;
        }
        $cc = (string) (self::lookup_many([$ip], 3)[$ip] ?? '');
        return ['country' => self::country_name($cc), 'country_code' => $cc, 'asn' => ''];
    }

    public static function lookup_many(array $ips, $timeout = 10) {
        $out = []; $need = [];
        foreach (array_unique($ips) as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) continue;
            $cached = get_transient('wpmm_geoip_' . md5($ip));
            if (is_array($cached)) $out[$ip] = (string) ($cached['country_code'] ?? '');
            else $need[] = $ip;
        }
        foreach ($need as $k => $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) { $out[$ip] = ''; unset($need[$k]); }
        }
        $need = array_values($need);
        // Country lookups send IP addresses to the Silent Threads service, so they are
        // strictly opt-in and OFF by default. Nothing leaves the site unless the admin
        // turns this on in Settings.
        if (!self::country_lookup_enabled()) return $out;
        if (!$need || get_transient('wpmm_geo_server_unavailable') || !class_exists('WPMM_License') || !WPMM_License::is_valid()) return $out;

        foreach (array_chunk($need, 100) as $chunk) {
            $res = WPMM_License::api_request('/geo/lookup', ['ips' => $chunk], $timeout);
            if (is_wp_error($res) || !isset($res['results']) || !is_array($res['results'])) {
                set_transient('wpmm_geo_server_unavailable', 1, HOUR_IN_SECONDS);
                break;
            }
            foreach ($chunk as $ip) {
                $cc = isset($res['results'][$ip]) ? strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) $res['results'][$ip]), 0, 2)) : '';
                set_transient('wpmm_geoip_' . md5($ip), ['country' => self::country_name($cc), 'country_code' => $cc, 'asn' => ''], 30 * DAY_IN_SECONDS);
                $out[$ip] = $cc;
            }
        }
        return $out;
    }

    public static function flag_emoji($country_code) {
        if (strlen($country_code) !== 2) return '';
        $code = strtoupper($country_code);
        $flag = '';
        if (!preg_match('/^[A-Z]{2}$/', $code)) return '';
        // Regional indicator symbols, built without mbstring so it works on every host.
        for ($i = 0; $i < 2; $i++) {
            $flag .= html_entity_decode('&#' . (127397 + ord($code[$i])) . ';', ENT_NOQUOTES, 'UTF-8');
        }
        return $flag;
    }

public static function flag_img_html($country_code) {
        // Render the flag as a Unicode emoji built locally - no external request, no IP
        // disclosure to any third party. Returns '' if the browser/OS has no emoji flags.
        $emoji = self::flag_emoji($country_code);
        if ($emoji === '') return '';
        return '<span class="wpmm-flag" style="margin-right:4px;">' . esc_html($emoji) . '</span>';
    }
}
