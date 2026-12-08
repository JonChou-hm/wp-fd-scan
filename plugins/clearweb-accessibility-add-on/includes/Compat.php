<?php

declare(strict_types=1);

namespace Clearweb\AccessibilitySuite;

/**
 * Small helpers for WordPress 6.2 / PHP 7.4 compatibility.
 */
final class Compat
{
    /**
     * Sanitize a hex color, with a fallback when core's helper is missing or the value is invalid.
     *
     * `sanitize_hex_color()` is always loaded on the front end since WordPress 6.2.
     * The local regex matches that helper so REST/front-end sanitizing stays consistent.
     */
    public static function sanitizeHexColor(string $color, string $fallback = '#0852e0'): string
    {
        if (function_exists('sanitize_hex_color')) {
            $sanitized = sanitize_hex_color($color);
            if (is_string($sanitized) && $sanitized !== '') {
                return $sanitized;
            }

            return $fallback;
        }

        $color = trim($color);
        if ($color !== '' && preg_match('/^#([A-Fa-f0-9]{3}){1,2}$/', $color)) {
            return $color;
        }

        return $fallback;
    }
}
