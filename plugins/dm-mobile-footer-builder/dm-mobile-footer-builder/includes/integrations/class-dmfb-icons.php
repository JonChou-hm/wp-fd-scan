<?php
/**
 * Safe, Curated, Extensible Built-in SVG Icon System.
 *
 * Implements a secure local icon registry with zero external CDN dependencies,
 * zero runtime downloads, and strict whitelisting against arbitrary SVG injection.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes/integrations
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Icons {

    /**
     * Default fallback icon slug.
     */
    public const DEFAULT_ICON = 'home';

    /**
     * Retrieve the curated registry of built-in icons with metadata.
     *
     * @return array<string, array{label: string, category: string, paths: string}>
     */
    public static function get_registry(): array {
        static $registry = null;

        if (null !== $registry) {
            return $registry;
        }

        $registry = [
            // 1. Home
            'home' => [
                'label'    => __('Home', 'dm-mobile-footer-builder'),
                'category' => 'navigation',
                'paths'    => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
            ],

            // 2. Shop / Storefront
            'shop' => [
                'label'    => __('Shop', 'dm-mobile-footer-builder'),
                'category' => 'ecommerce',
                'paths'    => '<path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/><path d="M22 7a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2"/>',
            ],

            // 3. Categories / Grid
            'categories' => [
                'label'    => __('Categories', 'dm-mobile-footer-builder'),
                'category' => 'navigation',
                'paths'    => '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>',
            ],

            // 4. Search
            'search' => [
                'label'    => __('Search', 'dm-mobile-footer-builder'),
                'category' => 'navigation',
                'paths'    => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
            ],

            // 5. Cart / Bag
            'cart' => [
                'label'    => __('Cart', 'dm-mobile-footer-builder'),
                'category' => 'ecommerce',
                'paths'    => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
            ],

            // 6. Account / Profile
            'account' => [
                'label'    => __('Account', 'dm-mobile-footer-builder'),
                'category' => 'general',
                'paths'    => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            ],

            // 7. Menu / Hamburger
            'menu' => [
                'label'    => __('Menu', 'dm-mobile-footer-builder'),
                'category' => 'navigation',
                'paths'    => '<line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/>',
            ],

            // 8. Heart / Favorites / Wishlist
            'heart' => [
                'label'    => __('Favorites', 'dm-mobile-footer-builder'),
                'category' => 'ecommerce',
                'paths'    => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
            ],

            // 9. Orders / Package
            'orders' => [
                'label'    => __('Orders', 'dm-mobile-footer-builder'),
                'category' => 'ecommerce',
                'paths'    => '<path d="m16.5 9.4-9-5.19M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" x2="12" y1="22" y2="12"/>',
            ],

            // 10. Contact / Message
            'contact' => [
                'label'    => __('Contact', 'dm-mobile-footer-builder'),
                'category' => 'communication',
                'paths'    => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
            ],

            // 11. Phone
            'phone' => [
                'label'    => __('Phone', 'dm-mobile-footer-builder'),
                'category' => 'communication',
                'paths'    => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
            ],

            // 12. Custom URL / Link
            'link' => [
                'label'    => __('Custom Link', 'dm-mobile-footer-builder'),
                'category' => 'general',
                'paths'    => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
            ],

            // Extra utility icons (curated & safe)
            'whatsapp' => [
                'label'    => __('WhatsApp', 'dm-mobile-footer-builder'),
                'category' => 'communication',
                'paths'    => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
            ],
            'scroll_top' => [
                'label'    => __('Scroll to Top', 'dm-mobile-footer-builder'),
                'category' => 'navigation',
                'paths'    => '<polyline points="18 15 12 9 6 15"/>',
            ],
            'more' => [
                'label'    => __('More', 'dm-mobile-footer-builder'),
                'category' => 'navigation',
                'paths'    => '<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>',
            ],
            'tag' => [
                'label'    => __('Offers / Tag', 'dm-mobile-footer-builder'),
                'category' => 'ecommerce',
                'paths'    => '<path d="M12 2H2v10l9.29 9.29a2.41 2.41 0 0 0 3.42 0l6.58-6.58a2.41 2.41 0 0 0 0-3.42L12 2Z"/><circle cx="7" cy="7" r="1"/>',
            ],
            'login' => [
                'label'    => __('Sign In', 'dm-mobile-footer-builder'),
                'category' => 'general',
                'paths'    => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" x2="3" y1="12" y2="12"/>',
            ],
            'grid' => [
                'label'    => __('Grid View', 'dm-mobile-footer-builder'),
                'category' => 'content',
                'paths'    => '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>',
            ],
            'list' => [
                'label'    => __('List View', 'dm-mobile-footer-builder'),
                'category' => 'content',
                'paths'    => '<line x1="8" x2="21" y1="6" y2="6"/><line x1="8" x2="21" y1="12" y2="12"/><line x1="8" x2="21" y1="18" y2="18"/><line x1="3" x2="3.01" y1="6" y2="6"/><line x1="3" x2="3.01" y1="12" y2="12"/><line x1="3" x2="3.01" y1="18" y2="18"/>',
            ],
            'star' => [
                'label'    => __('Featured / Star', 'dm-mobile-footer-builder'),
                'category' => 'content',
                'paths'    => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
            ],
            'bookmark' => [
                'label'    => __('Bookmark', 'dm-mobile-footer-builder'),
                'category' => 'content',
                'paths'    => '<path d="m19 21-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>',
            ],
        ];

        // Safe filter hook for authorized plugins/themes to register approved SVG paths
        $filtered = apply_filters('designmatra_mobile_footer_builder_icon_registry', $registry);
        return is_array($filtered) ? $filtered : $registry;
    }

    /**
     * Check if an icon slug exists in the approved registry.
     *
     * @param string $slug
     * @return bool
     */
    public static function is_valid_icon(string $slug): bool {
        $registry = self::get_registry();
        return isset($registry[$slug]);
    }

    /**
     * Retrieve the list of all registered icon keys.
     *
     * @return array<string>
     */
    public static function get_allowed_slugs(): array {
        return array_keys(self::get_registry());
    }

    /**
     * Render the validated, accessible SVG markup.
     *
     * Uses strict whitelisting. If the requested slug is unknown or tampered with,
     * it falls back safely to 'home' to prevent SVG injection attacks.
     *
     * @param string               $icon_slug The slug of the icon.
     * @param array<string, mixed> $attrs     Optional SVG attributes (width, height, class).
     * @return string Sanitized inline SVG HTML string.
     */
    public static function render_svg(string $icon_slug, array $attrs = []): string {
        $registry = self::get_registry();

        // Normalize slug: if not in approved registry, fallback to DEFAULT_ICON
        if (! isset($registry[$icon_slug])) {
            // Check legacy aliases
            $aliases = [
                'user' => 'account',
                'bag'  => 'cart',
            ];
            $icon_slug = $aliases[$icon_slug] ?? self::DEFAULT_ICON;
        }

        $icon_data = $registry[$icon_slug] ?? $registry[self::DEFAULT_ICON];

        $width  = isset($attrs['width']) ? absint($attrs['width']) : 24;
        $height = isset($attrs['height']) ? absint($attrs['height']) : 24;

        $css_class = 'mfb-svg-icon mfb-icon-' . sanitize_html_class($icon_slug);
        if (! empty($attrs['class'])) {
            $css_class .= ' ' . sanitize_html_class($attrs['class']);
        }

        // Whitelist of permitted SVG elements and attributes for KSES sanitization
        $allowed_svg_elements = [
            'path'     => ['d' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true],
            'rect'     => ['width' => true, 'height' => true, 'x' => true, 'y' => true, 'rx' => true, 'ry' => true],
            'circle'   => ['cx' => true, 'cy' => true, 'r' => true],
            'line'     => ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true],
            'polyline' => ['points' => true],
            'polygon'  => ['points' => true],
        ];

        $safe_paths = wp_kses($icon_data['paths'], $allowed_svg_elements);

        // Return clean, strictly formatted SVG markup
        return sprintf(
            '<svg class="%s" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%s</svg>',
            esc_attr($css_class),
            $width,
            $height,
            $safe_paths
        );
    }

    /**
     * Backward-compatible alias for render_svg.
     *
     * @param string               $icon_slug
     * @param array<string, mixed> $attrs
     * @return string
     */
    public static function get_icon(string $icon_slug, array $attrs = []): string {
        return self::render_svg($icon_slug, $attrs);
    }
}
