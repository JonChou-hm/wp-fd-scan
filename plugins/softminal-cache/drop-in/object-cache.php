<?php
/**
 * Softminal Cache object-cache drop-in (Redis).
 *
 * Written by the Softminal Cache plugin; turning the object cache off in the plugin removes this file.
 * It stands on its own (it needs nothing from the plugin's folder), keeps every cached value in Redis
 * under this site's own prefix, and falls back to a cache that lasts one request whenever Redis cannot
 * be reached, so the site never breaks because Redis is down.
 *
 * Settings come from the plugin, or from these wp-config.php constants, which win:
 * SOFTMINAL_CACHE_REDIS_HOST, _PORT, _SOCKET, _PASSWORD, _DATABASE, _PREFIX, _SCHEME (tcp or tls),
 * _TIMEOUT. SOFTMINAL_CACHE_REDIS_DISABLED set to true makes every request use the one-request cache.
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride.Prohibited -- An object-cache drop-in must define core's WP_Object_Cache, the wp_cache_*() functions and the $wp_object_cache global.

if (!class_exists('WP_Object_Cache')) {
    /**
     * The object cache: a copy for this request in memory, everything else in Redis.
     */
    class WP_Object_Cache
    {
        /** @var array<string, mixed> */
        private $settings;

        /** @var \Redis|null */
        private $redis = null;

        /** @var bool */
        private $connected = false;

        /** @var string|null Why Redis is not used on this request. */
        public $error = null;

        /** @var array<string, mixed> This request's copies, by full key. */
        private $cache = [];

        /** @var array<string, bool> */
        private $global_groups = [];

        /** @var array<string, bool> */
        private $non_persistent_groups = [];

        /** @var string */
        private $blog_prefix = '1';

        /** @var bool */
        private $multisite;

        /** @var int */
        public $cache_hits = 0;

        /** @var int */
        public $cache_misses = 0;

        /** @var int Round trips to Redis on this request. */
        public $redis_calls = 0;

        /** @param array<string, mixed> $settings */
        public function __construct(array $settings)
        {
            $this->settings    = $settings;
            $this->multisite   = function_exists('is_multisite') && is_multisite();
            $this->blog_prefix = $this->multisite && function_exists('get_current_blog_id') ? (string) get_current_blog_id() : '1';
            $this->connect();
        }

        /** Whether Redis is used on this request. */
        public function is_connected(): bool
        {
            return $this->connected;
        }

        /**
         * @param int|string $key
         * @param mixed $data
         * @param string $group
         * @param int $expire
         * @return bool
         */
        public function add($key, $data, $group = 'default', $expire = 0)
        {
            if (function_exists('wp_suspend_cache_addition') && wp_suspend_cache_addition()) {
                return false;
            }
            $id = $this->id($key, $group);
            if ($id === null) {
                return false;
            }
            if (isset($this->cache[$id]) || array_key_exists($id, $this->cache)) {
                return false;
            }
            if ($this->persistent($group)) {
                $done = $this->call(function (\Redis $redis) use ($id, $data, $expire) {
                    return $redis->set($id, $this->encode($data), $this->options($expire, 'nx'));
                });
                // False from Redis means the key exists; a lost connection falls back to this request's cache.
                if ($done !== true && $this->connected) {
                    return false;
                }
            }
            $this->cache[$id] = $this->copy($data);

            return true;
        }
        /**
         * @return array<int|string, bool>

         * @param string $group
         * @param int $expire
         * @param array<int|string, mixed> $data
         */
        public function add_multiple(array $data, $group = 'default', $expire = 0)
        {
            $result = [];
            foreach ($data as $key => $value) {
                $result[$key] = $this->add($key, $value, $group, $expire);
            }

            return $result;
        }

        /**
         * @param int|string $key
         * @param mixed $data
         * @param string $group
         * @param int $expire
         * @return bool
         */
        public function replace($key, $data, $group = 'default', $expire = 0)
        {
            $id = $this->id($key, $group);
            if ($id === null) {
                return false;
            }
            if ($this->persistent($group)) {
                $done = $this->call(function (\Redis $redis) use ($id, $data, $expire) {
                    return $redis->set($id, $this->encode($data), $this->options($expire, 'xx'));
                });
                if ($done !== true && ($this->connected || !array_key_exists($id, $this->cache))) {
                    return false;
                }
            } elseif (!array_key_exists($id, $this->cache)) {
                return false;
            }
            $this->cache[$id] = $this->copy($data);

            return true;
        }

        /**
         * @param int|string $key
         * @param mixed $data
         * @param string $group
         * @param int $expire
         * @return bool
         */
        public function set($key, $data, $group = 'default', $expire = 0)
        {
            $id = $this->id($key, $group);
            if ($id === null) {
                return false;
            }
            if ($this->persistent($group)) {
                $done = $this->call(function (\Redis $redis) use ($id, $data, $expire) {
                    return $redis->set($id, $this->encode($data), $this->options($expire));
                });
                if ($done !== true && $this->connected) {
                    return false;
                }
            }
            $this->cache[$id] = $this->copy($data);

            return true;
        }
        /**
         * @return array<int|string, bool>

         * @param string $group
         * @param int $expire
         * @param array<int|string, mixed> $data
         */
        public function set_multiple(array $data, $group = 'default', $expire = 0)
        {
            $result = [];
            $ids    = [];
            foreach ($data as $key => $value) {
                $id = $this->id($key, $group);
                if ($id === null) {
                    $result[$key] = false;
                    continue;
                }
                $ids[$key]        = $id;
                $this->cache[$id] = $this->copy($value);
                $result[$key]     = true;
            }
            if ($ids !== [] && $this->persistent($group)) {
                $done = $this->call(function (\Redis $redis) use ($ids, $data, $expire) {
                    $pipe = $redis->multi(\Redis::PIPELINE);
                    foreach ($ids as $key => $id) {
                        $pipe->set($id, $this->encode($data[$key]), $this->options($expire));
                    }

                    return $pipe->exec();
                });
                if (!is_array($done) && $this->connected) {
                    foreach (array_keys($ids) as $key) {
                        $result[$key] = false;
                    }
                }
            }

            return $result;
        }

        /**
         * @param int|string $key
         * @param string $group
         * @param bool $force
         * @param bool|null $found
         * @return mixed
         */
        public function get($key, $group = 'default', $force = false, &$found = null)
        {
            $id = $this->id($key, $group);
            if ($id === null) {
                $found = false;

                return false;
            }
            if (array_key_exists($id, $this->cache) && (!$force || !$this->persistent($group))) {
                $found = true;
                ++$this->cache_hits;

                return $this->copy($this->cache[$id]);
            }
            if (!$this->persistent($group)) {
                $found = false;
                ++$this->cache_misses;

                return false;
            }
            $raw = $this->call(function (\Redis $redis) use ($id) {
                return $redis->get($id);
            });
            if (!is_string($raw)) {
                $found = false;
                ++$this->cache_misses;

                return false;
            }
            $value = $this->decode($raw, $found);
            if (!$found) {
                ++$this->cache_misses;

                return false;
            }
            ++$this->cache_hits;
            $this->cache[$id] = $value;

            return $this->copy($value);
        }
        /**
         * @return array<int|string, mixed>

         * @param array<int|string, int|string> $keys
         * @param string $group
         * @param bool $force
         */
        public function get_multiple($keys, $group = 'default', $force = false)
        {
            $values  = [];
            $missing = [];
            foreach ($keys as $key) {
                $id = $this->id($key, $group);
                if ($id === null) {
                    $values[$key] = false;
                    continue;
                }
                if (array_key_exists($id, $this->cache) && (!$force || !$this->persistent($group))) {
                    $values[$key] = $this->copy($this->cache[$id]);
                    ++$this->cache_hits;
                    continue;
                }
                $values[$key]  = false;
                $missing[$key] = $id;
            }
            if ($missing === []) {
                return $values;
            }
            if (!$this->persistent($group)) {
                $this->cache_misses += count($missing);

                return $values;
            }
            $raw = $this->call(function (\Redis $redis) use ($missing) {
                return $redis->mget(array_values($missing));
            });
            $raw = is_array($raw) ? array_values($raw) : [];
            $i   = 0;
            foreach ($missing as $key => $id) {
                $item = $raw[$i++] ?? false;
                $found = false;
                if (is_string($item)) {
                    $value = $this->decode($item, $found);
                    if ($found) {
                        $this->cache[$id] = $value;
                        $values[$key]     = $this->copy($value);
                        ++$this->cache_hits;
                        continue;
                    }
                }
                ++$this->cache_misses;
            }

            return $values;
        }

        /**
         * @param int|string $key
         * @param string $group
         * @param mixed $deprecated
         * @return bool
         */
        public function delete($key, $group = 'default', $deprecated = false) // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Core's signature
        {
            $id = $this->id($key, $group);
            if ($id === null) {
                return false;
            }
            $had = array_key_exists($id, $this->cache);
            unset($this->cache[$id]);
            if (!$this->persistent($group)) {
                return $had;
            }
            $deleted = $this->call(function (\Redis $redis) use ($id) {
                return $redis->del($id);
            });

            return $had || (is_int($deleted) && $deleted > 0);
        }

        /**
         * @return array<int|string, bool>
         * @param string $group
         * @param array<int, int|string> $keys
         */
        public function delete_multiple(array $keys, $group = 'default')
        {
            $result = [];
            foreach ($keys as $key) {
                $result[$key] = $this->delete($key, $group);
            }

            return $result;
        }

        /**
         * @param int|string $key
         * @param int $offset
         * @param string $group
         * @return int|false
         */
        public function incr($key, $offset = 1, $group = 'default')
        {
            return $this->step($key, (int) $offset, $group);
        }

        /**
         * @param int|string $key
         * @param int $offset
         * @param string $group
         * @return int|false
         */
        public function decr($key, $offset = 1, $group = 'default')
        {
            return $this->step($key, -(int) $offset, $group);
        }

        /**
         * Empty this site's cache: only keys under this site's prefix, never the rest of Redis.
         * @return bool
         */
        public function flush()
        {
            $this->cache = [];
            if (!$this->connected) {
                return !$this->wanted();
            }

            return $this->deleteMatching($this->base() . '*');
        }

        /**
         * @return bool
         */
        public function flush_runtime()
        {
            $this->cache = [];

            return true;
        }

        /**
         * @param string $group
         * @return bool
         */
        public function flush_group($group)
        {
            $group = $this->group($group);
            foreach (array_keys($this->cache) as $id) {
                if (strpos($id, ':' . $group . ':') !== false) {
                    unset($this->cache[$id]);
                }
            }
            if (!$this->persistent($group) || !$this->connected) {
                return true;
            }
            $glob = addcslashes($group, '*?[]\\');

            return $this->deleteMatching($this->base() . '*:' . $glob . ':*');
        }

        /**
         * @param string|array<int, string> $groups
         * @return void
         */
        public function add_global_groups($groups)
        {
            foreach ((array) $groups as $group) {
                $this->global_groups[$this->group($group)] = true;
            }
        }

        /**
         * @param string|array<int, string> $groups
         * @return void
         */
        public function add_non_persistent_groups($groups)
        {
            foreach ((array) $groups as $group) {
                $this->non_persistent_groups[$this->group($group)] = true;
            }
        }

        /**
         * @param int $blog_id
         * @return void
         */
        public function switch_to_blog($blog_id)
        {
            $this->blog_prefix = $this->multisite ? (string) (int) $blog_id : '1';
        }

        /**
         * @return bool
         */
        public function close()
        {
            if ($this->redis !== null && $this->connected) {
                try {
                    $this->redis->close();
                } catch (\Throwable $error) {
                    // Closing is best effort.
                }
            }
            $this->connected = false;

            return true;
        }

        /**
         * Hits and misses of this request, as core's cache prints them.
         * @return void
         */
        public function stats()
        {
            echo '<p><strong>Cache hits:</strong> ' . (int) $this->cache_hits . '<br />';
            echo '<strong>Cache misses:</strong> ' . (int) $this->cache_misses . '<br />';
            echo '<strong>Redis calls:</strong> ' . (int) $this->redis_calls . '</p>';
        }

        /**
         * @param int|string $key
         * @param string $group
         * @return int|false
         */
        private function step($key, int $offset, $group)
        {
            $value = $this->get($key, $group, false, $found);
            if (!$found) {
                return false;
            }
            $value = max(0, (is_numeric($value) ? (int) $value : 0) + $offset);

            return $this->set($key, $value, $group) ? $value : false;
        }

        /**
         * The full Redis key, or null for a key WordPress would not store either.
         *
         * @param mixed $key
         * @param mixed $group
         */
        private function id($key, $group): ?string
        {
            if (!is_int($key) && (!is_string($key) || trim($key) === '')) {
                return null;
            }
            $group = $this->group($group);
            $site  = isset($this->global_groups[$group]) ? 'g' : $this->blog_prefix;

            return $this->base() . $site . ':' . $group . ':' . $key;
        }

        /** @param mixed $group */
        private function group($group): string
        {
            return is_string($group) && $group !== '' ? $group : 'default';
        }

        private function base(): string
        {
            return (string) $this->settings['prefix'] . ':';
        }

        /** @param mixed $group */
        private function persistent($group): bool
        {
            return $this->connected && !isset($this->non_persistent_groups[$this->group($group)]);
        }

        /**
         * @param int|string $expire
         * @return array<string|int, mixed>
         */
        private function options($expire, string $mode = ''): array
        {
            $expire = (int) $expire;
            $max    = (int) ($this->settings['maxttl'] ?? 0);
            if ($max > 0 && ($expire <= 0 || $expire > $max)) {
                $expire = $max;
            }
            $options = [];
            if ($mode !== '') {
                $options[] = $mode;
            }
            if ($expire > 0) {
                $options['ex'] = $expire;
            }

            return $options;
        }
        /**
         * Objects are copied in and out, as core's cache does, so changing a result never changes the cache.

         * @param mixed $value
         * @return mixed
         */
        private function copy($value)
        {
            return is_object($value) ? clone $value : $value;
        }

        /**
         * A value as stored: a signature, then the serialized value. Only signed values are ever
         * unserialized, so whoever else can write to this Redis cannot plant objects in this site.
         *
         * @param mixed $value
         */
        private function encode($value): string
        {
            $data = serialize($value); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Values kept in Redis, signed

            return substr(hash_hmac('sha256', $data, $this->signingKey(), true), 0, 16) . $data;
        }

        /**
         * @param mixed $found
         * @return mixed
         */
        private function decode(string $raw, &$found)
        {
            $found = false;
            $data  = (string) substr($raw, 16);
            if (strlen($raw) <= 16 || !hash_equals(substr(hash_hmac('sha256', $data, $this->signingKey(), true), 0, 16), substr($raw, 0, 16))) {
                return false;
            }
            if ($data === 'b:0;') {
                $found = true;

                return false;
            }
            $value = @unserialize($data); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- Signed by this site (see encode())
            $found = $value !== false;

            return $value;
        }

        /** @var string|null */
        private $signing_key = null;

        /** The key that signs values: from this site's salts in wp-config.php, and the prefix. */
        private function signingKey(): string
        {
            if ($this->signing_key === null) {
                $salt = (defined('SECURE_AUTH_KEY') ? (string) SECURE_AUTH_KEY : '') . (defined('SECURE_AUTH_SALT') ? (string) SECURE_AUTH_SALT : '');
                $this->signing_key = hash('sha256', $salt . '|' . $this->base() . '|softminal-cache values', true);
            }

            return $this->signing_key;
        }

        /**
         * Run one Redis command; on any error stop using Redis for the rest of the request.
         * @return mixed
         */
        private function call(callable $command)
        {
            if (!$this->connected || $this->redis === null) {
                return null;
            }
            ++$this->redis_calls;
            try {
                return $command($this->redis);
            } catch (\Throwable $error) {
                $this->fail($error->getMessage());

                return null;
            }
        }

        private function deleteMatching(string $pattern): bool
        {
            $ok = $this->call(function (\Redis $redis) use ($pattern) {
                $redis->setOption(\Redis::OPT_SCAN, \Redis::SCAN_RETRY);
                $cursor = null;
                do {
                    $keys = $redis->scan($cursor, $pattern, 1000);
                    if (is_array($keys) && $keys !== []) {
                        $redis->del($keys);
                    }
                } while ($cursor > 0);

                return true;
            });

            return $ok === true;
        }

        /** Whether this site wants Redis at all (it can be switched off with a constant). */
        private function wanted(): bool
        {
            return !(defined('SOFTMINAL_CACHE_REDIS_DISABLED') && SOFTMINAL_CACHE_REDIS_DISABLED);
        }

        private function connect(): void
        {
            if (!$this->wanted()) {
                $this->error = 'Turned off with SOFTMINAL_CACHE_REDIS_DISABLED.';

                return;
            }
            if (!class_exists('Redis')) {
                $this->error = 'The PHP Redis extension is not installed.';

                return;
            }
            $s = $this->settings;
            try {
                $redis = new \Redis();
                $timeout = (float) ($s['timeout'] ?? 1);
                if (!empty($s['socket'])) {
                    $ok = $redis->connect((string) $s['socket'], 0, $timeout);
                } else {
                    $host = ($s['scheme'] ?? 'tcp') === 'tls' ? 'tls://' . $s['host'] : (string) $s['host'];
                    $ok   = $redis->connect($host, (int) $s['port'], $timeout, null, 0, $timeout);
                }
                if (!$ok) {
                    throw new \RuntimeException('Could not connect.');
                }
                $password = self::password($s);
                if ($password !== '' && !$redis->auth($password)) {
                    throw new \RuntimeException('Redis did not accept the password.');
                }
                if ((int) ($s['database'] ?? 0) > 0) {
                    $redis->select((int) $s['database']);
                }
                $this->redis     = $redis;
                $this->connected = true;
                $this->recover();
            } catch (\Throwable $error) {
                $this->fail($error->getMessage());
            }
        }

        /**
         * Redis was out while this site may have changed things: values written then never reached it, so
         * what it still holds may be old. The first request that reaches Redis again empties this site's cache.
         */
        private function recover(): void
        {
            $flag = (string) ($this->settings['flag'] ?? '');
            if ($flag !== '' && file_exists($flag)) {
                $this->deleteMatching($this->base() . '*');
                @unlink($flag); // phpcs:ignore -- Our own marker file
            }
        }

        private function fail(string $message): void
        {
            $this->error     = $message;
            $this->connected = false;
            $flag            = (string) ($this->settings['flag'] ?? '');
            if ($flag !== '' && is_dir(dirname($flag)) && !file_exists($flag)) {
                @touch($flag); // phpcs:ignore -- Marker that tells the next connection to start clean
            }
        }

        /** @param array<string, mixed> $s */
        private static function password(array $s): string
        {
            if (defined('SOFTMINAL_CACHE_REDIS_PASSWORD')) {
                return (string) SOFTMINAL_CACHE_REDIS_PASSWORD;
            }
            $sealed = (string) ($s['password'] ?? '');
            if ($sealed === '' || !function_exists('sodium_crypto_secretbox_open') || !defined('AUTH_KEY') || !defined('AUTH_SALT')) {
                return '';
            }
            $raw = base64_decode($sealed, true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The sealed password
            if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
                return '';
            }
            $key   = hash('sha256', AUTH_KEY . AUTH_SALT . '|softminal-cache redis', true);
            $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);

            return is_string($plain) ? $plain : '';
        }
    }
}

/**
 * The settings the plugin wrote into this file when it turned the object cache on.
 *
 * @return mixed
 */
function softminal_cache_redis_baked()
{
    return '{{SETTINGS}}';
}

/**
 * The settings written by the plugin, with wp-config.php constants laid over them.
 *
 * @return array<string, mixed>
 */
function softminal_cache_redis_settings(): array
{
    $settings = softminal_cache_redis_baked();
    $settings = is_array($settings) ? $settings : [];
    foreach (['host' => 'HOST', 'port' => 'PORT', 'socket' => 'SOCKET', 'database' => 'DATABASE', 'prefix' => 'PREFIX', 'scheme' => 'SCHEME', 'timeout' => 'TIMEOUT'] as $key => $name) {
        if (defined('SOFTMINAL_CACHE_REDIS_' . $name)) {
            $settings[$key] = constant('SOFTMINAL_CACHE_REDIS_' . $name);
        }
    }
    $settings['prefix'] = preg_replace('/[^A-Za-z0-9_.-]/', '', (string) ($settings['prefix'] ?? '')) ?: 'smc';

    return $settings;
}

/**
 * @return void
 */
function wp_cache_init()
{
    $GLOBALS['wp_object_cache'] = new WP_Object_Cache(softminal_cache_redis_settings());
}

/**
 * @param int|string $key
 * @param mixed $data
 * @param string $group
 * @param int $expire
 * @return bool
 */
function wp_cache_add($key, $data, $group = '', $expire = 0)
{
    return $GLOBALS['wp_object_cache']->add($key, $data, $group, (int) $expire);
}

/**
 * @param string $group
 * @param int $expire
 * @return array<int|string, bool>
 * @param array<int|string, mixed> $data
 */
function wp_cache_add_multiple(array $data, $group = '', $expire = 0)
{
    return $GLOBALS['wp_object_cache']->add_multiple($data, $group, (int) $expire);
}

/**
 * @param int|string $key
 * @param mixed $data
 * @param string $group
 * @param int $expire
 * @return bool
 */
function wp_cache_replace($key, $data, $group = '', $expire = 0)
{
    return $GLOBALS['wp_object_cache']->replace($key, $data, $group, (int) $expire);
}

/**
 * @param int|string $key
 * @param mixed $data
 * @param string $group
 * @param int $expire
 * @return bool
 */
function wp_cache_set($key, $data, $group = '', $expire = 0)
{
    return $GLOBALS['wp_object_cache']->set($key, $data, $group, (int) $expire);
}

/**
 * @param string $group
 * @param int $expire
 * @return array<int|string, bool>
 * @param array<int|string, mixed> $data
 */
function wp_cache_set_multiple(array $data, $group = '', $expire = 0)
{
    return $GLOBALS['wp_object_cache']->set_multiple($data, $group, (int) $expire);
}

/**
 * @param int|string $key
 * @param string $group
 * @param bool $force
 * @param bool|null $found
 * @return mixed
 */
function wp_cache_get($key, $group = '', $force = false, &$found = null)
{
    return $GLOBALS['wp_object_cache']->get($key, $group, $force, $found);
}

/**
 * @param array<int|string, int|string> $keys
 * @param string $group
 * @param bool $force
 * @return array<int|string, mixed>
 */
function wp_cache_get_multiple($keys, $group = '', $force = false)
{
    return $GLOBALS['wp_object_cache']->get_multiple($keys, $group, $force);
}

/**
 * @param int|string $key
 * @param string $group
 * @return bool
 */
function wp_cache_delete($key, $group = '')
{
    return $GLOBALS['wp_object_cache']->delete($key, $group);
}

/**
 * @param string $group
 * @return array<int|string, bool>
 * @param array<int, int|string> $keys
 */
function wp_cache_delete_multiple(array $keys, $group = '')
{
    return $GLOBALS['wp_object_cache']->delete_multiple($keys, $group);
}

/**
 * @param int|string $key
 * @param int $offset
 * @param string $group
 * @return int|false
 */
function wp_cache_incr($key, $offset = 1, $group = '')
{
    return $GLOBALS['wp_object_cache']->incr($key, $offset, $group);
}

/**
 * @param int|string $key
 * @param int $offset
 * @param string $group
 * @return int|false
 */
function wp_cache_decr($key, $offset = 1, $group = '')
{
    return $GLOBALS['wp_object_cache']->decr($key, $offset, $group);
}

/**
 * @return bool
 */
function wp_cache_flush()
{
    return $GLOBALS['wp_object_cache']->flush();
}

/**
 * @return bool
 */
function wp_cache_flush_runtime()
{
    return $GLOBALS['wp_object_cache']->flush_runtime();
}

/**
 * @param string $group
 * @return bool
 */
function wp_cache_flush_group($group)
{
    return $GLOBALS['wp_object_cache']->flush_group($group);
}

/**
 * @param string $feature
 * @return bool
 */
function wp_cache_supports($feature)
{
    return in_array($feature, ['add_multiple', 'set_multiple', 'get_multiple', 'delete_multiple', 'flush_runtime', 'flush_group'], true);
}

/**
 * @return bool
 */
function wp_cache_close()
{
    return $GLOBALS['wp_object_cache']->close();
}

/**
 * @param string|array<int, string> $groups
 * @return void
 */
function wp_cache_add_global_groups($groups)
{
    $GLOBALS['wp_object_cache']->add_global_groups($groups);
}

/**
 * @param string|array<int, string> $groups
 * @return void
 */
function wp_cache_add_non_persistent_groups($groups)
{
    $GLOBALS['wp_object_cache']->add_non_persistent_groups($groups);
}

/**
 * @param int $blog_id
 * @return void
 */
function wp_cache_switch_to_blog($blog_id)
{
    $GLOBALS['wp_object_cache']->switch_to_blog($blog_id);
}

/**
 * @return bool
 */
function wp_cache_reset()
{
    _deprecated_function(__FUNCTION__, '3.5.0', 'wp_cache_switch_to_blog()');

    return false;
}
