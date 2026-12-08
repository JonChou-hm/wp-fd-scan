<?php
/**
 * Accordion item: a11y button title + region body. The parent sets `$element['_zx_open']`; standalone items are open.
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

$is_open = !array_key_exists('_zx_open', $element) || !empty($element['_zx_open']);
if ($is_open) {
    $attrs = preg_replace('/class="/', 'class="is-open ', $attrs, 1);
}
$zx_id = (string) ($element['id'] ?? '');
$zx_title = (string) ($settings['title'] ?? '');
if ($zx_title === '') {
    $zx_title = __('Item', 'zadex');
}

$icon_markup = static function (array $icon): string {
    if (!empty($icon['svg'])) {
        return \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']);
    }
    if (!empty($icon['value'])) {
        return '<i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i>';
    }
    return '';
};
$closed = is_array($settings['icon'] ?? null) ? $settings['icon'] : [];
$open = is_array($settings['icon_active'] ?? null) ? $settings['icon_active'] : [];
$closed_html = $icon_markup($closed);
$open_html = $icon_markup($open) ?: $closed_html;
if ($closed_html !== '') {
    $icons = '<span class="zx-accordion-item__icon-closed">' . $closed_html . '</span><span class="zx-accordion-item__icon-open">' . $open_html . '</span>';
} else {
    $icons = '<svg class="zx-accordion-item__chevron" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>';
}

$zx_html = '<div ' . $attrs . '><button type="button" class="zx-accordion-item__title has-text-color has-background" id="zx-acc-title-' . esc_attr($zx_id) . '" aria-expanded="' . ($is_open ? 'true' : 'false') . '" aria-controls="zx-acc-' . esc_attr($zx_id) . '">'
    . '<span class="zx-accordion-item__icon" aria-hidden="true">' . $icons . '</span><span class="zx-accordion-item__label">' . esc_html($zx_title) . '</span></button>'
    . '<div class="zx-accordion-item__content" role="region" id="zx-acc-' . esc_attr($zx_id) . '" aria-labelledby="zx-acc-title-' . esc_attr($zx_id) . '"' . ($is_open ? '' : ' hidden') . '>'
    . '<div class="zx-accordion-item__body">' . $renderer->render_children($element) . "</div></div></div>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
