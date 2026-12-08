<?php
/**
 * Query arguments of the plugin's admin screens.
 *
 * Every screen argument read from the query string (tab, page number, search,
 * filters, selected account) goes through read(). It returns the value only
 * when the request carries a valid view nonce and the user can manage the
 * shop; otherwise the screen renders with its defaults.
 *
 * Every link to a plugin screen carries that nonce: admin_url() links get it
 * from the filter below, GET forms print it with field().
 */

if (!defined('ABSPATH')) exit;

final class LFLISTER_View_Args
{
    public const ACTION = 'lflister_view';
    public const FIELD  = '_lflister_view';

    /** @var string Nonce for the current user, created once per request. */
    private static $nonce = '';

    public static function init(): void
    {
        add_filter('admin_url', [self::class, 'sign_admin_url'], 10, 2);
    }

    public static function nonce(): string
    {
        if (self::$nonce === '') {
            self::$nonce = wp_create_nonce(self::ACTION);
        }
        return self::$nonce;
    }

    /**
     * Sanitized value of a screen argument, or null when the argument is
     * absent, the view nonce does not verify, or the user cannot manage the
     * shop.
     *
     * @param callable $sanitize receives the unslashed string
     * @return mixed|null
     */
    private static function read(string $key, callable $sanitize)
    {
        if (!isset($_GET[self::FIELD], $_GET[$key])) {
            return null;
        }
        $nonce = sanitize_text_field(wp_unslash((string) $_GET[self::FIELD]));
        if (!wp_verify_nonce($nonce, self::ACTION)) {
            return null;
        }
        if (!current_user_can('manage_woocommerce')) {
            return null;
        }
        if (!is_scalar($_GET[$key])) {
            return null;
        }
        if ($sanitize === 'absint') {
            return absint((string) wp_unslash($_GET[$key]));
        }
        if ($sanitize === 'sanitize_key') {
            return sanitize_key((string) wp_unslash($_GET[$key]));
        }
        return sanitize_text_field((string) wp_unslash($_GET[$key]));
    }

    /**
     * Slug of the admin screen being displayed. Routing only: it selects
     * which screen renders, never what it reads or writes. WordPress resolves
     * it into $plugin_page before admin_init.
     */
    public static function page(string $default = ''): string
    {
        global $plugin_page;
        if (is_string($plugin_page) && $plugin_page !== '') {
            return sanitize_key($plugin_page);
        }
        if (function_exists('get_current_screen')) {
            $screen = get_current_screen();
            if ($screen && is_string($screen->id) && ($pos = strpos($screen->id, '_page_')) !== false) {
                return sanitize_key(mb_substr($screen->id, $pos + 6, null, 'UTF-8'));
            }
        }
        return $default;
    }

    /** True when the argument is present, signed and not empty. */
    public static function has(string $key): bool
    {
        return self::text($key) !== '';
    }

    /** Integer argument, never negative. */
    public static function absint(string $key, int $default = 0): int
    {
        $value = self::read($key, 'absint');
        return $value === null ? $default : (int) $value;
    }

    /** Key-like argument (tab, status, filter). */
    public static function key(string $key, string $default = ''): string
    {
        $value = self::read($key, 'sanitize_key');
        return ($value === null || $value === '') ? $default : (string) $value;
    }

    /** Text argument, such as the search box or an order number. */
    public static function text(string $key, string $default = ''): string
    {
        $value = self::read($key, 'sanitize_text_field');
        return ($value === null || $value === '') ? $default : (string) $value;
    }

    /** Hidden field for a GET form that targets a plugin screen. */
    public static function field(): void
    {
        printf(
            '<input type="hidden" name="%s" value="%s">',
            esc_attr(self::FIELD),
            esc_attr(self::nonce())
        );
    }

    /** Adds the view nonce to a URL that targets a plugin screen. */
    public static function sign(string $url): string
    {
        return add_query_arg(self::FIELD, self::nonce(), $url);
    }

    /**
     * admin_url filter: a link to one of the plugin's screens carries the
     * view nonce, so the arguments it passes are honoured by the screen.
     */
    public static function sign_admin_url($url, $path = '')
    {
        if (!is_string($url) || !is_string($path) || !is_user_logged_in()) {
            return $url;
        }
        if (strpos($path, 'admin.php?page=lflister') !== 0 || strpos($path, self::FIELD . '=') !== false) {
            return $url;
        }
        // The OAuth return address is registered at eBay: it stays unsigned.
        if (strpos($path, 'oauth_callback') !== false) {
            return $url;
        }
        return self::sign($url);
    }
}
