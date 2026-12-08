<?php
if (!defined('ABSPATH')) exit;

/**
 * Small helper for emitting the plugin's inline JavaScript and CSS the WordPress way.
 *
 * The admin screens build short scripts from PHP values (nonces, icon SVGs, counts),
 * so they cannot live in a static .js file. Instead of printing raw <script> tags,
 * we attach them with wp_add_inline_script() to a registered handle, which is what
 * WordPress.org asks for (performance and compatibility).
 *
 * Call WPMM_Assets::js($code) from inside a render method; the code is queued and
 * printed in the admin footer, after its handle. The leading/trailing <script> tags
 * are added by WordPress, so pass JavaScript only (no tags).
 */
class WPMM_Assets {

    const HANDLE = 'wpmm-inline';
    protected static $booted = false;

    public static function init() {
        add_action('admin_enqueue_scripts', [__CLASS__, 'register'], 1);
    }

    public static function register() {
        // An empty registered handle we can hang inline scripts on, on our own pages only.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether to register our asset handle.
        if (strpos($page, 'wpmm-') !== 0) return;
        if (!wp_script_is(self::HANDLE, 'registered')) {
            wp_register_script(self::HANDLE, false, [], WPMM_VERSION, true);
            wp_enqueue_script(self::HANDLE);
            self::$booted = true;
        }
    }

    // Capture JavaScript printed by a callback and queue it. The buffer is opened and
    // closed inside this one method, so there is never an open buffer left on the stack.
    public static function capture(callable $printer) {
        ob_start();
        try { $printer(); }
        finally { $code = ob_get_clean(); }
        self::js($code);
    }

    // Queue a block of JavaScript (no <script> tags). Safe to call many times.
    public static function js($code) {
        $code = (string) $code;
        if ($code === '') return;
        if (self::$booted || wp_script_is(self::HANDLE, 'enqueued') || wp_script_is(self::HANDLE, 'registered')) {
            wp_add_inline_script(self::HANDLE, $code);
            return;
        }
        // Fallback (e.g. custom login page outside admin_enqueue_scripts): register now.
        wp_register_script(self::HANDLE, false, [], WPMM_VERSION, true);
        wp_enqueue_script(self::HANDLE);
        self::$booted = true;
        wp_add_inline_script(self::HANDLE, $code);
    }

    // Queue a block of CSS (no <style> tags), attached to the main admin stylesheet.
    public static function css($code) {
        $code = (string) $code;
        if ($code === '') return;
        $handle = wp_style_is('wpmm-admin', 'registered') || wp_style_is('wpmm-admin', 'enqueued') ? 'wpmm-admin' : 'common';
        wp_add_inline_style($handle, $code);
    }
}
