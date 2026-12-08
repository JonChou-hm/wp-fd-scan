<?php

namespace SoftminalCache\App\Bloat;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The bloat switches added in 1.1.3 (G14), each off until turned on: block styles on pages without blocks,
 * RSS feeds, Google Fonts, the core REST API for logged-out visitors, WooCommerce cart fragments and
 * WooCommerce files outside the shop, and the block editor's autosave interval.
 *
 * Every switch that removes a file keeps it wherever it is likely needed: block themes keep the block styles,
 * shop pages and pages that show products keep WooCommerce's files, logged-in users keep the REST API.
 */
final class Extras
{
    /** WooCommerce's own front-end files; its block styles (wc-blocks-*) and order attribution are left alone. */
    const WOO_STYLES  = ['woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-inline'];
    const WOO_SCRIPTS = ['woocommerce', 'wc-add-to-cart', 'wc-add-to-cart-variation', 'wc-single-product', 'wc-cart', 'wc-checkout', 'wc-cart-fragments'];

    /** Text in a post's content that means it shows products (shortcodes and blocks). */
    const WOO_CONTENT = ['[product', '[add_to_cart', '[woocommerce', 'wp:woocommerce/'];

    /** @var array<string, mixed> */
    private array $options;

    /** @param array<string, mixed> $options The Bloat module's cleaned settings. */
    public function __construct(array $options)
    {
        $this->options = $options;
    }

    public function boot(): void
    {
        if (!empty($this->options['block_css'])) {
            add_action('wp_enqueue_scripts', [$this, 'dropBlockCss'], 100);
        }
        if (!empty($this->options['feeds'])) {
            remove_action('wp_head', 'feed_links', 2);
            remove_action('wp_head', 'feed_links_extra', 3);
            add_action('template_redirect', [$this, 'redirectFeed'], 1);
        }
        if (!empty($this->options['google_fonts'])) {
            add_filter('style_loader_tag', [$this, 'dropGoogleFonts'], 10, 4);
            add_filter('wp_resource_hints', [$this, 'dropGoogleHints'], 10, 2);
        }
        if (!empty($this->options['rest_anonymous'])) {
            add_filter('rest_pre_dispatch', [$this, 'guardRest'], 10, 3);
        }
        if (!empty($this->options['cart_fragments'])) {
            add_action('wp_enqueue_scripts', [$this, 'dropCartFragments'], 100);
        }
        if (!empty($this->options['woo_assets'])) {
            add_action('wp_enqueue_scripts', [$this, 'dropWooAssets'], 100);
        }
        if (!empty($this->options['autosave'])) {
            add_filter('block_editor_settings_all', [$this, 'autosaveInterval']);
        }
    }

    /**
     * Block styles are only dropped on a single page or post whose content has no blocks (one made with the
     * classic editor or a page builder). Block themes, archives and pages with blocks keep them.
     */
    public function dropBlockCss(): void
    {
        if ((function_exists('wp_is_block_theme') && wp_is_block_theme()) || !is_singular()) {
            return;
        }
        $post = get_post();
        if (!$post instanceof \WP_Post || has_blocks($post)) {
            return;
        }
        wp_dequeue_style('wp-block-library');
        wp_dequeue_style('wp-block-library-theme');
    }

    /** A feed address sends visitors (and feed readers) to the homepage. */
    public function redirectFeed(): void
    {
        if (!is_feed()) {
            return;
        }
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }

    /**
     * @param mixed $tag
     * @param mixed $handle
     * @param mixed $href
     * @param mixed $media
     * @return mixed
     */
    public function dropGoogleFonts($tag, $handle = '', $href = '', $media = '')
    {
        unset($handle, $media);
        if (is_string($href) && self::isGoogleFonts($href)) {
            return '';
        }

        return $tag;
    }

    /**
     * @param mixed $urls
     * @param mixed $relation
     * @return mixed
     */
    public function dropGoogleHints($urls, $relation = '')
    {
        unset($relation);
        if (!is_array($urls)) {
            return $urls;
        }

        return array_values(array_filter($urls, static function ($hint): bool {
            $href = is_array($hint) ? (string) ($hint['href'] ?? '') : (string) $hint;

            return !self::isGoogleFonts($href);
        }));
    }

    public static function isGoogleFonts(string $url): bool
    {
        $host = strtolower((string) wp_parse_url(strpos($url, '//') === 0 ? 'https:' . $url : $url, PHP_URL_HOST));

        return in_array($host, ['fonts.googleapis.com', 'fonts.gstatic.com'], true);
    }

    /**
     * WordPress's own content routes (/wp/v2/…) answer logged-in users only. Other plugins' routes (forms,
     * WooCommerce's store, oEmbed) keep working for everyone.
     *
     * @param mixed $result
     * @param mixed $server
     * @param mixed $request
     * @return mixed
     */
    public function guardRest($result, $server = null, $request = null)
    {
        unset($server);
        if ($result !== null || !$request instanceof \WP_REST_Request || is_user_logged_in()) {
            return $result;
        }
        $route = strtolower((string) $request->get_route());
        if ($route !== '/wp/v2' && strpos($route, '/wp/v2/') !== 0) {
            return $result;
        }

        return new \WP_Error('rest_login_required', __('Please log in to use this part of the REST API.', 'softminal-cache'), ['status' => 401]);
    }

    public function dropCartFragments(): void
    {
        if (!self::wooActive() || self::needsWoo()) {
            return;
        }
        wp_dequeue_script('wc-cart-fragments');
    }

    public function dropWooAssets(): void
    {
        if (!self::wooActive() || self::needsWoo()) {
            return;
        }
        foreach (self::WOO_STYLES as $handle) {
            wp_dequeue_style($handle);
        }
        foreach (self::WOO_SCRIPTS as $handle) {
            wp_dequeue_script($handle);
        }
    }

    /**
     * @param mixed $settings
     * @return mixed
     */
    public function autosaveInterval($settings)
    {
        if (is_array($settings)) {
            $settings['autosaveInterval'] = (int) $this->options['autosave'];
        }

        return $settings;
    }

    private static function wooActive(): bool
    {
        return function_exists('is_woocommerce');
    }

    /** Shop, product, cart, checkout and account pages, and any page or post whose content shows products. */
    public static function needsWoo(): bool
    {
        foreach (['is_woocommerce', 'is_cart', 'is_checkout', 'is_account_page'] as $check) {
            if (function_exists($check) && $check()) {
                return true;
            }
        }
        if (!is_singular()) {
            return false;
        }
        $post = get_post();
        if (!$post instanceof \WP_Post) {
            return false;
        }
        foreach (self::WOO_CONTENT as $marker) {
            if (strpos($post->post_content, $marker) !== false) {
                return true;
            }
        }

        return false;
    }
}
