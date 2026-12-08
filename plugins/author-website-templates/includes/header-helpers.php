<?php
// Prevent direct access
if (!defined('ABSPATH'))
    exit;

/**
 * Get Site Identity (Logo or Site Title)
 * 
 * Returns the custom logo if set, otherwise returns the site title
 * with styling matching the child-author template.
 * 
 * @return string HTML markup for logo or site title
 */
if (!function_exists('rswpthemes_awt_get_site_identity')) {
    function rswpthemes_awt_get_site_identity($location = 'header')
    {
        // Check if custom logo exists
        if (has_custom_logo()) {
            // Return the custom logo
            return get_custom_logo();
        } else {
            // Return site title with proper styling
            $site_name = get_bloginfo('name');
            if ($location === 'footer') {
                return $site_name;
            }
            return '<h1 class="awt-header__title">' . esc_html($site_name) . '</h1>';
        }
    }
}

if (!function_exists('rswpthemes_awt_get_menu_tree')) {
    function rswpthemes_awt_get_menu_tree($menu_id)
    {
        if (empty($menu_id)) {
            return [];
        }
        $menu_items = wp_get_nav_menu_items($menu_id);
        if (!$menu_items) {
            return [];
        }

        $items_by_id = [];
        foreach ($menu_items as $item) {
            $item->children = [];
            $items_by_id[$item->ID] = $item;
        }

        $menu_tree = [];
        foreach ($items_by_id as $id => $item) {
            if (!empty($item->menu_item_parent) && isset($items_by_id[$item->menu_item_parent])) {
                $items_by_id[$item->menu_item_parent]->children[] = $item;
            } else {
                $menu_tree[] = $item;
            }
        }

        return $menu_tree;
    }
}

/**
 * Render Desktop Menu (Multi-level recursive up to Level 4)
 * 
 * @param array $items Menu items tree
 * @param array|int $args Style configuration array or depth
 * @param int $depth Current recursion depth (1-indexed)
 * @return string HTML output
 */
if (!function_exists('rswpthemes_awt_render_desktop_menu')) {
    function rswpthemes_awt_render_desktop_menu($items, $args = [], $depth = 1)
    {
        if (empty($items)) {
            return '';
        }

        // Handle legacy signature where 2nd argument was depth integer
        if (is_numeric($args)) {
            $depth = (int) $args;
            $args = [];
        }

        $defaults = [
            'ul_class'           => 'awt-header__menu-list',
            'item_class'         => 'awt-header__menu-item',
            'link_class'         => 'awt-header__menu-link',
            'submenu_ul_class'   => 'awt-header__submenu',
            'submenu_item_class' => 'awt-header__submenu-item',
            'submenu_link_class' => 'awt-header__submenu-link',
            'max_depth'          => 4,
        ];

        $style = is_array($args) ? wp_parse_args($args, $defaults) : $defaults;

        if ($depth === 1) {
            $output = '<ul class="' . esc_attr($style['ul_class']) . '">';
        } else {
            $nested_class = $depth > 2 ? ' awt-header__submenu--nested awt-header__submenu--level-' . $depth : '';
            $output = '<ul class="' . esc_attr($style['submenu_ul_class'] . $nested_class) . '">';
        }

        foreach ($items as $item) {
            $has_children = !empty($item->children) && $depth < $style['max_depth'];

            if ($depth === 1) {
                $item_classes = $style['item_class'] . ($has_children ? ' ' . $style['item_class'] . '--has-children awt-header__menu-item--has-children' : '');
                $link_class = $style['link_class'];
            } else {
                $item_classes = $style['submenu_item_class'] . ($has_children ? ' ' . $style['submenu_item_class'] . '--has-children awt-header__menu-item--has-children' : '');
                $link_class = $style['submenu_link_class'];
            }

            $output .= '<li class="' . esc_attr($item_classes) . '">';
            $output .= '<a href="' . esc_url($item->url) . '" class="' . esc_attr($link_class) . '">';
            $output .= '<span>' . esc_html($item->title) . '</span>';

            if ($has_children) {
                if ($depth === 1) {
                    // Level 1: Down chevron
                    $output .= ' <svg class="awt-header__menu-arrow" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>';
                } else {
                    // Level 2, 3: Right chevron indicator
                    $output .= ' <svg class="awt-header__submenu-arrow" fill="none" stroke="currentColor" viewBox="0 0 24 24" width="14" height="14"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>';
                }
            }

            $output .= '</a>';

            if ($has_children) {
                $output .= rswpthemes_awt_render_desktop_menu($item->children, $args, $depth + 1);
            }

            $output .= '</li>';
        }

        $output .= '</ul>';
        return $output;
    }
}

/**
 * Render Mobile Menu (Accordion Style with Multi-Level Indentation)
 * 
 * @param array $items Menu items tree
 * @param array|string $style_args Style configuration array
 * @param int $depth Current recursion depth
 * @return string HTML output
 */
if (!function_exists('rswpthemes_awt_render_mobile_menu')) {
    function rswpthemes_awt_render_mobile_menu($items, $style_args = [], $depth = 1)
    {
        if (empty($items)) {
            return '';
        }

        if (is_numeric($style_args)) {
            $depth = (int) $style_args;
            $style_args = [];
        }

        $defaults = [
            'container_class' => 'awt-header__mobile-list',
            'link_class'      => 'awt-header__mobile-link',
            'summary_class'   => 'awt-header__mobile-summary',
            'submenu_border'  => 'awt-header__mobile-nested',
            'max_depth'       => 4,
        ];

        $args = is_array($style_args) ? wp_parse_args($style_args, $defaults) : $defaults;

        $ul_class = $depth === 1 ? $args['container_class'] : 'awt-header__mobile-sublist awt-header__mobile-sublist--level-' . $depth;
        $output = '<ul class="' . esc_attr($ul_class) . '">';

        foreach ($items as $item) {
            $has_children = !empty($item->children) && $depth < $args['max_depth'];

            if ($has_children) {
                $output .= '<li class="awt-header__mobile-item awt-header__mobile-item--has-children awt-header__mobile-item--level-' . $depth . '">';
                $output .= '<details class="awt-header__mobile-details">';
                $output .= '<summary class="' . esc_attr($args['summary_class']) . '">';
                $output .= '<span>' . esc_html($item->title) . '</span>';
                $output .= '<svg class="awt-header__mobile-arrow" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>';
                $output .= '</summary>';
                $output .= '<div class="' . esc_attr($args['submenu_border']) . ' awt-header__mobile-nested--level-' . $depth . '">';
                $output .= rswpthemes_awt_render_mobile_menu($item->children, $style_args, $depth + 1);
                $output .= '</div>';
                $output .= '</details>';
                $output .= '</li>';
            } else {
                $output .= '<li class="awt-header__mobile-item awt-header__mobile-item--level-' . $depth . '">';
                $output .= '<a href="' . esc_url($item->url) . '" class="' . esc_attr($args['link_class']) . '">';
                $output .= esc_html($item->title);
                $output .= '</a>';
                $output .= '</li>';
            }
        }

        $output .= '</ul>';
        return $output;
    }
}
