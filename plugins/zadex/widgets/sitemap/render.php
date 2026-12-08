<?php
/**
 * HTML sitemap: sections for pages (wp_list_pages), posts, categories (wp_list_categories) and tags.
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

$sources = is_array($settings['sources'] ?? null) ? array_values(array_filter($settings['sources'], 'is_string')) : ['pages', 'posts', 'categories'];
$depth = isset($settings['depth']) && is_numeric($settings['depth']) ? max(0, min(10, (int) $settings['depth'])) : 0;
$count = isset($settings['posts_count']) && is_numeric($settings['posts_count']) ? max(1, min(500, (int) $settings['posts_count'])) : 20;
$titles = !array_key_exists('show_titles', $settings) || !empty($settings['show_titles']);
$zx_tag = ThemeData::tag($settings['title_tag'] ?? 'h3', ['h2', 'h3', 'h4', 'h5', 'p'], 'h3');
$labels = ['pages' => __('Pages', 'zadex'), 'posts' => __('Posts', 'zadex'), 'categories' => __('Categories', 'zadex'), 'tags' => __('Tags', 'zadex')];

$sections = '';
foreach (['pages', 'posts', 'categories', 'tags'] as $source) {
    if (!in_array($source, $sources, true)) {
        continue;
    }
    $list = '';
    if ($source === 'pages' && function_exists('wp_list_pages')) {
        $list = (string) wp_list_pages(['echo' => 0, 'title_li' => '', 'depth' => $depth, 'sort_column' => 'menu_order, post_title']);
    } elseif ($source === 'posts') {
        foreach ((array) get_posts(['post_type' => 'post', 'post_status' => 'publish', 'numberposts' => $count, 'suppress_filters' => false]) as $zx_p) {
            $list .= '<li><a href="' . esc_url((string) get_permalink($zx_p)) . '">' . esc_html(wp_strip_all_tags((string) get_the_title($zx_p))) . '</a></li>';
        }
    } elseif ($source === 'categories' && function_exists('wp_list_categories')) {
        $list = (string) wp_list_categories(['echo' => 0, 'title_li' => '', 'depth' => $depth, 'hide_empty' => true, 'show_option_none' => '']);
    } elseif ($source === 'tags' && function_exists('get_tags')) {
        $tags = get_tags(['hide_empty' => true]);
        foreach (is_array($tags) ? $tags : [] as $t) {
            $zx_link = get_term_link($t);
            if (is_string($zx_link)) {
                $list .= '<li><a href="' . esc_url($zx_link) . '">' . esc_html((string) $t->name) . '</a></li>';
            }
        }
    }
    if (trim($list) === '') {
        continue;
    }
    $sections .= '<section class="zx-sitemap__section zx-sitemap__section--' . esc_attr($source) . '">'
        . ($titles ? '<' . $zx_tag . ' class="zx-sitemap__title">' . esc_html($labels[$source]) . '</' . $zx_tag . '>' : '')
        . '<ul class="zx-sitemap__list">' . $list . '</ul></section>';
}
if ($sections === '') {
    if (ThemeData::is_preview()) {
        echo wp_kses('<div ' . $attrs . '>' . ThemeData::notice(__('Nothing to list yet.', 'zadex')) . '</div>', \Zadex\Frontend\Kses::allowed_html());
    }
    return;
}
echo wp_kses('<div ' . $attrs . '>' . $sections . '</div>', \Zadex\Frontend\Kses::allowed_html());
