<?php

namespace SoftminalCache\App\ObjectCache;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\DropIn;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Edge\Edge;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The Redis object cache, managed from the plugin: settings, a connection test, turning the drop-in
 * (wp-content/object-cache.php) on and off, and emptying this site's part of Redis.
 *
 * The drop-in is one file for the whole network, so its settings are a network option and, on a
 * network, only a network admin changes them. Another plugin's or the host's object-cache.php is never
 * replaced. Every clear deletes only keys under this site's prefix; Redis itself is never flushed.
 *
 * @phpstan-type Settings array{enabled: bool, scheme: string, host: string, port: int, socket: string, database: int, prefix: string, password: string, timeout: float, maxttl: int}
 */
final class ObjectCache
{
    const OPTION = 'softminal_cache_object_cache';

    const MARKER = 'Softminal Cache object-cache drop-in';

    /** Settings a wp-config.php constant can set instead (SOFTMINAL_CACHE_REDIS_{NAME}). */
    const CONSTANTS = ['host' => 'HOST', 'port' => 'PORT', 'socket' => 'SOCKET', 'database' => 'DATABASE', 'prefix' => 'PREFIX', 'scheme' => 'SCHEME', 'password' => 'PASSWORD'];

    /** @return Settings */
    public static function defaults(): array
    {
        return [
            'enabled'  => false,
            'scheme'   => 'tcp',
            'host'     => '127.0.0.1',
            'port'     => 6379,
            'socket'   => '',
            'database' => 0,
            'prefix'   => self::defaultPrefix(),
            'password' => '',
            'timeout'  => 1.0,
            'maxttl'   => 0,
        ];
    }

    /**
     * Stored settings (the password stays sealed).
     *
     * @return Settings
     */
    public static function settings(): array
    {
        $stored = get_site_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $sealed = isset($stored['password']) && is_string($stored['password']) ? $stored['password'] : '';
        unset($stored['password']);
        $clean             = self::sanitize($stored, self::defaults());
        $clean['password'] = $sealed;

        return $clean;
    }

    /**
     * Clean submitted settings over the stored ones. A typed password is sealed; an empty one keeps the
     * stored password, and `clear_password` removes it.
     *
     * @param array<string, mixed> $input
     * @param Settings             $stored
     * @return Settings
     */
    public static function sanitize(array $input, array $stored): array
    {
        $clean = $stored;
        if (array_key_exists('enabled', $input)) {
            $clean['enabled'] = (bool) filter_var($input['enabled'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($input['scheme']) && in_array($input['scheme'], ['tcp', 'tls'], true)) {
            $clean['scheme'] = (string) $input['scheme'];
        }
        if (isset($input['host'])) {
            $host = strtolower(trim((string) $input['host']));
            if (self::validHost($host)) {
                $clean['host'] = $host;
            }
        }
        if (isset($input['port']) && is_numeric($input['port']) && (int) $input['port'] >= 1 && (int) $input['port'] <= 65535) {
            $clean['port'] = (int) $input['port'];
        }
        if (isset($input['socket'])) {
            $socket = trim((string) $input['socket']);
            if ($socket === '' || (strpos($socket, '/') === 0 && strpos($socket, '..') === false && strlen($socket) <= 200 && !preg_match('/[\x00-\x1F]/', $socket))) {
                $clean['socket'] = $socket;
            }
        }
        if (isset($input['database']) && is_numeric($input['database']) && (int) $input['database'] >= 0 && (int) $input['database'] <= 255) {
            $clean['database'] = (int) $input['database'];
        }
        if (isset($input['prefix'])) {
            $prefix = preg_replace('/[^A-Za-z0-9_.-]/', '', (string) $input['prefix']) ?? '';
            if ($prefix !== '' && strlen($prefix) <= 40) {
                $clean['prefix'] = $prefix;
            }
        }
        if (isset($input['timeout']) && is_numeric($input['timeout'])) {
            $clean['timeout'] = max(0.1, min(5.0, (float) $input['timeout']));
        }
        if (isset($input['maxttl']) && is_numeric($input['maxttl'])) {
            $clean['maxttl'] = max(0, min(30 * 86400, (int) $input['maxttl']));
        }
        if (!empty($input['clear_password'])) {
            $clean['password'] = '';
        } elseif (isset($input['password']) && is_string($input['password']) && $input['password'] !== '' && strlen($input['password']) <= 500) {
            $sealed = self::seal($input['password']);
            if ($sealed !== null) {
                $clean['password'] = $sealed;
            }
        }

        return $clean;
    }

    /**
     * Save new connection settings. While the object cache is on, the new connection must work first,
     * and the drop-in is rewritten to use it (starting clean).
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string}
     */
    public static function save(array $input): array
    {
        if (!self::mayManage()) {
            return ['ok' => false, 'error' => self::networkOnly()];
        }
        unset($input['enabled']);
        $stored = self::settings();
        $next   = self::sanitize($input, $stored);
        // The saved password belongs to the server it was saved for: a new address needs it typed again.
        if (!self::sameServer($stored, $next) && $next['password'] === $stored['password']) {
            $next['password'] = '';
        }
        if ($next['enabled']) {
            $test = self::test($next);
            if (!$test['ok']) {
                return ['ok' => false, 'error' => (string) $test['error']];
            }
            if (!self::writeDropIn($next)) {
                return ['ok' => false, 'error' => self::writeError()];
            }
            self::clear($next);
        }
        self::store($next);

        return ['ok' => true];
    }

    /**
     * Turn the object cache on: the connection must work and no other object-cache.php may be in the way.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function enable(): array
    {
        if (!self::mayManage()) {
            return ['ok' => false, 'error' => self::networkOnly()];
        }
        $blocker = self::blocker();
        if ($blocker !== null) {
            return ['ok' => false, 'error' => $blocker];
        }
        $settings = self::settings();
        $test     = self::test($settings);
        if (!$test['ok']) {
            return ['ok' => false, 'error' => (string) $test['error']];
        }
        // Whatever this prefix holds may be from an earlier time: start clean.
        self::clear($settings);
        if (!self::writeDropIn($settings)) {
            return ['ok' => false, 'error' => self::writeError()];
        }
        $settings['enabled'] = true;
        self::store($settings);

        return ['ok' => true];
    }

    /** @return array{ok: bool, error?: string} */
    public static function disable(): array
    {
        if (!self::mayManage()) {
            return ['ok' => false, 'error' => self::networkOnly()];
        }
        self::teardown();

        return ['ok' => true];
    }

    /**
     * The plugin is being deactivated. The drop-in serves every site of a network, so one site's
     * deactivation leaves it; a network-wide one (or a network admin) removes it.
     */
    public static function deactivate(bool $networkWide): void
    {
        if (!is_multisite() || $networkWide || current_user_can('manage_network_options')) {
            self::teardown();
        }
    }

    /** Remove our drop-in and empty this site's keys. Runs on deactivate and uninstall too. */
    public static function teardown(): void
    {
        $settings = self::settings();
        if ($settings['enabled']) {
            $settings['enabled'] = false;
            self::store($settings);
        }
        if (self::dropInStatus() === 'ours') {
            // This request still runs on the drop-in: stop it writing to Redis, so the clear below is the last word.
            $current = $GLOBALS['wp_object_cache'] ?? null;
            if (is_object($current) && method_exists($current, 'is_connected') && method_exists($current, 'close')) {
                $current->close();
            }
            wp_delete_file(self::dropInPath());
            self::clear($settings);
        }
    }

    /**
     * Empty this site's object cache now.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function flush(): array
    {
        if (!self::mayManage()) {
            return ['ok' => false, 'error' => self::networkOnly()];
        }
        if (!self::clear(self::settings())) {
            return ['ok' => false, 'error' => __('Redis could not be reached, so nothing was cleared.', 'softminal-cache')];
        }
        if (function_exists('wp_cache_flush_runtime')) {
            wp_cache_flush_runtime();
        }

        return ['ok' => true];
    }

    /**
     * Try a connection with these settings.
     *
     * @param Settings    $settings
     * @param string|null $password A password typed for this test only; null uses the stored one.
     * @return array{ok: bool, error: ?string, version?: string, memory?: string, keys?: int}
     */
    public static function test(array $settings, ?string $password = null): array
    {
        $redis = self::connect($settings, $error, $password);
        if ($redis === null) {
            return ['ok' => false, 'error' => $error];
        }
        try {
            $info = $redis->info();
            $keys = self::countKeys($redis, self::effective($settings)['prefix']);
            $redis->close();
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        return [
            'ok'      => true,
            'error'   => null,
            'version' => is_array($info) ? (string) ($info['redis_version'] ?? '') : '',
            'memory'  => is_array($info) ? (string) ($info['used_memory_human'] ?? '') : '',
            'keys'    => $keys,
        ];
    }

    /**
     * Whether two settings point at the same Redis server (as the drop-in would see them).
     *
     * @param Settings $a
     * @param Settings $b
     */
    public static function sameServer(array $a, array $b): bool
    {
        $a = self::effective($a);
        $b = self::effective($b);

        return [$a['scheme'], $a['host'], $a['port'], $a['socket']] === [$b['scheme'], $b['host'], $b['port'], $b['socket']];
    }

    /**
     * Everything the screen shows. Never contains the password.
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $settings = self::settings();
        $current  = $GLOBALS['wp_object_cache'] ?? null;
        $ours     = self::dropInStatus() === 'ours';
        $live     = null;
        if ($ours && is_object($current) && method_exists($current, 'is_connected')) {
            $live = ['connected' => (bool) $current->is_connected(), 'error' => property_exists($current, 'error') ? $current->error : null];
        }
        $shown = $settings;
        unset($shown['password']);

        return [
            'settings'    => $shown,
            'hasPassword' => $settings['password'] !== '' || defined('SOFTMINAL_CACHE_REDIS_PASSWORD'),
            'constants'   => self::fromConstants(),
            'extension'   => class_exists('Redis') ? (string) phpversion('redis') : null,
            'dropIn'      => self::dropInStatus(),
            'blocker'     => self::blocker(),
            'live'        => $live,
            'canManage'   => self::mayManage(),
            'canSeal'     => self::canSeal(),
            'multisite'   => is_multisite(),
        ];
    }

    /** "missing", "ours" or "foreign". */
    public static function dropInStatus(): string
    {
        $path = self::dropInPath();
        if (!file_exists($path)) {
            return 'missing';
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, header check only
        $head = (string) file_get_contents($path, false, null, 0, 2048);

        return strpos($head, self::MARKER) !== false ? 'ours' : 'foreign';
    }

    public static function dropInPath(): string
    {
        return WP_CONTENT_DIR . '/object-cache.php';
    }

    /** What keeps the object cache from being turned on here, in plain words, or null. */
    public static function blocker(): ?string
    {
        if (!class_exists('Redis')) {
            return __('This server’s PHP has no Redis extension (phpredis). Ask your host to add it.', 'softminal-cache');
        }
        if (self::dropInStatus() === 'foreign') {
            $by = Compat::overlaps('object-cache');
            /* translators: %s: name of another plugin, e.g. Redis Object Cache */
            return $by !== null ? sprintf(__('%s already runs an object cache on this site, so this one stays off.', 'softminal-cache'), $by)
                : __('This site already has an object cache from another plugin or your host (wp-content/object-cache.php), so this one stays off.', 'softminal-cache');
        }

        return null;
    }

    /**
     * Whether the current user may change the object cache. The drop-in serves every site of a network,
     * so there only a network admin may (WP-CLI and cron count as the server).
     */
    public static function mayManage(): bool
    {
        return !is_multisite() || Edge::serverContext() || current_user_can('manage_network_options');
    }

    public static function networkOnly(): string
    {
        return __('The object cache serves every site of the network, so only a network admin can change it.', 'softminal-cache');
    }

    /**
     * The settings laid over by wp-config.php constants, as the drop-in will see them.
     *
     * @param Settings $settings
     * @return Settings
     */
    public static function effective(array $settings): array
    {
        foreach (self::CONSTANTS as $key => $name) {
            if ($key !== 'password' && defined('SOFTMINAL_CACHE_REDIS_' . $name)) {
                $value          = constant('SOFTMINAL_CACHE_REDIS_' . $name);
                $settings[$key] = in_array($key, ['port', 'database'], true) ? (int) $value : (string) $value;
            }
        }

        return $settings;
    }

    /**
     * Settings set in wp-config.php (shown read-only).
     *
     * @return list<string>
     */
    public static function fromConstants(): array
    {
        $set = [];
        foreach (self::CONSTANTS as $key => $name) {
            if (defined('SOFTMINAL_CACHE_REDIS_' . $name)) {
                $set[] = $key;
            }
        }

        return $set;
    }

    /** A password can be stored only with the site's own salts in wp-config.php (the drop-in reads them before the database). */
    public static function canSeal(): bool
    {
        return defined('AUTH_KEY') && defined('AUTH_SALT') && function_exists('sodium_crypto_secretbox');
    }

    /** The default prefix: unique per WordPress install, so sites sharing one Redis never mix. */
    public static function defaultPrefix(): string
    {
        global $table_prefix;
        $db = defined('DB_NAME') ? (string) DB_NAME : '';

        return 'smc_' . substr(md5($db . '|' . (string) $table_prefix . '|' . ABSPATH), 0, 8);
    }

    /** The marker file the drop-in leaves while Redis is out, so the next connection starts clean. */
    public static function flagFile(): string
    {
        return Config::networkRoot() . 'object-cache-down';
    }

    /**
     * @param Settings    $settings
     * @param string|null $error    Why the connection failed.
     * @param string|null $password A password to use instead of the stored one.
     */
    public static function connect(array $settings, ?string &$error = null, ?string $password = null): ?\Redis
    {
        if (!class_exists('Redis')) {
            $error = __('This server’s PHP has no Redis extension (phpredis). Ask your host to add it.', 'softminal-cache');

            return null;
        }
        $s = self::effective($settings);
        try {
            $redis   = new \Redis();
            $timeout = (float) $s['timeout'];
            if ($s['socket'] !== '') {
                $ok = $redis->connect($s['socket'], 0, $timeout);
            } else {
                $ok = $redis->connect(($s['scheme'] === 'tls' ? 'tls://' : '') . $s['host'], $s['port'], $timeout, null, 0, $timeout);
            }
            if (!$ok) {
                throw new \RuntimeException('');
            }
            if (defined('SOFTMINAL_CACHE_REDIS_PASSWORD')) {
                $password = (string) SOFTMINAL_CACHE_REDIS_PASSWORD;
            } elseif ($password === null) {
                $password = self::open($s['password']);
            }
            if ($password !== '' && !$redis->auth($password)) {
                $error = __('Redis did not accept the password.', 'softminal-cache');

                return null;
            }
            if ($s['database'] > 0 && !$redis->select($s['database'])) {
                /* translators: %d: Redis database number */
                $error = sprintf(__('Redis has no database %d.', 'softminal-cache'), $s['database']);

                return null;
            }
            $redis->ping();

            return $redis;
        } catch (\Throwable $e) {
            $where = $s['socket'] !== '' ? $s['socket'] : $s['host'] . ':' . $s['port'];
            $why   = trim($e->getMessage());
            /* translators: 1: Redis address, e.g. 127.0.0.1:6379, 2: the error Redis gave */
            $error = sprintf(__('Could not connect to Redis at %1$s. %2$s', 'softminal-cache'), $where, $why);

            return null;
        }
    }

    /**
     * Delete every key under this site's prefix. Never FLUSHDB: other apps may share the database.
     *
     * @param Settings $settings
     */
    public static function clear(array $settings): bool
    {
        $redis = self::connect($settings);
        if ($redis === null) {
            return false;
        }
        try {
            $redis->setOption(\Redis::OPT_SCAN, \Redis::SCAN_RETRY);
            $cursor = null;
            do {
                $keys = $redis->scan($cursor, self::effective($settings)['prefix'] . ':*', 1000);
                if (is_array($keys) && $keys !== []) {
                    $redis->del($keys);
                }
            } while ($cursor > 0);
            $redis->close();
        } catch (\Throwable $e) {
            return false;
        }
        if (file_exists(self::flagFile())) {
            wp_delete_file(self::flagFile());
        }

        return true;
    }

    /** How many keys this site has in Redis (counted up to 100,000, then stops). */
    private static function countKeys(\Redis $redis, string $prefix): int
    {
        $redis->setOption(\Redis::OPT_SCAN, \Redis::SCAN_RETRY);
        $cursor = null;
        $count  = 0;
        do {
            $keys   = $redis->scan($cursor, $prefix . ':*', 1000);
            $count += is_array($keys) ? count($keys) : 0;
        } while ($cursor > 0 && $count < 100000);

        return $count;
    }

    /** @param Settings $settings */
    private static function writeDropIn(array $settings): bool
    {
        if (self::dropInStatus() === 'foreign') {
            return false;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled template
        $template = (string) file_get_contents(SOFTMINAL_CACHE_DIR . 'drop-in/object-cache.php');
        $baked    = [
            'scheme'   => $settings['scheme'],
            'host'     => $settings['host'],
            'port'     => $settings['port'],
            'socket'   => $settings['socket'],
            'database' => $settings['database'],
            'prefix'   => $settings['prefix'],
            'password' => $settings['password'],
            'timeout'  => $settings['timeout'],
            'maxttl'   => $settings['maxttl'],
            'flag'     => self::flagFile(),
        ];
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Writes the settings as a PHP literal into the drop-in
        $code = str_replace("'{{SETTINGS}}'", var_export($baked, true), $template);

        return DropIn::writeFile(self::dropInPath(), $code);
    }

    private static function writeError(): string
    {
        return __('wp-content/object-cache.php could not be written. Check that WordPress can write to the wp-content folder.', 'softminal-cache');
    }

    /** @param Settings $settings */
    private static function store(array $settings): void
    {
        update_site_option(self::OPTION, $settings);
    }

    private static function validHost(string $host): bool
    {
        return (bool) preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/', $host) || filter_var($host, FILTER_VALIDATE_IP) !== false;
    }

    private static function seal(string $plain): ?string
    {
        if (!self::canSeal()) {
            return null;
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key())); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing binary ciphertext
    }

    private static function open(string $sealed): string
    {
        $raw = base64_decode($sealed, true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading the stored ciphertext back
        if (!self::canSeal() || $raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return '';
        }
        try {
            $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::key());
        } catch (\Throwable $e) {
            return '';
        }

        return is_string($plain) ? $plain : '';
    }

    /** The same key the drop-in derives, from the salts in wp-config.php (it runs before wp_salt() exists). */
    private static function key(): string
    {
        return hash('sha256', (string) constant('AUTH_KEY') . (string) constant('AUTH_SALT') . '|softminal-cache redis', true);
    }
}
