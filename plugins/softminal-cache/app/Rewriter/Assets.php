<?php

namespace SoftminalCache\App\Rewriter;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Files;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Files the optimiser writes for browsers to download (minified scripts and styles).
 *
 * They live in their own folder, separate from the stored pages, because the page-cache folder
 * denies direct access and these must be fetchable. Names include a hash of the source file's path,
 * size and modification time, so a changed file gets a new name and nothing ever needs invalidating.
 */
final class Assets
{
    /** Bump when the way files are produced changes, so old outputs are not reused. */
    const VERSION = 1;

    /** Source files larger than this are left alone. */
    const MAX_BYTES = 1048576;

    /**
     * Folder for this site's files, with a trailing slash. Every site on a network has its own sub-folder,
     * so one site's admin can never delete the files another site's pages use.
     */
    public static function root(): string
    {
        return trailingslashit(WP_CONTENT_DIR) . 'cache/softminal-cache-assets/' . self::siteFolder();
    }

    /** Public address of that folder, with a trailing slash. */
    public static function url(): string
    {
        $url = trailingslashit(content_url('/cache/softminal-cache-assets')) . self::siteFolder();

        // A background job (cron, WP-CLI) is not an https request, so content_url() would say http on an https site.
        if (strpos((string) get_option('home'), 'https://') === 0 && strpos($url, 'http://') === 0) {
            $url = 'https://' . substr($url, 7);
        }

        return $url;
    }

    /**
     * The file on disk behind a script or style address on this site, or null.
     *
     * Only files inside wp-content or wp-includes with the expected extension, read by a real path,
     * so a crafted address cannot point anywhere else on the server.
     *
     * @param string       $url        As written in the page.
     * @param string       $extension  "js" or "css".
     * @param list<string> $hosts      Hosts this site answers on.
     */
    public static function localPath(string $url, string $extension, array $hosts): ?string
    {
        return self::localFile($url, [$extension], $hosts);
    }

    /**
     * Same as localPath() for any of several extensions (images, for example).
     *
     * @param string       $url        As written in the page.
     * @param list<string> $extensions Lower-case extensions that are allowed.
     * @param list<string> $hosts      Hosts this site answers on.
     */
    public static function localFile(string $url, array $extensions, array $hosts): ?string
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || !isset($parts['path'])) {
            return null;
        }
        if (isset($parts['host'])) {
            $host = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
            if (!in_array($host, $hosts, true)) {
                return null;
            }
        } elseif (strpos($url, '//') === 0) {
            return null;
        }

        $path = rawurldecode($parts['path']);
        if (strpos($path, "\0") !== false || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $extensions, true)) {
            return null;
        }

        $candidate = null;
        $contentPath = (string) wp_parse_url(content_url(), PHP_URL_PATH);
        $includesPath = trailingslashit((string) wp_parse_url(site_url(), PHP_URL_PATH)) . 'wp-includes/';
        if ($contentPath !== '' && strpos($path, trailingslashit($contentPath)) === 0) {
            $candidate = trailingslashit(WP_CONTENT_DIR) . substr($path, strlen(trailingslashit($contentPath)));
        } elseif (strpos($path, $includesPath) === 0) {
            $candidate = trailingslashit(ABSPATH) . 'wp-includes/' . substr($path, strlen($includesPath));
        }
        if ($candidate === null) {
            return null;
        }

        $real = realpath($candidate);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            return null;
        }
        foreach ([WP_CONTENT_DIR, ABSPATH . 'wp-includes'] as $allowed) {
            $root = realpath($allowed);
            if ($root !== false && strpos($real, trailingslashit($root)) === 0) {
                return $real;
            }
        }

        return null;
    }

    /**
     * Write a produced file and return its public address.
     *
     * @param string $kind   "js" or "css".
     * @param string $source The source file on disk, which the name is derived from.
     * @param string $code   What to write.
     */
    public static function store(string $kind, string $source, string $code): ?string
    {
        $name = self::name($kind, $source);
        $file = self::root() . $kind . '/' . $name;

        if (!is_file($file)) {
            // Both the folder and the kind's sub-folder get an index.php so neither can be listed.
            Files::ensureDir(self::root(), false);
            Files::ensureDir(self::root() . $kind, false);
            if (!Files::write($file, $code)) {
                return null;
            }
        }

        return self::url() . $kind . '/' . $name;
    }

    /**
     * Write one file made from several sources (combine) and return its public address. The name
     * changes when any source changes, like store().
     *
     * @param list<string> $sources Source files on disk, in order.
     */
    public static function storeCombined(string $kind, array $sources, string $code): ?string
    {
        $name = self::combinedName($kind, $sources);
        $file = self::root() . $kind . '/' . $name;
        if (!is_file($file)) {
            Files::ensureDir(self::root(), false);
            Files::ensureDir(self::root() . $kind, false);
            if (!Files::write($file, $code)) {
                return null;
            }
        }

        return self::url() . $kind . '/' . $name;
    }

    /**
     * The address of an earlier combined file for exactly these sources, or null.
     *
     * @param list<string> $sources
     */
    public static function existingCombined(string $kind, array $sources): ?string
    {
        $name = self::combinedName($kind, $sources);

        return is_file(self::root() . $kind . '/' . $name) ? self::url() . $kind . '/' . $name : null;
    }

    /** @param list<string> $sources */
    public static function combinedName(string $kind, array $sources): string
    {
        $parts = [];
        foreach ($sources as $source) {
            $parts[] = $source . '|' . (int) filemtime($source) . '|' . (int) filesize($source);
        }

        return 'combined-' . substr(hash('sha256', implode("\n", $parts) . '|' . self::VERSION . '|' . $kind), 0, 16) . '.' . $kind;
    }

    /** The address of an earlier result for this source, or null when it has not been produced. */
    public static function existing(string $kind, string $source): ?string
    {
        $name = self::name($kind, $source);

        return is_file(self::root() . $kind . '/' . $name) ? self::url() . $kind . '/' . $name : null;
    }

    /** File name for the result of processing a source file: basename plus a hash that changes with the file. */
    public static function name(string $kind, string $source): string
    {
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '-', pathinfo($source, PATHINFO_FILENAME)) ?: 'file';
        $hash = substr(hash('sha256', $source . '|' . (int) filemtime($source) . '|' . (int) filesize($source) . '|' . self::VERSION . '|' . $kind), 0, 12);

        return substr($base, 0, 60) . '-' . $hash . '.' . $kind;
    }

    /** Delete every produced file (deactivate, uninstall). */
    public static function purge(): void
    {
        // Only this site's own folders: on a network the main site's folder also holds the other sites' ones.
        foreach (['css', 'js', 'fonts', 'used-css'] as $kind) {
            Files::deleteTree(self::root() . $kind);
        }
    }

    /** `site-{id}/` for a network site other than the main one, empty otherwise (the same rule as Config::root()). */
    private static function siteFolder(): string
    {
        return function_exists('is_multisite') && is_multisite() && !is_main_site() ? 'site-' . get_current_blog_id() . '/' : '';
    }

    /**
     * Delete the produced files of a kind whose minify or combine was just switched off (cached pages are
     * purged by the same save; files still in use are made again on the next visit).
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public static function sync(array $before, array $after): void
    {
        foreach (['js', 'css'] as $kind) {
            $off = static fn(string $flag): bool => !empty($before['modules'][$kind][$flag]) && empty($after['modules'][$kind][$flag]);
            if ($off('minify') || $off('combine')) {
                foreach ((array) glob(self::root() . $kind . '/*.' . $kind) as $file) {
                    if (is_file((string) $file)) {
                        Files::delete((string) $file);
                    }
                }
            }
        }
    }

    /** Delete produced files nobody has used for a month (daily clean-up). */
    public static function removeStale(): void
    {
        $cutoff = time() - 30 * DAY_IN_SECONDS;
        foreach (['js', 'css'] as $kind) {
            foreach ((array) glob(self::root() . $kind . '/*.' . $kind) as $file) {
                if (is_file((string) $file) && (int) filemtime((string) $file) < $cutoff) {
                    Files::delete((string) $file);
                }
            }
        }
    }
}
