<?php
/**
 * Instant search (T194): a normal WordPress search form (`GET /?s=`) whose runtime (frontend.ts) shows matching
 * content while typing through `GET zadex/v1/search` (Zadex\ProContent\SearchController).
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

$zx_id = preg_replace('/[^a-z0-9]/i', '', (string) ($element['id'] ?? '')) ?: 'search';
$on = static fn(string $key): bool => !array_key_exists($key, $settings) || !empty($settings[$key]);
$types = array_values(array_filter(array_map('sanitize_key', array_map('strval', (array) ($settings['post_types'] ?? [])))));
$button = in_array($settings['button'] ?? 'icon', ['icon', 'text', 'none'], true) ? $settings['button'] : 'icon';
$button_text = trim((string) ($settings['button_text'] ?? ''));
$search_label = __('Search', 'zadex');
$view_all_text = trim((string) ($settings['view_all_text'] ?? '')) ?: __('View all results', 'zadex');
$none = trim((string) ($settings['no_results_text'] ?? '')) ?: __('No results for “{q}”', 'zadex');
$input_id = 'zx-search-input-' . $zx_id;
$list_id = 'zx-search-list-' . $zx_id;

$config = [
    'rest'     => function_exists('rest_url') ? (string) rest_url('zadex/v1/search') : '',
    'types'    => implode(',', $types),
    'min'      => max(2, min(10, (int) ($settings['min_chars'] ?? 2))),
    'limit'    => max(1, min(10, (int) ($settings['limit'] ?? 5))),
    'delay'    => max(0, min(2000, (int) ($settings['delay'] ?? 250))),
    'thumbs'   => $on('show_thumbnails'),
    'showType' => $on('show_type'),
    'viewAll'  => $on('view_all'),
];
$i18n = [
    'loading' => __('Searching…', 'zadex'),
    'none'    => $none,
    /* translators: {n}: number of results (kept as-is, replaced in the browser) */
    'count'   => __('{n} results', 'zadex'),
    'error'   => __('Search is not available right now.', 'zadex'),
    'viewAll' => $view_all_text,
];
$icon = '<svg class="zx-search__icon" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>';
$attrs = \Zadex\Theme\Widgets\ThemeData::add_classes($attrs, ['zx-search--button-' . $button]);

$html = '<form class="zx-search__form" role="search" method="get" action="' . esc_url(home_url('/')) . '">'
    . '<label class="zx-search__label" for="' . esc_attr($input_id) . '">' . esc_html($search_label) . '</label>'
    . '<input class="zx-search__input" id="' . esc_attr($input_id) . '" type="search" name="s" value="' . esc_attr((string) get_search_query(false)) . '" placeholder="' . esc_attr((string) ($settings['placeholder'] ?? '')) . '" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="' . esc_attr($list_id) . '">'
    . (count($types) === 1 ? '<input type="hidden" name="post_type" value="' . esc_attr($types[0]) . '">' : '');
if ($button !== 'none') {
    $html .= '<button type="submit" class="zx-search__button has-text-color has-background" aria-label="' . esc_attr($search_label) . '">'
        . ($button === 'text' && $button_text !== '' ? esc_html($button_text) : $icon) . '</button>';
}
$html .= '</form>'
    . '<div class="zx-search__results" hidden>'
    . '<ul class="zx-search__list" id="' . esc_attr($list_id) . '" role="listbox" aria-label="' . esc_attr__('Search results', 'zadex') . '"></ul>'
    . '<p class="zx-search__status" role="status" aria-live="polite"></p>'
    . ($on('view_all') ? '<a class="zx-search__all" href="' . esc_url(home_url('/')) . '" hidden>' . esc_html($view_all_text) . '</a>' : '')
    . '</div>';
$zx_html = '<div ' . $attrs . ' data-zx-search="' . esc_attr((string) wp_json_encode($config)) . '" data-zx-search-i18n="' . esc_attr((string) wp_json_encode($i18n)) . '">' . $html . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
