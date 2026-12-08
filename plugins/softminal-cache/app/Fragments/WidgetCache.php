<?php

namespace SoftminalCache\App\Fragments;

use SoftminalCache\App\Core\Compat;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classic widgets kept in the fragment cache. A widget is rendered once and reused for every visitor who
 * would see the same thing: one copy for logged-out visitors, and (only when chosen) one per set of roles
 * for logged-in users who cannot edit posts.
 *
 * Widgets that look like they change per visitor are never kept: forms, carts, nonces, the user's own
 * name or email, and a list of core and shop widgets known to depend on the visitor or the address.
 * Widgets that mark the current page (menus, page and category lists) are kept per page.
 */
final class WidgetCache
{
    /**
     * Widget types never kept: search (shows what was searched), block widgets (blocks queue styles that
     * only exist while they render), meta (login and logout links), carts, recently viewed and shop filters.
     */
    const SKIP = [
        'search', 'block', 'meta',
        'woocommerce_widget_cart', 'woocommerce_recently_viewed_products', 'woocommerce_layered_nav',
        'woocommerce_layered_nav_filters', 'woocommerce_price_filter', 'woocommerce_rating_filter',
        'woocommerce_product_search', 'edd_cart_widget',
    ];

    /** Widget types that mark the current page, so they are kept per address. */
    const PER_PAGE = ['nav_menu', 'pages', 'categories', 'archives', 'calendar'];

    /** Markup that changes per visitor or per request. */
    const DYNAMIC = '/<form\b|nonce|mini-?cart|shopping[_-]cart|cart-contents|edd-cart|woocommerce-mini-cart/i';

    /** Markup that marks the page being viewed. */
    const CURRENT = '/current[-_](menu|page|cat)|aria-current/i';

    private int $lifetime;

    private bool $loggedIn;

    public function __construct(int $lifetime, bool $loggedIn)
    {
        $this->lifetime = $lifetime;
        $this->loggedIn = $loggedIn;
    }

    public function register(): void
    {
        // Late, so widget-visibility plugins that hide a widget (return false) have already had their say.
        add_filter('widget_display_callback', [$this, 'display'], 9999, 3);
    }

    /**
     * Print the widget from the fragment cache and tell core not to render it again.
     *
     * @param mixed $instance The widget's settings, or false when another filter hid it.
     * @param mixed $widget
     * @param mixed $args     The widget area's markup (before_widget, after_widget, ...).
     * @return mixed
     */
    public function display($instance, $widget, $args)
    {
        if (!is_array($instance) || !$widget instanceof \WP_Widget || !is_array($args) || !$this->cacheable($widget, $instance, $args)) {
            return $instance;
        }

        $perPage = in_array($widget->id_base, self::PER_PAGE, true);
        $key     = 'widget:' . $widget->id . ':' . md5((string) wp_json_encode([$instance, $args]));
        if ($perPage) {
            $path = self::requestPath();
            // Every made-up address or query string would get its own copy: only real pages without one do.
            if ($path === null || is_404()) {
                return $instance;
            }
            $key .= ':' . $path;
        }

        $area = self::areaArgs($args);
        $html = FragmentCache::remember(
            $key,
            static function () use ($widget, $area, $instance): void {
                $widget->widget($area, $instance);
            },
            ['ttl' => $this->lifetime, 'vary' => 'role'],
            static fn(string $html): bool => self::storable($html, $perPage)
        );

        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The widget's own output, as it printed it
        return false;
    }

    /**
     * Whether this widget may be kept for this visitor on this request.
     *
     * @param array<array-key, mixed> $instance
     * @param array<array-key, mixed> $args
     */
    public function cacheable(\WP_Widget $widget, array $instance, array $args): bool
    {
        $cacheable = !in_array($widget->id_base, self::SKIP, true)
            && !$widget->is_preview()
            && !is_admin()
            && !wp_doing_ajax()
            && !(defined('REST_REQUEST') && REST_REQUEST)
            && !is_search()
            && $this->audienceAllowed();

        /**
         * Keep a widget out of the widget cache (return false), or let one in that is left out by default.
         *
         * @param bool       $cacheable Whether this widget is kept for this visitor.
         * @param \WP_Widget $widget    The widget.
         * @param array      $instance  Its settings.
         * @param array      $args      The widget area's markup.
         */
        return (bool) apply_filters('softminal_cache_widget_cacheable', $cacheable, $widget, $instance, $args);
    }

    /**
     * Logged-out visitors always; logged-in ones only when chosen, never people who edit content, and
     * never on a site where access depends on membership or each person (MemberPress, LearnDash,
     * BuddyPress…): two members with the same role can be meant to see different widgets there.
     */
    private function audienceAllowed(): bool
    {
        if (!is_user_logged_in()) {
            return true;
        }

        return $this->loggedIn && !current_user_can('edit_posts') && Compat::personalContentPlugin() === null;
    }

    /** Output that is safe to show to the next visitor with the same roles. */
    public static function storable(string $html, bool $perPage): bool
    {
        if (preg_match(self::DYNAMIC, $html)) {
            return false;
        }
        // Marks the current page, but is shared between pages: the next page would get the wrong mark.
        if (!$perPage && preg_match(self::CURRENT, $html)) {
            return false;
        }
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            foreach ([$user->user_login, $user->user_nicename, $user->user_email, $user->display_name] as $own) {
                $own = (string) $own;
                if (strlen($own) >= 3 && stripos($html, $own) !== false) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * The widget area's markup with every part core always passes, plus whatever else came with it.
     *
     * @param array<array-key, mixed> $args
     * @return array{name: string, id: string, description: string, class: string, before_widget: string, after_widget: string, before_title: string, after_title: string, before_sidebar: string, after_sidebar: string, show_in_rest: bool, widget_id: string, widget_name: string}
     */
    private static function areaArgs(array $args): array
    {
        $text = static fn(string $part): string => isset($args[$part]) && is_scalar($args[$part]) ? (string) $args[$part] : '';

        return [
            'name'          => $text('name'),
            'id'            => $text('id'),
            'description'   => $text('description'),
            'class'         => $text('class'),
            'before_widget' => $text('before_widget'),
            'after_widget'  => $text('after_widget'),
            'before_title'  => $text('before_title'),
            'after_title'   => $text('after_title'),
            'before_sidebar' => $text('before_sidebar'),
            'after_sidebar' => $text('after_sidebar'),
            'show_in_rest'  => !empty($args['show_in_rest']),
            'widget_id'     => $text('widget_id'),
            'widget_name'   => $text('widget_name'),
        ] + $args;
    }

    /** The path being viewed, or null when the address has a query string. */
    public static function requestPath(): ?string
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only hashed into a cache key
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '/';
        if (strpos($uri, '?') !== false) {
            return null;
        }

        return $uri === '' ? '/' : $uri;
    }
}
