<?php
/**
 * Mega menu item: <li> with the title (link, or the dropdown toggle when there is no link) and, when
 * `has_dropdown` is on, a dropdown panel holding the child elements.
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

use Zadex\Theme\Widgets\ThemeData;

$zx_title = esc_html((string) ($settings['title'] ?? ''));
if ($zx_title === '') {
    $zx_title = esc_html__('Item', 'zadex');
}
$has_dropdown = !empty($settings['has_dropdown']);
$zx_link = ThemeData::link_attrs($settings['link'] ?? null);
$zx_id = preg_replace('/[^a-z0-9]/i', '', (string) ($element['id'] ?? '')) ?: 'item';
$panel_id = 'zx-mega-panel-' . $zx_id;
$chevron = '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>';

if ($has_dropdown) {
    $attrs = ThemeData::add_classes($attrs, ['has-dropdown']);
    $attrs .= ' data-zx-menu-item';
}
/* translators: %s: menu item title */
$toggle_label = sprintf(__('Submenu: %s', 'zadex'), wp_strip_all_tags($zx_title));

$row = '';
if ($zx_link !== '') {
    $row = '<a class="zx-mega-menu-item__link"' . $zx_link . '>' . $zx_title . '</a>';
    if ($has_dropdown) {
        $row .= '<button type="button" class="zx-mega-menu-item__toggle has-text-color has-background" data-zx-sub-toggle aria-expanded="false" aria-controls="' . esc_attr($panel_id) . '" aria-label="' . esc_attr($toggle_label) . '">' . $chevron . '</button>';
    }
} elseif ($has_dropdown) {
    // No link: the whole title opens the dropdown.
    $row = '<button type="button" class="zx-mega-menu-item__link zx-mega-menu-item__toggle is-title has-text-color has-background" data-zx-sub-toggle aria-expanded="false" aria-controls="' . esc_attr($panel_id) . '">' . $zx_title . $chevron . '</button>';
} else {
    $row = '<span class="zx-mega-menu-item__link">' . $zx_title . '</span>';
}

$zx_html = '<li ' . $attrs . '><div class="zx-mega-menu-item__row">' . $row . '</div>';
if ($has_dropdown) {
    $zx_html .= '<div class="zx-mega-menu-item__panel" id="' . esc_attr($panel_id) . '"><div class="zx-mega-menu-item__content">' . $renderer->render_children($element) . '</div></div>';
}
$zx_html .= '</li>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
