<?php

namespace SoftminalCache\App\Cache;

use SoftminalCache\App\Rewriter\Assets;

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- The page cache writes and deletes its own files on every
// request, including inside an output-buffer callback, where WP_Filesystem (which may need FTP credentials)
// can't be used. Every path here is inside the cache root (see isInsideRoot()).

/**
 * File operations for the cache directory: atomic writes and deletes that can
 * never leave the cache root.
 */
final class Files
{
    /**
     * The .htaccess that keeps stored pages from being fetched directly. Pages are only ever
     * served by PHP (the drop-in), so nothing in the cache folder needs to be reachable by URL.
     * It works on Apache and LiteSpeed; on Nginx the same folder must be denied in the server config.
     */
    const HTACCESS = "# Softminal Cache: stored pages are served by PHP, never directly.\n"
        . "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
        . "<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n";

    /**
     * Create a directory (and parents). By default it is also kept from being listed or fetched
     * directly; folders that browsers must download from (the produced scripts and styles) pass
     * false and only get an index.php so they cannot be listed.
     */
    public static function ensureDir(string $dir, bool $denyAccess = true): bool
    {
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return false;
        }
        if ($denyAccess) {
            self::protect($dir);
        } elseif (!file_exists(trailingslashit($dir) . 'index.php')) {
            @file_put_contents(trailingslashit($dir) . 'index.php', "<?php\n// Silence is golden.\n"); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best effort
        }

        return true;
    }

    /** Put an empty index.php and a deny-all .htaccess in a folder, unless they are already there. */
    public static function protect(string $dir): void
    {
        $dir = trailingslashit($dir);
        if (!file_exists($dir . 'index.php')) {
            @file_put_contents($dir . 'index.php', "<?php\n// Silence is golden.\n"); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best effort
        }
        if (!file_exists($dir . '.htaccess')) {
            @file_put_contents($dir . '.htaccess', self::HTACCESS); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best effort
        }
    }

    /** Write a file atomically: temp file in the same directory, then rename. */
    public static function write(string $file, string $contents): bool
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return false;
        }

        if (!self::isInsideRoot($dir)) {
            return false;
        }

        $tmp = $file . '.' . wp_generate_password(8, false) . '.tmp';
        // A full disk gives a short write, not false: only a complete file may replace the old one.
        if (file_put_contents($tmp, $contents, LOCK_EX) !== strlen($contents)) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Clean-up of our own temp file
            return false;
        }
        if (!rename($tmp, $file)) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Clean-up of our own temp file
            return false;
        }

        return true;
    }

    /** Delete a directory tree, only when it lies inside the cache root. */
    public static function deleteTree(string $dir): void
    {
        if (!is_dir($dir) || !self::isInsideRoot($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname()); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- May be in use by a concurrent request
            } else {
                @unlink($item->getPathname()); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- May be in use by a concurrent request
            }
        }
        @rmdir($dir); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- See above
    }

    /** Delete the cached copies in one directory (not its sub-directories). */
    public static function deletePagesIn(string $dir): void
    {
        if (!is_dir($dir) || !self::isInsideRoot($dir)) {
            return;
        }
        foreach ((array) glob(trailingslashit($dir) . 'index*.html') as $file) {
            @unlink((string) $file); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- May already be gone
        }
    }

    /** Remove empty directories below a folder (the folder itself stays). */
    public static function pruneEmptyDirs(string $dir): void
    {
        if (!is_dir($dir) || !self::isInsideRoot($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname()); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fails harmlessly when the directory still has files
            }
        }
    }

    public static function delete(string $file): void
    {
        if (is_file($file) && self::isInsideRoot(dirname($file))) {
            @unlink($file); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- May already be gone
        }
    }

    /** Whether a path is inside the cache folder or the folder of produced scripts and styles. */
    public static function isInsideRoot(string $path): bool
    {
        $real = realpath($path);
        if ($real === false) {
            return false;
        }
        foreach ([Config::root(), Assets::root()] as $allowed) {
            $root = realpath($allowed);
            if ($root !== false && strpos(trailingslashit($real), trailingslashit($root)) === 0) {
                return true;
            }
        }

        return false;
    }
}
