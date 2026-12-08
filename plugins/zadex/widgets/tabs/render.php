<?php
/**
 * Tabs widget: a role="tablist" navigation built from the `tab` children plus their panels.
 * The runtime (frontend.ts) handles switching and keyboard navigation; the markup is complete without JS.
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

$children = array_values(array_filter($element['children'] ?? [], static fn($c): bool => is_array($c) && empty($c['hidden']) && ($c['type'] ?? '') === 'tab'));
$count = count($children);
$active = max(1, (int) ($settings['active_index'] ?? 1));
$active = min($active, max($count, 1)) - 1;
$vertical = ($settings['layout'] ?? 'horizontal') === 'vertical';
if ($vertical) {
    $attrs = preg_replace('/class="/', 'class="zx-tabs--vertical ', $attrs, 1);
}

$nav = '';
foreach ($children as $i => $child) {
    $child_settings = $renderer->settings($child);
    $zx_id = (string) ($child['id'] ?? '');
    $zx_title = esc_html((string) ($child_settings['title'] ?? ''));
    if ($zx_title === '') {
        $zx_title = sprintf(esc_html(/* translators: %d: tab number. */ __('Tab %d', 'zadex')), $i + 1);
    }
    $panel_id = !empty($child_settings['_css_id']) && is_string($child_settings['_css_id']) ? sanitize_html_class($child_settings['_css_id']) : 'zx-tab-' . $zx_id;
    $icon = is_array($child_settings['icon'] ?? null) ? $child_settings['icon'] : [];
    $icon_html = '';
    if (!empty($icon['svg'])) {
        $icon_html = '<span class="zx-tabs__icon" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']) . '</span>';
    } elseif (!empty($icon['value'])) {
        $icon_html = '<span class="zx-tabs__icon" aria-hidden="true"><i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></span>';
    }
    $is_active = $i === $active;
    $nav .= '<button type="button" class="zx-tabs__title' . ($is_active ? ' is-active' : '') . ' has-text-color has-background" role="tab"'
        . ' id="zx-tab-title-' . esc_attr($zx_id) . '"'
        . ' aria-selected="' . ($is_active ? 'true' : 'false') . '"'
        . ' aria-controls="' . esc_attr($panel_id) . '"'
        . ' tabindex="' . ($is_active ? '0' : '-1') . '">'
        . $icon_html . '<span class="zx-tabs__label">' . $zx_title . '</span></button>';
}

// Tell each tab panel whether it starts visible (read by widgets/tab/render.php).
$index = 0;
foreach ($element['children'] ?? [] as $k => $child) {
    if (!is_array($child) || !empty($child['hidden']) || ($child['type'] ?? '') !== 'tab') {
        continue;
    }
    $element['children'][$k]['_zx_active'] = $index === $active;
    $index++;
}
echo wp_kses(
    '<div ' . $attrs . '><div class="zx-tabs__nav" role="tablist" aria-orientation="' . esc_attr($vertical ? 'vertical' : 'horizontal') . '">' . $nav . '</div>'
    . '<div class="zx-tabs__panels">' . $renderer->render_children($element) . '</div></div>',
    \Zadex\Frontend\Kses::allowed_html()
);
