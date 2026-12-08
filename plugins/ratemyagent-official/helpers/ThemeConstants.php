<?php

namespace Rma\Helpers;

/**
 * Theme constants for the RateMyAgent plugin
 *
 * Centralized constants for default theme colors and UI styling.
 *
 * @package Rma\Helpers
 * @since 1.7.0
 */
class ThemeConstants
{
    // Star ratings color
    const DEFAULT_STAR_COLOR = '#FBB116';      // Gold/amber color for stars

    // Text colors
    const DEFAULT_TEXT_PRIMARY = '#1A222C';    // Dark blue - primary text
    const DEFAULT_TEXT_SECONDARY = '#484E56';  // Gray - secondary/muted text

    // Background colors
    const DEFAULT_BACKGROUND = '#FFFFFF';      // White - default background

    // Pagination colors
    const DEFAULT_PAGINATION = '#1A222C';      // Dark blue - pagination controls

    /**
     * Get all default theme colors as an associative array
     *
     * @return array<string, string> Array of color keys and hex values
     * @since 1.7.0
     */
    public static function get_default_colors(): array
    {
        return [
            'star_color' => self::DEFAULT_STAR_COLOR,
            'text_primary' => self::DEFAULT_TEXT_PRIMARY,
            'text_secondary' => self::DEFAULT_TEXT_SECONDARY,
            'background' => self::DEFAULT_BACKGROUND,
            'pagination' => self::DEFAULT_PAGINATION,
        ];
    }

    /**
     * Validate a hex color code
     *
     * @param string $color Hex color code to validate
     * @return bool True if valid hex color
     * @since 1.7.0
     */
    public static function is_valid_hex_color(string $color): bool
    {
        return (bool) preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $color);
    }

    /**
     * Sanitize a hex color or return default
     *
     * @param string $color     Hex color to sanitize
     * @param string $default   Default color if invalid
     * @return string Sanitized hex color
     * @since 1.7.0
     */
    public static function sanitize_hex_color(string $color, string $default = self::DEFAULT_STAR_COLOR): string
    {
        return self::is_valid_hex_color($color) ? $color : $default;
    }
}
