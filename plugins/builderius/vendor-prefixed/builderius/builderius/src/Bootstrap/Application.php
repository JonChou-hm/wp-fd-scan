<?php

namespace Builderius\Bootstrap;

use Builderius\Swoop\Bundle\KernelBundle\Kernel\Kernel;
use Builderius\Symfony\Component\Filesystem\Filesystem;

/**
 * Boots a Builderius plugin from the packages it ships.
 *
 * Called by each plugin's main file once `guard.php` has said this plugin is the one to
 * run, so nothing here has to tolerate a second copy on the same request.
 */
final class Application
{
    private const MIN_PHP = '8.2';
    private const MIN_WP = '6.0';

    /**
     * `type` in a package's composer.json. Only these are Builderius packages; everything
     * else in vendor-prefixed is a dependency.
     */
    private const PACKAGE_TYPE = 'builderius-package';

    /**
     * The plugin's packages in load order, each after the packages it requires — written by
     * the build that assembles the plugin (bin/app.php), so that no package names another.
     * The kernel gives swoop's own bundles to the first one.
     */
    private const PACKAGE_ORDER_FILE = 'vendor-prefixed/builderius-packages.php';

    /**
     * The capability that may drop the caches from a URL.
     *
     * @see \Builderius\Bundle\BuilderBundle\Hook\BuilderiusDevelopmentCapabilityAddingHook
     */
    private const DEVELOPMENT_CAPABILITY = 'builderius-development';

    private static ?string $pluginFile = null;

    /**
     * @var array<string, array>
     */
    private static array $packages = [];

    private static bool $booted = false;

    public static function boot(string $pluginFile): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        self::$pluginFile = $pluginFile;
        self::$packages = self::getPackages($pluginFile);
        require_once __DIR__ . '/functions.php';

        if (!self::meetsRequirements($pluginFile)) {
            return;
        }

        if (isset($_GET['clear-builderius-cache'])) {
            /*
             * Deferred, and it has to be.
             *
             * Authorising this needs wp_validate_auth_cookie(), which lives in
             * pluggable.php - and wp-settings.php requires pluggable.php AFTER it
             * loads active plugins. Calling it from here is a call to an
             * undefined function, which on this one URL is a fatal rather than a
             * refusal. `plugins_loaded` at priority 0 is the first moment the
             * check can be made at all.
             *
             * What this costs: the clear no longer happens before the kernel
             * boots, so the container is rebuilt on the request AFTER the
             * redirect rather than on this one. The redirect means there is one
             * immediately, so the effect is the same.
             *
             * And it is no longer a way back from a cache file so broken that
             * including it is a fatal, because nothing in PHP is. A site in that
             * state is recovered by deleting `uploads/builderius/cache` over
             * SFTP - and in practice by the kernel itself, which removes the
             * directory whenever a Builderius plugin's version changes.
             */
            add_action('plugins_loaded', static function (): void {
                if (self::cacheClearIsAuthorised()) {
                    self::clearCache();
                    self::redirectAfterCacheClear();
                }
            }, 0);
        }

        $developmentMode = defined('BUILDERIUS_DEVELOPMENT_MODE') && BUILDERIUS_DEVELOPMENT_MODE;

        try {
            (new Kernel($developmentMode, $pluginFile, self::$packages))->boot();
        } catch (\Throwable $e) {
            self::reportBootFailure($e);
        }

        // After the kernel, not before: it removes this whole directory whenever a
        // Builderius plugin's version changes, so protection written first is
        // wiped by the very update that introduced it.
        self::hardenCacheDirectory();
    }

    /**
     * The Builderius packages this plugin ships, keyed by package name.
     *
     * Read from Composer's installed.php, which the plugin's build generates. A package's
     * path is the one inside the plugin (`vendor-prefixed/builderius/<name>`), never the
     * resolved one: in the monorepo that entry is a symlink into `packages/`, and its URL
     * has to stay under the plugin's.
     *
     * A package's built JS/CSS is not in the package: the build writes it into each plugin
     * that ships the package, at `assets/<name>`.
     *
     * Every package takes the plugin's version. They are released together, and the
     * version is what names `<package>_loaded_migrations_version` and each saved config's
     * `version` map.
     *
     * @return array<string, array{path: string, url: string, assets_path: string, assets_url: string, version: string}>
     */
    public static function getPackages(string $pluginFile): array
    {
        $pluginDir = dirname($pluginFile);
        $installed = require $pluginDir . '/vendor-prefixed/composer/installed.php';
        $version = get_file_data($pluginFile, ['Version' => 'Version'])['Version'];

        $packages = [];
        foreach ($installed['versions'] as $name => $package) {
            if (($package['type'] ?? '') !== self::PACKAGE_TYPE) {
                continue;
            }
            $short = substr($name, strpos($name, '/') + 1);
            $relative = 'vendor-prefixed/' . $name;
            $packages[$short] = [
                'path' => $pluginDir . '/' . $relative,
                'url' => plugins_url($relative, $pluginFile),
                'assets_path' => $pluginDir . '/assets/' . $short,
                'assets_url' => plugins_url('assets/' . $short, $pluginFile),
                'version' => $version,
            ];
        }

        $orderFile = $pluginDir . '/' . self::PACKAGE_ORDER_FILE;
        if (is_file($orderFile)) {
            $rank = array_flip((array) require $orderFile);
            uksort($packages, static fn(string $a, string $b): int => ($rank[$a] ?? PHP_INT_MAX) <=> ($rank[$b] ?? PHP_INT_MAX));
        }

        return $packages;
    }

    /**
     * The running plugin's version, which every package it ships carries.
     */
    public static function getVersion(): string
    {
        return (string) (reset(self::$packages)['version'] ?? '');
    }

    public static function getPluginFile(): ?string
    {
        return self::$pluginFile;
    }

    public static function isBooted(): bool
    {
        return self::$booted;
    }

    /**
     * Whether the running plugin ships the package with this name.
     */
    public static function hasPackage(string $name): bool
    {
        return isset(self::$packages[$name]);
    }

    public static function meetsRequirements(string $pluginFile): bool
    {
        $failure = null;
        if (version_compare(PHP_VERSION, self::MIN_PHP, '<')) {
            $failure = sprintf(
                'Builderius requires PHP version %s+, but your server is running PHP %s. Please update your PHP version.',
                self::MIN_PHP,
                PHP_VERSION
            );
        } elseif (version_compare(get_bloginfo('version'), self::MIN_WP, '<')) {
            $failure = sprintf(
                'Builderius requires WordPress version %s+, but your site is running WordPress %s. Please update WordPress.',
                self::MIN_WP,
                get_bloginfo('version')
            );
        }
        if ($failure === null) {
            return true;
        }

        error_log('Builderius deactivated due to: ' . $failure);
        add_action('admin_notices', static function () use ($failure) {
            echo self::noticeHtml($failure);
        });
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
        deactivate_plugins(plugin_basename($pluginFile));

        return false;
    }

    public static function clearCache(): void
    {
        $directory = self::cacheDirectory();
        if ($directory !== '') {
            (new Filesystem())->remove($directory);
        }
    }

    /**
     * Everything Builderius caches on disk.
     *
     * One place, because three things live here and all three are removed
     * together: the compiled service container, the compiled Mustache templates,
     * and the persistent object pool (cached pages, and the builder's preview
     * scratch).
     */
    public static function cacheDirectory(): string
    {
        $basedir = wp_upload_dir()['basedir'] ?? '';

        // Empty would make this a relative path, and both callers either delete
        // the directory or write files into it. Neither should guess.
        return $basedir === '' ? '' : sprintf('%s/builderius/cache', $basedir);
    }

    /**
     * Tell the web server not to serve anything in the cache directory.
     *
     * It is under `uploads`, so by default every one of these files is a URL.
     * Two of them are PHP - the compiled container and the compiled templates -
     * and the object pool holds the builder's preview scratch, which includes a
     * developer's own PHP for data variables. None of it has anything to say to
     * a browser, and nothing was stopping one asking.
     *
     * Three files because three servers. `.htaccess` for Apache, in both the 2.4
     * and the 2.2 spelling; `web.config` for IIS; and an empty `index.html`,
     * which is what stops a directory listing on a server that has autoindex on
     * and no opinion about the other two.
     *
     * nginx and OpenLiteSpeed read none of them. That is a server rule the site
     * has to add, and it is why the object pool also keeps its files behind a
     * path derived from the site's salt - see
     * BuilderiusPersistentObjectCache::directory().
     *
     * Runs on every boot, because `?clear-builderius-cache`, a plugin update and
     * an activation all delete this directory, and the protection has to come
     * back with it.
     *
     * EVERY file is the sentinel, not just `.htaccess`. Taking `.htaccess`
     * alone as proof looked like it saved two stat calls and instead made the
     * damage permanent: clearing the cache by hand is a routine thing to do
     * while developing, `rm -rf cache/*` does not match a dotfile, so the glob
     * deletes `web.config` and `index.html` and leaves the one file that says
     * "already done". Hit exactly that way on 2026-11-08 — the directory came
     * back with its Apache rule and nothing for IIS or autoindex, and no
     * later boot would ever have noticed.
     *
     * @param string|null $directory the cache directory; defaults to the real one
     */
    public static function hardenCacheDirectory(?string $directory = null): void
    {
        $directory = $directory ?? self::cacheDirectory();
        if ($directory === '') {
            return;
        }

        $files = self::cacheDirectoryGuards();

        foreach (array_keys($files) as $name) {
            if (!is_file($directory . '/' . $name)) {
                $missing = true;
                break;
            }
        }
        if (!isset($missing)) {
            return;
        }

        if (!is_dir($directory) && !wp_mkdir_p($directory)) {
            return;
        }

        foreach ($files as $name => $contents) {
            $path = $directory . '/' . $name;
            if (!is_file($path) && false !== @file_put_contents($path, $contents)) {
                @chmod($path, 0644);
            }
        }
    }

    /**
     * The files that keep the cache directory off the web, by name.
     *
     * Named rather than inline so a test can assert the set without reproducing
     * it, which is the only way an assertion about "all of them" means anything.
     *
     * @return array<string, string>
     */
    public static function cacheDirectoryGuards(): array
    {
        return [
            '.htaccess' => "# Builderius keeps compiled code and cached output here.\n"
                . "# None of it is meant to be fetched over HTTP.\n"
                . "<IfModule mod_authz_core.c>\n"
                . "\tRequire all denied\n"
                . "</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\n"
                . "\tOrder allow,deny\n"
                . "\tDeny from all\n"
                . "</IfModule>\n",
            'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                . "<configuration>\n"
                . "\t<system.webServer>\n"
                . "\t\t<authorization>\n"
                . "\t\t\t<deny users=\"*\" />\n"
                . "\t\t</authorization>\n"
                . "\t</system.webServer>\n"
                . "</configuration>\n",
            // Silence, for a server with autoindex on and no view on the above.
            'index.html' => '',
        ];
    }

    /**
     * Whether the request asking for `?clear-builderius-cache` may have it.
     *
     * It could not, before: the parameter was honoured for anybody, and it
     * removes the page cache, the compiled Mustache templates AND the compiled
     * service container, so a loop over that URL made the site rebuild all three
     * on every request. The parameter is also its own cache key at every layer,
     * so each request reaches the origin.
     *
     * Three things this deliberately does NOT do.
     *
     * It does not call wp_get_current_user(). This runs while WordPress is
     * loading plugins - that early position is the point, see below - and
     * resolving the current user here would settle it before any plugin that
     * filters `determine_current_user` has loaded, which is how a bootstrap
     * breaks somebody's SSO for every request on the site. The login cookie is
     * read directly and the user is never made current.
     *
     * It does not check a nonce. Verifying one needs the current user, which is
     * the call above; and a cross-site request that makes an administrator drop
     * a cache costs performance, not integrity.
     *
     * It does not consult a filter. Nothing can have added one yet.
     *
     * Called from `plugins_loaded` rather than from boot(), because
     * wp_validate_auth_cookie() is in pluggable.php and WordPress requires that
     * AFTER it loads active plugins. There is no earlier moment at which this
     * question can be asked.
     *
     * `builderius_clear_cache()` is untouched and ungated: code and WP-CLI are
     * already inside the trust boundary, and WP-CLI has no cookie to offer.
     */
    public static function cacheClearIsAuthorised(): bool
    {
        // Defined by wp_cookie_constants(), which wp-settings.php calls before it
        // loads active plugins. Its absence means WordPress has not got far
        // enough for the two functions below to be there either.
        if (!defined('LOGGED_IN_COOKIE') || empty($_COOKIE[LOGGED_IN_COOKIE])) {
            return false;
        }

        $userId = wp_validate_auth_cookie($_COOKIE[LOGGED_IN_COOKIE], 'logged_in');
        if (!$userId) {
            return false;
        }

        // Granted to `administrator` by BuilderiusDevelopmentCapabilityAddingHook,
        // and a site is free to move it to a designer role - which is the only
        // reason it is a capability of its own. Named as a literal rather than
        // through that class so the bootstrap does not pull a bundle, and the
        // swoop hook classes behind it, into the request before the kernel.
        return user_can((int)$userId, self::DEVELOPMENT_CAPABILITY);
    }

    public static function redirectAfterCacheClear(): void
    {
        $url = str_replace(['?clear-builderius-cache', '&clear-builderius-cache'], '', $_SERVER['REQUEST_URI']);
        header(sprintf('Location: %s', $url));
        exit;
    }

    public static function handleCacheError(): void
    {
        if (isset($_GET['cache_cleared'])) {
            add_action('admin_notices', static function () {
                echo self::noticeHtml(esc_html__('Builderius cache clear failed. Please check permissions or try manually.', 'builderius'));
            });

            return;
        }

        $cleanUrl = preg_replace('/(&|\?)clear-builderius-cache/', '', $_SERVER['REQUEST_URI']);
        $separator = str_contains($cleanUrl, '?') ? '&' : '?';
        header(sprintf('Location: %s%scache_cleared=1', $cleanUrl, $separator));
        exit;
    }

    /**
     * A boot failure is invisible from the outside: no hooks register, so the site serves
     * pages as though Builderius were not installed, and the Plugins screen goes on listing
     * it as active. The log line carries the class, origin and the top of the trace — enough
     * to identify an intermittent failure from a log someone mails in — and wp-admin says
     * so to whoever could act on it, since the message names a file path.
     */
    private static function reportBootFailure(\Throwable $e): void
    {
        error_log(sprintf(
            'Builderius boot error: %s [%s] at %s:%d%s%s',
            $e->getMessage(),
            get_class($e),
            $e->getFile(),
            $e->getLine(),
            PHP_EOL,
            substr($e->getTraceAsString(), 0, 2000)
        ));
        if (str_contains($e->getMessage(), '/builderius/cache')) {
            self::handleCacheError();
        }

        add_action('admin_notices', static function () use ($e) {
            if (!current_user_can('manage_options')) {
                return;
            }
            echo self::noticeHtml(sprintf(
                /* translators: %s: the underlying error message. */
                __('Builderius could not start, so none of it is active on this site. The error was: %s', 'builderius'),
                $e->getMessage()
            ));
        });
    }

    private static function noticeHtml(string $message): string
    {
        return sprintf('<div class="notice notice-error">%s</div>', wpautop(esc_html($message)));
    }
}
