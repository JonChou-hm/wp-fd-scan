<?php

if (!defined('ABSPATH')) {
    exit;
}

class TIB_Org_Store
{
    const OPTION = 'tib_itbear_guardian';

    /**
     * @return array{label:string,limit:int,window:int}
     */
    public static function lite()
    {
        return array(
            'label' => 'Safety Lite',
            'limit' => 12,
            'window' => 180,
        );
    }

    public static function all()
    {
        $data = get_option(self::OPTION, array());
        if (!is_array($data)) {
            $data = array();
        }
        $data += array(
            'blocked' => array(),
            'enabled' => false,
            'mode' => '',
            'country_lookup' => false,
            'mail' => '',
            'bots' => array(),
            'audit' => array(),
            'blocks_seen' => array(),
            'protect' => array(),
        );
        if (!isset($data['protect']) || !is_array($data['protect'])) {
            $data['protect'] = array();
        }
        foreach (array('blocked', 'bots', 'audit', 'blocks_seen') as $key) {
            if (!isset($data[$key]) || !is_array($data[$key])) {
                $data[$key] = array();
            }
        }
        return $data;
    }

    public static function save($data)
    {
        update_option(self::OPTION, $data, false);
    }

    public static function enabled()
    {
        return !empty(self::all()['enabled']);
    }

    public static function set_enabled($on)
    {
        $data = self::all();
        $data['enabled'] = (bool) $on;
        $data['mode'] = $on ? 'lite' : '';
        self::save($data);
    }

    public static function mode()
    {
        return self::enabled() ? 'lite' : '';
    }

    public static function country_lookup()
    {
        return !empty(self::all()['country_lookup']);
    }

    public static function set_country_lookup($on)
    {
        $data = self::all();
        $data['country_lookup'] = (bool) $on;
        self::save($data);
    }

    public static function mail()
    {
        $mail = trim((string) (self::all()['mail'] ?? ''));
        if (is_email($mail)) {
            return $mail;
        }
        $admin = (string) get_option('admin_email');
        return is_email($admin) ? $admin : '';
    }

    public static function set_mail($mail)
    {
        $data = self::all();
        $mail = sanitize_email((string) $mail);
        $data['mail'] = is_email($mail) ? $mail : '';
        self::save($data);
    }

    public static function normalise($ip)
    {
        if (!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return '';
        }
        $packed = inet_pton($ip);
        if ($packed === false) {
            return '';
        }
        $text = inet_ntop($packed);
        return $text === false ? '' : $text;
    }

    public static function activate()
    {
        self::all();
    }

    public static function blocked_key($ip)
    {
        $ip = self::normalise($ip);
        foreach (self::all()['blocked'] as $key => $row) {
            if (self::normalise((string) $key) === $ip) {
                return (string) $key;
            }
        }
        return '';
    }

    public static function is_blocked($ip)
    {
        return self::blocked_key($ip) !== '';
    }

    public static function release($ip)
    {
        $key = self::blocked_key($ip);
        if ($key === '') {
            return;
        }
        self::release_key($key, 'Released');
    }

    public static function release_key($key, $how = 'Released')
    {
        $data = self::all();
        if (!isset($data['blocked'][$key]) || !is_array($data['blocked'][$key])) {
            return;
        }
        $row = $data['blocked'][$key];
        $count = (int) ($row['blocks'] ?? 0);
        if ($count < 1) {
            $count = 1;
        }
        $data['blocks_seen'][$key] = max($count, (int) ($data['blocks_seen'][$key] ?? 0));
        $event = self::audit_row($key, $how, $row, $count);
        $event['at'] = time();
        $data['audit'][] = $event;
        unset($data['blocked'][$key]);
        self::save($data);
        delete_transient(self::hit_key((string) $key));
    }

    public static function remember_block($key, array $row)
    {
        $data = self::all();
        $count = (int) ($data['blocks_seen'][$key] ?? 0) + 1;
        $data['blocks_seen'][$key] = $count;
        $row['blocks'] = $count;
        if (!isset($row['until'])) {
            $row['until'] = 'Manual';
        }
        $data['blocked'][$key] = $row;
        $data['audit'][] = self::audit_row($key, 'Blocked', $row, $count);
        self::save($data);
        return $data['blocked'][$key];
    }

    public static function blocks_label($count)
    {
        $count = (int) $count;
        if ($count < 1) {
            return 'Any';
        }
        if ($count === 1) {
            return '1st';
        }
        if ($count === 2) {
            return '2nd';
        }
        if ($count === 3) {
            return '3rd';
        }
        return (string) $count;
    }

    private static function audit_row($key, $what, array $row, $count)
    {
        $paths = isset($row['paths']) && is_array($row['paths']) ? array_values($row['paths']) : array();
        return array(
            'at' => (int) ($row['at'] ?? time()),
            'ip' => (string) $key,
            'what' => (string) $what,
            'mode' => (string) ($row['mode'] ?? ''),
            'who' => (string) ($row['who'] ?? ''),
            'country' => (string) ($row['country'] ?? ''),
            'paths' => $paths,
            'blocks' => (int) $count,
        );
    }

    /**
     * @param array<string,int> $hits
     * @return array{0:array<string,int>,1:bool,2:bool}
     */
    public static function decide(array $hits, $path, $now, $limit, $window)
    {
        $fresh = array();
        foreach ($hits as $seen => $at) {
            if (($now - (float) $at) <= $window) {
                $fresh[(string) $seen] = round((float) $at, 1);
            }
        }
        $counted = !isset($fresh[$path]);
        $fresh[$path] = round((float) $now, 1);
        $tripped = $counted && count($fresh) >= $limit;
        return array($fresh, $counted, $tripped);
    }

    /**
     * @param array<string,int> $hits
     * @return int[]
     */
    public static function gaps(array $hits)
    {
        $times = array_values($hits);
        sort($times);
        $gaps = array();
        $previous = null;
        foreach ($times as $at) {
            if ($previous !== null) {
                $gaps[] = round((float) $at - (float) $previous, 1);
            }
            $previous = (float) $at;
        }
        return $gaps;
    }

    /**
     * @return bool True when this request is the one that blocks the address.
     */
    public static function track($ip, $path)
    {
        if (self::mode() !== 'lite') {
            return false;
        }
        $ip = self::normalise($ip);
        if ($ip === '') {
            return false;
        }
        $now = round(microtime(true), 1);
        $key = self::hit_key($ip);
        $hits = get_transient($key);
        if (!is_array($hits)) {
            $hits = array();
        }
        $rule = self::lite();
        list($fresh, $counted, $tripped) = self::decide($hits, $path, $now, (int) $rule['limit'], (int) $rule['window']);
        set_transient($key, $fresh, (int) $rule['window']);
        if (!$counted || !$tripped || self::is_blocked($ip)) {
            return false;
        }
        $place = TIB_Org_Mail::country($ip);
        self::remember_block($ip, array(
            'at' => $now,
            'paths' => array_keys($fresh),
            'mode' => $rule['label'],
            'who' => '',
            'gaps' => self::gaps($fresh),
            'country' => $place['name'],
            'until' => 'Manual',
        ));
        delete_transient($key);
        TIB_Org_Mail::blocked($ip, self::all()['blocked'][$ip]);
        return true;
    }

    public static function hit_key($ip)
    {
        return 'tib_org_' . md5($ip);
    }

    public static function format_time($unix)
    {
        return wp_date('j M Y, g:i a', (int) $unix, new DateTimeZone('Pacific/Auckland'));
    }

    public static function format_gaps($gaps)
    {
        if (!is_array($gaps) || $gaps === array()) {
            return '';
        }
        $parts = array();
        foreach ($gaps as $gap) {
            $parts[] = number_format((float) $gap, 1, '.', '') . 's';
        }
        return implode(', ', $parts);
    }
}
