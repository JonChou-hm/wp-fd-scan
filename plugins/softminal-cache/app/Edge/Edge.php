<?php

namespace SoftminalCache\App\Edge;

use SoftminalCache\App\Cache\Config;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Caches in front of the site: Cloudflare, Bunny and Varnish. Whenever our own cache is purged
 * (everything or some URLs), the same purge is queued for them and sent once, when the request ends.
 * Bunny serves the site's files, not its pages, so only "everything" clears its pull zone.
 *
 * Kept in its own option, not in the settings: the Cloudflare token and the Bunny key are secrets and
 * must never be exported, kept in the settings history or shown back. They are sealed (Secret) or come
 * from `SOFTMINAL_CACHE_CLOUDFLARE_TOKEN` / `SOFTMINAL_CACHE_BUNNY_KEY` in wp-config.php.
 *
 * @phpstan-import-type Zone from Bunny
 * @phpstan-type Last array{at: int, ok: bool, message: string}|null
 * @phpstan-type BunnyData array{key: string, zone_id: int, zone_name: string, hostname: string, purge: bool, last: Last}
 * @phpstan-type Data array{cloudflare: array{token: string, zone_id: string, zone_name: string, purge: bool, last: Last}, bunny: BunnyData, varnish: array{enabled: bool, target: string, last: Last}}
 */
final class Edge
{
    const OPTION = 'softminal_cache_edge';

    const TOKEN_CONSTANT = 'SOFTMINAL_CACHE_CLOUDFLARE_TOKEN';

    const BUNNY_CONSTANT = 'SOFTMINAL_CACHE_BUNNY_KEY';

    /** URL purges sent to Varnish per request; past this, everything is purged instead. */
    const MAX_VARNISH_URLS = 50;

    private static bool $all = false;

    /** @var array<string, true> */
    private static array $urls = [];

    private static bool $scheduled = false;

    public function init(): void
    {
        add_action('softminal_cache_purged_all', [self::class, 'queueAll']);
        add_action('softminal_cache_purged_url', [self::class, 'queueUrl']);
    }

    /** @return Data */
    public static function get(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $cf     = isset($stored['cloudflare']) && is_array($stored['cloudflare']) ? $stored['cloudflare'] : [];
        $vn     = isset($stored['varnish']) && is_array($stored['varnish']) ? $stored['varnish'] : [];
        $bn     = isset($stored['bunny']) && is_array($stored['bunny']) ? $stored['bunny'] : [];

        return [
            'cloudflare' => [
                'token'     => (string) ($cf['token'] ?? ''),
                'zone_id'   => (string) ($cf['zone_id'] ?? ''),
                'zone_name' => (string) ($cf['zone_name'] ?? ''),
                'purge'     => (bool) ($cf['purge'] ?? true),
                'last'      => self::last($cf['last'] ?? null),
            ],
            'bunny' => [
                'key'       => (string) ($bn['key'] ?? ''),
                'zone_id'   => max(0, (int) ($bn['zone_id'] ?? 0)),
                'zone_name' => (string) ($bn['zone_name'] ?? ''),
                'hostname'  => (string) ($bn['hostname'] ?? ''),
                'purge'     => (bool) ($bn['purge'] ?? true),
                'last'      => self::last($bn['last'] ?? null),
            ],
            'varnish' => [
                'enabled' => (bool) ($vn['enabled'] ?? false),
                'target'  => Varnish::cleanTarget((string) ($vn['target'] ?? '')) ?? '',
                'last'    => self::last($vn['last'] ?? null),
            ],
        ];
    }

    /** The Cloudflare token: the wp-config.php constant, or the sealed stored one. */
    public static function token(): ?string
    {
        if (defined(self::TOKEN_CONSTANT) && is_string(constant(self::TOKEN_CONSTANT)) && constant(self::TOKEN_CONSTANT) !== '') {
            return (string) constant(self::TOKEN_CONSTANT);
        }
        $sealed = self::get()['cloudflare']['token'];

        return $sealed === '' ? null : Secret::open($sealed);
    }

    /**
     * Look up this site's zone with a token and remember both.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function connect(string $token): array
    {
        if (!self::mayManage()) {
            return ['ok' => false, 'error' => self::networkOnly()];
        }
        $fromConstant = self::fromConstant();
        $token        = $fromConstant ? (string) self::token() : trim($token);
        if ($token === '' || strlen($token) > 200 || preg_match('/^[A-Za-z0-9_-]+$/', $token) !== 1) {
            return ['ok' => false, 'error' => __('That does not look like a Cloudflare API token.', 'softminal-cache')];
        }

        $zone = Cloudflare::findZone($token, self::siteHost());
        if (!$zone['ok']) {
            return ['ok' => false, 'error' => (string) ($zone['error'] ?? '')];
        }

        $data = self::get();
        $data['cloudflare']['token']     = $fromConstant ? '' : Secret::seal($token);
        $data['cloudflare']['zone_id']   = (string) ($zone['zone_id'] ?? '');
        $data['cloudflare']['zone_name'] = (string) ($zone['zone_name'] ?? '');
        $data['cloudflare']['last']      = null;
        self::put($data);

        return ['ok' => true];
    }

    /**
     * Whether the current user may connect, disconnect, switch purging or clear the whole zone. A token
     * set in wp-config.php is shared by every site of a network, so there only a network admin may
     * (WP-CLI and cron count as the server; an anonymous web request does not).
     */
    public static function mayManage(): bool
    {
        return !self::fromConstant() || !is_multisite() || self::serverContext() || current_user_can('manage_network_options');
    }

    /** WP-CLI or a cron run: the server acting, not a visitor. An anonymous web request is not one. */
    public static function serverContext(): bool
    {
        return (defined('WP_CLI') && WP_CLI) || wp_doing_cron();
    }

    public static function networkOnly(): string
    {
        return __('On a network, only a network admin can use the Cloudflare token set in wp-config.php.', 'softminal-cache');
    }

    /** The Bunny API key: the wp-config.php constant, or the sealed stored one. */
    public static function bunnyKey(): ?string
    {
        if (self::bunnyFromConstant()) {
            return (string) constant(self::BUNNY_CONSTANT);
        }
        $sealed = self::get()['bunny']['key'];

        return $sealed === '' ? null : Secret::open($sealed);
    }

    public static function bunnyFromConstant(): bool
    {
        return defined(self::BUNNY_CONSTANT) && is_string(constant(self::BUNNY_CONSTANT)) && constant(self::BUNNY_CONSTANT) !== '';
    }

    /** Same rule as Cloudflare: a key in wp-config.php is the network's, so only a network admin uses it. */
    public static function bunnyMayManage(): bool
    {
        return !self::bunnyFromConstant() || !is_multisite() || self::serverContext() || current_user_can('manage_network_options');
    }

    public static function bunnyNetworkOnly(): string
    {
        return __('On a network, only a network admin can use the Bunny key set in wp-config.php.', 'softminal-cache');
    }

    /**
     * Find this site's pull zone with a key and remember both. With several zones and none chosen, the
     * zones come back for the admin to pick one.
     *
     * @return array{ok: bool, error?: string, zones?: list<Zone>}
     */
    public static function bunnyConnect(string $key, int $zoneId = 0): array
    {
        if (!self::bunnyMayManage()) {
            return ['ok' => false, 'error' => self::bunnyNetworkOnly()];
        }
        $fromConstant = self::bunnyFromConstant();
        $key          = $fromConstant ? (string) self::bunnyKey() : trim($key);
        if ($key === '' || strlen($key) > 200 || preg_match('/^[A-Za-z0-9-]{20,200}$/', $key) !== 1) {
            return ['ok' => false, 'error' => __('That does not look like a Bunny API key. Copy it from Account settings → API key in bunny.net.', 'softminal-cache')];
        }

        $found = Bunny::zones($key, Config::hosts());
        if (!$found['ok']) {
            return ['ok' => false, 'error' => (string) ($found['error'] ?? '')];
        }
        $zones = $found['zones'] ?? [];
        if ($zones === []) {
            /* translators: %s: the site's domain name */
            $format = __('No pull zone in this Bunny account has %s as its origin. Create one in bunny.net with your site’s address as the origin URL, then connect again.', 'softminal-cache');

            return ['ok' => false, 'error' => sprintf($format, self::siteHost())];
        }
        $zone = count($zones) === 1 ? $zones[0] : null;
        foreach ($zones as $candidate) {
            if ($candidate['id'] === $zoneId) {
                $zone = $candidate;
            }
        }
        if ($zone === null) {
            return ['ok' => false, 'zones' => $zones, 'error' => __('Several pull zones use this site. Choose one.', 'softminal-cache')];
        }

        $data          = self::get();
        $data['bunny'] = [
            'key'       => $fromConstant ? '' : Secret::seal($key),
            'zone_id'   => $zone['id'],
            'zone_name' => $zone['name'],
            'hostname'  => $zone['hostname'],
            'purge'     => $data['bunny']['purge'],
            'last'      => null,
        ];
        self::put($data);

        return ['ok' => true];
    }

    public static function bunnyDisconnect(): void
    {
        $data          = self::get();
        $data['bunny'] = ['key' => '', 'zone_id' => 0, 'zone_name' => '', 'hostname' => '', 'purge' => $data['bunny']['purge'], 'last' => null];
        self::put($data);
    }

    public static function disconnect(): void
    {
        $data = self::get();
        $data['cloudflare'] = ['token' => '', 'zone_id' => '', 'zone_name' => '', 'purge' => $data['cloudflare']['purge'], 'last' => null];
        self::put($data);
    }

    /**
     * Save the switches and the Varnish address.
     *
     * @param array<string, mixed> $input `cloudflare_purge`, `bunny_purge`, `varnish_enabled`, `varnish_target`.
     * @return array{ok: bool, error?: string}
     */
    public static function save(array $input): array
    {
        $data = self::get();
        if (array_key_exists('varnish_target', $input)) {
            $target = Varnish::cleanTarget((string) $input['varnish_target']);
            if ($target === null) {
                return ['ok' => false, 'error' => __('Enter where Varnish listens as host:port (like 127.0.0.1:6081), or leave it empty for this site’s own address.', 'softminal-cache')];
            }
            // On a network, a site's admin must not make the server send requests to any address they like.
            if ($target !== '' && $target !== $data['varnish']['target'] && is_multisite() && !current_user_can('manage_network_options')) {
                return ['ok' => false, 'error' => __('On a network, only a network admin can set the Varnish address.', 'softminal-cache')];
            }
            $data['varnish']['target'] = $target;
        }
        if (array_key_exists('varnish_enabled', $input)) {
            $data['varnish']['enabled'] = (bool) filter_var($input['varnish_enabled'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('cloudflare_purge', $input)) {
            $purge = (bool) filter_var($input['cloudflare_purge'], FILTER_VALIDATE_BOOLEAN);
            if ($purge !== $data['cloudflare']['purge'] && !self::mayManage()) {
                return ['ok' => false, 'error' => self::networkOnly()];
            }
            $data['cloudflare']['purge'] = $purge;
        }
        if (array_key_exists('bunny_purge', $input)) {
            $purge = (bool) filter_var($input['bunny_purge'], FILTER_VALIDATE_BOOLEAN);
            if ($purge !== $data['bunny']['purge'] && !self::bunnyMayManage()) {
                return ['ok' => false, 'error' => self::bunnyNetworkOnly()];
            }
            $data['bunny']['purge'] = $purge;
        }
        self::put($data);

        return ['ok' => true];
    }

    /**
     * What the screen shows. Never the token or the key.
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $data = self::get();

        return [
            'cloudflare' => [
                'connected'    => $data['cloudflare']['zone_id'] !== '' && self::token() !== null,
                // Stored, but the salts changed since: it has to be entered again.
                'unreadable'   => $data['cloudflare']['zone_id'] !== '' && self::token() === null,
                'constant'     => self::fromConstant(),
                'canManage'    => self::mayManage(),
                'zone'         => $data['cloudflare']['zone_name'],
                'purge'        => $data['cloudflare']['purge'],
                'last'         => $data['cloudflare']['last'],
            ],
            'bunny' => [
                'connected'  => $data['bunny']['zone_id'] > 0 && self::bunnyKey() !== null,
                'unreadable' => $data['bunny']['zone_id'] > 0 && self::bunnyKey() === null,
                'constant'   => self::bunnyFromConstant(),
                'canManage'  => self::bunnyMayManage(),
                'zone'       => $data['bunny']['zone_name'],
                'cdnUrl'     => $data['bunny']['hostname'] === '' ? '' : 'https://' . $data['bunny']['hostname'],
                'purge'      => $data['bunny']['purge'],
                'last'       => $data['bunny']['last'],
            ],
            'varnish'  => $data['varnish'],
            'siteHost' => self::siteHost(),
        ];
    }

    public static function queueAll(): void
    {
        if (!self::cloudflareOn() && !self::varnishOn() && !self::bunnyOn()) {
            return;
        }
        self::$all = true;
        self::schedule();
    }

    /** @param mixed $url */
    public static function queueUrl($url): void
    {
        if (!is_string($url) || $url === '' || (!self::cloudflareOn() && !self::varnishOn())) {
            return;
        }
        self::$urls[$url] = true;
        self::schedule();
    }

    /** Send what was queued in this request. Runs at shutdown; the purge buttons call it at once. */
    public static function flush(): void
    {
        $all  = self::$all;
        $urls = array_keys(self::$urls);
        self::$all  = false;
        self::$urls = [];
        self::$scheduled = false;
        if (!$all && $urls === []) {
            return;
        }

        $data = self::get();
        if (self::cloudflareOn()) {
            $token = (string) self::token();
            $zone  = $data['cloudflare']['zone_id'];
            // A shared (network) token clears the whole zone only for a network admin; for anyone else
            // "everything" means this site's homepage plus what changed, never the other sites' pages.
            $zoneWide = $all && self::mayManage();
            $files    = $all && !$zoneWide ? array_values(array_unique(array_merge([home_url('/')], $urls))) : $urls;
            $reply    = $zoneWide ? Cloudflare::purgeAll($token, $zone) : Cloudflare::purgeUrls($token, $zone, $files);
            $data['cloudflare']['last'] = self::result($reply, $zoneWide, count($files));
        }
        // Bunny holds files, not pages: a page purge leaves it alone, "everything" clears the zone.
        if ($all && self::bunnyOn() && self::bunnyMayManage()) {
            $data['bunny']['last'] = self::result(Bunny::purgeZone((string) self::bunnyKey(), $data['bunny']['zone_id']), true, 0);
        }
        if (self::varnishOn()) {
            $target = $data['varnish']['target'];
            $home   = home_url('/');
            if ($all || count($urls) > self::MAX_VARNISH_URLS) {
                $reply = Varnish::purge($target, $home, '/', true);
            } else {
                $reply = ['ok' => true];
                foreach ($urls as $url) {
                    $path  = (string) wp_parse_url($url, PHP_URL_PATH);
                    $query = (string) wp_parse_url($url, PHP_URL_QUERY);
                    $reply = Varnish::purge($target, $home, ($path === '' ? '/' : $path) . ($query !== '' ? '?' . $query : ''), false);
                    if (!$reply['ok']) {
                        break;
                    }
                }
            }
            $data['varnish']['last'] = self::result($reply, $all, count($urls));
        }
        // Only the results are written, on top of what is stored now.
        $stored = self::get();
        $stored['cloudflare']['last'] = $data['cloudflare']['last'];
        $stored['varnish']['last']    = $data['varnish']['last'];
        $stored['bunny']['last']      = $data['bunny']['last'];
        self::put($stored);
    }

    public static function cloudflareOn(): bool
    {
        $cf = self::get()['cloudflare'];

        return $cf['purge'] && $cf['zone_id'] !== '' && self::token() !== null;
    }

    public static function bunnyOn(): bool
    {
        $bunny = self::get()['bunny'];

        return $bunny['purge'] && $bunny['zone_id'] > 0 && self::bunnyKey() !== null;
    }

    public static function varnishOn(): bool
    {
        return self::get()['varnish']['enabled'];
    }

    public static function fromConstant(): bool
    {
        return defined(self::TOKEN_CONSTANT) && is_string(constant(self::TOKEN_CONSTANT)) && constant(self::TOKEN_CONSTANT) !== '';
    }

    private static function schedule(): void
    {
        if (!self::$scheduled) {
            self::$scheduled = true;
            add_action('shutdown', [self::class, 'flush']);
        }
    }

    /**
     * @param array{ok: bool, error?: string} $reply
     * @return array{at: int, ok: bool, message: string}
     */
    private static function result(array $reply, bool $all, int $count): array
    {
        if (!$reply['ok']) {
            return ['at' => time(), 'ok' => false, 'message' => (string) ($reply['error'] ?? '')];
        }
        /* translators: %d: number of web addresses */
        $some = _n('%d address cleared.', '%d addresses cleared.', $count, 'softminal-cache');

        return ['at' => time(), 'ok' => true, 'message' => $all ? __('Everything cleared.', 'softminal-cache') : sprintf($some, $count)];
    }

    /**
     * @param mixed $value
     * @return Last
     */
    private static function last($value): ?array
    {
        if (!is_array($value) || !isset($value['at'])) {
            return null;
        }

        return ['at' => (int) $value['at'], 'ok' => (bool) ($value['ok'] ?? false), 'message' => (string) ($value['message'] ?? '')];
    }

    /** @param Data $data */
    private static function put(array $data): void
    {
        update_option(self::OPTION, $data, false);
    }

    private static function siteHost(): string
    {
        $hosts = Config::hosts();

        return $hosts[0] ?? '';
    }
}
