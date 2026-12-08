<?php

if (!defined('ABSPATH')) {
    exit;
}

class TIB_Org_Gate
{
    public static function handle()
    {
        if (!TIB_Org_Store::enabled()) {
            return;
        }
        if (is_user_logged_in() || wp_doing_cron()) {
            return;
        }
        if (self::left_alone() || !self::is_page_view()) {
            return;
        }
        $path = self::path();
        if ($path === '' || self::is_static($path)) {
            return;
        }
        if (!self::counts_here()) {
            return;
        }
        $ip = self::client_ip();
        if ($ip === '' || self::is_server($ip)) {
            return;
        }
        if (self::is_search_crawler($ip)) {
            return;
        }
        $bot = self::bot_refused();
        if ($bot !== '') {
            self::note_block($ip, 'Bot', $bot);
            self::finish(true);
        }
        if (TIB_Org_Store::is_blocked($ip)) {
            self::finish(false);
        }
        if (TIB_Org_Store::track($ip, $path)) {
            self::finish(true);
        }
    }

    public static function client_ip()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        return TIB_Org_Store::normalise($ip);
    }

    public static function path()
    {
        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = (string) wp_parse_url($uri, PHP_URL_PATH);
        if ($path === '') {
            return '';
        }
        $path = '/' . ltrim($path, '/');
        if ($path !== '/') {
            $path = untrailingslashit($path) . '/';
        }
        return $path;
    }

    private static function note_block($ip, $mode, $who)
    {
        $ip = TIB_Org_Store::normalise($ip);
        if ($ip === '' || TIB_Org_Store::is_blocked($ip)) {
            return;
        }
        $place = TIB_Org_Mail::country($ip);
        $row = TIB_Org_Store::remember_block($ip, array(
            'at' => time(),
            'paths' => array(self::path()),
            'mode' => (string) $mode,
            'who' => (string) $who,
            'gaps' => array(),
            'country' => $place['name'],
            'until' => 'Manual',
        ));
        TIB_Org_Mail::blocked($ip, $row);
    }

    private static function bot_refused()
    {
        $saved = TIB_Org_Store::all()['bots'];
        if (!is_array($saved)) {
            return '';
        }
        foreach (TIB_Org_Admin::named_bots() as $name) {
            if (isset($saved[$name]) && !(int) $saved[$name] && self::claims_name($name)) {
                return $name;
            }
        }
        return '';
    }

    private static function claims_name($name)
    {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        if ($ua === '' || $name === '') {
            return false;
        }
        $pattern = '/(?<![A-Za-z0-9])' . preg_quote($name, '/') . '(?![A-Za-z0-9])/i';
        return preg_match($pattern, $ua) === 1;
    }

    private static function counts_here()
    {
        return is_singular() || is_front_page() || is_home();
    }

    private static function is_server($ip)
    {
        $server = isset($_SERVER['SERVER_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_ADDR'])) : '';
        return $server !== '' && $ip === $server;
    }

    private static function is_page_view()
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
        return $method === 'GET' || $method === 'HEAD';
    }

    private static function left_alone()
    {
        if (is_admin()) {
            return true;
        }
        $path = self::path();
        $prefixes = array(
            '/wp-admin/',
            '/wp-login.php',
            '/wp-cron.php',
            '/xmlrpc.php',
            '/wp-json/',
        );
        foreach ($prefixes as $prefix) {
            if ($path === $prefix || strpos($path, $prefix) === 0) {
                return true;
            }
        }
        return false;
    }

    private static function is_static($path)
    {
        return (bool) preg_match('/\.(?:css|js|map|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|eot)$/i', $path);
    }

    private static function is_search_crawler($ip)
    {
        $key = 'tib_org_bot_' . md5($ip);
        $cached = get_transient($key);
        if ($cached === 'yes' || $cached === 'no') {
            return $cached === 'yes';
        }
        $yes = self::lookup_crawler($ip);
        set_transient($key, $yes ? 'yes' : 'no', $yes ? 7 * DAY_IN_SECONDS : DAY_IN_SECONDS);
        return $yes;
    }

    private static function lookup_crawler($ip)
    {
        $host = @gethostbyaddr($ip);
        if (!is_string($host) || $host === '' || $host === $ip) {
            return false;
        }
        $host = strtolower($host);
        $suffixes = array('.googlebot.com', '.google.com', '.search.msn.com');
        $matched = false;
        foreach ($suffixes as $suffix) {
            $len = strlen($suffix);
            if (strlen($host) > $len && substr($host, -$len) === $suffix) {
                $matched = true;
                break;
            }
        }
        if (!$matched) {
            return false;
        }
        $found = array();
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A + DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (!empty($record['ip'])) {
                        $found[] = (string) $record['ip'];
                    }
                    if (!empty($record['ipv6'])) {
                        $found[] = (string) $record['ipv6'];
                    }
                }
            }
        }
        if ($found === array()) {
            $one = gethostbyname($host);
            if (is_string($one) && $one !== $host) {
                $found[] = $one;
            }
        }
        $ip = TIB_Org_Store::normalise($ip);
        foreach ($found as $row) {
            if (TIB_Org_Store::normalise($row) === $ip) {
                return true;
            }
        }
        return false;
    }

    private static function finish($warning)
    {
        status_header(403);
        nocache_headers();
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow');
        echo '<!DOCTYPE html><html lang="en-NZ"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<meta name="robots" content="noindex,nofollow">';
        echo '<title>You’ve been blocked by The I.T. Bear Guardian</title>';
        wp_register_style('the-it-bear-guardian-block', false, array(), TIB_ORG_VERSION);
        wp_enqueue_style('the-it-bear-guardian-block');
        wp_add_inline_style('the-it-bear-guardian-block', 'body{margin:0;font:18px/1.4 Georgia,serif;color:#1d2327;background:#fff}main{max-width:28rem;margin:12vh auto;padding:0 1.25rem;text-align:center}p{margin:1rem 0 0}');
        wp_print_styles('the-it-bear-guardian-block');
        echo '</head><body><main>';
        echo '<svg xmlns="http://www.w3.org/2000/svg" width="72" height="72" viewBox="0 0 72 72" aria-hidden="true">';
        echo '<circle cx="22" cy="22" r="10" fill="#1d2327"/><circle cx="50" cy="22" r="10" fill="#1d2327"/>';
        echo '<circle cx="36" cy="42" r="20" fill="#1d2327"/><circle cx="28" cy="40" r="2.5" fill="#fff"/><circle cx="44" cy="40" r="2.5" fill="#fff"/>';
        echo '</svg>';
        echo '<p>You’ve been blocked by The I.T. Bear Guardian.</p>';
        if ($warning) {
            echo '<p>Further requests from this address will be refused.</p>';
        }
        echo '</main></body></html>';
        exit;
    }
}
