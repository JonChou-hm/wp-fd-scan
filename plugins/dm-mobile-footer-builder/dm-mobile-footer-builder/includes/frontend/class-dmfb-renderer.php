<?php
/**
 * Frontend HTML Renderer for Mobile Footer Builder.
 *
 * Generates semantic, accessible, mobile-first navigation markup
 * with strict attribute escaping and active state detection.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes/frontend
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Renderer {

    /**
     * Render the complete mobile footer component.
     *
     * @return void
     */
    public static function render(): void {
        $settings   = DesignMatra_Mobile_Footer_Builder_Settings::get_all();
        $general    = $settings['general'];
        $appearance = $settings['appearance'];
        $items      = DesignMatra_Mobile_Footer_Builder_Settings::get_navigation_items(true); // Enabled items only

        if (empty($items)) {
            return;
        }

        // Suppress on WooCommerce Checkout / Cart pages if configured
        if (class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::should_hide_on_store_page($settings)) {
            return;
        }

        $position   = ! empty($general['position']) && $general['position'] === 'top' ? 'top' : 'bottom';
        $shadow     = sanitize_html_class($appearance['shadow'] ?? 'subtle');
        $style_mode = sanitize_html_class($appearance['style'] ?? 'solid');
        $width_mode = sanitize_html_class($appearance['width_mode'] ?? 'full');

        // Allow third-party themes/plugins to inspect or modify items prior to rendering
        $items = apply_filters('designmatra_mobile_footer_builder_nav_items_before_render', $items, $settings);

        do_action('designmatra_mobile_footer_builder_before_footer_render', $settings);

        // 1. Content Spacing Strategy: Render a dedicated spacer to prevent obscuring page content
        self::render_spacer($position);

        // 2. Fixed Mobile Navigation Bar
        printf(
            '<div id="mfb-mobile-footer-wrapper" class="mfb-footer-wrapper mfb-pos-%s mfb-shadow-%s mfb-style-%s mfb-width-%s" role="region" aria-label="%s">',
            esc_attr($position),
            esc_attr($shadow),
            esc_attr($style_mode),
            esc_attr($width_mode),
            esc_attr__('Mobile Navigation Bar', 'dm-mobile-footer-builder')
        );

        printf(
            '<nav class="mfb-footer-nav" aria-label="%s">',
            esc_attr__('Mobile Footer Navigation', 'dm-mobile-footer-builder')
        );

        echo '<ul class="mfb-footer-list">';

        foreach ($items as $index => $item) {
            self::render_item($item, $index, $appearance);
        }

        echo '</ul>';
        echo '</nav>';
        echo '</div>';

        // 3. Render Interactive Action Panels (Drawers & Modals) if configured in enabled items
        $active_actions = array_map(static function ($it) {
            return $it['link_type'] ?? '';
        }, $items);

        if (in_array('categories', $active_actions, true) || in_array('wc_categories', $active_actions, true)) {
            self::render_categories_drawer();
        }

        if (in_array('menu', $active_actions, true)) {
            self::render_menu_drawer($settings);
        }

        if (in_array('search', $active_actions, true)) {
            self::render_search_modal();
        }

        do_action('designmatra_mobile_footer_builder_after_footer_render', $settings);
    }

    /**
     * Render an individual navigation item.
     *
     * @param array<string, mixed> $item
     * @param int                  $index
     * @param array<string, mixed> $appearance
     * @return void
     */
    protected static function render_item(array $item, int $index, array $appearance): void {
        $url       = self::resolve_url($item);
        $label     = ! empty($item['label']) ? trim($item['label']) : '';
        $icon_slug = ! empty($item['icon']) ? sanitize_key($item['icon']) : 'home';
        $target    = (! empty($item['target']) && $item['target'] === '_blank') ? '_blank' : '_self';
        $is_active = self::is_active_item($item, $url);

        // Build item classes
        $item_classes = ['mfb-nav-item', 'mfb-item-' . sanitize_html_class($icon_slug)];
        if ($is_active) {
            $item_classes[] = 'mfb-is-active';
        }

        // Accessibility attributes for anchor
        $rel_attrs = [];
        if ($target === '_blank') {
            $rel_attrs[] = 'noopener';
            $rel_attrs[] = 'noreferrer';
        }

        // Icon SVG dimensions from settings
        $icon_size = isset($appearance['icon_size']) ? absint($appearance['icon_size']) : 22;
        $icon_html = DesignMatra_Mobile_Footer_Builder_Icons::get_icon($icon_slug, [
            'width'  => $icon_size,
            'height' => $icon_size,
            'class'  => 'mfb-icon-svg',
        ]);

        echo '<li class="' . esc_attr(implode(' ', $item_classes)) . '">';

        // Action hook before item anchor
        do_action('designmatra_mobile_footer_builder_before_nav_item', $item, $index);

        // Action attributes (e.g. data-mfb-action="search" or "menu")
        $action_attrs = class_exists('DesignMatra_Mobile_Footer_Builder_Actions') ? DesignMatra_Mobile_Footer_Builder_Actions::get_action_attributes($item['link_type'] ?? 'custom_url') : [];
        $extra_attrs_html = '';
        foreach ($action_attrs as $attr_key => $attr_val) {
            $extra_attrs_html .= ' ' . sanitize_key($attr_key) . '="' . esc_attr($attr_val) . '"';
        }

        printf(
            '<a href="%s" class="mfb-nav-link" target="%s"%s%s%s>',
            esc_url($url),
            esc_attr($target),
            ! empty($rel_attrs) ? ' rel="' . esc_attr(implode(' ', $rel_attrs)) . '"' : '',
            $is_active ? ' aria-current="page"' : '',
            $extra_attrs_html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        );

        // Icon container (decorative to assistive tech)
        echo '<span class="mfb-icon-wrap" aria-hidden="true">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG is generated exclusively by DesignMatra_Mobile_Footer_Builder_Icons::render_svg() from curated static registry with strict whitelisting.
        echo $icon_html;

        // Notification badge if enabled
        if (! empty($item['badge_enabled'])) {
            $badge_type = $item['badge_type'] ?? 'none';
            if ($badge_type === 'wc_cart_count' && class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce')) {
                $settings = DesignMatra_Mobile_Footer_Builder_Settings::get_all();
                echo DesignMatra_Mobile_Footer_Builder_WooCommerce::render_cart_badge_html($settings); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } elseif (! empty($item['custom_badge_value'])) {
                $badge_text = DesignMatra_Mobile_Footer_Builder_Sanitizer::truncate_text(trim((string) $item['custom_badge_value']), 10);
                printf(
                    '<span class="mfb-badge"><span class="mfb-badge-text">%s</span></span>',
                    esc_html($badge_text)
                );
            }
        }
        echo '</span>';

        // Accessible text label
        if (! empty($label)) {
            printf('<span class="mfb-label">%s</span>', esc_html($label));
        } else {
            // Accessible fallback for screen readers if label is visually empty
            $fallback_label = DesignMatra_Mobile_Footer_Builder_Icons::is_valid_icon($icon_slug)
                ? DesignMatra_Mobile_Footer_Builder_Icons::get_registry()[$icon_slug]['label']
                : ucfirst(str_replace(['_', '-'], ' ', $icon_slug));
            printf(
                '<span class="screen-reader-text">%s</span>',
                esc_html($fallback_label)
            );
        }

        // Tactile active indicator dot for non-color reliant state (WCAG 2.1 Success Criterion 1.4.1)
        if ($is_active) {
            echo '<span class="mfb-active-indicator" aria-hidden="true"></span>';
        }

        echo '</a>';

        // Action hook after item anchor
        do_action('designmatra_mobile_footer_builder_after_nav_item', $item, $index);

        echo '</li>';
    }

    /**
     * Resolve the target destination URL based on the item link type.
     *
     * @param array<string, mixed> $item
     * @return string
     */
    protected static function resolve_url(array $item): string {
        $type = $item['link_type'] ?? 'custom_url';
        $custom_url = $item['url'] ?? '';

        if (class_exists('DesignMatra_Mobile_Footer_Builder_Actions')) {
            return DesignMatra_Mobile_Footer_Builder_Actions::resolve_url($type, $custom_url);
        }

        switch ($type) {
            case 'home':
                return home_url('/');
            case 'search':
                return home_url('/?s=');
            case 'scroll_top':
                return '#top';
            case 'custom_url':
            default:
                return ! empty($custom_url) ? $custom_url : home_url('/');
        }
    }

    /**
     * Determine if a navigation link matches the current browser request.
     *
     * @param string $url Target link URL.
     * @return bool True if active page, false otherwise.
     */
    protected static function is_current_url(string $url): bool {
        if (empty($url) || $url === '#' || str_starts_with($url, '#')) {
            return false;
        }

        // Special case: Homepage detection across permalink structures
        if ((is_front_page() || is_home()) && (untrailingslashit($url) === untrailingslashit(home_url()))) {
            return true;
        }

        $current_raw  = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        $current_path = (string) wp_parse_url($current_raw, PHP_URL_PATH);
        $target_path  = (string) wp_parse_url($url, PHP_URL_PATH);

        if ($current_path !== '' && $target_path !== '') {
            if (untrailingslashit($target_path) === untrailingslashit($current_path)) {
                return true;
            }
        }

        // Full URL comparison
        $current_url = home_url(add_query_arg([], $GLOBALS['wp']->request ?? ''));
        return untrailingslashit($url) === untrailingslashit($current_url);
    }

    /**
     * Smart active state detection respecting WordPress & WooCommerce conditional APIs.
     *
     * @param array<string, mixed> $item Navigation item configuration.
     * @param string               $url  Resolved link URL.
     * @return bool True if active, false otherwise.
     */
    protected static function is_active_item(array $item, string $url): bool {
        $link_type = $item['link_type'] ?? 'custom_url';

        // 1. Home
        if ($link_type === 'home') {
            return is_front_page() || is_home();
        }

        // 2. Shop (WooCommerce)
        if (($link_type === 'shop' || $link_type === 'wc_shop') && class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
            return function_exists('is_shop') && (is_shop() || (function_exists('is_product_taxonomy') && is_product_taxonomy() && ! is_product_category()));
        }

        // 3. Categories (WooCommerce)
        if (($link_type === 'categories' || $link_type === 'wc_categories') && class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
            return function_exists('is_product_category') && is_product_category();
        }

        // 4. Cart (WooCommerce)
        if (($link_type === 'cart' || $link_type === 'wc_cart') && class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
            return function_exists('is_cart') && is_cart();
        }

        // 5. Checkout (WooCommerce)
        if (($link_type === 'checkout' || $link_type === 'wc_checkout') && class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
            return function_exists('is_checkout') && is_checkout();
        }

        // 6. My Account (WooCommerce)
        if (($link_type === 'account' || $link_type === 'wc_account') && class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
            return function_exists('is_account_page') && is_account_page();
        }

        // 7. Search
        if ($link_type === 'search') {
            return is_search();
        }

        // 8. Custom URL & Fallback
        return self::is_current_url($url);
    }

    /**
     * Render the mobile WooCommerce product categories drawer panel.
     *

     * @return void
     */
    protected static function render_categories_drawer(): void {
        ?>
        <div id="mfb-categories-panel" class="mfb-drawer-overlay" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="mfb-categories-title" tabindex="-1">
            <div class="mfb-drawer-backdrop" data-mfb-close="categories"></div>
            <div class="mfb-drawer-container mfb-drawer-bottom" role="document">
                <div class="mfb-drawer-header">
                    <h2 id="mfb-categories-title" class="mfb-drawer-title"><?php esc_html_e('Product Categories', 'dm-mobile-footer-builder'); ?></h2>
                    <button type="button" class="mfb-drawer-close" data-mfb-close="categories" aria-label="<?php esc_attr_e('Close categories', 'dm-mobile-footer-builder'); ?>">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="mfb-drawer-body">
                    <?php
                    $is_wc = class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active();
                    if ($is_wc && taxonomy_exists('product_cat')) :
                        $shop_url = DesignMatra_Mobile_Footer_Builder_WooCommerce::resolve_url('wc_shop');
                        $all_cats = get_terms([
                            'taxonomy'   => 'product_cat',
                            'hide_empty' => false,
                            'orderby'    => 'name',
                            'order'      => 'ASC',
                        ]);

                        $parents  = [];
                        $children = [];
                        if (! empty($all_cats) && ! is_wp_error($all_cats)) {
                            foreach ($all_cats as $cat) {
                                if ((int) $cat->parent === 0) {
                                    $parents[] = $cat;
                                } else {
                                    $children[(int) $cat->parent][] = $cat;
                                }
                            }
                        }
                    ?>
                        <ul class="mfb-categories-list">
                            <li class="mfb-cat-item mfb-cat-all">
                                <a href="<?php echo esc_url($shop_url); ?>" class="mfb-cat-link">
                                    <span class="mfb-cat-icon" aria-hidden="true">🛍️</span>
                                    <span class="mfb-cat-name"><?php esc_html_e('All Products', 'dm-mobile-footer-builder'); ?></span>
                                </a>
                            </li>
                            <?php if (! empty($parents)) : ?>
                                <?php foreach ($parents as $parent) :
                                    $has_children = ! empty($children[$parent->term_id]);
                                    $parent_link  = get_term_link($parent);
                                    $is_current   = is_product_category($parent->term_id);
                                ?>
                                    <li class="mfb-cat-item<?php echo $has_children ? ' has-children' : ''; ?><?php echo $is_current ? ' mfb-is-active' : ''; ?>">
                                        <div class="mfb-cat-row">
                                            <a href="<?php echo esc_url(! is_wp_error($parent_link) ? $parent_link : '#'); ?>" class="mfb-cat-link"<?php echo $is_current ? ' aria-current="page"' : ''; ?>>
                                                <span class="mfb-cat-name"><?php echo esc_html($parent->name); ?></span>
                                                <?php if ($parent->count > 0) : ?>
                                                    <span class="mfb-cat-badge"><?php echo (int) $parent->count; ?></span>
                                                <?php endif; ?>
                                            </a>
                                            <?php if ($has_children) :
                                                /* translators: %s: Category name */
                                                $subcat_toggle_label = sprintf(__('Toggle %s subcategories', 'dm-mobile-footer-builder'), $parent->name);
                                            ?>
                                                <button type="button" class="mfb-subcat-toggle" aria-expanded="false" aria-label="<?php echo esc_attr($subcat_toggle_label); ?>">
                                                    <span class="mfb-toggle-arrow" aria-hidden="true">▾</span>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($has_children) : ?>
                                            <ul class="mfb-subcat-list" hidden>
                                                <?php foreach ($children[$parent->term_id] as $child) :
                                                    $child_link = get_term_link($child);
                                                    $is_child_current = is_product_category($child->term_id);
                                                ?>
                                                    <li class="mfb-subcat-item<?php echo $is_child_current ? ' mfb-is-active' : ''; ?>">
                                                        <a href="<?php echo esc_url(! is_wp_error($child_link) ? $child_link : '#'); ?>" class="mfb-subcat-link"<?php echo $is_child_current ? ' aria-current="page"' : ''; ?>>
                                                            <span class="mfb-subcat-name"><?php echo esc_html($child->name); ?></span>
                                                            <?php if ($child->count > 0) : ?>
                                                                <span class="mfb-cat-badge"><?php echo (int) $child->count; ?></span>
                                                            <?php endif; ?>
                                                        </a>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <li class="mfb-cat-empty"><?php esc_html_e('No product categories found.', 'dm-mobile-footer-builder'); ?></li>
                            <?php endif; ?>
                        </ul>
                    <?php else : ?>
                        <div class="mfb-drawer-notice">
                            <p><?php esc_html_e('WooCommerce is required to display live product categories.', 'dm-mobile-footer-builder'); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render the mobile WordPress navigation menu drawer panel.
     *

     * @return void
     */
    protected static function render_menu_drawer(array $settings): void {
        $general    = $settings['general'] ?? [];
        $drawer_pos = (! empty($general['drawer_position']) && $general['drawer_position'] === 'right') ? 'right' : 'left';
        $menu_id    = absint($general['drawer_menu_id'] ?? 0);

        $target_menu = null;
        if ($menu_id > 0) {
            $target_menu = wp_get_nav_menu_object($menu_id);
        }

        if (! $target_menu) {
            $locations = get_nav_menu_locations();
            foreach (['mobile', 'primary', 'main', 'header', 'top'] as $loc) {
                if (! empty($locations[$loc])) {
                    $target_menu = wp_get_nav_menu_object($locations[$loc]);
                    if ($target_menu) {
                        break;
                    }
                }
            }
        }

        if (! $target_menu) {
            $menus = wp_get_nav_menus();
            if (! empty($menus) && ! is_wp_error($menus)) {
                $target_menu = $menus[0];
            }
        }

        $menu_items = [];
        if ($target_menu && ! is_wp_error($target_menu)) {
            $raw_items = wp_get_nav_menu_items($target_menu->term_id);
            if (is_array($raw_items)) {
                $menu_items = $raw_items;
            }
        }

        $menu_tree = [];
        $sub_items = [];
        foreach ($menu_items as $m_item) {
            $parent_id = (int) $m_item->menu_item_parent;
            if ($parent_id === 0) {
                $menu_tree[] = $m_item;
            } else {
                $sub_items[$parent_id][] = $m_item;
            }
        }
        ?>
        <div id="mfb-menu-panel" class="mfb-drawer-overlay" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="mfb-menu-title" tabindex="-1">
            <div class="mfb-drawer-backdrop" data-mfb-close="menu"></div>
            <div class="mfb-drawer-container mfb-drawer-side mfb-drawer-side-<?php echo esc_attr($drawer_pos); ?>" role="document">
                <div class="mfb-drawer-header">
                    <h2 id="mfb-menu-title" class="mfb-drawer-title">
                        <?php echo $target_menu ? esc_html($target_menu->name) : esc_html__('Menu', 'dm-mobile-footer-builder'); ?>
                    </h2>
                    <button type="button" class="mfb-drawer-close" data-mfb-close="menu" aria-label="<?php esc_attr_e('Close menu', 'dm-mobile-footer-builder'); ?>">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="mfb-drawer-body">
                    <?php if (! empty($menu_tree)) : ?>
                        <ul class="mfb-menu-nav-list">
                            <?php foreach ($menu_tree as $top_item) :
                                $has_subs       = ! empty($sub_items[$top_item->ID]);
                                $is_item_active = self::is_current_url($top_item->url);
                            ?>
                                <li class="mfb-menu-item<?php echo $has_subs ? ' has-children' : ''; ?><?php echo $is_item_active ? ' mfb-is-active' : ''; ?>">
                                    <div class="mfb-menu-row">
                                        <a href="<?php echo esc_url($top_item->url); ?>" class="mfb-menu-link" target="<?php echo esc_attr($top_item->target ?: '_self'); ?>"<?php echo $is_item_active ? ' aria-current="page"' : ''; ?>>
                                            <span><?php echo esc_html($top_item->title); ?></span>
                                        </a>
                                        <?php if ($has_subs) :
                                            /* translators: %s: Menu item title */
                                            $submenu_toggle_label = sprintf(__('Toggle %s submenu', 'dm-mobile-footer-builder'), $top_item->title);
                                        ?>
                                            <button type="button" class="mfb-submenu-toggle" aria-expanded="false" aria-label="<?php echo esc_attr($submenu_toggle_label); ?>">
                                                <span class="mfb-toggle-arrow" aria-hidden="true">▾</span>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($has_subs) : ?>
                                        <ul class="mfb-submenu-list" hidden>
                                            <?php foreach ($sub_items[$top_item->ID] as $child_item) :
                                                $is_child_active = self::is_current_url($child_item->url);
                                            ?>
                                                <li class="mfb-submenu-item<?php echo $is_child_active ? ' mfb-is-active' : ''; ?>">
                                                    <a href="<?php echo esc_url($child_item->url); ?>" class="mfb-submenu-link" target="<?php echo esc_attr($child_item->target ?: '_self'); ?>"<?php echo $is_child_active ? ' aria-current="page"' : ''; ?>>
                                                        <span><?php echo esc_html($child_item->title); ?></span>
                                                    </a>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else : ?>
                        <div class="mfb-drawer-notice">
                            <p><?php esc_html_e('No menu configured. Please select or assign a menu in Appearance > Menus.', 'dm-mobile-footer-builder'); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render the mobile search interface dialog modal.
     *

     * @return void
     */
    protected static function render_search_modal(): void {
        $is_wc = class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active();
        $placeholder = $is_wc
            ? __('Search products...', 'dm-mobile-footer-builder')
            : __('Search website...', 'dm-mobile-footer-builder');
        ?>
        <div id="mfb-search-panel" class="mfb-drawer-overlay mfb-search-overlay" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="mfb-search-title" tabindex="-1">
            <div class="mfb-drawer-backdrop" data-mfb-close="search"></div>
            <div class="mfb-search-dialog" role="document">
                <div class="mfb-search-dialog-header">
                    <h2 id="mfb-search-title" class="mfb-search-title"><?php esc_html_e('Search', 'dm-mobile-footer-builder'); ?></h2>
                    <button type="button" class="mfb-drawer-close" data-mfb-close="search" aria-label="<?php esc_attr_e('Close search', 'dm-mobile-footer-builder'); ?>">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="mfb-search-dialog-body">
                    <form role="search" method="get" class="mfb-search-form" action="<?php echo esc_url(home_url('/')); ?>">
                        <div class="mfb-search-input-wrap">
                            <span class="mfb-search-input-icon" aria-hidden="true">
                                <?php echo DesignMatra_Mobile_Footer_Builder_Icons::render_svg('search', ['width' => 18, 'height' => 18]); // phpcs:ignore ?>
                            </span>
                            <input type="search" class="mfb-search-field" placeholder="<?php echo esc_attr($placeholder); ?>" value="<?php echo esc_attr(get_search_query()); ?>" name="s" required autocomplete="off" />
                            <?php if ($is_wc) : ?>
                                <input type="hidden" name="post_type" value="product" />
                            <?php endif; ?>
                            <button type="submit" class="mfb-search-submit" aria-label="<?php esc_attr_e('Submit search query', 'dm-mobile-footer-builder'); ?>">
                                <?php esc_html_e('Search', 'dm-mobile-footer-builder'); ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render an invisible content spacer element before </body> to ensure page
     * content, footers, and copyright notices are never obscured by the fixed bar.
     *
     * @param string $position 'bottom' or 'top'
     * @return void
     */
    protected static function render_spacer(string $position): void {
        if ($position === 'top') {
            return; // Top bars are compensated differently if desired
        }

        echo '<div id="mfb-footer-spacer" class="mfb-footer-spacer" aria-hidden="true"></div>';
    }
}
