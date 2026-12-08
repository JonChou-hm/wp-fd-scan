<?php

namespace SoftminalCache\App\Fragments;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Files;
use SoftminalCache\App\Cache\PageCache;
use SoftminalCache\App\Core\SafeMode;

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Fragments are read on front-end requests, where WP_Filesystem
// (which may need FTP credentials) can't be used. Writes and deletes go through Files, which keeps them inside the
// cache root.

/**
 * Stored pieces of a page (G11): the output of a callback, kept for a while and reused, so pages the page
 * cache can't serve (logged-in users, carts, the admin) still skip the expensive parts.
 *
 * Kept in the persistent object cache when the site has one (Redis, ours or another plugin's), otherwise in
 * guarded PHP files in `{cache root}/fragments/`. Everything is emptied whenever the page cache is purged, when
 * content, comments, menus or widgets change, and when the plugin is deactivated.
 *
 * @phpstan-type Entry array{expires: int, html: string, scripts: list<non-empty-string>, styles: list<non-empty-string>}
 */
final class FragmentCache
{
    const GROUP = 'softminal_cache_fragments';

    /** Folder below the cache root for the file store. */
    const DIR = 'fragments';

    /** Marker file whose time says when fragments were last emptied (outside DIR, so it survives the purge). */
    const PURGED_FILE = 'fragments-purged';

    /** Who shares a copy: everyone, visitors with the same roles (guests share one), or each user alone. */
    const VARY = ['none', 'role', 'user'];

    const DEFAULT_TTL = 3600;
    const MIN_TTL     = 60;
    const MAX_TTL     = 604800;

    /** Bigger output is not worth keeping (and would fill the store). */
    const MAX_BYTES = 524288;

    /** Every stored file starts with this, so the file prints nothing if it is ever fetched by URL. */
    const GUARD = "<?php exit; ?>\n";

    /** The object cache's current generation; a new one orphans every stored fragment at once. */
    private static ?string $generation = null;

    /** Whether this request already emptied the store and stored nothing since. */
    private static bool $clean = false;

    public function init(): void
    {
        add_action('softminal_cache_purged_all', [self::class, 'purgeAll'], 5, 0);
        add_action('softminal_cache_purged_url', [self::class, 'purgeAll'], 5, 0);

        // The page cache only purges while it is on; fragments are also used when it is off.
        add_action('transition_post_status', [self::class, 'onPostStatus'], 10, 3);
        add_action('deleted_post', [self::class, 'purgeAll'], 10, 0);
        add_action('comment_post', [self::class, 'purgeAll'], 10, 0);
        add_action('edit_comment', [self::class, 'purgeAll'], 10, 0);
        add_action('transition_comment_status', [self::class, 'purgeAll'], 10, 0);
        add_action('updated_option', [self::class, 'onOptionUpdated'], 10, 1);
        foreach (PageCache::PURGE_ALL_HOOKS as $hook) {
            add_action($hook, [self::class, 'purgeAll'], 99, 0); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Core hooks from the page cache's list
        }
        add_action(PageCache::CRON_HOOK, [self::class, 'removeExpired']);
    }

    /**
     * The callback's output (what it prints plus what it returns), from the store when a fresh copy is there.
     *
     * @param array<string, mixed>          $args     `ttl` (seconds), `vary` (none, role, user).
     * @param (callable(string): bool)|null $storable Asked before storing; false keeps this output out of the store.
     */
    public static function remember(string $key, callable $callback, array $args = [], ?callable $storable = null): string
    {
        $ttl  = self::ttl($args['ttl'] ?? self::DEFAULT_TTL);
        $vary = isset($args['vary']) && in_array($args['vary'], self::VARY, true) ? (string) $args['vary'] : 'role';

        if ($key === '' || self::bypassed($key, $args)) {
            return self::render($callback);
        }

        $hash  = self::hash($key, $vary);
        $entry = self::read($hash);
        if ($entry !== null) {
            self::replayAssets($entry);
            return $entry['html'];
        }

        $started    = time();
        $generation = self::generation();
        $before     = self::queues();
        $html       = self::render($callback);

        if (strlen($html) <= self::MAX_BYTES && ($storable === null || $storable($html))) {
            $after = self::queues();
            self::write($hash, [
                'expires' => time() + $ttl,
                'html'    => $html,
                'scripts' => self::handles(array_diff($after['scripts'], $before['scripts'])),
                'styles'  => self::handles(array_diff($after['styles'], $before['styles'])),
            ], $ttl, $started, $generation);
        }

        return $html;
    }

    /** Empty the store: every fragment of this site. */
    public static function purgeAll(): void
    {
        if (self::$clean) {
            return;
        }
        self::$clean = true;

        if (self::usesObjectCache()) {
            if (function_exists('wp_cache_supports') && wp_cache_supports('flush_group')) {
                wp_cache_flush_group(self::GROUP);
            }
            self::$generation = self::newGeneration();
            wp_cache_set('generation', self::$generation, self::GROUP);
        }

        // Files may hold copies from a time without the object cache, so they always go.
        Files::deleteTree(Config::root() . self::DIR);
        if (Files::ensureDir(Config::root())) {
            Files::write(Config::root() . self::PURGED_FILE, (string) time());
        }

        /** Fires after every stored fragment of this site was emptied. */
        do_action('softminal_cache_fragments_purged');
    }

    /** @param mixed $post */
    public static function onPostStatus(string $new, string $old, $post): void
    {
        if (($new === 'publish' || $old === 'publish') && $post instanceof \WP_Post && !wp_is_post_revision($post)) {
            self::purgeAll();
        }
    }

    /** A widget's settings or the widget areas changed. */
    public static function onOptionUpdated(string $option): void
    {
        if ($option === 'sidebars_widgets' || strpos($option, 'widget_') === 0) {
            self::purgeAll();
        }
    }

    /** Remove stored files older than the longest lifetime (expired ones are never served anyway). */
    public static function removeExpired(): void
    {
        $dir = Config::root() . self::DIR;
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            $name = $item->getFilename();
            if ($item->isFile() && $name !== 'index.php' && substr($name, -4) === '.php' && $item->getMTime() < time() - self::MAX_TTL) {
                Files::delete($item->getPathname());
            }
        }
        Files::pruneEmptyDirs($dir);
    }

    /**
     * Where fragments are kept, for the screen.
     *
     * @return array{store: string}
     */
    public static function info(): array
    {
        return ['store' => self::usesObjectCache() ? 'object-cache' : 'files'];
    }

    /** A persistent object cache keeps fragments in memory, shared by every web server of the site. */
    public static function usesObjectCache(): bool
    {
        return function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache();
    }

    /**
     * Seconds, kept between a minute and a week.
     *
     * @param mixed $ttl
     */
    public static function ttl($ttl): int
    {
        $ttl = is_numeric($ttl) ? (int) $ttl : self::DEFAULT_TTL;

        return max(self::MIN_TTL, min(self::MAX_TTL, $ttl));
    }

    /**
     * The stored name: the key, who shares it, and what else changes the output (language, https, phone).
     * Hashed, so any key is safe as a file name or cache key.
     */
    public static function hash(string $key, string $vary): string
    {
        $context = [
            'v1',
            $key,
            self::audience($vary),
            determine_locale(),
            is_ssl() ? 'https' : 'http',
            wp_is_mobile() ? 'mobile' : 'desktop',
        ];

        return hash('sha256', implode("\n", $context));
    }

    /** Who this copy is for. */
    public static function audience(string $vary): string
    {
        if ($vary === 'none') {
            return 'everyone';
        }
        $userId = get_current_user_id();
        if ($userId === 0) {
            return 'guest';
        }
        if ($vary === 'user') {
            return 'user:' . $userId;
        }
        $roles = array_map('strval', (array) wp_get_current_user()->roles);
        sort($roles);

        return 'roles:' . implode(',', $roles) . (is_super_admin($userId) ? '+super' : '');
    }

    /** Run the callback and capture what it prints; a string or number it returns is added after. */
    public static function render(callable $callback): string
    {
        $level = ob_get_level();
        ob_start();
        try {
            $returned = $callback();
        } catch (\Throwable $error) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $error;
        }
        $printed = (string) ob_get_clean();

        return $printed . (is_string($returned) || is_int($returned) || is_float($returned) ? (string) $returned : '');
    }

    /** Tests start each case as a new request. */
    public static function reset(): void
    {
        self::$generation = null;
        self::$clean      = false;
    }

    /**
     * Times the store is left alone and the callback just runs: Safe Mode, the Customizer preview, a post
     * preview, or the `softminal_cache_fragment_bypass` filter.
     *
     * @param array<string, mixed> $args
     */
    private static function bypassed(string $key, array $args): bool
    {
        $bypass = SafeMode::active() || is_customize_preview() || (did_action('wp') && is_preview());

        /**
         * Skip the fragment cache for one fragment: the callback runs and nothing is read or stored.
         *
         * @param bool                 $bypass Whether to skip it.
         * @param string               $key    The fragment's key.
         * @param array<string, mixed> $args   The arguments it was asked with.
         */
        return (bool) apply_filters('softminal_cache_fragment_bypass', $bypass, $key, $args);
    }

    /** @return Entry|null */
    private static function read(string $hash): ?array
    {
        if (self::usesObjectCache()) {
            return self::entry(wp_cache_get(self::generation() . ':' . $hash, self::GROUP));
        }

        $file = self::file($hash);
        if (!is_file($file)) {
            return null;
        }
        $contents = (string) @file_get_contents($file); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A purge may remove it between the check and the read
        if (strpos($contents, self::GUARD) !== 0) {
            return null;
        }

        return self::entry(json_decode(substr($contents, strlen(self::GUARD)), true));
    }

    /**
     * A stored value that is complete and still fresh.
     *
     * @param mixed $value
     * @return Entry|null
     */
    private static function entry($value): ?array
    {
        if (!is_array($value) || !isset($value['expires'], $value['html']) || !is_string($value['html']) || (int) $value['expires'] < time()) {
            return null;
        }

        return [
            'expires' => (int) $value['expires'],
            'html'    => $value['html'],
            'scripts' => self::handles($value['scripts'] ?? []),
            'styles'  => self::handles($value['styles'] ?? []),
        ];
    }

    /**
     * @param mixed $list
     * @return list<non-empty-string>
     */
    private static function handles($list): array
    {
        $handles = [];
        foreach (is_array($list) ? $list : [] as $handle) {
            if (is_string($handle) && $handle !== '') {
                $handles[] = $handle;
            }
        }

        return $handles;
    }

    /** @param Entry $entry */
    private static function write(string $hash, array $entry, int $ttl, int $started, string $generation): void
    {
        self::$clean = false;

        if (self::usesObjectCache()) {
            // Kept under the generation the render started in: a purge during the render orphans it.
            wp_cache_set($generation . ':' . $hash, $entry, self::GROUP, $ttl);
            return;
        }

        // Emptied while this was being built (by this request or another one): what was built may be old.
        $purged = Config::root() . self::PURGED_FILE;
        if (is_file($purged) && (int) @filemtime($purged) >= $started) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- May be rewritten concurrently
            return;
        }

        $json = wp_json_encode($entry);
        if (!is_string($json) || !Files::ensureDir(Config::root() . self::DIR)) {
            return;
        }
        Files::write(self::file($hash), self::GUARD . $json);
    }

    private static function file(string $hash): string
    {
        return Config::root() . self::DIR . '/' . substr($hash, 0, 2) . '/' . $hash . '.php';
    }

    private static function generation(): string
    {
        if (!self::usesObjectCache()) {
            return '';
        }
        if (self::$generation === null) {
            $stored = wp_cache_get('generation', self::GROUP);
            if (!is_string($stored) || $stored === '') {
                // Never set, or dropped by the cache: start a new one, so nothing older is ever found.
                $stored = self::newGeneration();
                wp_cache_set('generation', $stored, self::GROUP);
            }
            self::$generation = $stored;
        }

        return self::$generation;
    }

    private static function newGeneration(): string
    {
        return str_replace('.', '', uniqid('', true));
    }

    /**
     * Scripts and styles queued so far, so the ones a fragment queues can be queued again when it is reused.
     *
     * @return array{scripts: list<string>, styles: list<string>}
     */
    private static function queues(): array
    {
        $scripts = isset($GLOBALS['wp_scripts']) && $GLOBALS['wp_scripts'] instanceof \WP_Scripts ? (array) $GLOBALS['wp_scripts']->queue : [];
        $styles  = isset($GLOBALS['wp_styles']) && $GLOBALS['wp_styles'] instanceof \WP_Styles ? (array) $GLOBALS['wp_styles']->queue : [];

        return ['scripts' => array_values(array_map('strval', $scripts)), 'styles' => array_values(array_map('strval', $styles))];
    }

    /** @param Entry $entry */
    private static function replayAssets(array $entry): void
    {
        foreach ($entry['scripts'] as $handle) {
            if (wp_script_is($handle, 'registered')) {
                wp_enqueue_script($handle);
            }
        }
        foreach ($entry['styles'] as $handle) {
            if (wp_style_is($handle, 'registered')) {
                wp_enqueue_style($handle);
            }
        }
    }
}
