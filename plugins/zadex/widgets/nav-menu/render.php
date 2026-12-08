<?php
/**
 * Nav menu: a WordPress menu as <nav><ul> with submenus, a hamburger toggle (shown below the collapse
 * breakpoint by the runtime, widgets/_theme/menu.ts) and a dropdown / off-canvas mobile panel.
 * Without JavaScript the menu stays expanded (usable, just not collapsed).
 *
 * @var array  $settings
 * @var string $attrs
 * @var array  $element
 * @var \Zadex\Frontend\Renderer $renderer
 */
if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to Zadex\Frontend\Renderer::include_template().

use Zadex\Theme\Widgets\Menus;
use Zadex\Theme\Widgets\ThemeData;

$menu_id = (int) ($settings['menu'] ?? 0);
$tree = Menus::tree($menu_id);
$zx_id = preg_replace('/[^a-z0-9]/i', '', (string) ($element['id'] ?? '')) ?: 'menu';

$layout = ThemeData::tag($settings['layout'] ?? 'horizontal', ['horizontal', 'vertical', 'dropdown'], 'horizontal');
$pointer = ThemeData::tag($settings['pointer'] ?? 'underline', ['none', 'underline', 'overline', 'background'], 'underline');
$indicator = ThemeData::tag($settings['indicator'] ?? 'chevron', ['chevron', 'plus', 'none'], 'chevron');
$open_on = ThemeData::tag($settings['open_on'] ?? 'hover', ['hover', 'click'], 'hover');
$panel = ThemeData::tag($settings['panel'] ?? 'dropdown', ['dropdown', 'offcanvas'], 'dropdown');
$collapse = $layout === 'dropdown' ? 'always' : ThemeData::collapse_attr((string) ($settings['collapse'] ?? 'tablet'));

$classes = ['zx-nav-menu--' . $layout, 'zx-nav-menu--pointer-' . $pointer, 'zx-nav-menu--indicator-' . $indicator, 'zx-nav-menu--' . $open_on, 'zx-nav-menu--panel-' . $panel];
if ($collapse === 'always') {
    $classes[] = 'is-collapsed';
}
$attrs = ThemeData::add_classes($attrs, $classes);
$attrs .= ' data-zx-collapse="' . esc_attr($collapse) . '" data-zx-open="' . esc_attr($open_on) . '"';

if (!$tree) {
    $notice = $menu_id <= 0 ? __('Select a menu.', 'zadex') : __('This menu is empty or was deleted.', 'zadex');
    echo wp_kses('<nav ' . $attrs . '>' . ThemeData::notice($notice) . '</nav>', \Zadex\Frontend\Kses::allowed_html());
    return;
}

$menu_name = '';
if (function_exists('wp_get_nav_menu_object')) {
    $menu_obj = wp_get_nav_menu_object($menu_id);
    $menu_name = is_object($menu_obj) ? (string) ($menu_obj->name ?? '') : '';
}
$attrs .= ' aria-label="' . esc_attr($menu_name !== '' ? $menu_name : __('Menu', 'zadex')) . '"';

$chevron = '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>';
$plus = '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path class="zx-nav-menu__plus-v" d="M12 5v14"/><path d="M5 12h14"/></svg>';
$indicator_svg = $indicator === 'plus' ? $plus : $chevron;

$render_items = static function (array $items, int $depth) use (&$render_items, $zx_id, $indicator_svg): string {
    $html = '';
    foreach ($items as $item) {
        $has_children = !empty($item['children']);
        $li = ['zx-nav-menu__item'];
        if ($has_children) {
            $li[] = 'has-children';
        }
        if (!empty($item['current'])) {
            $li[] = 'is-current';
        }
        if (!empty($item['ancestor'])) {
            $li[] = 'is-ancestor';
        }
        foreach ((array) ($item['classes'] ?? []) as $c) {
            $li[] = sanitize_html_class((string) $c);
        }
        $zx_title = wp_kses((string) $item['title'], ['span' => ['class' => []], 'em' => [], 'strong' => [], 'i' => ['class' => []], 'br' => []]);
        $zx_link = '<a class="zx-nav-menu__link" href="' . esc_url((string) $item['url']) . '"'
            . ((string) $item['target'] === '_blank' ? ' target="_blank"' : '')
            . ((string) $item['rel'] !== '' || (string) $item['target'] === '_blank' ? ' rel="' . esc_attr(trim((string) $item['rel'] . ((string) $item['target'] === '_blank' ? ' noopener' : ''))) . '"' : '')
            . ((string) $item['attr_title'] !== '' ? ' title="' . esc_attr((string) $item['attr_title']) . '"' : '')
            . (!empty($item['current']) ? ' aria-current="page"' : '')
            . '>' . $zx_title . '</a>';
        $sub_id = 'zx-nav-sub-' . $zx_id . '-' . (int) $item['id'];
        $toggle = '';
        $sub = '';
        if ($has_children) {
            /* translators: %s: menu item title */
            $label = sprintf(__('Submenu: %s', 'zadex'), wp_strip_all_tags((string) $item['title']));
            $toggle = '<button type="button" class="zx-nav-menu__sub-toggle has-text-color has-background" data-zx-sub-toggle aria-expanded="false" aria-controls="' . esc_attr($sub_id) . '" aria-label="' . esc_attr($label) . '">' . $indicator_svg . '</button>';
            $sub = '<ul class="zx-nav-menu__sub" id="' . esc_attr($sub_id) . '">' . $render_items($item['children'], $depth + 1) . '</ul>';
        }
        $html .= '<li class="' . esc_attr(implode(' ', array_filter($li))) . '"' . ($has_children ? ' data-zx-menu-item' : '') . '>'
            . '<div class="zx-nav-menu__row">' . $zx_link . $toggle . '</div>' . $sub . '</li>';
    }
    return $html;
};

$panel_id = 'zx-nav-panel-' . $zx_id;
$toggle_label = trim(wp_strip_all_tags((string) ($settings['toggle_label'] ?? '')));
$open_label = $toggle_label !== '' ? $toggle_label : __('Menu', 'zadex');
$close_label = __('Close menu', 'zadex');
$close_svg = '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M18 6 6 18M6 6l12 12"/></svg>';

$zx_html = '<nav ' . $attrs . '><button type="button" class="zx-nav-menu__toggle has-text-color has-background" data-zx-menu-toggle aria-expanded="false" aria-controls="' . esc_attr($panel_id) . '" aria-label="' . esc_attr($open_label) . '" data-label-open="' . esc_attr($open_label) . '" data-label-close="' . esc_attr($close_label) . '"><span class="zx-nav-menu__bars" aria-hidden="true"><span></span><span></span><span></span></span></button>'
    . ($panel === 'offcanvas' ? '<div class="zx-nav-menu__overlay" data-zx-menu-close aria-hidden="true"></div>' : '')
    . '<div class="zx-nav-menu__panel" id="' . esc_attr($panel_id) . '" data-zx-menu-panel>'
    . ($panel === 'offcanvas' ? '<button type="button" class="zx-nav-menu__close has-text-color has-background" data-zx-menu-close aria-label="' . esc_attr($close_label) . '">' . $close_svg . '</button>' : '')
    . '<ul class="zx-nav-menu__list">' . $render_items($tree, 0) . '</ul></div></nav>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
