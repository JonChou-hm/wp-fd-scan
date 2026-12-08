<?php
/**
 * Divider widget.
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

$kind = (string) ($settings['element'] ?? 'none');
$middle = '';
if ($kind === 'text') {
    $text = (string) ($settings['text'] ?? '');
    if ($text !== '') {
        $middle = '<span class="zx-divider__element">' . esc_html($text) . '</span>';
    }
} elseif ($kind === 'icon') {
    $icon = is_array($settings['icon'] ?? null) ? $settings['icon'] : [];
    if (!empty($icon['svg'])) {
        $middle = '<span class="zx-divider__element" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']) . '</span>';
    } elseif (!empty($icon['value'])) {
        $middle = '<span class="zx-divider__element" aria-hidden="true"><i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></span>';
    }
}

$zx_html = '<div ' . $attrs . ' role="separator"><span class="zx-divider__line"></span>'
    . ($middle !== '' ? $middle . '<span class="zx-divider__line"></span>' : '')
    . "</div>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
