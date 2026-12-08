<?php
/**
 * Search form (GET ?s=) with a text or icon submit button, or a search icon that opens a full-screen dialog
 * (runtime: frontend.ts: open / close, Escape, focus kept inside the dialog while it is open).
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

$layout = ThemeData::tag($settings['layout'] ?? 'button', ['button', 'icon', 'fullscreen'], 'button');
$zx_id = preg_replace('/[^a-z0-9]/i', '', (string) ($element['id'] ?? '')) ?: 'search';
$placeholder = (string) ($settings['placeholder'] ?? '');
$button_text = trim((string) ($settings['button_text'] ?? ''));
$zx_post_type = sanitize_key((string) ($settings['post_type'] ?? ''));
$search_label = __('Search', 'zadex');
$icon = '<span class="zx-search-form__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></span>';
$attrs = ThemeData::add_classes($attrs, ['zx-search-form--' . $layout]);

$submit_inner = $layout === 'button' && $button_text !== '' ? esc_html($button_text) : $icon;
$form = '<form class="zx-search-form__form" role="search" method="get" action="' . esc_url(home_url('/')) . '">'
    . '<label class="zx-search-form__label" for="zx-search-' . esc_attr($zx_id) . '">' . esc_html__('Search for:', 'zadex') . '</label>'
    . '<input class="zx-search-form__input" id="zx-search-' . esc_attr($zx_id) . '" type="search" name="s" value="' . esc_attr((string) get_search_query(false)) . '" placeholder="' . esc_attr($placeholder) . '" autocomplete="off">'
    . ($zx_post_type !== '' ? '<input type="hidden" name="post_type" value="' . esc_attr($zx_post_type) . '">' : '')
    . '<button type="submit" class="zx-search-form__button has-text-color has-background" aria-label="' . esc_attr($search_label) . '">' . $submit_inner . '</button>'
    . '</form>';

if ($layout === 'fullscreen') {
    $overlay_id = 'zx-search-overlay-' . $zx_id;
    $close = '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M18 6 6 18M6 6l12 12"/></svg>';
    $inner = '<button type="button" class="zx-search-form__open has-text-color has-background" data-zx-search-open aria-expanded="false" aria-controls="' . esc_attr($overlay_id) . '" aria-label="' . esc_attr($search_label) . '">' . $icon . '</button>'
        . '<div class="zx-search-form__overlay" id="' . esc_attr($overlay_id) . '" role="dialog" aria-modal="true" aria-label="' . esc_attr($search_label) . '" hidden>'
        . '<button type="button" class="zx-search-form__close has-text-color has-background" data-zx-search-close aria-label="' . esc_attr__('Close search', 'zadex') . '">' . $close . '</button>'
        . $form . '</div>';
} else {
    $inner = $form;
}
echo wp_kses('<div ' . $attrs . '>' . $inner . '</div>', \Zadex\Frontend\Kses::allowed_html());
