<?php

namespace SoftminalCache\App\Core;

use SoftminalCache\App\Cache\Config;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Safe Mode switches off every asset optimisation (CSS, JS, images, fonts,
 * bloat control) while the page cache keeps working, so a broken page can be
 * diagnosed in one click. Three ways in, strongest first:
 *
 * - `define('SOFTMINAL_CACHE_SAFE_MODE', true);` in wp-config.php (locked in the screen)
 * - the switch in the screen's gear menu (saved setting, part of the Undo history)
 * - `?softminal_cache_safe=1` on any front-end URL, for logged-in admins only, for that request
 */
final class SafeMode
{
    const QUERY_ARG = 'softminal_cache_safe';

    const SOURCE_CONSTANT = 'constant';
    const SOURCE_SETTING  = 'setting';
    const SOURCE_QUERY    = 'query';

    /** True when asset optimisation must be skipped for this request. */
    public static function active(): bool
    {
        return self::source() !== null;
    }

    /**
     * Why Safe Mode is on, or null when it is off.
     *
     * @return self::SOURCE_*|null
     */
    public static function source(): ?string
    {
        if (defined('SOFTMINAL_CACHE_SAFE_MODE') && SOFTMINAL_CACHE_SAFE_MODE) {
            return self::SOURCE_CONSTANT;
        }

        if (Config::get()['safe_mode']) {
            return self::SOURCE_SETTING;
        }

        return self::queryRequested() ? self::SOURCE_QUERY : null;
    }

    /** The URL flag only counts for admins; it changes nothing stored, so it needs no nonce. */
    private static function queryRequested(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only per-request flag, honoured only for users who can manage options
        $flag = isset($_GET[self::QUERY_ARG]) ? sanitize_text_field(wp_unslash((string) $_GET[self::QUERY_ARG])) : '';

        return $flag === '1' && current_user_can('manage_options');
    }
}
