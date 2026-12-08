<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * The one gate every file path passes before OwnerTrail reads it: a
 * checksum list from the network or a name found on disk must be a plain
 * relative path that resolves to a file inside its own root.
 */
final class PathGuard
{
    public static function relative(string $path): bool
    {
        if ($path === '' || strpos($path, "\0") !== false || strpos($path, chr(92)) !== false || $path[0] === '/' || preg_match('#^[A-Za-z]:#', $path)) {
            return false;
        }
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }

        return true;
    }

    /** Absolute path of an existing regular file inside $root, or null. */
    public static function resolve(string $root, string $relative): ?string
    {
        $base = realpath($root);
        if ($base === false || !self::relative($relative)) {
            return null;
        }
        $full = realpath($base . '/' . $relative);
        if ($full === false || !is_file($full)) {
            return null;
        }
        $prefix = rtrim(str_replace(chr(92), '/', $base), '/') . '/';

        return strpos(str_replace(chr(92), '/', $full), $prefix) === 0 ? $full : null;
    }
}
