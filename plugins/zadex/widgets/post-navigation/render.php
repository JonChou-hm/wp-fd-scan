<?php
/**
 * Previous / next post links of the current post (get_adjacent_post with the context post as global post).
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

$zx_post = ThemeData::post($renderer);
$on = static fn(string $key): bool => !array_key_exists($key, $settings) || !empty($settings[$key]);
$prev = null;
$next = null;
if ($zx_post && function_exists('get_adjacent_post')) {
    $same = !empty($settings['same_term']);
    $zx_taxonomy = sanitize_key((string) ($settings['taxonomy'] ?? 'category')) ?: 'category';
    // get_adjacent_post() works from the current post: make it the widget's post while querying.
    [$prev, $next] = \Zadex\Frontend\PostData::with($zx_post, static fn(): array => [
        get_adjacent_post($same, '', true, $zx_taxonomy) ?: null,
        get_adjacent_post($same, '', false, $zx_taxonomy) ?: null,
    ]);
}
if (!$prev && !$next) {
    if (ThemeData::is_preview()) {
        echo wp_kses('<nav ' . $attrs . '>' . ThemeData::notice(__('Links to the previous and next post appear here.', 'zadex')) . '</nav>', \Zadex\Frontend\Kses::allowed_html());
    }
    return;
}
$arrow_prev = '<span class="zx-post-navigation__arrow" aria-hidden="true"><svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="m15 18-6-6 6-6"/></svg></span>';
$arrow_next = '<span class="zx-post-navigation__arrow" aria-hidden="true"><svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="m9 18 6-6-6-6"/></svg></span>';

$zx_link = static function (?object $target, string $dir) use ($settings, $on, $arrow_prev, $arrow_next): string {
    if (!$target) {
        return '<span class="zx-post-navigation__' . esc_attr($dir) . ' is-empty"></span>';
    }
    $label_key = $dir === 'prev' ? 'prev_label' : 'next_label';
    $text = '';
    if ($on('show_label')) {
        $label = trim((string) ($settings[$label_key] ?? ''));
        if ($label !== '') {
            $text .= '<span class="zx-post-navigation__label">' . esc_html($label) . '</span>';
        }
    }
    if ($on('show_title')) {
        $text .= '<span class="zx-post-navigation__title">' . esc_html(wp_strip_all_tags((string) get_the_title($target))) . '</span>';
    }
    $arrow = $on('show_arrow') ? ($dir === 'prev' ? $arrow_prev : $arrow_next) : '';
    $inner = $dir === 'prev' ? $arrow . '<span class="zx-post-navigation__text">' . $text . '</span>' : '<span class="zx-post-navigation__text">' . $text . '</span>' . $arrow;
    return '<a class="zx-post-navigation__link zx-post-navigation__' . esc_attr($dir) . '" href="' . esc_url((string) get_permalink($target)) . '" rel="' . ($dir === 'prev' ? 'prev' : 'next') . '">' . $inner . '</a>';
};
$attrs .= ' aria-label="' . esc_attr__('Posts', 'zadex') . '"';
$zx_html = '<nav ' . $attrs . '>' . $zx_link($prev, 'prev') . $zx_link($next, 'next') . '</nav>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
