<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles the self-updating KI-Console crawler catalog.
 */
class KICC_Catalog
{
    /**
     * Per-request cache of the resolved catalog. Der Tracker laeuft bei JEDEM
     * Frontend-Request; ohne diesen Cache wuerde get_catalog() pro Request
     * mehrfach das Transient/die Option lesen (ohne Object-Cache = DB-Queries).
     *
     * @var array<string,mixed>|null
     */
    private static $request_cache = null;

    /**
     * Registers cron handlers.
     */
    public static function init()
    {
        add_action(KICC_CRON_HOOK, array(__CLASS__, 'refresh_catalog_scheduled'));
    }

    /**
     * Activation hook.
     */
    public static function activate()
    {
        // No network request and no scheduled event on activation. The plugin
        // ships with the complete bot catalogue and works fully offline; it
        // only refreshes the catalogue from ki-console.com once an
        // administrator has explicitly connected the site by storing an API
        // token. See schedule_refresh() and refresh_catalog_scheduled().
        self::seed_local_catalog();

        if (false === get_option(KICC_OPTION_SEEN_CATALOG_VERSION, false)) {
            add_option(KICC_OPTION_SEEN_CATALOG_VERSION, self::get_version(), '', 'no');
        }
    }

    /**
     * Stores the bundled catalogue so the plugin is fully usable offline.
     */
    private static function seed_local_catalog()
    {
        if (false === get_option(KICC_OPTION_CATALOG, false)) {
            add_option(KICC_OPTION_CATALOG, self::fallback_catalog(), '', 'no');
        }
    }

    /**
     * Whether the site may contact ki-console.com for catalogue updates.
     *
     * @return bool
     */
    public static function remote_refresh_allowed()
    {
        return class_exists('KICC_Connect') && KICC_Connect::is_connected();
    }

    /**
     * Cron callback. Refreshes only while the site is connected; otherwise it
     * removes its own schedule, so an installation that was disconnected (or
     * updated from an older version) stops contacting us on its own.
     */
    public static function refresh_catalog_scheduled()
    {
        if (!self::remote_refresh_allowed()) {
            wp_clear_scheduled_hook(KICC_CRON_HOOK);

            return;
        }

        self::refresh_catalog();
    }

    /**
     * Deactivation hook.
     */
    public static function deactivate()
    {
        wp_clear_scheduled_hook(KICC_CRON_HOOK);
    }

    /**
     * Ensures the daily refresh event exists.
     */
    public static function schedule_refresh()
    {
        if (!self::remote_refresh_allowed()) {
            wp_clear_scheduled_hook(KICC_CRON_HOOK);

            return;
        }

        if (!wp_next_scheduled(KICC_CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', KICC_CRON_HOOK);
        }
    }

    /**
     * Fetches the remote catalog and persists it when valid.
     *
     * @return array<string,mixed>
     */
    public static function refresh_catalog()
    {
        try {
            $catalog = self::fetch_remote_catalog();
            if (is_array($catalog) && self::is_valid_catalog($catalog)) {
                self::store_catalog($catalog);

                return $catalog;
            }
        } catch (Throwable $exception) {
            // Catalog refresh must never break the site.
        }

        return self::get_catalog();
    }

    /**
     * Returns the best available catalog without doing network I/O.
     *
     * @return array<string,mixed>
     */
    public static function get_catalog()
    {
        if (null !== self::$request_cache) {
            return self::$request_cache;
        }

        $cached = get_transient(KICC_TRANSIENT_CATALOG);
        if (is_array($cached) && self::is_valid_catalog($cached)) {
            self::$request_cache = $cached;

            return self::$request_cache;
        }

        $stored = get_option(KICC_OPTION_CATALOG, array());
        if (is_array($stored) && self::is_valid_catalog($stored)) {
            set_transient(KICC_TRANSIENT_CATALOG, $stored, DAY_IN_SECONDS);
            self::$request_cache = $stored;

            return self::$request_cache;
        }

        self::$request_cache = self::fallback_catalog();

        return self::$request_cache;
    }

    /**
     * @return list<array{name:string,group:string}>
     */
    public static function get_bots()
    {
        $catalog = self::get_catalog();

        return isset($catalog['bots']) && is_array($catalog['bots']) ? $catalog['bots'] : array();
    }

    /**
     * @return array<string,string>
     */
    public static function get_bot_groups()
    {
        $groups = array();

        foreach (self::get_bots() as $bot) {
            if (!isset($bot['name'], $bot['group'])) {
                continue;
            }

            $groups[(string) $bot['name']] = (string) $bot['group'];
        }

        return $groups;
    }

    /**
     * Matches an exact catalog bot name as a case-insensitive substring in the user agent.
     *
     * @param string $user_agent HTTP user agent.
     * @return string|null
     */
    public static function match_bot($user_agent)
    {
        $user_agent = (string) $user_agent;
        if ('' === $user_agent) {
            return null;
        }

        $names = array();
        foreach (self::get_bots() as $bot) {
            if (isset($bot['name']) && '' !== (string) $bot['name']) {
                $names[] = (string) $bot['name'];
            }
        }

        usort(
            $names,
            static function ($a, $b) {
                return strlen($b) <=> strlen($a);
            }
        );

        foreach ($names as $name) {
            if (false !== stripos($user_agent, $name)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @return int
     */
    public static function get_version()
    {
        $catalog = self::get_catalog();

        return isset($catalog['catalog_version']) ? max(1, (int) $catalog['catalog_version']) : 1;
    }

    /**
     * @return string
     */
    public static function get_updated()
    {
        $catalog = self::get_catalog();

        return isset($catalog['updated']) ? (string) $catalog['updated'] : '2026-07-27';
    }

    /**
     * @return string
     */
    public static function get_track_endpoint()
    {
        $catalog = self::get_catalog();
        $endpoint = isset($catalog['track_endpoint']) ? (string) $catalog['track_endpoint'] : '';

        if ('' === $endpoint || !self::is_safe_url($endpoint)) {
            return 'https://ki-console.com/track.php';
        }

        return $endpoint;
    }

    /**
     * @return int
     */
    public static function get_bot_count()
    {
        return count(self::get_bots());
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function fetch_remote_catalog()
    {
        $response = wp_remote_get(
            KICC_CATALOG_URL,
            array(
                'timeout'     => 5,
                'redirection' => 3,
                // Deliberately anonymous: the catalogue is a public file,
                // so there is no reason to tell us which site is asking.
                'headers'     => array(
                    'Accept'     => 'application/json',
                    'User-Agent' => 'KI-Console Connect/' . KICC_VERSION,
                ),
            )
        );

        if (is_wp_error($response)) {
            return null;
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        if (200 !== $status) {
            return null;
        }

        $body = (string) wp_remote_retrieve_body($response);
        if ('' === $body || strlen($body) > 524288) {
            return null;
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return null;
        }

        return self::normalize_catalog($decoded);
    }

    /**
     * @param array<string,mixed> $catalog Catalog payload.
     * @return array<string,mixed>
     */
    private static function normalize_catalog($catalog)
    {
        $bots = array();
        if (isset($catalog['bots']) && is_array($catalog['bots'])) {
            foreach ($catalog['bots'] as $bot) {
                if (!is_array($bot)) {
                    continue;
                }

                $name = isset($bot['name']) ? sanitize_text_field((string) $bot['name']) : '';
                $group = isset($bot['group']) ? sanitize_key((string) $bot['group']) : 'training';

                if ('' === $name || strlen($name) > 128) {
                    continue;
                }

                $bots[] = array(
                    'name'  => $name,
                    'group' => '' !== $group ? $group : 'training',
                );
            }
        }

        $groups = array();
        if (isset($catalog['groups']) && is_array($catalog['groups'])) {
            foreach ($catalog['groups'] as $key => $label) {
                $safe_key = sanitize_key((string) $key);
                if ('' === $safe_key) {
                    continue;
                }

                $groups[$safe_key] = sanitize_text_field((string) $label);
            }
        }

        if (array() === $groups) {
            $groups = self::fallback_groups();
        }

        $endpoint = isset($catalog['track_endpoint']) ? esc_url_raw((string) $catalog['track_endpoint']) : '';
        if ('' === $endpoint || !self::is_safe_url($endpoint)) {
            $endpoint = 'https://ki-console.com/track.php';
        }

        $version = isset($catalog['catalog_version']) ? (int) $catalog['catalog_version'] : 1;

        return array(
            'catalog_version' => max(1, $version),
            'updated'         => isset($catalog['updated']) ? sanitize_text_field((string) $catalog['updated']) : gmdate('Y-m-d'),
            'bot_count'       => count($bots),
            'track_endpoint'  => $endpoint,
            'groups'          => $groups,
            'bots'            => $bots,
        );
    }

    /**
     * @param array<string,mixed> $catalog Catalog payload.
     * @return bool
     */
    private static function is_valid_catalog($catalog)
    {
        if (!isset($catalog['catalog_version'], $catalog['track_endpoint'], $catalog['bots'])) {
            return false;
        }

        if ((int) $catalog['catalog_version'] < 1 || !is_array($catalog['bots']) || array() === $catalog['bots']) {
            return false;
        }

        if (!self::is_safe_url((string) $catalog['track_endpoint'])) {
            return false;
        }

        foreach ($catalog['bots'] as $bot) {
            if (!is_array($bot) || empty($bot['name'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string,mixed> $catalog Catalog payload.
     */
    private static function store_catalog($catalog)
    {
        set_transient(KICC_TRANSIENT_CATALOG, $catalog, DAY_IN_SECONDS);
        self::$request_cache = $catalog;

        if (false === get_option(KICC_OPTION_CATALOG, false)) {
            add_option(KICC_OPTION_CATALOG, $catalog, '', 'no');
        } else {
            update_option(KICC_OPTION_CATALOG, $catalog);
        }
    }

    /**
     * @return bool
     */
    /**
     * Der Tracking-Ping traegt den geheimen tracking_key. Das Ziel darf daher
     * NIEMALS aus (potenziell vergifteten) Katalogdaten frei bestimmbar sein:
     * Scheme, Host und Pfad werden hart auf den KI-Console-Host gepinnt. Ein
     * manipulierter track_endpoint (Fremd-Host) wird so verworfen und faellt auf
     * den festen Standard zurueck.
     *
     * @return bool
     */
    private static function is_safe_url($url)
    {
        $url = (string) $url;
        if ('' === $url) {
            return false;
        }

        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        if (!empty($parts['user']) || !empty($parts['pass'])) {
            return false;
        }

        $catalog_host = strtolower((string) wp_parse_url(KICC_CATALOG_URL, PHP_URL_HOST));
        $host = strtolower((string) $parts['host']);
        $path = isset($parts['path']) ? (string) $parts['path'] : '';

        return 'https' === strtolower((string) $parts['scheme'])
            && '' !== $catalog_host
            && $host === $catalog_host
            && '/track.php' === $path;
    }

    /**
     * @return array<string,string>
     */
    private static function fallback_groups()
    {
        return array(
            'live'     => 'On-demand fetch: a user asked an AI to read this page now.',
            'training' => 'Autonomous training / data-collection crawler.',
            'search'   => 'Search / index crawler whose index can feed AI answers.',
        );
    }

    /**
     * Bundled catalog used when no remote or persisted catalog is available.
     *
     * @return array<string,mixed>
     */
    private static function fallback_catalog()
    {
        return array(
            'catalog_version' => 1,
            'updated'         => '2026-07-27',
            'bot_count'       => 53,
            'track_endpoint'  => 'https://ki-console.com/track.php',
            'groups'          => self::fallback_groups(),
            'bots'            => array(
                array('name' => 'ChatGPT-User', 'group' => 'live'),
                array('name' => 'OAI-SearchBot', 'group' => 'live'),
                array('name' => 'Claude-User', 'group' => 'live'),
                array('name' => 'Claude-SearchBot', 'group' => 'live'),
                array('name' => 'Perplexity-User', 'group' => 'live'),
                array('name' => 'Meta-ExternalFetcher', 'group' => 'live'),
                array('name' => 'MistralAI-User', 'group' => 'live'),
                array('name' => 'DuckAssistBot', 'group' => 'live'),
                array('name' => 'Google-CloudVertexBot', 'group' => 'live'),
                array('name' => 'Kimi-User', 'group' => 'live'),
                array('name' => 'Manus-User', 'group' => 'live'),
                array('name' => 'NotebookLM', 'group' => 'live'),
                array('name' => 'kagi-fetcher', 'group' => 'live'),
                array('name' => 'Gemini-Deep-Research', 'group' => 'live'),
                array('name' => 'GPTBot', 'group' => 'training'),
                array('name' => 'ClaudeBot', 'group' => 'training'),
                array('name' => 'anthropic-ai', 'group' => 'training'),
                array('name' => 'Claude-Web', 'group' => 'training'),
                array('name' => 'Google-Extended', 'group' => 'training'),
                array('name' => 'Applebot-Extended', 'group' => 'training'),
                array('name' => 'meta-externalagent', 'group' => 'training'),
                array('name' => 'Amazonbot', 'group' => 'training'),
                array('name' => 'Bytespider', 'group' => 'training'),
                array('name' => 'CCBot', 'group' => 'training'),
                array('name' => 'PerplexityBot', 'group' => 'training'),
                array('name' => 'cohere-training-data-crawler', 'group' => 'training'),
                array('name' => 'cohere-ai', 'group' => 'training'),
                array('name' => 'AI2Bot', 'group' => 'training'),
                array('name' => 'Diffbot', 'group' => 'training'),
                array('name' => 'ImagesiftBot', 'group' => 'training'),
                array('name' => 'Webzio-Extended', 'group' => 'training'),
                array('name' => 'DeepSeekBot', 'group' => 'training'),
                array('name' => 'TongyiBot', 'group' => 'training'),
                array('name' => 'YiyanBot', 'group' => 'training'),
                array('name' => 'ChatGLM-Spider', 'group' => 'training'),
                array('name' => 'bedrockbot', 'group' => 'training'),
                array('name' => 'PhindBot', 'group' => 'training'),
                array('name' => 'Bravebot', 'group' => 'training'),
                array('name' => 'omgili', 'group' => 'training'),
                array('name' => 'PanguBot', 'group' => 'training'),
                array('name' => 'Timpibot', 'group' => 'training'),
                array('name' => 'YouBot', 'group' => 'training'),
                array('name' => 'PetalBot', 'group' => 'training'),
                array('name' => 'Googlebot', 'group' => 'search'),
                array('name' => 'GoogleOther', 'group' => 'search'),
                array('name' => 'Bingbot', 'group' => 'search'),
                array('name' => 'DuckDuckBot', 'group' => 'search'),
                array('name' => 'ExaBot', 'group' => 'search'),
                array('name' => 'TavilyBot', 'group' => 'search'),
                array('name' => 'LinkupBot', 'group' => 'search'),
                array('name' => 'YandexAdditional', 'group' => 'search'),
                array('name' => 'iAskBot', 'group' => 'search'),
                array('name' => 'Applebot', 'group' => 'search'),
            ),
        );
    }
}
