<?php
/**
 * Archive title (and optionally the archive description) of the current request. The editor preview (and the
 * preview of a template on its own) shows a sample: the first category.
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

$zx_tag = ThemeData::tag($settings['tag'] ?? 'h1', ['h1', 'h2', 'h3', 'h4', 'p', 'div'], 'h1');
$prefix = !empty($settings['show_prefix']);
$zx_title = '';
$description = '';
if (ThemeData::is_preview() || ThemeData::in_template_preview($renderer)) {
    $cats = function_exists('get_categories') ? get_categories(['number' => 1, 'hide_empty' => false]) : [];
    $zx_name = is_array($cats) && $cats ? (string) $cats[0]->name : __('Archive title', 'zadex');
    /* translators: %s: category name */
    $zx_title = $prefix ? sprintf(__('Category: %s', 'zadex'), $zx_name) : $zx_name;
    $description = is_array($cats) && $cats ? (string) ($cats[0]->description ?? '') : '';
} elseif (is_search()) {
    /* translators: %s: search query */
    $zx_title = $prefix ? sprintf(__('Search results for: %s', 'zadex'), get_search_query(false)) : get_search_query(false);
} elseif (is_home() && !is_front_page()) {
    $blog = (int) get_option('page_for_posts');
    $zx_title = $blog > 0 ? (string) get_the_title($blog) : __('Blog', 'zadex');
} elseif (is_archive()) {
    $strip = static fn(): string => '';
    if (!$prefix) {
        add_filter('get_the_archive_title_prefix', $strip, 99);
    }
    $zx_title = wp_strip_all_tags((string) get_the_archive_title());
    if (!$prefix) {
        remove_filter('get_the_archive_title_prefix', $strip, 99);
    }
    $description = (string) get_the_archive_description();
}
if ($zx_title === '') {
    return;
}
$desc_html = !empty($settings['show_description']) && trim(wp_strip_all_tags($description)) !== ''
    ? '<div class="zx-archive-title__description">' . wp_kses_post($description) . '</div>'
    : '';
$zx_tag_escaped = tag_escape($zx_tag);
$zx_html = '<div ' . $attrs . '><' . $zx_tag_escaped . ' class="zx-archive-title__title">' . esc_html($zx_title) . '</' . $zx_tag_escaped . '>' . $desc_html . "</div>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
