<?php

namespace SoftminalCache\App\Core;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Purger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Known-conflict registry. Looks for other cache and optimisation plugins,
 * host-level caches and page-builder editors, and answers three questions:
 * should our page cache stay out of the way, which optimisation areas is
 * someone else already handling, and is this request a builder editor.
 *
 * Plugins are matched by folder name, so it works whatever their main file is
 * called. Everything is read from options, constants and the request, with no
 * remote calls.
 *
 * @phpstan-type Entry array{id: string, name: string, kind: string, blocksPageCache: bool, areas: list<string>}
 */
final class Compat
{
    const KIND_CACHE_PLUGIN     = 'cache-plugin';
    const KIND_OPTIMIZER_PLUGIN = 'optimizer-plugin';
    const KIND_HOST             = 'host';

    /** What a module can overlap with. A cache plugin overlaps all of them. */
    const AREAS = ['css', 'html', 'js', 'images', 'image-formats', 'image-compress', 'fonts', 'bloat', 'script-manager', 'cdn', 'cloudflare', 'bunny', 'varnish', 'hints', 'speculation', 'object-cache'];

    const STATE_KEY = 'compat_blocker';

    /** Page-cache plugins by plugin folder. Their page cache and ours must not run together. */
    const CACHE_PLUGINS = [
        'wp-rocket'               => 'WP Rocket',
        'litespeed-cache'         => 'LiteSpeed Cache',
        'w3-total-cache'          => 'W3 Total Cache',
        'wp-super-cache'          => 'WP Super Cache',
        'wp-fastest-cache'        => 'WP Fastest Cache',
        'breeze'                  => 'Breeze',
        'hummingbird-performance' => 'Hummingbird',
        'sg-cachepress'           => 'Speed Optimizer',
        'jetpack-boost'           => 'Jetpack Boost',
        'cache-enabler'           => 'Cache Enabler',
        'nitropack'               => 'NitroPack',
        'powered-cache'           => 'Powered Cache',
        'flyingpress'             => 'FlyingPress',
    ];

    /**
     * Optimisation plugins without a page cache, with the areas they handle.
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    const OPTIMIZER_PLUGINS = [
        'autoptimize'           => ['Autoptimize', ['css', 'html', 'js', 'images', 'fonts', 'bloat', 'hints']],
        'perfmatters'           => ['Perfmatters', ['css', 'js', 'images', 'fonts', 'bloat', 'script-manager', 'hints', 'speculation']],
        'wp-asset-clean-up'     => ['Asset CleanUp', ['css', 'js', 'bloat', 'script-manager']],
        'performance-lab'       => ['Performance Lab', ['image-formats']],
        'imagecraft-ai-alt-text-file-renamer-image-seo'     => ['ImageCraft', ['image-formats', 'image-compress']],
        'imagecraft-ai-alt-text-file-renamer-image-seo-pro' => ['ImageCraft Pro', ['image-formats', 'image-compress']],
        'webp-uploads'          => ['Modern Image Formats', ['image-formats']],
        'shortpixel-image-optimiser' => ['ShortPixel', ['image-formats', 'image-compress']],
        'wp-smushit'            => ['Smush', ['image-compress']],
        'imagify'               => ['Imagify', ['image-compress']],
        'ewww-image-optimizer'  => ['EWWW Image Optimizer', ['image-compress']],
        'tiny-compress-images'  => ['TinyPNG', ['image-compress']],
        'resmushit-image-optimizer' => ['reSmush.it', ['image-compress']],
        'optimole-wp'           => ['Optimole', ['image-compress']],
        'dominant-color-images' => ['Image Placeholders', ['images']],
        'auto-sizes'            => ['Enhanced Responsive Images', ['images']],
        'embed-optimizer'       => ['Embed Optimizer', ['images']],
        'optimization-detective' => ['Optimization Detective', ['images']],
        'speculation-rules'     => ['Speculative Loading', ['speculation']],
        'flying-pages'          => ['Flying Pages', ['speculation']],
        'instant-page'          => ['instant.page', ['speculation']],
        'redis-cache'           => ['Redis Object Cache', ['object-cache']],
        'wp-redis'              => ['WP Redis', ['object-cache']],
        'object-cache-pro'      => ['Object Cache Pro', ['object-cache']],
        'docket-cache'          => ['Docket Cache', ['object-cache']],
        'sqlite-object-cache'   => ['SQLite Object Cache', ['object-cache']],
        'cdn-enabler'           => ['CDN Enabler', ['cdn']],
        'bunnycdn'              => ['bunny.net', ['cdn', 'bunny']],
        'cloudflare'            => ['Cloudflare', ['cloudflare']],
        'varnish-http-purge'    => ['Proxy Cache Purge', ['varnish']],
    ];

    /** Constants managed hosts define, and the host they mean. Hosts with no reliable marker can use the filter below. */
    const HOST_CONSTANTS = [
        'KINSTA_CACHE_ZONE'    => 'Kinsta',
        'WPE_APIKEY'           => 'WP Engine',
        'FLYWHEEL_CONFIG_DIR'  => 'Flywheel',
        'IS_PRESSABLE'         => 'Pressable',
    ];

    /**
     * Membership and course plugins, by plugin folder. Access to pages there can end without the
     * member logging out, which matters for logged-in caching (a warning, not a block).
     *
     * @var array<string, string>
     */
    const MEMBERSHIP_PLUGINS = [
        'memberpress'                => 'MemberPress',
        'sfwd-lms'                   => 'LearnDash',
        'tutor'                      => 'Tutor LMS',
        'paid-memberships-pro'       => 'Paid Memberships Pro',
        'restrict-content'           => 'Restrict Content',
        'restrict-content-pro'       => 'Restrict Content Pro',
        'woocommerce-memberships'    => 'WooCommerce Memberships',
    ];

    /**
     * Community plugins whose pages and widgets are personal to each member (friends, notices, forums),
     * by plugin folder => name.
     *
     * @var array<string, string>
     */
    const COMMUNITY_PLUGINS = [
        'buddypress'         => 'BuddyPress',
        'buddyboss-platform' => 'BuddyBoss',
        'bbpress'            => 'bbPress',
    ];

    /**
     * Multilingual plugins by plugin folder, and which one they are (see Multilingual).
     *
     * @var array<string, string>
     */
    const MULTILINGUAL_PLUGINS = [
        'sitepress-multilingual-cms' => 'wpml',
        'polylang'                   => 'polylang',
        'polylang-pro'               => 'polylang',
    ];

    /** Query arguments that mean a page builder is rendering its editor or preview. */
    const BUILDER_ARGS = [
        'elementor-preview' => 'Elementor',
        'et_fb'             => 'Divi',
        'et_pb_preview'     => 'Divi',
        'bricks'            => 'Bricks',
        'ct_builder'        => 'Oxygen',
        'fl_builder'        => 'Beaver Builder',
        'brizy-edit'        => 'Brizy',
    ];

    /** @var list<Entry>|null */
    private static ?array $detected = null;

    public function init(): void
    {
        add_action('init', [$this, 'sync'], 6);
        add_action('activated_plugin', [$this, 'sync'], 100);
        add_action('deactivated_plugin', [$this, 'sync'], 100);
    }

    /**
     * Everything found on this site.
     *
     * @return list<Entry>
     */
    public static function detected(): array
    {
        if (self::$detected !== null) {
            return self::$detected;
        }

        $found  = [];
        $active = self::activePlugins();

        foreach (self::CACHE_PLUGINS as $folder => $name) {
            if (isset($active[$folder])) {
                $found[] = self::entry($folder, $name, self::KIND_CACHE_PLUGIN, true, self::AREAS);
            }
        }
        foreach (self::OPTIMIZER_PLUGINS as $folder => [$name, $areas]) {
            if (isset($active[$folder])) {
                $found[] = self::entry($folder, $name, self::KIND_OPTIMIZER_PLUGIN, false, $areas);
            }
        }
        foreach (self::hosts() as $name) {
            $found[] = self::entry('host-' . sanitize_key($name), $name, self::KIND_HOST, true, []);
        }

        self::$detected = $found;

        return $found;
    }

    /** Forget what was detected, so the next call looks again. */
    public static function flush(): void
    {
        self::$detected = null;
    }

    /**
     * The first thing that must keep our page cache switched off, or null.
     *
     * @return Entry|null
     */
    public static function pageCacheBlocker(): ?array
    {
        foreach (self::detected() as $entry) {
            if ($entry['blocksPageCache']) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Name of what already handles this area, or null when it is free for us.
     *
     * @param 'css'|'html'|'js'|'images'|'image-formats'|'image-compress'|'fonts'|'bloat'|'script-manager'|'cdn'|'cloudflare'|'bunny'|'varnish'|'hints'|'speculation'|'object-cache' $area
     */
    public static function overlaps(string $area): ?string
    {
        foreach (self::detected() as $entry) {
            if (in_array($area, $entry['areas'], true)) {
                return $entry['name'];
            }
        }

        return null;
    }

    /**
     * Folders of the active plugins.
     *
     * @return list<string>
     */
    public static function activeFolders(): array
    {
        return array_map('strval', array_keys(self::activePlugins()));
    }

    /** Address of ImageCraft's screen (alt text, file names, compression) when it is active, or null. */
    public static function imageCraftUrl(): ?string
    {
        $active = self::activePlugins();

        return isset($active['imagecraft-ai-alt-text-file-renamer-image-seo']) ? admin_url('admin.php?page=icais') : null;
    }

    /** Name of a membership or course plugin that is active, or null. */
    public static function membershipPlugin(): ?string
    {
        $active = self::activePlugins();
        foreach (self::MEMBERSHIP_PLUGINS as $folder => $name) {
            if (isset($active[$folder])) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Name of an active plugin that gives logged-in people content by membership or per person rather
     * than by WordPress role (membership, course and community plugins), or null.
     */
    public static function personalContentPlugin(): ?string
    {
        $member = self::membershipPlugin();
        if ($member !== null) {
            return $member;
        }
        $active = self::activePlugins();
        foreach (self::COMMUNITY_PLUGINS as $folder => $name) {
            if (isset($active[$folder])) {
                return $name;
            }
        }

        return null;
    }

    /** "wpml" or "polylang" when one of them is active, or null. */
    public static function multilingual(): ?string
    {
        $active = self::activePlugins();
        foreach (self::MULTILINGUAL_PLUGINS as $folder => $kind) {
            if (isset($active[$folder])) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * The page builder rendering this request's editor or preview, or null.
     * Only reads the URL; nothing is changed.
     */
    public static function builderRequest(): ?string
    {
        foreach (self::BUILDER_ARGS as $arg => $name) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check for a page-builder flag in the URL
            if (isset($_GET[$arg])) {
                return $name;
            }
        }

        return null;
    }

    /**
     * What the dashboard and the status endpoint report.
     *
     * @return array{blocker: Entry|null, detected: list<Entry>, membership: string|null}
     */
    public static function summary(): array
    {
        return ['blocker' => self::pageCacheBlocker(), 'detected' => self::detected(), 'membership' => self::membershipPlugin()];
    }

    /**
     * When something that blocks the page cache appears or goes away, rewrite
     * the drop-in's settings and empty the cache, so stale pages are not served.
     */
    public function sync(): void
    {
        self::flush();

        $blocker = self::pageCacheBlocker();
        $now     = $blocker === null ? '' : $blocker['id'];
        $before  = (string) (Config::state()[self::STATE_KEY] ?? '');

        if ($now === $before) {
            return;
        }

        Config::updateState([self::STATE_KEY => $now]);
        Config::writeRuntime();
        Purger::all();
    }

    /**
     * Active plugin folders, from this site and (on a network) network-activated ones.
     *
     * @return array<string, true>
     */
    private static function activePlugins(): array
    {
        $files = (array) get_option('active_plugins', []);
        if (is_multisite()) {
            $files = array_merge($files, array_keys((array) get_site_option('active_sitewide_plugins', [])));
        }

        $folders = [];
        foreach ($files as $file) {
            $file = (string) $file;
            if (strpos($file, '/') !== false) {
                $folders[explode('/', $file, 2)[0]] = true;
            }
        }

        return $folders;
    }

    /** @return list<string> Names of host-level caches found. */
    private static function hosts(): array
    {
        $hosts = [];
        foreach (self::HOST_CONSTANTS as $constant => $name) {
            if (defined($constant)) {
                $hosts[] = $name;
            }
        }

        /**
         * Let a host flag its own page cache, so the plugin stays out of its way.
         *
         * @param string|null $host Name of the host-level cache, or null.
         */
        $custom = apply_filters('softminal_cache_host_cache', null);
        if (is_string($custom) && $custom !== '') {
            $hosts[] = $custom;
        }

        return $hosts;
    }

    /**
     * @param list<string> $areas
     * @return Entry
     */
    private static function entry(string $id, string $name, string $kind, bool $blocks, array $areas): array
    {
        return ['id' => $id, 'name' => $name, 'kind' => $kind, 'blocksPageCache' => $blocks, 'areas' => $areas];
    }
}
