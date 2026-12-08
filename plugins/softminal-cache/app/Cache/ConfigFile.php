<?php

namespace SoftminalCache\App\Cache;

use SoftminalCache\App\Core\Modules;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings as code: `wp-content/softminal-cache.json` (or the file named by the constant
 * SOFTMINAL_CACHE_CONFIG) overrides what is stored. While a valid file is in use the settings
 * screen is read-only and saving through the REST API is refused.
 *
 * The file is data, never code: a size limit, `json_decode`, only the plugin's own setting names
 * (everything else is ignored) and every value passes through the same sanitizers as a save. It
 * must live inside wp-content; a path that resolves anywhere else is not read.
 *
 * Where it takes effect: `Config::get()` hands its result through `ConfigFile::apply()`.
 *
 * @phpstan-type Info array{status: string, path: string, data: array<string, mixed>, hash: string}
 */
final class ConfigFile
{
    const MAX_BYTES = 65536;
    const DEFAULT   = 'softminal-cache.json';

    const NONE    = 'none';
    const IN_USE  = 'in_use';
    const INVALID = 'invalid';
    const OUTSIDE = 'outside';

    /** @var Info|null */
    private static ?array $info = null;

    public function init(): void
    {
        add_action('init', [$this, 'sync'], 7);
    }

    // ---------------------------------------------------------------------------------------
    // Plain helpers
    // ---------------------------------------------------------------------------------------

    /**
     * The setting names a file may carry.
     *
     * @return list<string>
     */
    public static function allowedKeys(): array
    {
        return array_values(array_diff(array_keys(Config::defaults()), ['version']));
    }

    /**
     * What a file says, or null when it is not a JSON object. Unknown names are dropped; the values
     * are cleaned later, when they are merged.
     *
     * @return array<string, mixed>|null
     */
    public static function parse(string $json): ?array
    {
        if ($json === '' || strlen($json) > self::MAX_BYTES) {
            return null;
        }
        $data = json_decode($json, true, 8);
        if (!is_array($data) || ($data !== [] && array_values($data) === $data)) {
            return null;
        }

        $known = array_intersect_key($data, array_flip(self::allowedKeys()));

        // Nothing we know (only typos or unknown keys): it would lock the screen and change nothing.
        return $known === [] ? null : $known;
    }

    /**
     * Put a file's values over the settings, through the same cleaning as a save.
     *
     * @param array<string, mixed> $settings Cleaned stored settings.
     * @param array<string, mixed> $data     What `parse()` returned.
     * @return array<string, mixed> Cleaned settings.
     */
    public static function merge(array $settings, array $data): array
    {
        $merged = array_merge($settings, array_diff_key($data, ['modules' => true]));
        if (isset($data['modules']) && is_array($data['modules'])) {
            $merged['modules'] = Modules::sanitize($data['modules'], is_array($settings['modules'] ?? null) ? $settings['modules'] : []);
        }

        return Config::sanitize($merged);
    }

    // ---------------------------------------------------------------------------------------
    // WordPress side
    // ---------------------------------------------------------------------------------------

    /** Where the file is expected. */
    public static function path(): string
    {
        return defined('SOFTMINAL_CACHE_CONFIG') && is_string(SOFTMINAL_CACHE_CONFIG) && SOFTMINAL_CACHE_CONFIG !== ''
            ? SOFTMINAL_CACHE_CONFIG
            : trailingslashit(WP_CONTENT_DIR) . self::DEFAULT;
    }

    /**
     * Read the file once per request.
     *
     * @return Info
     */
    public static function info(): array
    {
        if (self::$info !== null) {
            return self::$info;
        }

        $path = self::path();
        $info = ['status' => self::NONE, 'path' => $path, 'data' => [], 'hash' => ''];

        if (file_exists($path)) {
            $real = realpath($path);
            $root = realpath(WP_CONTENT_DIR);
            if ($real === false || $root === false || strpos($real, rtrim($root, '/\\') . DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) {
                $info['status'] = self::OUTSIDE;
            } else {
                $json = (int) filesize($real) <= self::MAX_BYTES ? file_get_contents($real) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file inside wp-content, size-limited
                $data = is_string($json) ? self::parse($json) : null;
                if ($data === null) {
                    $info['status'] = self::INVALID;
                } else {
                    $info['status'] = self::IN_USE;
                    $info['data']   = $data;
                    $info['hash']   = md5((string) $json);
                }
            }
        }

        self::$info = $info;

        return $info;
    }

    public static function flush(): void
    {
        self::$info = null;
    }

    /** Whether a valid file is overriding the stored settings. */
    public static function isManaged(): bool
    {
        return self::info()['status'] === self::IN_USE;
    }

    /**
     * Stored settings with the file's values on top (or unchanged when no valid file is in use).
     * The caller cleans the result.
     *
     * @param array<array-key, mixed> $stored
     * @return array<array-key, mixed>
     */
    public static function apply(array $stored): array
    {
        $info = self::info();

        return $info['status'] === self::IN_USE ? self::merge(Config::sanitize($stored), $info['data']) : $stored;
    }

    /**
     * For the status payload.
     *
     * @return array{status: string, managed: bool, path: string}
     */
    public static function summary(): array
    {
        $info = self::info();
        $path = str_replace('\\', '/', $info['path']);
        $abs  = str_replace('\\', '/', ABSPATH);

        return [
            'status'  => $info['status'],
            'managed' => $info['status'] === self::IN_USE,
            'path'    => strpos($path, $abs) === 0 ? substr($path, strlen($abs)) : basename($path),
        ];
    }

    /**
     * When the file appears, changes or goes away, the drop-in's settings and the stored pages are
     * out of date: write them again and empty the cache.
     */
    public function sync(): void
    {
        $hash   = self::info()['hash'];
        $before = (string) (Config::state()['config_file_hash'] ?? '');
        if ($hash === $before) {
            return;
        }

        Config::updateState(['config_file_hash' => $hash]);
        Config::writeRuntime();
        StaticCopies::sync(Config::get());
        ServerRules::sync(Config::get());
        Purger::all();
    }
}
