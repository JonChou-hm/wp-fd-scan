<?php

namespace SoftminalCache\App\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The plugin's admin screen: a menu page that mounts the React app (Tailwind CSS + shadcn/ui)
 * built from resources/admin into assets/admin (`npm run dev` / `npm run prod`).
 *
 * The app talks to this plugin's REST API as the logged-in user: the REST base
 * URL and a wp_rest nonce are handed to it in `window.softminalCacheAdmin`.
 * Its text uses __() from @wordpress/i18n, translated via wp_set_script_translations().
 *
 * While `npm run dev` runs, the Vite dev server writes its address to `.hot` in the plugin folder and
 * the app is loaded from there as ES modules with React Fast Refresh (changes show without a reload).
 * The file never ships: build.sh copies only the plugin's own folders and files.
 */
class AdminPage
{
    const SLUG       = 'softminal-cache';
    const HANDLE     = 'softminal-cache-admin';
    /** Right under Settings (80), above the menus of plugins that set no position. */
    const MENU_POSITION = 81;

    const CAPABILITY = 'manage_options';

    public function init(): void
    {
        add_action('admin_menu', [$this, 'registerMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_action('in_admin_header', [$this, 'hideOtherNotices'], 1000);
    }

    /**
     * Other plugins' notices don't belong on this screen; it shows its own
     * status. Only affects this page: notices still appear everywhere else.
     */
    public function hideOtherNotices(): void
    {
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'toplevel_page_' . self::SLUG) {
            return;
        }

        foreach (['admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices'] as $hook) {
            remove_all_actions($hook);
        }
    }

    public function registerMenu(): void
    {
        add_menu_page(
            __('Softminal Cache', 'softminal-cache'),
            __('Softminal Cache', 'softminal-cache'),
            self::CAPABILITY,
            self::SLUG,
            [$this, 'render'],
            $this->menuIcon(),
            self::MENU_POSITION
        );
    }

    /**
     * The "Motion S" logo as a single-colour SVG (docs/wporg-assets/out/glyph.svg,
     * cropped to the glyph), so WordPress tints it with the admin colour scheme.
     */
    private function menuIcon(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="4 12 231 231">'
            . '<path fill="black" transform="translate(60.096 45.856)" d="M41.12 51.23c0-8.1 12.13-17.98 28.83-17.98h66.18c-10.75-22.11-35.17-33.25-60.26-33.25-40.74 0-72.54 27.97-72.54 52.96 0 24.38 23.55 37.22 56.61 43.52 21.44 4.1 39.17 7.55 39.17 17.31 0 7.74-12.26 16.26-29.47 16.26h-69.63c11.94 20.86 38.4 33.28 64.51 33.28 39.65 0 70.66-24.32 70.66-51.33 0-25.79-24.42-36.83-52.58-42.37-22.85-4.61-41.47-8.61-41.47-18.4z"/>'
            . '<polygon fill="black" points="143.46,88.64 233.7,88.64 225.4,98.72 135.16,98.72"/>'
            . '<polygon fill="black" points="13.35,156.51 115.44,156.51 107.14,166.43 5.05,166.43"/>'
            . '</svg>';

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required for a WordPress SVG menu icon
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    public function render(): void
    {
        if (!is_readable(SOFTMINAL_CACHE_DIR . 'assets/admin/index.js') && $this->devServer() === null) {
            echo '<div class="wrap"><h1>' . esc_html(get_admin_page_title()) . '</h1>';
            echo '<div class="notice notice-warning inline"><p>'
                . esc_html__('The admin app has not been built yet. Run "npm install" and then "npm run prod" in the plugin folder.', 'softminal-cache')
                . '</p></div></div>';
            return;
        }

        // The app draws its own header and fills the content area (see admin.css).
        echo '<div id="' . esc_attr(self::HANDLE) . '"></div>';
    }

    public function enqueue(string $hook): void
    {
        // Only on this plugin's own screen.
        if ($hook !== 'toplevel_page_' . self::SLUG) {
            return;
        }

        $script = SOFTMINAL_CACHE_DIR . 'assets/admin/index.js';
        $dev    = $this->devServer();
        if ($dev === null && !is_readable($script)) {
            return;
        }

        // Vite bundles everything into index.js / index.css; the file time busts caches.
        // @wordpress/i18n is external in the bundle and comes from core's 'wp-i18n'.
        wp_enqueue_script(
            self::HANDLE,
            $dev === null ? SOFTMINAL_CACHE_URL . 'assets/admin/index.js' : $dev . '/resources/admin/main.jsx',
            ['wp-i18n'],
            $dev === null ? (string) filemtime($script) : null,
            true
        );
        if ($dev !== null) {
            $this->enqueueDevServer($dev);
        }

        // Language packs from translate.wordpress.org; languages/ covers locally built JSON files.
        wp_set_script_translations(self::HANDLE, 'softminal-cache', SOFTMINAL_CACHE_DIR . 'languages');

        wp_add_inline_script(
            self::HANDLE,
            'window.softminalCacheAdmin = ' . wp_json_encode([
                'restUrl' => esc_url_raw(rest_url(SOFTMINAL_CACHE_API_NAMESPACE . '/')),
                'nonce'   => wp_create_nonce('wp_rest'),
                'ajaxUrl' => esc_url_raw(admin_url('admin-ajax.php')),
                'version' => SOFTMINAL_CACHE_VERSION,
                'links'   => [
                    'docs'       => 'https://softminalcache.com/docs/',
                    'blog'       => 'https://softminalcache.com/blog/',
                    'support'    => 'https://support.softminal.com/',
                    'rate'       => 'https://wordpress.org/support/plugin/softminal-cache/reviews/#new-post',
                    'sponsor'    => 'https://buy.polar.sh/polar_cl_fFLQ2tAhmfgJh1rmIz9pKN8YhWk1LNAslvk6K2T8IdK',
                    'imagecraft' => 'https://wordpress.org/plugins/imagecraft-ai-alt-text-file-renamer-image-seo/',
                    'b2b'        => 'https://wordpress.org/plugins/softminal-b2b-wholesale-for-woocommerce/',
                ],
                // Product logos ship with the plugin: the admin screen loads nothing from other sites.
                'logos'   => [
                    'imagecraft' => SOFTMINAL_CACHE_URL . 'assets/images/imagecraft.webp',
                    'b2b'        => SOFTMINAL_CACHE_URL . 'assets/images/b2b-suite.webp',
                ],
                // Whether the WooCommerce rows of the Bloat card apply.
                'woocommerce' => class_exists('WooCommerce'),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';',
            'before'
        );

        // The dev server injects the styles from the script itself.
        $style = SOFTMINAL_CACHE_DIR . 'assets/admin/index.css';
        if ($dev === null && is_readable($style)) {
            wp_enqueue_style(self::HANDLE, SOFTMINAL_CACHE_URL . 'assets/admin/index.css', [], (string) filemtime($style));
        }
    }

    /** The Vite dev server's address from `.hot` (written by `npm run dev`), or null when it isn't running. */
    private function devServer(): ?string
    {
        $file = SOFTMINAL_CACHE_DIR . '.hot';
        if (!is_readable($file)) {
            return null;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file written by the dev server
        $url = trim((string) file_get_contents($file));

        $site = (string) wp_parse_url(home_url(), PHP_URL_HOST);

        return self::devServerAllowed($url, wp_get_environment_type(), defined('SCRIPT_DEBUG') && SCRIPT_DEBUG, $site) ? $url : null;
    }

    /**
     * Whether a `.hot` address may be loaded into wp-admin. A stray `.hot` on a live site (left in an
     * upload, or written by someone with file access) must never make every admin load scripts from
     * another host, so both have to hold:
     *
     * - the dev server is on this computer: localhost, 127.0.0.1, [::1], or a name ending in .test,
     *   .localhost or .local;
     * - the site is a development copy: wp_get_environment_type() is local or development, SCRIPT_DEBUG
     *   is on, or the site's own address is such a local name (Herd and Valet sites report "production"
     *   by default).
     */
    public static function devServerAllowed(string $url, string $environment, bool $scriptDebug, string $siteHost): bool
    {
        if (!preg_match('~^https?://(\[::1\]|[a-z0-9.-]+)(:\d+)?$~i', $url, $match)) {
            return false;
        }
        if (!self::localHost($match[1])) {
            return false;
        }

        return in_array($environment, ['local', 'development'], true) || $scriptDebug || self::localHost($siteHost);
    }

    /** A host name that only resolves on this computer. */
    private static function localHost(string $host): bool
    {
        $host = strtolower(rtrim($host, '.'));
        if (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
            return true;
        }

        return (bool) preg_match('~^[a-z0-9-]+(\.[a-z0-9-]+)*\.(test|localhost|local)$~', $host);
    }

    /**
     * Dev server only: the app is an ES module, Vite's client keeps a socket open for updates, and
     * React Fast Refresh needs its preamble before the app's first module runs.
     */
    private function enqueueDevServer(string $dev): void
    {
        add_filter('script_loader_tag', static function (string $tag, string $handle): string {
            if ($handle !== self::HANDLE) {
                return $tag;
            }
            // Only the app's own tag (id "…-js"); the inline config and translations stay classic scripts.
            $id = ' id="' . self::HANDLE . '-js"';

            return str_replace([' type="text/javascript"' . $id, $id], ' type="module"' . $id, $tag);
        }, 10, 2);

        add_action('admin_head', static function () use ($dev): void {
            wp_print_inline_script_tag(
                'import RefreshRuntime from "' . esc_url_raw($dev . '/@react-refresh') . '";'
                . 'RefreshRuntime.injectIntoGlobalHook(window);'
                . 'window.$RefreshReg$ = () => {};'
                . 'window.$RefreshSig$ = () => (type) => type;'
                . 'window.__vite_plugin_react_preamble_installed__ = true;',
                ['type' => 'module']
            );
            wp_print_script_tag(['type' => 'module', 'src' => esc_url_raw($dev . '/@vite/client')]);
        });
    }
}
