<?php
namespace Zadex\Theme\Widgets;

defined('ABSPATH') || exit;

/**
 * WordPress navigation menus for the nav-menu widget: the editor option list and the item tree.
 */
final class Menus
{
    /** Menus as select options (`data.menus`). Values are term ids as strings (select values compare as strings). */
    public static function options(): array
    {
        $out = [['value' => '', 'label' => __('— Select —', 'zadex')]];
        if (!function_exists('wp_get_nav_menus')) {
            return $out;
        }
        foreach ((array) wp_get_nav_menus() as $menu) {
            if (is_object($menu) && isset($menu->term_id)) {
                $out[] = ['value' => (string) (int) $menu->term_id, 'label' => (string) ($menu->name ?? ('#' . (int) $menu->term_id))];
            }
        }
        return $out;
    }

    /**
     * Menu items as a tree: [{id, title, url, target, rel, attr_title, classes, current, ancestor, children}].
     * WordPress' own "current item" logic (`_wp_menu_item_classes_by_context`) marks the current page and its
     * ancestors when available; otherwise the request URL / queried object is compared.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function tree(int $menu_id): array
    {
        if ($menu_id <= 0 || !function_exists('wp_get_nav_menu_items')) {
            return [];
        }
        $items = wp_get_nav_menu_items($menu_id, ['update_post_term_cache' => false]);
        if (!is_array($items) || !$items) {
            return [];
        }
        if (function_exists('_wp_menu_item_classes_by_context')) {
            _wp_menu_item_classes_by_context($items);
        }
        $queried = function_exists('get_queried_object_id') ? (int) get_queried_object_id() : 0;
        $current_url = self::current_url();

        $nodes = [];
        $order = [];
        foreach ($items as $item) {
            if (!is_object($item) || !isset($item->ID)) {
                continue;
            }
            $classes = array_values(array_filter(array_map('strval', (array) ($item->classes ?? [])), static fn(string $c): bool => $c !== ''));
            $url = (string) ($item->url ?? '');
            $current = in_array('current-menu-item', $classes, true)
                || ($queried > 0 && (int) ($item->object_id ?? 0) === $queried && ($item->type ?? '') === 'post_type')
                || ($url !== '' && $current_url !== '' && self::normalize_url($url) === self::normalize_url($current_url));
            $id = (int) $item->ID;
            $nodes[$id] = [
                'id'         => $id,
                'parent'     => (int) ($item->menu_item_parent ?? 0),
                'title'      => (string) ($item->title ?? ''),
                'url'        => $url,
                'target'     => (string) ($item->target ?? ''),
                'rel'        => (string) ($item->xfn ?? ''),
                'attr_title' => (string) ($item->attr_title ?? ''),
                'classes'    => array_values(array_filter($classes, static fn(string $c): bool => !preg_match('/^(menu-item|current[-_]|page[-_]item|menu-item-)/', $c))),
                'current'    => $current,
                'ancestor'   => in_array('current-menu-ancestor', $classes, true) || in_array('current-menu-parent', $classes, true),
                'children'   => [],
            ];
            $order[] = $id;
        }
        // Children in menu order, attached bottom-up so deep levels are complete before their parent is attached.
        $roots = [];
        foreach (array_reverse($order) as $id) {
            $parent = $nodes[$id]['parent'];
            if ($parent > 0 && isset($nodes[$parent]) && $parent !== $id) {
                array_unshift($nodes[$parent]['children'], $id);
            }
        }
        $build = static function (int $id, int $depth) use (&$build, &$nodes): array {
            $node = $nodes[$id];
            $children = [];
            if ($depth < 10) {
                foreach ($node['children'] as $child) {
                    $children[] = $build($child, $depth + 1);
                }
            }
            $node['children'] = $children;
            if (!$node['ancestor']) {
                foreach ($children as $c) {
                    if ($c['current'] || $c['ancestor']) {
                        $node['ancestor'] = true;
                        break;
                    }
                }
            }
            unset($node['parent']);
            return $node;
        };
        foreach ($order as $id) {
            $parent = $nodes[$id]['parent'];
            if ($parent <= 0 || !isset($nodes[$parent]) || $parent === $id) {
                $roots[] = $build($id, 0);
            }
        }
        return $roots;
    }

    /** URL of the current request (site origin + sanitized request URI), compared with the menu item URLs. */
    private static function current_url(): string
    {
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return '';
        }
        $uri = \Zadex\ProContent\ProContent::request_uri();
        $origin = \Zadex\ProContent\ProContent::site_origin();
        return $uri !== '' && $origin !== '' ? $origin . $uri : '';
    }

    /** URL without the fragment and the trailing slash, for comparisons. */
    private static function normalize_url(string $url): string
    {
        return rtrim((string) preg_replace('/#.*$/', '', $url), '/');
    }
}

