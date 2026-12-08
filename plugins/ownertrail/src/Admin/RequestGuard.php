<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Api\SvnLogClient;

final class RequestGuard
{
    /** @param mixed $raw */
    public static function slug($raw): ?string
    {
        if (!is_string($raw) || self::isLaundered($raw)) {
            return null;
        }

        $value = trim(wp_unslash($raw));

        return \OwnerTrail\Scan\InventoryCollector::isLocalSlug($value) ? $value : null;
    }

    /** @param mixed $raw */
    public static function id($raw): ?int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : null;
        }

        if (!is_string($raw) || self::isLaundered($raw)) {
            return null;
        }

        $value = trim(wp_unslash($raw));

        if ($value === '' || !ctype_digit($value)) {
            return null;
        }

        $id = (int) $value;

        return $id > 0 ? $id : null;
    }

    /** Like id(), but zero is a legitimate count and is not rejected. */
    public static function count($raw): ?int
    {
        if (is_int($raw)) {
            return $raw >= 0 ? $raw : null;
        }

        if (!is_string($raw) || self::isLaundered($raw)) {
            return null;
        }

        $value = trim(wp_unslash($raw));

        return $value !== '' && ctype_digit($value) ? (int) $value : null;
    }

    /**
     * @param mixed    $raw
     * @param string[] $allowed
     */
    public static function enumValue($raw, array $allowed, string $default): string
    {
        if (!is_string($raw) || self::isLaundered($raw)) {
            return $default;
        }

        $value = trim(wp_unslash($raw));

        return in_array($value, $allowed, true) ? $value : $default;
    }

    /** @param mixed $raw */
    public static function flag($raw): bool
    {
        if (!is_string($raw) || self::isLaundered($raw)) {
            return false;
        }

        return in_array(strtolower(trim(wp_unslash($raw))), array('1', 'on', 'true', 'yes'), true);
    }

    /**
     * No value this class ever accepts can legitimately contain a NUL byte
     * or a literal backslash: slugs are [a-z0-9-], ids are digits, enum
     * values and flags are short fixed vocabularies, and WordPress's
     * addslashes() of $_GET/$_POST never inserts a backslash before any of
     * those characters. But trim()'s default character list strips a
     * leading/trailing NUL, and stripslashes() (what wp_unslash() calls)
     * drops a lone trailing backslash — so without this check, a malformed
     * value such as "RESET\0" or "RESET\" would be silently normalised into
     * the clean string "RESET" and pass whatever allow-list check comes
     * after. Reject both up front, before wp_unslash()/trim() ever run.
     */
    private static function isLaundered(string $raw): bool
    {
        return strpos($raw, "\0") !== false || strpos($raw, '\\') !== false;
    }
}
