<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- wp-config.php is edited in place with an atomic, verified
// write; WP_Filesystem may need FTP credentials, which an activation hook can't ask for.

/**
 * Adds and removes `define( 'WP_CACHE', true );` in wp-config.php so the
 * drop-in is loaded.
 *
 * No backup file is written next to wp-config.php: a copy there could be
 * downloadable and expose the database password. Instead the new content is
 * syntax-checked, written atomically, re-read, and the original restored from
 * memory if anything differs. Only the line this plugin added (it carries a
 * marker comment) is ever removed.
 */
final class WpConfig
{
    const MARKER = '// Added by Softminal Cache';
    const LINE = "define( 'WP_CACHE', true ); " . self::MARKER;

    public static function path(): ?string
    {
        if (file_exists(ABSPATH . 'wp-config.php')) {
            return ABSPATH . 'wp-config.php';
        }
        $parent = dirname(ABSPATH) . '/wp-config.php';
        if (file_exists($parent) && !file_exists(dirname(ABSPATH) . '/wp-settings.php')) {
            return $parent;
        }

        return null;
    }

    /** Whether WP_CACHE is on for this request. */
    public static function isOn(): bool
    {
        return defined('WP_CACHE') && WP_CACHE;
    }

    /**
     * @return string "exists", "added", "not_writable" or "unsupported"
     */
    public static function add(): string
    {
        if (self::isOn()) {
            return 'exists';
        }

        $path = self::path();
        if ($path === null) {
            return 'unsupported';
        }

        $original = (string) file_get_contents($path);
        $updated = self::withWpCache($original);
        if ($updated === null) {
            return 'unsupported';
        }
        if ($updated === $original) {
            return 'exists';
        }

        return self::replace($path, $original, $updated) ? 'added' : 'not_writable';
    }

    /** Remove the line this plugin added; leaves any other WP_CACHE define alone. */
    public static function remove(): void
    {
        $path = self::path();
        if ($path === null) {
            return;
        }

        $original = (string) file_get_contents($path);
        $updated = self::withoutWpCache($original);
        if ($updated !== $original) {
            self::replace($path, $original, $updated);
        }
    }

    /**
     * Contents with WP_CACHE turned on, or null when the file has an unusual
     * shape we won't touch.
     */
    public static function withWpCache(string $source): ?string
    {
        if (preg_match('/define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*(true|1)\s*\)\s*;/i', $source)) {
            return $source;
        }

        // An existing "WP_CACHE false" is switched on in place.
        $count = 0;
        $updated = preg_replace('/define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*(false|0)\s*\)\s*;[^\r\n]*/i', self::LINE, $source, 1, $count);
        if ($count === 1 && is_string($updated)) {
            return $updated;
        }

        // Otherwise right after the opening tag.
        if (!preg_match('/^<\?php[ \t]*\R/', $source)) {
            return null;
        }
        // After the opening tag, and after a leading declare(), which PHP requires to be the first statement.
        $updated = preg_replace('/^(<\?php[ \t]*(\R)(?:(?:\s|\/\/[^\r\n]*|#[^\r\n]*|\/\*.*?\*\/)*declare\s*\([^)]*\)\s*;[ \t]*\R)?)/s', '$1' . self::LINE . '$2', $source, 1);

        return is_string($updated) ? $updated : null;
    }

    public static function withoutWpCache(string $source): string
    {
        $updated = preg_replace('/^[^\r\n]*' . preg_quote(self::MARKER, '/') . '[^\r\n]*\R/m', '', $source);

        return is_string($updated) ? $updated : $source;
    }

    /** Syntax check without executing anything. */
    public static function isValidPhp(string $source): bool
    {
        try {
            // TOKEN_PARSE throws a ParseError on invalid syntax; an empty result means an empty file.
            return token_get_all($source, TOKEN_PARSE) !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function replace(string $path, string $original, string $updated): bool
    {
        if (!self::isValidPhp($updated) || !is_writable($path)) {
            return false;
        }

        $dir = dirname($path);
        $written = is_writable($dir)
            ? self::atomicWrite($path, $updated)
            : file_put_contents($path, $updated, LOCK_EX) !== false;

        clearstatcache(true, $path);
        if ($written && file_get_contents($path) === $updated) {
            return true;
        }

        // Anything unexpected: put the original back.
        file_put_contents($path, $original, LOCK_EX);

        return false;
    }

    private static function atomicWrite(string $path, string $contents): bool
    {
        // tempnam() creates the file owner-only (0600) before a byte of the secrets is in it, so another account on a
        // shared host cannot open it in the moment before the original permissions are applied below.
        $dir = dirname($path);
        $tmp = tempnam($dir, '.wp-config.');
        if ($tmp === false || realpath(dirname($tmp)) !== realpath($dir)) {
            if (is_string($tmp)) {
                @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- tempnam() fell back to another folder: a rename there would not be atomic
            }
            return false;
        }
        $perms = fileperms($path);
        if (file_put_contents($tmp, $contents, LOCK_EX) !== strlen($contents)) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A short write (full disk) must never replace wp-config.php
            return false;
        }
        if ($perms !== false) {
            @chmod($tmp, $perms & 0777); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Keep the original permissions where allowed
        }
        if (!rename($tmp, $path)) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Clean-up of our own temp file
            return false;
        }

        return true;
    }
}
