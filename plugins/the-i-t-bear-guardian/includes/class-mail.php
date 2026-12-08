<?php

if (!defined('ABSPATH')) {
    exit;
}

class TIB_Org_Mail
{
    public static function blocked($ip, array $row)
    {
        $paths = isset($row['paths']) && is_array($row['paths']) ? $row['paths'] : array();
        $who = (string) ($row['who'] ?? '');
        $mode = (string) ($row['mode'] ?? '');
        if ($who !== '') {
            $mode .= ' — ' . $who;
        }
        $lines = array(
            'An address was blocked by The I.T. Bear Guardian.',
            '',
            'When: ' . TIB_Org_Store::format_time($row['at'] ?? time()),
            'Address: ' . $ip,
            'Country: ' . (string) ($row['country'] ?? ''),
            'Mode: ' . $mode,
            'Blocks: ' . TIB_Org_Store::blocks_label((int) ($row['blocks'] ?? 1)),
            'Gaps: ' . TIB_Org_Store::format_gaps($row['gaps'] ?? array()),
            'UnBlock status: Manual',
            'Screen: ' . admin_url('admin.php?page=tib-itbear-guardian'),
            '',
            'Pages:',
        );
        foreach ($paths as $path) {
            $lines[] = (string) $path;
        }
        $to = TIB_Org_Store::mail();
        if ($to === '') {
            return;
        }
        wp_mail($to, 'The I.T. Bear Guardian blocked ' . $ip, implode("\n", $lines), array('Content-Type: text/plain; charset=UTF-8'));
    }

    /**
     * @return array{code:string,name:string}
     */
    public static function country($ip)
    {
        $empty = array('code' => '', 'name' => '');
        if (!TIB_Org_Store::country_lookup()) {
            return $empty;
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return $empty;
        }
        $key = 'tib_org_place_' . md5($ip);
        $cached = get_transient($key);
        if (is_array($cached) && isset($cached['name'])) {
            return array(
                'code' => (string) ($cached['code'] ?? ''),
                'name' => (string) $cached['name'],
            );
        }
        $response = wp_remote_get('https://ipwho.is/' . rawurlencode($ip), array(
            'timeout' => 3,
            'sslverify' => true,
        ));
        if (is_wp_error($response)) {
            return $empty;
        }
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['success'])) {
            return $empty;
        }
        $place = array(
            'code' => strtoupper((string) ($body['country_code'] ?? '')),
            'name' => (string) ($body['country'] ?? ''),
        );
        set_transient($key, $place, 14 * DAY_IN_SECONDS);
        return $place;
    }
}
