<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Tracks AI crawler visits server-side.
 */
class KICC_Tracker
{
    /**
     * Registers the early frontend hook.
     */
    public static function init()
    {
        add_action('init', array(__CLASS__, 'maybe_track'), 1);
    }

    /**
     * Detects known AI crawlers and sends a non-blocking tracking ping.
     */
    public static function maybe_track()
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }

        $settings = self::get_settings();
        $tracking_key = isset($settings['tracking_key']) ? (string) $settings['tracking_key'] : '';
        if ('' === $tracking_key) {
            return;
        }

        $user_agent = self::get_user_agent();
        if ('' === $user_agent) {
            return;
        }

        $bot = KICC_Catalog::match_bot($user_agent);
        if (null === $bot) {
            return;
        }

        $path = self::get_request_path();

        // Clientseitige Drosselung, BEVOR wir schreiben oder senden: verhindert,
        // dass gespoofter Bot-Traffic (User-Agent: GPTBot ...) die Kundenseite ueber
        // update_option()/wp_remote_post() pro Request ausbremst oder als Relay
        // missbraucht wird. 10-Minuten-Dedupe pro Bot+Pfad plus hartes Stundenlimit.
        if (!self::should_track($bot, $path)) {
            return;
        }

        self::increment_local_count($bot);
        self::send_tracking_ping($tracking_key, $bot, $path);
    }

    /**
     * Client-side dedupe (10 min per bot+path) plus hourly cap per site.
     *
     * @param string $bot Exact bot name.
     * @param string $path Request path.
     * @return bool
     */
    private static function should_track($bot, $path)
    {
        $dedupe_key = 'kicc_seen_' . md5($bot . '|' . $path);
        if (false !== get_transient($dedupe_key)) {
            return false;
        }

        $hour_key = 'kicc_cap_' . gmdate('YmdH');
        $count = (int) get_transient($hour_key);
        if ($count >= KICC_HOURLY_LIMIT) {
            return false;
        }

        set_transient($dedupe_key, 1, 10 * MINUTE_IN_SECONDS);
        set_transient($hour_key, $count + 1, HOUR_IN_SECONDS);

        return true;
    }

    /**
     * Returns local matched crawler visits over a day window.
     *
     * @param int $days Number of days.
     * @return int
     */
    public static function get_local_total($days)
    {
        $days = max(1, (int) $days);
        $counts = get_option(KICC_OPTION_LOCAL_COUNTS, array());
        if (!is_array($counts)) {
            return 0;
        }

        $total = 0;
        $today = current_time('timestamp');

        for ($i = 0; $i < $days; $i++) {
            $date = wp_date('Y-m-d', $today - ($i * DAY_IN_SECONDS));
            if (isset($counts[$date]['total'])) {
                $total += (int) $counts[$date]['total'];
            }
        }

        return $total;
    }

    /**
     * Returns local matched crawler visits grouped by day.
     *
     * @param int $days Number of days.
     * @return array<string,int>
     */
    public static function get_daily_totals($days)
    {
        $days = max(1, (int) $days);
        $counts = get_option(KICC_OPTION_LOCAL_COUNTS, array());
        if (!is_array($counts)) {
            $counts = array();
        }

        $totals = array();
        $today = current_time('timestamp');

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = wp_date('Y-m-d', $today - ($i * DAY_IN_SECONDS));
            $totals[$date] = isset($counts[$date]['total']) ? (int) $counts[$date]['total'] : 0;
        }

        return $totals;
    }

    /**
     * @return array<string,string>
     */
    private static function get_settings()
    {
        $settings = get_option(KICC_OPTION_SETTINGS, array());
        if (!is_array($settings)) {
            return array(
                'tracking_key' => '',
            );
        }

        return array(
            'tracking_key' => isset($settings['tracking_key']) ? (string) $settings['tracking_key'] : '',
        );
    }

    /**
     * @return string
     */
    private static function get_user_agent()
    {
        if (!isset($_SERVER['HTTP_USER_AGENT'])) {
            return '';
        }

        $user_agent = sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT']));
        $user_agent = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $user_agent);

        return substr($user_agent, 0, 1024);
    }

    /**
     * @return string
     */
    private static function get_request_path()
    {
        $request_uri = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '/'));
        $request_uri = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $request_uri);

        // Query-String entfernen: nur der reine Pfad wird an KI-Console gemeldet,
        // damit keine potenziell sensiblen Query-Parameter das Plugin verlassen.
        $query_pos = strpos($request_uri, '?');
        if (false !== $query_pos) {
            $request_uri = substr($request_uri, 0, $query_pos);
        }

        $request_uri = sanitize_text_field($request_uri);

        if ('' === $request_uri || '/' !== $request_uri[0]) {
            return '/';
        }

        return substr($request_uri, 0, 2048);
    }

    /**
     * @param string $tracking_key Tracking key.
     * @param string $bot Exact bot name from catalog.
     * @param string $path Request path.
     */
    private static function send_tracking_ping($tracking_key, $bot, $path)
    {
        $endpoint = KICC_Catalog::get_track_endpoint();
        if ('' === $endpoint) {
            return;
        }

        try {
            $response = wp_remote_post(
                $endpoint,
                array(
                    'timeout'     => 1,
                    'blocking'    => false,
                    // redirection=0: der Key-tragende POST darf keinem Redirect auf
                    // einen Fremd-Host folgen (Sekundaerpfad zur Key-Exfiltration).
                    // track.php antwortet ohnehin direkt mit 204.
                    'redirection' => 0,
                    'body'        => array(
                        'k' => $tracking_key,
                        'b' => $bot,
                        'u' => $path,
                        't' => time(),
                        'v' => KICC_Catalog::get_version(),
                    ),
                    'headers'     => array(
                        'User-Agent' => 'KI-Console Connect/' . KICC_VERSION . '; ' . home_url('/'),
                    ),
                )
            );

            if (is_wp_error($response)) {
                return;
            }
        } catch (Throwable $exception) {
            return;
        }
    }

    /**
     * @param string $bot Exact bot name from catalog.
     */
    private static function increment_local_count($bot)
    {
        $counts = get_option(KICC_OPTION_LOCAL_COUNTS, array());
        if (!is_array($counts)) {
            $counts = array();
        }

        $today = wp_date('Y-m-d', current_time('timestamp'));

        if (!isset($counts[$today]) || !is_array($counts[$today])) {
            $counts[$today] = array(
                'total' => 0,
                'bots'  => array(),
            );
        }

        $counts[$today]['total'] = isset($counts[$today]['total']) ? (int) $counts[$today]['total'] + 1 : 1;

        if (!isset($counts[$today]['bots']) || !is_array($counts[$today]['bots'])) {
            $counts[$today]['bots'] = array();
        }

        $counts[$today]['bots'][$bot] = isset($counts[$today]['bots'][$bot]) ? (int) $counts[$today]['bots'][$bot] + 1 : 1;
        $counts = self::prune_counts($counts);

        if (false === get_option(KICC_OPTION_LOCAL_COUNTS, false)) {
            add_option(KICC_OPTION_LOCAL_COUNTS, $counts, '', 'no');
        } else {
            update_option(KICC_OPTION_LOCAL_COUNTS, $counts);
        }
    }

    /**
     * @param array<string,mixed> $counts Counts.
     * @return array<string,mixed>
     */
    private static function prune_counts($counts)
    {
        $oldest = wp_date('Y-m-d', current_time('timestamp') - (45 * DAY_IN_SECONDS));

        foreach (array_keys($counts) as $date) {
            if ((string) $date < $oldest) {
                unset($counts[$date]);
            }
        }

        return $counts;
    }
}
