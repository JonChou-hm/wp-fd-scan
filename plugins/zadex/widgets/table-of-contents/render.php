<?php
/**
 * Table of contents (T189). The list is built in the browser by frontend.ts from the headings of the live page
 * (selected levels, container / exclude selectors, auto ids): the server prints the frame, the config
 * (`data-zx-toc`) and, for the "icon" marker, a hidden span holding the marker glyph (cloned into every item).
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

$zx_id = preg_replace('/[^a-z0-9]/i', '', (string) ($element['id'] ?? '')) ?: 'toc';
$tags = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
$headings = array_values(array_intersect($tags, array_map('strval', (array) ($settings['headings'] ?? ['h2', 'h3']))));
if (!$headings) {
    $headings = ['h2', 'h3'];
}
$title_tag = in_array($settings['title_tag'] ?? 'p', ['h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p'], true) ? $settings['title_tag'] : 'p';
$zx_title = trim((string) ($settings['title'] ?? ''));
$markers = ['none', 'bullet', 'circle', 'square', 'dash', 'arrow', 'check', 'icon'];
$marker = in_array($settings['marker'] ?? 'bullet', $markers, true) ? $settings['marker'] : 'bullet';
$numbering = !empty($settings['numbering']);
$collapsible = !array_key_exists('collapsible', $settings) || !empty($settings['collapsible']);
$collapse_on = array_values(array_intersect(['desktop', 'tablet', 'mobile'], array_map('strval', (array) ($settings['collapse_on'] ?? []))));
$bp = [
    'tablet' => \Zadex\Theme\Widgets\ThemeData::breakpoint_px('tablet'),
    'mobile' => \Zadex\Theme\Widgets\ThemeData::breakpoint_px('mobile'),
];
$config = [
    'headings'     => $headings,
    'container'    => sanitize_text_field((string) ($settings['container'] ?? '')),
    'exclude'      => sanitize_text_field((string) ($settings['exclude'] ?? '')), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- not a query argument: CSS selectors the front-end script skips when building the table of contents.
    'hierarchical' => !array_key_exists('hierarchical', $settings) || !empty($settings['hierarchical']),
    'numbering'    => $numbering,
    'marker'       => $marker,
    'smooth'       => !array_key_exists('smooth_scroll', $settings) || !empty($settings['smooth_scroll']),
    'offset'       => max(0, (int) ($settings['scroll_offset'] ?? 0)),
    'active'       => !array_key_exists('highlight_active', $settings) || !empty($settings['highlight_active']),
    'collapsible'  => $collapsible,
    'collapse'     => $collapsible ? $collapse_on : [],
    'bp'           => $bp,
];

$classes = ['zx-table-of-contents--marker-' . ($numbering ? 'number' : $marker)];
if ($numbering) {
    $classes[] = 'zx-table-of-contents--numbered';
}
if (!empty($settings['sticky'])) {
    $classes[] = 'zx-table-of-contents--sticky';
}
if (trim((string) ($settings['empty_text'] ?? '')) === '') {
    $classes[] = 'zx-table-of-contents--hide-empty'; // no headings found: the whole box is hidden
}
$attrs = \Zadex\Theme\Widgets\ThemeData::add_classes($attrs, $classes);

$marker_tpl = '';
if ($marker === 'icon' && !$numbering) {
    $icon = is_array($settings['marker_icon'] ?? null) ? $settings['marker_icon'] : [];
    $glyph = '';
    if (!empty($icon['svg'])) {
        $glyph = \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']);
    } elseif (!empty($icon['value']) && is_string($icon['value'])) {
        $glyph = '<i class="' . esc_attr(trim((string) ($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i>';
    }
    if ($glyph !== '') {
        $marker_tpl = '<span class="zx-table-of-contents__marker-tpl" hidden>' . $glyph . '</span>';
    }
}

$body_id = 'zx-toc-body-' . $zx_id;
$title_id = 'zx-toc-title-' . $zx_id;
$chevron = '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>';
$label = $zx_title !== '' ? $zx_title : __('Table of Contents', 'zadex');
$empty = trim((string) ($settings['empty_text'] ?? ''));

$header = '';
if ($zx_title !== '' || $collapsible) {
    $header = '<div class="zx-table-of-contents__header">'
        . ($zx_title !== '' ? '<' . $title_tag . ' class="zx-table-of-contents__title" id="' . esc_attr($title_id) . '">' . esc_html($zx_title) . '</' . $title_tag . '>' : '')
        . ($collapsible ? '<button type="button" class="zx-table-of-contents__toggle has-text-color has-background" aria-expanded="true" aria-controls="' . esc_attr($body_id) . '" aria-label="' . esc_attr(sprintf(/* translators: %s: table of contents title */ __('Show or hide %s', 'zadex'), $label)) . '">' . $chevron . '</button>' : '')
        . '</div>';
}
$body = '<div class="zx-table-of-contents__body" id="' . esc_attr($body_id) . '">'
    . ($empty !== '' ? '<p class="zx-table-of-contents__empty" hidden>' . esc_html($empty) . '</p>' : '')
    . '</div>';
echo wp_kses(
    '<nav ' . $attrs . ' aria-label="' . esc_attr($label) . '" data-zx-toc="' . esc_attr((string) wp_json_encode($config)) . '">' . $header . $body . $marker_tpl . '</nav>',
    \Zadex\Frontend\Kses::allowed_html()
);
